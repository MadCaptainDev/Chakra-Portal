<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Shoot;
use App\Models\ShootCrew;
use App\Models\ShootEvent;
use App\Models\User;
use App\Models\WhatsappAutomation;
use App\Models\WhatsappAutomationLog;
use App\Models\WhatsappContact;
use App\Models\WhatsappSetting;
use App\Models\WhatsappWebhookEvent;
use App\Notifications\WhatsappAutomationAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class WhatsappAutomationTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'meta-app-secret-abc123';

    private Client $client;

    private User $admin;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutDefer();
        WhatsappSetting::current()->update([
            'access_token' => 'EAAG-test-token', 'phone_number_id' => '556677889900', 'app_secret' => self::SECRET,
        ]);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.OUT'.uniqid()]]])]);

        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'name' => 'Owner', 'phone' => '9000000001']);
        $this->manager = User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'name' => 'Manager Meena', 'phone' => '9000000002']);
        $this->client = Client::factory()->create(['name' => 'SVA Silks', 'phone' => '9876543210']);
        $this->client->teamMembers()->attach($this->manager->id, ['role' => 'Account Manager', 'is_account_manager' => true]);
    }

    private function switchOn(string $key, array $attributes = []): WhatsappAutomation
    {
        $automation = WhatsappAutomation::for($key);
        $automation->fill(['enabled' => true] + $attributes)->save();

        return $automation;
    }

    private function book(string $status = Shoot::STATUS_PLANNED, array $attributes = []): Shoot
    {
        return Shoot::create($attributes + [
            'title' => 'SVA Silks reels', 'client_id' => $this->client->id, 'location' => 'Anna Nagar',
            'starts_at' => now()->addDays(3)->setTime(10, 30), 'status' => $status,
        ]);
    }

    /** @return \Illuminate\Support\Collection<int, array<string, mixed>> */
    private function sentTo(string $number): \Illuminate\Support\Collection
    {
        return Http::recorded()
            ->map(fn ($pair) => $pair[0]->data())
            ->filter(fn ($data) => ($data['to'] ?? null) === $number)
            ->values();
    }

    private function inboundFrom(string $waId, array $message, string $name = 'Ravi'): \Illuminate\Testing\TestResponse
    {
        $body = json_encode([
            'object' => 'whatsapp_business_account',
            'entry' => [['id' => '1', 'changes' => [['field' => 'messages', 'value' => [
                'messaging_product' => 'whatsapp',
                'contacts' => [['profile' => ['name' => $name], 'wa_id' => $waId]],
                'messages' => [$message + ['from' => $waId, 'id' => 'wamid.IN'.uniqid(), 'timestamp' => (string) now()->timestamp]],
            ]]]]],
        ]);

        return $this->call('POST', '/webhooks/whatsapp', [], [], [], $this->transformHeadersToServerVars([
            'X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', $body, self::SECRET),
            'CONTENT_TYPE' => 'application/json',
        ]), $body);
    }

    private function openWindow(string $waId): void
    {
        WhatsappWebhookEvent::create([
            'type' => WhatsappWebhookEvent::TYPE_MESSAGE, 'dedupe_key' => uniqid(), 'wa_id' => $waId,
            'message_type' => 'text', 'summary' => 'hi', 'payload' => [], 'occurred_at' => now()->subHour(), 'received_at' => now(),
        ]);
    }

    // ---- Shoot planned / confirmed -> client ----

    public function test_the_client_message_is_off_until_an_admin_switches_it_on(): void
    {
        $this->book();

        $this->assertCount(0, $this->sentTo('919876543210'));
        $this->assertFalse(WhatsappAutomation::for(WhatsappAutomation::SHOOT_BOOKED)->enabled);
    }

    public function test_outside_the_window_the_client_gets_the_approved_template_with_reply_buttons(): void
    {
        $this->switchOn(WhatsappAutomation::SHOOT_BOOKED);

        $shoot = $this->book();

        $sent = $this->sentTo('919876543210');
        $this->assertCount(1, $sent);
        $this->assertSame(WhatsappAutomation::TEMPLATE_SHOOT_BOOKED, $sent[0]['template']['name']);
        $components = collect($sent[0]['template']['components']);
        $this->assertSame(['SVA Silks', 'planned'], array_slice(array_column($components->firstWhere('type', 'body')['parameters'], 'text'), 0, 2));
        $this->assertSame("shoot:{$shoot->id}:1", $components->where('sub_type', 'quick_reply')->values()[1]['parameters'][0]['payload']);

        $this->assertDatabaseHas('shoot_events', ['shoot_id' => $shoot->id, 'type' => ShootEvent::CLIENT_MESSAGED]);
        $this->assertDatabaseHas('whatsapp_automation_logs', ['shoot_id' => $shoot->id, 'outcome' => 'sent', 'wa_id' => '919876543210']);
    }

    public function test_inside_the_window_the_edited_text_goes_with_its_own_buttons_and_scripts(): void
    {
        $this->openWindow('919876543210');
        $this->switchOn(WhatsappAutomation::SHOOT_BOOKED, [
            'message' => 'Hello {client}! {shoot} on {date} at {location}. Scripts: {scripts}',
            'options' => ['Yes', 'Change date', 'Ring me'],
        ]);

        $this->book(Shoot::STATUS_CONFIRMED);

        $sent = $this->sentTo('919876543210');
        $this->assertCount(1, $sent);
        $this->assertSame('button', $sent[0]['interactive']['type']);
        $this->assertStringStartsWith('Hello SVA Silks! SVA Silks reels on', $sent[0]['interactive']['body']['text']);
        $this->assertStringContainsString('Scripts: to be shared', $sent[0]['interactive']['body']['text']);
        $this->assertSame(['Yes', 'Change date', 'Ring me'], array_column(array_column($sent[0]['interactive']['action']['buttons'], 'reply'), 'title'));
    }

    public function test_each_status_is_announced_once_and_past_shoots_never(): void
    {
        $this->switchOn(WhatsappAutomation::SHOOT_BOOKED);

        $shoot = $this->book();
        $shoot->update(['location' => 'T Nagar']);
        $shoot->update(['status' => Shoot::STATUS_CONFIRMED]);
        $this->book(Shoot::STATUS_PLANNED, ['starts_at' => now()->subDay()]);

        $sent = $this->sentTo('919876543210');
        $this->assertCount(2, $sent);
        $this->assertSame('confirmed', $sent[1]['template']['components'][0]['parameters'][1]['text']);
    }

    public function test_a_client_without_a_phone_is_logged_not_messaged(): void
    {
        $this->switchOn(WhatsappAutomation::SHOOT_BOOKED);
        $this->client->update(['phone' => null]);

        $shoot = $this->book();

        Http::assertNothingSent();
        $this->assertDatabaseHas('whatsapp_automation_logs', ['shoot_id' => $shoot->id, 'outcome' => 'skipped']);
    }

    public function test_the_clients_tap_lands_on_the_shoot_and_the_account_manager_hears(): void
    {
        Notification::fake();
        $this->switchOn(WhatsappAutomation::SHOOT_BOOKED);
        $shoot = $this->book();

        $this->inboundFrom('919876543210', [
            'type' => 'button', 'button' => ['payload' => "shoot:{$shoot->id}:1", 'text' => 'Reschedule'],
        ])->assertOk();

        $this->assertDatabaseHas('shoot_events', ['shoot_id' => $shoot->id, 'type' => ShootEvent::CLIENT_REPLY, 'note' => 'SVA Silks replied: Reschedule']);
        Notification::assertSentTo($this->manager, WhatsappAutomationAlert::class);
        Notification::assertNotSentTo($this->admin, WhatsappAutomationAlert::class);
        $this->assertTrue($this->sentTo('919000000002')->isNotEmpty(), 'the account manager is told on WhatsApp');
        $this->assertStringContainsString('Reschedule', $this->sentTo('919876543210')->last()['text']['body'], 'the client is thanked');
        $this->assertDatabaseHas('whatsapp_automation_logs', ['shoot_id' => $shoot->id, 'outcome' => 'replied', 'inbound' => 'Reschedule']);
    }

    public function test_a_tap_from_another_number_is_not_taken_as_the_clients_answer(): void
    {
        $this->switchOn(WhatsappAutomation::SHOOT_BOOKED);
        $shoot = $this->book();

        $this->inboundFrom('919111111111', [
            'type' => 'interactive', 'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => "shoot:{$shoot->id}:0", 'title' => 'Confirm']],
        ])->assertOk();

        $this->assertDatabaseMissing('shoot_events', ['shoot_id' => $shoot->id, 'type' => ShootEvent::CLIENT_REPLY]);
    }

    public function test_a_failed_delivery_turns_the_log_and_timeline_honest(): void
    {
        $this->switchOn(WhatsappAutomation::SHOOT_BOOKED);
        $shoot = $this->book();
        $log = WhatsappAutomationLog::where('shoot_id', $shoot->id)->firstOrFail();

        WhatsappWebhookEvent::ingest(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => [
            'statuses' => [['id' => $log->wamid, 'status' => 'failed', 'recipient_id' => '919876543210', 'timestamp' => (string) now()->timestamp,
                'errors' => [['code' => 131047, 'title' => 'Re-engagement message']]]],
        ]]]]]]);

        $this->assertSame('failed', $log->fresh()->outcome);
        $this->assertDatabaseHas('shoot_events', ['shoot_id' => $shoot->id, 'type' => ShootEvent::CLIENT_MESSAGED, 'meta' => json_encode(['outcome' => 'failed'])]);
    }

    // ---- New inbound contacts ----

    public function test_a_stranger_is_logged_the_chosen_people_told_and_auto_replied(): void
    {
        Notification::fake();
        $this->switchOn(WhatsappAutomation::NEW_INBOUND, [
            'recipients' => ['admins' => false, 'users' => [$this->manager->id]],
            'reply_enabled' => true, 'reply' => 'Hi {name}, thanks!',
        ]);

        $this->inboundFrom('919555555555', ['type' => 'text', 'text' => ['body' => 'Do you shoot restaurant reels?']], 'Priya')->assertOk();

        $log = WhatsappAutomationLog::where('automation', WhatsappAutomation::NEW_INBOUND)->sole();
        $this->assertSame('Priya', $log->contact_name);
        $this->assertSame('Do you shoot restaurant reels?', $log->inbound);
        $this->assertContains('Auto-replied', $log->actions);
        $this->assertSame('Hi Priya, thanks!', $this->sentTo('919555555555')[0]['text']['body']);
        Notification::assertSentTo($this->manager, WhatsappAutomationAlert::class);
        Notification::assertNotSentTo($this->admin, WhatsappAutomationAlert::class);

        // Their second message is a conversation now, not a new contact.
        $this->inboundFrom('919555555555', ['type' => 'text', 'text' => ['body' => 'Hello?']], 'Priya');
        $this->assertSame(1, WhatsappAutomationLog::where('automation', WhatsappAutomation::NEW_INBOUND)->count());
    }

    public function test_clients_staff_and_saved_contacts_are_not_new(): void
    {
        WhatsappContact::create(['phone' => '919444444444', 'name' => 'Saved']);

        $this->inboundFrom('919876543210', ['type' => 'text', 'text' => ['body' => 'client here']]);
        $this->inboundFrom('919000000002', ['type' => 'text', 'text' => ['body' => 'staff here']]);
        $this->inboundFrom('919444444444', ['type' => 'text', 'text' => ['body' => 'saved here']]);

        $this->assertSame(0, WhatsappAutomationLog::where('automation', WhatsappAutomation::NEW_INBOUND)->count());
    }

    public function test_switched_off_new_contacts_are_still_logged_but_nobody_is_told(): void
    {
        Notification::fake();
        WhatsappAutomation::for(WhatsappAutomation::NEW_INBOUND)->fill(['enabled' => false])->save();

        $this->inboundFrom('919555555555', ['type' => 'text', 'text' => ['body' => 'hello']]);

        $this->assertSame('skipped', WhatsappAutomationLog::where('automation', WhatsappAutomation::NEW_INBOUND)->sole()->outcome);
        Notification::assertNothingSent();
        $this->assertCount(0, $this->sentTo('919555555555'));
    }

    // ---- Reached / late go only where configured ----

    public function test_reached_goes_only_to_the_people_configured(): void
    {
        $crew = User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'phone' => '9000000009', 'name' => 'Sanjai']);
        $otherAdmin = User::factory()->create(['role' => User::ROLE_ADMIN, 'phone' => '9000000003']);
        $this->switchOn(WhatsappAutomation::SHOOT_REACHED, ['recipients' => ['admins' => false, 'users' => [$this->manager->id]]]);
        $shoot = $this->book(Shoot::STATUS_CONFIRMED, ['starts_at' => now()->addHour()]);
        ShootCrew::create(['shoot_id' => $shoot->id, 'user_id' => $crew->id, 'role' => 'Director']);

        \App\Services\ShootRun::reached($shoot, $crew);

        $this->assertSame(Shoot::WHATSAPP_TEMPLATE_REACHED, $this->sentTo('919000000002')[0]['template']['name']);
        $this->assertCount(0, $this->sentTo('919000000001'));
        $this->assertCount(0, $this->sentTo('919000000003'));
        $this->assertDatabaseHas('whatsapp_automation_logs', ['automation' => WhatsappAutomation::SHOOT_REACHED, 'shoot_id' => $shoot->id, 'outcome' => 'sent']);
    }

    public function test_reached_uses_the_edited_text_inside_the_window(): void
    {
        $crew = User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'phone' => '9000000009', 'name' => 'Sanjai']);
        $this->openWindow('919000000001');
        $this->switchOn(WhatsappAutomation::SHOOT_REACHED, ['message' => '{crew} is at {location}']);
        $shoot = $this->book(Shoot::STATUS_CONFIRMED, ['starts_at' => now()->addHour()]);

        \App\Services\ShootRun::reached($shoot, $crew);

        $this->assertSame('Sanjai is at Anna Nagar', $this->sentTo('919000000001')[0]['text']['body']);
    }

    public function test_reached_switched_off_sends_nothing(): void
    {
        $crew = User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'phone' => '9000000009']);
        WhatsappAutomation::for(WhatsappAutomation::SHOOT_REACHED)->fill(['enabled' => false])->save();
        $shoot = $this->book(Shoot::STATUS_CONFIRMED, ['starts_at' => now()->addHour()]);

        \App\Services\ShootRun::reached($shoot, $crew);

        Http::assertNothingSent();
    }

    public function test_late_alerts_follow_their_card(): void
    {
        Notification::fake();
        $this->travelTo(now()->setTime(11, 0));
        $this->switchOn(WhatsappAutomation::SHOOT_LATE, ['recipients' => ['admins' => false, 'account_manager' => true]]);
        $this->book(Shoot::STATUS_CONFIRMED, ['starts_at' => now()->subMinutes(30)]);

        $this->artisan('shoots:late-alerts')->assertSuccessful();

        Notification::assertSentTo($this->manager, \App\Notifications\ShootRunningLate::class);
        Notification::assertNotSentTo($this->admin, \App\Notifications\ShootRunningLate::class);
        $this->assertSame(WhatsappAutomation::TEMPLATE_PORTAL_ALERT, $this->sentTo('919000000002')[0]['template']['name']);

        WhatsappAutomation::for(WhatsappAutomation::SHOOT_LATE)->fill(['enabled' => false])->save();
        $this->book(Shoot::STATUS_CONFIRMED, ['title' => 'Second', 'starts_at' => now()->subMinutes(40)]);
        $before = Http::recorded()->count();
        $this->artisan('shoots:late-alerts')->assertSuccessful();
        $this->assertSame($before, Http::recorded()->count());
    }

    // ---- The settings screen ----

    public function test_admins_see_every_card_and_the_log_others_do_not(): void
    {
        WhatsappAutomationLog::create(['automation' => WhatsappAutomation::NEW_INBOUND, 'outcome' => 'sent', 'contact_name' => 'Priya',
            'wa_id' => '919555555555', 'inbound' => 'Need reels', 'actions' => ['Auto-replied']]);

        $this->actingAs($this->admin)->get(route('whatsapp-automations.index'))
            ->assertOk()
            ->assertSee('Shoot planned / confirmed → client')
            ->assertSee('Crew reached location')
            ->assertSee('Shoot running late')
            ->assertSee('New contact messages us')
            ->assertSee('Need reels')
            ->assertSee('Auto-replied');

        $this->actingAs($this->manager)->get(route('whatsapp-automations.index'))->assertForbidden();
    }

    public function test_saving_a_card_stores_switch_recipients_and_words(): void
    {
        $this->actingAs($this->admin)->put(route('whatsapp-automations.update', WhatsappAutomation::SHOOT_BOOKED), [
            'enabled' => '1',
            'recipients' => ['account_manager' => '0', 'admins' => '1', 'users' => [$this->manager->id]],
            'message' => 'Hi {client}, see you {date}',
            'options' => ['OK', 'Later', ''],
            'reply_enabled' => '0',
            'reply' => 'Thanks',
        ])->assertRedirect();

        $saved = WhatsappAutomation::for(WhatsappAutomation::SHOOT_BOOKED);
        $this->assertTrue($saved->enabled);
        $this->assertSame(['account_manager' => false, 'admins' => true, 'users' => [$this->manager->id]], $saved->recipients);
        $this->assertSame('Hi {client}, see you {date}', $saved->message);
        $this->assertSame(['OK', 'Later'], $saved->buttonLabels());
        $this->assertFalse($saved->reply_enabled);
        $this->assertSame($this->admin->id, $saved->updated_by_id);

        $this->actingAs($this->admin)->put(route('whatsapp-automations.update', 'nope'), [])->assertNotFound();
    }

    public function test_send_test_to_me_uses_the_unsaved_words_and_says_how_it_went(): void
    {
        $this->openWindow('919000000001');

        $this->actingAs($this->admin)->post(route('whatsapp-automations.test', WhatsappAutomation::NEW_INBOUND), [
            'enabled' => '1', 'recipients' => ['admins' => '1'], 'message' => 'Test for {name}: {text}',
        ])->assertRedirect()->assertSessionHas('status');

        $this->assertSame('Test for Priya: Hi, do you shoot reels for restaurants?', $this->sentTo('919000000001')[0]['text']['body']);
        $this->assertNotSame('Test for {name}: {text}', WhatsappAutomation::for(WhatsappAutomation::NEW_INBOUND)->message);
        $this->assertDatabaseHas('whatsapp_automation_logs', ['automation' => WhatsappAutomation::NEW_INBOUND, 'outcome' => 'test']);
    }

    public function test_the_client_card_test_sends_the_template_when_my_window_is_closed(): void
    {
        $this->actingAs($this->admin)->post(route('whatsapp-automations.test', WhatsappAutomation::SHOOT_BOOKED), [
            'enabled' => '0', 'message' => 'Hi {client}', 'options' => ['Confirm', 'Reschedule', 'Call me'],
        ])->assertRedirect()->assertSessionHas('status');

        $this->assertSame(WhatsappAutomation::TEMPLATE_SHOOT_BOOKED, $this->sentTo('919000000001')[0]['template']['name']);
    }
}
