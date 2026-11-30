<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientCredential;
use App\Models\ClientSetupCheck;
use App\Models\ContentAccount;
use App\Models\SetupItem;
use App\Models\User;
use App\Support\ClientSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Mandatory setup for every DM client: Google Business Profile, Meta ad account, and the rest. */
class ClientSetupTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->client = Client::factory()->create(['name' => 'Janet', 'is_active' => true, 'client_type' => Client::CLIENT_TYPE_REGULAR]);
        ContentAccount::create(['client_id' => $this->client->id, 'name' => 'Janet']);
    }

    private function item(string $label): SetupItem
    {
        return SetupItem::query()->where('label', $label)->firstOrFail();
    }

    public function test_only_clients_with_a_content_account_are_dm_clients(): void
    {
        $other = Client::factory()->create(['name' => 'No socials', 'is_active' => true, 'client_type' => Client::CLIENT_TYPE_REGULAR]);

        $this->assertSame(['Janet'], ClientSetup::dmClients()->pluck('name')->all());
        $this->assertTrue(ClientSetup::isDm($this->client));
        $this->assertFalse(ClientSetup::isDm($other));
    }

    public function test_ticking_items_and_not_needed_count_towards_done(): void
    {
        $start = ClientSetup::progress(ClientSetup::for($this->client));
        $this->assertSame(0, $start['done']);
        $this->assertSame(11, $start['total']);

        $gbp = $this->item('Google Business Profile');
        $this->actingAs($this->admin)->put(route('client-setup.update', [$this->client, $gbp]), [
            'status' => 'done', 'note' => 'Verified on 2 Dec', 'link' => 'https://business.google.com/janet',
        ])->assertRedirect();
        $this->put(route('client-setup.update', [$this->client, $this->item('YouTube channel')]), ['status' => 'not_needed'])->assertRedirect();

        $rows = ClientSetup::for($this->client);
        $row = $rows->first(fn ($r) => $r['item']->is($gbp));
        $this->assertSame(ClientSetupCheck::DONE, $row['status']);
        $this->assertSame('Verified on 2 Dec', $row['note']);
        $this->assertSame(['done' => 1, 'total' => 10, 'missing' => 9], ClientSetup::progress($rows));

        // Back to missing, keeping a note.
        $this->put(route('client-setup.update', [$this->client, $gbp]), ['status' => 'missing', 'note' => 'Asked the client'])->assertRedirect();
        $row = ClientSetup::for($this->client)->first(fn ($r) => $r['item']->is($gbp));
        $this->assertSame(ClientSetup::MISSING, $row['status']);
        $this->assertSame('Asked the client', $row['note']);
    }

    public function test_automatic_items_follow_the_portals_own_records(): void
    {
        $creds = $this->item('Logins saved in Credentials');
        $this->actingAs($this->admin)->put(route('client-setup.update', [$this->client, $creds]), ['status' => 'done'])->assertStatus(422);

        ClientCredential::create(['client_id' => $this->client->id, 'kind' => ClientCredential::KIND_GOOGLE, 'label' => 'Gmail', 'username' => 'janet@example.com', 'password' => 'x']);
        $this->client->forceFill(['logo_path' => 'logos/janet.png'])->save();

        $rows = ClientSetup::for($this->client)->keyBy(fn ($r) => $r['item']->label);
        $this->assertSame(ClientSetupCheck::DONE, $rows['Logins saved in Credentials']['status']);
        $this->assertSame(ClientSetupCheck::DONE, $rows['Logo and brand kit uploaded']['status']);
        $this->assertSame(ClientSetup::MISSING, $rows['Instagram connected to the portal']['status']);
    }

    public function test_the_pages_show_what_is_missing_and_admins_shape_the_list(): void
    {
        $this->actingAs($this->admin)->get(route('client-setup.index'))->assertOk()
            ->assertSee('Mandatory setup')->assertSee('Janet')->assertSee('Meta ad account');
        $this->get(route('clients.show', $this->client))->assertOk()->assertSee('Mandatory setup')->assertSee('Google Business Profile');
        $this->get(route('dashboard'))->assertOk()->assertSee('1 DM client missing mandatory setup');

        $this->post(route('client-setup.items.store'), ['group' => 'Google & Meta', 'label' => 'Google Ads account', 'hint' => 'Billing set up'])->assertRedirect();
        $this->assertSame(12, ClientSetup::progress(ClientSetup::for($this->client))['total']);
        $this->post(route('client-setup.items.toggle', $this->item('Google Ads account')))->assertRedirect();
        $this->assertSame(11, ClientSetup::progress(ClientSetup::for($this->client))['total']);

        $staff = User::factory()->create(['role' => User::ROLE_EMPLOYEE]);
        $this->actingAs($staff)->post(route('client-setup.items.store'), ['group' => 'X', 'label' => 'Y']);
        $this->assertSame(0, SetupItem::query()->where('label', 'Y')->count());
    }
}
