<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The editor confirms they have read the notes on a video (the crew's shoot
 * notes and the to-do's own) before starting it. The hash is of the notes as
 * they were read, so a note added or changed afterwards needs reading again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('todos', function (Blueprint $table) {
            $table->string('notes_seen_hash', 40)->nullable();
            $table->timestamp('notes_seen_at')->nullable();
            $table->foreignId('notes_seen_by_id')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('todos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('notes_seen_by_id');
            $table->dropColumn(['notes_seen_hash', 'notes_seen_at']);
        });
    }
};
