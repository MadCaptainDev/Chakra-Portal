<?php

use App\Models\TaxonomyTerm;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Starting options for the two new lists. Both are ordinary master data
 * after this -- add, rename or retire from the taxonomy screen, no code
 * change needed (see TaxonomyTermController's docblock).
 */
return new class extends Migration
{
    private const STYLES = [
        'talking-head' => 'Talking Head',
        'this-or-that' => 'This or That',
        'green-flag-red-flag' => 'Green Flag / Red Flag',
        'reaction' => 'Reaction',
        'skit' => 'Skit',
        'before-after' => 'Before / After',
        'tutorial' => 'Tutorial',
        'listicle' => 'Listicle',
    ];

    private const PURPOSES = [
        'virality' => 'Virality',
        'meta-ads' => 'Meta Ads',
        'work' => 'Work / Direct',
    ];

    public function up(): void
    {
        $this->seed(TaxonomyTerm::TYPE_CONTENT_STYLE, self::STYLES);
        $this->seed(TaxonomyTerm::TYPE_CONTENT_PURPOSE, self::PURPOSES);
    }

    public function down(): void
    {
        DB::table('taxonomy_terms')->where('type', TaxonomyTerm::TYPE_CONTENT_STYLE)
            ->whereIn('slug', array_keys(self::STYLES))->delete();
        DB::table('taxonomy_terms')->where('type', TaxonomyTerm::TYPE_CONTENT_PURPOSE)
            ->whereIn('slug', array_keys(self::PURPOSES))->delete();
    }

    /**
     * @param  array<string, string>  $terms
     */
    private function seed(string $type, array $terms): void
    {
        $sort = 0;

        foreach ($terms as $slug => $name) {
            TaxonomyTerm::updateOrCreate(
                ['type' => $type, 'slug' => $slug],
                ['name' => $name, 'is_active' => true, 'sort_order' => $sort += 10],
            );
        }
    }
};
