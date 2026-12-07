<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Turnaround;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TurnaroundTest extends TestCase
{
    use RefreshDatabase;

    private function card(array $attrs): int
    {
        return DB::table('todos')->insertGetId($attrs + [
            'user_id' => User::factory()->create(['name' => 'Gokul'])->id,
            'title' => 'SVA - Saree', 'starts_on' => '2026-12-01', 'due_on' => '2026-12-01', 'board' => 'editing', 'kind' => 'reel', 'status' => 'completed',
            'updated_at' => now(),
        ]);
    }

    public function test_each_stage_is_measured_from_the_dates_already_kept(): void
    {
        Carbon::setTestNow('2026-12-07 18:00:00');

        $shoot = DB::table('notion_shoots')->insertGetId(['notion_page_id' => 'p1', 'title' => 'SVA shoot', 'shoot_date' => '2026-12-01', 'created_at' => now(), 'updated_at' => now()]);
        $item = DB::table('content_items')->insertGetId(['source' => 'reel', 'notion_page_id' => 'c1', 'title' => 'SVA - Saree', 'notion_shoot_id' => $shoot, 'created_at' => now(), 'updated_at' => now()]);

        $id = $this->card([
            'content_item_id' => $item,
            'created_at' => '2026-12-03 00:00:00',
            'ready_at' => '2026-12-03 16:00:00',
            'posted_at' => '2026-12-04 00:00:00',
        ]);
        DB::table('review_videos')->insert([
            'todo_id' => $id, 'version' => 1, 'status' => 'approved', 'path' => 'x', 'original_name' => 'x.mp4',
            'created_at' => '2026-12-03 10:00:00', 'updated_at' => now(),
        ]);

        $videos = Turnaround::posted(now()->subDays(30), now());
        $hours = $videos->sole()['hours'];

        $this->assertSame(48.0, $hours['shoot_to_card']);
        $this->assertSame(10.0, $hours['card_to_cut']);
        $this->assertSame(6.0, $hours['cut_to_ready']);
        $this->assertSame(8.0, $hours['ready_to_posted']);
        $this->assertSame(24.0, $hours['total']);
        $this->assertSame(72.0, $hours['shoot_total']);
    }

    public function test_the_page_lists_what_is_waiting(): void
    {
        Carbon::setTestNow('2026-12-07 18:00:00');
        $this->card(['title' => 'Janet - Test Tube Baby', 'status' => 'started', 'created_at' => '2026-12-05 18:00:00']);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->get(route('turnaround.index'))
            ->assertOk()
            ->assertSee('Janet - Test Tube Baby')
            ->assertSee('No cut yet')
            ->assertSee('2d');
    }
}
