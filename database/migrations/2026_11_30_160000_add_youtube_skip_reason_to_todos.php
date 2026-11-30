<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A reel's YouTube Short not going up is allowed, but never silently: who
 * decided, when, and why (the client said no, the music cannot be removed,
 * ...). See App\Support\YoutubeShorts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('todos', function (Blueprint $table) {
            $table->string('youtube_skip_reason', 255)->nullable()->after('youtube_posted_by_id');
            $table->timestamp('youtube_skipped_at')->nullable()->after('youtube_skip_reason');
            $table->foreignId('youtube_skipped_by_id')->nullable()->after('youtube_skipped_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('todos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('youtube_skipped_by_id');
            $table->dropColumn(['youtube_skip_reason', 'youtube_skipped_at']);
        });
    }
};
