<?php

namespace App\Support;

use App\Models\Client;
use App\Models\SocialMediaItem;
use Illuminate\Support\Collection;

/**
 * A client's own reels for a writer to study: the latest few, and the ones
 * that travelled furthest. Only what helps writing -- thumbnail, caption,
 * views and a link -- never the account or its tokens.
 */
class ClientReels
{
    /** @return array{recent: Collection<int, array<string, mixed>>, top: Collection<int, array<string, mixed>>} */
    public static function for(Client $client, int $limit = 6): array
    {
        $items = SocialMediaItem::query()
            ->whereHas('socialAccount', fn ($q) => $q->where('client_id', $client->id))
            ->where(fn ($q) => $q->where('media_product_type', SocialMediaItem::PRODUCT_REELS)
                ->orWhere('media_type', SocialMediaItem::TYPE_VIDEO))
            ->with('insights')
            ->newestFirst()
            ->limit(200)
            ->get()
            ->map(fn (SocialMediaItem $item) => [
                'id' => $item->id,
                'caption' => $item->shortCaption(90),
                'thumbnail' => $item->thumbnail_url ?: $item->media_url,
                'url' => $item->permalink,
                'views' => $item->metricValue('views') ?? $item->metricValue('reach'),
                'posted' => $item->posted_at?->format('j M Y'),
            ]);

        return [
            'recent' => $items->take($limit)->values(),
            'top' => $items->filter(fn ($r) => $r['views'] !== null)->sortByDesc('views')->take($limit)->values(),
        ];
    }

    public static function views(?int $n): string
    {
        return match (true) {
            $n === null => '—',
            $n >= 1_000_000 => round($n / 1_000_000, 1).'M',
            $n >= 1_000 => round($n / 1_000, 1).'K',
            default => (string) $n,
        };
    }
}
