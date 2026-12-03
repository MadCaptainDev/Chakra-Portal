<?php

namespace App\Services\Insights;

use App\Models\Client;
use App\Models\ClientContentTarget;
use App\Models\Script;
use App\Models\SocialAccount;
use App\Models\TaxonomyTerm;
use App\Services\Instagram\InstagramReportData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Per client, not studio-wide: what got written, whether the plan (if any)
 * was hit, and how the account actually performed in the same window.
 *
 * The first version of this report summed everything into one studio total,
 * which answered "what's our overall style mix" but nothing a person
 * actually asks day to day -- "is Riya's mix working", "did Surya's hit
 * their plan". Instagram numbers come from the same cached insights the
 * instagram_performance tool and the Insights screen already read
 * (InstagramReportData) -- nothing new is synced to build this.
 */
final class ContentMix
{
    /**
     * One row per client with any script in the period or a target set for
     * it. A client with neither simply isn't a row here -- silence, not a
     * row of zeroes, since there is nothing to say about a client nobody
     * wrote for or planned for this period.
     *
     * @return Collection<int, array{
     *     client_id: int, name: string, styles: Collection, purposes: Collection,
     *     on_track: ?bool, instagram: ?array,
     * }>
     */
    public static function between(Carbon $from, Carbon $to): Collection
    {
        $scripts = Script::query()
            ->whereBetween('created_at', [$from, $to])
            ->whereNotNull('client_id')
            ->get(['id', 'client_id', 'content_style_id', 'content_purpose_id']);

        $targets = ClientContentTarget::query()
            ->whereBetween('month', [$from->copy()->startOfMonth(), $to->copy()->startOfMonth()])
            ->get();

        $clientIds = $scripts->pluck('client_id')->merge($targets->pluck('client_id'))->unique();

        if ($clientIds->isEmpty()) {
            return collect();
        }

        $styleNames = TaxonomyTerm::ofType(TaxonomyTerm::TYPE_CONTENT_STYLE)->pluck('name', 'id');
        $purposeNames = TaxonomyTerm::ofType(TaxonomyTerm::TYPE_CONTENT_PURPOSE)->pluck('name', 'id');

        $clients = Client::query()
            ->whereIn('id', $clientIds)
            ->with(['socialAccounts' => fn ($q) => $q->forPlatform(SocialAccount::PLATFORM_INSTAGRAM)])
            ->get()
            ->keyBy('id');

        $scriptsByClient = $scripts->groupBy('client_id');
        $targetsByClient = $targets->groupBy('client_id');

        return $clientIds
            ->map(fn (int $clientId) => self::row(
                $clientId, $clients->get($clientId),
                $scriptsByClient->get($clientId, collect()),
                $targetsByClient->get($clientId, collect()),
                $styleNames, $purposeNames, $from, $to,
            ))
            // Busiest or best-reaching client first -- a client with neither
            // a script nor a connected account this period wouldn't be a row
            // at all, so zero here just means "sort it last", not "ignore".
            ->sortByDesc(fn (array $row) => $row['instagram']['reach'] ?? 0)
            ->values();
    }

    /** @return array{client_id: int, name: string, styles: Collection, purposes: Collection, on_track: ?bool, instagram: ?array} */
    private static function row(
        int $clientId,
        ?Client $client,
        Collection $clientScripts,
        Collection $clientTargets,
        Collection $styleNames,
        Collection $purposeNames,
        Carbon $from,
        Carbon $to,
    ): array {
        $styles = $clientScripts
            ->whereNotNull('content_style_id')
            ->countBy('content_style_id')
            ->map(fn (int $count, int $id) => ['name' => $styleNames->get($id, 'Unknown'), 'count' => $count])
            ->sortByDesc('count')
            ->values();

        $actuals = $clientScripts->whereNotNull('content_purpose_id')->countBy('content_purpose_id');

        // With a target set, the purpose list IS the plan, target alongside
        // actual. With none, it falls back to a plain count of what was
        // written -- a client nobody has planned for still shows its mix.
        $purposes = $clientTargets->isEmpty()
            ? $actuals->map(fn (int $count, int $id) => ['purpose' => $purposeNames->get($id, 'Unknown'), 'target' => null, 'actual' => $count])->values()
            : $clientTargets->groupBy('content_purpose_id')
                ->map(fn (Collection $rows, int $purposeId) => [
                    'purpose' => $purposeNames->get($purposeId, 'Unknown'),
                    'target' => (int) $rows->sum('target_count'),
                    'actual' => (int) ($actuals->get($purposeId) ?? 0),
                ])
                ->values();

        $account = $client?->socialAccounts->first();

        return [
            'client_id' => $clientId,
            'name' => $client?->name ?? 'Unknown client',
            'styles' => $styles,
            'purposes' => $purposes,
            'on_track' => $clientTargets->isEmpty() ? null : $purposes->every(fn (array $row) => $row['actual'] >= $row['target']),
            'instagram' => $account ? InstagramReportData::overview($account, $from, $to) : null,
        ];
    }
}
