<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The studio's storage devices -- hard drives, SSDs, SD cards, NAS -- with
 * their health and what footage is on them. Filled by Chakra Planner (POST
 * api/planner/storage/report) or by hand on /storage. See App\Support\Storage.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storage_devices', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('kind', 16)->default('hdd');          // hdd ssd sd_card nas other
            $table->string('serial', 128)->nullable()->unique(); // how Planner recognises it
            $table->string('model')->nullable();
            $table->unsignedBigInteger('capacity_bytes')->nullable();
            $table->unsignedBigInteger('free_bytes')->nullable();
            $table->string('health', 16)->default('unknown');    // good warning failing unknown
            $table->unsignedTinyInteger('health_percent')->nullable(); // SSD life left, when known
            $table->smallInteger('temperature_c')->nullable();
            $table->unsignedInteger('power_on_hours')->nullable();
            $table->unsignedInteger('bad_sectors')->nullable();
            $table->string('status', 16)->default('active');     // active retired lost
            $table->string('location')->nullable();              // shelf / who has it
            $table->text('notes')->nullable();
            $table->date('purchased_on')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->string('last_seen_on')->nullable();          // computer name
            $table->foreignId('last_seen_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('last_source', 16)->nullable();       // planner manual
            $table->timestamp('alerted_at')->nullable();
            $table->string('alerted_for', 32)->nullable();
            $table->timestamps();
        });

        // One row per check-in: the health history and the free-space trend.
        Schema::create('storage_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('storage_device_id')->constrained()->cascadeOnDelete();
            $table->timestamp('recorded_at');
            $table->unsignedBigInteger('free_bytes')->nullable();
            $table->string('health', 16)->nullable();
            $table->unsignedTinyInteger('health_percent')->nullable();
            $table->smallInteger('temperature_c')->nullable();
            $table->unsignedInteger('bad_sectors')->nullable();
            $table->string('source', 16)->default('planner');
            $table->json('raw')->nullable();
            $table->timestamps();
            $table->index(['storage_device_id', 'recorded_at']);
        });

        // What is on it: one row per footage folder, matched to a client and month when the name says so.
        Schema::create('storage_folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('storage_device_id')->constrained()->cascadeOnDelete();
            $table->string('path', 512);
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->char('month', 7)->nullable();                // YYYY-MM
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->unsignedInteger('files_count')->nullable();
            $table->string('source', 16)->default('planner');
            $table->text('notes')->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->timestamps();
            $table->index(['client_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storage_folders');
        Schema::dropIfExists('storage_readings');
        Schema::dropIfExists('storage_devices');
    }
};
