<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Meetings on everyone's personal calendar. A meeting is the plan (and its
 * repeat rule); a meeting_session is one actual day of it -- when it really
 * started and ended, and the notes taken. Sessions are created on demand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meetings', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('kind', 20)->default('team'); // status | client | team | other
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('host_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('note_taker_ids')->nullable(); // rotates per session when more than one
            $table->string('place', 10)->default('office'); // office | online | hybrid
            $table->string('location')->nullable();
            $table->string('meeting_url', 500)->nullable();
            $table->date('starts_on');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('repeat', 12)->default('none'); // none | daily | weekdays | weekly
            $table->date('repeat_until')->nullable();
            $table->unsignedSmallInteger('remind_minutes')->default(10);
            $table->text('agenda')->nullable();
            $table->boolean('cancelled')->default(false);
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('meeting_user', function (Blueprint $table) {
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['meeting_id', 'user_id']);
        });

        Schema::create('meeting_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->foreignId('note_taker_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->foreignId('started_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ended_at')->nullable();
            $table->foreignId('ended_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->longText('notes')->nullable();
            $table->foreignId('notes_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('notes_at')->nullable();
            $table->boolean('skipped')->default(false);
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->unique(['meeting_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_sessions');
        Schema::dropIfExists('meeting_user');
        Schema::dropIfExists('meetings');
    }
};
