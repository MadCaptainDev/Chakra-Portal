<?php

namespace App\Support;

use App\Models\Client;
use App\Models\StorageDevice;
use App\Models\StorageFolder;
use App\Models\StorageReading;
use App\Models\User;
use App\Notifications\StorageDeviceAlert;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Storage devices: what Chakra Planner (or a person) reports about a drive,
 * turned into health, free space, footage folders and alerts.
 *
 * Planner sends raw facts (SMART passed, wear %, temperature, reallocated /
 * pending sectors); the portal decides what "warning" and "failing" mean, so
 * the rules live in one place and the app stays dumb.
 *
 * Alerts go to admins, once per problem: a device that stays failing does not
 * ping every five minutes, and one that recovers then fails again does.
 */
final class StorageDevices
{
    /** Free space under this share of capacity is "nearly full". */
    public const FULL_BELOW = 0.10;

    /**
     * One device's report. $data is validated by the caller; keys as in
     * docs/chakra-planner/API.md "Storage devices".
     *
     * @param  array<string, mixed>  $data
     */
    public static function record(array $data, ?User $by, string $source, ?string $computer = null): StorageDevice
    {
        return DB::transaction(function () use ($data, $by, $source, $computer) {
            $serial = filled($data['serial'] ?? null) ? trim((string) $data['serial']) : null;

            $device = isset($data['id'])
                ? StorageDevice::query()->findOrFail($data['id'])
                : ($serial ? StorageDevice::query()->firstOrNew(['serial' => $serial]) : new StorageDevice);

            if (! $device->exists) {
                $device->fill([
                    'name' => trim((string) ($data['name'] ?? '')) ?: trim(($data['model'] ?? 'Drive').' '.Str::upper(Str::substr((string) $serial, -4))),
                    'kind' => $data['kind'] ?? 'hdd',
                    'serial' => $serial,
                ]);
            }

            $health = $data['health'] ?? self::judge($data['smart'] ?? null, $data['kind'] ?? $device->kind);

            $device->fill(array_filter([
                'model' => $data['model'] ?? null,
                'capacity_bytes' => $data['capacity_bytes'] ?? null,
                'free_bytes' => $data['free_bytes'] ?? null,
                'health_percent' => $data['smart']['health_percent'] ?? $data['health_percent'] ?? null,
                'temperature_c' => $data['smart']['temperature_c'] ?? $data['temperature_c'] ?? null,
                'power_on_hours' => $data['smart']['power_on_hours'] ?? null,
                'bad_sectors' => isset($data['smart']) ? self::badSectors($data['smart']) : ($data['bad_sectors'] ?? null),
            ], fn ($v) => $v !== null));

            // "unknown" from a report with no SMART never overwrites a real verdict typed in by hand.
            if ($health !== 'unknown' || $device->health === null || ! $device->exists) {
                $device->health = $health;
            }

            $device->fill([
                'last_seen_at' => now(),
                'last_seen_on' => $computer ?? $device->last_seen_on,
                'last_seen_by_id' => $by?->id,
                'last_source' => $source,
            ])->save();

            StorageReading::query()->create([
                'storage_device_id' => $device->id,
                'recorded_at' => now(),
                'free_bytes' => $device->free_bytes,
                'health' => $device->health,
                'health_percent' => $device->health_percent,
                'temperature_c' => $device->temperature_c,
                'bad_sectors' => $device->bad_sectors,
                'source' => $source,
                'raw' => $data['smart'] ?? null,
            ]);

            if (isset($data['folders']) && is_array($data['folders'])) {
                self::replaceFolders($device, $data['folders'], $source);
            }

            self::alertIfNeeded($device->refresh());

            return $device;
        });
    }

    /**
     * Health from SMART facts. Cards and USB sticks rarely expose SMART: no
     * facts is "unknown", never "good".
     *
     * @param  array<string, mixed>|null  $smart
     */
    public static function judge(?array $smart, ?string $kind = null): string
    {
        if (! $smart) {
            return 'unknown';
        }

        $bad = self::badSectors($smart) ?? 0;
        $pct = $smart['health_percent'] ?? null;
        $temp = $smart['temperature_c'] ?? null;

        return match (true) {
            ($smart['passed'] ?? null) === false, $bad >= 50, $pct !== null && $pct <= 10 => 'failing',
            $bad > 0, $pct !== null && $pct <= 30, $temp !== null && $temp >= 60 => 'warning',
            default => 'good',
        };
    }

    /** @param  array<string, mixed>  $smart */
    private static function badSectors(array $smart): ?int
    {
        $r = $smart['reallocated_sectors'] ?? null;
        $p = $smart['pending_sectors'] ?? null;

        return $r === null && $p === null ? null : (int) $r + (int) $p;
    }

    /**
     * A full scan replaces the device's Planner-reported folders; folders
     * someone typed in by hand are kept.
     *
     * @param  list<array<string, mixed>>  $folders
     */
    public static function replaceFolders(StorageDevice $device, array $folders, string $source): void
    {
        $device->folders()->where('source', $source)->delete();
        $clients = self::clientIndex();

        foreach (array_slice($folders, 0, 2000) as $f) {
            $path = trim(str_replace('\\', '/', (string) ($f['path'] ?? '')), '/');
            if ($path === '') {
                continue;
            }
            [$clientId, $month] = self::match($path, $clients);
            StorageFolder::query()->create([
                'storage_device_id' => $device->id,
                'path' => Str::limit($path, 500, ''),
                'client_id' => $f['client_id'] ?? $clientId,
                'month' => $f['month'] ?? $month,
                'size_bytes' => $f['size_bytes'] ?? null,
                'files_count' => $f['files_count'] ?? null,
                'source' => $source,
                'notes' => $f['notes'] ?? null,
                'seen_at' => now(),
            ]);
        }
    }

    /**
     * Client and month from a footage path like "Mahavir/Nov - 2026/pending",
     * "Revanth Ortho/2026-11" or "SVA Silks/November 2026". The client is the
     * path segment matching its folder prefix (FootageFolder) or its name.
     *
     * @param  Collection<string, int>|null  $clients  lower-cased name => id
     * @return array{0: int|null, 1: string|null}
     */
    public static function match(string $path, ?Collection $clients = null): array
    {
        $clients ??= self::clientIndex();
        $segments = array_values(array_filter(explode('/', str_replace('\\', '/', $path))));

        $clientId = null;
        foreach ($segments as $seg) {
            $key = Str::lower(trim($seg));
            if ($clients->has($key)) {
                $clientId = $clients[$key];
                break;
            }
        }

        $month = null;
        foreach ($segments as $seg) {
            if (preg_match('/\b(20\d{2})[-_. ](0[1-9]|1[0-2])\b/', $seg, $m)) {
                $month = "{$m[1]}-{$m[2]}";
                break;
            }
            if (preg_match('/\b(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?\s*[-_ ]?\s*(20\d{2})\b/i', $seg, $m)) {
                $month = $m[2].'-'.Carbon::parse('1 '.$m[1].' 2000')->format('m');
                break;
            }
        }

        return [$clientId, $month];
    }

    /** @return Collection<string, int> lower-cased folder prefix and name => client id */
    private static function clientIndex(): Collection
    {
        return Client::query()->get(['id', 'name', 'display_name', 'folder_prefix'])
            ->flatMap(fn (Client $c) => collect([$c->folder_prefix, $c->name, $c->display_name])
                ->filter()->mapWithKeys(fn ($n) => [Str::lower(trim($n)) => $c->id]));
    }

    /** The problem a device has right now, worst first, or null. */
    public static function problem(StorageDevice $device): ?string
    {
        if ($device->status !== 'active') {
            return null;
        }

        return match (true) {
            $device->health === 'failing' => 'failing',
            $device->health === 'warning' => 'warning',
            $device->capacity_bytes && $device->free_bytes !== null
                && $device->free_bytes < $device->capacity_bytes * self::FULL_BELOW => 'full',
            default => null,
        };
    }

    /** Once per problem: alerted_for remembers which one, and clears when it goes away. */
    public static function alertIfNeeded(StorageDevice $device): void
    {
        $problem = self::problem($device);

        if ($problem === null) {
            if ($device->alerted_for !== null) {
                $device->forceFill(['alerted_for' => null])->save();
            }

            return;
        }

        if ($device->alerted_for === $problem) {
            return;
        }

        Notification::send(User::query()->where('role', User::ROLE_ADMIN)->get(), new StorageDeviceAlert($device, $problem));
        $device->forceFill(['alerted_for' => $problem, 'alerted_at' => now()])->save();
    }

    /** "1.8 TB", "512 GB" -- decimal units, the way drives are sold. */
    public static function bytes(?int $bytes): string
    {
        if ($bytes === null) {
            return '—';
        }
        foreach (['TB' => 1e12, 'GB' => 1e9, 'MB' => 1e6] as $unit => $size) {
            if ($bytes >= $size) {
                $n = number_format($bytes / $size, $bytes >= 10 * $size ? 0 : 1);

                return (str_contains($n, '.') ? rtrim(rtrim($n, '0'), '.') : $n).' '.$unit;
            }
        }

        return number_format($bytes / 1e3).' KB';
    }
}
