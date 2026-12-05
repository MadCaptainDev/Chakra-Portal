<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\StorageDevice;
use App\Models\User;
use App\Notifications\StorageDeviceAlert;
use App\Support\StorageDevices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class StorageDevicesTest extends TestCase
{
    use RefreshDatabase;

    private function token(User $user): string
    {
        return $this->postJson(route('api.planner.login'), ['email' => $user->email, 'password' => 'secret-pass', 'device_name' => 'Edit PC'])
            ->assertCreated()->json('token');
    }

    public function test_health_is_judged_from_smart_facts_and_no_facts_is_unknown(): void
    {
        $this->assertSame('unknown', StorageDevices::judge(null));
        $this->assertSame('good', StorageDevices::judge(['passed' => true, 'temperature_c' => 38, 'reallocated_sectors' => 0]));
        $this->assertSame('warning', StorageDevices::judge(['passed' => true, 'reallocated_sectors' => 3]));
        $this->assertSame('warning', StorageDevices::judge(['passed' => true, 'temperature_c' => 63]));
        $this->assertSame('failing', StorageDevices::judge(['passed' => false]));
        $this->assertSame('failing', StorageDevices::judge(['health_percent' => 8]));
    }

    public function test_footage_paths_are_matched_to_client_and_month(): void
    {
        $mahavir = Client::factory()->create(['name' => 'Mahavir Timbers', 'folder_prefix' => 'Mahavir']);

        $this->assertSame([$mahavir->id, '2026-11'], StorageDevices::match('Footage/Mahavir/Nov - 2026/pending'));
        $this->assertSame([$mahavir->id, '2026-10'], StorageDevices::match('mahavir timbers\\2026-10'));
        $this->assertSame([null, '2026-09'], StorageDevices::match('Random/September 2026'));
        $this->assertSame([null, null], StorageDevices::match('Misc/stuff'));
    }

    public function test_planner_reports_a_drive_and_admins_are_alerted_once_when_it_fails(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $editor = User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'password' => bcrypt('secret-pass')]);
        $client = Client::factory()->create(['name' => 'Riya', 'folder_prefix' => 'Riya']);
        $token = $this->token($editor);

        $report = fn (array $smart) => $this->withHeaders(['Authorization' => 'Bearer '.$token])->postJson(route('api.planner.storage.report'), [
            'computer' => 'EDIT-PC-2',
            'devices' => [[
                'serial' => 'WX12345', 'model' => 'WD Elements', 'kind' => 'hdd',
                'capacity_bytes' => 4_000_000_000_000, 'free_bytes' => 1_500_000_000_000,
                'smart' => $smart,
                'folders' => [['path' => 'Riya/Nov - 2026', 'size_bytes' => 250_000_000_000, 'files_count' => 120]],
            ]],
        ]);

        $report(['passed' => true, 'temperature_c' => 40])->assertOk()
            ->assertJsonPath('data.0.health', 'good')->assertJsonPath('data.0.folders_matched', 1);

        $device = StorageDevice::sole();
        $this->assertSame('EDIT-PC-2', $device->last_seen_on);
        $this->assertSame($client->id, $device->folders()->sole()->client_id);
        Notification::assertNothingSent();

        $report(['passed' => false, 'reallocated_sectors' => 120])->assertOk()->assertJsonPath('data.0.problem', 'failing');
        $report(['passed' => false, 'reallocated_sectors' => 130])->assertOk();

        Notification::assertSentToTimes($admin, StorageDeviceAlert::class, 1);
        Notification::assertNotSentTo($editor, StorageDeviceAlert::class);
        $this->assertSame(3, $device->readings()->count());
        $this->assertSame(1, $device->folders()->count()); // a rescan replaces, never duplicates
    }

    public function test_admin_adds_a_card_by_hand_records_a_check_and_finds_its_footage(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $client = Client::factory()->create(['name' => 'Zira Bridal']);

        $this->actingAs($admin)->post(route('storage.store'), ['name' => 'SanDisk 256 #3', 'kind' => 'sd_card', 'capacity_gb' => 256])->assertRedirect();
        $card = StorageDevice::sole();

        $this->post(route('storage.reading', $card), ['free_gb' => 10, 'health' => 'good'])->assertRedirect();
        $this->assertSame('full', StorageDevices::problem($card->refresh()));
        Notification::assertSentTo($admin, StorageDeviceAlert::class);

        $this->post(route('storage.folders.store', $card), ['path' => 'Wedding teaser', 'client_id' => $client->id, 'month' => '2026-12', 'size_gb' => 200]);

        $this->get(route('storage.index', ['client' => $client->id]))->assertOk()->assertSee('Wedding teaser')->assertSee('SanDisk 256 #3');
        $this->get(route('storage.show', $card))->assertOk()->assertSee('Nearly full');
    }

    public function test_storage_is_admin_only(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_EMPLOYEE]))->get(route('storage.index'))->assertForbidden();
    }
}
