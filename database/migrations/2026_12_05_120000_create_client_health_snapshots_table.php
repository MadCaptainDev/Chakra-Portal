<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* One health score per client per day (App\Support\ClientHealth::remember), for the trend arrow. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_health_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->date('taken_on');
            $table->unsignedTinyInteger('score');
            $table->json('signals')->nullable();
            $table->timestamps();
            $table->unique(['client_id', 'taken_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_health_snapshots');
    }
};
