<?php

namespace App\Http\Controllers;

use App\Http\Requests\ClientRequest;
use App\Models\Client;
use App\Models\CompetitorSetting;
use App\Models\TaxonomyTerm;
use App\Models\User;
use App\Support\PublicUpload;
use App\Support\TimesheetStats;
use App\Support\ClientHub;
use App\Support\TimesheetVenture;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClientController extends Controller
{
    public function index(Request $request): View
    {
        // Active by default -- a client list a person opens to find who to
        // call should not be half churned-out names. The other lists are one
        // tap away, not a query string somebody has to know exists.
        $status = in_array($request->query('status'), ['active', 'dm', 'unassigned', 'inactive', 'all'], true)
            ? $request->query('status')
            : 'active';
        $sort = $request->query('sort') === 'name' ? 'name' : 'urgent';
        $q = trim((string) $request->query('q'));
        $money = $request->user()->canSeeMoney();
        $noManager = fn ($query) => $query->whereDoesntHave('teamMembers', fn ($t) => $t->where('client_team_members.is_account_manager', true));

        // A studio has tens of clients, not thousands: all of them, so the
        // list can be ordered by what needs doing rather than by name.
        $all = Client::with(['brief.answers', 'teamMembers:id,name'])
            ->when($status === 'active', fn ($query) => $query->active())
            ->when($status === 'dm', fn ($query) => $query->active()->where('is_dm', true))
            ->when($status === 'unassigned', fn ($query) => $noManager($query->active()))
            ->when($status === 'inactive', fn ($query) => $query->inactive())
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")
                ->orWhere('display_name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")
                ->orWhere('email', 'like', "%{$q}%")->orWhere('address', 'like', "%{$q}%")))
            ->orderBy('name')
            ->get();

        // Mandatory setup for DM clients: done of total, and how many To-dos are late.
        $items = \App\Models\SetupItem::query()->active()->get();
        $setup = $all->filter(fn (Client $c) => \App\Support\ClientSetup::isDm($c))
            ->mapWithKeys(function (Client $c) use ($items) {
                $rows = \App\Support\ClientSetup::for($c, $items);

                return [$c->id => \App\Support\ClientSetup::progress($rows) + [
                    'late' => $rows->filter(fn ($r) => $r['todo']?->due_on?->lt(today()))->count(),
                ]];
            });

        // Reels left and when they run out (ContentForecast), for clients with a target.
        $runway = \App\Support\ContentForecast::forAllClients()->keyBy(fn ($f) => $f['client']->id);

        // What each client owes: admins and the accountant only (User::canSeeMoney).
        $owed = $money
            ? \App\Models\Invoice::query()->unpaid()->whereIn('client_id', $all->pluck('id'))->with('payments')->get()
                ->groupBy('client_id')->map(fn ($invoices) => [
                    'total' => (float) $invoices->sum(fn ($i) => $i->balanceDue()),
                    'overdue' => $invoices->filter(fn ($i) => $i->isOverdue())->count(),
                ])->filter(fn ($o) => $o['total'] > 0)
            : collect();

        $urgency = fn (Client $c) => ($setup[$c->id]['late'] ?? 0) * 3
            + (($runway[$c->id]['status'] ?? null) === \App\Support\ContentForecast::STATUS_CRITICAL ? 4 : 0)
            + (($runway[$c->id]['status'] ?? null) === \App\Support\ContentForecast::STATUS_WARNING ? 2 : 0)
            + (($owed[$c->id]['overdue'] ?? 0) ? 2 : 0)
            + ($c->is_active && ! $c->teamMembers->contains(fn ($u) => (bool) $u->pivot->is_account_manager) ? 2 : 0)
            + ($setup[$c->id]['missing'] ?? 0 ? 1 : 0);
        if ($sort === 'urgent') {
            $all = $all->sortBy([fn ($a, $b) => $urgency($b) <=> $urgency($a), fn ($a, $b) => strcasecmp($a->name, $b->name)])->values();
        }

        $page = max(1, (int) $request->query('page', 1));
        $clients = new \Illuminate\Pagination\LengthAwarePaginator($all->forPage($page, 50)->values(), $all->count(), 50, $page,
            ['path' => $request->url(), 'query' => $request->query()]);

        // Across the whole active book, not just this page.
        $attention = [
            'setupLate' => \App\Models\Todo::query()->where('kind', \App\Models\Todo::KIND_SETUP)->open()->whereDate('due_on', '<', today())->count(),
            'runningOut' => $runway->filter(fn ($f) => $f['client']->is_active && $f['status'] === \App\Support\ContentForecast::STATUS_CRITICAL)->count(),
            'owed' => $money ? (float) \App\Models\Invoice::query()->unpaid()->with('payments')->get()->sum(fn ($i) => $i->balanceDue()) : null,
            'owedClients' => $money ? \App\Models\Invoice::query()->unpaid()->distinct()->count('client_id') : null,
        ];

        return view('clients.index', [
            'clients' => $clients,
            'setup' => $setup,
            'runway' => $runway,
            'owed' => $owed,
            'money' => $money,
            'attention' => $attention,
            'sort' => $sort,
            'q' => $q,
            'dmCount' => Client::active()->where('is_dm', true)->count(),
            'unassignedCount' => $noManager(Client::active())->count(),
            'status' => $status,
            'activeCount' => Client::active()->count(),
            'inactiveCount' => Client::inactive()->count(),
        ]);
    }

    public function create(): View
    {
        return view('clients.create', ['industries' => TaxonomyTerm::options(TaxonomyTerm::TYPE_INDUSTRY)]);
    }

    public function store(ClientRequest $request): RedirectResponse
    {
        $client = Client::create($this->withoutLogoFields($request));
        $this->applyLogo($request, $client);

        return redirect()->route('clients.index')->with('status', 'Client created.');
    }

    /**
     * Create a client from the invoice form's modal. Answers with JSON
     * instead of a redirect so the half-filled invoice behind the modal
     * survives - sending the user off to the clients page loses the draft.
     */
    public function quickStore(ClientRequest $request): JsonResponse
    {
        $client = Client::create($this->withoutLogoFields($request));

        return response()->json($this->quickPayload($client), 201);
    }

    public function quickUpdate(ClientRequest $request, Client $client): JsonResponse
    {
        $client->update($this->withoutLogoFields($request));

        return response()->json($this->quickPayload($client));
    }

    /**
     * @return array<string, mixed>
     */
    private function quickPayload(Client $client): array
    {
        return $client->only(['id', 'name', 'address', 'email', 'phone', 'notion_venture']);
    }

    public function show(Request $request, Client $client): View
    {
        /*
         * What the client told us about their brand. Loaded, never created --
         * a staff member opening this record must not start a brief on the
         * client's behalf, or "not started" stops meaning anything.
         */
        $client->load('brief.answers');

        /*
         * The money block is for admins and the accountant only, even though the screen is not any
         * more. Someone given the Clients module to keep records and logins
         * tidy has not thereby been handed what every client has paid and
         * owes. Withheld here rather than hidden in the view, so the rows are
         * never loaded for a request that may not see them.
         */
        $invoices = $request->user()->canSeeMoney()
            ? $client->invoices()->with('payments')->latest('invoice_date')->get()
            : collect();

        $timesheet = TimesheetStats::forClient($client);
        $ventureLabel = TimesheetVenture::canonicalForClient($client);

        // The login, if one has been issued. Null is the normal case and the
        // panel offers to create one.
        $login = $client->login()->first();

        /*
         * Loaded only for somebody allowed to see them. Not a display concern:
         * an @can in the view would still have pulled the ciphertext into
         * memory for a request that had no business holding it.
         */
        $credentials = $request->user()->can('clients.credentials')
            ? $client->credentials()->with(['views.user' => fn ($q) => $q->select('id', 'name')])->get()
            : collect();

        /*
         * Competitor analysis is its own module. Loaded only when the viewer
         * can see it — same pattern as credentials: an @can in the view must
         * not be what decides whether the rows were queried.
         */
        $competitors = $request->user()->can('competitors.view')
            ? $client->competitorAccounts()->withCount('reels')->get()
            : collect();

        $competitorSettings = $request->user()->can('competitors.view')
            ? CompetitorSetting::current()
            : null;

        /*
         * Who this client's own dashboard shows them as "Your team" -- same
         * manage-only gate as the login panel above, and same reasoning: an
         * @can in the view must not be what decides whether these rows (or
         * the full staff list to pick from) were ever queried.
         */
        $teamMembers = $request->user()->can('clients.manage')
            ? $client->teamMembers()->get()
            : collect();

        $assignableStaff = $request->user()->can('clients.manage')
            ? User::whereIn('role', [User::ROLE_ADMIN, User::ROLE_EMPLOYEE])
                ->whereNotIn('id', $teamMembers->pluck('id'))
                ->orderBy('name')
                ->get()
            : collect();

        // The Overview: reels, this month, the works, shoots and money owed.
        $hub = ClientHub::for($client, $request->user()->canSeeMoney());

        return view('clients.show', compact(
            'client', 'invoices', 'timesheet', 'ventureLabel', 'login', 'credentials',
            'competitors', 'competitorSettings', 'teamMembers', 'assignableStaff', 'hub',
        ));
    }

    public function edit(Client $client): View
    {
        // keep: a sector the studio has since retired stays in this client's
        // own picker, so editing their phone number does not drop it.
        return view('clients.edit', [
            'client' => $client,
            'industries' => TaxonomyTerm::options(TaxonomyTerm::TYPE_INDUSTRY, $client->industry_id),
        ]);
    }

    public function update(ClientRequest $request, Client $client): RedirectResponse
    {
        $client->update($this->withoutLogoFields($request));
        $this->applyLogo($request, $client);

        return redirect()->route('clients.index')->with('status', 'Client updated.');
    }

    /**
     * The name the website shows. Kept out of ClientRequest on purpose: it
     * is a separate small form on the edit page, so changing what the
     * public sees can never touch the billing name, and vice versa.
     */
    public function updateDisplayName(Request $request, Client $client): RedirectResponse
    {
        $data = $request->validate([
            'display_name' => ['nullable', 'string', 'max:120'],
        ]);

        $name = trim((string) ($data['display_name'] ?? ''));
        $client->forceFill(['display_name' => $name === '' || $name === $client->name ? null : $name])->save();

        return redirect()->route('clients.edit', $client)->with('status', 'Website name saved.');
    }

    public function destroy(Client $client): RedirectResponse
    {
        $logo = $client->logo_path;

        try {
            $client->delete();
        } catch (QueryException) {
            return redirect()->route('clients.index')
                ->with('error', 'This client has invoices and cannot be deleted.');
        }

        // Only once the row is actually gone -- a client that could not be
        // deleted must keep its logo.
        PublicUpload::delete($logo);

        return redirect()->route('clients.index')->with('status', 'Client deleted.');
    }

    /**
     * The validated fields minus the two the logo owns, so neither the
     * UploadedFile nor the remove checkbox reaches a mass assignment.
     *
     * @return array<string, mixed>
     */
    private function withoutLogoFields(ClientRequest $request): array
    {
        return collect($request->validated())->except(['logo', 'remove_logo'])->all();
    }

    /**
     * Store, replace or clear the client's logo. The previous file is removed
     * only after the new path is saved, so a failed write never leaves the row
     * pointing at a file that is gone.
     */
    private function applyLogo(ClientRequest $request, Client $client): void
    {
        if ($request->boolean('remove_logo') && $client->logo_path) {
            $previous = $client->logo_path;
            $client->update(['logo_path' => null]);
            PublicUpload::delete($previous);

            return;
        }

        if ($request->hasFile('logo')) {
            $previous = $client->logo_path;
            $client->update(['logo_path' => PublicUpload::store($request->file('logo'), 'clients')]);
            PublicUpload::delete($previous);
        }
    }
}
