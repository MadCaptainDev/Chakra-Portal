<?php

namespace Tests\Feature;

use App\Models\AiSetting;
use App\Models\Client;
use App\Models\ReelTranscript;
use App\Models\SocialAccount;
use App\Models\SocialMediaItem;
use App\Models\User;
use App\Tools\Content\TranscribeReel;
use App\Tools\ToolException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReelTranscriberTest extends TestCase
{
    use RefreshDatabase;

    private User $writer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        AiSetting::current()->forceFill(['api_key' => 'gsk_test', 'provider' => AiSetting::PROVIDER_GROQ])->save();
        $this->writer = User::factory()->create(['role' => User::ROLE_EMPLOYEE]);
        $this->writer->syncPermissions(['scripts' => ['view']]);
        $this->writer->refresh();

        Http::fake([
            'graph.instagram.com/*' => Http::response(['media_url' => 'https://cdn.example/reel.mp4']),
            'api.groq.com/openai/v1/audio/transcriptions' => Http::response(['text' => 'ஸ்டெப் கட் நல்லா இருக்கும்', 'language' => 'Tamil', 'duration' => 37.4]),
            'api.groq.com/openai/v1/audio/translations' => Http::response(['text' => 'Step cut will look good']),
            'api.groq.com/openai/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => "Step cut nalla irukkum.\n---\nWhich haircuts suit which face."]]]]),
        ]);
    }

    private function clientReel(): SocialMediaItem
    {
        $client = Client::create(['name' => 'Riya', 'phone' => '9000000001']);
        $account = (new SocialAccount)->forceFill(['client_id' => $client->id, 'platform' => 'instagram', 'platform_user_id' => '1', 'access_token' => 't', 'status' => 'connected']);
        $account->save();

        return SocialMediaItem::create(['social_account_id' => $account->id, 'platform_media_id' => 'm1', 'permalink' => 'https://www.instagram.com/reel/ABC123/', 'media_product_type' => 'REELS', 'caption' => 'Haircuts!']);
    }

    public function test_a_client_reel_link_is_transcribed_translated_and_cleaned_up_once(): void
    {
        $media = $this->clientReel();

        $out = (new TranscribeReel)->handle(['url' => 'https://www.instagram.com/reel/ABC123/?igsh=xyz'], $this->writer);

        $this->assertSame('Tamil', $out['language']);
        $this->assertSame(37, $out['seconds']);
        $this->assertSame('Step cut nalla irukkum.', $out['tanglish']);
        $this->assertSame('Which haircuts suit which face.', $out['summary']);
        $this->assertSame('Step cut will look good', $out['english']);
        $this->assertSame($media->id, ReelTranscript::sole()->social_media_item_id);
        // Groq was given Instagram's fresh video link to fetch itself.
        Http::assertSent(fn ($r) => str_contains($r->url(), 'audio/transcriptions') && str_contains($r->body(), 'https://cdn.example/reel.mp4'));

        // Asking again is answered from what was kept.
        $sent = count(Http::recorded());
        (new TranscribeReel)->handle(['url' => 'https://www.instagram.com/reel/ABC123/'], $this->writer);
        $this->assertCount($sent, Http::recorded());
    }

    public function test_someone_elses_reel_says_to_upload_it(): void
    {
        $this->expectException(ToolException::class);
        $this->expectExceptionMessage('upload the video');
        (new TranscribeReel)->handle(['url' => 'https://www.instagram.com/reel/NOTOURS/'], $this->writer);
    }

    public function test_the_page_takes_an_uploaded_video_and_shows_the_result(): void
    {
        $this->actingAs($this->writer)->get(route('reel-transcripts.index'))->assertOk()->assertSee('Reel Transcriber');

        $response = $this->post(route('reel-transcripts.store'), ['video' => UploadedFile::fake()->create('reel.mp4', 2048, 'video/mp4')]);
        $t = ReelTranscript::sole();
        $response->assertRedirect(route('reel-transcripts.show', $t));
        $this->get(route('reel-transcripts.show', $t))->assertOk()->assertSee('Step cut nalla irukkum.')->assertSee('Which haircuts suit which face.');

        // Without scripts access, no page.
        $this->actingAs(User::factory()->create(['role' => User::ROLE_EMPLOYEE]))->get(route('reel-transcripts.index'))->assertForbidden();
    }
    public function test_with_a_gemini_key_the_video_goes_to_gemini_and_comes_back_in_all_four_versions(): void
    {
        $this->clientReel();
        AiSetting::current()->forceFill(['gemini_api_key' => 'AIza_test'])->save();
        Http::fake([
            'graph.instagram.com/*' => Http::response(['media_url' => 'https://cdn.example/reel.mp4']),
            'cdn.example/*' => Http::response(str_repeat('v', 2048)),
            'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                'language' => 'Tamil', 'tamil' => 'ஸ்டெப் கட் உங்களுக்கு செட் ஆகாது', 'tanglish' => ['Step cut ungalukku set aagaadhu.'],
                'english' => 'Step cut will not suit you.', 'summary' => 'Which haircuts suit which face shape.', 'seconds' => 37,
            ])]]]]]]),
        ]);

        $out = (new TranscribeReel)->handle(['url' => 'https://www.instagram.com/reel/ABC123/', 'refresh' => true], $this->writer);

        $this->assertSame('Step cut ungalukku set aagaadhu.', $out['tanglish']);
        $this->assertSame('Step cut will not suit you.', $out['english']);
        $this->assertSame(37, $out['seconds']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'gemini-3.8-flash:generateContent') && $r->hasHeader('x-goog-api-key', 'AIza_test')
            && data_get($r->data(), 'contents.0.parts.0.inline_data.mime_type') === 'video/mp4');
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'api.groq.com'));
    }
    public function test_when_every_gemini_model_is_busy_whisper_on_groq_takes_over(): void
    {
        $this->clientReel();
        AiSetting::current()->forceFill(['gemini_api_key' => 'AIza_test'])->save();
        Http::fake([
            'graph.instagram.com/*' => Http::response(['media_url' => 'https://cdn.example/reel.mp4']),
            'cdn.example/*' => Http::response(str_repeat('v', 2048)),
            'generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'This model is currently experiencing high demand.']], 503),
            'api.groq.com/openai/v1/audio/transcriptions' => Http::response(['text' => 'ஸ்டெப் கட் நல்லா இருக்கும்', 'language' => 'Tamil', 'duration' => 37.4]),
            'api.groq.com/openai/v1/audio/translations' => Http::response(['text' => 'Step cut will look good']),
            'api.groq.com/openai/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => "Step cut nalla irukkum.\n---\nWhich haircuts suit which face."]]]]),
        ]);

        $out = (new TranscribeReel)->handle(['url' => 'https://www.instagram.com/reel/ABC123/'], $this->writer);

        $this->assertSame('Step cut nalla irukkum.', $out['tanglish']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'generativelanguage.googleapis.com'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'audio/transcriptions'));
    }

    public function test_a_public_reel_is_found_through_business_discovery_and_its_poster_from_oembed(): void
    {
        AiSetting::current()->forceFill(['gemini_api_key' => 'AIza_test', 'meta_discovery_token' => 'EAA_test', 'meta_discovery_ig_id' => '999', 'meta_discovery_username' => 'chakra'])->save();
        Http::fake([
            'graph.facebook.com/v23.0/instagram_oembed*' => Http::response(['author_name' => 'competitor_salon']),
            'graph.facebook.com/v23.0/999*' => Http::response(['business_discovery' => ['media' => ['data' => [
                ['permalink' => 'https://www.instagram.com/reel/OTHER1/', 'media_url' => 'https://cdn.example/other.mp4'],
                ['permalink' => 'https://www.instagram.com/reel/PUB777/', 'media_url' => 'https://cdn.example/pub.mp4', 'caption' => 'Bridal look'],
            ]]]]),
            'cdn.example/*' => Http::response(str_repeat('v', 1024)),
            'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                'language' => 'Tamil', 'tamil' => 'x', 'tanglish' => 'Bridal look ready.', 'english' => 'Bridal look ready.', 'summary' => 'A bridal look.', 'seconds' => 20,
            ])]]]]]]),
        ]);

        $out = (new TranscribeReel)->handle(['url' => 'https://www.instagram.com/reel/PUB777/?igsh=abc'], $this->writer);

        $this->assertSame('Bridal look ready.', $out['tanglish']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'business_discovery.username') && str_contains(urldecode($r->url()), 'username(competitor_salon)'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'cdn.example/pub.mp4'));
    }

    private function withYtDlp(string $videoUrl = 'https://cdn.example/yt.mp4', int $exitCode = 0, string $stderr = ''): void
    {
        config(['services.ytdlp.binary' => PHP_BINARY, 'services.ytdlp.tmp' => '']);
        \Illuminate\Support\Facades\Process::fake(['*' => \Illuminate\Support\Facades\Process::result(
            output: $exitCode === 0 ? json_encode(['url' => $videoUrl, 'description' => 'Bridal look', 'duration' => 20.2]) : '',
            errorOutput: $stderr,
            exitCode: $exitCode,
        )]);
    }

    public function test_somebody_elses_reel_is_fetched_with_yt_dlp(): void
    {
        $this->withYtDlp();

        $out = (new TranscribeReel)->handle(['url' => 'https://www.instagram.com/reel/PUB777/?igsh=abc'], $this->writer);

        $this->assertSame('Step cut nalla irukkum.', $out['tanglish']);
        \Illuminate\Support\Facades\Process::assertRan(fn ($process) => in_array('https://www.instagram.com/reel/PUB777/?igsh=abc', $process->command, true)
            && in_array('--dump-json', $process->command, true));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'audio/transcriptions') && str_contains($r->body(), 'https://cdn.example/yt.mp4'));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'graph.facebook.com'));
    }

    public function test_a_client_reel_instagram_will_not_hand_over_falls_back_to_yt_dlp(): void
    {
        // The client's connection has lapsed, so Instagram's API cannot give the video.
        $this->clientReel()->socialAccount->forceFill(['access_token' => null])->save();
        $this->withYtDlp();

        (new TranscribeReel)->handle(['url' => 'https://www.instagram.com/reel/ABC123/'], $this->writer);

        Http::assertSent(fn ($r) => str_contains($r->url(), 'audio/transcriptions') && str_contains($r->body(), 'https://cdn.example/yt.mp4'));
    }

    public function test_a_reel_yt_dlp_cannot_open_says_why(): void
    {
        $this->withYtDlp(exitCode: 1, stderr: "ERROR: [Instagram] PUB777: Requested content is not available, rate-limit reached or login required. Use --cookies\n");

        $this->expectException(ToolException::class);
        $this->expectExceptionMessage('Upload the video instead');
        (new TranscribeReel)->handle(['url' => 'https://www.instagram.com/reel/PUB777/'], $this->writer);
    }

    public function test_without_the_connection_a_public_reel_says_how_to_get_it(): void
    {
        $this->expectException(ToolException::class);
        $this->expectExceptionMessage('upload the video');
        (new TranscribeReel)->handle(['url' => 'https://www.instagram.com/reel/PUB777/'], $this->writer);
    }
}
