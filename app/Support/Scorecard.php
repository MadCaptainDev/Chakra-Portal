<?php

namespace App\Support;

use App\Models\EmployeeRecognition;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * An employee's traffic light for one month: four things, 5 points each.
 *
 *   Attendance          working days with work logged
 *   Timesheet on time   logged on the day, not backdated (minus 1 per rejected day)
 *   Delivered on time   editing cards ready by their due date
 *   Approved first time first cuts approved without changes asked
 *
 * Read from records the portal already keeps -- nothing to fill in. A
 * measure with too little to judge (fewer than 3 cards or cuts) is shown as
 * "not enough work to score" and left out of the total, so someone who did
 * not edit that month is not marked down for it.
 *
 * Light: 80%+ of the points available green, 60%+ amber, else red.
 */
class Scorecard
{
    public const MAX = 5;

    private const MIN_SAMPLE = 3;

    public const LIGHTS = [
        'green' => ['Green', 'On track'],
        'amber' => ['Amber', 'Needs attention'],
        'red' => ['Red', 'Off track'],
        'none' => ['—', 'Nothing to score yet'],
    ];

    /** @return array{month: Carbon, categories: array<string, array>, total: int, max: int, pct: ?int, light: string} */
    public static function for(User $user, Carbon $month): array
    {
        $month = $month->copy()->startOfMonth();
        $from = $month->toDateString();
        $to = $month->copy()->endOfMonth()->toDateString();

        $cats = [
            'attendance' => self::attendance($user, $month),
            'timesheet' => self::timesheet($user, $month, $from, $to),
            'delivery' => self::delivery($user, $from, $to),
            'quality' => self::quality($user, $from, $to),
        ];

        $scored = array_filter($cats, fn ($c) => $c['score'] !== null);
        $total = array_sum(array_column($scored, 'score'));
        $max = count($scored) * self::MAX;
        $pct = $max > 0 ? (int) round($total / $max * 100) : null;

        return [
            'month' => $month,
            'categories' => $cats,
            'total' => $total,
            'max' => $max,
            'pct' => $pct,
            'light' => match (true) {
                $pct === null => 'none',
                $pct >= 80 => 'green',
                $pct >= 60 => 'amber',
                default => 'red',
            },
        ];
    }

    /** The month the score is "for": last month, as the studio agreed. */
    public static function lastMonth(): Carbon
    {
        return now()->subMonthNoOverflow()->startOfMonth();
    }

    /**
     * Working days this person was expected and logged nothing. Two days do
     * not count: days before they started (their first timesheet entry, or
     * their account if later) and days nobody on the team logged anything --
     * the studio was closed, a holiday, not an absence.
     *
     * @return array{expected: \Illuminate\Support\Collection, absent: \Illuminate\Support\Collection}
     */
    public static function days(User $user, Carbon $month): array
    {
        $first = DB::table('timesheet_entries')->where('user_id', $user->id)->min('worked_on');
        $start = collect([$first ? Carbon::parse($first) : null, $user->created_at?->copy()])->filter()->min()?->startOfDay();

        $teamDays = DB::table('timesheet_entries')
            ->where('status', '!=', \App\Models\TimesheetEntry::STATUS_CANCELLED)
            ->whereBetween('worked_on', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->distinct()->pluck('worked_on')->map(fn ($d) => substr((string) $d, 0, 10))->flip();

        $expected = Attendance::workingDaysSoFar($month)
            ->filter(fn (Carbon $d) => (! $start || $d->gte($start)) && $teamDays->has($d->toDateString()))
            ->values();

        $absentAll = Attendance::absencesFor($user, $month)->map->toDateString()->flip();
        $absent = $expected->filter(fn (Carbon $d) => $absentAll->has($d->toDateString()))->values();

        return ['expected' => $expected, 'absent' => $absent];
    }

    private static function attendance(User $user, Carbon $month): array
    {
        ['expected' => $expected, 'absent' => $absent] = self::days($user, $month);
        $days = $expected->count();
        $present = $days - $absent->count();

        if ($days === 0) {
            return self::cat('Attendance', null, 'No working days yet');
        }

        $ratio = $present / $days;
        $score = match (true) {
            $ratio >= 0.96 => 5,
            $ratio >= 0.92 => 4,
            $ratio >= 0.88 => 3,
            $ratio >= 0.80 => 2,
            $ratio >= 0.70 => 1,
            default => 0,
        };

        $why = "Worked {$present} of {$days} working days";
        if ($absent->isNotEmpty()) {
            $why .= '. Nothing logged on '.$absent->take(6)->map(fn ($d) => $d->format('j M'))->implode(', ').($absent->count() > 6 ? ' and '.($absent->count() - 6).' more' : '');
        }

        return self::cat('Attendance', $score, $why);
    }

    private static function timesheet(User $user, Carbon $month, string $from, string $to): array
    {
        ['expected' => $expected, 'absent' => $absent] = self::days($user, $month);
        $logged = $expected->count() - $absent->count();
        if ($logged <= 0) {
            return self::cat('Timesheet on time', null, 'No days logged');
        }

        $onTime = EmployeeRecognition::query()->where('user_id', $user->id)
            ->where('kind', EmployeeRecognition::KIND_TIMESHEET_ON_TIME)
            ->whereBetween('earned_on', [$from, $to])->count();
        $rejected = DB::table('timesheet_days')->where('user_id', $user->id)
            ->where('review_state', 'rejected')->whereBetween('worked_on', [$from, $to])->count();

        $onTime = min($onTime, $logged);
        $score = max(0, (int) round(self::MAX * $onTime / $logged) - $rejected);

        $why = "Logged on the day {$onTime} of {$logged} days";
        if ($rejected > 0) {
            $why .= " · {$rejected} ".($rejected === 1 ? 'day' : 'days').' sent back (−'.$rejected.')';
        }

        return self::cat('Timesheet on time', $score, $why);
    }

    private static function delivery(User $user, string $from, string $to): array
    {
        $cards = DB::table('todos')->where('user_id', $user->id)->where('board', 'editing')
            ->whereIn('kind', ['reel', 'post', 'delivered'])->where('status', '!=', 'cancelled')
            ->whereBetween('due_on', [$from, $to])
            ->get(['due_on', 'ready_at', 'posted_at']);

        if ($cards->count() < self::MIN_SAMPLE) {
            return self::cat('Delivered on time', null, 'Not enough videos due to score ('.$cards->count().')');
        }

        $onTime = $cards->filter(function ($c) {
            $done = $c->ready_at ?? $c->posted_at;

            return $done && substr((string) $done, 0, 10) <= (string) $c->due_on;
        })->count();

        return self::cat('Delivered on time', (int) round(self::MAX * $onTime / $cards->count()),
            "{$onTime} of {$cards->count()} videos ready by their due date");
    }

    private static function quality(User $user, string $from, string $to): array
    {
        $cuts = DB::table('review_videos')->where('uploaded_by_id', $user->id)->where('version', 1)
            ->whereIn('status', ['approved', 'changes'])
            ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->pluck('status');

        if ($cuts->count() < self::MIN_SAMPLE) {
            return self::cat('Approved first time', null, 'Not enough cuts reviewed to score ('.$cuts->count().')');
        }

        $ok = $cuts->filter(fn ($s) => $s === 'approved')->count();

        return self::cat('Approved first time', (int) round(self::MAX * $ok / $cuts->count()),
            "{$ok} of {$cuts->count()} first cuts approved without changes");
    }

    private static function cat(string $label, ?int $score, string $why): array
    {
        return ['label' => $label, 'score' => $score, 'max' => self::MAX, 'why' => $why];
    }
}
