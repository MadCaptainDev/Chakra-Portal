<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\StorageDevice;
use App\Models\StorageFolder;
use App\Support\StorageDevices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * /storage: every drive, SSD, card and NAS -- health, free space, where it is
 * and what footage is on it -- plus "where is this client's footage?".
 * Chakra Planner fills it automatically; everything can also be typed in.
 * Admin only (route group).
 */
class StorageController extends Controller
{
    public function index(Request $request): View
    {
        $devices = StorageDevice::query()->withCount('folders')->with('lastSeenBy:id,name')->get()
            ->sortBy(fn (StorageDevice $d) => [
                $d->status === 'active' ? 0 : 1,
                ['failing' => 0, 'warning' => 1][$d->health] ?? (StorageDevices::problem($d) ? 2 : 3),
                $d->name,
            ])->values();

        // Footage finder.
        $clientId = $request->integer('client') ?: null;
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? $request->query('month') : null;
        $q = trim((string) $request->query('q'));
        $searching = $clientId || $month || $q !== '';

        $found = $searching
            ? StorageFolder::query()->with(['device', 'client:id,name,display_name'])
                ->when($clientId, fn ($w) => $w->where('client_id', $clientId))
                ->when($month, fn ($w) => $w->where('month', $month))
                ->when($q !== '', fn ($w) => $w->where('path', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%'))
                ->orderBy('month', 'desc')->orderBy('path')->limit(300)->get()
            : collect();

        // Client-months on exactly one active device: no second copy.
        $singleCopy = StorageFolder::query()
            ->whereNotNull('client_id')->whereNotNull('month')
            ->whereHas('device', fn ($w) => $w->where('status', 'active'))
            ->selectRaw('client_id, month, count(distinct storage_device_id) as copies, min(storage_device_id) as device_id')
            ->groupBy('client_id', 'month')->having('copies', 1)
            ->orderByDesc('month')->limit(40)->get();

        return view('storage.index', [
            'devices' => $devices,
            'found' => $found,
            'searching' => $searching,
            'singleCopy' => $singleCopy,
            'clients' => Client::query()->orderBy('name')->get(['id', 'name', 'display_name']),
            'deviceNames' => $devices->pluck('name', 'id'),
            'filters' => ['client' => $clientId, 'month' => $month, 'q' => $q],
        ]);
    }

    public function show(StorageDevice $device): View
    {
        $device->load(['folders.client:id,name,display_name', 'lastSeenBy:id,name']);

        return view('storage.show', [
            'device' => $device,
            'readings' => $device->readings()->limit(60)->get(),
            'clients' => Client::query()->orderBy('name')->get(['id', 'name', 'display_name']),
            'problem' => StorageDevices::problem($device),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $device = StorageDevice::query()->create($data + ['health' => $request->input('health', 'unknown'), 'last_source' => 'manual']);
        StorageDevices::alertIfNeeded($device);

        return redirect()->route('storage.show', $device)->with('status', "{$device->name} added.");
    }

    public function update(Request $request, StorageDevice $device): RedirectResponse
    {
        $device->update($this->validated($request, $device));
        StorageDevices::alertIfNeeded($device->refresh());

        return back()->with('status', 'Saved.');
    }

    /** A check typed in by hand: free space and health right now. */
    public function reading(Request $request, StorageDevice $device): RedirectResponse
    {
        $data = $request->validate([
            'free_gb' => ['nullable', 'numeric', 'min:0'],
            'health' => ['required', Rule::in(array_keys(StorageDevice::HEALTH))],
            'temperature_c' => ['nullable', 'integer', 'between:-40,150'],
        ]);

        StorageDevices::record([
            'id' => $device->id,
            'free_bytes' => isset($data['free_gb']) ? (int) round($data['free_gb'] * 1e9) : null,
            'health' => $data['health'],
            'temperature_c' => $data['temperature_c'] ?? null,
        ], $request->user(), 'manual');

        return back()->with('status', 'Check recorded.');
    }

    public function storeFolder(Request $request, StorageDevice $device): RedirectResponse
    {
        $data = $request->validate([
            'path' => ['required', 'string', 'max:500'],
            'client_id' => ['nullable', 'integer', 'exists:clients,id'],
            'month' => ['nullable', 'date_format:Y-m'],
            'size_gb' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        [$client, $month] = StorageDevices::match($data['path']);

        $device->folders()->create([
            'path' => trim($data['path']),
            'client_id' => $data['client_id'] ?? $client,
            'month' => $data['month'] ?? $month,
            'size_bytes' => isset($data['size_gb']) ? (int) round($data['size_gb'] * 1e9) : null,
            'notes' => $data['notes'] ?? null,
            'source' => 'manual',
            'seen_at' => now(),
        ]);

        return back()->with('status', 'Footage added.');
    }

    public function destroyFolder(StorageDevice $device, StorageFolder $folder): RedirectResponse
    {
        abort_unless($folder->storage_device_id === $device->id, 404);
        $folder->delete();

        return back()->with('status', 'Removed.');
    }

    public function destroy(StorageDevice $device): RedirectResponse
    {
        $name = $device->name;
        $device->delete();

        return redirect()->route('storage.index')->with('status', "{$name} deleted.");
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?StorageDevice $device = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(array_keys(StorageDevice::KINDS))],
            'serial' => ['nullable', 'string', 'max:128', Rule::unique('storage_devices', 'serial')->ignore($device?->id)],
            'model' => ['nullable', 'string', 'max:190'],
            'capacity_gb' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', Rule::in(array_keys(StorageDevice::STATUSES))],
            'location' => ['nullable', 'string', 'max:190'],
            'purchased_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $data['capacity_bytes'] = isset($data['capacity_gb']) ? (int) round($data['capacity_gb'] * 1e9) : $device?->capacity_bytes;
        unset($data['capacity_gb']);
        $data['status'] ??= 'active';
        $data['serial'] = filled($data['serial'] ?? null) ? trim($data['serial']) : null;

        return $data;
    }
}
