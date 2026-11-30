<?php

namespace App\Support;

use App\Models\Client;
use App\Models\ClientBrief;
use App\Models\ClientSetupCheck;
use App\Models\SetupItem;
use App\Models\SocialAccount;
use Illuminate\Support\Collection;

/**
 * The mandatory setup for digital-marketing clients: Google Business
 * Profile, Meta ad account, the social accounts, brand and paperwork.
 *
 * A DM client is an active regular client with a content account (the
 * clients whose social media the studio runs). Most items are ticked by a
 * person; a few the portal knows itself (Instagram connected, brief
 * submitted, logo uploaded, logins saved) and are never ticked by hand --
 * they become done when the thing is done. Any item can be "not needed".
 */
class ClientSetup
{
    public const MISSING = 'missing';

    /** @return Collection<int, Client> */
    public static function dmClients(): Collection
    {
        return Client::query()->regular()->where('is_active', true)->whereHas('contentAccounts')->orderBy('name')->get();
    }

    public static function isDm(Client $client): bool
    {
        return ! $client->isOccasion() && $client->is_active && $client->contentAccounts()->exists();
    }

    /**
     * Every active item with this client's state.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function for(Client $client, ?Collection $items = null): Collection
    {
        $items ??= SetupItem::query()->active()->get();
        $checks = ClientSetupCheck::query()->where('client_id', $client->id)->with('checkedBy:id,name')->get()->keyBy('setup_item_id');
        $auto = self::autoState($client);

        return $items->map(function (SetupItem $item) use ($checks, $auto) {
            $check = $checks->get($item->id);
            $status = match (true) {
                $check?->status === ClientSetupCheck::NOT_NEEDED => ClientSetupCheck::NOT_NEEDED,
                $item->isAuto() => ($auto[$item->key] ?? false) ? ClientSetupCheck::DONE : self::MISSING,
                $check?->status === ClientSetupCheck::DONE => ClientSetupCheck::DONE,
                default => self::MISSING,
            };

            return [
                'item' => $item,
                'status' => $status,
                'auto' => $item->isAuto(),
                'note' => $check?->note,
                'link' => $check?->link,
                'by' => $check?->checkedBy?->name,
                'at' => $check?->checked_at,
            ];
        });
    }

    /** @return array{done: int, total: int, missing: int} items not needed are left out of the total */
    public static function progress(Collection $rows): array
    {
        $counted = $rows->where('status', '!=', ClientSetupCheck::NOT_NEEDED);
        $done = $counted->where('status', ClientSetupCheck::DONE)->count();

        return ['done' => $done, 'total' => $counted->count(), 'missing' => $counted->count() - $done];
    }

    /**
     * Every DM client with its rows and progress, the least set up first.
     *
     * @return Collection<int, array{client: Client, rows: Collection, progress: array}>
     */
    public static function board(): Collection
    {
        $items = SetupItem::query()->active()->get();

        return self::dmClients()
            ->map(function (Client $client) use ($items) {
                $rows = self::for($client, $items);

                return ['client' => $client, 'rows' => $rows, 'progress' => self::progress($rows)];
            })
            ->sortBy([fn ($a, $b) => $b['progress']['missing'] <=> $a['progress']['missing'], fn ($a, $b) => strcmp($a['client']->name, $b['client']->name)])
            ->values();
    }

    /** DM clients with at least one mandatory item still missing. */
    public static function incompleteCount(): int
    {
        return self::board()->filter(fn (array $r) => $r['progress']['missing'] > 0)->count();
    }

    /** @return array<string, bool> what the portal can tell by itself */
    private static function autoState(Client $client): array
    {
        return [
            'instagram' => SocialAccount::query()->where('client_id', $client->id)
                ->where('platform', SocialAccount::PLATFORM_INSTAGRAM)->whereNotNull('access_token')->exists(),
            'brand_brief' => ClientBrief::query()->where('client_id', $client->id)->where('status', ClientBrief::STATUS_SUBMITTED)->exists(),
            'logo' => filled($client->logo_path),
            'credentials' => $client->credentials()->exists(),
        ];
    }
}
