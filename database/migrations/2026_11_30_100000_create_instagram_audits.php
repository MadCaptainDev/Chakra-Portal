<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The free reel audit on the public site (/free-audit): a business gives its
 * Instagram handle and WhatsApp number, the studio reads its public profile
 * and recent posts, and the visitor gets a report while the studio gets the
 * lead. Each row is one request; its enquiry is the lead in the inbox.
 *
 * Enquiries could not exist without an email address until now. An audit
 * asks for WhatsApp instead -- that is how this studio actually talks to a
 * lead -- so the column becomes optional.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instagram_audits', function (Blueprint $table) {
            $table->id();
            $table->string('token', 40)->unique();
            $table->string('username', 40)->index();
            $table->string('name', 120);
            $table->string('phone', 40);
            $table->string('business_type', 80)->nullable();
            $table->foreignId('enquiry_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 16)->default('queued')->index();
            $table->string('error', 500)->nullable();
            $table->json('profile')->nullable();
            $table->json('posts')->nullable();
            $table->json('stats')->nullable();
            $table->json('report')->nullable();
            $table->unsignedTinyInteger('score')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::table('enquiries', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_audits');
    }
};
