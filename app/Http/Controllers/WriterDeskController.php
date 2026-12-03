<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientContentTarget;
use App\Models\Script;
use App\Models\TaxonomyTerm;
use App\Services\Notion\NotionScriptImporter;
use App\Support\ClientReels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The script writer's home: pick a client, read what matters about them,
 * watch what worked, write.
 *
 * Deliberately narrow about the client. A writer gets the name, logo, the
 * brief answers that change what they write (BrandBrief::WRITER_KEYS) and the
 * client's reels -- never phone numbers, emails, money or logins.
 *
 * A writer sees their own scripts here; an approver sees everyone's.
 */
class WriterDeskController extends Controller
{
    public function index(Request $request): View
    {
        Script::syncPublished();
        $user = $request->user();
        $everyone = Script::isApprover($user);

        $mine = Script::query()
            ->when(! $everyone, fn ($q) => $q->where('writer_id', $user->id))
            ->open()
            ->with('client:id,name,logo_path')
            ->withCount(['highlights as open_highlights_count' => fn ($q) => $q->open()])
            // What needs the writer's hands first: sent back, then in progress.
            ->orderByRaw('CASE status WHEN ? THEN 0 WHEN ? THEN 1 WHEN ? THEN 1 ELSE 2 END', [Script::STATUS_CHANGES_REQUIRED, Script::STATUS_WRITING, Script::STATUS_DRAFT])
            ->orderByRaw('due_on IS NULL')
            ->orderBy('due_on')
            ->get();

        $counts = $mine->groupBy('client_id')->map->count();

        $clients = Client::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'logo_path'])
            ->sortByDesc(fn (Client $c) => $counts->get($c->id, 0))
            ->values();

        return view('scripts.desk.index', [
            'mine' => $mine,
            'clients' => $clients,
            'counts' => $counts,
            'everyone' => $everyone,
            'tally' => [
                'writing' => $mine->whereIn('status', [Script::STATUS_DRAFT, Script::STATUS_WRITING])->count(),
                'waiting' => $mine->where('status', Script::STATUS_INTERNAL_REVIEW)->count(),
                'changes' => $mine->where('status', Script::STATUS_CHANGES_REQUIRED)->count(),
                'client' => $mine->whereIn('status', [Script::STATUS_READY, Script::STATUS_CLIENT_REVIEW])->count(),
            ],
        ]);
    }

    public function client(Request $request, Client $client): View
    {
        Script::syncPublished();
        $user = $request->user();

        $scripts = Script::query()
            ->where('client_id', $client->id)
            ->when(! Script::isApprover($user), fn ($q) => $q->where('writer_id', $user->id))
            // Client-approved / published work is done; the desk is for what's left.
            ->open()
            ->withCount(['sections', 'highlights as open_highlights_count' => fn ($q) => $q->open()])
            ->latest('updated_at')
            ->limit(40)
            ->get();

        $client->load('brief.answers');

        return view('scripts.desk.client', [
            'client' => $client,
            'scripts' => $scripts,
            'reels' => ClientReels::for($client),
            'contentPlan' => $this->contentPlan($client),
            'canEditContentPlan' => Script::isApprover($user),
        ]);
    }

    /**
     * This month's purposes, each with its target (if one was set) and the
     * actual count of scripts already written this month for that purpose.
     * A purpose with no target row simply shows "no plan" -- the mix is a
     * choice the studio makes per client, not a quota every client gets by
     * default.
     *
     * @return array<int, array{purpose: TaxonomyTerm, target: ?int, actual: int}>
     */
    private function contentPlan(Client $client): array
    {
        $month = now()->startOfMonth();

        $targets = ClientContentTarget::query()
            ->where('client_id', $client->id)
            ->where('month', $month)
            ->pluck('target_count', 'content_purpose_id');

        $actuals = Script::query()
            ->where('client_id', $client->id)
            ->whereNotNull('content_purpose_id')
            ->where('created_at', '>=', $month)
            ->where('created_at', '<', $month->copy()->addMonthNoOverflow())
            ->selectRaw('content_purpose_id, count(*) as total')
            ->groupBy('content_purpose_id')
            ->pluck('total', 'content_purpose_id');

        return TaxonomyTerm::ofType(TaxonomyTerm::TYPE_CONTENT_PURPOSE)
            ->ordered()
            ->get()
            ->map(fn (TaxonomyTerm $purpose) => [
                'purpose' => $purpose,
                'target' => $targets->has($purpose->id) ? (int) $targets->get($purpose->id) : null,
                'actual' => (int) $actuals->get($purpose->id, 0),
            ])
            ->all();
    }

    /**
     * Admins and script approvers set the month's mix; a writer sees it but
     * cannot change what the studio promised the client.
     */
    public function saveContentPlan(Request $request, Client $client): RedirectResponse
    {
        abort_unless(Script::isApprover($request->user()), 403);

        $data = $request->validate([
            'targets' => ['required', 'array'],
            'targets.*' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $month = now()->startOfMonth();

        foreach (TaxonomyTerm::ofType(TaxonomyTerm::TYPE_CONTENT_PURPOSE)->get() as $purpose) {
            $count = $data['targets'][$purpose->id] ?? null;

            if ($count === null || $count === '') {
                ClientContentTarget::where('client_id', $client->id)
                    ->where('month', $month)
                    ->where('content_purpose_id', $purpose->id)
                    ->delete();

                continue;
            }

            ClientContentTarget::updateOrCreate(
                ['client_id' => $client->id, 'month' => $month, 'content_purpose_id' => $purpose->id],
                ['target_count' => (int) $count],
            );
        }

        return redirect()->route('scripts.desk.client', $client)
            ->with('status', 'Content plan saved for '.$month->format('F Y').'.');
    }

    /** Title in, editor out: the fastest way from an idea to the first line. */
    public function store(Request $request, Client $client): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('scripts', 'create') || $request->user()->isAdmin(), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'due_on' => ['nullable', 'date'],
        ]);

        $script = new Script([
            'client_id' => $client->id,
            'title' => $data['title'],
            'due_on' => $data['due_on'] ?? null,
            'status' => Script::STATUS_WRITING,
            'priority' => Script::PRIORITY_NORMAL,
            'writer_id' => $request->user()->id,
        ]);
        $script->created_by_id = $request->user()->id;
        $script->save();

        NotionScriptImporter::seedSections($script, null);

        return redirect()->route('scripts.edit', $script)->with('status', 'Script started. Start writing.');
    }
}
