<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ContentItem;
use App\Models\Todo;
use App\Models\User;
use App\Services\Notion\ContentSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MyEditingTest extends TestCase
{
    use RefreshDatabase;

    private User $sanjai;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(today()->setTime(10, 0));
        $this->sanjai = User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'name' => 'Sanjai']);
        Client::factory()->create(['name' => 'SVA Silks', 'notion_venture' => 'SVA Silks']);
    }

    private function plannerItem(array $attributes = []): ContentItem
    {
        return ContentItem::create(array_merge([
            'source' => ContentItem::SOURCE_REEL,
            'notion_page_id' => uniqid('page'),
            'title' => 'SVA - Sharara Kurti Set',
            'venture' => 'SVA Silks',
            'status' => 'To Be Edited',
            'published_date' => today()->addDay(),
            'editor' => 'Sanjai',
            'assigned_user_id' => $this->sanjai->id,
        ], $attributes));
    }

    private function act(Todo $todo, string $action, array $extra = [])
    {
        return $this->actingAs($this->sanjai)->postJson(route('my.editing.act', $todo), ['action' => $action, ...$extra]);
    }

    public function test_the_page_offers_the_planner_mine_first_and_my_usual_clients(): void
    {
        $this->plannerItem();
        $this->plannerItem(['title' => 'Janet - 10 Foods', 'editor' => 'Gokul', 'assigned_user_id' => null]);
        $this->plannerItem(['title' => 'Already published', 'status' => 'Published']);
        Todo::create(['user_id' => $this->sanjai->id, 'title' => 'Suryas - Cream Bun Montage', 'venture' => 'All / Multiple Clients', 'starts_on' => today()->subDays(3), 'due_on' => today()->subDays(3)]);

        $this->actingAs($this->sanjai)->get(route('my.editing'))
            ->assertOk()
            ->assertSee('Tomorrow')
            ->assertDontSee('Already published')
            ->assertViewHas('planner', function (array $planner) {
                // Mine first; Gokul's still findable by typing, marked as not mine.
                return array_column($planner, 'title') === ['SVA - Sharara Kurti Set', 'Janet - 10 Foods']
                    && array_column($planner, 'mine') === [true, false];
            })
            ->assertViewHas('hints', fn (array $hints) => in_array('Suryas', $hints['clients'], true));
    }

    public function test_hints_come_from_my_notion_history_when_my_board_is_new(): void
    {
        foreach (['TPC - Grooming Tips', 'TPC - Vaccine Day', 'SVA - Cotton Saree'] as $i => $title) {
            $this->plannerItem(['title' => $title, 'status' => 'Published', 'published_date' => today()->subDays($i + 1)]);
        }
        $this->plannerItem(['title' => 'Gokul - Not mine', 'status' => 'Published', 'editor' => 'Gokul', 'assigned_user_id' => null, 'published_date' => today()->subDay()]);

        $this->actingAs($this->sanjai)->get(route('my.editing'))
            ->assertViewHas('hints', fn (array $hints) => $hints['clients'] === ['TPC', 'SVA']
                && in_array('TPC - Vaccine Day', $hints['titles'], true)
                && ! in_array('Gokul - Not mine', $hints['titles'], true)
                && $hints['per_day'] === 1);
    }

    public function test_the_walkthrough_is_linked_from_my_editing_and_opens_for_an_editor(): void
    {
        $this->withoutVite();
        $this->actingAs($this->sanjai)->get(route('my.editing'))->assertSee(route('my.editing.guide'));
        $this->actingAs($this->sanjai)->get(route('my.editing.guide'))
            ->assertOk()
            ->assertSee('data-guide', false)
            ->assertSee('Save as video');

        // An admin with no timesheet can open it too, to save it as a video.
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))->get(route('my.editing.guide'))->assertOk();
    }

    public function test_one_tap_from_the_planner_adds_a_linked_reel_and_twice_is_still_one(): void
    {
        $item = $this->plannerItem();

        $this->actingAs($this->sanjai)->postJson(route('my.editing.store'), ['content_item_id' => $item->id])
            ->assertOk()->assertJsonPath('card.publishes', 'Tomorrow')->assertJsonPath('card.kind', 'reel');
        $this->actingAs($this->sanjai)->postJson(route('my.editing.store'), ['content_item_id' => $item->id])
            ->assertJsonPath('existing', true);

        $todo = Todo::sole();
        $this->assertSame($item->id, $todo->content_item_id);
        $this->assertSame('SVA Silks', $todo->venture);
        $this->assertSame(1, $todo->updates()->count(), 'created, in the history like any to-do');
    }

    public function test_typing_a_title_finds_the_client_from_how_it_starts(): void
    {
        $this->actingAs($this->sanjai)->postJson(route('my.editing.store'), ['title' => 'SVA Tier 2 - Boys Collection'])
            ->assertOk()->assertJsonPath('card.client', 'SVA Silks');
    }

    public function test_a_video_from_start_to_posted_with_a_correction_on_the_way(): void
    {
        $this->actingAs($this->sanjai)->postJson(route('my.editing.store'), ['title' => 'SVA - Chettinad Cotton Frock']);
        $video = Todo::sole();

        $this->act($video, 'start')->assertJsonPath('card.status', 'started');

        $this->actingAs($this->sanjai)->postJson(route('my.editing.correct', $video), ['title' => 'Change the music'])
            ->assertJsonPath('card.corrections.0.title', 'Change the music');
        $fix = Todo::where('parent_id', $video->id)->sole();

        $this->act($video, 'done')->assertStatus(422);

        $this->act($fix, 'done')->assertJsonPath('card.corrections.0.status', 'completed');
        $this->travel(30)->minutes();
        $this->act($video, 'done')->assertJsonPath('card.status', 'completed')->assertJsonPath('card.working_minutes', 30);

        $this->act($video, 'ready', ['publish_at' => now()->addHour()->toDateTimeString()])->assertJsonPath('card.ready', true);
        $this->act($video, 'post', ['kind' => 'reel', 'post_url' => 'https://instagram.com/reel/abc'])
            ->assertJsonPath('card.kind', 'reel')->assertJsonPath('card.post_url', 'https://instagram.com/reel/abc');
        $this->assertTrue($video->fresh()->isPosted());
    }

    public function test_an_editor_removes_a_video_and_a_planner_item_comes_back(): void
    {
        $item = $this->plannerItem();
        $id = $this->actingAs($this->sanjai)->postJson(route('my.editing.store'), ['content_item_id' => $item->id])->json('card.id');
        $this->postJson(route('my.editing.act', $id), ['action' => 'start']);
        $this->postJson(route('my.editing.correct', $id), ['title' => 'Logo']);

        // Started, so cancelling it is an admin's call: a request first.
        $this->postJson(route('my.editing.act', $id), ['action' => 'remove'])->assertStatus(202)->assertJsonPath('pending', true);
        $this->assertSame(Todo::STATUS_STARTED, Todo::find($id)->status);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin)->post(route('video-requests.approve', \App\Models\VideoRequest::sole()));
        $this->actingAs($this->sanjai);
        $this->assertSame(Todo::STATUS_CANCELLED, Todo::find($id)->status);
        $this->assertSame(Todo::STATUS_CANCELLED, Todo::where('parent_id', $id)->sole()->status, 'its open correction goes too');

        // Off the board, back in Up next, and adding it again makes a fresh card.
        $this->get(route('my.editing'))
            ->assertViewHas('cards', fn (array $cards) => $cards === [])
            ->assertViewHas('planner', fn (array $p) => array_column($p, 'id') === [$item->id]);
        $again = $this->postJson(route('my.editing.store'), ['content_item_id' => $item->id])->assertJsonMissingPath('existing')->json('card.id');
        $this->assertNotSame($id, $again);

        // Someone else cannot remove it; a posted video cannot be removed.
        $other = User::factory()->create(['role' => User::ROLE_EMPLOYEE]);
        $this->actingAs($other)->postJson(route('my.editing.act', $again), ['action' => 'remove'])->assertNotFound();
    }

    public function test_a_correction_on_a_finished_video_puts_it_back_to_working(): void
    {
        $this->actingAs($this->sanjai)->postJson(route('my.editing.store'), ['title' => 'SVA - Frock']);
        $video = Todo::sole();
        $this->act($video, 'start');
        $this->act($video, 'done');
        $this->act($video, 'ready', ['publish_at' => now()->addHour()->toDateTimeString()]);
        $this->act($video, 'post', ['kind' => 'reel'])->assertOk();

        $this->actingAs($this->sanjai)->postJson(route('my.editing.correct', $video), ['title' => 'Logo at 0:12'])
            ->assertJsonPath('card.status', 'started')->assertJsonPath('card.posted_at', null);
    }

    public function test_hold_stops_the_clock_with_a_reason_and_resume_carries_on(): void
    {
        $this->actingAs($this->sanjai)->postJson(route('my.editing.store'), ['title' => 'SVA - Frock']);
        $video = Todo::sole();
        $this->act($video, 'start');
        $this->travel(20)->minutes();

        $this->act($video, 'hold', ['note' => 'Waiting for footage'])
            ->assertJsonPath('card.status', 'blocked')
            ->assertJsonPath('card.held', 'Waiting for footage')
            ->assertJsonPath('card.working_minutes', 20);

        $this->travel(2)->hours();
        $this->act($video, 'start')->assertJsonPath('card.status', 'started')->assertJsonPath('card.held', null);
        $this->travel(10)->minutes();
        $this->act($video, 'done')->assertJsonPath('card.working_minutes', 30, 'the two hours on hold do not count');
    }

    public function test_next_day_takes_a_video_off_today_and_it_comes_back_on_its_own(): void
    {
        $this->actingAs($this->sanjai)->postJson(route('my.editing.store'), ['title' => 'SVA - Frock']);
        $video = Todo::sole();
        $this->act($video, 'start');

        $this->act($video, 'next')
            ->assertJsonPath('card.status', 'waiting', 'a video being worked on is paused, not left running overnight')
            ->assertJsonPath('card.next_on', 'Tomorrow');
        $this->assertTrue($video->fresh()->due_on->isTomorrow());

        // Changed their mind: back on today's board.
        $this->act($video, 'today')->assertJsonPath('card.next_on', null);
        $this->assertTrue($video->fresh()->due_on->isToday());

        // Moved on again; tomorrow it is simply on the board.
        $this->act($video, 'next');
        $this->travel(1)->day();
        $this->actingAs($this->sanjai)->get(route('my.editing'))
            ->assertViewHas('cards', fn (array $cards) => count($cards) === 1 && $cards[0]['next_on'] === null);
    }

    public function test_a_finished_video_or_a_correction_cannot_be_held_or_moved(): void
    {
        $this->actingAs($this->sanjai)->postJson(route('my.editing.store'), ['title' => 'SVA - Frock']);
        $video = Todo::sole();
        $this->actingAs($this->sanjai)->postJson(route('my.editing.correct', $video), ['title' => 'Music']);
        $fix = Todo::where('parent_id', $video->id)->sole();

        $this->act($fix, 'hold')->assertStatus(422);
        $this->act($fix, 'done');
        $this->act($video, 'done');
        $this->act($video, 'next')->assertStatus(422);
        $this->act($video, 'hold')->assertStatus(422);
    }

    public function test_somebody_elses_video_is_not_mine_to_move(): void
    {
        $gokul = User::factory()->create(['role' => User::ROLE_EMPLOYEE]);
        $theirs = Todo::create(['user_id' => $gokul->id, 'assigned_by_id' => $gokul->id, 'title' => 'Theirs', 'venture' => 'SVA Silks', 'starts_on' => today(), 'due_on' => today()]);

        $this->act($theirs, 'start')->assertNotFound();
    }

    public function test_the_small_refresh_pulls_the_reel_planner(): void
    {
        $this->mock(ContentSyncService::class)->shouldReceive('syncSource')->once()->with(ContentItem::SOURCE_REEL)->andReturn(12);

        $this->actingAs($this->sanjai)->postJson(route('my.editing.refresh'))
            ->assertOk()->assertJsonPath('message', 'Reel Planner refreshed — 12 items.');
    }

    public function test_the_crew_notes_from_the_shoot_show_on_the_editors_card(): void
    {
        $item = $this->plannerItem();
        $client = Client::query()->where('name', 'SVA Silks')->first();
        $script = \App\Models\Script::create(['title' => 'Sharara', 'client_id' => $client->id, 'content_item_id' => $item->id, 'status' => \App\Models\Script::STATUS_DRAFT, 'priority' => \App\Models\Script::PRIORITY_NORMAL]);
        $shoot = \App\Models\Shoot::create(['title' => 'SVA shoot', 'client_id' => $client->id, 'starts_at' => now()->subDay(), 'status' => \App\Models\Shoot::STATUS_CONFIRMED]);
        $crew = User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'name' => 'Vinu']);
        \App\Models\ShootVideo::create(['shoot_id' => $shoot->id, 'script_id' => $script->id, 'recorded_by_id' => $crew->id, 'name' => 'Sharara', 'notes' => 'Change my voice in the second spot', 'position' => 1]);
        // Filed with no script: found by its name.
        \App\Models\ShootVideo::create(['shoot_id' => $shoot->id, 'recorded_by_id' => $crew->id, 'name' => 'SVA - Sharara Kurti Set', 'notes' => 'Blur the price tag', 'position' => 2]);
        // Someone else's video on the same shoot: not this card's.
        \App\Models\ShootVideo::create(['shoot_id' => $shoot->id, 'recorded_by_id' => $crew->id, 'name' => 'Another reel', 'notes' => 'Not for this one', 'position' => 3]);

        $this->actingAs($this->sanjai)->postJson(route('my.editing.store'), ['content_item_id' => $item->id])->assertOk()
            ->assertJsonPath('card.notes.0.text', 'Change my voice in the second spot')
            ->assertJsonPath('card.notes.0.from', 'shoot')
            ->assertJsonPath('card.notes.0.by', 'Vinu')
            ->assertJsonPath('card.notes.0.shoot', 'SVA shoot')
            ->assertJsonPath('card.notes.1.text', 'Blur the price tag')
            ->assertJsonCount(2, 'card.notes');

        $this->actingAs($this->sanjai)->getJson(route('my.editing.board'))->assertOk()->assertJsonCount(2, 'cards.0.notes');
    }

    public function test_a_shoot_note_reaches_the_card_when_the_crew_typed_the_name_differently(): void
    {
        // On the shoot the crew typed "TPC -  Patella luxation" (two spaces, lower case) and the
        // planner card is "TPC - Patella Luxation": the note must still reach the editor.
        $item = $this->plannerItem(['title' => 'TPC - Patella Luxation', 'venture' => 'Thillai Pets Clinic']);
        $shoot = \App\Models\Shoot::create(['title' => 'TPC - Doctor Content Shoot', 'starts_at' => now()->subDay(), 'status' => \App\Models\Shoot::STATUS_CONFIRMED]);
        \App\Models\ShootVideo::create(['shoot_id' => $shoot->id, 'recorded_by_id' => $this->sanjai->id, 'name' => 'TPC -  Patella luxation', 'notes' => 'Patella luxation change in the script', 'position' => 1]);
        // A name without the client tag matches too.
        \App\Models\ShootVideo::create(['shoot_id' => $shoot->id, 'recorded_by_id' => $this->sanjai->id, 'name' => 'patella luxation', 'notes' => 'Montages are in the Common Folder', 'position' => 2]);
        // A different video on the same shoot stays off this card.
        \App\Models\ShootVideo::create(['shoot_id' => $shoot->id, 'recorded_by_id' => $this->sanjai->id, 'name' => 'TPC - Patella Luxation Part 2', 'notes' => 'Not for this one', 'position' => 3]);

        $this->actingAs($this->sanjai)->postJson(route('my.editing.store'), ['content_item_id' => $item->id])->assertOk()
            ->assertJsonPath('card.notes.0.text', 'Patella luxation change in the script')
            ->assertJsonPath('card.notes.1.text', 'Montages are in the Common Folder')
            ->assertJsonCount(2, 'card.notes');
    }

    public function test_video_name_key_ignores_case_spacing_punctuation_and_client_tag(): void
    {
        $this->assertSame('patella luxation', \App\Support\VideoNotes::nameKey('TPC -  Patella luxation'));
        $this->assertSame('patella luxation', \App\Support\VideoNotes::nameKey('TPC - Patella Luxation'));
        $this->assertSame('shih tzu corneal ulcer', \App\Support\VideoNotes::nameKey('Shih Tzu corneal ulcer'));
        $this->assertSame('dog poop colour reaction', \App\Support\VideoNotes::nameKey('TPC – Dog Poop Colour (Reaction)'));
    }

    private function cardWithShootNote(string $note = 'Montages are in the Common Folder'): Todo
    {
        $item = $this->plannerItem();
        $shoot = \App\Models\Shoot::create(['title' => 'TPC shoot', 'starts_at' => now()->subDay(), 'status' => \App\Models\Shoot::STATUS_CONFIRMED]);
        \App\Models\ShootVideo::create(['shoot_id' => $shoot->id, 'recorded_by_id' => $this->sanjai->id, 'name' => $item->title, 'notes' => $note, 'position' => 1]);
        $id = $this->actingAs($this->sanjai)->postJson(route('my.editing.store'), ['content_item_id' => $item->id])->assertOk()
            ->assertJsonPath('card.notes_unseen', true)->assertJsonPath('card.notes_seen', null)->json('card.id');

        return Todo::findOrFail($id);
    }

    public function test_start_waits_until_the_editor_has_seen_the_notes(): void
    {
        $todo = $this->cardWithShootNote();

        $this->act($todo, 'start')->assertStatus(422)->assertJsonPath('notes_unseen', true);
        $this->assertSame(Todo::STATUS_WAITING, $todo->fresh()->status);

        $this->act($todo, 'notes_seen')->assertOk()
            ->assertJsonPath('card.notes_unseen', false)
            ->assertJsonPath('card.notes_seen.by', 'Sanjai');
        $this->assertDatabaseHas('todo_updates', ['todo_id' => $todo->id, 'action' => \App\Models\TodoUpdate::NOTES_SEEN, 'user_id' => $this->sanjai->id]);

        $this->act($todo, 'start')->assertOk()->assertJsonPath('card.status', Todo::STATUS_STARTED);
    }

    public function test_a_note_added_after_seeing_has_to_be_read_again(): void
    {
        $todo = $this->cardWithShootNote();
        $this->act($todo, 'notes_seen')->assertOk();

        \App\Models\ShootVideo::query()->update(['notes' => 'Montages are in the Common Folder. Use the slow ones.']);

        $this->actingAs($this->sanjai)->getJson(route('my.editing.board'))->assertOk()
            ->assertJsonPath('cards.0.notes_unseen', true)->assertJsonPath('cards.0.notes_seen', null);
        $this->act($todo, 'start')->assertStatus(422);
    }

    public function test_a_video_without_notes_starts_as_before(): void
    {
        $todo = Todo::findOrFail($this->actingAs($this->sanjai)->postJson(route('my.editing.store'), ['title' => 'SVA - Skirt'])->assertOk()
            ->assertJsonPath('card.notes_unseen', false)->json('card.id'));

        $this->act($todo, 'start')->assertOk();
    }

    public function test_only_apps_with_the_seen_button_are_stopped(): void
    {
        $this->assertTrue(\App\Support\VideoNotes::startNeedsSeen(tap(\Illuminate\Http\Request::create('/x'), fn ($r) => $r->headers->set('X-Planner-Version', '1.0.11'))));
        $this->assertTrue(\App\Support\VideoNotes::startNeedsSeen(tap(\Illuminate\Http\Request::create('/x'), fn ($r) => $r->headers->set('X-Planner-Version', '1.2.0'))));
        $this->assertFalse(\App\Support\VideoNotes::startNeedsSeen(tap(\Illuminate\Http\Request::create('/x'), fn ($r) => $r->headers->set('X-Planner-Version', '1.0.10'))));
        // The mobile app (no header, not the web board) is not stopped either.
        $this->assertFalse(\App\Support\VideoNotes::startNeedsSeen(\Illuminate\Http\Request::create('/api/mobile/editing/1/act', 'POST')));
    }
}
