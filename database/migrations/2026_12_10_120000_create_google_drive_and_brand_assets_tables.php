<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Brand kits kept in the studio's own Google Drive (a Google One account, so the portal
 * signs in as that account once and keeps a refresh token). The files live in Drive; the
 * portal keeps a row per file and a small local preview.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('google_drive_settings', function (Blueprint $table) {
            $table->id();
            $table->string('oauth_client_id')->nullable();
            $table->text('oauth_client_secret')->nullable();
            $table->text('refresh_token')->nullable();
            $table->string('account_email')->nullable();
            $table->string('root_folder_id')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->foreignId('updated_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->string('drive_folder_id')->nullable();
        });

        Schema::create('brand_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('category', 20);
            $table->string('name');
            $table->string('drive_file_id')->unique();
            $table->string('drive_folder_id')->nullable();
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('web_view_link', 500)->nullable();
            $table->string('thumb_path')->nullable();
            $table->foreignId('uploaded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('modified_at')->nullable();
            $table->timestamps();
            $table->index(['client_id', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_assets');
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn('drive_folder_id'));
        Schema::dropIfExists('google_drive_settings');
    }
};
