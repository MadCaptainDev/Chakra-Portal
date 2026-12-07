<?php

namespace Tests\Feature;

use App\Models\Holiday;
use App\Models\Leave;
use App\Models\Meeting;
use App\Models\TimesheetEntry;
use App\Models\User;
use App\Notifications\MeetingNotice;
use App\Support\AttendanceBook;
use App\Support\PersonalCalendar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AttendanceAndMeetingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-09 09:25:00')); // a Wednesday
    }

    private function employee(string $name, string $joined = '2026-11-01'): User
    {
        return User::factory()->create(['name' => $name, 'role' => User::ROLE_EMPLOYEE, 'joined_on' => $joined]);
    }

    private function log(User $u, string $day): void
    {
        TimesheetEntry::create(['user_id' => $u->id, 'worked_on' => $day, 'task' => 'Editing', 'minutes' => 60]);
    }

    public function test_timesheet_means_present_sunday_is_off_and_working_it_earns_comp_off(): void
    {
        $gokul = $this->employee('Gokul', '2026-12-01');
        $this->log($gokul, '2026-12-01'); // Tue
        $this->log($gokul, '2026-12-06'); // Sun -> comp off
        Holiday::create(['day' => '2026-12-03', 'name' => 'Karthigai']);
        Leave::create(['user_id' => $gokul->id, 'kind' => 'sick', 'from_date' => '2026-12-04', 'to_date' => '2026-12-04', 'status' => Leave::APPROVED]);

        $days = AttendanceBook::days($gokul, Carbon::parse('2026-12-01'), Carbon::parse('2026-12-10'))->map(fn ($d) => $d['status']);

        $this->assertSame('present', $days['2026-12-01']);
        $this->assertSame('absent', $days['2026-12-02']);
        $this->assertSame('holiday', $days['2026-12-03']);
        $this->assertSame('leave', $days['2026-12-04']);
        $this->assertSame('sunday_worked', $days['2026-12-06']);
        $this->assertSame('today', $days['2026-12-09']);
        $this->assertSame('upcoming', $days['2026-12-10']);
        $this->assertEquals(1, AttendanceBook::compOff($gokul)['balance']);
    }

    public function test_im_in_marks_present_and_comp_off_cannot_exceed_balance(): void
    {
        $nitis = $this->employee('Nitis');
        $this->actingAs($nitis)->post(route('attendance.tap'), ['action' => 'in', 'where' => 'office'])->assertRedirect();
        $this->assertSame('present', AttendanceBook::days($nitis, today(), today())->first()['status']);

        $this->actingAs($nitis)->post(route('attendance.leave'), ['kind' => 'comp_off', 'from_date' => '2026-12-10'])
            ->assertSessionHasErrors('kind');
        $this->actingAs($nitis)->post(route('attendance.leave'), ['kind' => 'casual', 'from_date' => '2026-12-10', 'reason' => 'Family function'])
            ->assertSessionHasNoErrors();

        $leave = Leave::sole();
        $this->assertSame(Leave::PENDING, $leave->status);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin)->get(route('attendance.team'))->assertOk()->assertSee('asked for casual leave')->assertSee('Family function');
        $this->actingAs($admin)->get(route('attendance.team', ['month' => '2026-11']))->assertOk()->assertSee('November 2026');
        $this->actingAs($admin)->get(route('attendance.team', ['month' => '2027-01']))->assertOk();
        $this->actingAs($admin)->get(route('attendance.index', ['user' => $nitis->id, 'month' => '2026-11']))->assertOk();
        $this->actingAs($admin)->post(route('attendance.leave.decide', $leave), ['decision' => 'approved'])->assertRedirect();
        $this->assertSame('leave', AttendanceBook::days($nitis, Carbon::parse('2026-12-10'), Carbon::parse('2026-12-10'))->first()['status']);

        $this->actingAs($nitis)->get(route('attendance.index'))->assertOk()->assertSee('My attendance');
        $this->actingAs($nitis)->get(route('attendance.team'))->assertForbidden();
    }

    private function statusMeeting(User $host, array $takers, array $people): Meeting
    {
        $m = Meeting::create(['title' => 'Status meeting', 'kind' => 'status', 'host_id' => $host->id,
            'note_taker_ids' => array_map(fn ($u) => $u->id, $takers), 'place' => 'office', 'location' => 'Office',
            'starts_on' => '2026-12-08', 'start_time' => '09:30', 'end_time' => '10:30', 'repeat' => 'weekdays', 'remind_minutes' => 10]);
        $m->attendees()->sync(array_map(fn ($u) => $u->id, $people));

        return $m;
    }

    public function test_status_meeting_repeats_mon_to_sat_and_note_takers_take_turns(): void
    {
        [$sanjai, $nitis, $gokul, $aron] = [$this->employee('Sanjai'), $this->employee('Nitis'), $this->employee('Gokul'), $this->employee('Aron')];
        $m = $this->statusMeeting($sanjai, [$nitis, $gokul, $aron], [$sanjai, $nitis, $gokul, $aron]);

        $this->assertTrue($m->occursOn(Carbon::parse('2026-12-12'))); // Sat
        $this->assertFalse($m->occursOn(Carbon::parse('2026-12-13'))); // Sun
        $this->assertSame($nitis->id, $m->noteTakerFor(Carbon::parse('2026-12-08')));
        $this->assertSame($gokul->id, $m->noteTakerFor(Carbon::parse('2026-12-09')));
        $this->assertSame($aron->id, $m->noteTakerFor(Carbon::parse('2026-12-10')));
        $this->assertSame($nitis->id, $m->noteTakerFor(Carbon::parse('2026-12-11')));

        $this->actingAs($gokul)->get(route('calendar.index'))->assertOk()->assertSee('Status meeting')->assertSee('Taking notes');
    }

    public function test_meeting_is_started_ended_and_notes_saved(): void
    {
        [$sanjai, $gokul, $murali] = [$this->employee('Sanjai'), $this->employee('Gokul'), $this->employee('Murali')];
        $m = $this->statusMeeting($sanjai, [$gokul], [$sanjai, $gokul]);
        $day = '2026-12-09';

        $this->actingAs($murali)->get(route('meetings.session', [$m, $day]))->assertForbidden();

        $this->actingAs($sanjai)->post(route('meetings.act', [$m, $day]), ['action' => 'start'])->assertRedirect();
        $this->travel(52)->minutes();
        $this->actingAs($gokul)->putJson(route('meetings.notes', [$m, $day]), ['notes' => "1. SVA reels by Friday\n2. Janet shoot moved"])->assertOk();
        $this->actingAs($gokul)->post(route('meetings.act', [$m, $day]), ['action' => 'end'])->assertRedirect();

        $s = $m->sessions()->sole();
        $this->assertSame(52, $s->durationMinutes());
        $this->assertStringContainsString('SVA reels', $s->notes);
        $this->assertSame($gokul->id, $s->notes_by_id);
        $this->actingAs($sanjai)->get(route('meetings.session', [$m, $day]))->assertOk()->assertSee('52 min');
    }

    public function test_reminder_goes_to_everyone_once_and_tells_the_note_taker(): void
    {
        Notification::fake();
        [$sanjai, $gokul] = [$this->employee('Sanjai'), $this->employee('Gokul')];
        $m = $this->statusMeeting($sanjai, [$gokul], [$sanjai, $gokul]);

        PersonalCalendar::remind();
        Cache::forget('meetings-remind-tick');
        PersonalCalendar::remind();

        Notification::assertSentToTimes($gokul, MeetingNotice::class, 1);
        Notification::assertSentTo($gokul, MeetingNotice::class, fn ($n) => str_contains($n->body, 'taking notes'));
        Notification::assertSentTo($sanjai, MeetingNotice::class, fn ($n) => str_contains($n->body, 'hosting'));
    }

    public function test_calendar_feed_is_valid_ics_with_repeat_rule(): void
    {
        [$sanjai, $gokul] = [$this->employee('Sanjai'), $this->employee('Gokul')];
        $m = $this->statusMeeting($sanjai, [$gokul], [$sanjai, $gokul]);
        $m->update(['place' => 'hybrid', 'meeting_url' => 'https://meet.google.com/abc-defg-hij']);

        $url = PersonalCalendar::feedUrl($gokul);
        $ics = $this->get($url)->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent();

        $this->assertStringContainsString('BEGIN:VCALENDAR', $ics);
        $this->assertStringContainsString('RRULE:FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR,SA', $ics);
        $this->assertStringContainsString('DTSTART;TZID=Asia/Kolkata:20261208T093000', $ics);
        $this->assertStringContainsString('TRIGGER:-PT10M', $ics);
        $this->get(route('calendar.feed', str_repeat('x', 40)))->assertNotFound();
    }

    public function test_anyone_can_create_a_client_meeting_with_a_link(): void
    {
        Notification::fake();
        [$sanjai, $aron] = [$this->employee('Sanjai'), $this->employee('Aron')];

        $this->actingAs($sanjai)->get(route('meetings.create'))->assertOk();
        $this->actingAs($sanjai)->post(route('meetings.store'), [
            'title' => 'SVA Gold – festive plan', 'kind' => 'client', 'host_id' => $sanjai->id, 'note_taker_ids' => [$aron->id],
            'attendee_ids' => [$aron->id], 'place' => 'online', 'meeting_url' => 'https://meet.google.com/xyz',
            'starts_on' => '2026-12-11', 'start_time' => '15:00', 'end_time' => '15:45', 'repeat' => 'none', 'remind_minutes' => 15,
        ])->assertSessionHasNoErrors()->assertRedirect(route('calendar.index'));

        Notification::assertSentTo($aron, MeetingNotice::class);
        $this->actingAs($aron)->get(route('calendar.index'))->assertSee('SVA Gold – festive plan');
    }

    public function test_holidays_have_their_own_page_and_count_as_off(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $nitis = $this->employee('Nitis');

        $this->actingAs($admin)->post(route('holidays.store'), ['day' => '2026-12-25', 'name' => 'Christmas'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get(route('holidays.index', ['year' => 2026]))->assertOk()->assertSee('Christmas');
        $this->actingAs($admin)->get(route('attendance.team'))->assertOk()->assertDontSee('Comp off');
        $this->actingAs($nitis)->get(route('holidays.index'))->assertForbidden();

        $this->assertSame('holiday', AttendanceBook::days($nitis, Carbon::parse('2026-12-25'), Carbon::parse('2026-12-25'))->first()['status']);
    }

    public function test_joining_date_lives_on_the_user_and_the_salary_record_follows(): void
    {
        $murali = $this->employee('Murali', '2026-11-01');
        $salary = \App\Models\Expense::create(['user_id' => $murali->id, 'name' => 'Murali', 'type' => \App\Models\Expense::TYPE_SALARY, 'amount' => 1000, 'joined_on' => '2026-11-01']);

        $murali->joined_on = '2026-12-01';
        $murali->save();
        $this->assertSame('2026-12-01', $salary->fresh()->joined_on->toDateString());

        $salary->fresh()->update(['joined_on' => '2026-12-02']);
        $this->assertSame('2026-12-02', $murali->fresh()->joined_on->toDateString());
        $this->assertSame('not_joined', AttendanceBook::days($murali->fresh(), Carbon::parse('2026-12-01'), Carbon::parse('2026-12-01'))->first()['status']);
    }
}
