<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientSetupCheck;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Client setup To-dos are not videos: they stay off Editor Updates and show
 * on To-dos as one checklist card per client.
 */
class SetupTodosOnTodoListTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $sanjai;

    private Client $squad;

    private Client $riya;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-01 10:00');
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'name' => 'Keerthi']);
        $this->sanjai = User::factory()->create(['role' => User::ROLE_EMPLOYEE, 'name' => 'Sanjai']);
        $this->squad = Client::factory()->create(['name' => 'Squad Architects', 'is_active' => true, 'client_type' => Client::CLIENT_TYPE_REGULAR]);
        $this->riya = Client::factory()->create(['name' => 'Riya Makeover Artisty', 'is_active' => true, 'client_type' => Client::CLIENT_TYPE_REGULAR]);
        foreach ([$this->squad, $this->riya] as $client) {
            $client->teamMembers()->attach($this->sanjai->id, ['role' => 'Account manager', 'is_account_manager' => true]);
            $this->actingAs($this->admin)->post(route('client-setup.dm', $client))->assertRedirect();
        }
    }

    private function setupTodo(Client $client, string $label): Todo
    {
        return Todo::query()->where('kind', Todo::KIND_SETUP)->where('client_id', $client->id)
            ->whereHas('setupItem', fn ($q) => $q->where('label', $label))->firstOrFail();
    }

    public function test_finished_setup_todos_are_not_waiting_for_review_on_editor_updates(): void
    {
        $item = $this->setupTodo($this->squad, 'Meta ad account');
        $this->actingAs($this->sanjai)->post(route('my.todos.status', $item), ['status' => Todo::STATUS_COMPLETED])->assertRedirect();
        $this->assertSame(Todo::STATUS_COMPLETED, $item->fresh()->status);

        $this->travelTo('2026-12-02 16:00');
        $this->actingAs($this->admin)->get(route('editor-updates'))
            ->assertOk()
            ->assertDontSee('Squad Architects — Meta ad account')
            ->assertDontSee('Riya Makeover Artisty — ');
    }

    public function test_my_todos_group_setup_items_by_client_and_one_tap_ticks_one(): void
    {
        $open = Todo::query()->where('kind', Todo::KIND_SETUP)->where('user_id', $this->sanjai->id)->open()->count();
        $this->assertGreaterThan(4, $open);

        $this->travelTo('2026-12-03 12:00');
        $page = $this->actingAs($this->sanjai)->get(route('my.todos'))->assertOk()
            ->assertSee('data-testid="setup-checklist"', false)
            ->assertSee('Squad Architects')
            ->assertSee('Riya Makeover Artisty')
            ->assertSee('Meta ad account')
            ->assertSee('overdue · waiting 2d 2h');

        // One card per client, not one card per item: the full titles never appear.
        $html = $page->getContent();
        $this->assertSame(1, substr_count($html, 'data-client="'.$this->squad->id.'"'));
        $this->assertStringNotContainsString('Squad Architects — Meta ad account', $html);

        $item = $this->setupTodo($this->squad, 'Meta ad account');
        $this->post(route('my.todos.status', $item), ['status' => Todo::STATUS_COMPLETED])->assertRedirect();

        $this->assertSame(Todo::STATUS_COMPLETED, $item->fresh()->status);
        $this->assertSame(ClientSetupCheck::DONE, ClientSetupCheck::query()
            ->where('client_id', $this->squad->id)->where('setup_item_id', $item->setup_item_id)->value('status'));
        $this->get(route('my.todos'))->assertOk()->assertSee('aria-label="Done"', false);
    }

    public function test_team_todos_show_setup_as_client_cards_with_the_assignee(): void
    {
        $this->actingAs($this->admin)->get(route('todos.index'))->assertOk()
            ->assertSee('data-testid="setup-checklist"', false)
            ->assertSee('data-client="'.$this->riya->id.'"', false)
            ->assertSee('Sanjai')
            ->assertDontSee('Riya Makeover Artisty — WhatsApp Business');
    }
}
