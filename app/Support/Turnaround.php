<?php

namespace App\Support;

use App\Models\Todo;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * How long a video takes from shoot to posted, stage by stage, and which
 * videos are sitting in a stage right now.
 *
 * Nothing new is recorded to answer it. The stages come from dates the portal
 * already keeps on an editing card (todos, board=editing):
 *   shot        the content item's Notion shoot: the portal booking's start
 *               if it was booked here, else the Notion shoot date
 *   card        todos.created_at -- the video landed on an editor's board
 *   first cut   the first review_videos upload for the card
 *   ready       todos.ready_at, or the approval if ready_at was never set
 *   posted      todos.posted_at
 * A stage with either end missing is left out of that stage's numbers rather
 * than guessed. Medians, not averages: one reel parked for a month would
 * otherwise drag every figure.
 */
class Turnaround
{
    public const STAGES = [
        'shoot_to_card' => ['Shoot → on editor\'s board', 'shot', 'card'],
        'card_to_cut' => ['Board → first cut', 'card', 'cut'],
        'cut_to_ready' => ['First cut → approved', 'cut', 'ready'],
        'ready_to_posted' => ['Approved → posted', 'ready', 'posted'],
    ];

    private const KINDS = ['reel', 'post'];

    /**
     * Videos posted between the two dates, each with its stage dates and
     * hours.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function posted(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $cards = self::cards()
            ->whereNotNull('t.posted_at')
            ->whereBetween('t.posted_at', [$from, $to])
            ->get();

        return self::withStages($cards);
    }

    /**
     * Per stage: median hours, how many videos it is based on.
     *
     * @return array<string, array{label: string, median: ?float, count: int}>
     */
    public static function summary(Collection $videos): array
    {
        $out = [];
        foreach (self::STAGES as $key => [$label]) {
            $hours = $videos->pluck('hours.'.$key)->filter(fn ($h) => $h !== null)->values();
            $out[$key] = ['label' => $label, 'median' => self::median($hours), 'count' => $hours->count()];
        }

        $total = $videos->pluck('hours.total')->filter(fn ($h) => $h !== null)->values();
        $out['total'] = ['label' => 'Board → posted', 'median' => self::median($total), 'count' => $total->count()];

        $whole = $videos->pluck('hours.shoot_total')->filter(fn ($h) => $h !== null)->values();
        $out['shoot_total'] = ['label' => 'Shoot → posted', 'median' => self::median($whole), 'count' => $whole->count()];

        return $out;
    }

    /**
     * The same summary for each group (editor or client), slowest first.
     *
     * @return Collection<int, array{name: string, videos: int, stages: array}>
     */
    public static function by(Collection $videos, string $key): Collection
    {
        return $videos->groupBy($key)
            ->map(fn (Collection $group, $name) => [
                'name' => $name === '' ? '—' : (string) $name,
                'videos' => $group->count(),
                'stages' => self::summary($group),
            ])
            ->sortByDesc(fn ($row) => $row['stages']['total']['median'] ?? -1)
            ->values();
    }

    /**
     * Cards not posted yet, with the stage each one is in and since when,
     * longest wait first. Cards older than 60 days are left out: those are
     * old rows nobody closed, not videos in progress.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function waiting(CarbonInterface $now): Collection
    {
        $cards = self::cards()
            ->whereNull('t.posted_at')
            ->where('t.status', '!=', Todo::STATUS_CANCELLED)
            ->where('t.created_at', '>=', $now->copy()->subDays(60))
            ->get();

        return self::withStages($cards)
            ->map(function (array $v) use ($now) {
                $d = $v['dates'];
                if ($d['ready']) {
                    [$stage, $since] = ['Approved, not posted', $d['ready']];
                } elseif ($v['last_cut_status'] === 'changes') {
                    [$stage, $since] = ['Changes asked', $v['last_cut_at']];
                } elseif ($d['cut']) {
                    [$stage, $since] = ['Cut waiting for review', $v['last_cut_at']];
                } else {
                    [$stage, $since] = ['No cut yet', $d['card']];
                }

                return $v + ['stage' => $stage, 'since' => $since, 'waiting_hours' => $since ? $since->diffInHours($now) : null];
            })
            ->sortByDesc('waiting_hours')
            ->values();
    }

    public static function human(?float $hours): string
    {
        if ($hours === null) {
            return '—';
        }
        if ($hours < 1) {
            return '<1h';
        }
        if ($hours < 48) {
            return round($hours).'h';
        }

        return round($hours / 24, 1).'d';
    }

    private static function cards()
    {
        return DB::table('todos as t')
            ->leftJoin('users as u', 'u.id', '=', 't.user_id')
            ->leftJoin('clients as c', 'c.id', '=', 't.client_id')
            ->leftJoin('content_items as ci', 'ci.id', '=', 't.content_item_id')
            ->where('t.board', 'editing')
            ->whereIn('t.kind', self::KINDS)
            ->select([
                't.id', 't.title', 't.kind', 't.status', 't.created_at', 't.ready_at', 't.posted_at',
                'u.name as editor', 'c.name as client', 'ci.notion_shoot_id',
            ]);
    }

    private static function withStages(Collection $cards): Collection
    {
        if ($cards->isEmpty()) {
            return collect();
        }

        $cuts = DB::table('review_videos')
            ->whereIn('todo_id', $cards->pluck('id'))
            ->orderBy('created_at')
            ->get(['todo_id', 'status', 'reviewed_at', 'created_at'])
            ->groupBy('todo_id');

        // A Notion shoot can be booked twice in the portal (a moved shoot);
        // the earliest live booking is when it was shot. Unbooked ones fall
        // back to the date on the Notion page.
        $ids = $cards->pluck('notion_shoot_id')->filter()->unique();
        $booked = DB::table('shoots')
            ->whereIn('notion_shoot_id', $ids)
            ->whereNull('cancelled_at')
            ->groupBy('notion_shoot_id')
            ->selectRaw('notion_shoot_id, min(starts_at) as starts_at')
            ->pluck('starts_at', 'notion_shoot_id');
        $shoots = DB::table('notion_shoots')->whereIn('id', $ids)->whereNotNull('shoot_date')
            ->pluck('shoot_date', 'id')
            ->map(fn ($date, $id) => $booked[$id] ?? $date);

        $at = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v) : null;

        return $cards->map(function ($card) use ($cuts, $shoots, $at) {
            $versions = $cuts->get($card->id, collect());
            $approved = $versions->firstWhere('status', 'approved');
            $last = $versions->last();

            $dates = [
                'shot' => $at($card->notion_shoot_id ? ($shoots[$card->notion_shoot_id] ?? null) : null),
                'card' => $at($card->created_at),
                'cut' => $at($versions->first()?->created_at),
                'ready' => $at($card->ready_at) ?? $at($approved?->reviewed_at),
                'posted' => $at($card->posted_at),
            ];

            // A shoot "after" the card is a card made ahead of the shoot:
            // there is no wait to measure, so it is not a negative one.
            $hours = [];
            foreach (self::STAGES as $key => [, $a, $b]) {
                $hours[$key] = $dates[$a] && $dates[$b] && $dates[$b]->gte($dates[$a])
                    ? $dates[$a]->diffInMinutes($dates[$b]) / 60
                    : null;
            }
            $hours['total'] = $dates['card'] && $dates['posted'] && $dates['posted']->gte($dates['card'])
                ? $dates['card']->diffInMinutes($dates['posted']) / 60
                : null;
            $hours['shoot_total'] = $dates['shot'] && $dates['posted'] && $dates['posted']->gte($dates['shot'])
                ? $dates['shot']->diffInMinutes($dates['posted']) / 60
                : null;

            return [
                'id' => $card->id,
                'title' => $card->title,
                'kind' => $card->kind,
                'editor' => $card->editor ?? '',
                'client' => $card->client ?? '',
                'dates' => $dates,
                'hours' => $hours,
                'versions' => $versions->count(),
                'last_cut_status' => $last?->status,
                'last_cut_at' => $at($last?->created_at),
            ];
        });
    }

    private static function median(Collection $values): ?float
    {
        $n = $values->count();
        if ($n === 0) {
            return null;
        }
        $sorted = $values->sort()->values();

        return $n % 2 ? (float) $sorted[intdiv($n, 2)] : ($sorted[$n / 2 - 1] + $sorted[$n / 2]) / 2;
    }
}
