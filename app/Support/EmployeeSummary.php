<?php

namespace App\Support;

use App\Models\Leave;
use App\Models\TimesheetEntry;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The employee details page: who the person is, and month by month and day
 * by day what they did -- attendance, hours, and finished videos.
 *
 * A finished video is an editing card that is completed AND posted or
 * delivered to the client -- in Notion or on the portal board. Cards still in editing, in review
 * or approved-but-not-posted are not counted.
 */
class EmployeeSummary
{
    public static function for(User $user): array
    {
        $joined = AttendanceBook::joinedOn($user);
        $since = collect([AttendanceBook::recordsFrom(), $joined])->filter()->max();
        $all = $since ? AttendanceBook::summary(AttendanceBook::days($user, $since, today())) : AttendanceBook::summary(collect());
        $counted = $all['present'] + $all['absent'];

        // Month-by-month history from when records start (at most 12 months).
        $from = collect([$since, today()->subMonths(11)->startOfMonth()])->filter()->max()?->copy()->startOfMonth() ?? today()->startOfMonth();
        $book = AttendanceBook::days($user, $from, today());
        $videosByMonth = self::finished($user, $from, null)->countBy(fn ($v) => $v->day->format('Y-m'));
        $hoursByMonth = TimesheetEntry::where('user_id', $user->id)->where('status', '!=', TimesheetEntry::STATUS_CANCELLED)
            ->where('worked_on', '>=', $from->toDateString())->get(['worked_on', 'minutes'])
            ->groupBy(fn ($e) => Carbon::parse($e->worked_on)->format('Y-m'))->map(fn ($g) => (int) $g->sum('minutes'));

        $history = $book->groupBy(fn ($d) => $d['date']->format('Y-m'))->map(function ($days, $key) use ($videosByMonth, $hoursByMonth) {
            $s = AttendanceBook::summary($days);
            $n = $s['present'] + $s['absent'];

            return [
                'month' => Carbon::parse($key.'-01'),
                'present' => $s['present'], 'absent' => $s['absent'], 'leave' => $s['leave'],
                'rate' => $n > 0 ? (int) round($s['present'] / $n * 100) : null,
                'videos' => $videosByMonth->get($key, 0),
                'hours' => intdiv($hoursByMonth->get($key, 0), 60),
            ];
        })->reverse()->values();

        return [
            'joined' => $joined,
            'since' => $since,
            'tenure' => $joined ? self::tenure($joined) : null,
            'rate' => $counted > 0 ? (int) round($all['present'] / $counted * 100) : null,
            'all' => $all,
            'videosTotal' => self::finished($user, null, null)->count(),
            'months' => [
                'this' => self::month($user, today()->startOfMonth()),
                'last' => self::month($user, today()->subMonthNoOverflow()->startOfMonth()),
            ],
            'history' => $history,
            'scorecard' => Scorecard::for($user, Scorecard::lastMonth()),
            'trend' => collect(range(5, 1))->map(fn ($i) => Scorecard::for($user, now()->subMonthsNoOverflow($i)->startOfMonth()))
                ->filter(fn ($c) => $c['max'] > 0)->values(),
            'leaves' => Leave::where('user_id', $user->id)->latest('from_date')->limit(8)->get(),
        ];
    }

    /** One month, day by day: attendance, hours and finished videos. */
    public static function month(User $user, Carbon $month): array
    {
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();
        $book = AttendanceBook::days($user, $start, $end);
        $videos = self::finished($user, $start, $end->copy()->endOfDay())->groupBy(fn ($v) => $v->day->toDateString());

        $days = $book->map(fn ($d, $key) => $d + ['videos' => $videos->get($key, collect())])->values();
        $all = $videos->flatten(1);
        $s = AttendanceBook::summary($book);
        $best = $days->sortByDesc(fn ($d) => $d['videos']->count())->first();

        return [
            'month' => $start,
            'current' => $start->isSameMonth(today()),
            'days' => $days,
            'present' => $s['present'], 'absent' => $s['absent'], 'leave' => $s['leave'],
            'hours' => intdiv((int) $book->sum('minutes'), 60),
            'videos' => $all->count(),
            'posted' => $all->where('kind', '!=', Todo::KIND_DELIVERED)->count(),
            'delivered' => $all->where('kind', Todo::KIND_DELIVERED)->count(),
            'perDay' => $s['present'] > 0 ? round($all->count() / $s['present'], 1) : null,
            'best' => $best && $best['videos']->isNotEmpty() ? $best : null,
            'peak' => max(1, $days->max(fn ($d) => $d['videos']->count())),
            'shared' => $all->where('shared', true)->count(),
            'byClient' => $all->groupBy(fn ($v) => $v->client ?: 'No client')->map->count()->sortDesc(),
        ];
    }

    /** Notion editor spellings that are not the person's first name. */
    private const ALIASES = ['nithis' => 'nitis', 'keerthi' => 'keerthivasan'];

    /**
     * Every finished video credited to this person, oldest first, from both
     * places videos are tracked:
     *  - Notion planners (the full history): status Published or Delivered,
     *    on its published date, credited through the Editor field. A cell
     *    naming two editors counts for both and is marked shared. A Reel and
     *    its YouTube copy (same title, same day) are one video.
     *  - Portal editing cards that are completed and posted or delivered,
     *    unless already counted through their linked Notion item.
     *
     * @return Collection<int, object{title: string, client: ?string, kind: string, day: Carbon, url: ?string, shared: bool}>
     */
    public static function finished(User $user, ?Carbon $from, ?Carbon $to): Collection
    {
        $me = self::key($user->name);
        // Nothing dated after today counts: a future-dated "Published" row is planned, not finished.
        $to = ($to === null || $to->gt(today()->endOfDay())) ? today()->endOfDay() : $to;

        $notion = DB::table('content_items')
            ->whereIn('status', ['Published', 'Delivered'])->whereNotNull('published_date')->whereNotNull('editor')
            ->where('published_date', '<=', $to->toDateString())
            ->when($from, fn ($q) => $q->where('published_date', '>=', $from->toDateString()))
            ->get(['id', 'title', 'venture', 'source', 'status', 'published_date', 'notion_url', 'editor'])
            ->map(function ($i) use ($me) {
                $names = collect(explode(',', (string) $i->editor))->map(fn ($n) => self::key($n))->filter()->unique();

                return $names->contains($me) ? (object) [
                    'notion_id' => $i->id,
                    'title' => trim((string) $i->title) ?: 'Untitled',
                    'client' => $i->venture ?: null,
                    'kind' => $i->status === 'Delivered' ? Todo::KIND_DELIVERED : $i->source,
                    'day' => Carbon::parse($i->published_date)->startOfDay(),
                    'url' => $i->notion_url,
                    'shared' => $names->count() > 1,
                ] : null;
            })->filter()
            // One video per title per day: the Reel and its YouTube copy are one cut.
            ->groupBy(fn ($v) => mb_strtolower($v->title).'|'.$v->day->toDateString())
            ->map(fn ($g) => $g->sortBy(fn ($v) => $v->kind === 'youtube' ? 1 : 0)->first())
            ->values();

        $counted = $notion->pluck('notion_id')->all();
        $portal = DB::table('todos')->leftJoin('clients', 'clients.id', '=', 'todos.client_id')
            ->where('todos.user_id', $user->id)->where('todos.board', Todo::BOARD_EDITING)
            ->where('todos.status', Todo::STATUS_COMPLETED)->whereNotNull('todos.posted_at')
            ->where('todos.posted_at', '<=', $to)
            ->when($from, fn ($q) => $q->where('todos.posted_at', '>=', $from))
            ->get(['todos.title', 'todos.kind', 'todos.posted_at', 'todos.post_url', 'todos.content_item_id', 'clients.name as client'])
            ->reject(fn ($t) => $t->content_item_id && in_array($t->content_item_id, $counted))
            ->map(fn ($t) => (object) [
                'notion_id' => null,
                'title' => $t->title,
                'client' => $t->client,
                'kind' => $t->kind,
                'day' => Carbon::parse($t->posted_at)->startOfDay(),
                'url' => $t->post_url,
                'shared' => false,
            ]);

        return $notion->concat($portal)->sortBy(fn ($v) => $v->day->timestamp)->values();
    }

    private static function key(string $name): string
    {
        $k = mb_strtolower(explode(' ', trim($name))[0]);

        return self::ALIASES[$k] ?? $k;
    }

    private static function tenure(Carbon $joined): string
    {
        $diff = $joined->diff(today());
        $parts = array_filter([$diff->y ? $diff->y.' yr' : null, $diff->m ? $diff->m.' mo' : null]);

        return $parts ? implode(' ', $parts) : $diff->days.' days';
    }
}
