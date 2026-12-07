<?php

namespace Tests\Feature;

use App\Models\TimesheetEntry;
use App\Models\Todo;
use App\Models\TodoUpdate;
use App\Models\User;
use App\Support\CompletedVideos;
use App\Support\EmployeeSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EmployeeDetailsTest extends TestCase
{
    use RefreshDatabase;

    private User $gokul;

    private User $aron;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-09 12:00:00'));
        $this->gokul = User::factory()->create(['name' => 'Gokul', 'role' => User::ROLE_EMPLOYEE, 'joined_on' => '2025-05-01']);
        $this->aron = User::factory()->create(['name' => 'Aron Sham', 'role' => User::ROLE_EMPLOYEE, 'joined_on' => '2025-05-01']);
    }

    private function work(User $u, string $day, string $task = 'Other work', int $minutes = 60, string $type = 'other'): void
    {
        TimesheetEntry::create(['user_id' => $u->id, 'worked_on' => $day, 'task' => $task, 'task_type' => $type, 'minutes' => $minutes]);
    }

    private function item(string $title, string $source = 'reel', string $status = 'Published', ?string $editor = 'Gokul', string $published = '2026-12-06'): int
    {
        return DB::table('content_items')->insertGetId([
            'source' => $source, 'notion_page_id' => uniqid(), 'title' => $title, 'status' => $status, 'published_date' => $published,
            'editor' => $editor, 'venture' => 'SVA Silks', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** A card the editor started and marked done at $done, then approved/posted at $through. */
    private function card(User $u, string $title, ?int $item, string $start, string $done, ?string $through, string $kind = 'reel'): Todo
    {
        $t = Todo::query()->forceCreate([
            'user_id' => $u->id, 'title' => $title, 'kind' => $kind, 'board' => Todo::BOARD_EDITING, 'status' => Todo::STATUS_COMPLETED,
            'content_item_id' => $item, 'starts_on' => substr($start, 0, 10), 'due_on' => substr($done, 0, 10),
            'ready_at' => $through, 'posted_at' => $through, 'created_at' => $start, 'updated_at' => $done,
        ]);
        DB::table('todo_updates')->insert([
            ['todo_id' => $t->id, 'user_id' => $u->id, 'action' => TodoUpdate::STATUS, 'from_status' => 'waiting', 'to_status' => 'started', 'created_at' => $start, 'updated_at' => $start],
            ['todo_id' => $t->id, 'user_id' => $u->id, 'action' => TodoUpdate::STATUS, 'from_status' => 'started', 'to_status' => 'completed', 'created_at' => $done, 'updated_at' => $done],
        ]);

        return $t;
    }

    public function test_a_video_counts_on_the_day_its_editor_finished_it_never_on_a_day_off(): void
    {
        $this->work($this->gokul, '2026-12-05');
        // Finished Saturday, posted Sunday -- Gokul did not work Sunday.
        $this->card($this->gokul, 'SVA - Sequins Saree', $this->item('SVA - Sequins Saree'), '2026-12-05 10:00', '2026-12-05 15:00', '2026-12-06 18:00');
        // Still in review: not counted.
        $this->card($this->gokul, 'Half done', $this->item('Half done', status: 'Under Review'), '2026-12-05 16:00', '2026-12-05 17:00', null);

        // Approved but cancelled in the Planner before it went out: not counted.
        $this->card($this->gokul, 'Cancelled one', $this->item('Cancelled one', status: 'Canceled'), '2026-12-05 11:00', '2026-12-05 12:00', null)
            ->forceFill(['ready_at' => '2026-12-05 13:00:00'])->save();
        // A Planner row with no card, after the board started, is not proof of editing.
        $this->item('Re-planned copy', published: '2026-12-05');

        $mine = CompletedVideos::forUser($this->gokul);
        $this->assertCount(1, $mine['owned']);
        $this->assertSame('2026-12-05', $mine['owned'][0]->day->toDateString());
        $this->assertSame([], CompletedVideos::all()->filter(fn ($v) => $v->day->isSunday())->all());
    }

    public function test_the_editor_with_most_hours_owns_it_others_only_helped(): void
    {
        foreach (['2026-11-12', '2026-11-13'] as $d) {
            $this->work($this->gokul, $d);
            $this->work($this->aron, $d);
        }
        $item = $this->item('Janet - Ranking Methods', published: '2026-11-14');
        $this->card($this->gokul, 'Janet - Ranking Methods', $item, '2026-11-12 10:00', '2026-11-12 11:00', '2026-11-14 10:00');
        $this->work($this->aron, '2026-11-13', 'Edit — Janet - Ranking Methods', 400, TimesheetEntry::TASK_EDITING);

        $v = CompletedVideos::all()->sole();
        $this->assertSame($this->aron->id, $v->owner_id);
        $this->assertSame([$this->gokul->id], $v->helper_ids);
        $this->assertCount(0, CompletedVideos::forUser($this->gokul)['owned']);
        $this->assertCount(1, CompletedVideos::forUser($this->gokul)['helped']);
    }

    public function test_one_video_counts_once_youtube_and_stories_never_and_pictures_separately(): void
    {
        $this->work($this->gokul, '2026-11-30');
        $item = $this->item('Riya - Eyebrows');
        // Two cards for the same Planner item, and a second Planner row with the same title.
        $this->card($this->gokul, 'Riya - Eyebrows', $item, '2026-11-30 10:00', '2026-11-30 12:00', '2026-11-30 18:00');
        $this->card($this->gokul, 'Riya - Eyebrows', $item, '2026-11-30 13:00', '2026-11-30 14:00', '2026-11-30 18:00');
        $this->item('Riya - Eyebrows', published: '2026-11-30');
        $this->item('Riya - Eyebrows', source: 'youtube', published: '2026-11-30');
        $this->item('A story', source: 'story', published: '2026-11-30');
        $this->card($this->gokul, 'SA - Office Poster', $this->item('SA - Office Poster', source: 'post', status: 'Delivered'), '2026-11-30 15:00', '2026-11-30 16:00', '2026-11-30 17:00', 'post');

        $owned = CompletedVideos::forUser($this->gokul)['owned'];
        $this->assertSame(1, $owned->where('type', 'video')->count());
        $this->assertSame(1, $owned->where('type', 'picture')->count());

        $s = EmployeeSummary::for($this->gokul);
        $this->assertSame(1, $s['months']['last']['videos']);
        $this->assertSame(1, $s['months']['last']['pictures']);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin)->get(route('users.show', $this->gokul))->assertOk()
            ->assertSee('Riya - Eyebrows')->assertSee('SA - Office Poster')->assertDontSee('A story')
            ->assertSee(route('planner.index', ['item' => $item]), false)->assertDontSee('notion.so')
            ->assertSee('Videos completed, day by day')->assertSee('Month by month');
    }
}
