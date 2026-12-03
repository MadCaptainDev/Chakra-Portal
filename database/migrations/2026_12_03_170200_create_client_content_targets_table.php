<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One client's monthly content plan, split by purpose: "Riya -- 7 virality,
 * 3 Meta ads, 5 work" becomes three rows here, one per purpose, each with
 * its own target_count for that month.
 *
 * `month` is the first day of the month (2026-12-01), never a free string --
 * comparing against Script.created_at's month is how the progress panel
 * counts "actual" against it. There is no recurring-default row: a month
 * with nothing set simply shows no plan, and WriterDeskController offers to
 * copy last month's numbers forward rather than the system guessing a
 * client's quota changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_content_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->foreignId('content_purpose_id')->constrained('taxonomy_terms')->cascadeOnDelete();
            $table->unsignedInteger('target_count');
            $table->timestamps();

            $table->unique(['client_id', 'month', 'content_purpose_id'], 'client_month_purpose_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_content_targets');
    }
};
