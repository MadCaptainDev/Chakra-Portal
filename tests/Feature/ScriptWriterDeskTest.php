<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ContentItem;
use App\Models\Script;
use App\Models\ScriptHighlight;
use App\Models\Shoot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ScriptWriterDeskTest extends TestCase
{
    use RefreshDatabase;

    private function writer(): User
    {
        $user = User::factory()->create(['role' => User::ROLE_EMPLOYEE]);
        $user->syncPermissions(['scripts' => ['view', 'create', 'edit', 'comment']]);

        return $user->refresh();
    }

    private function approver(): User
    {
        $user = User::factory()->create(['role' => User::ROLE_EMPLOYEE]);
        $user->syncPermissions(['scripts' => ['view', 'create', 'edit', 'approve']]);

        return $user->refresh();
    }

    private function script(array $attributes = []): Script
    {
        $script = Script::create($attributes + ['title' => 'Diwali reel', 'status' => Script::STATUS_WRITING]);
        $script->sections()->create(['heading' => 'Hook', 'body' => '<p>Stop scrolling, this sale ends tonight.</p>']);

        return $script;
    }

    // ——— Desk ———

    public function test_the_client_page_shows_what_a_writer_needs_and_no_contact_details(): void
    {
        $writer = $this->writer();
        $client = Client::factory()->create(['name' => 'SVA Silks', 'phone' => '+91 98765 43210', 'email' => 'owner@sva.test']);
        $this->script(['client_id' => $client->id, 'writer_id' => $writer->id, 'title' => 'My reel']);
        $this->script(['client_id' => $client->id, 'writer_id' => User::factory()->create()->id, 'title' => 'Someone elses reel']);

        $this->actingAs($writer)->get(route('scripts.desk.client', $client))
            ->assertOk()
            ->assertSee('SVA Silks')
            ->assertSee('My reel')
            ->assertDontSee('Someone elses reel')
            ->assertDontSee('98765')
            ->assertDontSee('owner@sva.test');
    }

    public function test_the_desk_lists_only_my_scripts(): void
    {
        $writer = $this->writer();
        $this->script(['writer_id' => $writer->id, 'title' => 'Mine']);
        $this->script(['writer_id' => User::factory()->create()->id, 'title' => 'Not mine']);

        $this->actingAs($writer)->get(route('scripts.desk'))
            ->assertOk()->assertSee('Mine')->assertDontSee('Not mine');
    }

    public function test_starting_a_script_from_the_desk_opens_the_editor_as_mine(): void
    {
        $writer = $this->writer();
        $client = Client::factory()->create();

        $response = $this->actingAs($writer)->post(route('scripts.desk.store', $client), ['title' => 'New idea']);

        $script = Script::where('title', 'New idea')->firstOrFail();
        $response->assertRedirect(route('scripts.edit', $script));
        $this->assertSame($writer->id, $script->writer_id);
        $this->assertSame($client->id, $script->client_id);
        $this->assertTrue($script->sections()->exists());
    }

    public function test_a_writer_cannot_open_another_writers_script(): void
    {
        $writer = $this->writer();
        $theirs = $this->script(['writer_id' => User::factory()->create()->id]);
        $mine = $this->script(['writer_id' => $writer->id]);

        $this->actingAs($writer)->get(route('scripts.edit', $theirs))->assertForbidden();
        $this->actingAs($writer)->get(route('scripts.edit', $mine))->assertOk();
    }

    public function test_a_section_note_is_saved_with_the_autosave(): void
    {
        $writer = $this->writer();
        $script = $this->script(['writer_id' => $writer->id]);
        $section = $script->sections->first();

        $this->actingAs($writer)->patchJson(route('scripts.sections.update', [$script, $section]), [
            'version' => $section->version, 'heading' => 'Hook', 'body' => '<p>Hi</p>', 'note' => 'Look at camera, smile',
        ])->assertOk()->assertJsonPath('note', 'Look at camera, smile');

        $this->assertSame('Look at camera, smile', $section->refresh()->note);
    }

    // ——— Approval ———

    public function test_submit_then_an_approver_drags_it_to_approved(): void
    {
        $writer = $this->writer();
        $approver = $this->approver();
        $script = $this->script(['writer_id' => $writer->id]);

        $this->actingAs($writer)->post(route('scripts.submit', $script))->assertRedirect();
        $this->assertSame(Script::STATUS_INTERNAL_REVIEW, $script->refresh()->status);

        $this->actingAs($approver)->get(route('scripts.approvals'))->assertOk()->assertSee('Waiting for approval');

        $this->actingAs($approver)->postJson(route('scripts.approvals.move', $script), ['to' => 'approved'])
            ->assertOk()->assertJsonPath('card.id', $script->id);

        $script->refresh();
        $this->assertSame(Script::STATUS_READY, $script->status);
        $this->assertSame($approver->id, $script->approved_by_id);
    }

    public function test_rejecting_needs_a_reason_and_leaves_it_for_the_writer(): void
    {
        $approver = $this->approver();
        $script = $this->script(['status' => Script::STATUS_INTERNAL_REVIEW]);

        $this->actingAs($approver)->postJson(route('scripts.approvals.move', $script), ['to' => 'changes'])->assertStatus(422);

        $this->actingAs($approver)->postJson(route('scripts.approvals.move', $script), ['to' => 'changes', 'note' => 'Hook is too slow'])->assertOk();

        $this->assertSame(Script::STATUS_CHANGES_REQUIRED, $script->refresh()->status);
        $this->assertSame('Hook is too slow', $script->comments()->latest('id')->value('body'));
    }

    public function test_only_approvers_see_the_board(): void
    {
        $this->actingAs($this->writer())->get(route('scripts.approvals'))->assertForbidden();
    }

    public function test_full_screen_review_and_decide_with_next(): void
    {
        $approver = $this->approver();
        $first = $this->script(['status' => Script::STATUS_INTERNAL_REVIEW, 'title' => 'First']);
        $first->forceFill(['submitted_at' => now()->subHour()])->save();
        $second = $this->script(['status' => Script::STATUS_INTERNAL_REVIEW, 'title' => 'Second']);

        $this->actingAs($approver)->get(route('scripts.review', $first))
            ->assertOk()->assertSee('Stop scrolling')->assertSee('Approve')->assertSee('Reject');

        $this->actingAs($approver)->post(route('scripts.decide', $first), ['decision' => 'approve', 'next' => $second->id])
            ->assertRedirect(route('scripts.review', $second));

        $this->assertSame(Script::STATUS_READY, $first->refresh()->status);
    }

    // ——— Highlights ———

    public function test_highlights_from_the_studio_and_the_clients_link(): void
    {
        $approver = $this->approver();
        $client = Client::factory()->create(['name' => 'Nova']);
        $script = $this->script(['client_id' => $client->id, 'status' => Script::STATUS_CLIENT_REVIEW]);
        $section = $script->sections->first();

        $this->actingAs($approver)->postJson(route('scripts.highlights.store', $script), [
            'section_id' => $section->id, 'quote' => 'this sale ends tonight', 'note' => 'Say the date',
        ])->assertCreated()->assertJsonPath('source', 'studio');

        $token = Str::random(48);
        $client->forceFill(['script_approval_token' => $token])->save();
        auth()->logout();

        $this->postJson(route('client.scripts.public.highlights', [$token, $script->id]), [
            'section_id' => $section->id, 'quote' => 'Stop scrolling',
        ])->assertCreated()->assertJsonPath('author', 'Nova')->assertJsonPath('source', 'client');

        $this->get(route('client.scripts.public.show', [$token, $script->id]))->assertOk()->assertSee('Request changes');

        $this->assertSame(2, ScriptHighlight::where('script_id', $script->id)->count());
    }

    public function test_a_highlight_must_point_at_this_scripts_section(): void
    {
        $approver = $this->approver();
        $script = $this->script();
        $other = $this->script();

        $this->actingAs($approver)->postJson(route('scripts.highlights.store', $script), [
            'section_id' => $other->sections->first()->id, 'quote' => 'Stop',
        ])->assertStatus(422);
    }

    public function test_the_writer_marks_a_highlight_fixed(): void
    {
        $writer = $this->writer();
        $script = $this->script(['writer_id' => $writer->id]);
        $highlight = $script->highlights()->create([
            'script_section_id' => $script->sections->first()->id, 'quote' => 'Stop', 'source' => 'studio',
        ]);

        $this->actingAs($writer)->patchJson(route('scripts.highlights.resolve', [$script, $highlight]))
            ->assertOk()->assertJsonPath('resolved', true);
    }

    // ——— On set ———

    public function test_crew_fix_a_line_in_the_reader_and_see_notes(): void
    {
        $crew = User::factory()->create(['role' => User::ROLE_EMPLOYEE]);
        $client = Client::factory()->create();
        $shoot = Shoot::create(['title' => 'Shoot', 'client_id' => $client->id, 'starts_at' => now(), 'status' => Shoot::STATUS_CONFIRMED]);
        $shoot->crew()->create(['user_id' => $crew->id]);
        $shoot->forceFill(['started_at' => now(), 'started_by_id' => $crew->id])->save();
        $script = $this->script(['client_id' => $client->id, 'status' => Script::STATUS_COMPLETED]);
        $section = $script->sections->first();
        $section->forceFill(['note' => 'Hold the saree up'])->save();

        $this->actingAs($crew)->get(route('my.shoots.run', $shoot))->assertOk()->assertSee('Hold the saree up', false);

        $this->actingAs($crew)->patchJson(route('my.shoots.script-section', [$shoot, $script, $section->id]), [
            'version' => $section->version, 'body' => '<p>Stop scrolling, sale ends Sunday.</p>',
        ])->assertOk()->assertJsonStructure(['version', 'rev']);

        $this->assertStringContainsString('Sunday', $section->refresh()->body);

        $stranger = User::factory()->create(['role' => User::ROLE_EMPLOYEE]);
        $this->actingAs($stranger)->patchJson(route('my.shoots.script-section', [$shoot, $script, $section->id]), [
            'version' => $section->version, 'body' => '<p>x</p>',
        ])->assertNotFound();
    }

    // ——— Published = done ———

    public function test_a_script_whose_reel_is_published_is_client_and_studio_approved_and_off_the_board(): void
    {
        $approver = $this->approver();
        $reel = ContentItem::factory()->create(['source' => 'reel', 'status' => 'Published']);
        $script = $this->script(['status' => Script::STATUS_INTERNAL_REVIEW, 'content_item_id' => $reel->id, 'title' => 'Already live reel']);
        $waiting = $this->script(['status' => Script::STATUS_INTERNAL_REVIEW, 'title' => 'Still waiting']);

        $this->actingAs($approver)->get(route('scripts.approvals'))
            ->assertOk()
            ->assertDontSee('Already live reel')
            ->assertDontSee('Client approved')
            ->assertSee('Still waiting');

        $script->refresh();
        $this->assertSame(Script::STATUS_COMPLETED, $script->status);
        $this->assertNotNull($script->approved_at);
        $this->assertSame(Script::STATUS_INTERNAL_REVIEW, $waiting->refresh()->status);
    }

    public function test_client_approved_scripts_leave_the_desk(): void
    {
        $writer = $this->writer();
        $client = Client::factory()->create();
        $this->script(['client_id' => $client->id, 'writer_id' => $writer->id, 'status' => Script::STATUS_COMPLETED, 'title' => 'Done one']);
        $this->script(['client_id' => $client->id, 'writer_id' => $writer->id, 'title' => 'Open one']);

        $this->actingAs($writer)->get(route('scripts.desk.client', $client))->assertSee('Open one')->assertDontSee('Done one');
        $this->actingAs($writer)->get(route('scripts.desk'))->assertSee('Open one')->assertDontSee('Done one');
    }
}
