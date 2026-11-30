<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mandatory setup, run as assigned work:
 *   - a client is a DM client because someone said so (is_dm), not because
 *     it has a content account -- SDA Mobiles has one and is not;
 *   - each setup item has an owner (else the client's account manager),
 *     a due time of 1-2 days, and whether a link is needed as proof;
 *   - each missing item is a To-do (kind "setup") tied to its client and
 *     item, so finishing either one finishes both.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->boolean('is_dm')->default(false)->after('client_type');
        });
        Schema::table('setup_items', function (Blueprint $table) {
            $table->foreignId('owner_id')->nullable()->after('hint')->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('due_days')->default(1)->after('owner_id');
            $table->boolean('needs_link')->default(false)->after('due_days');
        });
        Schema::table('todos', function (Blueprint $table) {
            $table->foreignId('client_id')->nullable()->after('venture')->constrained()->nullOnDelete();
            $table->foreignId('setup_item_id')->nullable()->after('client_id')->constrained()->nullOnDelete();
        });

        // Today's DM clients, as the checklist counted them, less SDA Mobiles.
        $dm = DB::table('clients')->where('client_type', 'regular')->where('is_active', true)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('content_accounts')->whereColumn('content_accounts.client_id', 'clients.id'))
            ->where('name', 'not like', 'SDA Mobiles%')
            ->pluck('id');
        DB::table('clients')->whereIn('id', $dm)->update(['is_dm' => true]);

        // A link is the proof for the accounts outside the portal.
        DB::table('setup_items')->whereIn('label', ['Google Business Profile', 'Meta Business Manager', 'Meta ad account', 'Facebook Page', 'YouTube channel'])
            ->update(['needs_link' => true]);
    }

    public function down(): void
    {
        Schema::table('todos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('setup_item_id');
            $table->dropConstrainedForeignId('client_id');
        });
        Schema::table('setup_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_id');
            $table->dropColumn(['due_days', 'needs_link']);
        });
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn('is_dm');
        });
    }
};
