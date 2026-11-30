<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientSetupCheck;
use App\Models\SetupItem;
use App\Support\ClientSetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The mandatory setup for every digital-marketing client. See App\Support\ClientSetup. */
class ClientSetupController extends Controller
{
    /** Every DM client against every item, the least set up first, and the list itself. */
    public function index(Request $request): View
    {
        // Catch what changed elsewhere (a brief submitted, Instagram connected).
        ClientSetup::syncAll($request->user());

        $board = ClientSetup::board();

        return view('setup.index', [
            'managers' => ClientSetup::managers($board->pluck('client')),
            'people' => ClientSetup::byPerson(),
            'clients' => Client::query()->where('is_active', true)->orderByDesc('is_dm')->orderBy('name')->get(['id', 'name', 'is_dm', 'client_type']),
            'staff' => \App\Models\User::query()->where('role', '!=', \App\Models\User::ROLE_CLIENT)->orderBy('name')->get(['id', 'name']),
            'board' => $board,
            'items' => SetupItem::query()->active()->get(),
            'groups' => SetupItem::query()->active()->get()->groupBy('group'),
            'retired' => SetupItem::query()->where('active', false)->orderBy('label')->get(),
        ]);
    }

    /** Done, not needed, or back to missing -- with a note and a link. */
    public function update(Request $request, Client $client, SetupItem $item): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([ClientSetupCheck::DONE, ClientSetupCheck::NOT_NEEDED, ClientSetup::MISSING])],
            'note' => ['nullable', 'string', 'max:500'],
            'link' => ['nullable', 'url', 'max:500'],
        ]);
        // The portal's own items become done when the thing is done, not by a tick.
        abort_if($item->isAuto() && $data['status'] === ClientSetupCheck::DONE, 422, 'This one is checked by the portal itself.');
        if ($item->needs_link && $data['status'] === ClientSetupCheck::DONE && blank($data['link'] ?? null)) {
            return back()->withErrors(['link' => $item->label.': add the link (the profile or account) to mark it done.'])->withFragment('setup');
        }

        if ($data['status'] === ClientSetup::MISSING && blank($data['note'] ?? null) && blank($data['link'] ?? null)) {
            ClientSetupCheck::query()->where('client_id', $client->id)->where('setup_item_id', $item->id)->delete();
        } elseif ($data['status'] === ClientSetup::MISSING) {
            // Keep the note ("asked the client on 2 Dec") without marking it done.
            ClientSetupCheck::query()->where('client_id', $client->id)->where('setup_item_id', $item->id)->delete();
            ClientSetupCheck::create(['client_id' => $client->id, 'setup_item_id' => $item->id, 'status' => 'note',
                'note' => $data['note'] ?? null, 'link' => $data['link'] ?? null, 'checked_by_id' => $request->user()->id, 'checked_at' => now()]);
        } else {
            ClientSetupCheck::updateOrCreate(
                ['client_id' => $client->id, 'setup_item_id' => $item->id],
                ['status' => $data['status'], 'note' => $data['note'] ?? null, 'link' => $data['link'] ?? null,
                    'checked_by_id' => $request->user()->id, 'checked_at' => now()],
            );
        }

        ClientSetup::sync($client, $request->user());

        return back()->with('status', $item->label.': saved.')->withFragment('setup');
    }

    /** On or off the DM list. On: every missing item becomes an assigned To-do. Off: they close. */
    public function toggleDm(Request $request, Client $client): RedirectResponse
    {
        $client->forceFill(['is_dm' => ! $client->is_dm])->save();
        ClientSetup::sync($client, $request->user());

        return back()->with('status', $client->name.($client->is_dm ? ' is a DM client: its setup To-dos are assigned.' : ' is no longer a DM client.'));
    }

    /**
     * The client's account manager, set from the setup page: on the team as
     * the account manager (any other loses the flag), and every open setup
     * To-do without its own owner goes to them.
     */
    public function setManager(Request $request, Client $client): RedirectResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);
        $user = \App\Models\User::query()->whereIn('role', [\App\Models\User::ROLE_ADMIN, \App\Models\User::ROLE_EMPLOYEE])->findOrFail($data['user_id']);

        \Illuminate\Support\Facades\DB::table('client_team_members')->where('client_id', $client->id)->update(['is_account_manager' => false]);
        $existing = $client->teamMembers()->whereKey($user->id)->first();
        $client->teamMembers()->syncWithoutDetaching([$user->id => [
            'role' => $existing?->pivot?->role ?: 'Account manager',
            'is_account_manager' => true,
        ]]);
        ClientSetup::sync($client, $request->user());

        return back()->with('status', $user->name.' is now '.$client->name.'\'s account manager; the open setup To-dos are theirs.');
    }

    // ——— The list (admins) ———

    public function storeItem(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $this->validated($request);
        SetupItem::create($data + ['sort_order' => (int) SetupItem::max('sort_order') + 10, 'active' => true]);
        ClientSetup::syncAll($request->user());

        return back()->with('status', 'Added to every DM client\'s checklist.');
    }

    public function updateItem(Request $request, SetupItem $item): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $item->update($this->validated($request));
        ClientSetup::syncAll($request->user());

        return back()->with('status', 'Saved.');
    }

    /** Taken off the list; past answers are kept, and it can come back. */
    public function toggleItem(Request $request, SetupItem $item): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $item->update(['active' => ! $item->active]);
        ClientSetup::syncAll($request->user());

        return back()->with('status', $item->active ? $item->label.' is mandatory again.' : $item->label.' is no longer mandatory.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'group' => ['required', 'string', 'max:40'],
            'label' => ['required', 'string', 'max:120'],
            'hint' => ['nullable', 'string', 'max:300'],
            'owner_id' => ['nullable', 'exists:users,id'],
            'due_days' => ['required', 'integer', 'in:1,2'],
            'needs_link' => ['boolean'],
        ]) + ['needs_link' => $request->boolean('needs_link')];
    }
}
