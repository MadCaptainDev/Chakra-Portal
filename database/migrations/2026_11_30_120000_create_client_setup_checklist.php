<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The mandatory setup every digital-marketing client must have (Google
 * Business Profile, Meta ad account, ...). The list is editable; each
 * client's tick, "not needed", note and link are kept per item.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('setup_items', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->nullable()->unique(); // set for the ones the portal can check itself
            $table->string('group', 40);
            $table->string('label', 120);
            $table->string('hint', 300)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('client_setup_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('setup_item_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20); // done | not_needed
            $table->string('note', 500)->nullable();
            $table->string('link', 500)->nullable();
            $table->foreignId('checked_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->unique(['client_id', 'setup_item_id']);
        });

        $items = [
            ['Google & Meta', null, 'Google Business Profile', 'Verified, and Chakra added as a manager.'],
            ['Google & Meta', null, 'Meta Business Manager', 'The client\'s Business Manager, with Chakra added as a partner.'],
            ['Google & Meta', null, 'Meta ad account', 'Created, payment method added, Chakra has access.'],
            ['Google & Meta', null, 'Facebook Page', 'Linked to the Business Manager, Chakra is an admin.'],
            ['Social accounts', 'instagram', 'Instagram connected to the portal', 'A professional account, connected on the client\'s Social tab.'],
            ['Social accounts', null, 'YouTube channel', 'Chakra added as a manager.'],
            ['Social accounts', null, 'WhatsApp Business', 'The business number set up on WhatsApp Business.'],
            ['Brand & paperwork', 'brand_brief', 'Brand brief filled', 'Submitted by the client on their Brand Brief.'],
            ['Brand & paperwork', 'logo', 'Logo and brand kit uploaded', 'Logo on the client record; fonts and colours in the brief or Drive.'],
            ['Brand & paperwork', null, 'Signed agreement', 'Scope, price and terms signed by the client.'],
            ['Brand & paperwork', 'credentials', 'Logins saved in Credentials', 'Every account above saved on the client\'s Access tab.'],
        ];
        foreach ($items as $i => [$group, $key, $label, $hint]) {
            DB::table('setup_items')->insert([
                'key' => $key, 'group' => $group, 'label' => $label, 'hint' => $hint,
                'sort_order' => ($i + 1) * 10, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('client_setup_checks');
        Schema::dropIfExists('setup_items');
    }
};
