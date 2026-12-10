<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Script;
use App\Models\Shoot;
use App\Models\ShootCrew;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ShootCalendarTest extends TestCase
{
    use RefreshDatabase;

    private function viewer(): User
    {
        $user = User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'name' => 'Gokul Kumar']);
        $user->syncPermissions(['shoots' => ['view', 'create']]);

        return $user->refresh();
    }

    public function test_the_page_carries_the_month_for_the_browser_to_draw(): void
    {
        Carbon::setTestNow('2026-12-11 08:00');
        $client = Client::factory()->create(['name' => 'SVA Mens Wear']);
        Shoot::create([
            'title' => 'Winter collection shoot', 'client_id' => $client->id,
            'starts_at' => Carbon::parse('2026-12-11 10:00'), 'ends_at' => Carbon::parse('2026-12-11 13:00'),
            'status' => Shoot::STATUS_CONFIRMED, 'location' => 'Studio A',
        ]);

        $this->actingAs($this->viewer())->get(route('shoots.calendar'))
            ->assertOk()
            ->assertSee('December 2026')
            ->assertSee('shootCalendar(', false)
            ->assertSee('SVA Mens Wear');
    }

    public function test_json_gives_one_month_with_status_script_and_crew(): void
    {
        Carbon::setTestNow('2026-12-11 08:00');
        $me = $this->viewer();
        $client = Client::factory()->create(['name' => 'Riya Makeover Artisty']);

        $mine = Shoot::create([
            'title' => 'Bridal collection shoot', 'client_id' => $client->id,
            'starts_at' => Carbon::parse('2026-12-12 11:00'), 'ends_at' => Carbon::parse('2026-12-12 15:00'),
            'status' => Shoot::STATUS_CONFIRMED,
        ]);
        ShootCrew::create(['shoot_id' => $mine->id, 'user_id' => $me->id]);

        $approved = Shoot::create([
            'title' => 'Menu shoot', 'starts_at' => Carbon::parse('2026-12-20 17:00'),
            'status' => Shoot::STATUS_PLANNED,
        ]);
        $script = Script::create(['title' => 'Menu script', 'status' => Script::STATUS_COMPLETED]);
        $approved->scripts()->attach($script->id);

        Shoot::create(['title' => 'Last month', 'starts_at' => Carbon::parse('2026-11-30 09:00'), 'status' => Shoot::STATUS_COMPLETED]);
        Shoot::create(['title' => 'Next month', 'starts_at' => Carbon::parse('2027-01-02 09:00'), 'status' => Shoot::STATUS_PLANNED]);

        $json = $this->actingAs($me)->getJson(route('shoots.calendar', ['month' => '2026-12', 'format' => 'json']))
            ->assertOk()
            ->assertJsonPath('month', '2026-12')
            ->assertJsonPath('label', 'December 2026')
            ->assertJsonPath('today', '2026-12-11')
            ->assertJsonCount(2, 'shoots')
            ->json('shoots');

        $this->assertSame('2026-12-12', $json[0]['date']);
        $this->assertSame('11:00', $json[0]['time']);
        $this->assertSame('4 hrs', $json[0]['duration']);
        $this->assertSame('Riya Makeover Artisty', $json[0]['client']);
        $this->assertSame('none', $json[0]['script']);
        $this->assertTrue($json[0]['script_pending']);
        $this->assertTrue($json[0]['mine']);
        $this->assertSame([['name' => 'Gokul Kumar', 'initials' => 'GK']], $json[0]['crew']);

        $this->assertSame('approved', $json[1]['script']);
        $this->assertFalse($json[1]['script_pending']);
        $this->assertFalse($json[1]['mine']);
        $this->assertNull($json[1]['duration']);
    }

    public function test_a_bad_month_falls_back_to_this_month(): void
    {
        Carbon::setTestNow('2026-12-11 08:00');

        $this->actingAs($this->viewer())->getJson(route('shoots.calendar', ['month' => 'nonsense', 'format' => 'json']))
            ->assertOk()->assertJsonPath('month', '2026-12');
    }

    public function test_plan_a_shoot_on_this_day_prefills_the_date(): void
    {
        Carbon::setTestNow('2026-12-11 08:00');

        $this->actingAs($this->viewer())->get(route('shoots.create', ['date' => '2026-12-24']))
            ->assertOk()->assertSee('2026-12-24T09:00', false);

        // Garbage is ignored: tomorrow at nine, as before.
        $this->actingAs($this->viewer())->get(route('shoots.create', ['date' => '2026-02-31']))
            ->assertOk()->assertSee('2026-12-12T09:00', false);
    }

    public function test_the_calendar_needs_the_shoots_module(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_EMPLOYEE]);

        $this->actingAs($user)->get(route('shoots.calendar'))->assertForbidden();
    }
}
