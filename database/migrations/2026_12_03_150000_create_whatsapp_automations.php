<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp automations an admin can steer from the portal.
 *
 * - whatsapp_automations: one row per automation key (see
 *   WhatsappAutomation::DEFINITIONS). A key with no row runs on its coded
 *   defaults, so this table can start empty.
 * - whatsapp_automation_logs: what each automation actually did -- the
 *   message that set it off, who it reached, what failed and why. The
 *   "new contact" inbox and the shoot reply trail both read it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_automations', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->boolean('enabled')->default(true);
            $table->json('recipients')->nullable();
            $table->text('message')->nullable();
            $table->json('options')->nullable();
            $table->text('reply')->nullable();
            $table->boolean('reply_enabled')->default(false);
            $table->foreignId('updated_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('whatsapp_automation_logs', function (Blueprint $table) {
            $table->id();
            $table->string('automation', 60)->index();
            $table->string('outcome', 20);
            $table->foreignId('shoot_id')->nullable()->constrained()->nullOnDelete();
            $table->string('wa_id', 32)->nullable()->index();
            $table->string('contact_name')->nullable();
            $table->text('inbound')->nullable();
            $table->string('wamid')->nullable()->index();
            $table->json('actions')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->index(['automation', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_automation_logs');
        Schema::dropIfExists('whatsapp_automations');
    }
};
