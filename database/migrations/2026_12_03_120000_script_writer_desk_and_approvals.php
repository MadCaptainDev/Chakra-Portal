<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Writer desk, studio approval and reviewer highlights.
 *
 * - script_sections.note: the writer's direction for one section (tone, a
 *   prop, where to look). Shown small under the words on set, never to the
 *   client.
 * - scripts.submitted_at / approved_at / approved_by_id: the studio's own
 *   sign-off, before a script ever reaches the client.
 * - script_highlights: a phrase someone marked while reviewing, with what
 *   they want done about it. Anchored by the quoted text rather than by
 *   character offsets, so later edits elsewhere in the section don't move it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('script_sections', function (Blueprint $table) {
            $table->text('note')->nullable()->after('body');
        });

        Schema::table('scripts', function (Blueprint $table) {
            $table->timestamp('submitted_at')->nullable()->after('due_on');
            $table->timestamp('approved_at')->nullable()->after('submitted_at');
            $table->foreignId('approved_by_id')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
        });

        Schema::create('script_highlights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('script_id')->constrained()->cascadeOnDelete();
            $table->foreignId('script_section_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('quote', 500);
            $table->text('note')->nullable();
            $table->string('source', 10)->default('studio');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('author_name', 80)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['script_id', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('script_highlights');

        Schema::table('scripts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by_id');
            $table->dropColumn(['submitted_at', 'approved_at']);
        });

        Schema::table('script_sections', function (Blueprint $table) {
            $table->dropColumn('note');
        });
    }
};
