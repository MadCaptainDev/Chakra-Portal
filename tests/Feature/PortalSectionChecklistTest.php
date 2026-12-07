<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalSectionChecklistTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_ticked_sections_are_saved_as_the_unticked_list(): void
    {
        $client = Client::factory()->create();

        $this->actingAs(User::factory()->create())->put(route('clients.update', $client), [
            'name' => $client->name,
            'portal_sections_form' => '1',
            'portal_sections' => ['brief', 'work', 'made-up'],
        ])->assertSessionHasNoErrors();

        $disabled = $client->refresh()->portal_sections_disabled;
        $this->assertContains('invoices', $disabled);
        $this->assertNotContains('brief', $disabled);
        $this->assertNotContains('made-up', $disabled);
    }

    public function test_every_box_unticked_turns_every_section_off(): void
    {
        $client = Client::factory()->create();

        $this->actingAs(User::factory()->create())->put(route('clients.update', $client), [
            'name' => $client->name,
            'portal_sections_form' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(array_keys(Client::PORTAL_SECTIONS), $client->refresh()->portal_sections_disabled);
    }

    public function test_a_form_without_the_checklist_leaves_the_choice_alone(): void
    {
        $client = Client::factory()->create(['portal_sections_disabled' => ['invoices']]);

        $this->actingAs(User::factory()->create())->put(route('clients.update', $client), [
            'name' => $client->name,
        ])->assertSessionHasNoErrors();

        $this->assertSame(['invoices'], $client->refresh()->portal_sections_disabled);
    }

    public function test_the_dashboard_hides_money_when_invoices_are_off(): void
    {
        $client = Client::factory()->create(['portal_sections_disabled' => ['invoices']]);
        $user = User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => $client->id]);

        $this->actingAs($user)->get(route('client.dashboard'))
            ->assertOk()
            ->assertViewHas('showInvoices', false)
            ->assertViewHas('lastPayment', null)
            ->assertDontSee(route('client.invoices'));
    }
}
