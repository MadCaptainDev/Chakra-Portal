<?php

namespace App\Support;

use App\Models\AttendanceLog;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\TimesheetEntry;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Attendance, worked out live from what is already recorded.
 *
 *   present        a timesheet entry that day, or an "I'm in" tap
 *   weekly off     Sunday (Monday-Saturday studio); working it earns comp off
 *   holiday        a day on the holidays list; working it earns comp off too
 *   leave/comp off an approved leave covering a working day
 *   absent         a past working day with none of the above
 *
 * Nothing before someone joined counts (users.joined_on, else their first
 * timesheet day, else their account).
 */
class AttendanceBook
{
    public const STATUS = [
        'present' => ['Present', 'bg-emerald-400', 'text-emerald-200'],
        'sunday_worked' => ['Worked Sunday (+1 comp off)', 'bg-sky-400', 'text-sky-200'],
        'holiday_worked' => ['Worked holiday (+1 comp off)', 'bg-sky-400', 'text-sky-200'],
        'leave' => ['Leave', 'bg-violet-400', 'text-violet-200'],
        'comp_off' => ['Comp off', 'bg-teal-400', 'text-teal-200'],
        'half_leave' => ['Half day leave', 'bg-violet-300', 'text-violet-200'],
        'weekly_off' => ['Sunday off', 'bg-white/15', 'text-brand-100/60'],
        'holiday' => ['Holiday', 'bg-white/25', 'text-brand-100/70'],
        'absent' => ['Absent', 'bg-red-400', 'text-red-200'],
        'today' => ['Today', 'bg-amber-400', 'text-amber-200'],
        'upcoming' => ['', 'bg-white/5', 'text-brand-100/40'],
        'not_joined' => ['Not joined yet', 'bg-transparent', 'text-brand-100/30'],
        'no_record' => ['Before portal records', 'bg-transparent', 'text-brand-100/30'],
    ];

    /** The first day the portal holds any timesheet: nothing before it is known. */
    public static function recordsFrom(): ?Carbon
    {
        $first = once(fn () => TimesheetEntry::min('worked_on'));

        return $first ? Carbon::parse($first)->startOfDay() : null;
    }

    /** One letter per day for the month grids. */
    public const LETTER = [
        'present' => 'P', 'sunday_worked' => 'P', 'holiday_worked' => 'P',
        'absent' => 'A', 'leave' => 'L', 'half_leave' => '½', 'comp_off' => 'C',
        'holiday' => 'H', 'weekly_off' => '', 'today' => '', 'upcoming' => '', 'not_joined' => '', 'no_record' => '',
    ];

        public static function joinedOn(User $user): ?Carbon
    {
        if ($user->joined_on) {
            return Carbon::parse($user->joined_on)->startOfDay();
        }
        $first = TimesheetEntry::where('user_id', $user->id)->min('worked_on');

        return $first ? Carbon::parse($first)->startOfDay() : $user->created_at?->copy()->startOfDay();
    }

    /**
     * One row per day from..to.
     *
     * @return Collection<string, array{date: Carbon, status: string, label: string, minutes: int, in_at: ?Carbon, out_at: ?Carbon, where: ?string, leave: ?Leave, holiday: ?string, pending: ?Leave}>
     */
    public static function days(User $user, Carbon $from, Carbon $to): Collection
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();
        $joined = self::joinedOn($user);
        // Attendance is only known from when the portal's timesheets begin.
        $recordsFrom = self::recordsFrom();
        $today = today();

        $minutes = TimesheetEntry::where('user_id', $user->id)
            ->where('status', '!=', TimesheetEntry::STATUS_CANCELLED)
            ->whereBetween('worked_on', [$from->toDateString(), $to->toDateString()])
            ->get(['worked_on', 'minutes'])
            ->groupBy(fn ($e) => Carbon::parse($e->worked_on)->toDateString())
            ->map(fn ($g) => (int) $g->sum('minutes'));
        $logs = AttendanceLog::where('user_id', $user->id)
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])->get()
            ->keyBy(fn ($l) => $l->day->toDateString());
        $holidays = Holiday::whereBetween('day', [$from->toDateString(), $to->toDateString()])->get()
            ->mapWithKeys(fn ($h) => [$h->day->toDateString() => $h->name]);
        $leaves = Leave::where('user_id', $user->id)->whereIn('status', [Leave::APPROVED, Leave::PENDING])
            ->where('from_date', '<=', $to->toDateString())->where('to_date', '>=', $from->toDateString())->get();

        $out = collect();
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $key = $d->toDateString();
            $log = $logs->get($key);
            $present = $minutes->has($key) || ($log && $log->in_at);
            $leave = $leaves->first(fn (Leave $l) => $l->status === Leave::APPROVED && $d->between($l->from_date, $l->to_date));
            $pending = $leaves->first(fn (Leave $l) => $l->status === Leave::PENDING && $d->between($l->from_date, $l->to_date));
            $holiday = $holidays->get($key);
            $sunday = $d->isSunday();

            $status = match (true) {
                $joined && $d->lt($joined) => 'not_joined',
                $recordsFrom && $d->lt($recordsFrom) => 'no_record',
                $present && $sunday => 'sunday_worked',
                $present && $holiday !== null => 'holiday_worked',
                $sunday => 'weekly_off',
                $holiday !== null => 'holiday',
                $leave !== null && $leave->half_day => $present ? 'present' : 'half_leave',
                $leave !== null => $leave->kind === 'comp_off' ? 'comp_off' : 'leave',
                $present => 'present',
                $d->gt($today) => 'upcoming',
                $d->eq($today) => 'today',
                default => 'absent',
            };

            $label = self::STATUS[$status][0];
            if ($status === 'leave') {
                $label = $leave->label().($leave->reason ? ': '.$leave->reason : '');
            } elseif ($status === 'holiday') {
                $label = $holiday;
            }

            $out->put($key, [
                'date' => $d->copy(), 'status' => $status, 'label' => $label,
                'minutes' => $minutes->get($key, 0),
                'in_at' => $log?->in_at, 'out_at' => $log?->out_at, 'where' => $log?->where,
                'leave' => $leave, 'holiday' => $holiday, 'pending' => $pending,
            ]);
        }

        return $out;
    }

    /** @return array<string, int|float> counts for a set of days */
    public static function summary(Collection $days): array
    {
        $c = $days->countBy('status');

        return [
            'present' => ($c['present'] ?? 0) + ($c['sunday_worked'] ?? 0) + ($c['holiday_worked'] ?? 0),
            'absent' => $c['absent'] ?? 0,
            'leave' => ($c['leave'] ?? 0) + ($c['comp_off'] ?? 0) + 0.5 * ($c['half_leave'] ?? 0),
            'comp_off' => $c['comp_off'] ?? 0,
            'extra' => ($c['sunday_worked'] ?? 0) + ($c['holiday_worked'] ?? 0),
            'working' => $days->whereIn('status', ['present', 'absent', 'leave', 'comp_off', 'half_leave', 'today'])->count(),
        ];
    }

    /**
     * Comp off: one day earned for each Sunday or holiday worked, minus the
     * comp-off days taken. All time, from joining.
     *
     * @return array{earned: int, used: float, balance: float}
     */
    public static function compOff(User $user): array
    {
        $joined = self::joinedOn($user);
        $holidays = Holiday::pluck('day')->map(fn ($d) => Carbon::parse($d)->toDateString())->flip();

        $worked = TimesheetEntry::where('user_id', $user->id)->where('status', '!=', TimesheetEntry::STATUS_CANCELLED)
            ->distinct()->pluck('worked_on')
            ->merge(AttendanceLog::where('user_id', $user->id)->whereNotNull('in_at')->pluck('day'))
            ->map(fn ($d) => Carbon::parse($d)->toDateString())->unique();

        $earned = $worked->filter(function ($d) use ($joined, $holidays) {
            $c = Carbon::parse($d);

            return (! $joined || $c->gte($joined)) && ($c->isSunday() || $holidays->has($d));
        })->count();

        $used = 0.0;
        foreach (Leave::where('user_id', $user->id)->approved()->where('kind', 'comp_off')->get() as $l) {
            for ($d = $l->from_date->copy(); $d->lte($l->to_date); $d->addDay()) {
                if (! $d->isSunday() && ! $holidays->has($d->toDateString())) {
                    $used += $l->half_day ? 0.5 : 1;
                }
            }
        }

        return ['earned' => $earned, 'used' => $used, 'balance' => $earned - $used];
    }

    /** "I'm in" / "I'm leaving" for today. */
    public static function tap(User $user, string $action, ?string $where = null, ?User $by = null): AttendanceLog
    {
        $log = AttendanceLog::firstOrNew(['user_id' => $user->id, 'day' => today()->toDateString()]);
        if ($action === 'in' && ! $log->in_at) {
            $log->in_at = now();
            $log->where = $where ?: 'office';
        }
        if ($action === 'out') {
            $log->in_at ??= now();
            $log->out_at = now();
        }
        $log->marked_by_id = $by?->id;
        $log->save();

        return $log;
    }

    /**
     * People whose attendance is kept: employees, plus anyone else who has
     * actually logged a timesheet. An admin who never logs one is not
     * "absent" every day.
     */
    public static function people(): Collection
    {
        $loggers = TimesheetEntry::query()->distinct()->pluck('user_id');

        return User::query()->where('role', '!=', User::ROLE_CLIENT)
            ->where(fn ($q) => $q->where('role', User::ROLE_EMPLOYEE)->orWhereIn('id', $loggers))
            ->orderBy('name')->get();
    }
}
