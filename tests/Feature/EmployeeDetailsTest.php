<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\TimesheetEntry;
use App\Models\Todo;
use App\Models\User;
use App\Support\EmployeeSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EmployeeDetailsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-09 12:00:00'));
    }

    private function video(User $u, string $kind, string $status, ?string $posted, string $title): void
    {
        DB::table('todos')->insert([
            'user_id' => $u->id, 'title' => $title, 'kind' => $kind, 'board' => Todo::BOARD_EDITING, 'status' => $status,
            'starts_on' => '2026-11-01', 'due_on' => '2026-12-08', 'posted_at' => $posted, 'ready_at' => $posted ?? '2026-12-08 10:00:00', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_only_posted_or_delivered_videos_count_day_by_day_for_this_and_last_month(): void
    {
        $gokul = User::factory()->create(['name' => 'Gokul', 'role' => User::ROLE_EMPLOYEE, 'joined_on' => '2025-05-01']);
        TimesheetEntry::create(['user_id' => $gokul->id, 'worked_on' => '2026-11-02', 'task' => 'Editing', 'minutes' => 480]);
        TimesheetEntry::create(['user_id' => $gokul->id, 'worked_on' => '2026-12-08', 'task' => 'Editing', 'minutes' => 300]);

        $this->video($gokul, 'reel', Todo::STATUS_COMPLETED, '2026-12-08 11:00:00', 'Gold offer reel');
        $this->video($gokul, 'delivered', Todo::STATUS_COMPLETED, '2026-12-08 17:00:00', 'Wedding teaser');
        $this->video($gokul, 'reel', Todo::STATUS_COMPLETED, null, 'Approved not posted');
        $this->video($gokul, 'reel', Todo::STATUS_STARTED, null, 'Still editing');
        $this->video($gokul, 'reel', Todo::STATUS_COMPLETED, '2026-11-02 12:00:00', 'November reel');

        // Notion history: published/delivered count (shared too), a Reel + its YouTube copy is one video, unfinished never.
        $n = fn ($title, $source, $status, $day, $editor) => DB::table('content_items')->insert([
            'source' => $source, 'notion_page_id' => uniqid(), 'title' => $title, 'status' => $status, 'published_date' => $day,
            'editor' => $editor, 'venture' => 'SVA Gold', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $n('Old festive reel', 'reel', 'Published', '2026-06-10', 'Gokul');
        $n('Old festive reel', 'youtube', 'Published', '2026-06-10', 'Gokul');
        $n('Shared promo', 'reel', 'Delivered', '2026-11-20', 'Aron, Gokul');
        $n('Not mine', 'reel', 'Published', '2026-11-21', 'Sanjai');
        $n('Being edited', 'reel', 'Edit in Progress', '2026-11-22', 'Gokul');

        $s = EmployeeSummary::for($gokul);
        $this->assertSame(2, $s['months']['this']['videos']);
        $this->assertSame(1, $s['months']['this']['delivered']);
        $this->assertSame(2, $s['months']['this']['days']->firstWhere(fn ($d) => $d['date']->toDateString() === '2026-12-08')['videos']->count());
        $this->assertSame(2, $s['months']['last']['videos']);
        $this->assertSame(1, $s['months']['last']['shared']);
        $this->assertSame(5, $s['videosTotal']);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin)->get(route('users.show', $gokul))->assertOk()
            ->assertSee('Gold offer reel')->assertSee('Wedding teaser')->assertSee('November reel')
            ->assertSee('Shared promo')->assertDontSee('Not mine')->assertDontSee('Being edited')
            ->assertDontSee('Approved not posted')->assertDontSee('Still editing')
            ->assertSee('Finished videos, day by day')->assertSee('Month by month');
    }
}
