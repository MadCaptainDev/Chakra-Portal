<?php

use App\Models\Script;
use App\Models\TaxonomyTerm;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Str;

/**
 * One-time backfill, read from each script's title rather than guessed:
 * adds three content-style terms the earlier seed missed (Rating/Ranking,
 * Rapid Fire, Montage -- all recur constantly in the existing titles but
 * weren't anticipated), then tags every untouched script's
 * content_style_id and content_purpose_id.
 *
 * This is a reading of 462 titles, not a guess generator. The studio's own
 * titling convention already names most formats explicitly ("Rating X",
 * "This or That", "(Reaction)", "Red Flag", "Rapid Fire", "Skit") -- this
 * migration moves that information from free text into the structured
 * field. Purpose is the one genuine inference: a script whose style is a
 * classic cold-reach format (This or That, Rating, Rapid Fire, Reaction,
 * Green/Red Flag, Listicle) is counted as Virality; an explicit ad/offer
 * title is Meta Ads; everything else (Talking Head, Skit, Montage) is
 * Work/Direct, the default for ordinary retainer deliverables. Both fields
 * stay editable per script from the ordinary edit form -- this is a
 * starting point for the monthly plan, not a verdict.
 */
return new class extends Migration
{
    private const NEW_STYLES = [
        'rating-ranking' => 'Rating / Ranking',
        'rapid-fire' => 'Rapid Fire',
        'montage' => 'Montage',
    ];

    /**
     * Titles the pattern rules below read wrong or can't read at all --
     * checked by hand against the actual title.
     *
     * @var array<int, array{style?: string, purpose?: string}>
     */
    private const OVERRIDES = [
        267 => ['style' => 'reaction'], // "Guess the Budget" -- guess-and-reveal, not a flagged comparison
        275 => ['style' => 'skit'], 276 => ['style' => 'skit'], 277 => ['style' => 'skit'],
        278 => ['style' => 'skit'], 279 => ['style' => 'skit'], // the Squad Architects kitchen-skit series
        344 => ['purpose' => 'meta-ads'], // "Diwali ₹440 Gift Pack" -- a promo with no "ad"/"offer" word
        373 => ['style' => 'this-or-that'], // "Idhuku Badhila Idhu" -- Tamil for "this instead of that"
        396 => ['style' => 'talking-head'], // "10 Gram Gold Verum 50 Thousand" -- a price fact, not a list
        450 => ['style' => 'talking-head'], 451 => ['style' => 'talking-head'], 452 => ['style' => 'talking-head'], // Chakra's own KV Motivation series
    ];

    private const VIRALITY_STYLES = ['this-or-that', 'green-flag-red-flag', 'rating-ranking', 'rapid-fire', 'reaction', 'listicle'];

    private const LISTICLE_WORDS = [
        'thing', 'tip', 'way', 'reason', 'mistake', 'sign', 'food', 'habit', 'product', 'style',
        'place', 'step', 'toy', 'test', 'vegetable', 'question', 'dish', 'shade', 'hairstyle',
        'variet', 'colour', 'color', 'device', 'light', 'painting', 'barrier', 'design', 'spray',
        'saree', 'stretch', 'juice', 'feature', 'material', 'snack', 'sweet', 'chain', 'combo',
        'bag', 'dress', 'essential', 'checklist', 'check', 'kajal', 'imp', 'problem', 'trick', 'type',
    ];

    public function up(): void
    {
        $sort = 60; // after the eight already seeded
        foreach (self::NEW_STYLES as $slug => $name) {
            TaxonomyTerm::updateOrCreate(
                ['type' => TaxonomyTerm::TYPE_CONTENT_STYLE, 'slug' => $slug],
                ['name' => $name, 'is_active' => true, 'sort_order' => $sort += 10],
            );
        }

        $styleIds = TaxonomyTerm::ofType(TaxonomyTerm::TYPE_CONTENT_STYLE)->pluck('id', 'slug');
        $purposeIds = TaxonomyTerm::ofType(TaxonomyTerm::TYPE_CONTENT_PURPOSE)->pluck('id', 'slug');

        Script::query()
            ->whereNull('content_style_id')
            ->whereNull('content_purpose_id')
            ->each(function (Script $script) use ($styleIds, $purposeIds) {
                $title = (string) $script->title;
                $override = self::OVERRIDES[$script->id] ?? [];

                $style = $override['style'] ?? $this->detectStyle($title);
                $purpose = $override['purpose'] ?? $this->detectPurpose($title, $style);

                $script->forceFill([
                    'content_style_id' => $styleIds[$style] ?? null,
                    'content_purpose_id' => $purposeIds[$purpose] ?? null,
                ])->save();
            });
    }

    private function detectStyle(string $title): string
    {
        if (preg_match('/\bskit\b/i', $title)) {
            return 'skit';
        }
        if (preg_match('/red\s*flag|green\s*flag/i', $title)) {
            return 'green-flag-red-flag';
        }
        if (preg_match('/\brating\b|\branking\b/i', $title)) {
            return 'rating-ranking';
        }
        if (preg_match('/rapid[\s-]?fire/i', $title)) {
            return 'rapid-fire';
        }
        if (preg_match('/\(reaction\)|\breaction\b/i', $title)) {
            return 'reaction';
        }
        if (preg_match('/\bmontage\b|\bmodel video\b/i', $title)) {
            return 'montage';
        }
        if (preg_match('/\bthis or that\b|\bvs\.?\b|\bor\b|\bwhich\b|difference (of|between)|\s\/\s|\d+k?\s*\/\s*\d+k?/i', $title)) {
            return 'this-or-that';
        }

        $hasDigit = (bool) preg_match('/\d/', $title);
        $hasListyWord = Str::contains(Str::lower($title), self::LISTICLE_WORDS);
        if ($hasDigit && $hasListyWord) {
            return 'listicle';
        }

        return 'talking-head';
    }

    private function detectPurpose(string $title, string $style): string
    {
        if (preg_match('/\bad\b|\boffer\b/i', $title)) {
            return 'meta-ads';
        }

        return in_array($style, self::VIRALITY_STYLES, true) ? 'virality' : 'work';
    }

    public function down(): void
    {
        // Leaves the backfilled columns as they are. There is no prior
        // state to restore them to, and nulling 462 scripts back out would
        // throw away any human corrections made on top of this migration's
        // reading along with it. Retiring the three added terms would do
        // the same via nullOnDelete, so this is deliberately a no-op.
    }
};
