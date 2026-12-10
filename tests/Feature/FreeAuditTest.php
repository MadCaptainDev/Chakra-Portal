<?php

namespace Tests\Feature;

use App\Models\Enquiry;
use App\Models\InstagramAudit;
use App\Services\Audit\AuditStats;
use App\Services\Audit\InstagramAuditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FreeAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** @return list<array<string, mixed>> */
    private function posts(): array
    {
        $posts = [];
        foreach (range(0, 9) as $i) {
            $posts[] = [
                'shortCode' => 'POST'.$i,
                'type' => $i % 3 === 0 ? 'Image' : 'Video',
                'timestamp' => now()->subDays($i * 3)->toIso8601String(),
                'videoPlayCount' => $i % 3 === 0 ? null : 1000 * ($i + 1),
                'likesCount' => 50 + $i,
                'commentsCount' => 4,
                'caption' => $i === 1 ? 'Call us to book your table 📞' : 'Fresh biryani today',
                'videoDuration' => 22,
                'hashtags' => ['trichy'],
                'displayUrl' => 'https://cdn.example/p'.$i.'.jpg',
            ];
        }

        return $posts;
    }

    private function fakeApify(array $profile = []): void
    {
        Http::fake(function (Request $request) use ($profile) {
            if (str_contains($request->url(), 'api.apify.com')) {
                return $request['resultsType'] === 'details'
                    ? Http::response([array_merge(['username' => 'suryas_test', 'fullName' => 'Surya Restaurant', 'followersCount' => 4000, 'postsCount' => 300, 'private' => false, 'externalUrl' => 'https://example.com', 'businessCategoryName' => 'Restaurant'], $profile)])
                    : Http::response($this->posts());
            }

            return Http::response('', 404); // pictures and videos: not needed here
        });
    }

    public function test_a_handle_is_read_from_a_link_an_at_or_the_bare_name(): void
    {
        $this->assertSame('suryas_restaurant', InstagramAudit::handleFrom('https://www.instagram.com/suryas_restaurant/?hl=en'));
        $this->assertSame('suryas.restaurant', InstagramAudit::handleFrom(' @Suryas.Restaurant '));
        $this->assertNull(InstagramAudit::handleFrom('not a handle!'));
        $this->assertNull(InstagramAudit::handleFrom('https://www.instagram.com/reel/ABC/'));
    }

    public function test_the_form_saves_the_lead_first_and_sends_the_visitor_to_the_report(): void
    {
        $this->fakeApify();

        $this->get(route('audit.create'))->assertOk()->assertSee('Audit my Instagram');

        $response = $this->post(route('audit.store'), [
            'instagram' => 'https://instagram.com/suryas_test', 'name' => 'Surya', 'phone' => '98765 43210',
            'business_type' => 'Restaurant / café / sweets',
        ]);

        $audit = InstagramAudit::sole();
        $response->assertRedirect(route('audit.show', $audit));
        $this->assertSame('suryas_test', $audit->username);
        $enquiry = Enquiry::sole();
        $this->assertSame('audit', $enquiry->source);
        $this->assertNull($enquiry->email);
        $this->assertSame($enquiry->id, $audit->enquiry_id);
    }

    public function test_a_spam_bot_filling_the_honeypot_is_turned_away(): void
    {
        $this->post(route('audit.store'), ['instagram' => 'x', 'name' => 'Bot', 'phone' => '9876543210', 'website' => 'spam'])
            ->assertSessionHasErrors('website');
        $this->assertSame(0, Enquiry::count());
    }

    public function test_an_audit_is_scored_from_the_real_numbers_and_shown(): void
    {
        $this->fakeApify();
        // The WhatsApp button only appears when the studio number is set;
        // set it here rather than rely on whatever .env the run happens to have.
        config(['studio.whatsapp' => '+91 98765 43210']);
        $audit = InstagramAudit::create(['username' => 'suryas_test', 'name' => 'Surya', 'phone' => '9876543210']);

        app(InstagramAuditor::class)->run($audit);

        $audit->refresh();
        $this->assertSame(InstagramAudit::STATUS_DONE, $audit->status);
        $this->assertSame(4000, $audit->stats['followers']);
        $this->assertSame(60, $audit->stats['reels_share']); // 6 of the 10 posts are reels
        $this->assertSame($audit->report['score']['total'], $audit->score);
        $this->assertNull($audit->report['ai']); // no Gemini key in tests: numbers only
        $this->assertArrayNotHasKey('video_url', $audit->posts[0]);

        $this->get(route('audit.show', $audit))->assertOk()
            ->assertSee('@suryas_test')->assertSee($audit->score.'<span', false)
            ->assertSee('Fix these first')->assertSee('wa.me', false)
            ->assertSee('we\'ll send them to you on WhatsApp', false);
    }

    public function test_a_private_account_fails_with_a_reason(): void
    {
        $this->fakeApify(['private' => true]);
        $audit = InstagramAudit::create(['username' => 'suryas_test', 'name' => 'Surya', 'phone' => '9876543210']);

        app(InstagramAuditor::class)->run($audit);

        $this->assertSame(InstagramAudit::STATUS_FAILED, $audit->fresh()->status);
        $this->assertStringContainsString('private account', $audit->fresh()->error);
        $this->get(route('audit.show', $audit))->assertOk()->assertSee('private account');
    }

    public function test_the_same_handle_within_three_days_reuses_the_report_and_spends_nothing(): void
    {
        $this->fakeApify();
        $first = InstagramAudit::create(['username' => 'suryas_test', 'name' => 'A', 'phone' => '9876543210']);
        app(InstagramAuditor::class)->run($first);
        $calls = count(Http::recorded());

        $second = InstagramAudit::create(['username' => 'suryas_test', 'name' => 'B', 'phone' => '9876543211']);
        app(InstagramAuditor::class)->run($second);

        $this->assertCount($calls, Http::recorded());
        $this->assertSame($first->fresh()->score, $second->fresh()->score);
        $this->assertSame(InstagramAudit::STATUS_DONE, $second->fresh()->status);
    }

    public function test_past_the_daily_limit_the_lead_is_kept_and_the_team_does_it_by_hand(): void
    {
        config(['studio.audit_daily_limit' => 0]);
        Http::fake();

        $this->post(route('audit.store'), ['instagram' => '@suryas_test', 'name' => 'Surya', 'phone' => '9876543210']);

        $this->assertSame(1, Enquiry::count());
        $this->assertSame(InstagramAudit::STATUS_FAILED, InstagramAudit::sole()->status);
        $this->assertStringContainsString('by hand', InstagramAudit::sole()->error);
        Http::assertNothingSent();
    }

    public function test_a_run_that_died_is_reported_as_failed_to_the_waiting_page(): void
    {
        $audit = InstagramAudit::create(['username' => 'suryas_test', 'name' => 'Surya', 'phone' => '9876543210']);
        $audit->forceFill(['status' => InstagramAudit::STATUS_RUNNING, 'started_at' => now()->subMinutes(20)])->save();

        $this->getJson(route('audit.status', $audit))->assertJson(['finished' => true, 'status' => 'failed']);
    }

    public function test_the_waiting_page_polls_until_the_audit_is_done(): void
    {
        $audit = InstagramAudit::create(['username' => 'suryas_test', 'name' => 'Surya', 'phone' => '9876543210']);

        $this->get(route('audit.show', $audit))->assertOk()->assertSee('Auditing @suryas_test')->assertSee(route('audit.status', $audit), false);
        $this->getJson(route('audit.status', $audit))->assertJson(['finished' => false]);
    }

    public function test_hidden_like_counts_are_left_out_of_engagement_not_counted_as_zero(): void
    {
        $posts = [
            ['shortCode' => 'A', 'type' => 'Image', 'timestamp' => now()->toIso8601String(), 'likesCount' => 100, 'commentsCount' => 0],
            ['shortCode' => 'B', 'type' => 'Image', 'timestamp' => now()->toIso8601String(), 'likesCount' => -1, 'commentsCount' => 0],
        ];

        $stats = AuditStats::from(['followersCount' => 1000], $posts);

        $this->assertSame(10.0, (float) $stats['engagement_rate']);
        $this->assertNull(collect($stats['posts'])->firstWhere('short_code', 'B')['likes']);
    }

    public function test_the_report_shows_while_the_reel_ideas_are_still_being_written(): void
    {
        $audit = InstagramAudit::create(['username' => 'suryas_test', 'name' => 'Surya', 'phone' => '9876543210']);
        $audit->forceFill([
            'status' => InstagramAudit::STATUS_DONE, 'finished_at' => now(), 'score' => 55,
            'stats' => ['followers' => 4000, 'sample' => 10], 'report' => ['score' => ['total' => 55], 'checks' => ['good' => [], 'fix' => []], 'ai' => null, 'ai_pending' => true],
        ])->save();

        $this->getJson(route('audit.status', $audit))->assertJson(['finished' => true, 'ai_pending' => true]);
        $this->get(route('audit.show', $audit))->assertOk()->assertSee('writing 3 ideas for you');

        // Gemini died with its process: after the stuck window the page stops waiting.
        $audit->forceFill(['finished_at' => now()->subMinutes(20)])->save();
        $this->getJson(route('audit.status', $audit))->assertJson(['ai_pending' => false]);
        $this->get(route('audit.show', $audit))->assertSee('send them to you on WhatsApp');
    }

    private function doneAudit(int $score = 68): InstagramAudit
    {
        $audit = InstagramAudit::create(['username' => 'suryas_test', 'name' => 'Surya', 'phone' => '9876543210']);
        $audit->forceFill([
            'status' => InstagramAudit::STATUS_DONE, 'finished_at' => now(), 'score' => $score,
            'profile' => ['username' => 'suryas_test'],
            'stats' => ['followers' => 4000, 'sample' => 10, 'median_views' => 9000, 'views_per_follower' => 2.25],
            'report' => ['score' => ['total' => $score], 'checks' => ['good' => [], 'fix' => []], 'ai' => null, 'ai_pending' => false],
        ])->save();

        return $audit;
    }

    public function test_a_finished_audit_has_a_story_picture_and_a_running_one_does_not(): void
    {
        $audit = $this->doneAudit();
        $file = public_path('uploads/audits/'.$audit->token.'-story.jpg');

        try {
            $response = $this->get(route('audit.story', $audit))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
            [$width, $height] = getimagesize($file);
            $this->assertSame([1080, 1920], [$width, $height]);

            $this->get(route('audit.story', $audit).'?download=1')->assertOk()->assertDownload('instagram-audit-suryas_test.jpg');
        } finally {
            @unlink($file);
        }

        $running = InstagramAudit::create(['username' => 'other', 'name' => 'X', 'phone' => '9876543210']);
        $this->get(route('audit.story', $running))->assertNotFound();
    }

    public function test_the_story_shows_a_good_score_and_the_plan_instead_of_a_poor_one(): void
    {
        $this->assertTrue(\App\Services\Audit\StoryCard::showsScore($this->doneAudit(68)));
        $this->assertFalse(\App\Services\Audit\StoryCard::showsScore($this->doneAudit(38)));
        // In the business's own voice, with its real number.
        $this->assertSame('My reels reach 9K views each', \App\Services\Audit\StoryCard::highlightLine(['median_views' => 9000, 'views_per_follower' => 2.25]));
        $this->assertSame('Now fixing the 3 things that matter most', \App\Services\Audit\StoryCard::highlightLine([]));
    }

    public function test_the_report_offers_the_story_with_a_link_that_credits_the_sharer(): void
    {
        $audit = $this->doneAudit();

        $this->get(route('audit.show', $audit))->assertOk()
            ->assertSee('Share it to your story')
            ->assertSee('ref='.substr($audit->token, 0, 10), false)
            ->assertSee('utm_campaign=audit-story', false);
    }

    public function test_a_lead_from_a_shared_story_is_credited_to_whoever_shared_it(): void
    {
        $sharer = $this->doneAudit();
        Http::fake();
        $ref = substr($sharer->token, 0, 10);

        $this->get(route('audit.create', ['ref' => $ref]))->assertOk()->assertSee('name="ref" value="'.$ref.'"', false);
        $this->post(route('audit.store'), ['instagram' => '@newshop', 'name' => 'New Shop', 'phone' => '9876500000', 'ref' => $ref]);

        $enquiry = Enquiry::sole();
        $this->assertSame('audit-share', $enquiry->source);
        $this->assertStringContainsString('@suryas_test', $enquiry->prompted_by);
    }

    public function test_the_score_adds_up_to_at_most_a_hundred(): void
    {
        $best = ['posts_per_week' => 5, 'days_since_last_post' => 1, 'reels_share' => 100, 'views_per_follower' => 2, 'engagement_rate' => 5, 'bio_has_link' => true, 'cta_share' => 60];
        $this->assertSame(100, AuditStats::score($best)['total']);

        $quiet = ['posts_per_week' => 0.2, 'days_since_last_post' => 40, 'reels_share' => 0, 'views_per_follower' => null, 'engagement_rate' => 0.1, 'bio_has_link' => false, 'cta_share' => 0];
        $this->assertLessThan(30, AuditStats::score($quiet)['total']);
    }

    public function test_an_audit_lead_shows_its_report_and_a_whatsapp_reply_in_the_inbox(): void
    {
        $enquiry = Enquiry::create(['name' => 'Surya', 'phone' => '98765 43210', 'message' => 'Asked for a free reel audit of @suryas_test.', 'source' => 'audit']);
        $audit = InstagramAudit::create(['username' => 'suryas_test', 'name' => 'Surya', 'phone' => '9876543210', 'enquiry_id' => $enquiry->id]);
        $admin = \App\Models\User::factory()->create(['role' => \App\Models\User::ROLE_ADMIN]);

        $this->actingAs($admin)->get(route('enquiries.show', $enquiry))->assertOk()
            ->assertSee(route('audit.show', $audit), false)->assertSee('wa.me/919876543210', false)->assertDontSee('Reply by email');
    }
}
