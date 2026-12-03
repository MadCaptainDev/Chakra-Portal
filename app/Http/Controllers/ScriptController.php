<?php

namespace App\Http\Controllers;

use App\Http\Requests\ScriptRequest;
use App\Models\Client;
use App\Models\ContentItem;
use App\Models\Script;
use App\Models\ScriptSection;
use App\Models\TaxonomyTerm;
use App\Models\User;
use App\Services\Notion\NotionScriptImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ScriptController extends Controller
{
    public function index(Request $request): View
    {
        Script::syncPublished();

        $filters = [
            'q' => trim($request->string('q')->toString()),
            'client' => $request->string('client')->toString(),
            'status' => $request->string('status')->toString(),
            'writer' => $request->string('writer')->toString(),
            'mine' => $request->boolean('mine'),
        ];

        $scripts = Script::query()
            ->with(['client', 'writer', 'lastEditedBy', 'platformTerm'])
            ->when($filters['q'] !== '', fn ($query) => $query->where(
                fn ($inner) => $inner
                    ->where('title', 'like', "%{$filters['q']}%")
                    ->orWhere('campaign', 'like', "%{$filters['q']}%")
                    ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$filters['q']}%"))
            ))
            ->when($filters['client'] !== '', fn ($query) => $query->where('client_id', $filters['client']))
            ->when($filters['status'] !== '', fn ($query) => $query->where('status', $filters['status']))
            ->when($filters['writer'] !== '', fn ($query) => $query->where('writer_id', $filters['writer']))
            ->when($filters['mine'], fn ($query) => $query->where('writer_id', $request->user()->id))
            // Soonest deadline first among the dated ones, then most recently
            // touched -- a writer's next job is nearly always at the top.
            ->orderByRaw('due_on IS NULL')
            ->orderBy('due_on')
            ->orderByDesc('updated_at')
            ->paginate(20)
            ->withQueryString();

        /*
         * The counters describe the whole board, not the filtered view. A
         * status tab that renumbered itself as you filtered would be telling
         * you about your own filter rather than about the work.
         */
        $counts = Script::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('scripts.index', [
            'scripts' => $scripts,
            'filters' => $filters,
            'counts' => $counts,
            'statuses' => Script::STATUSES,
            'clients' => Client::orderBy('name')->get(['id', 'name']),
            'writers' => $this->writers(),
            'openTotal' => Script::open()->count(),
            'mineTotal' => Script::forWriter($request->user())->open()->count(),
        ]);
    }

    public function create(Request $request): View
    {
        $attributes = [
            'status' => Script::STATUS_DRAFT,
            'priority' => Script::PRIORITY_NORMAL,
        ];

        // Arriving from a specific reel on the content board (see
        // ContentDashboardController) -- pre-fill what the board already
        // knows so writing a script for a reel doesn't mean re-typing its
        // title and client by hand.
        if ($contentItemId = $request->query('content_item_id')) {
            $item = ContentItem::find($contentItemId);

            if ($item) {
                $attributes['content_item_id'] = $item->id;
                $attributes['title'] = $item->title;
                $attributes['client_id'] = $item->venture
                    ? Client::whereHas('contentAccounts.ventures', fn ($q) => $q->where('venture', $item->venture))->value('id')
                    : null;
            }
        }

        return view('scripts.create', $this->formData(new Script($attributes)));
    }

    public function store(ScriptRequest $request): RedirectResponse
    {
        $script = new Script($request->validated());
        $script->created_by_id = $request->user()->id;
        $script->save();

        /*
         * A script with no blocks is an empty page and a bad first impression,
         * so a new one opens on the three every reel needs. They are ordinary
         * sections -- rename, reorder or delete them like any other.
         *
         * When this script was started from a reel Notion already holds a
         * script for, Body opens on that text rather than empty: retyping
         * something the studio has already written is not writing.
         */
        NotionScriptImporter::seedSections($script, $script->contentItem);

        return redirect()
            ->route('scripts.edit', $script)
            ->with('status', 'Script created. Start writing.');
    }

    /** Tie this script to its row in the Notion Reel Planner, or untie it. */
    public function linkNotionReel(Request $request, Script $script, \App\Services\Videos\VideoLinker $linker): RedirectResponse
    {
        $data = $request->validate(['content_item_id' => ['nullable', 'integer', 'exists:content_items,id']]);
        $item = isset($data['content_item_id']) ? ContentItem::find($data['content_item_id']) : null;
        abort_if($item && Script::whereKeyNot($script->id)->where('content_item_id', $item->id)->exists(), 422, 'Another script is already linked to that reel.');

        $linker->linkByHand($script, $item);

        return back()->with('status', $item ? 'Linked to “'.$item->title.'”.' : 'Notion link removed.');
    }

    public function edit(Request $request, Script $script): View
    {
        abort_unless($script->canBeWrittenBy($request->user()), 403, 'This script is assigned to another writer.');

        // client.brief.answers feeds the brief drawer beside the editor.
        $script->load(['sections', 'client.brief.answers', 'lastEditedBy', 'highlights', 'comments']);

        return view('scripts.edit', $this->formData($script) + [
            'commonHeadings' => ScriptSection::COMMON_HEADINGS,
        ]);
    }

    public function update(ScriptRequest $request, Script $script): RedirectResponse
    {
        abort_unless($script->canBeWrittenBy($request->user()), 403);

        $script->update($request->validated());

        return redirect()
            ->route('scripts.edit', $script)
            ->with('status', 'Details saved.');
    }

    /** The read-only render — what a view-only user gets, and what goes on set. */
    public function show(Script $script): View
    {
        $script->load(['sections', 'client.brief.answers', 'writer', 'editor', 'lastEditedBy', 'platformTerm', 'scriptTypeTerm', 'languageTerm', 'contentStyleTerm', 'contentPurposeTerm', 'comments']);

        return view('scripts.show', ['script' => $script]);
    }

    /** The writer is done: it goes on the approval board for the studio to sign off. */
    public function submit(Request $request, Script $script): RedirectResponse
    {
        abort_unless($script->canBeWrittenBy($request->user()), 403);
        abort_unless($script->canSubmitForApproval(), 422, 'This script is already past writing.');
        abort_if($script->sections()->get()->every->isEmpty(), 422, 'Write something before sending it for approval.');

        $script->submitForApproval();

        return redirect()->route('scripts.edit', $script)
            ->with('status', 'Sent for approval. You will see it move on the board.');
    }

    /** Turn on the script's live link for the shoot (an existing one is kept). */
    public function shareLive(Script $script): RedirectResponse
    {
        $script->shareLink();

        return back()->with('status', 'Live link is on. Anyone with it can read and edit this script.');
    }

    public function unshareLive(Script $script): RedirectResponse
    {
        $script->revokeShareLink();

        return back()->with('status', 'Live link turned off. The old link no longer opens.');
    }

    public function destroy(Script $script): RedirectResponse
    {
        $script->delete();

        return redirect()->route('scripts.index')->with('status', 'Script deleted.');
    }

    /**
     * Puts the script in its client's one-at-a-time approval queue. 404s
     * rather than redirecting with an error for the two ways this can be
     * reached wrong (no client on the script, or the client's portal doesn't
     * have the section) -- both mean the button should never have been on
     * the page, which is also why the view only shows it when
     * canSendToClient() and the section are both true.
     */
    public function sendToClient(Script $script): RedirectResponse
    {
        abort_unless($script->canSendToClient(), 404);
        abort_unless($script->client?->portalSectionEnabled('scripts'), 404);

        $script->markSentToClient();

        return redirect()->route('scripts.show', $script)
            ->with('status', 'Sent to '.$script->clientLabel().' for approval.');
    }

    /**
     * Everything both the create and edit forms need.
     *
     * Retired terms are kept in the picker of a script already using one, so
     * opening an old script does not silently drop its type on the next save.
     *
     * @return array<string, mixed>
     */
    private function formData(Script $script): array
    {
        return [
            'script' => $script,
            'clients' => Client::orderBy('name')->get(['id', 'name']),
            'writers' => $this->writers(),
            'statuses' => Script::STATUSES,
            'priorities' => Script::PRIORITIES,
            'platforms' => TaxonomyTerm::options(TaxonomyTerm::TYPE_PLATFORM, $script->platform_id),
            'scriptTypes' => TaxonomyTerm::options(TaxonomyTerm::TYPE_SCRIPT_TYPE, $script->script_type_id),
            'languages' => TaxonomyTerm::options(TaxonomyTerm::TYPE_LANGUAGE, $script->language_id),
            'contentStyles' => TaxonomyTerm::options(TaxonomyTerm::TYPE_CONTENT_STYLE, $script->content_style_id),
            'contentPurposes' => TaxonomyTerm::options(TaxonomyTerm::TYPE_CONTENT_PURPOSE, $script->content_purpose_id),
        ];
    }

    /** Anyone with a login can be named as a writer or an editor. */
    private function writers()
    {
        return User::staff()->orderBy('name')->get(['id', 'name']);
    }
}
