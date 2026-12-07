<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance. Presence is never typed in twice: a day with a timesheet entry
 * is a present day. attendance_logs only holds the "I'm in / I'm leaving"
 * taps (and admin corrections); leaves and holidays explain the days off.
 * Everything else (absent, Sunday off, comp off earned) is worked out from
 * these by App\Support\AttendanceBook, so it is always live.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->date('joined_on')->nullable();
            $table->string('calendar_token', 40)->nullable()->unique();
        });

        Schema::create('attendance_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->timestamp('in_at')->nullable();
            $table->timestamp('out_at')->nullable();
            $table->string('where', 20)->nullable(); // office | remote | shoot
            $table->string('note')->nullable();
            $table->foreignId('marked_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'day']);
        });

        Schema::create('leaves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20); // casual | sick | medical | comp_off | other
            $table->date('from_date');
            $table->date('to_date');
            $table->boolean('half_day')->default(false);
            $table->string('reason')->nullable();
            $table->string('status', 12)->default('pending'); // pending | approved | rejected
            $table->foreignId('decided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note')->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'from_date']);
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('day')->unique();
            $table->string('name');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('leaves');
        Schema::dropIfExists('attendance_logs');
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['calendar_token']);
            $table->dropColumn(['joined_on', 'calendar_token']);
        });
    }
};
