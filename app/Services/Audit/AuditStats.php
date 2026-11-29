<?php

namespace App\Services\Audit;

use Illuminate\Support\Carbon;

/**
 * Every number in a free reel audit, worked out here from what Instagram
 * shows publicly -- never by the AI. The score is a fixed formula over these
 * numbers, so two audits of the same account agree, and every point of it
 * can be explained to the person reading it.
 */
class AuditStats
{
    /** Words in a caption that ask the viewer to do something. */
    private const CTA = '/\b(call|whats\s?app|dm|message us|book|order|visit|enquir|contact|link in bio|shop now|reserve|appointment|location|address)\b|📞|📍|👇/iu';

    /**
     * @param  array<string, mixed>  $profile  Apify details-mode item
     * @param  list<array<string, mixed>>  $items  Apify posts-mode items (falls back to the profile's latestPosts)
     * @return array<string, mixed>
     */
    public static function from(array $profile, array $items): array
    {
        $posts = collect($items ?: (array) ($profile['latestPosts'] ?? []))
            ->filter(fn ($p) => is_array($p) && isset($p['timestamp']))
            ->map(fn (array $p) => self::post($p))
            ->sortByDesc('posted_at')->values();

        $followers = (int) ($profile['followersCount'] ?? 0);
        $videos = $posts->where('is_video', true);
        $withViews = $videos->filter(fn ($p) => $p['views'] !== null);
        $recent = $posts->filter(fn ($p) => Carbon::parse($p['posted_at'])->gte(now()->subDays(30)));
        $newest = $posts->first();
        $oldest = $posts->last();

        // Posts a week: over the last 30 days when the sample reaches back that
        // far; otherwise over the span the sample covers (a busy account's 12
        // latest posts may all be from this fortnight).
        $spanDays = $oldest ? max(1, Carbon::parse($oldest['posted_at'])->diffInDays(now())) : null;
        $perWeek = $posts->isEmpty() ? 0.0
            : ($spanDays >= 30 ? $recent->count() / 30 * 7 : $posts->count() / $spanDays * 7);

        $views = $withViews->pluck('views')->sort()->values();
        $median = $views->isEmpty() ? null : (int) $views->median();
        // Posts with hidden like counts say nothing about engagement: left out, not counted as zero.
        $counted = $posts->whereNotNull('likes');
        $engagement = $followers > 0 && $counted->isNotEmpty()
            ? round($counted->avg(fn ($p) => $p['likes'] + $p['comments']) / $followers * 100, 2)
            : null;
        $best = $withViews->sortByDesc('views')->first() ?? $videos->sortByDesc(fn ($p) => ($p['likes'] ?? 0) + $p['comments'])->first();

        return [
            'followers' => $followers,
            'posts_total' => (int) ($profile['postsCount'] ?? 0),
            'sample' => $posts->count(),
            'posts_per_week' => round($perWeek, 1),
            'days_since_last_post' => $newest ? (int) Carbon::parse($newest['posted_at'])->diffInDays(now()) : null,
            'reels_share' => $posts->isEmpty() ? 0 : (int) round($videos->count() / $posts->count() * 100),
            'median_views' => $median,
            'average_views' => $views->isEmpty() ? null : (int) round($views->avg()),
            'views_per_follower' => $median !== null && $followers > 0 ? round($median / $followers, 2) : null,
            'engagement_rate' => $engagement,
            'average_reel_seconds' => $videos->whereNotNull('seconds')->isEmpty() ? null : (int) round($videos->whereNotNull('seconds')->avg('seconds')),
            'cta_share' => $posts->isEmpty() ? 0 : (int) round($posts->where('has_cta', true)->count() / $posts->count() * 100),
            'average_hashtags' => $posts->isEmpty() ? 0 : round($posts->avg('hashtags'), 1),
            'bio_has_link' => filled($profile['externalUrl'] ?? null) || preg_match('/\d{10}|wa\.me|whatsapp/i', (string) ($profile['biography'] ?? '')) === 1,
            'best_post' => $best ? $best['short_code'] : null,
            'posts' => $posts->all(),
        ];
    }

    /** @return array<string, mixed> */
    private static function post(array $p): array
    {
        $type = (string) ($p['type'] ?? '');
        $isVideo = $type === 'Video' || ($p['productType'] ?? null) === 'clips' || filled($p['videoUrl'] ?? null);
        $views = $p['videoPlayCount'] ?? $p['videoViewCount'] ?? null;
        $caption = (string) ($p['caption'] ?? '');

        return [
            'short_code' => (string) $p['shortCode'],
            'url' => $p['url'] ?? 'https://www.instagram.com/p/'.$p['shortCode'].'/',
            'type' => $isVideo ? 'reel' : ($type === 'Sidecar' ? 'carousel' : 'photo'),
            'is_video' => $isVideo,
            'posted_at' => Carbon::parse($p['timestamp'])->toIso8601String(),
            'views' => is_numeric($views) && $views > 0 ? (int) $views : null,
            // Instagram hides like counts on some posts; Apify reports those as -1.
            'likes' => isset($p['likesCount']) && (int) $p['likesCount'] >= 0 ? (int) $p['likesCount'] : null,
            'comments' => max(0, (int) ($p['commentsCount'] ?? 0)),
            'seconds' => isset($p['videoDuration']) ? (int) round((float) $p['videoDuration']) : null,
            'caption' => mb_substr($caption, 0, 400),
            'has_cta' => preg_match(self::CTA, $caption) === 1,
            'hashtags' => count((array) ($p['hashtags'] ?? [])),
            'video_url' => $p['videoUrl'] ?? null,
            'image_url' => $p['displayUrl'] ?? null,
        ];
    }

    /**
     * Out of 100: posting rhythm 25, reels 20, reach 25, engagement 20,
     * turning viewers into enquiries 10.
     *
     * @param  array<string, mixed>  $s
     * @return array<string, int>
     */
    public static function score(array $s): array
    {
        $rhythm = match (true) {
            $s['posts_per_week'] >= 4 => 25,
            $s['posts_per_week'] >= 3 => 20,
            $s['posts_per_week'] >= 2 => 14,
            $s['posts_per_week'] >= 1 => 8,
            default => 3,
        };
        if (($s['days_since_last_post'] ?? 99) > 14) {
            $rhythm = min($rhythm, 5);
        }

        $reach = match (true) {
            $s['views_per_follower'] === null => 12,
            $s['views_per_follower'] >= 1 => 25,
            $s['views_per_follower'] >= 0.5 => 20,
            $s['views_per_follower'] >= 0.25 => 14,
            $s['views_per_follower'] >= 0.1 => 8,
            default => 4,
        };

        $engagement = match (true) {
            $s['engagement_rate'] === null => 6,
            $s['engagement_rate'] >= 3 => 20,
            $s['engagement_rate'] >= 1.5 => 15,
            $s['engagement_rate'] >= 0.7 => 10,
            $s['engagement_rate'] >= 0.3 => 6,
            default => 3,
        };

        $parts = [
            'rhythm' => $rhythm,
            'reels' => (int) round($s['reels_share'] / 100 * 20),
            'reach' => $reach,
            'engagement' => $engagement,
            'enquiries' => ($s['bio_has_link'] ? 5 : 0) + ($s['cta_share'] >= 30 ? 5 : ($s['cta_share'] >= 10 ? 2 : 0)),
        ];

        return $parts + ['total' => array_sum($parts)];
    }

    /**
     * The plain-English findings, each tied to a number above: what is working
     * and what to fix first, most costly first.
     *
     * @param  array<string, mixed>  $s
     * @return array{good: list<array{title: string, detail: string}>, fix: list<array{title: string, detail: string}>}
     */
    public static function checks(array $s): array
    {
        $good = [];
        $fix = [];

        $week = rtrim(rtrim(number_format($s['posts_per_week'], 1), '0'), '.');
        if (($s['days_since_last_post'] ?? 0) > 14) {
            $fix[] = ['title' => 'The account has gone quiet', 'detail' => "The last post was {$s['days_since_last_post']} days ago. Instagram shows a quiet account to fewer people, even its own followers."];
        } elseif ($s['posts_per_week'] < 3) {
            $fix[] = ['title' => 'Post more often', 'detail' => "You post about {$week} times a week. Accounts that grow locally post 3–5 reels a week, every week."];
        } else {
            $good[] = ['title' => 'You post regularly', 'detail' => "About {$week} posts a week keeps you in front of your followers."];
        }

        if ($s['reels_share'] < 50) {
            $fix[] = ['title' => 'Make more reels', 'detail' => "Only {$s['reels_share']}% of your recent posts are reels. Reels are what Instagram shows to people who don't follow you yet."];
        } else {
            $good[] = ['title' => 'Reels come first', 'detail' => "{$s['reels_share']}% of your recent posts are reels — the format that reaches new people."];
        }

        if ($s['views_per_follower'] !== null) {
            $median = number_format($s['median_views']);
            if ($s['views_per_follower'] < 0.25) {
                $fix[] = ['title' => 'Your reels are not travelling', 'detail' => "A typical reel gets {$median} views — small next to your ".number_format($s['followers'])." followers. The first 2 seconds (the hook) decide this."];
            } else {
                $good[] = ['title' => 'Your reels reach people', 'detail' => "A typical reel gets {$median} views against ".number_format($s['followers']).' followers.'];
            }
        }

        if ($s['engagement_rate'] !== null) {
            if ($s['engagement_rate'] < 1) {
                $fix[] = ['title' => 'Few people react', 'detail' => "Likes and comments come to {$s['engagement_rate']}% of your followers per post. Asking a question or showing a face on screen usually lifts this."];
            } else {
                $good[] = ['title' => 'People react to your posts', 'detail' => "Likes and comments come to {$s['engagement_rate']}% of your followers per post."];
            }
        }

        if ($s['cta_share'] < 30) {
            $fix[] = ['title' => 'Tell viewers what to do next', 'detail' => "Only {$s['cta_share']}% of your captions ask people to call, WhatsApp, book or visit. Views don't become customers unless you ask."];
        }
        if (! $s['bio_has_link']) {
            $fix[] = ['title' => 'Add a WhatsApp number or link to your bio', 'detail' => 'Someone who likes a reel checks the bio next. Make it one tap to reach you.'];
        }
        if (($s['average_reel_seconds'] ?? 0) > 60) {
            $fix[] = ['title' => 'Shorter reels', 'detail' => "Your reels run about {$s['average_reel_seconds']} seconds. Under 30 seconds is watched to the end far more often."];
        }

        return ['good' => array_slice($good, 0, 3), 'fix' => array_slice($fix, 0, 4)];
    }
}
