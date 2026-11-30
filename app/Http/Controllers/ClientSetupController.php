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
    public function index(): View
    {
        return view('setup.index', [
            'board' => ClientSetup::board(),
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

        return back()->with('status', $item->label.': saved.')->withFragment('setup');
    }

    // ——— The list (admins) ———

    public function storeItem(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $this->validated($request);
        SetupItem::create($data + ['sort_order' => (int) SetupItem::max('sort_order') + 10, 'active' => true]);

        return back()->with('status', 'Added to every DM client\'s checklist.');
    }

    public function updateItem(Request $request, SetupItem $item): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $item->update($this->validated($request));

        return back()->with('status', 'Saved.');
    }

    /** Taken off the list; past answers are kept, and it can come back. */
    public function toggleItem(Request $request, SetupItem $item): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $item->update(['active' => ! $item->active]);

        return back()->with('status', $item->active ? $item->label.' is mandatory again.' : $item->label.' is no longer mandatory.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'group' => ['required', 'string', 'max:40'],
            'label' => ['required', 'string', 'max:120'],
            'hint' => ['nullable', 'string', 'max:300'],
        ]);
    }
}
