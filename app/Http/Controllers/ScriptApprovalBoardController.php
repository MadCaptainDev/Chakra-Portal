<?php

namespace App\Http\Controllers;

use App\Models\Script;
use App\Models\ScriptHighlight;
use App\Notifications\ScriptReviewedByStudio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The studio's sign-off on scripts, before any client sees them.
 *
 * A board of cards, one column per stage. Dragging a card is the decision:
 * into Approved approves it, into Changes needed sends it back (a reason is
 * required), into With client puts it in the client's queue. Any admin or
 * anyone with scripts.approve can decide -- there is no single owner.
 *
 * The full-screen review (review()) is the same decision with the words in
 * front of you: select a phrase to highlight it with a note, then Approve or
 * Reject at the bottom.
 */
class ScriptApprovalBoardController extends Controller
{
    /** Column key => [label, statuses]. Order is the order on screen. */
    public const COLUMNS = [
        'writing' => ['Writing', [Script::STATUS_DRAFT, Script::STATUS_WRITING]],
        'waiting' => ['Waiting for approval', [Script::STATUS_INTERNAL_REVIEW]],
        'changes' => ['Changes needed', [Script::STATUS_CHANGES_REQUIRED]],
        'approved' => ['Approved', [Script::STATUS_READY]],
        'client' => ['With client', [Script::STATUS_CLIENT_REVIEW]],
        'done' => ['Client approved', [Script::STATUS_COMPLETED]],
    ];

    public function index(Request $request): View
    {
        $this->authoriseApprover($request);

        $clientId = $request->integer('client') ?: null;

        $scripts = Script::query()
            ->whereIn('status', collect(self::COLUMNS)->pluck(1)->flatten()->all())
            // Finished work only for a fortnight, or the last column never ends.
            ->where(fn ($q) => $q->where('status', '!=', Script::STATUS_COMPLETED)->orWhere('updated_at', '>=', now()->subDays(14)))
            ->when($clientId, fn ($q) => $q->where('client_id', $clientId))
            ->with(['client:id,name,logo_path', 'writer:id,name'])
            ->withCount(['sections', 'highlights as open_highlights_count' => fn ($q) => $q->open()])
            ->orderByRaw('submitted_at IS NULL')
            ->orderBy('submitted_at')
            ->orderByDesc('updated_at')
            ->get();

        $columns = collect(self::COLUMNS)->map(fn ($column, $key) => [
            'key' => $key,
            'label' => $column[0],
            'cards' => $scripts->whereIn('status', $column[1])->values()->map(fn (Script $s) => $this->card($s)),
        ])->values();

        return view('scripts.approvals.index', [
            'columns' => $columns,
            'clients' => \App\Models\Client::query()->whereIn('id', Script::query()->open()->select('client_id'))->orderBy('name')->get(['id', 'name']),
            'clientId' => $clientId,
        ]);
    }

    /** A card dropped into another column. */
    public function move(Request $request, Script $script): JsonResponse
    {
        $this->authoriseApprover($request);

        $data = $request->validate([
            'to' => ['required', 'in:'.implode(',', array_keys(self::COLUMNS))],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $user = $request->user();

        match ($data['to']) {
            'approved' => $this->approve($script, $user),
            'changes' => $this->reject($script, $user, $data['note'] ?? null),
            'client' => $this->sendToClient($script),
            'waiting' => $script->submitForApproval(),
            'writing' => $script->forceFill(['status' => Script::STATUS_WRITING])->save(),
            'done' => abort(422, 'Only the client can approve it as final.'),
        };

        return response()->json(['card' => $this->card($script->refresh()->loadCount(['sections', 'highlights as open_highlights_count' => fn ($q) => $q->open()])->load('client:id,name,logo_path', 'writer:id,name'))]);
    }

    /** Full screen: read, highlight, decide. */
    public function review(Request $request, Script $script): View
    {
        $this->authoriseApprover($request);

        $script->load(['sections', 'client:id,name,logo_path', 'writer:id,name', 'comments', 'highlights']);

        $next = Script::query()->where('status', Script::STATUS_INTERNAL_REVIEW)
            ->whereKeyNot($script->id)->orderByRaw('submitted_at IS NULL')->orderBy('submitted_at')->value('id');

        return view('scripts.approvals.review', [
            'script' => $script,
            'nextId' => $next,
        ]);
    }

    public function decide(Request $request, Script $script): RedirectResponse
    {
        $this->authoriseApprover($request);

        $data = $request->validate([
            'decision' => ['required', 'in:approve,approve_send,reject'],
            'note' => ['nullable', 'required_if:decision,reject', 'string', 'max:2000'],
            'next' => ['nullable', 'integer'],
        ]);
        $user = $request->user();

        if ($data['decision'] === 'reject') {
            $this->reject($script, $user, $data['note']);
            $message = 'Sent back to '.($script->writer?->name ?? 'the writer').'.';
        } else {
            $this->approve($script, $user);
            $message = 'Approved.';

            if ($data['decision'] === 'approve_send') {
                $this->sendToClient($script->refresh());
                $message = 'Approved and sent to '.$script->clientLabel().'.';
            }
        }

        return ! empty($data['next']) && Script::whereKey($data['next'])->where('status', Script::STATUS_INTERNAL_REVIEW)->exists()
            ? redirect()->route('scripts.review', $data['next'])->with('status', $message)
            : redirect()->route('scripts.approvals')->with('status', $message);
    }

    public function storeHighlight(Request $request, Script $script): JsonResponse
    {
        abort_unless(Script::isApprover($request->user()) || $script->canBeWrittenBy($request->user()), 403);

        $data = $this->validateHighlight($request, $script);

        $highlight = $script->highlights()->create($data + [
            'source' => ScriptHighlight::SOURCE_STUDIO,
            'user_id' => $request->user()->id,
        ]);

        return response()->json($highlight->load('user:id,name')->toPayload(), 201);
    }

    /** The writer fixed it (or the reviewer changed their mind). */
    public function resolveHighlight(Request $request, Script $script, ScriptHighlight $highlight): JsonResponse
    {
        abort_unless($script->canBeWrittenBy($request->user()), 403);
        abort_unless($highlight->script_id === $script->id, 404);

        $highlight->forceFill(['resolved_at' => $highlight->resolved_at ? null : now()])->save();

        return response()->json($highlight->toPayload());
    }

    /** Shared by the studio, client portal and public-link highlight endpoints. */
    public static function validateHighlight(Request $request, Script $script): array
    {
        $data = $request->validate([
            'section_id' => ['required', 'integer'],
            'quote' => ['required', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        abort_unless($script->sections()->whereKey($data['section_id'])->exists(), 422);

        return [
            'script_section_id' => $data['section_id'],
            'quote' => trim($data['quote']),
            'note' => filled($data['note'] ?? null) ? trim($data['note']) : null,
        ];
    }

    private function approve(Script $script, $user): void
    {
        abort_unless(in_array($script->status, [Script::STATUS_INTERNAL_REVIEW, Script::STATUS_CHANGES_REQUIRED, Script::STATUS_DRAFT, Script::STATUS_WRITING], true), 422, 'Only a script that has not gone to the client can be approved here.');

        $script->approveByStudio($user);
        $script->writer?->notify(new ScriptReviewedByStudio($script, approved: true));
    }

    private function reject(Script $script, $user, ?string $note): void
    {
        abort_if(blank($note), 422, 'Say what needs to change.');
        abort_if($script->status === Script::STATUS_COMPLETED, 422, 'The client already approved this one.');

        $script->rejectByStudio($user, trim($note));
        $script->writer?->notify(new ScriptReviewedByStudio($script, approved: false));
    }

    private function sendToClient(Script $script): void
    {
        abort_unless($script->status === Script::STATUS_READY, 422, 'Approve it first, then send it to the client.');
        abort_unless($script->client?->portalSectionEnabled('scripts'), 422, 'This client does not have script approvals turned on.');

        $script->markSentToClient();
    }

    private function authoriseApprover(Request $request): void
    {
        abort_unless(Script::isApprover($request->user()), 403);
    }

    /** @return array<string, mixed> */
    private function card(Script $s): array
    {
        return [
            'id' => $s->id,
            'title' => $s->title,
            'client' => $s->client?->name,
            'logo' => $s->client?->logoUrl(),
            'writer' => $s->writer?->name,
            'sections' => $s->sections_count,
            'highlights' => $s->open_highlights_count,
            'submitted' => $s->submitted_at?->diffForHumans(),
            'due' => $s->due_on?->format('j M'),
            'overdue' => $s->isOverdue(),
            'canSend' => (bool) $s->client?->portalSectionEnabled('scripts'),
            'review' => route('scripts.review', $s),
            'edit' => route('scripts.edit', $s),
        ];
    }
}
