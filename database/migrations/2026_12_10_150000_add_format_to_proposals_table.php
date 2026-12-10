<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A proposal is read either as A4 pages (the Print Bazzar design) or as a
 * full-screen slide deck the client clicks through (the Riya design). The
 * sections are the same JSON either way; this only picks the renderer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->string('format', 16)->default('document')->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->dropColumn('format');
        });
    }
};
