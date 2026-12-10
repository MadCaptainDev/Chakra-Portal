<?php

namespace App\Support;

use App\Models\Leave;
use App\Models\TimesheetEntry;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The employee details page: who the person is, and month by month and day
 * by day what they did -- attendance, hours, and finished videos.
 *
 * Videos come from CompletedVideos: Instagram planners only, editing
 * completed (Ready, Posted or Delivered), on the day it was completed, one
 * owner each. Videos this person only helped on are shown, never counted.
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
        $owned = CompletedVideos::forUser($user, $from)['owned'];
        $videosByMonth = $owned->where('type', 'video')->countBy(fn ($v) => $v->day->format('Y-m'));
        $picturesByMonth = $owned->where('type', 'picture')->countBy(fn ($v) => $v->day->format('Y-m'));
        $shootsByMonth = Scorecard::shoots($user, $from->toDateString(), today()->toDateString())
            ->countBy(fn ($x) => substr((string) $x->starts_at, 0, 7));
        $hoursByMonth = TimesheetEntry::where('user_id', $user->id)->where('status', '!=', TimesheetEntry::STATUS_CANCELLED)
            ->where('worked_on', '>=', $from->toDateString())->get(['worked_on', 'minutes'])
            ->groupBy(fn ($e) => Carbon::parse($e->worked_on)->format('Y-m'))->map(fn ($g) => (int) $g->sum('minutes'));

        $history = $book->groupBy(fn ($d) => $d['date']->format('Y-m'))->map(function ($days, $key) use ($videosByMonth, $picturesByMonth, $shootsByMonth, $hoursByMonth) {
            $s = AttendanceBook::summary($days);
            $n = $s['present'] + $s['absent'];

            return [
                'month' => Carbon::parse($key.'-01'),
                'present' => $s['present'], 'absent' => $s['absent'], 'leave' => $s['leave'],
                'rate' => $n > 0 ? (int) round($s['present'] / $n * 100) : null,
                'videos' => $videosByMonth->get($key, 0),
                'pictures' => $picturesByMonth->get($key, 0),
                'shoots' => $shootsByMonth->get($key, 0),
                'hours' => intdiv($hoursByMonth->get($key, 0), 60),
            ];
        })->reverse()->values();

        return [
            'joined' => $joined,
            'since' => $since,
            'tenure' => $joined ? self::tenure($joined) : null,
            'rate' => $counted > 0 ? (int) round($all['present'] / $counted * 100) : null,
            'all' => $all,
            'videosTotal' => CompletedVideos::forUser($user)['owned']->where('type', 'video')->count(),
            'picturesTotal' => CompletedVideos::forUser($user)['owned']->where('type', 'picture')->count(),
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
        $mine = CompletedVideos::forUser($user, $start, $end->copy()->endOfDay());
        $videos = $mine['owned']->where('type', 'video')->groupBy(fn ($v) => $v->day->toDateString());
        $pictures = $mine['owned']->where('type', 'picture')->groupBy(fn ($v) => $v->day->toDateString());
        $helped = $mine['helped']->groupBy(fn ($v) => $v->day->toDateString());
        $shoots = Scorecard::shoots($user, $start->toDateString(), $end->toDateString())
            ->groupBy(fn ($x) => substr((string) $x->starts_at, 0, 10));

        $days = $book->map(fn ($d, $key) => $d + ['videos' => $videos->get($key, collect()), 'pictures' => $pictures->get($key, collect()), 'helped' => $helped->get($key, collect()), 'shoots' => $shoots->get($key, collect())])->values();
        $all = $mine['owned']->where('type', 'video');
        $s = AttendanceBook::summary($book);
        $best = $days->sortByDesc(fn ($d) => $d['videos']->count())->first();

        return [
            'month' => $start,
            'current' => $start->isSameMonth(today()),
            'days' => $days,
            'present' => $s['present'], 'absent' => $s['absent'], 'leave' => $s['leave'],
            'hours' => intdiv((int) $book->sum('minutes'), 60),
            'videos' => $all->count(),
            'posted' => $all->where('state', 'posted')->count(),
            'delivered' => $all->where('state', 'delivered')->count(),
            'ready' => $all->where('state', 'ready')->count(),
            'helped' => $mine['helped']->count(),
            'pictures' => $mine['owned']->where('type', 'picture')->count(),
            'shoots' => $shoots->flatten(1)->count(),
            'perDay' => $s['present'] > 0 ? round($all->count() / $s['present'], 1) : null,
            'best' => $best && $best['videos']->isNotEmpty() ? $best : null,
            'peak' => max(1, $days->max(fn ($d) => $d['videos']->count())),
            'byClient' => $all->groupBy(fn ($v) => $v->client ?: 'No client')->map->count()->sortDesc(),
        ];
    }

    private static function tenure(Carbon $joined): string
    {
        $diff = $joined->diff(today());
        $parts = array_filter([$diff->y ? $diff->y.' yr' : null, $diff->m ? $diff->m.' mo' : null]);

        return $parts ? implode(' ', $parts) : $diff->days.' days';
    }
}
