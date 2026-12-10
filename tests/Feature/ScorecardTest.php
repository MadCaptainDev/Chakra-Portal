<?php

namespace Tests\Feature;

use App\Models\EmployeeRecognition;
use App\Models\TimesheetEntry;
use App\Models\User;
use App\Support\Scorecard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ScorecardTest extends TestCase
{
    use RefreshDatabase;

    private const WEEK = ['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05', '2026-11-06'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow('2026-12-07 12:00:00');

        // Holidays now come from the holidays list: close every other Nov working day.
        for ($d = Carbon::parse('2026-11-01'); $d->month === 11; $d->addDay()) {
            if (! $d->isSunday() && ! in_array($d->toDateString(), self::WEEK, true)) {
                \App\Models\Holiday::create(['day' => $d->toDateString(), 'name' => 'Closed']);
            }
        }
    }

    private function employee(string $name): User
    {
        return User::factory()->create(['name' => $name, 'role' => User::ROLE_EMPLOYEE, 'created_at' => '2026-10-01']);
    }

    private function log(User $user, string $day): void
    {
        TimesheetEntry::create(['user_id' => $user->id, 'worked_on' => $day, 'task' => 'Editing', 'minutes' => 60]);
    }

    private function onTime(User $user, string $day): void
    {
        EmployeeRecognition::create(['user_id' => $user->id, 'kind' => EmployeeRecognition::KIND_TIMESHEET_ON_TIME,
            'source_key' => 'timesheet:'.$day, 'earned_on' => $day, 'points' => 1, 'note' => 'x']);
    }

    private function card(User $user, string $due, ?string $ready): void
    {
        DB::table('todos')->insert(['user_id' => $user->id, 'title' => 'SVA - Reel', 'board' => 'editing', 'kind' => 'reel',
            'status' => 'completed', 'starts_on' => $due, 'due_on' => $due, 'ready_at' => $ready, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_attendance_ignores_holidays(): void
    {
        $me = $this->employee('Gokul');
        $other = $this->employee('Sanjai');
        foreach (self::WEEK as $d) {
            $this->log($other, $d);
            if ($d !== '2026-11-04') {
                $this->log($me, $d);
            }
        }

        $att = Scorecard::for($me, Scorecard::lastMonth())['categories']['attendance'];

        // Only the 5 days the team worked count; 4 of 5 = 80% = 2 points.
        $this->assertSame(2, $att['score']);
        $this->assertStringContainsString('Worked 4 of 5', $att['why']);
        $this->assertStringContainsString('4 Nov', $att['why']);
    }

    public function test_full_marks_is_green_and_too_little_work_is_left_out(): void
    {
        $me = $this->employee('Gokul');
        foreach (self::WEEK as $d) {
            $this->log($me, $d);
            $this->onTime($me, $d);
        }
        $this->card($me, '2026-11-03', '2026-11-03 10:00:00');
        $this->card($me, '2026-11-04', '2026-11-04 10:00:00');
        $this->card($me, '2026-11-05', '2026-11-05 10:00:00');

        $card = Scorecard::for($me, Scorecard::lastMonth());

        $this->assertSame(5, $card['categories']['attendance']['score']);
        $this->assertSame(5, $card['categories']['timesheet']['score']);
        $this->assertSame(5, $card['categories']['delivery']['score']);
        $this->assertArrayNotHasKey('quality', $card['categories'], 'no cuts sent at all: not scored, not shown');
        $this->assertSame('Delivered on time', $card['categories']['delivery']['label'], 'an editor with no shoots is not scored on shoots');
        $this->assertSame([20, 20, 'green'], [$card['total'], $card['max'], $card['light']]);
    }

    public function test_late_videos_bring_it_down_to_red(): void
    {
        $me = $this->employee('Nitis');
        foreach (self::WEEK as $d) {
            $this->log($me, $d);
        }
        foreach (['2026-11-03', '2026-11-04', '2026-11-05'] as $d) {
            $this->card($me, $d, '2026-11-20 10:00:00');
        }

        $card = Scorecard::for($me, Scorecard::lastMonth());

        $this->assertSame(0, $card['categories']['delivery']['score']);
        $this->assertSame('red', $card['light']); // 5 + 0 + 0 of 15
    }

    public function test_it_shows_on_profile_dashboard_and_admin_page(): void
    {
        $me = $this->employee('Gokul');
        foreach (self::WEEK as $d) {
            $this->log($me, $d);
        }

        $this->actingAs($me)->get(route('profile.edit'))->assertOk()->assertSee('My scorecard')->assertSee('Attendance');
        $this->actingAs($me)->get(route('my.dashboard'))->assertOk()->assertSee('My scorecard');
        $this->actingAs($me)->get(route('users.show', $me))->assertForbidden();

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin)->get(route('users.index'))->assertOk()->assertSee('Gokul')->assertSee(route('users.show', $me));
        $this->actingAs($admin)->get(route('users.show', $me))->assertOk()
            ->assertSee('Employee details')->assertSee('November 2026')->assertSee('Month by month')->assertDontSee('Comp off');
    }

    private function shoot(User $user, string $day, array $set = []): int
    {
        $id = DB::table('shoots')->insertGetId(array_merge(['title' => 'Shoot '.$day, 'starts_at' => $day.' 10:00:00', 'status' => 'completed',
            'departed_at' => $day.' 09:00:00', 'reached_at' => $day.' 09:40:00', 'started_at' => $day.' 10:00:00', 'finished_at' => $day.' 13:00:00',
            'footage_filed_at' => $day.' 15:00:00', 'created_at' => now(), 'updated_at' => now()], $set));
        DB::table('shoot_crew')->insert(['shoot_id' => $id, 'user_id' => $user->id, 'back_at_office_at' => $day.' 14:00:00', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_shoot_crew_is_scored_on_their_shoots(): void
    {
        $me = $this->employee('Nitis');
        foreach (self::WEEK as $d) {
            $this->log($me, $d);
            $this->onTime($me, $d);
        }
        $this->shoot($me, '2026-11-16');
        $this->shoot($me, '2026-11-17', ['footage_filed_at' => null]);
        $this->shoot($me, '2026-11-18', ['reached_at' => null]);
        $this->shoot($me, '2026-11-19', ['cancelled_at' => '2026-11-04 10:00:00', 'status' => 'cancelled']);

        $card = Scorecard::for($me, Scorecard::lastMonth());

        $this->assertSame(['Shoot run logged', 3], [$card['categories']['delivery']['label'], $card['categories']['delivery']['score']], '2 of 3 logged fully; the cancelled one is left out');
        $this->assertStringContainsString('2 of 3 shoots', $card['categories']['delivery']['why']);
        $this->assertSame(['After the shoot', 3], [$card['categories']['quality']['label'], $card['categories']['quality']['score']], 'footage not filed for one of 3');
        $this->assertSame([16, 20], [$card['total'], $card['max']], 'same four measures, out of the same 20');

        // Edits and shoots in the same month: still four measures, pooled by count.
        foreach (['2026-11-02', '2026-11-03', '2026-11-04'] as $d) {
            $this->card($me, $d, $d.' 10:00:00');
        }
        $both = Scorecard::for($me, Scorecard::lastMonth());
        $this->assertCount(4, $both['categories']);
        $this->assertSame(['On time (edits + shoots)', 4], [$both['categories']['delivery']['label'], $both['categories']['delivery']['score']], '5 of 6 on time');
        $this->assertSame(20, $both['max']);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin)->get(route('users.show', $me))->assertOk()
            ->assertSee('On time (edits + shoots)')->assertSee('After the shoot')->assertSee('Shoot 2026-11-16');
    }
}
