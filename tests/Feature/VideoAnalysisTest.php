<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ContentItem;
use App\Models\McpToken;
use App\Models\TimesheetEntry;
use App\Models\Todo;
use App\Models\User;
use App\Models\UserPermission;
use App\Services\Videos\VideoAnalysis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Video Analysis (/video-analysis) and the video_analysis MCP tool: every
 * posted reel by type, duration, edit time, performance and editor.
 */
class VideoAnalysisTest extends TestCase
{
    use RefreshDatabase;

    private User $gokul;

    private User $sanjai;

    private ContentItem $reel;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 18:00:00');

        $this->gokul = User::factory()->create(['name' => 'Gokul', 'role' => User::ROLE_EMPLOYEE]);
        $this->sanjai = User::factory()->create(['name' => 'Sanjai', 'role' => User::ROLE_EMPLOYEE]);
        $client = Client::factory()->create(['name' => 'Janet']);

        // A reel: a 42s cut, Gokul edited 2h on the card and Sanjai 30m on the timesheet, 18,000 views.
        $this->reel = ContentItem::factory()->create([
            'source' => 'reel', 'title' => 'Janet - Pregnancy cravings', 'venture' => 'Janet', 'status' => 'Published',
            'published_date' => '2026-12-05', 'shoot_date' => '2026-11-28', 'editor' => 'Sanjai', 'post_type' => 'Reel',
        ]);
        Carbon::setTestNow('2026-12-02 10:00:00');
        $card = Todo::create(['user_id' => $this->gokul->id, 'title' => $this->reel->title, 'content_item_id' => $this->reel->id, 'kind' => 'reel', 'board' => Todo::BOARD_EDITING, 'starts_on' => '2026-12-02', 'due_on' => '2026-12-03']);
        $card->moveTo(Todo::STATUS_STARTED, $this->gokul);
        Carbon::setTestNow('2026-12-02 12:00:00');
        $card->moveTo(Todo::STATUS_COMPLETED, $this->gokul);
        $card->forceFill(['ready_at' => '2026-12-03 09:00:00', 'posted_at' => '2026-12-05 19:00:00'])->save();
        Carbon::setTestNow('2026-12-10 18:00:00');

        DB::table('review_videos')->insert(['todo_id' => $card->id, 'version' => 1, 'duration' => 42.4, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        TimesheetEntry::create(['user_id' => $this->sanjai->id, 'worked_on' => '2026-12-03', 'task' => 'Edit — Janet - Pregnancy cravings', 'task_type' => TimesheetEntry::TASK_EDITING, 'venture' => 'Janet', 'minutes' => 30]);

        $account = DB::table('social_accounts')->insertGetId(['client_id' => $client->id, 'platform' => 'instagram', 'platform_user_id' => 'ig1', 'username' => 'janet', 'status' => 'connected', 'created_at' => now(), 'updated_at' => now()]);
        $media = DB::table('social_media_items')->insertGetId(['social_account_id' => $account, 'platform_media_id' => 'm1', 'media_type' => 'VIDEO', 'media_product_type' => 'REELS', 'permalink' => 'https://instagram.com/reel/x', 'posted_at' => '2026-12-05 19:05:00', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([['views', 12000, '2026-12-06'], ['views', 18000, '2026-12-09'], ['likes', 410, '2026-12-09'], ['total_interactions', 520, '2026-12-09']] as $n => [$metric, $value, $day]) {
            DB::table('social_insights')->insert(['social_account_id' => $account, 'social_media_item_id' => $media, 'metric' => $metric, 'metric_type' => 'total_value', 'value' => $value, 'period' => 'lifetime', 'period_start' => $day, 'period_end' => $day, 'dedupe_key' => 'k'.$n, 'fetched_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->reel->forceFill(['social_media_item_id' => $media])->save();

        // Its script is tagged Skit, so its type is Comedy / Skit.
        DB::table('scripts')->insert(['title' => $this->reel->title, 'content_item_id' => $this->reel->id, 'content_style_id' => DB::table('taxonomy_terms')->where('type', 'content_style')->where('slug', 'skit')->value('id'), 'created_at' => now(), 'updated_at' => now()]);

        // A posted reel with no script (its type read from the title), and an old reel planned in the Post planner.
        ContentItem::factory()->create(['source' => 'reel', 'title' => 'Janet - Rating 5 baby foods', 'venture' => 'Janet', 'status' => 'Published', 'published_date' => '2026-12-06', 'editor' => null]);
        ContentItem::factory()->create(['source' => 'post', 'post_type' => 'Reel', 'title' => 'Old long video', 'venture' => 'Janet', 'status' => 'Published', 'published_date' => '2025-01-06']);

        // Left out on purpose: not posted yet, delivered rather than posted, stories, picture posts and YouTube rows.
        foreach ([['reel', 'Video Ready', 'Janet ready reel'], ['reel', 'Scheduled', 'Janet scheduled reel'], ['reel', 'Delivered', 'Janet delivered reel'], ['reel', 'To Be Edited', 'Janet unposted reel'],
            ['story', 'Published', 'Janet story'], ['youtube', 'Published', 'Janet YouTube upload']] as [$source, $status, $title]) {
            ContentItem::factory()->create(['source' => $source, 'title' => $title, 'venture' => 'Janet', 'status' => $status, 'published_date' => '2026-12-07']);
        }
        ContentItem::factory()->create(['source' => 'post', 'post_type' => 'Carousel', 'title' => 'Janet picture post', 'venture' => 'Janet', 'status' => 'Published', 'published_date' => '2026-12-07']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function viewer(bool $money = false): User
    {
        $u = User::factory()->create(['role' => User::ROLE_EMPLOYEE]);
        UserPermission::create(['user_id' => $u->id, 'module' => 'video-analysis', 'ability' => 'view']);
        if ($money) {
            UserPermission::create(['user_id' => $u->id, 'module' => 'invoices', 'ability' => 'view']);
        }

        return $u;
    }

    public function test_a_reel_is_one_record_with_its_length_edit_time_views_and_editor(): void
    {
        $r = VideoAnalysis::records()->firstWhere('id', $this->reel->id);

        $this->assertSame('skit', $r['format']);
        $this->assertSame('script', $r['format_from']);
        $this->assertSame('2026-12-05', $r['published_date']); // the day it was posted
        $this->assertSame(42.4, $r['duration_seconds']);
        $this->assertSame('cut', $r['duration_from']);
        $this->assertSame('30_60', $r['duration_bucket']);
        $this->assertSame(150, $r['edit_minutes']); // 120 on the card + 30 on the timesheet
        $this->assertSame('1_3h', $r['edit_bucket']);
        $this->assertSame('2026-12-02', $r['edit_started']);
        $this->assertSame('2026-12-03', $r['edit_finished']);
        $this->assertSame(1, $r['edit_days']);
        $this->assertSame(7, $r['shoot_to_post_days']); // shot 28 Nov, posted 5 Dec
        $this->assertSame('Gokul', $r['editor']); // most minutes, not the planner's "Sanjai"
        $this->assertSame(['Sanjai'], $r['helpers']);
        $this->assertSame(18000, $r['views']); // the latest sync, not the first
        $this->assertSame(410, $r['likes']);
        $this->assertSame('10k_50k', $r['performance_bucket']);
    }

    public function test_filters_and_segments(): void
    {
        $recent = VideoAnalysis::records(['from' => '2026-12-01', 'to' => '2026-12-31']);
        $this->assertCount(2, $recent);

        $summary = VideoAnalysis::summary($recent);
        $formats = collect($summary['groups']['format']['segments'])->pluck('videos', 'key');
        $this->assertSame(['skit' => 1, 'rating-ranking' => 1], $formats->all());
        $this->assertSame('Comedy / Skit', collect($summary['groups']['format']['segments'])->firstWhere('key', 'skit')['label']);
        $this->assertSame('title', $recent->firstWhere('title', 'Janet - Rating 5 baby foods')['format_from']);
        $this->assertSame(18000, $summary['totals']['total_views']);
        $this->assertSame(1, $summary['totals']['with_views']);
        $this->assertSame('no_data', collect($summary['groups']['performance']['segments'])->last()['key']);

        $this->assertCount(1, VideoAnalysis::records(['editor' => (string) $this->gokul->id]));
        $this->assertCount(1, VideoAnalysis::records(['editor' => 'gokul']));
        $this->assertCount(1, VideoAnalysis::records(['performance' => '10k_50k']));
        $this->assertCount(2, VideoAnalysis::records(['edit_time' => 'none']));
        $this->assertCount(1, VideoAnalysis::records(['format' => 'rating-ranking']));
        $this->assertSame('untagged', VideoAnalysis::records(['q' => 'old long'])->first()['format']);
    }

    public function test_the_page_and_its_data_need_the_permission(): void
    {
        $nobody = User::factory()->create(['role' => User::ROLE_EMPLOYEE]);
        $this->actingAs($nobody)->get('/video-analysis')->assertForbidden();
        $this->actingAs($nobody)->getJson('/video-analysis/data')->assertForbidden();

        // The page is a shell; the reels arrive from data().
        $this->actingAs($this->viewer())->get('/video-analysis')
            ->assertOk()->assertSee('videoAnalysis(', false)->assertSee('Rating');

        $data = $this->actingAs($this->viewer())->getJson('/video-analysis/data')->assertOk();
        $rows = collect($data->json('rows'));
        $reel = $rows->firstWhere('id', $this->reel->id);
        $this->assertSame('Janet - Pregnancy cravings', $reel['t']);
        $this->assertSame('skit', $reel['f']);
        $this->assertSame(150, $reel['em']);
        $this->assertSame('Gokul', $reel['e']);
        $this->assertSame(18000, $reel['v']);
        $this->assertSame('10k_50k', $reel['pb']);
        $this->assertSame('2026-12-10', $data->json('today'));
    }

    public function test_the_data_is_revalidated_by_etag(): void
    {
        $viewer = $this->viewer();
        $etag = $this->actingAs($viewer)->getJson('/video-analysis/data')->assertOk()->headers->get('ETag');
        $this->assertNotEmpty($etag);

        $this->actingAs($viewer)->withHeaders(['If-None-Match' => $etag])->get('/video-analysis/data')->assertStatus(304);
    }

    public function test_only_posted_reels_and_no_money(): void
    {
        $titles = VideoAnalysis::records()->pluck('title');
        $this->assertSame(['Janet - Pregnancy cravings', 'Janet - Rating 5 baby foods', 'Old long video'], $titles->sort()->values()->all());

        $body = $this->actingAs($this->viewer(money: true))->getJson('/video-analysis/data')->assertOk()->getContent();
        foreach (['Janet picture post', 'Janet YouTube upload', 'Janet story', 'Janet ready reel', 'Janet scheduled reel', 'Janet delivered reel', 'invoiced', '₹'] as $absent) {
            $this->assertStringNotContainsString($absent, $body);
        }
    }

    public function test_csv_export_follows_the_filters(): void
    {
        $csv = $this->actingAs($this->viewer())->get('/video-analysis/export?range=all&format=rating-ranking')
            ->assertOk()->streamedContent();

        $this->assertStringContainsString('Edit minutes', $csv);
        $this->assertStringContainsString('Janet - Rating 5 baby foods', $csv);
        $this->assertStringNotContainsString('Janet - Pregnancy cravings', $csv);
    }

    public function test_the_sidebar_lists_it_for_people_with_the_permission(): void
    {
        $keys = \App\Support\AdminNav::keys($this->viewer());
        $this->assertContains('video-analysis', $keys);
        $this->assertNotContains('video-analysis', \App\Support\AdminNav::keys(User::factory()->create(['role' => User::ROLE_EMPLOYEE])));

        // Right under Chakra Planner, and a tab on the Planner page.
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $content = collect(\App\Support\AdminNav::sections($admin))->firstWhere('label', 'Content')['items'];
        $this->assertSame(['planner', 'video-analysis'], array_slice(array_column($content, 'key'), 0, 2));
        $this->actingAs($admin)->get('/dashboard')->assertSee('Video Analysis');
        $this->actingAs($admin)->get('/planner')->assertSee(route('video-analysis.index'));
    }

    public function test_the_mcp_tool_returns_the_same_analysis(): void
    {
        $token = McpToken::issue($this->viewer(), 'Test')['plain'];
        $call = fn (array $args) => $this->withHeaders(['Authorization' => 'Bearer '.$token])->postJson(route('mcp'), [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'video_analysis', 'arguments' => $args],
        ])->assertOk()->json('result');

        $result = $call(['from' => '2026-12-01', 'to' => '2026-12-31', 'group_by' => 'editor', 'sort_by' => 'views']);
        $this->assertArrayNotHasKey('isError', $result, $result['content'][0]['text'] ?? '');
        $data = json_decode($result['content'][0]['text'], true);

        $this->assertSame(2, $data['records_total']);
        $this->assertSame(['editor'], array_keys($data['segments']));
        $this->assertSame('Janet - Pregnancy cravings', $data['records'][0]['title']);
        $this->assertSame(150, $data['records'][0]['edit_minutes']);
        $this->assertSame('Gokul', $data['records'][0]['editor']);
        $this->assertArrayNotHasKey('invoiced_per_video', $data);

        $bad = $call(['from' => 'yesterday']);
        $this->assertTrue($bad['isError'] ?? false);

        // Someone without the permission does not get the tool at all.
        $other = McpToken::issue(User::factory()->create(['role' => User::ROLE_EMPLOYEE]), 'Test')['plain'];
        $names = collect($this->withHeaders(['Authorization' => 'Bearer '.$other])->postJson(route('mcp'), ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->json('result.tools'))->pluck('name');
        $this->assertNotContains('video_analysis', $names);
    }
}
