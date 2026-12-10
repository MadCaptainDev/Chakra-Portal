<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\EquipmentItem;
use App\Models\Shoot;
use App\Models\ShootCrew;
use App\Models\ShootKit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class KitStillOutTest extends TestCase
{
    use RefreshDatabase;

    private function person(string $name): User
    {
        $user = User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'name' => $name]);
        $user->syncPermissions(['shoots' => ['view', 'create', 'edit']]);

        return $user->refresh();
    }

    private function outFor(Shoot $shoot, User $by, string $item): ShootKit
    {
        $line = $shoot->kits()->create([
            'equipment_item_id' => EquipmentItem::create(['name' => $item, 'quantity' => 1])->id,
            'quantity' => 1,
        ]);
        $line->forceFill(['checked_out_at' => Carbon::parse('2026-12-01 08:00'), 'checked_out_by_id' => $by->id])->save();

        return $line;
    }

    public function test_shoots_page_says_who_has_the_kit_and_includes_cancelled_shoots(): void
    {
        Carbon::setTestNow('2026-12-11 10:00');
        $nitis = $this->person('Nitis');
        $client = Client::factory()->create(['name' => 'Squad Architects']);

        $cancelled = Shoot::create(['title' => 'New office', 'client_id' => $client->id, 'starts_at' => Carbon::parse('2026-12-01 09:00'), 'status' => Shoot::STATUS_CANCELLED]);
        $this->outFor($cancelled, $nitis, 'DJI RS 5 gimbal');

        // Today's shoot that is still on: its kit is meant to be out.
        $today = Shoot::create(['title' => 'Today', 'starts_at' => Carbon::parse('2026-12-11 09:00'), 'status' => Shoot::STATUS_CONFIRMED]);
        $this->outFor($today, $nitis, 'Tripod');

        $this->actingAs($this->person('Office'))->get(route('shoots.index'))
            ->assertOk()
            ->assertSee('With Nitis')
            ->assertSee('Squad Architects')
            ->assertSee('DJI RS 5 gimbal')
            ->assertSee('10 days')
            ->assertDontSee('Tripod');
    }

    public function test_crew_see_old_kit_on_my_shoots_and_can_mark_it_back(): void
    {
        Carbon::setTestNow('2026-12-11 10:00');
        $nitis = $this->person('Nitis');
        $old = Shoot::create(['title' => 'SVA tier 2 shoot', 'starts_at' => Carbon::parse('2026-10-12 12:00'), 'status' => Shoot::STATUS_COMPLETED]);
        ShootCrew::create(['shoot_id' => $old->id, 'user_id' => $nitis->id]);
        $line = $this->outFor($old, $nitis, 'Sony A6400');

        $this->actingAs($nitis)->get(route('my.shoots'))
            ->assertOk()
            ->assertSee('Bring the kit back to the office')
            ->assertSee('Sony A6400');

        $this->actingAs($nitis)->post(route('my.shoots.kit.return', $old))->assertRedirect();

        $this->assertNotNull($line->fresh()->returned_at);
        $this->assertSame($nitis->id, $line->fresh()->returned_by_id);
        $this->actingAs($nitis)->get(route('my.shoots'))->assertDontSee('Bring the kit back to the office');
    }

    public function test_whoever_took_it_can_return_it_even_off_the_crew(): void
    {
        Carbon::setTestNow('2026-12-11 10:00');
        $taker = $this->person('Taker');
        $shoot = Shoot::create(['title' => 'Old', 'starts_at' => Carbon::parse('2026-12-02 09:00'), 'status' => Shoot::STATUS_COMPLETED]);
        $line = $this->outFor($shoot, $taker, 'Lens');

        $this->actingAs($taker)->post(route('my.shoots.kit.return', $shoot))->assertRedirect();
        $this->assertNotNull($line->fresh()->returned_at);

        // A stranger still can't.
        $other = Shoot::create(['title' => 'Other', 'starts_at' => Carbon::parse('2026-12-02 09:00'), 'status' => Shoot::STATUS_COMPLETED]);
        $this->outFor($other, $taker, 'Mic');
        $this->actingAs($this->person('Stranger'))->post(route('my.shoots.kit.return', $other))->assertNotFound();
    }
}
