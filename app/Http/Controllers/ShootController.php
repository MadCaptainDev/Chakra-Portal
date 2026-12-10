<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\EquipmentItem;
use App\Models\NotionShoot;
use App\Models\Script;
use App\Models\Shoot;
use App\Models\ShootKit;
use App\Models\User;
use App\Support\KitAvailability;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ShootController extends Controller
{
    public function index(Request $request): View
    {
        $filters = [
            'q' => trim($request->string('q')->toString()),
            'client' => $request->string('client')->toString(),
            'status' => $request->string('status')->toString(),
            'past' => $request->boolean('past'),
        ];

        $shoots = Shoot::query()
            ->with(['client', 'crew.user', 'kits', 'scripts:id,status', 'notionShoot.contentItems:id,notion_shoot_id'])
            ->when($filters['q'] !== '', fn ($query) => $query->where(
                fn ($inner) => $inner
                    ->where('title', 'like', "%{$filters['q']}%")
                    ->orWhere('location', 'like', "%{$filters['q']}%")
                    ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$filters['q']}%"))
            ))
            ->when($filters['client'] !== '', fn ($query) => $query->where('client_id', $filters['client']))
            ->when($filters['status'] !== '', fn ($query) => $query->where('status', $filters['status']))
            // Upcoming by default: a planner looks forwards.
            ->when(! $filters['past'], fn ($query) => $query->where('starts_at', '>=', now()->startOfDay()))
            ->orderBy('starts_at', $filters['past'] ? 'desc' : 'asc')
            ->get();

        // One column per portal status. A status filter narrows which
        // columns appear so the board does not show three empty lanes.
        $columnStatuses = $filters['status'] !== '' && isset(Shoot::STATUSES[$filters['status']])
            ? [$filters['status'] => Shoot::STATUSES[$filters['status']]]
            : Shoot::STATUSES;

        $byStatus = $shoots->groupBy('status');
        $columns = collect($columnStatuses)->mapWithKeys(fn (string $label, string $key) => [
            $key => [
                'label' => $label,
                'shoots' => $byStatus->get($key, collect()),
            ],
        ]);

        /*
         * Kit still out after a shoot has finished. The single most useful
         * number here -- it is how a studio finds the lens that never came
         * back without walking the cupboard.
         */
        $overdue = ShootKit::query()
            ->whereNotNull('checked_out_at')
            ->whereNull('returned_at')
            ->whereHas('shoot', fn ($query) => $query
                ->where('status', '!=', Shoot::STATUS_CANCELLED)
                ->where('starts_at', '<', now()->startOfDay()))
            ->count();

        return view('shoots.index', [
            'shoots' => $shoots,
            'columns' => $columns,
            'filters' => $filters,
            'statuses' => Shoot::STATUSES,
            'clients' => Client::orderBy('name')->get(['id', 'name']),
            'upcomingCount' => Shoot::upcoming()->count(),
            'thisWeek' => Shoot::upcoming()->where('starts_at', '<', now()->endOfWeek())->count(),
            'overdueKit' => $overdue,
            // Notion shoots that a sync cannot turn into a portal shoot
            // yet -- surfaced here rather than on a page of their own, so
            // fixing them starts from the same screen that needs them.
            'notionPending' => NotionShoot::whereDoesntHave('shoot')->whereNotNull('shoot_date')->count(),
            'notionUndated' => NotionShoot::whereDoesntHave('shoot')->whereNull('shoot_date')->count(),
            'notionUnmapped' => NotionShoot::whereNull('client_id')->whereNotNull('client')->count(),
            // Independent of the board's own filters (which default to
            // upcoming only, and a completed shoot is never upcoming) --
            // see Shoot::scopeNeedsContentAdded().
            'missingContentCount' => ($missingContentIds = \App\Support\ShootContentCheck::missing()->pluck('id'))->count(),
            'missingContentIds' => $missingContentIds->flip(),
            // Due within Shoot::SCRIPT_APPROVAL_WARNING_DAYS with nothing
            // the client has signed off on -- independent of the board's
            // own filters, like missingContentCount above.
            'scriptApprovalCount' => ($scriptApprovalIds = Shoot::query()->needsScriptApproval()->pluck('id'))->count(),
            'scriptApprovalIds' => $scriptApprovalIds->flip(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('shoots.create', $this->formData(new Shoot([
            // From Book shoots: the client who is running out.
            'client_id' => $request->integer('client_id') ?: null,
            'status' => Shoot::STATUS_PLANNED,
            // From the calendar's "Plan a shoot on this day".
            'starts_at' => $this->requestedDay($request)?->setTime(9, 0) ?? now()->addDay()->setTime(9, 0),
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $shoot = new Shoot($this->validated($request));
        $shoot->created_by_id = $request->user()->id;
        $shoot->save();

        return redirect()
            ->route('shoots.show', $shoot)
            ->with('status', 'Shoot planned. Add the crew and the kit.');
    }

    public function show(Shoot $shoot): View
    {
        $shoot->load([
            'events.user', 'crew.nextShoot',
            'client', 'crew.user', 'kits.item.category', 'kits.checkedOutBy', 'scripts', 'createdBy',
            // Notion's own Shoot<->Reel relation, resolved -- see
            // ContentSyncService::resolveShootLinks(). Ordered so the
            // videos still waiting on something come first: a producer
            // opening this page wants to see what's not done yet, not
            // scroll past everything already published to find it.
            'notionShoot.contentItems' => fn ($q) => $q->orderByRaw("
                CASE status
                    WHEN 'Published' THEN 2
                    WHEN 'Canceled' THEN 3
                    ELSE 1
                END
            ")->orderBy('published_date'),
        ]);

        // One query for the whole picker, never one per row.
        $committed = KitAvailability::during($shoot);
        $shortfalls = KitAvailability::shortfalls();

        return view('shoots.show', [
            'shoot' => $shoot,
            'committed' => $committed,
            'shortfalls' => $shortfalls,
            'available' => EquipmentItem::active()->with(['category', 'bundle:id', 'bundledWith:id,name'])->ordered()->get(),
            'usualKit' => \App\Support\KitSuggestion::forShoot($shoot),
            'staff' => User::staff()->orderBy('name')->get(['id', 'name']),
            'scripts' => Script::orderBy('title')->get(['id', 'title']),
        ]);
    }

    public function edit(Shoot $shoot): View
    {
        return view('shoots.edit', $this->formData($shoot));
    }

    public function update(Request $request, Shoot $shoot): RedirectResponse
    {
        $shoot->update($this->validated($request));

        return redirect()->route('shoots.show', $shoot)->with('status', 'Shoot updated.');
    }

    /**
     * Deleting a shoot is refused while its kit is still out.
     *
     * The kit rows cascade, and they are the only record of who has the camera.
     * Cancelling frees the gear for other shoots without erasing that.
     */
    public function destroy(Shoot $shoot): RedirectResponse
    {
        $stillOut = $shoot->kits()->whereNotNull('checked_out_at')->whereNull('returned_at')->count();

        if ($stillOut > 0) {
            return redirect()
                ->route('shoots.show', $shoot)
                ->with('error', $stillOut.' '.\Str::plural('item', $stillOut).' from this shoot are still out. Check them back in first, or cancel the shoot instead of deleting it.');
        }

        $shoot->delete();

        return redirect()->route('shoots.index')->with('status', 'Shoot deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'client_id' => ['nullable', Rule::exists('clients', 'id')],
            'starts_at' => ['required', 'date'],
            // A finish before the start is a typo, and the availability window
            // would read as zero-length.
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'location' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(array_keys(Shoot::STATUSES))],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }

    /** ?date=YYYY-MM-DD, if it is a real date; anything else is ignored. */
    private function requestedDay(Request $request): ?\Illuminate\Support\Carbon
    {
        $date = (string) $request->query('date', '');

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return null;
        }

        $day = \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $date);

        return $day && $day->format('Y-m-d') === $date ? $day : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Shoot $shoot): array
    {
        return [
            'shoot' => $shoot,
            'clients' => Client::orderBy('name')->get(['id', 'name']),
            'statuses' => Shoot::STATUSES,
        ];
    }

    /** Call the shoot off, with the reason on its timeline. */
    public function cancel(Request $request, Shoot $shoot): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            \App\Services\ShootRun::cancel($shoot, $request->user(), $data['reason']);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Shoot cancelled.');
    }

    /** Admin only: this shoot may leave without its kit ticked. */
    public function waiveKit(Request $request, Shoot $shoot): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            \App\Services\ShootRun::waiveKit($shoot, $request->user(), $data['reason']);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'This shoot can leave without the kit check.');
    }

    /**
     * Shooting together: same place, same time, another brand (SVA Mart and
     * SVA Silks). They share one trip, one kit list, and the crew can run
     * both at once, switching with "Now shooting". See Shoot::partners().
     */
    public function together(Request $request, Shoot $shoot): RedirectResponse
    {
        $data = $request->validate(['partner_id' => ['required', 'integer', 'exists:shoots,id', 'different:'.$shoot->id]]);
        $partner = Shoot::query()->findOrFail($data['partner_id']);

        if ($partner->isCancelled() || $shoot->isCancelled()) {
            return back()->with('error', 'A cancelled shoot cannot be linked.');
        }
        if (! $partner->starts_at?->isSameDay($shoot->starts_at)) {
            return back()->with('error', 'Only shoots on the same day can happen together.');
        }

        $key = $shoot->together_key ?? $partner->together_key ?? (string) \Illuminate\Support\Str::uuid();
        // Joining two groups: everyone in either takes the one key.
        Shoot::query()->whereIn('together_key', array_filter([$shoot->together_key, $partner->together_key]))->update(['together_key' => $key]);
        Shoot::query()->whereKey([$shoot->id, $partner->id])->update(['together_key' => $key]);

        // Linked after the crew set off: the trip is shared, so the others are
        // on the way / there too -- or their Start would still wait for it.
        $group = Shoot::query()->where('together_key', $key)->get();
        $lead = $group->filter(fn (Shoot $s) => $s->reached_at)->sortBy('reached_at')->first()
            ?? $group->filter(fn (Shoot $s) => $s->departed_at)->sortBy('departed_at')->first();
        if ($lead) {
            foreach ($group as $s) {
                if ($s->hasWrapped() || $s->isCancelled()) {
                    continue;
                }
                if (! $s->departed_at && $lead->departed_at) {
                    $s->forceFill(['departed_at' => $lead->departed_at, 'departed_by_id' => $lead->departed_by_id])->save();
                    \App\Models\ShootEvent::record($s, $request->user(), \App\Models\ShootEvent::DEPARTED, 'Together with '.$lead->title);
                }
                if (! $s->reached_at && $lead->reached_at) {
                    $s->forceFill(['reached_at' => now(), 'reached_by_id' => $lead->reached_by_id])->save();
                    \App\Models\ShootEvent::record($s, $request->user(), \App\Models\ShootEvent::REACHED, 'Together with '.$lead->title);
                }
            }
        }
        return back()->with('status', 'Linked: '.$shoot->title.' and '.$partner->title.' happen together — one trip, one kit list, both run at once.');
    }

    public function untogether(Shoot $shoot): RedirectResponse
    {
        $key = $shoot->together_key;
        $shoot->forceFill(['together_key' => null])->save();
        // A group of one is no group.
        if ($key && Shoot::query()->where('together_key', $key)->count() === 1) {
            Shoot::query()->where('together_key', $key)->update(['together_key' => null]);
        }

        return back()->with('status', 'No longer linked.');
    }
}
