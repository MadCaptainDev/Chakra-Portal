<?php

namespace App\Support;

use App\Models\Leave;
use App\Models\MeetingSession;
use App\Models\Meeting;
use App\Models\TimesheetEntry;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Everything about one person on one page: who they are, how long they have
 * been here, their attendance month by month, their scorecard and the work
 * they have done. Read from the records the portal already keeps.
 */
class EmployeeSummary
{
    public static function for(User $user): array
    {
        $joined = AttendanceBook::joinedOn($user);
        $from = collect([AttendanceBook::recordsFrom(), $joined, today()->subMonths(11)->startOfMonth()])->filter()->max()->copy()->startOfMonth();
        $days = AttendanceBook::days($user, $from, today());
        $since = AttendanceBook::days($user, collect([AttendanceBook::recordsFrom(), $joined])->filter()->max() ?? today(), today());

        $months = $days->groupBy(fn ($d) => $d['date']->format('Y-m'))
            ->map(fn ($g, $key) => ['month' => Carbon::parse($key.'-01'), 'summary' => AttendanceBook::summary($g)])
            ->values();

        $all = AttendanceBook::summary($since);
        $counted = $all['present'] + $all['absent'];

        $minutes = fn ($q) => (int) TimesheetEntry::where('user_id', $user->id)->where('status', '!=', TimesheetEntry::STATUS_CANCELLED)->when($q, $q)->sum('minutes');

        $videos = DB::table('todos')->where('user_id', $user->id)->where('board', 'editing')
            ->whereIn('kind', ['reel', 'post', 'delivered'])->where('status', '!=', 'cancelled')
            ->where(fn ($q) => $q->whereNotNull('ready_at')->orWhereNotNull('posted_at'));

        return [
            'joined' => $joined,
            'tenure' => $joined ? self::tenure($joined) : null,
            'months' => $months,
            'all' => $all,
            'rate' => $counted > 0 ? (int) round($all['present'] / $counted * 100) : null,
            'thisMonth' => AttendanceBook::summary($days->filter(fn ($d) => $d['date']->isSameMonth(today()))),
            'hours' => [
                'total' => intdiv($minutes(null), 60),
                'month' => intdiv($minutes(fn ($q) => $q->where('worked_on', '>=', today()->startOfMonth()->toDateString())), 60),
            ],
            'videos' => [
                'total' => (clone $videos)->count(),
                'month' => (clone $videos)->where(fn ($q) => $q->where('ready_at', '>=', today()->startOfMonth())->orWhere('posted_at', '>=', today()->startOfMonth()))->count(),
            ],
            'meetings' => [
                'hosted' => MeetingSession::whereNotNull('started_at')->whereIn('meeting_id', Meeting::where('host_id', $user->id)->pluck('id'))->count(),
                'notes' => MeetingSession::where('notes_by_id', $user->id)->count(),
            ],
            'scorecard' => Scorecard::for($user, Scorecard::lastMonth()),
            'current' => Scorecard::for($user, now()),
            'trend' => collect(range(5, 1))->map(fn ($i) => Scorecard::for($user, now()->subMonthsNoOverflow($i)->startOfMonth()))
                ->filter(fn ($c) => ! $joined || $c['month']->copy()->endOfMonth()->gte($joined))->values(),
            'leaves' => Leave::where('user_id', $user->id)->latest('from_date')->limit(10)->get(),
        ];
    }

    private static function tenure(Carbon $joined): string
    {
        $diff = $joined->diff(today());
        $parts = array_filter([$diff->y ? $diff->y.' yr' : null, $diff->m ? $diff->m.' mo' : null]);

        return $parts ? implode(' ', $parts) : $diff->days.' days';
    }
}
