<?php

namespace App\Services\Insights;

use App\Models\Client;
use App\Models\ClientContentTarget;
use App\Models\Script;
use App\Models\TaxonomyTerm;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Whether the studio is actually writing the mix it planned, and what it
 * wrote when nobody planned anything.
 *
 * Two different questions share this screen on purpose. The studio-wide
 * breakdown answers "what have we been making" for every script, tagged or
 * not planned for -- useful on its own, since most of the 462 scripts this
 * shipped with were tagged from their titles, never from a plan. The
 * per-client table only ever answers "did we hit the number we promised",
 * and says nothing about a client with no target set for the period --
 * that is a client nobody has planned for yet, not a client at zero.
 */
final class ContentMix
{
    /** @return array{styles: Collection, purposes: Collection, clients: Collection} */
    public static function between(Carbon $from, Carbon $to): array
    {
        $scripts = Script::query()
            ->whereBetween('created_at', [$from, $to])
            ->get(['id', 'client_id', 'content_style_id', 'content_purpose_id']);

        return [
            'styles' => self::breakdown($scripts, 'content_style_id', TaxonomyTerm::TYPE_CONTENT_STYLE),
            'purposes' => self::breakdown($scripts, 'content_purpose_id', TaxonomyTerm::TYPE_CONTENT_PURPOSE),
            'clients' => self::clientPlans($from, $to, $scripts),
        ];
    }

    /** @return Collection<int, array{name: string, count: int}> */
    private static function breakdown(Collection $scripts, string $column, string $type): Collection
    {
        $names = TaxonomyTerm::ofType($type)->pluck('name', 'id');

        return $scripts
            ->whereNotNull($column)
            ->countBy($column)
            ->map(fn (int $count, int $termId) => ['name' => $names->get($termId, 'Unknown'), 'count' => $count])
            ->values()
            ->sortByDesc('count')
            ->values();
    }

    /**
     * One row per client that has a target somewhere in the period, each
     * carrying its purposes' target vs. actual. A month range reads one
     * row of ClientContentTarget per purpose; a year range sums every
     * month that has one, so a client only planned for half the year isn't
     * reported as having missed the other half.
     *
     * @return Collection<int, array{client_id: int, name: string, rows: Collection, on_track: bool}>
     */
    private static function clientPlans(Carbon $from, Carbon $to, Collection $scripts): Collection
    {
        $targets = ClientContentTarget::query()
            ->whereBetween('month', [$from->copy()->startOfMonth(), $to->copy()->startOfMonth()])
            ->get();

        if ($targets->isEmpty()) {
            return collect();
        }

        $purposeNames = TaxonomyTerm::ofType(TaxonomyTerm::TYPE_CONTENT_PURPOSE)->pluck('name', 'id');

        $actuals = $scripts
            ->whereNotNull('content_purpose_id')
            ->whereNotNull('client_id')
            ->groupBy('client_id')
            ->map(fn (Collection $group) => $group->countBy('content_purpose_id'));

        $clients = Client::query()
            ->whereIn('id', $targets->pluck('client_id')->unique())
            ->get(['id', 'name'])
            ->keyBy('id');

        return $targets
            ->groupBy('client_id')
            ->map(function (Collection $clientTargets, int $clientId) use ($purposeNames, $actuals, $clients) {
                $rows = $clientTargets
                    ->groupBy('content_purpose_id')
                    ->map(function (Collection $rows, int $purposeId) use ($purposeNames, $actuals, $clientId) {
                        $target = (int) $rows->sum('target_count');

                        return [
                            'purpose' => $purposeNames->get($purposeId, 'Unknown'),
                            'target' => $target,
                            'actual' => (int) ($actuals->get($clientId)?->get($purposeId) ?? 0),
                        ];
                    })
                    ->values();

                return [
                    'client_id' => $clientId,
                    'name' => $clients->get($clientId)?->name ?? 'Unknown client',
                    'rows' => $rows,
                    'on_track' => $rows->every(fn (array $row) => $row['actual'] >= $row['target']),
                ];
            })
            ->sortBy('name')
            ->values();
    }
}
