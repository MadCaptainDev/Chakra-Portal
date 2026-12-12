<?php

namespace App\Support;

use App\Models\TaxonomyTerm;
use Illuminate\Support\Str;

/**
 * A video's type (Information, Comedy, Rating / Ranking, This or That...):
 * the content_style taxonomy that scripts carry (Master Data).
 *
 * The script's own tag wins. A video with no tagged script is read from its
 * title, by the same rules the 2026_12_03 backfill used on scripts -- except
 * that a title naming no type is left untagged, not called a talking head.
 */
class ContentStyle
{
    /** What the team calls two of the styles. */
    private const ALIASES = ['talking-head' => 'Information', 'skit' => 'Comedy / Skit'];

    private const LISTICLE_WORDS = [
        'thing', 'tip', 'way', 'reason', 'mistake', 'sign', 'food', 'habit', 'product', 'style',
        'place', 'step', 'toy', 'test', 'vegetable', 'question', 'dish', 'shade', 'hairstyle',
        'variet', 'colour', 'color', 'device', 'light', 'painting', 'barrier', 'design', 'spray',
        'saree', 'stretch', 'juice', 'feature', 'material', 'snack', 'sweet', 'chain', 'combo',
        'bag', 'dress', 'essential', 'checklist', 'check', 'kajal', 'imp', 'problem', 'trick', 'type',
    ];

    /** @return array<string, string> slug => label, in Master Data's order, then "Not tagged". */
    public static function labels(): array
    {
        return once(fn () => TaxonomyTerm::ofType(TaxonomyTerm::TYPE_CONTENT_STYLE)->orderBy('sort_order')->get(['slug', 'name'])
            ->mapWithKeys(fn ($t) => [$t->slug => self::ALIASES[$t->slug] ?? $t->name])->all() + ['untagged' => 'Not tagged']);
    }

    /** The style a title names, or null when it names none. */
    public static function fromTitle(?string $title): ?string
    {
        $title = (string) $title;

        return match (true) {
            (bool) preg_match('/\bskit\b|\bcomedy\b|\bfunny\b/i', $title) => 'skit',
            (bool) preg_match('/red\s*flag|green\s*flag/i', $title) => 'green-flag-red-flag',
            (bool) preg_match('/\brating\b|\branking\b|\brate\b|\brank\b/i', $title) => 'rating-ranking',
            (bool) preg_match('/rapid[\s-]?fire/i', $title) => 'rapid-fire',
            (bool) preg_match('/\(reaction\)|\breaction\b/i', $title) => 'reaction',
            (bool) preg_match('/\bmontage|\bmodel video\b/i', $title) => 'montage',
            (bool) preg_match('/before\s*(and|&|\/)?\s*after/i', $title) => 'before-after',
            (bool) preg_match('/\bhow to\b|\btutorial\b/i', $title) => 'tutorial',
            (bool) preg_match('/\bthis or that\b|\bvs\.?\b|\bwhich\b|difference (of|between)/i', $title) => 'this-or-that',
            (bool) preg_match('/\d/', $title) && Str::contains(Str::lower($title), self::LISTICLE_WORDS) => 'listicle',
            (bool) preg_match('/\bwhat is\b|\bwhy\b|\btips?\b|\bbenefits?\b|\bmyths?\b|\bfacts?\b|\badvice\b/i', $title) => 'talking-head',
            default => null,
        };
    }
}
