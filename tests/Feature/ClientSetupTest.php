<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientCredential;
use App\Models\ClientSetupCheck;
use App\Models\ContentAccount;
use App\Models\SetupItem;
use App\Models\Todo;
use App\Models\User;
use App\Support\ClientSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Mandatory setup for DM clients, run as assigned To-dos due in 1-2 days. */
class ClientSetupTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $manager;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-01 10:00');
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'name' => 'Keerthi']);
        $this->manager = User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'name' => 'Sanjai Kumar']);
        $this->client = Client::factory()->create(['name' => 'Janet', 'is_active' => true, 'client_type' => Client::CLIENT_TYPE_REGULAR]);
        $this->client->teamMembers()->attach($this->manager->id, ['role' => 'Account manager', 'is_account_manager' => true]);
    }

    private function item(string $label): SetupItem
    {
        return SetupItem::query()->where('label', $label)->firstOrFail();
    }

    private function makeDm(): void
    {
        $this->actingAs($this->admin)->post(route('client-setup.dm', $this->client))->assertRedirect();
        $this->client->refresh();
    }

    private function setupTodos()
    {
        return Todo::query()->where('kind', Todo::KIND_SETUP)->where('client_id', $this->client->id);
    }

    public function test_a_client_is_dm_only_when_switched_on_not_for_having_a_content_account(): void
    {
        ContentAccount::create(['client_id' => $this->client->id, 'name' => 'Janet']);
        $this->assertFalse(ClientSetup::isDm($this->client));
        $this->assertSame([], ClientSetup::dmClients()->pluck('name')->all());

        $this->makeDm();
        $this->assertTrue(ClientSetup::isDm($this->client));
        $this->assertSame(['Janet'], ClientSetup::dmClients()->pluck('name')->all());
    }

    public function test_switching_on_assigns_every_missing_item_to_the_account_manager_due_tomorrow(): void
    {
        $this->makeDm();

        $todos = $this->setupTodos()->open()->get();
        $this->assertCount(11, $todos);
        $this->assertSame([$this->manager->id], $todos->pluck('user_id')->unique()->values()->all());
        $this->assertSame('2026-12-02', $todos->first()->due_on->toDateString());
        $this->assertSame('Janet — Google Business Profile', $todos->firstWhere('setup_item_id', $this->item('Google Business Profile')->id)->title);

        // Running it again changes nothing.
        ClientSetup::sync($this->client);
        $this->assertSame(11, $this->setupTodos()->open()->count());

        // Off: they close.
        $this->post(route('client-setup.dm', $this->client))->assertRedirect();
        $this->assertSame(0, $this->setupTodos()->open()->count());
        $this->assertSame(11, $this->setupTodos()->where('status', Todo::STATUS_CANCELLED)->count());
    }

    public function test_an_items_own_owner_and_two_day_due_win(): void
    {
        $meta = $this->item('Meta ad account');
        $adsPerson = User::factory()->create(['role' => User::ROLE_EMPLOYEE]);
        $this->actingAs($this->admin)->put(route('client-setup.items.update', $meta), [
            'group' => $meta->group, 'label' => $meta->label, 'hint' => $meta->hint, 'owner_id' => $adsPerson->id, 'due_days' => 2, 'needs_link' => 1,
        ])->assertRedirect();

        $this->makeDm();
        $todo = $this->setupTodos()->where('setup_item_id', $meta->id)->first();
        $this->assertSame($adsPerson->id, $todo->user_id);
        $this->assertSame('2026-12-03', $todo->due_on->toDateString());

        // Never more than 2 days.
        $this->put(route('client-setup.items.update', $meta), ['group' => $meta->group, 'label' => $meta->label, 'due_days' => 5])->assertSessionHasErrors('due_days');
    }

    public function test_the_checklist_and_the_to_do_finish_each_other(): void
    {
        $this->makeDm();
        $gbp = $this->item('Google Business Profile');

        // A link is the proof for Google Business Profile.
        $this->put(route('client-setup.update', [$this->client, $gbp]), ['status' => 'done'])->assertSessionHasErrors('link');
        $this->put(route('client-setup.update', [$this->client, $gbp]), ['status' => 'done', 'link' => 'https://business.google.com/janet'])->assertRedirect();
        $this->assertSame(Todo::STATUS_COMPLETED, $this->setupTodos()->where('setup_item_id', $gbp->id)->value('status'));

        // Finishing the To-do ticks the checklist.
        $agreement = $this->item('Signed agreement');
        $todo = $this->setupTodos()->where('setup_item_id', $agreement->id)->first();
        $todo->moveTo(Todo::STATUS_COMPLETED, $this->manager);
        $row = ClientSetup::for($this->client)->first(fn ($r) => $r['item']->is($agreement));
        $this->assertSame(ClientSetupCheck::DONE, $row['status']);
        $this->assertSame('Sanjai Kumar', $row['by']);

        // Not needed closes it too.
        $yt = $this->item('YouTube channel');
        $this->put(route('client-setup.update', [$this->client, $yt]), ['status' => 'not_needed'])->assertRedirect();
        $this->assertSame(Todo::STATUS_CANCELLED, $this->setupTodos()->where('setup_item_id', $yt->id)->value('status'));
        $this->assertSame(['done' => 2, 'total' => 10, 'missing' => 8], ClientSetup::progress(ClientSetup::for($this->client)));
    }

    public function test_automatic_items_close_their_to_do_when_the_portal_sees_them(): void
    {
        $this->makeDm();
        $creds = $this->item('Logins saved in Credentials');
        $this->put(route('client-setup.update', [$this->client, $creds]), ['status' => 'done'])->assertStatus(422);

        ClientCredential::create(['client_id' => $this->client->id, 'kind' => ClientCredential::KIND_GOOGLE, 'label' => 'Gmail', 'username' => 'janet@example.com', 'password' => 'x']);
        $this->get(route('client-setup.index'))->assertOk();

        $this->assertSame(Todo::STATUS_COMPLETED, $this->setupTodos()->where('setup_item_id', $creds->id)->value('status'));
    }

    public function test_setup_to_dos_stay_off_the_editing_boards_and_the_pages_show_the_work(): void
    {
        $this->makeDm();
        $this->assertSame(0, Todo::query()->notSetup()->where('kind', Todo::KIND_SETUP)->count());
        $this->assertSame(11, Todo::query()->where('kind', Todo::KIND_SETUP)->count());

        $this->get(route('client-setup.index'))->assertOk()->assertSee('Janet')->assertSee('Meta ad account')->assertSee('DM clients');
        $this->get(route('clients.show', $this->client))->assertOk()->assertSee('Mandatory setup')->assertSee('Sanjai Kumar · due tomorrow')->assertSee('Still to do');
        $this->get(route('dashboard'))->assertOk()->assertSee('1 DM client missing mandatory setup');
        $this->actingAs($this->manager)->get(route('my.todos'))->assertOk()->assertSee('data-testid="setup-checklist"', false)->assertSee('Janet')->assertSee('Meta ad account')->assertSee('Checklist →');
    }

    public function test_only_admins_change_the_list(): void
    {
        $this->actingAs($this->manager)->post(route('client-setup.items.store'), ['group' => 'X', 'label' => 'Y', 'due_days' => 1]);
        $this->assertSame(0, SetupItem::query()->where('label', 'Y')->count());

        $this->makeDm();
        $this->post(route('client-setup.items.store'), ['group' => 'Google & Meta', 'label' => 'Google Ads account', 'due_days' => 1])->assertRedirect();
        $this->assertSame(12, $this->setupTodos()->open()->count(), 'A new item reaches every DM client at once.');
        $this->post(route('client-setup.items.toggle', $this->item('Google Ads account')))->assertRedirect();
        $this->assertSame(11, $this->setupTodos()->open()->count());
    }

    public function test_with_no_account_manager_nothing_goes_to_a_shared_admin_it_says_nobody_assigned(): void
    {
        $this->client->teamMembers()->detach();
        $this->makeDm();

        $this->assertSame(0, $this->setupTodos()->count());
        $this->assertTrue(ClientSetup::for($this->client)->first()['unassigned']);
        $this->get(route('client-setup.index'))->assertOk()->assertSee('Nobody assigned')->assertSee('No account manager');

        // An account manager arrives: the To-dos go to them.
        $this->client->teamMembers()->attach($this->manager->id, ['role' => 'Account manager', 'is_account_manager' => true]);
        $this->get(route('clients.show', $this->client))->assertOk();
        $this->assertSame(11, $this->setupTodos()->where('user_id', $this->manager->id)->open()->count());
    }

    public function test_an_account_manager_set_from_the_page_takes_over_the_open_to_dos(): void
    {
        $this->makeDm();
        $done = $this->item('Signed agreement');
        $this->put(route('client-setup.update', [$this->client, $done]), ['status' => 'done'])->assertRedirect();

        $priya = User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'name' => 'Priya']);
        $this->post(route('client-setup.manager', $this->client), ['user_id' => $priya->id])->assertRedirect()->assertSessionHas('status');

        $this->assertSame($priya->id, $this->client->teamMembers()->wherePivot('is_account_manager', true)->value('users.id'));
        $this->assertFalse((bool) $this->client->teamMembers()->whereKey($this->manager->id)->first()->pivot->is_account_manager, 'One account manager.');
        $this->assertSame(10, $this->setupTodos()->open()->where('user_id', $priya->id)->count());
        $this->assertSame($this->manager->id, $this->setupTodos()->where('setup_item_id', $done->id)->value('user_id'), 'Finished work stays with who did it.');

        $this->get(route('client-setup.index').'#people')->assertOk()->assertSee('Priya')->assertSee('10 open');
    }

    public function test_the_client_sees_what_is_still_needed_in_their_portal_without_staff_notes(): void
    {
        $this->makeDm();
        $gbp = $this->item('Google Business Profile');
        $this->put(route('client-setup.update', [$this->client, $gbp]), ['status' => 'done', 'link' => 'https://business.google.com/janet', 'note' => 'Internal: chased twice'])->assertRedirect();
        $this->put(route('client-setup.update', [$this->client, $this->item('YouTube channel')]), ['status' => 'not_needed'])->assertRedirect();

        $login = User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => $this->client->id]);
        $this->actingAs($login)->get(route('client.setup'))->assertOk()
            ->assertSee('Account setup')
            ->assertSee('1 of 10 ready')
            ->assertSee('Meta ad account')
            ->assertSee('Fill in your Brand Brief')
            ->assertSee('Sanjai Kumar')              // their account manager, to talk to
            ->assertDontSee('Internal: chased twice');
        // A second visit, past the staff action's flash message.
        $this->get(route('client.setup'))->assertDontSee('YouTube channel'); // not needed: not their concern
        $this->get(route('client.dashboard'))->assertSee(route('client.setup'), false);

        // Not a DM client: no such page, no menu row.
        $this->actingAs($this->admin)->post(route('client-setup.dm', $this->client));
        $this->actingAs($login->fresh())->get(route('client.setup'))->assertNotFound();
        $this->get(route('client.dashboard'))->assertDontSee(route('client.setup'), false);
    }

    public function test_the_clients_list_shows_setup_progress_and_a_dm_tab(): void
    {
        $other = Client::factory()->create(['name' => 'Amudham Cafe', 'is_active' => true, 'client_type' => Client::CLIENT_TYPE_REGULAR]);
        $this->makeDm();

        $this->get(route('clients.index'))->assertOk()
            ->assertSee('Setup 0/11')->assertSee('Amudham Cafe')->assertSee('Sanjai Kumar')->assertSee('Delete client');
        $this->get(route('clients.index', ['status' => 'dm']))->assertOk()
            ->assertSee('Janet')->assertDontSee('Amudham Cafe');
    }

    public function test_money_is_for_admins_and_the_accountant_only(): void
    {
        $staff = User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'name' => 'Records keeper']);
        $staff->syncPermissions(['clients' => ['view']]);
        $this->assertFalse($staff->fresh()->canSeeMoney());
        $this->actingAs($staff->fresh())->get(route('clients.show', $this->client))->assertOk()
            ->assertDontSee('Invoice History')->assertDontSee('Money &amp; hours', false);

        $accountant = User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'name' => 'Accountant']);
        $accountant->syncPermissions(['clients' => ['view'], 'invoices' => ['view']]);
        $this->assertTrue($accountant->fresh()->canSeeMoney());
        $this->actingAs($accountant->fresh())->get(route('clients.show', $this->client))->assertOk()->assertSee('Invoice History');

        $this->actingAs($this->admin)->get(route('users.edit', $staff))->assertOk()->assertSee('Tick accountant access');
    }

    public function test_clients_with_no_account_manager_are_flagged_and_listed(): void
    {
        Client::factory()->create(['name' => 'Amudham Cafe', 'is_active' => true, 'client_type' => Client::CLIENT_TYPE_REGULAR]);

        $this->actingAs($this->admin)->get(route('clients.index', ['status' => 'unassigned']))->assertOk()
            ->assertSee('Amudham Cafe')->assertSee('No account manager')->assertDontSee('>Janet<', false);
        $this->get(route('dashboard'))->assertOk()->assertSee('1 active client with no account manager');
    }

    public function test_the_redesigned_list_finds_sorts_and_says_what_needs_attention(): void
    {
        $cafe = Client::factory()->create(['name' => 'Amudham Cafe', 'is_active' => true, 'client_type' => Client::CLIENT_TYPE_REGULAR, 'phone' => '9876543210']);
        $this->makeDm();
        // Janet: two setup To-dos late.
        Todo::query()->where('kind', Todo::KIND_SETUP)->where('client_id', $this->client->id)->limit(2)->get()
            ->each(fn ($t) => $t->forceFill(['due_on' => today()->subDays(2)])->save());

        $page = $this->get(route('clients.index'))->assertOk()
            ->assertSee('Needs attention')->assertSee('setup items late')->assertSee('client with no account manager');
        $html = $page->getContent();
        $this->assertLessThan(strpos($html, 'Amudham Cafe'), strpos($html, '>Janet<') ?: strpos($html, 'Janet'), 'Most urgent first.');

        $this->get(route('clients.index', ['q' => '98765']))->assertOk()->assertSee('Amudham Cafe')->assertDontSee('Setup 0/11');
        $this->get(route('clients.index', ['q' => 'nobody-called-this']))->assertOk()->assertSee('No client matches');
    }

    public function test_the_client_page_leads_with_what_needs_attention_and_has_a_setup_tab(): void
    {
        $this->client->forceFill(['phone' => '98765 43210'])->save();
        $this->makeDm();
        Todo::query()->where('kind', Todo::KIND_SETUP)->where('client_id', $this->client->id)->first()
            ->forceFill(['due_on' => today()->subDay()])->save();

        $this->get(route('clients.show', $this->client))->assertOk()
            ->assertSee('Account manager')->assertSee('Sanjai Kumar')
            ->assertSee('tel:+919876543210', false)->assertSee('whatsapp-crm/inbox', false)->assertDontSee('wa.me/', false)
            ->assertSee('Needs attention')->assertSee('1 setup item late')->assertSee('Brand brief not started')
            ->assertSee("tab === 'setup'", false);
    }
}
