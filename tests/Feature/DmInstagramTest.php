<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\WhatsappAutomationLog;
use App\Notifications\WhatsappAutomationAlert;
use App\Support\ClientSetup;
use App\Support\DmInstagram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DmInstagramTest extends TestCase
{
    use RefreshDatabase;

    private function dm(string $name, User $manager): Client
    {
        $client = Client::factory()->create(['name' => $name, 'is_dm' => true, 'is_active' => true, 'client_type' => Client::CLIENT_TYPE_REGULAR]);
        $client->teamMembers()->attach($manager->id, ['role' => 'Account manager', 'is_account_manager' => true]);

        return $client;
    }

    private function instagram(Client $client, array $attrs = []): SocialAccount
    {
        $account = new SocialAccount;
        $account->forceFill($attrs + [
            'client_id' => $client->id, 'platform' => SocialAccount::PLATFORM_INSTAGRAM,
            'platform_user_id' => (string) random_int(1, 999999), 'username' => strtolower($client->name),
            'access_token' => 'IGQV-token', 'token_expires_at' => now()->addDays(40), 'status' => 'connected',
        ])->save();

        return $account;
    }

    public function test_missing_lists_unconnected_and_expired_dm_clients_only(): void
    {
        $sanjai = User::factory()->create(['name' => 'Sanjai']);
        $ok = $this->dm('Zira', $sanjai);
        $this->instagram($ok);
        $expired = $this->dm('SVA Gold', $sanjai);
        $this->instagram($expired, ['token_expires_at' => now()->subDay()]);
        $this->dm('Vinu', $sanjai);
        Client::factory()->create(['name' => 'Not DM', 'is_dm' => false]);

        $missing = DmInstagram::missing()->mapWithKeys(fn ($m) => [$m['client']->name => $m['reason']])->all();

        $this->assertSame(['SVA Gold' => 'expired', 'Vinu' => 'never connected'], $missing);
    }

    public function test_an_expired_account_is_missing_on_the_setup_checklist(): void
    {
        $client = $this->dm('SVA Gold', User::factory()->create());
        $this->instagram($client, ['token_expires_at' => now()->subDay()]);

        $row = ClientSetup::for($client)->first(fn ($r) => $r['item']->key === 'instagram');
        $this->assertSame(ClientSetup::MISSING, $row['status']);
    }

    public function test_each_manager_hears_about_their_own_clients_with_the_link(): void
    {
        Notification::fake();
        $sanjai = User::factory()->create(['name' => 'Sanjai', 'phone' => null, 'role' => User::ROLE_EMPLOYEE]);
        $priya = User::factory()->create(['name' => 'Priya', 'phone' => null, 'role' => User::ROLE_EMPLOYEE]);
        $admin = User::factory()->create(['name' => 'Boss', 'role' => User::ROLE_ADMIN, 'phone' => null]);
        $vinu = $this->dm('Vinu', $sanjai);
        $this->dm('Squad', $priya);

        $this->assertSame(2, DmInstagram::alert());

        Notification::assertSentTo($sanjai, WhatsappAutomationAlert::class, fn ($n) => str_contains($n->message->title, '1 DM') && $n->message->body === ($vinu->display_name ?: 'Vinu'));
        Notification::assertSentTo($priya, WhatsappAutomationAlert::class);
        Notification::assertSentTo($admin, WhatsappAutomationAlert::class);
        $this->assertNotNull($vinu->refresh()->instagram_link_token);
        $this->assertSame(1, WhatsappAutomationLog::where('automation', 'dm_instagram')->count());
    }

    public function test_nothing_is_sent_when_every_dm_client_is_connected(): void
    {
        Notification::fake();
        $this->instagram($this->dm('Zira', User::factory()->create()));

        $this->assertSame(0, DmInstagram::alert());
        Notification::assertNothingSent();
    }
}
