<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A one-use link a client opens, without signing in, to reconnect their
     * Instagram. Cleared the moment it works, so a forwarded old message
     * cannot be used to attach some other account to this client.
     */
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('instagram_link_token', 40)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropUnique(['instagram_link_token']);
            $table->dropColumn('instagram_link_token');
        });
    }
};
