<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two optional attributes a writer can note on a script, mirroring how
 * platform_id/script_type_id/language_id already draw on master data:
 *
 * - content_style_id: the shape of the content (This or That, Green Flag,
 *   Talking Head, Reaction). Separate from TYPE_FORMAT, which is the
 *   portfolio's aspect ratio for cover display, not this.
 * - content_purpose_id: why it's in the month's plan (virality, Meta ads,
 *   direct client work). Separate from TYPE_OBJECTIVE, which is the
 *   client's campaign objective. This is what ClientContentTarget counts
 *   against to show a client's actual mix vs. the plan.
 *
 * Both nullable, like every other taxonomy pick on this table: noting them
 * is never mandatory, only useful when the writer already knows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scripts', function (Blueprint $table) {
            $table->foreignId('content_style_id')->nullable()->after('language_id')
                ->constrained('taxonomy_terms')->nullOnDelete();
            $table->foreignId('content_purpose_id')->nullable()->after('content_style_id')
                ->constrained('taxonomy_terms')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('scripts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('content_style_id');
            $table->dropConstrainedForeignId('content_purpose_id');
        });
    }
};
