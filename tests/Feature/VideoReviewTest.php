<?php

namespace Tests\Feature;

use App\Models\AiSetting;
use App\Models\ReviewComment;
use App\Models\ReviewVideo;
use App\Models\Todo;
use App\Models\User;
use App\Notifications\VideoReviewUpdate;
use App\Services\Ai\GeminiBudget;
use App\Services\Ai\VideoCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Video review inside the portal: upload, AI check, comments, verdict, cleanup. */
class VideoReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    private User $admin;

    private Todo $card;

    protected function setUp(): void
    {
        parent::setUp();
        GeminiBudget::reset();
        $this->withoutVite();
        config(['ai.review.enabled' => false]); // the AI check has its own test
        config(['reviews.enforce' => true]);
        $this->editor = User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'name' => 'Sanjai']);
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'name' => 'Keerthi']);
        $this->card = new Todo;
        $this->card->forceFill(['user_id' => $this->editor->id, 'title' => 'Janet - Superfetation', 'venture' => 'Janet', 'status' => Todo::STATUS_STARTED, 'starts_on' => today(), 'due_on' => today()])->save();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/private/reviews/'.$this->card->id));
        parent::tearDown();
    }

    /** Upload $bytes in two pieces the way the browser does; returns the finish response. */
    private function uploadAs(User $user, string $bytes = '', array $finish = [])
    {
        $bytes = $bytes ?: str_repeat('v', 1000);
        $this->actingAs($user);
        $start = $this->postJson(route('reviews.upload.start', $this->card), ['name' => 'cut.mp4', 'size' => strlen($bytes), 'type' => 'video/mp4'])->assertOk();
        $id = $start->json('upload');

        $half = intdiv(strlen($bytes), 2);
        $this->call('POST', route('reviews.upload.chunk', ['upload' => $id, 'offset' => 0]), [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], substr($bytes, 0, $half))->assertOk();
        // The same piece again (a retry) changes nothing.
        $this->call('POST', route('reviews.upload.chunk', ['upload' => $id, 'offset' => 0]), [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], substr($bytes, 0, $half))->assertOk()->assertJsonPath('received', $half);
        $this->call('POST', route('reviews.upload.chunk', ['upload' => $id, 'offset' => $half]), [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], substr($bytes, $half))->assertOk();

        return $this->postJson(route('reviews.upload.finish', ['upload' => $id]), $finish + ['duration' => 42.5, 'width' => 1080, 'height' => 1920]);
    }

    public function test_an_editor_uploads_a_cut_in_pieces_and_it_goes_for_review(): void
    {
        Notification::fake();

        $this->uploadAs($this->editor, str_repeat('x', 5000), ['note' => 'Music is a placeholder'])->assertCreated()->assertJsonPath('video.version', 1);

        $video = ReviewVideo::first();
        $this->assertSame(5000, filesize($video->filePath()));
        $this->assertSame(Todo::STATUS_COMPLETED, $this->card->fresh()->status);
        $this->assertSame('Editor: Music is a placeholder', $video->comments()->first()->body);
        Notification::assertSentTo($this->admin, VideoReviewUpdate::class);
        Notification::assertNotSentTo($this->editor, VideoReviewUpdate::class);

        // The reviewer can play it; a stranger cannot even see it.
        $this->actingAs($this->admin)->get(route('reviews.show', $video))->assertOk()->assertSee('Janet - Superfetation')->assertSee('videoReview', false);
        $this->get(route('reviews.file', $video))->assertOk();
        $this->actingAs(User::factory()->create(['role' => User::ROLE_EMPLOYEE]))->get(route('reviews.show', $video))->assertNotFound();
        $this->get(route('reviews.file', $video))->assertNotFound();
    }

    public function test_the_planner_app_sends_a_cut_for_review_with_its_token_and_the_editor_hears_the_verdict(): void
    {
        Notification::fake();
        // A widget-only editor (no Chakra Planner permission) can still send their own videos.
        $this->editor->forceFill(['password' => bcrypt('secret-pass')])->save();
        $token = $this->postJson(route('api.planner.login'), ['email' => $this->editor->email, 'password' => 'secret-pass', 'device_name' => 'Edit PC'])->assertCreated()->json('token');
        $auth = ['HTTP_AUTHORIZATION' => 'Bearer '.$token, 'HTTP_ACCEPT' => 'application/json'];
        $bytes = str_repeat('p', 3000);

        $id = $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->postJson(route('api.planner.editing.review.start', $this->card), ['name' => 'cut.mp4', 'size' => strlen($bytes), 'type' => 'video/mp4'])
            ->assertOk()->json('upload');
        $this->call('POST', route('api.planner.editing.review.chunk', ['upload' => $id, 'offset' => 0]), [], [], [], $auth + ['CONTENT_TYPE' => 'application/octet-stream'], substr($bytes, 0, 1000))->assertOk()->assertJsonPath('received', 1000);
        // A piece past what arrived is refused with how much did, so the app resumes.
        $this->call('POST', route('api.planner.editing.review.chunk', ['upload' => $id, 'offset' => 2000]), [], [], [], $auth + ['CONTENT_TYPE' => 'application/octet-stream'], 'zz')->assertStatus(409)->assertJsonPath('received', 1000);
        $this->call('POST', route('api.planner.editing.review.chunk', ['upload' => $id, 'offset' => 1000]), [], [], [], $auth + ['CONTENT_TYPE' => 'application/octet-stream'], substr($bytes, 1000))->assertOk();
        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->postJson(route('api.planner.editing.review.finish', ['upload' => $id]), ['duration' => 12])
            ->assertCreated()->assertJsonPath('video.version', 1)->assertJsonPath('video.status', ReviewVideo::PENDING);

        $this->assertSame(Todo::STATUS_COMPLETED, $this->card->fresh()->status);
        Notification::assertSentTo($this->admin, VideoReviewUpdate::class);

        // The board the app reads shows the cut waiting.
        $this->withHeaders(['Authorization' => 'Bearer '.$token])->getJson(route('api.planner.editing.board'))
            ->assertOk()->assertJsonPath('cards.0.review.version', 1);

        // Someone else's card is not theirs to upload to; no token, no way in.
        $other = new Todo;
        $other->forceFill(['user_id' => $this->admin->id, 'title' => 'Not yours', 'status' => Todo::STATUS_STARTED, 'starts_on' => today(), 'due_on' => today()])->save();
        $this->withHeaders(['Authorization' => 'Bearer '.$token])->postJson(route('api.planner.editing.review.start', $other), ['name' => 'cut.mp4', 'size' => 10, 'type' => 'video/mp4'])->assertForbidden();
        $this->withHeaders(['Authorization' => ''])->postJson(route('api.planner.editing.review.start', $this->card), ['name' => 'cut.mp4', 'size' => 10, 'type' => 'video/mp4'])->assertUnauthorized();
    }

    public function test_a_file_bigger_than_it_said_or_not_a_video_is_refused(): void
    {
        $this->actingAs($this->editor)->postJson(route('reviews.upload.start', $this->card), ['name' => 'notes.pdf', 'size' => 10, 'type' => 'application/pdf'])->assertStatus(422);
        $id = $this->postJson(route('reviews.upload.start', $this->card), ['name' => 'cut.mp4', 'size' => 10, 'type' => 'video/mp4'])->json('upload');
        $this->call('POST', route('reviews.upload.chunk', ['upload' => $id, 'offset' => 0]), [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], str_repeat('x', 50))->assertStatus(422);
        // Someone else cannot write into this upload.
        $this->actingAs($this->admin)->call('POST', route('reviews.upload.chunk', ['upload' => $id, 'offset' => 0]), [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], 'x')->assertNotFound();
    }

    public function test_sending_back_turns_open_comments_into_corrections_and_the_next_version_clears_them(): void
    {
        Notification::fake();
        $this->uploadAs($this->editor)->assertCreated();
        $v1 = ReviewVideo::first();

        $this->actingAs($this->admin)->postJson(route('reviews.comment', $v1), ['body' => 'Spelling: Trichy', 'at_seconds' => 12.4])->assertCreated();
        $this->postJson(route('reviews.comment', $v1), ['body' => 'Music too loud at the end'])->assertCreated();
        $this->postJson(route('reviews.changes', $v1), ['note' => 'Two small things'])->assertOk()->assertJsonPath('status', 'changes');

        $card = $this->card->fresh();
        // Back in the editor's To do, not straight into Editing.
        $this->assertSame(Todo::STATUS_WAITING, $card->status);
        $this->assertTrue($card->wasSentBack());
        $this->assertSame([Todo::STATUS_WAITING, Todo::STATUS_WAITING], $card->corrections()->pluck('status')->all());
        $this->assertSame(['0:12 — Spelling: Trichy', 'Music too loud at the end'], $card->corrections()->orderBy('id')->pluck('title')->all());
        Notification::assertSentTo($this->editor, VideoReviewUpdate::class, fn ($n) => str_starts_with($n->title, 'Changes asked'));

        // v2 fixes them: the corrections close, the card is done again, waiting for review.
        $this->uploadAs($this->editor)->assertCreated()->assertJsonPath('video.version', 2);
        $card->refresh();
        $this->assertSame(0, $card->corrections()->open()->count());
        $this->assertSame(Todo::STATUS_COMPLETED, $card->status);
        $this->assertTrue($card->awaitsReview());
        $this->assertSame(2, ReviewComment::query()->whereNotNull('resolved_at')->count());

        // Approve v2.
        $v2 = ReviewVideo::where('version', 2)->first();
        $this->actingAs($this->admin)->postJson(route('reviews.approve', $v2), ['note' => 'Lovely'])->assertOk()->assertJsonPath('status', 'approved');
        $this->assertTrue($card->fresh()->isApproved());
    }

    public function test_sending_back_needs_something_to_change_and_an_editor_cannot_judge_their_own_cut(): void
    {
        $this->uploadAs($this->editor)->assertCreated();
        $video = ReviewVideo::first();

        $this->actingAs($this->editor)->postJson(route('reviews.approve', $video))->assertForbidden();
        $this->actingAs($this->admin)->postJson(route('reviews.changes', $video))->assertStatus(422);
    }

    public function test_the_ai_check_flags_issues_from_the_video(): void
    {
        config(['ai.review.enabled' => true]);
        AiSetting::current()->forceFill(['gemini_api_key' => 'AIza-test', 'gemini_monthly_cap_usd' => 5])->save();
        Http::fake([
            'generativelanguage.googleapis.com/upload/*' => Http::response(['file' => ['name' => 'files/abc', 'uri' => 'https://g/files/abc', 'state' => 'ACTIVE', 'mimeType' => 'video/mp4']], 200, ['X-Goog-Upload-URL' => 'https://generativelanguage.googleapis.com/upload/session/1']),
            'generativelanguage.googleapis.com/v1beta/files/*' => Http::response([]),
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'verdict' => 'minor_fixes', 'score' => 8, 'summary' => 'Good hook, one typo.',
                    'issues' => [['at' => 12.3, 'type' => 'spelling', 'severity' => 'high', 'note' => '"Tirchy" should be "Trichy".']],
                    'good' => ['Strong hook'],
                ])]]]]],
                'usageMetadata' => ['promptTokenCount' => 20000, 'candidatesTokenCount' => 400],
            ]),
        ]);
        Notification::fake();

        // The upload starts it straight after answering, in steps; it does
        // not wait for the every-minute job.
        $this->uploadAs($this->editor)->assertCreated();
        $video = ReviewVideo::first();

        $this->assertSame('done', $video->ai_status);
        $this->assertSame('minor_fixes', $video->ai_verdict);
        $this->assertSame('spelling', $video->ai_report['issues'][0]['type']);
        $this->assertSame(12.3, $video->ai_report['issues'][0]['at']);
        $this->assertSame('review', DB::table('ai_usage')->value('feature'));
        Http::assertSent(fn ($r) => str_contains($r->url(), ':generateContent') && str_contains(json_encode($r->data()), 'Janet - Superfetation'));

        // A flag becomes a comment in one tap.
        $this->actingAs($this->admin)->postJson(route('reviews.comment', $video), ['body' => '"Tirchy" should be "Trichy".', 'at_seconds' => 12.3])->assertCreated();
    }

    public function test_the_ai_check_is_skipped_when_the_monthly_limit_is_used_up(): void
    {
        config(['ai.review.enabled' => true]);
        AiSetting::current()->forceFill(['gemini_api_key' => 'AIza-test', 'gemini_monthly_cap_usd' => 5])->save();
        DB::table('ai_usage')->insert(['provider' => 'gemini', 'model' => 'm', 'cost_usd' => 5, 'created_at' => now()]);
        Http::fake([
            'generativelanguage.googleapis.com/upload/*' => Http::response(['file' => ['name' => 'files/abc', 'uri' => 'u', 'state' => 'ACTIVE']], 200, ['X-Goog-Upload-URL' => 'https://generativelanguage.googleapis.com/upload/session/1']),
            '*' => Http::response([]),
        ]);
        Notification::fake();

        $this->uploadAs($this->editor)->assertCreated();
        $this->artisan('reviews:housekeeping')->assertSuccessful();

        $this->assertSame('skipped', ReviewVideo::first()->ai_status);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), ':generateContent'));
    }

    public function test_review_copies_are_deleted_a_week_after_posting(): void
    {
        Notification::fake();
        $this->uploadAs($this->editor)->assertCreated();
        $video = ReviewVideo::first();
        $path = $video->filePath();

        $this->artisan('reviews:housekeeping')->assertSuccessful();
        $this->assertFileExists($path);

        $this->card->fresh()->forceFill(['posted_at' => now()->subDays(8)])->save();
        $this->artisan('reviews:housekeeping')->assertSuccessful();

        $this->assertFileDoesNotExist($path);
        $this->assertNotNull($video->fresh()->deleted_file_at);
        $this->actingAs($this->admin)->get(route('reviews.show', $video))->assertOk()->assertSee('deleted after the video went out');
    }

    public function test_the_queue_shows_what_waits_and_the_editing_card_links_to_it(): void
    {
        Notification::fake();
        $this->uploadAs($this->editor)->assertCreated();

        $this->actingAs($this->admin)->get(route('reviews.index'))->assertOk()->assertSee('Waiting for you')->assertSee('Janet - Superfetation');
        $this->actingAs($this->editor)->get(route('reviews.index'))->assertForbidden();
    }

    public function test_two_reviewers_see_each_other_reply_and_agree(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->uploadAs($this->editor)->assertCreated();
        $video = ReviewVideo::first();
        $second = User::factory()->create(['role' => User::ROLE_ADMIN, 'name' => 'Vasanth']);

        // Keerthi watches at 0:08; Vasanth sees her there.
        $this->actingAs($this->admin)->getJson(route('reviews.live', ['video' => $video, 't' => 8.2, 'p' => 1]))->assertOk();
        $this->actingAs($second)->getJson(route('reviews.live', ['video' => $video, 't' => 3]))->assertOk()
            ->assertJsonPath('watching.0.name', 'Keerthi')->assertJsonPath('watching.0.at', 8.2)->assertJsonPath('watching.0.playing', true);

        // Keerthi comments; Vasanth agrees and replies; the same comment twice is one.
        $this->actingAs($this->admin)->postJson(route('reviews.comment', $video), ['body' => 'Logo too small', 'at_seconds' => 4])->assertCreated();
        $this->postJson(route('reviews.comment', $video), ['body' => 'Logo too small', 'at_seconds' => 4])->assertCreated();
        $this->assertSame(1, $video->comments()->count());
        $comment = $video->comments()->first();
        \Illuminate\Support\Facades\Notification::assertSentTo($this->editor, \App\Notifications\VideoReviewUpdate::class, fn ($n) => str_starts_with($n->title, 'Comment from Keerthi'));

        $this->actingAs($second)->postJson(route('reviews.comment.like', $comment))->assertOk()
            ->assertJsonPath('comments.0.likes', 1)->assertJsonPath('comments.0.liked', true);
        $this->postJson(route('reviews.comment', $video), ['body' => 'Agree, and move it left', 'parent_id' => $comment->id])->assertCreated()
            ->assertJsonPath('comments.0.replies.0.body', 'Agree, and move it left')
            ->assertJsonPath('comments.0.replies.0.at', null);
        \Illuminate\Support\Facades\Notification::assertSentTo($this->admin, \App\Notifications\VideoReviewUpdate::class, fn ($n) => str_starts_with($n->title, 'Reply from Vasanth'));

        // Liking again takes it back.
        $this->postJson(route('reviews.comment.like', $comment))->assertOk()->assertJsonPath('comments.0.likes', 0);
        $this->postJson(route('reviews.comment.like', $comment));

        // Either reviewer can send it back; the agreement travels with the correction, replies do not become corrections.
        $this->postJson(route('reviews.changes', $video))->assertOk()->assertJsonPath('status', 'changes');
        $this->assertSame(['0:04 — Logo too small (+1)'], $this->card->fresh()->corrections()->pluck('title')->all());

        // The editor sees the whole thread and can reply too.
        $this->actingAs($this->editor)->getJson(route('reviews.live', $video))->assertOk()->assertJsonPath('comments.0.replies.0.by', 'Vasanth');
        $this->postJson(route('reviews.comment', $video), ['body' => 'Fixed in v2', 'parent_id' => $comment->id])->assertCreated();
    }

    public function test_a_reply_cannot_hang_off_another_videos_comment(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->uploadAs($this->editor)->assertCreated();
        $video = ReviewVideo::first();
        $other = new ReviewVideo;
        $other->forceFill(['todo_id' => $this->card->id, 'version' => 9, 'status' => 'pending'])->save();
        $foreign = ReviewComment::create(['review_video_id' => $other->id, 'user_id' => $this->admin->id, 'body' => 'x']);

        $this->actingAs($this->admin)->postJson(route('reviews.comment', $video), ['body' => 'y', 'parent_id' => $foreign->id])->assertNotFound();
    }

    public function test_a_busy_gemini_is_tried_again_later_but_not_forever(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->uploadAs($this->editor)->assertCreated();
        $video = ReviewVideo::first();
        $video->forceFill(['ai_status' => 'failed', 'ai_attempts' => 1, 'ai_error' => 'Gemini could not check the video: This model is currently experiencing high demand.', 'updated_at' => now()->subMinutes(4)])->saveQuietly();
        config(['ai.review.enabled' => true]);
        AiSetting::current()->forceFill(['gemini_api_key' => null])->save(); // so the retry ends quickly as skipped

        $this->artisan('reviews:housekeeping')->assertSuccessful();
        $this->assertSame('skipped', $video->fresh()->ai_status);

        $video->fresh()->forceFill(['ai_status' => 'failed', 'ai_attempts' => 4, 'updated_at' => now()->subHour()])->saveQuietly();
        $this->artisan('reviews:housekeeping')->assertSuccessful();
        $this->assertSame('failed', $video->fresh()->ai_status, 'After four tries it is left for a person.');
    }

    public function test_people_fix_their_own_comments_only(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->uploadAs($this->editor)->assertCreated();
        $video = ReviewVideo::first();
        $this->actingAs($this->admin)->postJson(route('reviews.comment', $video), ['body' => 'Speling', 'at_seconds' => 3])->assertCreated();
        $comment = ReviewComment::query()->where('body', 'Speling')->first();

        $this->putJson(route('reviews.comment.edit', $comment), ['body' => 'Spelling: Trichy', 'at_seconds' => 3.5])->assertOk()
            ->assertJsonFragment(['body' => 'Spelling: Trichy']);
        $this->assertSame(3.5, $comment->fresh()->at_seconds);

        $this->actingAs($this->editor)->putJson(route('reviews.comment.edit', $comment), ['body' => 'hijack'])->assertForbidden();
    }

    public function test_the_page_offers_the_comment_bar_and_device_copy(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->uploadAs($this->editor)->assertCreated();

        $this->actingAs($this->admin)->get(route('reviews.show', ReviewVideo::first()))->assertOk()
            ->assertSee('Comment on this moment', false)
            ->assertSee('Saved on this device', false)
            ->assertSee('Press and hold', false);
    }

    public function test_every_required_approver_must_approve_before_it_is_approved_and_ready(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $annamalai = User::factory()->create(['role' => User::ROLE_ADMIN, 'name' => 'Annamalai']);
        \App\Models\ReviewSetting::current()->update(['approver_ids' => [$this->admin->id, $annamalai->id], 'require_for_ready' => true]);
        $this->uploadAs($this->editor)->assertCreated();
        $video = ReviewVideo::first();

        // Keerthi approves: recorded, still waiting; Annamalai is asked.
        $this->actingAs($this->admin)->postJson(route('reviews.approve', $video))->assertOk()
            ->assertJsonPath('status', 'pending')->assertJsonPath('sign_off.done', 1)->assertJsonPath('sign_off.needed', 2)
            ->assertJsonPath('i_approved', true);
        \Illuminate\Support\Facades\Notification::assertSentTo($annamalai, \App\Notifications\VideoReviewUpdate::class, fn ($n) => str_starts_with($n->title, 'Your OK needed'));
        $this->assertFalse($this->card->fresh()->isApproved());

        // Not ready yet.
        $this->actingAs($this->editor)->postJson(route('my.editing.act', $this->card), ['action' => 'ready', 'publish_at' => now()->addDay()->format('Y-m-d\TH:i')])
            ->assertStatus(422)->assertJsonFragment(['message' => 'Waiting for approval from Annamalai (1 of 2 done).']);

        // Keerthi changes her mind, then approves again; Annamalai approves: done.
        $this->actingAs($this->admin)->deleteJson(route('reviews.unapprove', $video))->assertOk()->assertJsonPath('sign_off.done', 0);
        $this->postJson(route('reviews.approve', $video))->assertOk();
        $this->actingAs($annamalai)->postJson(route('reviews.approve', $video))->assertOk()
            ->assertJsonPath('status', 'approved')->assertJsonPath('sign_off.complete', true);
        $this->assertTrue($this->card->fresh()->isApproved());
        \Illuminate\Support\Facades\Notification::assertSentTo($this->editor, \App\Notifications\VideoReviewUpdate::class, fn ($n) => str_starts_with($n->body, 'Approved by Keerthi and Annamalai. It is Video ready now, to go out '));

        // Approved means Video ready, at the next hour (no planner date here); the editor can still change the time.
        $card = $this->card->fresh();
        $this->assertTrue($card->isReady());
        $this->assertSame(now()->addHour()->startOfHour()->toDateTimeString(), $card->publish_at->toDateTimeString());
        $this->actingAs($this->editor)->postJson(route('my.editing.act', $this->card), ['action' => 'ready', 'publish_at' => now()->addDay()->format('Y-m-d\TH:i')])->assertOk();
    }

    public function test_one_approver_can_approve_for_everyone(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $annamalai = User::factory()->create(['role' => User::ROLE_ADMIN, 'name' => 'Annamalai']);
        \App\Models\ReviewSetting::current()->update(['approver_ids' => [$this->admin->id, $annamalai->id], 'require_for_ready' => true]);
        $this->uploadAs($this->editor)->assertCreated();
        $video = ReviewVideo::first();


        $this->actingAs($this->admin)->getJson(route('reviews.live', $video))->assertJsonPath('can_approve_all', true);
        $this->actingAs($this->admin)->postJson(route('reviews.approve', $video), ['for_all' => true])->assertOk()
            ->assertJsonPath('status', 'approved')->assertJsonPath('sign_off.complete', true)
            ->assertJsonPath('sign_off.required.1.by', $this->admin->name);
        $this->assertTrue($this->card->fresh()->isApproved());
        \Illuminate\Support\Facades\Notification::assertSentTo($annamalai, \App\Notifications\VideoReviewUpdate::class, fn ($n) => str_starts_with($n->title, 'Approved for you'));
        \Illuminate\Support\Facades\Notification::assertSentTo($this->editor, \App\Notifications\VideoReviewUpdate::class, fn ($n) => str_contains($n->body, 'Keerthi (for everyone)'));
    }

    public function test_the_calendar_shows_the_month_with_the_days_uploads(): void
    {
        $this->uploadAs($this->editor)->assertCreated();
        $this->actingAs($this->admin)->get(route("reviews.index", ["view" => "calendar"]))->assertOk()
            ->assertSee(now()->format("F Y"))->assertSee("1 waiting")->assertSee($this->card->title);
        $this->get(route("reviews.index", ["view" => "calendar", "month" => now()->subMonths(2)->format("Y-m")]))->assertOk()->assertSee("Nothing was uploaded");
        $this->get(route("reviews.index", ["view" => "calendar", "month" => "rubbish"]))->assertOk()->assertSee(now()->format("F Y"));
    }

    public function test_the_calendar_shows_each_video_once_a_day_with_its_versions(): void
    {
        $this->uploadAs($this->editor)->assertCreated();
        // A second version the same day: same video, not a second entry.
        $v2 = ReviewVideo::first()->replicate();
        $v2->forceFill(['version' => 2, 'status' => ReviewVideo::PENDING])->save();
        ReviewVideo::first()->forceFill(['status' => ReviewVideo::CHANGES])->save();

        $this->actingAs($this->admin)->get(route('reviews.index', ['view' => 'calendar']))->assertOk()
            ->assertSee('1 video')->assertSee('2 uploads')->assertSee('v1 → v2')
            ->assertSee('1 waiting')->assertSee('0 sent back');
    }

    public function test_the_review_list_is_grouped_by_day(): void
    {
        $this->uploadAs($this->editor)->assertCreated();
        $this->actingAs($this->admin)->get(route('reviews.index'))->assertOk()->assertSee('Today');
    }

    public function test_the_review_page_groups_by_publishing_date_and_counts_the_days_uploads(): void
    {
        $this->uploadAs($this->editor)->assertCreated();
        // A second version the same day still counts as one video given for review.
        $v2 = ReviewVideo::first()->replicate();
        $v2->forceFill(['version' => 2, 'status' => ReviewVideo::PENDING])->save();
        $this->card->forceFill(['publish_at' => now()->addDay()->setTime(18, 0)])->save();

        $this->actingAs($this->admin)->get(route('reviews.index', ['view' => 'publish']))->assertOk()
            ->assertSee('Publishing tomorrow')->assertSee('1 video for review')->assertSee('1 waiting')
            ->assertSee($this->card->title)->assertSee('given for review');

        // No date at all: its own group, not lost.
        $this->card->forceFill(['publish_at' => null])->save();
        $this->get(route('reviews.index', ['view' => 'publish']))->assertOk()->assertSee('No publishing date');
    }

    public function test_the_publishing_date_shows_on_the_tile_and_the_review_page(): void
    {
        $this->uploadAs($this->editor)->assertCreated();
        $this->card->forceFill(['publish_at' => now()->addDays(3)->setTime(18, 30)])->save();
        $label = now()->addDays(3)->format('D j M').' 6:30 PM';

        $this->actingAs($this->admin)->get(route('reviews.index'))->assertOk()->assertSee('Publishes '.$label);
        $this->get(route('reviews.show', ReviewVideo::first()))->assertOk()->assertSee('Publishes '.$label);
        $this->getJson(route('reviews.live', ReviewVideo::first()))->assertJsonPath('publish', $label);
    }

    public function test_one_approver_who_is_not_on_the_list_does_not_complete_it(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $annamalai = User::factory()->create(['role' => User::ROLE_ADMIN, 'name' => 'Annamalai']);
        $other = User::factory()->create(['role' => User::ROLE_ADMIN, 'name' => 'Vasanth']);
        \App\Models\ReviewSetting::current()->update(['approver_ids' => [$annamalai->id]]);
        $this->uploadAs($this->editor)->assertCreated();

        $this->actingAs($other)->postJson(route('reviews.approve', ReviewVideo::first()))->assertOk()
            ->assertJsonPath('status', 'pending')->assertJsonPath('sign_off.extra.0.name', 'Vasanth');
    }

    public function test_a_card_with_no_upload_cannot_be_made_ready_unless_the_rule_is_off(): void
    {
        $this->card->forceFill(['status' => Todo::STATUS_COMPLETED])->save();
        \App\Models\ReviewSetting::current()->update(['approver_ids' => [], 'require_for_ready' => true]);

        $this->actingAs($this->editor)->postJson(route('my.editing.act', $this->card), ['action' => 'ready', 'publish_at' => now()->addDay()->format('Y-m-d\TH:i')])
            ->assertStatus(422)->assertJsonFragment(['message' => 'Upload the cut for review first. It can be made ready once a reviewer has approved it.']);

        $this->actingAs($this->admin)->put(route('reviews.settings'), ['approver_ids' => [], 'require_for_ready' => 0])->assertRedirect();
        $this->actingAs($this->editor)->postJson(route('my.editing.act', $this->card), ['action' => 'ready', 'publish_at' => now()->addDay()->format('Y-m-d\TH:i')])->assertOk();
    }

    public function test_the_ai_check_reports_its_steps(): void
    {
        config(['ai.review.enabled' => true]);
        AiSetting::current()->forceFill(['gemini_api_key' => 'AIza-test', 'gemini_monthly_cap_usd' => 5])->save();
        $stages = [];
        Http::fake([
            'generativelanguage.googleapis.com/upload/v1beta/files' => Http::response([], 200, ['X-Goog-Upload-URL' => 'https://generativelanguage.googleapis.com/upload/session/1']),
            'generativelanguage.googleapis.com/upload/session/*' => function () use (&$stages) {
                $stages[] = ReviewVideo::first()?->ai_stage;

                return Http::response(['file' => ['name' => 'files/abc', 'uri' => 'u', 'state' => 'ACTIVE', 'mimeType' => 'video/mp4']]);
            },
            'generativelanguage.googleapis.com/v1beta/files/*' => Http::response([]),
            'generativelanguage.googleapis.com/*' => function () use (&$stages) {
                $stages[] = ReviewVideo::first()?->ai_stage;

                return Http::response(['candidates' => [['content' => ['parts' => [['text' => "```json\n".json_encode(['verdict' => 'good_to_go', 'score' => 9, 'summary' => 'Fine', 'issues' => []])."\n```"]]]]], 'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 10]]);
            },
        ]);
        \Illuminate\Support\Facades\Notification::fake();

        $this->uploadAs($this->editor)->assertCreated();
        $this->artisan('reviews:housekeeping')->assertSuccessful();

        $video = ReviewVideo::first();
        $this->assertSame('done', $video->ai_status, (string) $video->ai_error);
        $this->assertSame('good_to_go', $video->ai_verdict, 'Fenced JSON is read.');
        // The steps, in order, each seen at least once.
        $order = array_values(array_unique(array_filter($stages)));
        $this->assertSame(['uploading', 'watching'], array_values(array_intersect($order, ['uploading', 'watching'])));
        $this->assertNull($video->ai_stage);
    }

    public function test_an_ai_flag_or_comment_cannot_be_added_twice(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->uploadAs($this->editor)->assertCreated();
        $video = ReviewVideo::first();

        $this->actingAs($this->admin)->postJson(route('reviews.comment', $video), ['body' => 'EXCERCISE should be EXERCISE', 'at_seconds' => 21])->assertCreated()
            ->assertJsonFragment(['adopted' => ['EXCERCISE should be EXERCISE|21.0']]);
        $this->travel(5)->minutes();
        $second = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($second)->postJson(route('reviews.comment', $video), ['body' => 'EXCERCISE should be EXERCISE', 'at_seconds' => 21])->assertCreated();

        $this->assertSame(1, $video->comments()->count());
        // The same words at another moment are a different comment.
        $this->postJson(route('reviews.comment', $video), ['body' => 'EXCERCISE should be EXERCISE', 'at_seconds' => 40])->assertCreated();
        $this->assertSame(2, $video->comments()->count());
    }

    public function test_after_one_approver_sends_it_back_the_others_comments_still_reach_the_editor(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $annamalai = User::factory()->create(['role' => User::ROLE_ADMIN, 'name' => 'Annamalai']);
        \App\Models\ReviewSetting::current()->update(['approver_ids' => [$this->admin->id, $annamalai->id]]);
        $this->uploadAs($this->editor)->assertCreated();
        $video = ReviewVideo::first();

        $this->actingAs($this->admin)->postJson(route('reviews.comment', $video), ['body' => 'Too dark', 'at_seconds' => 2])->assertCreated();
        $this->postJson(route('reviews.changes', $video))->assertOk()->assertJsonPath('status', 'changes');

        // Annamalai can no longer approve this version...
        $this->actingAs($annamalai)->postJson(route('reviews.approve', $video))->assertStatus(422);
        // ...but a comment from him becomes one more change in the editor's To do.
        $this->postJson(route('reviews.comment', $video), ['body' => 'Music too loud', 'at_seconds' => 30])->assertCreated()
            ->assertJsonPath('latest', true);

        $this->assertSame(['0:02 — Too dark', '0:30 — Music too loud'], $this->card->fresh()->corrections()->orderBy('id')->pluck('title')->all());
        $this->assertSame(Todo::STATUS_WAITING, $this->card->fresh()->status);

        // The editor's own reply-style note on the old version is just a note.
        $this->actingAs($this->editor)->postJson(route('reviews.comment', $video), ['body' => 'On it'])->assertCreated();
        $this->assertSame(2, $this->card->fresh()->corrections()->count());

        // Once v2 is up, comments on v1 are notes only.
        $this->uploadAs($this->editor)->assertCreated();
        $this->actingAs($annamalai)->postJson(route('reviews.comment', $video), ['body' => 'Late note', 'at_seconds' => 5])->assertCreated()
            ->assertJsonPath('latest', false);
        $this->assertSame(0, $this->card->fresh()->corrections()->open()->count());
    }

    public function test_on_version_two_reviewers_see_and_check_the_changes_from_version_one(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->uploadAs($this->editor)->assertCreated();
        $v1 = ReviewVideo::first();
        $this->actingAs($this->admin)->postJson(route('reviews.comment', $v1), ['body' => 'Logo too small', 'at_seconds' => 4])->assertCreated();
        $this->postJson(route('reviews.comment', $v1), ['body' => 'Too dark', 'at_seconds' => 9])->assertCreated();
        $this->postJson(route('reviews.changes', $v1))->assertOk();

        $this->uploadAs($this->editor)->assertCreated();
        $v2 = ReviewVideo::where('version', 2)->first();

        $state = $this->actingAs($this->admin)->getJson(route('reviews.live', $v2))->assertOk()
            ->assertJsonPath('versions.0.version', 1)->assertJsonPath('versions.1.current', true)
            ->assertJsonCount(2, 'previous_changes')
            ->assertJsonPath('previous_changes.0.body', 'Logo too small')
            ->assertJsonPath('previous_changes.0.editor_done', true)
            ->assertJsonPath('previous_changes.0.state', null)
            // v1 plays alongside, to see what changed.
            ->assertJsonPath('previous.version', 1)->assertJsonPath('previous.url', route('reviews.file', $v1));
        $this->getJson(route('reviews.live', $v1))->assertJsonPath('previous', null);

        $logo = ReviewComment::where('body', 'Logo too small')->first();
        $dark = ReviewComment::where('body', 'Too dark')->first();
        $this->postJson(route('reviews.comment.fix', $logo), ['state' => 'confirmed', 'on' => $v2->id])->assertOk()
            ->assertJsonPath('previous_changes.0.state', 'confirmed')->assertJsonPath('previous_changes.0.checked_by', 'Keerthi');

        // Not fixed: raised again on v2 at the same moment.
        $this->postJson(route('reviews.comment.fix', $dark), ['state' => 'not_fixed', 'on' => $v2->id])->assertOk()
            ->assertJsonPath('previous_changes.1.state', 'not_fixed');
        $this->assertSame(['Still not fixed: Too dark'], $v2->comments()->pluck('body')->all());
        $this->assertSame(9.0, $v2->comments()->first()->at_seconds);
        // Twice is still once.
        $this->postJson(route('reviews.comment.fix', $dark), ['state' => 'not_fixed', 'on' => $v2->id])->assertOk();
        $this->assertSame(1, $v2->comments()->count());

        // The editor sees it, but cannot check fixes.
        $this->actingAs($this->editor)->postJson(route('reviews.comment.fix', $logo), ['state' => 'clear', 'on' => $v2->id])->assertForbidden();
        $this->actingAs($this->admin)->get(route('reviews.show', $v2))->assertOk()->assertSee('Changes from earlier versions');
    }

    /** Gemini answering every step of a check, counting the checks it is asked for. */
    private function fakeGemini(int &$asked, array &$pieces = []): void
    {
        config(['ai.review.enabled' => true]);
        AiSetting::current()->forceFill(['gemini_api_key' => 'AIza-test', 'gemini_monthly_cap_usd' => 5])->save();
        Http::fake([
            'generativelanguage.googleapis.com/upload/v1beta/files' => Http::response([], 200, ['X-Goog-Upload-URL' => 'https://generativelanguage.googleapis.com/upload/session/1']),
            'generativelanguage.googleapis.com/upload/session/*' => function ($r) use (&$pieces) {
                if ($r->header('X-Goog-Upload-Command')[0] === 'query') {
                    return Http::response('', 200, ['X-Goog-Upload-Status' => 'active', 'X-Goog-Upload-Size-Received' => '500']);
                }
                $pieces[] = [(int) $r->header('X-Goog-Upload-Offset')[0], strlen($r->body())];

                return Http::response(['file' => ['name' => 'files/abc', 'uri' => 'https://g/files/abc', 'state' => 'ACTIVE', 'mimeType' => 'video/mp4']]);
            },
            'generativelanguage.googleapis.com/v1beta/files/*' => Http::response([]),
            'generativelanguage.googleapis.com/*' => function ($r) use (&$asked) {
                if (! str_contains($r->url(), ':generateContent')) {
                    return Http::response([]);
                }
                $asked++;

                return Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode(['verdict' => 'good_to_go', 'score' => 9, 'summary' => 'Fine', 'issues' => []])]]]]], 'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 10]]);
            },
        ]);
    }

    public function test_only_the_first_version_gets_the_ai_check_later_ones_open_on_what_to_check(): void
    {
        Notification::fake();
        $asked = 0;
        $this->fakeGemini($asked);

        $this->uploadAs($this->editor)->assertCreated();
        $v1 = ReviewVideo::first();
        $this->assertSame('done', $v1->fresh()->ai_status);
        $this->actingAs($this->admin)->postJson(route('reviews.comment', $v1), ['body' => 'Logo too small', 'at_seconds' => 4])->assertCreated();
        $this->postJson(route('reviews.changes', $v1))->assertOk();

        $this->uploadAs($this->editor)->assertCreated();
        $v2 = ReviewVideo::where('version', 2)->first();
        $this->artisan('reviews:housekeeping')->assertSuccessful();

        $this->assertSame('none', $v2->fresh()->ai_status);
        $this->assertSame(1, $asked, 'Gemini checked v1 only.');
        $this->actingAs($this->admin)->getJson(route('reviews.live', $v2))->assertOk()
            ->assertJsonPath('ai_applies', false)
            ->assertJsonPath('previous_changes.0.body', 'Logo too small');
        $this->postJson(route('reviews.recheck', $v2))->assertStatus(422);
        $this->get(route('reviews.show', $v2))->assertOk()->assertSee('To check')->assertSee('What to check in v');
        $this->assertSame(1, $asked);
    }

    public function test_version_three_checks_the_changes_from_version_two_and_older_ones_never_checked(): void
    {
        Notification::fake();
        $this->uploadAs($this->editor)->assertCreated();
        $v1 = ReviewVideo::first();
        $this->actingAs($this->admin)->postJson(route('reviews.comment', $v1), ['body' => 'Logo too small', 'at_seconds' => 4])->assertCreated();
        $this->postJson(route('reviews.comment', $v1), ['body' => 'Too dark', 'at_seconds' => 9])->assertCreated();
        $this->postJson(route('reviews.comment', $v1), ['body' => 'Music loud'])->assertCreated();
        $this->postJson(route('reviews.changes', $v1))->assertOk();

        $this->uploadAs($this->editor)->assertCreated();
        $v2 = ReviewVideo::where('version', 2)->first();
        $logo = ReviewComment::where('body', 'Logo too small')->first();
        $dark = ReviewComment::where('body', 'Too dark')->first();
        $this->actingAs($this->admin)->postJson(route('reviews.comment.fix', $logo), ['state' => 'confirmed', 'on' => $v2->id])->assertOk();
        $this->postJson(route('reviews.comment.fix', $dark), ['state' => 'not_fixed', 'on' => $v2->id])->assertOk();
        $this->postJson(route('reviews.comment', $v2), ['body' => 'Wrong phone number', 'at_seconds' => 20])->assertCreated();
        $this->postJson(route('reviews.changes', $v2))->assertOk();

        $this->uploadAs($this->editor)->assertCreated();
        $v3 = ReviewVideo::where('version', 3)->first();

        // v2's changes (the re-raised one included), then v1's never checked;
        // v1's already checked ones are settled.
        $rows = collect($this->actingAs($this->admin)->getJson(route('reviews.live', $v3))->assertOk()->json('previous_changes'));
        $this->assertSame(['Still not fixed: Too dark', 'Wrong phone number', 'Music loud'], $rows->pluck('body')->all());
        $this->assertSame([2, 2, 1], $rows->pluck('version')->all());
    }

    public function test_a_check_cut_off_part_way_is_carried_on_from_where_it_got_to(): void
    {
        Notification::fake();
        $this->uploadAs($this->editor)->assertCreated();
        $video = ReviewVideo::first();
        $asked = 0;
        $pieces = [];
        $this->fakeGemini($asked, $pieces);
        // A worker sent half the file, then was cut off; its lease ran out.
        $video->forceFill(['ai_status' => 'running', 'ai_stage' => 'uploading', 'ai_attempts' => 1, 'ai_started_at' => now()->subMinutes(2),
            'ai_upload_url' => 'https://generativelanguage.googleapis.com/upload/session/1', 'ai_upload_offset' => 500, 'ai_lease_until' => now()->subSecond()])->saveQuietly();

        $this->artisan('reviews:housekeeping')->assertSuccessful();

        $video->refresh();
        $this->assertSame('done', $video->ai_status, (string) $video->ai_error);
        $this->assertSame([[500, 500]], $pieces, 'Only the second half was sent.');
        $this->assertSame(1, $video->ai_attempts, 'Carrying on is not a new try.');
        $this->assertNull($video->ai_lease_until);
    }

    public function test_a_worker_on_a_check_is_not_doubled_and_a_check_past_its_time_fails_visibly(): void
    {
        Notification::fake();
        $this->uploadAs($this->editor)->assertCreated();
        $video = ReviewVideo::first();
        $asked = 0;
        $this->fakeGemini($asked);

        // Someone is on it (lease held): the page and the job leave it alone.
        $video->forceFill(['ai_status' => 'running', 'ai_stage' => 'watching', 'ai_attempts' => 1, 'ai_started_at' => now()->subHours(7),
            'ai_file' => ['name' => 'files/abc', 'uri' => 'u', 'state' => 'ACTIVE'], 'ai_lease_until' => now()->addMinute()])->saveQuietly();
        $this->actingAs($this->admin)->getJson(route('reviews.live', $video))->assertOk()->assertJsonPath('ai.status', 'running');
        $this->artisan('reviews:housekeeping')->assertSuccessful();
        $this->assertSame('running', $video->fresh()->ai_status);
        $this->assertSame(0, $asked);

        // Its worker died and the hours are up: failed, said so, not retried by itself.
        $video->forceFill(['ai_lease_until' => now()->subSecond()])->saveQuietly();
        $this->getJson(route('reviews.live', $video))->assertOk();
        $video->refresh();
        $this->assertSame('failed', $video->ai_status);
        $this->assertStringContainsString('within 6 hours', $video->ai_error);
        $this->assertSame(0, $asked);
        $this->artisan('reviews:housekeeping')->assertSuccessful();
        $this->assertSame('failed', $video->fresh()->ai_status);
        $this->getJson(route('reviews.live', $video))->assertJsonPath('ai.status', 'failed')->assertJsonPath('ai.stage', null);

        // The job alone fails one nobody has open either.
        $video->forceFill(['ai_status' => 'running', 'ai_stage' => 'uploading', 'ai_started_at' => now()->subHours(7), 'ai_lease_until' => null])->saveQuietly();
        $this->artisan('reviews:housekeeping')->assertSuccessful();
        $this->assertSame('failed', $video->fresh()->ai_status);

        // Check again starts over, and finishes.
        $this->postJson(route('reviews.recheck', $video))->assertOk();
        $this->assertSame('done', $video->fresh()->ai_status);
        $this->assertSame(1, $asked);
    }

    // ——— Voice notes ———

    /** A real WAV, the way the page's recorder writes it: 16 kHz mono, $seconds long. */
    private function wav(float $seconds = 1.5): \Illuminate\Http\UploadedFile
    {
        $samples = (int) (16000 * $seconds);
        $data = str_repeat(pack('v', 1200), $samples);
        $bytes = 'RIFF'.pack('V', 36 + strlen($data)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 16000, 32000, 2, 16).'data'.pack('V', strlen($data)).$data;
        $path = tempnam(sys_get_temp_dir(), 'wav');
        file_put_contents($path, $bytes);

        return new \Illuminate\Http\UploadedFile($path, 'voice-note.wav', 'audio/wav', null, true);
    }

    public function test_a_voice_note_is_kept_played_back_and_written_down_by_gemini(): void
    {
        AiSetting::current()->forceFill(['gemini_api_key' => 'test-key'])->save();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode(['tanglish' => 'Inga text konjam perusa podunga', 'english' => 'Make the text bigger here'])]]]]],
            'usageMetadata' => ['promptTokenCount' => 100, 'candidatesTokenCount' => 20],
        ])]);
        $this->uploadAs($this->editor)->assertCreated();
        $video = ReviewVideo::firstOrFail();

        $this->actingAs($this->admin)->post(route('reviews.comment', $video), [
            'voice' => $this->wav(), 'voice_seconds' => 1.5, 'voice_peaks' => '[10,50,100,30]', 'at_seconds' => 7.2,
        ], ['Accept' => 'application/json'])->assertCreated();

        $note = ReviewComment::firstOrFail();
        $this->assertSame(7.2, $note->at_seconds);
        $this->assertSame([10, 50, 100, 30], $note->voice_peaks);
        $this->assertFileExists($note->voicePath());
        // Deferred work runs inside the request in tests: the words are already there.
        $this->assertSame('done', $note->voice_state);
        $this->assertSame('Inga text konjam perusa podunga', $note->body);
        $this->assertSame('Make the text bigger here', $note->voice_english);

        $this->get(route('reviews.comment.voice', $note))->assertOk()->assertHeader('Content-Type', 'audio/wav');
        $stranger = User::factory()->create(['role' => User::ROLE_EMPLOYEE]);
        $this->actingAs($stranger)->get(route('reviews.comment.voice', $note))->assertNotFound();

        // Deleting it takes the recording with it.
        $path = $note->voicePath();
        $this->actingAs($this->admin)->deleteJson(route('reviews.comment.forget', $note))->assertOk();
        $this->assertFileDoesNotExist($path);
    }

    public function test_a_voice_note_sent_back_becomes_a_correction_named_by_its_words(): void
    {
        AiSetting::current()->forceFill(['gemini_api_key' => 'test-key'])->save();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode(['tanglish' => 'Music volume kammi pannunga', 'english' => 'Lower the music'])]]]]],
        ])]);
        $this->uploadAs($this->editor)->assertCreated();
        $video = ReviewVideo::firstOrFail();
        $this->actingAs($this->admin)->postJson(route('reviews.comment', $video), ['body' => 'Typed one'])->assertCreated();
        $this->postJson(route('reviews.changes', $video))->assertOk();

        // A voice note after the send back is one more correction, titled by what was said.
        $this->post(route('reviews.comment', $video), ['voice' => $this->wav(), 'voice_seconds' => 1.5, 'at_seconds' => 3],
            ['Accept' => 'application/json'])->assertCreated();

        $fix = Todo::findOrFail(ReviewComment::where('body', 'Music volume kammi pannunga')->value('correction_todo_id'));
        $this->assertSame('0:03 — 🎤 Music volume kammi pannunga', $fix->title);
        File::deleteDirectory(storage_path('app/private/reviews/voice/'.$video->id));
    }

    public function test_a_voice_note_must_be_a_real_recording(): void
    {
        $this->uploadAs($this->editor)->assertCreated();
        $video = ReviewVideo::firstOrFail();
        $fake = \Illuminate\Http\UploadedFile::fake()->createWithContent('voice-note.wav', '<?php echo 1;');

        $this->actingAs($this->admin)->post(route('reviews.comment', $video), ['voice' => $fake, 'voice_seconds' => 2],
            ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('voice');
        $this->assertSame(0, ReviewComment::count());
    }

    public function test_without_a_gemini_key_a_voice_note_is_still_kept_to_listen_to(): void
    {
        $this->uploadAs($this->editor)->assertCreated();
        $video = ReviewVideo::firstOrFail();
        $this->actingAs($this->admin)->post(route('reviews.comment', $video), ['voice' => $this->wav(), 'voice_seconds' => 1.5],
            ['Accept' => 'application/json'])->assertCreated();

        $note = ReviewComment::firstOrFail();
        $this->assertSame('failed', $note->voice_state);
        $this->assertSame('🎤 Voice note (0:01)', $note->body);
        File::deleteDirectory(storage_path('app/private/reviews/voice/'.$video->id));
    }

    // ——— Keeping it moving (ReviewPulse) ———

    public function test_a_check_left_idle_carries_on_where_it_stopped_instead_of_failing(): void
    {
        $this->uploadAs($this->editor)->assertCreated();
        $video = ReviewVideo::first();
        $asked = 0;
        $this->fakeGemini($asked);

        // Uploaded to Gemini 40 minutes ago, then nobody had a page open.
        $video->forceFill(['ai_status' => 'running', 'ai_stage' => 'watching', 'ai_attempts' => 1, 'ai_started_at' => now()->subMinutes(40),
            'ai_file' => ['name' => 'files/abc', 'uri' => 'https://g/files/abc', 'state' => 'ACTIVE', 'mimeType' => 'video/mp4'], 'ai_lease_until' => null])->saveQuietly();

        \App\Services\ReviewPulse::moveChecks();

        $this->assertSame('done', $video->fresh()->ai_status, (string) $video->fresh()->ai_error);
        $this->assertSame(1, $asked);
    }

    public function test_a_cut_waiting_three_hours_reminds_whoever_has_not_decided_once(): void
    {
        Notification::fake();
        $this->travelTo(today()->setTime(11, 0));
        $this->uploadAs($this->editor)->assertCreated();
        $video = ReviewVideo::first();
        $other = User::factory()->create(['role' => User::ROLE_ADMIN, 'name' => 'Vasan']);

        $this->travel(2)->hours();
        $this->assertSame(0, \App\Services\ReviewPulse::remind(), 'Not yet.');

        $this->travel(2)->hours();
        $this->assertSame(1, \App\Services\ReviewPulse::remind());
        Notification::assertSentTo([$this->admin, $other], VideoReviewUpdate::class, fn ($n) => str_contains($n->title, 'Still waiting for review'));
        Notification::assertNotSentTo($this->editor, VideoReviewUpdate::class, fn ($n) => str_contains($n->title, 'Still waiting'));

        $this->assertSame(0, \App\Services\ReviewPulse::remind(), 'Once per version.');
    }

    public function test_no_reminders_at_night(): void
    {
        Notification::fake();
        $this->travelTo(today()->setTime(17, 0));
        $this->uploadAs($this->editor)->assertCreated();
        $this->travelTo(today()->setTime(22, 30));

        $this->assertSame(0, \App\Services\ReviewPulse::remind());
        $this->assertNull(ReviewVideo::first()->reminded_at);
    }

    public function test_a_voice_note_waits_out_a_busy_gemini_and_is_written_down_on_a_later_try(): void
    {
        AiSetting::current()->forceFill(['gemini_api_key' => 'test-key'])->save();
        $busy = true;
        Http::fake(['generativelanguage.googleapis.com/*' => function () use (&$busy) {
            return $busy
                ? Http::response(['error' => ['message' => 'This model is currently experiencing high demand.']], 503)
                : Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode(['tanglish' => 'Intro konjam short pannunga', 'english' => 'Shorten the intro'])]]]]]]);
        }]);
        $this->uploadAs($this->editor)->assertCreated();
        $video = ReviewVideo::firstOrFail();

        $this->actingAs($this->admin)->post(route('reviews.comment', $video), ['voice' => $this->wav(), 'voice_seconds' => 1.5],
            ['Accept' => 'application/json'])->assertCreated();
        $note = ReviewComment::firstOrFail();
        $this->assertSame('pending', $note->voice_state, 'Busy is not failed.');
        $this->assertSame(1, $note->voice_attempts);

        // Too soon to ask again.
        \App\Services\ReviewPulse::retryVoice();
        $this->assertSame(1, $note->fresh()->voice_attempts);

        $busy = false;
        $this->travel(4)->minutes();
        \App\Services\ReviewPulse::retryVoice();
        $this->assertSame('done', $note->fresh()->voice_state);
        $this->assertSame('Intro konjam short pannunga', $note->fresh()->body);
        File::deleteDirectory(storage_path('app/private/reviews/voice/'.$video->id));
    }

    public function test_a_voice_note_gives_up_after_its_tries_and_try_again_starts_over(): void
    {
        AiSetting::current()->forceFill(['gemini_api_key' => 'test-key'])->save();
        $busy = true;
        Http::fake(['generativelanguage.googleapis.com/*' => function () use (&$busy) {
            return $busy
                ? Http::response(['error' => ['message' => 'busy']], 503)
                : Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode(['tanglish' => 'Okay', 'english' => 'Okay'])]]]]]]);
        }]);
        $this->uploadAs($this->editor)->assertCreated();
        $video = ReviewVideo::firstOrFail();
        $this->actingAs($this->admin)->post(route('reviews.comment', $video), ['voice' => $this->wav(), 'voice_seconds' => 1.5],
            ['Accept' => 'application/json'])->assertCreated();
        $note = ReviewComment::firstOrFail();

        for ($i = 0; $i < 6; $i++) {
            $this->travel(4)->minutes();
            \App\Services\ReviewPulse::retryVoice();
        }
        $this->assertSame('failed', $note->fresh()->voice_state);
        $this->assertSame(\App\Services\Ai\VoiceNoteTranscriber::MAX_ATTEMPTS, $note->fresh()->voice_attempts);

        $busy = false;
        $this->postJson(route('reviews.comment.transcribe', $note))->assertOk();
        $this->assertSame('done', $note->fresh()->voice_state);
        File::deleteDirectory(storage_path('app/private/reviews/voice/'.$video->id));
    }
}
