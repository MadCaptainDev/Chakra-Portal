<?php

namespace App\Services\Audit;

use App\Models\CompetitorSetting;
use App\Models\InstagramAudit;
use App\Services\Competitors\ApifyClient;
use App\Services\Competitors\GeminiVideoAnalyzer;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Runs one free reel audit: Apify reads the public profile and latest posts,
 * AuditStats turns them into numbers and a score, and Gemini watches the best
 * reel to say why it worked and suggest three reels to make next.
 *
 * The AI part is a bonus, never a dependency: if Gemini is busy or the video
 * will not download, the report still goes out with its numbers and
 * findings, and says the studio will send the ideas on WhatsApp.
 *
 * Pictures are copied to public/uploads/audits: Instagram's image links
 * expire within days and the report link is meant to keep working.
 */
class InstagramAuditor
{
    private const FOLDER = 'uploads/audits';

    private const MAX_VIDEO_BYTES = 40 * 1024 * 1024;

    /** Per Gemini call, and one try per model: a busy Gemini gives up in about a minute, not five. */
    private const GEMINI_SECONDS = 75;

    public function run(InstagramAudit $audit): void
    {
        $audit->forceFill(['status' => InstagramAudit::STATUS_RUNNING, 'started_at' => now(), 'error' => null])->save();

        try {
            if ($this->reuse($audit)) {
                return;
            }

            [$profile, $items] = ApifyClient::make()->profileAndPosts($audit->username);
            if (! $profile) {
                $this->fail($audit, "We couldn't find @{$audit->username} on Instagram. Check the spelling and try again.");

                return;
            }
            if (! empty($profile['private'])) {
                $this->fail($audit, "@{$audit->username} is a private account, so its posts can't be read. Make it public (or a business account) and try again — or just message us.");

                return;
            }

            $stats = AuditStats::from($profile, $items);
            if ($stats['sample'] === 0) {
                $this->fail($audit, "@{$audit->username} has no public posts yet — so there's nothing to audit. Message us and we'll plan your first reels with you.");

                return;
            }

            $score = AuditStats::score($stats);
            $report = ['score' => $score, 'checks' => AuditStats::checks($stats), 'ai' => null];

            $audit->forceFill([
                'profile' => [
                    'username' => $profile['username'] ?? $audit->username,
                    'full_name' => $profile['fullName'] ?? null,
                    'biography' => mb_substr((string) ($profile['biography'] ?? ''), 0, 400),
                    'category' => $profile['businessCategoryName'] ?? null,
                    'verified' => (bool) ($profile['verified'] ?? false),
                    'picture' => $this->keepImage($profile['profilePicUrl'] ?? null, $audit, 'avatar', 160),
                ],
                'posts' => $this->keepPosts($stats['posts'], $audit),
                'stats' => collect($stats)->except('posts')->all(),
                'score' => $score['total'],
                'report' => $report,
            ])->save();

            // The numbers are the report: show it now. The AI part fills in
            // while the visitor reads (Gemini can take minutes when busy).
            $audit->forceFill(['report' => $report + ['ai_pending' => true], 'status' => InstagramAudit::STATUS_DONE, 'finished_at' => now()])->save();

            try {
                $report['ai'] = $this->ai($audit, $stats);
            } catch (Throwable $e) {
                Log::error('Free audit: AI part skipped', ['audit_id' => $audit->id, 'error' => mb_substr($e->getMessage(), 0, 300)]);
            }

            $audit->forceFill(['report' => $report + ['ai_pending' => false]])->save();
        } catch (Throwable $e) {
            report($e);
            $this->fail($audit, 'Instagram did not answer in time. We have your details and will send the audit on WhatsApp shortly.');
        }
    }

    /** The same handle, audited a moment ago: answer from that report and spend nothing. */
    private function reuse(InstagramAudit $audit): bool
    {
        $recent = InstagramAudit::query()
            ->where('username', $audit->username)->where('id', '!=', $audit->id)
            ->where('status', InstagramAudit::STATUS_DONE)
            ->where('finished_at', '>=', now()->subHours(InstagramAudit::REUSE_HOURS))
            ->latest('finished_at')->first();

        if (! $recent) {
            return false;
        }

        $audit->forceFill(['report' => ['ai_pending' => false] + (array) $recent->report] + $recent->only(['profile', 'posts', 'stats', 'score']) + [
            'status' => InstagramAudit::STATUS_DONE,
            'finished_at' => now(),
        ])->save();

        return true;
    }

    private function fail(InstagramAudit $audit, string $message): void
    {
        $audit->forceFill(['status' => InstagramAudit::STATUS_FAILED, 'error' => $message, 'finished_at' => now()])->save();
    }

    /**
     * The posts as the report shows them, pictures copied locally (the three
     * the report shows) and video links dropped (they expire, and are only
     * needed during the run).
     *
     * @param  list<array<string, mixed>>  $posts
     * @return list<array<string, mixed>>
     */
    private function keepPosts(array $posts, InstagramAudit $audit): array
    {
        $shown = collect($posts)->sortByDesc(fn ($p) => $p['views'] ?? (($p['likes'] ?? 0) + $p['comments']))->take(3)->pluck('short_code')->all();

        return array_map(function (array $p) use ($shown, $audit) {
            $p['image'] = in_array($p['short_code'], $shown, true) ? $this->keepImage($p['image_url'], $audit, $p['short_code'], 360) : null;
            unset($p['image_url'], $p['video_url']);

            return $p;
        }, $posts);
    }

    /** A small local copy of an Instagram picture; null when it cannot be had. */
    private function keepImage(?string $url, InstagramAudit $audit, string $name, int $width): ?string
    {
        if (! $url || ! function_exists('imagewebp')) {
            return null;
        }

        try {
            $response = Http::timeout(15)->get($url);
            $image = $response->successful() ? @imagecreatefromstring($response->body()) : false;
            if (! $image) {
                return null;
            }
            $height = (int) round(imagesy($image) * $width / max(1, imagesx($image)));
            $small = imagescale($image, $width, $height, IMG_BICUBIC);
            @mkdir(public_path(self::FOLDER), 0755, true);
            $path = self::FOLDER.'/'.$audit->token.'-'.preg_replace('/[^A-Za-z0-9_-]/', '', $name).'.webp';
            imagewebp($small, public_path($path), 70);
            imagedestroy($image);
            imagedestroy($small);

            return $path;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Gemini watches the best reel and answers in JSON: why it worked, the
     * hook, and three reels to make next. It is given the numbers; it is told
     * not to produce any of its own.
     *
     * @param  array<string, mixed>  $stats
     * @return array<string, mixed>|null
     */
    private function ai(InstagramAudit $audit, array $stats): ?array
    {
        if (! CompetitorSetting::current()->geminiKey()) {
            return null;
        }

        $best = collect($stats['posts'])->firstWhere('short_code', $stats['best_post']);
        if (! $best || blank($best['video_url'])) {
            return null;
        }

        $video = Http::timeout(60)->get($best['video_url']);
        if (! $video->successful() || strlen($video->body()) > self::MAX_VIDEO_BYTES) {
            throw new RuntimeException('The best reel could not be downloaded.');
        }

        $gemini = GeminiVideoAnalyzer::make();
        $gemini->askSeconds = self::GEMINI_SECONDS;
        $file = $gemini->uploadVideo($video->body(), $video->header('Content-Type') ?: 'video/mp4');
        $raw = $gemini->ask($file['uri'], $file['mimeType'], $this->prompt($audit, $stats, $best), [
            'responseMimeType' => 'application/json',
            'temperature' => 0.6,
        ], maxRetries: 1);

        $out = json_decode(trim(preg_replace('/^```(?:json)?|```$/m', '', $raw)), true);
        if (! is_array($out) || empty($out['ideas'])) {
            throw new RuntimeException('Gemini did not return a readable audit.');
        }

        $line = fn ($v, $max = 300) => mb_substr(trim((string) $v), 0, $max);

        return [
            'headline' => $line($out['headline'] ?? '', 160),
            'best_reel' => [
                'short_code' => $best['short_code'],
                'why' => $line($out['best_reel_why'] ?? '', 400),
                'hook' => $line($out['hook_review'] ?? '', 400),
            ],
            'ideas' => collect((array) $out['ideas'])->take(3)->map(fn ($i) => [
                'title' => $line($i['title'] ?? '', 90),
                'hook' => $line($i['hook'] ?? '', 160),
                'why' => $line($i['why'] ?? '', 240),
            ])->filter(fn ($i) => $i['title'] !== '')->values()->all(),
        ];
    }

    /** @param array<string, mixed> $stats */
    private function prompt(InstagramAudit $audit, array $stats, array $best): string
    {
        $captions = collect($stats['posts'])->take(12)
            ->map(fn ($p) => '- ['.$p['type'].', '.($p['views'] !== null ? number_format($p['views']).' views, ' : '').($p['likes'] ?? 'hidden').' likes] '.str_replace("\n", ' ', mb_substr($p['caption'], 0, 160)))
            ->implode("\n");

        return 'You are a senior social media strategist at Chakra Productions, a reel and video studio in Trichy, Tamil Nadu. '
            .'A local business asked for a free audit of its Instagram. The attached video is its best-performing recent reel. '
            ."\n\nAccount: @{$audit->username}".($audit->business_type ? " ({$audit->business_type})" : '')
            ."\nFacts (already calculated — do not change or add any numbers): ".json_encode(collect($stats)->except('posts')->all())
            ."\nRecent posts:\n{$captions}"
            ."\n\nWatch the reel. Then answer in JSON with exactly these keys:"
            ."\n- headline: one encouraging, honest sentence summing up the account (max 20 words)."
            ."\n- best_reel_why: 2 sentences on why this reel did better than the rest — what is on screen, the pacing, the topic."
            ."\n- hook_review: 2 sentences on its first 2 seconds: what the hook was and one specific way to make it stronger."
            ."\n- ideas: an array of 3 reel ideas this business should make next, each {title, hook, why}: title is short; hook is the exact opening line to say or show (Tanglish is fine if the account speaks Tamil); why is one sentence tied to their audience."
            ."\nRules: plain simple English a shop owner understands; specific to this business, not generic advice; never invent numbers, prices or facts not given; no emojis.";
    }
}
