<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Shoot;
use App\Models\User;
use App\Support\ClientHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientHealthTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(Client $client, int $dueDaysAgo, string $status = Invoice::STATUS_UNPAID): Invoice
    {
        static $n = 1000;

        return Invoice::create([
            'invoice_number' => 'INV-'.(++$n), 'client_id' => $client->id, 'created_by' => User::factory()->create()->id,
            'invoice_date' => today()->subDays($dueDaysAgo + 15)->toDateString(), 'due_date' => today()->subDays($dueDaysAgo)->toDateString(),
            'subtotal' => 5000, 'total' => 5000, 'status' => $status,
        ]);
    }

    public function test_a_client_with_nothing_to_score_has_no_score_rather_than_zero(): void
    {
        $client = Client::factory()->create(['is_active' => true]);

        $h = ClientHealth::for($client);

        $this->assertNull($h['score']);
        $this->assertSame('unknown', $h['band']);
    }

    public function test_long_overdue_invoices_and_no_shoots_put_a_client_at_risk_with_the_reason(): void
    {
        $client = Client::factory()->create(['is_active' => true]);
        $this->invoice($client, 75);
        Shoot::create(['title' => 'Old', 'client_id' => $client->id, 'starts_at' => now()->subDays(90), 'status' => Shoot::STATUS_CONFIRMED]);

        $h = ClientHealth::for($client);

        $this->assertSame('risk', $h['band']);
        $this->assertLessThan(ClientHealth::WATCH, $h['score']);
        $this->assertStringContainsString('overdue', $h['signals']['payments']['reason']);
        $this->assertStringContainsString('Last shoot', $h['signals']['shoots']['reason']);
        $this->assertTrue($h['limited']); // two signals only
    }

    public function test_paid_up_with_a_shoot_booked_is_healthy(): void
    {
        $client = Client::factory()->create(['is_active' => true]);
        $this->invoice($client, 10, Invoice::STATUS_PAID);
        Shoot::create(['title' => 'Next', 'client_id' => $client->id, 'starts_at' => now()->addDays(3), 'status' => Shoot::STATUS_CONFIRMED]);

        $h = ClientHealth::for($client);

        $this->assertSame(100, $h['score']);
        $this->assertSame('healthy', $h['band']);
        $this->assertNull($h['worst']);
    }

    public function test_the_page_is_for_money_seers_only_and_records_a_daily_snapshot(): void
    {
        $client = Client::factory()->create(['is_active' => true, 'name' => 'Overdue Co']);
        $this->invoice($client, 40);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_EMPLOYEE]))
            ->get(route('client-health.index'))->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))
            ->get(route('client-health.index'))->assertOk()->assertSee('Overdue Co')->assertSee('overdue');

        $this->assertDatabaseHas('client_health_snapshots', ['client_id' => $client->id, 'taken_on' => today()->toDateString().' 00:00:00']);
    }
}
