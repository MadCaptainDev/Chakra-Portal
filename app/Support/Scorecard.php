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

        // Admins who never log a timesheet are not on the attendance book: no attendance or
        // timesheet measure for them, rather than a zero.
        $tracked = AttendanceBook::people()->contains('id', $user->id);
        $cats = [
            'attendance' => $tracked ? self::attendance($user, $month) : null,
            'timesheet' => $tracked ? self::timesheet($user, $month, $from, $to) : null,
            // Editors are scored on their edits, shoot crew on their shoots, people who do both on both
            // pooled -- always the same four measures, so every score is out of the same 20.
            'delivery' => self::merge('On time (edits + shoots)', self::delivery($user, $from, $to), self::shootRun($user, $from, $to)),
            'quality' => self::merge('Done right (edits + shoots)', self::quality($user, $from, $to), self::shootAfter($user, $from, $to)),
        ];
        $cats = array_filter($cats, fn ($c) => $c !== null);

        $scored = array_filter($cats, fn ($c) => $c['score'] !== null);
        $got = array_sum(array_column($scored, 'score'));
        $outOf = count($scored) * self::MAX;
        $pct = $outOf > 0 ? (int) round($got / $outOf * 100) : null;
        // Everyone is shown out of the same total; a measure with nothing to score is scaled over.
        $max = 4 * self::MAX;
        $total = $pct === null ? 0 : (int) round($pct * $max / 100);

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
     * Working days this person was expected, and the ones with nothing
     * logged -- straight from AttendanceBook, so approved leave, Sundays,
     * holidays and days before joining are never counted against anyone.
     *
     * @return array{expected: \Illuminate\Support\Collection, absent: \Illuminate\Support\Collection}
     */
    public static function days(User $user, Carbon $month): array
    {
        $to = $month->copy()->endOfMonth();
        if ($to->gt(today())) {
            $to = today()->subDay();
        }
        if ($to->lt($month)) {
            return ['expected' => collect(), 'absent' => collect()];
        }

        // Leave, Sundays, holidays and days before joining are not expected.
        $book = AttendanceBook::days($user, $month, $to);
        $expected = $book->whereIn('status', ['present', 'absent'])->map(fn ($d) => $d['date'])->values();
        $absent = $book->where('status', 'absent')->map(fn ($d) => $d['date'])->values();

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

    private static function delivery(User $user, string $from, string $to): ?array
    {
        $cards = DB::table('todos')->where('user_id', $user->id)->where('board', 'editing')
            ->whereIn('kind', ['reel', 'post', 'delivered'])->where('status', '!=', 'cancelled')
            ->whereBetween('due_on', [$from, $to])
            ->get(['due_on', 'ready_at', 'posted_at']);

        if ($cards->isEmpty()) {
            return null;
        }
        if ($cards->count() < self::MIN_SAMPLE) {
            return self::cat('Delivered on time', null, 'Not enough videos due to score ('.$cards->count().')');
        }

        $onTime = $cards->filter(function ($c) {
            $done = $c->ready_at ?? $c->posted_at;

            return $done && substr((string) $done, 0, 10) <= (string) $c->due_on;
        })->count();

        return self::cat('Delivered on time', (int) round(self::MAX * $onTime / $cards->count()),
            "{$onTime} of {$cards->count()} videos ready by their due date", $onTime, $cards->count());
    }

    private static function quality(User $user, string $from, string $to): ?array
    {
        $cuts = DB::table('review_videos')->where('uploaded_by_id', $user->id)->where('version', 1)
            ->whereIn('status', ['approved', 'changes'])
            ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->pluck('status');

        if ($cuts->isEmpty()) {
            return null;
        }
        if ($cuts->count() < self::MIN_SAMPLE) {
            return self::cat('Approved first time', null, 'Not enough cuts reviewed to score ('.$cuts->count().')');
        }

        $ok = $cuts->filter(fn ($s) => $s === 'approved')->count();

        return self::cat('Approved first time', (int) round(self::MAX * $ok / $cuts->count()),
            "{$ok} of {$cuts->count()} first cuts approved without changes", $ok, $cuts->count());
    }

    /** The after-shoot steps (footage filed, kit returned, back at office) exist from this day. */
    public const SHOOT_STEPS_FROM = '2026-11-11';

    /** Shoots this person was crew on that actually happened (not cancelled, under way or done). */
    public static function shoots(User $user, string $from, string $to): \Illuminate\Support\Collection
    {
        return DB::table('shoots as s')->join('shoot_crew as c', 'c.shoot_id', '=', 's.id')
            ->where('c.user_id', $user->id)->whereNull('s.cancelled_at')
            ->whereBetween('s.starts_at', [$from.' 00:00:00', $to.' 23:59:59'])->where('s.starts_at', '<', today())
            ->where(fn ($q) => $q->whereNotNull('s.started_at')->orWhereNotNull('s.departed_at')->orWhere('s.status', 'completed'))
            ->get(['s.id', 's.title', 's.starts_at', 's.departed_at', 's.reached_at', 's.started_at', 's.finished_at', 's.footage_filed_at', 'c.back_at_office_at', 'c.next_shoot_id']);
    }

    /** Every step of the shoot day tapped in the portal: left office, reached, started, wrapped. */
    private static function shootRun(User $user, string $from, string $to): ?array
    {
        $shoots = self::shoots($user, $from, $to);
        if ($shoots->isEmpty()) {
            return null;
        }
        if ($shoots->count() < self::MIN_SAMPLE) {
            return self::cat('Shoot run logged', null, 'Not enough shoots to score ('.$shoots->count().')');
        }
        $full = $shoots->filter(fn ($x) => $x->departed_at && $x->reached_at && $x->started_at && $x->finished_at);
        $missing = $shoots->count() - $full->count();

        return self::cat('Shoot run logged', (int) round(self::MAX * $full->count() / $shoots->count()),
            "{$full->count()} of {$shoots->count()} shoots logged from leaving the office to wrap".($missing ? " ({$missing} with steps missing)" : ''),
            $full->count(), $shoots->count());
    }

    /** After wrap: footage filed, kit returned, and back at office (or on to the next shoot) logged. */
    private static function shootAfter(User $user, string $from, string $to): ?array
    {
        $shoots = self::shoots($user, max($from, self::SHOOT_STEPS_FROM), $to)->filter(fn ($x) => $x->finished_at);
        if ($shoots->isEmpty()) {
            return null;
        }
        if ($shoots->count() < self::MIN_SAMPLE) {
            return self::cat('After the shoot', null, 'Not enough wrapped shoots to score ('.$shoots->count().')');
        }
        $events = DB::table('shoot_events')->whereIn('shoot_id', $shoots->pluck('id'))->whereIn('type', ['kit_picked', 'kit_returned'])
            ->get(['shoot_id', 'type'])->groupBy('shoot_id');
        $done = $shoots->filter(function ($x) use ($events) {
            $types = $events->get($x->id, collect())->pluck('type');
            $kitOk = ! $types->contains('kit_picked') || $types->contains('kit_returned');

            return $x->footage_filed_at && $kitOk && ($x->back_at_office_at || $x->next_shoot_id);
        });
        $noFootage = $shoots->whereNull('footage_filed_at')->count();

        return self::cat('After the shoot', (int) round(self::MAX * $done->count() / $shoots->count()),
            "{$done->count()} of {$shoots->count()} wrapped shoots with footage filed, kit returned and back at office logged".($noFootage ? " · footage not filed for {$noFootage}" : ''),
            $done->count(), $shoots->count());
    }

    private static function cat(string $label, ?int $score, string $why, int $ok = 0, int $of = 0): array
    {
        return ['label' => $label, 'score' => $score, 'max' => self::MAX, 'why' => $why, 'ok' => $ok, 'of' => $of];
    }

    /**
     * One measure from the editing side and the shoot side of the same idea, so someone who
     * edits AND shoots has the same four measures as everyone else. Both scored: pooled by count.
     */
    private static function merge(string $label, ?array $edit, ?array $shoot): ?array
    {
        $parts = array_values(array_filter([$edit, $shoot]));
        if (count($parts) < 2) {
            return $parts[0] ?? null;
        }
        $scored = array_values(array_filter($parts, fn ($c) => $c['score'] !== null));
        $why = implode(' · ', array_column($parts, 'why'));
        if (count($scored) < 2) {
            return $scored ? ['label' => $label] + array_merge($scored[0], ['why' => $why]) : self::cat($label, null, $why);
        }
        $ok = $scored[0]['ok'] + $scored[1]['ok'];
        $of = $scored[0]['of'] + $scored[1]['of'];

        return self::cat($label, (int) round(self::MAX * $ok / $of), $why, $ok, $of);
    }
}
