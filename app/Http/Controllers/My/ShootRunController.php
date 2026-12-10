<?php

namespace App\Http\Controllers\My;

use App\Http\Controllers\Controller;
use App\Models\EquipmentItem;
use App\Models\Script;
use App\Models\Shoot;
use App\Models\ShootKit;
use App\Models\ShootVideo;
use App\Models\Video;
use App\Services\KitCustody;
use App\Services\ShootRun;
use App\Support\KitStillOut;
use App\Support\CrewShootRecord;
use App\Support\KitBundle;
use App\Support\KitSuggestion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

/**
 * The on-location screen: one shoot, one phone, one video at a time.
 *
 * Gated on being crew for this shoot rather than on module:shoots -- four of
 * the studio's six employees hold no module permissions at all, and they are
 * exactly the people who stand behind the camera. Being named on the call
 * sheet is what earns you this screen; an admin gets it too, because they
 * carry everything.
 */
class ShootRunController extends Controller
{
    /**
     * The Shoot Updater's front door: every shoot this person is on that
     * is live, today, or in the next fortnight -- one tap from the sidebar
     * into the runner. Before this the runner was only linked from the
     * producer's shoot page, which most crew cannot open.
     *
     * An admin sees every shoot in that window, crewed or not, because they
     * cover for anybody.
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        $shoots = Shoot::query()
            ->where('status', '!=', Shoot::STATUS_CANCELLED)
            ->when(! $user->isAdmin(), fn ($q) => $q->where(fn ($q) => $q
                ->whereHas('crew', fn ($c) => $c->where('user_id', $user->id))
                ->orWhere('started_by_id', $user->id)))
            ->where(fn ($q) => $q
                ->inProgress()
                ->orWhereBetween('starts_at', [now()->startOfDay(), now()->addDays(14)->endOfDay()]))
            ->with(['client', 'crew.user'])
            ->withCount('videos')
            ->orderBy('starts_at')
            ->get();

        $live = $shoots->filter(fn (Shoot $s) => $s->isInProgress());
        $today = $shoots->reject(fn (Shoot $s) => $s->isInProgress())
            ->filter(fn (Shoot $s) => $s->starts_at->isToday());

        // The one to get ready for: rolling now, else today's, else the next one.
        $next = $live->first()
            ?? $shoots->first(fn (Shoot $s) => ! $s->hasWrapped() && $s->starts_at->gte(today()))
            ?? $shoots->first();
        // Scripts for every shoot on the page, so each says what is ready to shoot.
        $scripts = $shoots->mapWithKeys(fn (Shoot $s) => [$s->id => $this->scripts($s)]);

        return view('my.shoots.index', [
            'next' => $next,
            'scripts' => $scripts,
            'live' => $live,
            'today' => $today,
            'upcoming' => $shoots->reject(fn (Shoot $s) => $live->contains($s) || $today->contains($s)),
            // Their own record; an admin, who sees every shoot above, sees everyone's.
            'past' => CrewShootRecord::shoots($user->isAdmin() ? null : $user),
            'person' => $user->isAdmin() ? null : $user,
            // Kit from a shoot that is over but never checked back in. Stays
            // here, whatever the shoot's date, until it is marked back.
            'kitOut' => KitStillOut::byShoot($user->isAdmin() ? null : $user),
        ]);
    }

    public function show(Shoot $shoot): View
    {
        $this->authoriseCrew($shoot);

        $shoot->load(['client', 'videos.recordedBy', 'videos.script', 'crew.user', 'notionShoot', 'reachedBy', 'departedBy', 'cancelledBy', 'kits.item', 'kits.checkedOutBy', 'crew.nextShoot']);

        $user = request()->user();

        return view('my.shoots.run', [
            'shoot' => $shoot,
            'kit' => $shoot->kits->sortBy(fn (ShootKit $l) => $l->item?->name)->values(),
            // What can still be added to the list, for the crew's own picker.
            'equipment' => $shoot->hasWrapped() || $shoot->isCancelled() ? collect() : EquipmentItem::query()->active()->ordered()
                ->whereNotIn('id', $shoot->kits->pluck('equipment_item_id'))->with(['bundle:id,name', 'category'])->get(),
            'usualKit' => $shoot->hasWrapped() || $shoot->isCancelled() ? collect() : KitSuggestion::forShoot($shoot),
            'myCrew' => $shoot->crew->firstWhere('user_id', $user->id),
            'nextShoot' => $shoot->hasWrapped() ? ShootRun::nextFor($shoot, $user) : null,
            'drives' => (array) config('shoots.drives'),
            // The reels Notion plans for this shoot, to match each filed clip to.
            'reels' => $shoot->hasWrapped() ? ($shoot->notionShoot?->contentItems()->orderBy('title')->get(['id', 'title', 'status']) ?? collect()) : collect(),
            'clipReel' => $shoot->hasWrapped()
                ? Video::query()->whereIn('shoot_video_id', $shoot->videos->pluck('id'))->pluck('content_item_id', 'shoot_video_id')
                : collect(),
            'scripts' => $this->scripts($shoot),
            'liveVersion' => $this->liveVersion($shoot),
            // Named so the screen can say which shoot is in the way, rather
            // than only that something is.
            'blockedBy' => ShootRun::runningFor(request()->user())
                ->where('shoots.id', '!=', $shoot->id)
                ->first(),
        ]);
    }

    /**
     * The shoot screen's live feed, polled every few seconds by each phone
     * on set -- this host cannot hold a websocket open. A cheap version
     * string is compared first; only when something moved (a script edited
     * in the portal or over MCP, a video saved by someone else on the crew,
     * the shoot wrapped) is the full list sent back.
     */
    public function live(Request $request, Shoot $shoot): JsonResponse
    {
        $this->authoriseCrew($shoot);

        $version = $this->liveVersion($shoot);
        if ($request->query('since') === $version) {
            return response()->json(['changed' => false, 'version' => $version]);
        }

        $shoot->load('videos.recordedBy');

        return response()->json([
            'changed' => true,
            'version' => $version,
            'wrapped' => $shoot->hasWrapped(),
            'scripts' => $this->scripts($shoot),
            'videos' => $shoot->videos->map(fn (ShootVideo $v) => [
                'id' => $v->id,
                'name' => $v->name,
                'by' => $v->recordedBy?->name,
                'script_id' => $v->script_id,
            ])->values(),
        ]);
    }

    /** Changes whenever anything the shoot screen shows changes. */
    private function liveVersion(Shoot $shoot): string
    {
        $scripts = $shoot->client_id
            ? Script::query()->where('client_id', $shoot->client_id)
                ->selectRaw('COUNT(*) AS n, MAX(updated_at) AS at')->first()
            : null;
        $sections = $shoot->client_id
            ? DB::table('script_sections')->join('scripts', 'scripts.id', '=', 'script_sections.script_id')
                ->where('scripts.client_id', $shoot->client_id)
                ->selectRaw('COUNT(*) AS n, MAX(script_sections.updated_at) AS at')->first()
            : null;
        // This shoot's videos, and any video shot from this client's scripts
        // (another shoot ticking one off), not every video in the studio.
        $videos = ShootVideo::query()
            ->where(fn ($q) => $q->where('shoot_id', $shoot->id)
                ->when($shoot->client_id, fn ($q) => $q->orWhereIn('script_id', Script::query()->select('id')->where('client_id', $shoot->client_id))))
            ->selectRaw('COUNT(*) AS n, MAX(id) AS last')->first();

        return md5(json_encode([
            $shoot->updated_at?->getTimestamp(),
            $scripts?->n, $scripts?->at, $sections?->n, $sections?->at,
            $videos?->n, $videos?->last,
        ]));
    }

    public function depart(Request $request, Shoot $shoot): RedirectResponse
    {
        $this->authoriseCrew($shoot);

        try {
            ShootRun::depart($shoot, $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back();
    }

    public function reached(Request $request, Shoot $shoot): RedirectResponse
    {
        $this->authoriseCrew($shoot);

        try {
            ShootRun::reached($shoot, $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back();
    }

    public function start(Request $request, Shoot $shoot): RedirectResponse
    {
        $this->authoriseCrew($shoot);

        try {
            ShootRun::start($shoot, $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back();
    }

    /** Shooting together: "Now shooting" this brand. */
    public function focus(Request $request, Shoot $shoot): RedirectResponse
    {
        $this->authoriseCrew($shoot);

        try {
            ShootRun::focus($shoot, $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('my.shoots.run', $shoot);
    }

    public function storeVideo(Request $request, Shoot $shoot): RedirectResponse
    {
        $this->authoriseCrew($shoot);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            // 12 MB: a phone still, not footage. Footage never comes through
            // a form. Required: the still is how the editor finds the take,
            // and a title alone ("Product shot 3") rarely is.
            'photo' => ['required', 'image', 'max:12288'],
            'notes' => ['nullable', 'string', 'max:2000'],
            // Only one of this client's own scripts can be named.
            'script_id' => ['nullable', 'integer', Rule::exists('scripts', 'id')->where('client_id', $shoot->client_id ?? 0)],
            // Section timings from the reader, sent as JSON in one field.
            'section_log' => ['nullable', 'json', 'max:20000'],
        ]);

        $log = $this->sectionLog($data['section_log'] ?? null);

        try {
            ShootRun::recordVideo(
                shoot: $shoot,
                crewMember: $request->user(),
                name: $data['name'],
                photo: $request->file('photo'),
                notes: $data['notes'] ?? null,
                scriptId: isset($data['script_id']) ? (int) $data['script_id'] : null,
                sectionLog: isset($data['script_id']) ? $log : null,
            );
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['name' => $e->getMessage()]);
        }

        return back()->with('status', 'saved');
    }

    /** "Start take" -- see ShootRun::startTake(). */
    public function startTake(Request $request, Shoot $shoot): RedirectResponse
    {
        $this->authoriseCrew($shoot);

        try {
            ShootRun::startTake($shoot);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['take' => $e->getMessage()]);
        }

        return back();
    }

    /**
     * Fix a filed video's title -- a typo on set, or a better name once the
     * take is known. Any of the shoot's crew, during or after the shoot.
     */
    public function renameVideo(Request $request, Shoot $shoot, ShootVideo $video): RedirectResponse
    {
        $this->authoriseCrew($shoot);
        abort_unless($video->shoot_id === $shoot->id, 404);

        $data = $request->validate(['name' => ['required', 'string', 'max:160']]);
        $video->update(['name' => trim($data['name'])]);

        return back()->with('status', 'Video renamed.');
    }

    public function finish(Request $request, Shoot $shoot): RedirectResponse
    {
        $this->authoriseCrew($shoot);

        try {
            ShootRun::finish($shoot, $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('my.shoots.run', $shoot);
    }

    /** Add to the kit list from the runner: the crew know what they are taking. */
    public function addKit(Request $request, Shoot $shoot): RedirectResponse
    {
        $this->authoriseCrew($shoot);
        abort_if($shoot->hasWrapped() || $shoot->isCancelled(), 422, 'This shoot is over.');

        // "Add the usual kit": what this client's last shoots actually took.
        if ($request->boolean('usual')) {
            KitBundle::addTo($shoot, KitSuggestion::forShoot($shoot)
                ->mapWithKeys(fn (array $row) => [$row['item']->id => $row['quantity']])->all());

            return back();
        }

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['integer', Rule::exists('equipment_items', 'id')->where('is_active', true)],
            'qty' => ['nullable', 'array'],
            'qty.*' => ['integer', 'min:1', 'max:99'],
        ]);

        // How many of each the photo grid asked for (1 when not given);
        // lines already on the list keep theirs. Each new item brings its bundle.
        $have = $shoot->kits()->pluck('quantity', 'equipment_item_id');
        KitBundle::addTo($shoot, collect($data['items'])->unique()
            ->mapWithKeys(fn ($id) => [(int) $id => (int) ($have[$id] ?? ($data['qty'][$id] ?? 1))])->all());

        return back();
    }

    /** Take a line off the list -- only while it has not gone out. */
    public function removeKit(Shoot $shoot, ShootKit $kit): RedirectResponse
    {
        $this->authoriseCrew($shoot);
        abort_unless($kit->shoot_id === $shoot->id, 404);

        if ($kit->checked_out_at !== null) {
            return back()->with('error', 'That is already picked up. Untick it before removing it.');
        }

        $kit->delete();

        return back();
    }

    /** Tick or untick one item, or everything at once. */
    public function pickKit(Request $request, Shoot $shoot): RedirectResponse
    {
        $this->authoriseCrew($shoot);

        $data = $request->validate([
            'kit_id' => ['nullable', 'integer'],
            'undo' => ['nullable', 'boolean'],
        ]);

        if (empty($data['kit_id'])) {
            KitCustody::pickUpAll($shoot, $request->user());

            return back();
        }

        $line = $shoot->kits()->findOrFail($data['kit_id']);

        if (! empty($data['undo'])) {
            // Once the crew have left, what went has gone.
            if ($shoot->hasDeparted() || $shoot->hasReached()) {
                return back()->with('error', 'The crew have already left with it.');
            }
            KitCustody::putBack($line);
        } else {
            KitCustody::pickUp($line, $request->user());
        }

        return back();
    }

    /** Bring the kit back: everything in good order, or one line with a problem. */
    public function returnKit(Request $request, Shoot $shoot): RedirectResponse
    {
        // Whoever took the kit out can always bring it back, crew or not.
        if (! $shoot->kits()->where('checked_out_by_id', $request->user()->id)->exists()) {
            $this->authoriseCrew($shoot);
        }

        $data = $request->validate([
            'kit_id' => ['nullable', 'integer'],
            'condition' => ['nullable', Rule::in(array_keys(ShootKit::CONDITIONS))],
            'condition_note' => ['nullable', 'string', 'max:1000'],
        ]);

        if (empty($data['kit_id'])) {
            KitCustody::giveBackAll($shoot, $request->user());

            return back();
        }

        $line = $shoot->kits()->findOrFail($data['kit_id']);
        KitCustody::giveBack(
            $line, $request->user(),
            ($data['condition'] ?? null) === ShootKit::CONDITION_MISSING ? 0 : null,
            $data['condition'] ?? null,
            $data['condition_note'] ?? null,
        );

        return back();
    }

    /** After the wrap: straight on to the next shoot. Lands on its runner. */
    public function next(Request $request, Shoot $shoot): RedirectResponse
    {
        $this->authoriseCrew($shoot);

        try {
            $next = ShootRun::headToNext($shoot, $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('my.shoots.run', $next);
    }

    /** After the wrap: heading back, and then there. */
    public function office(Request $request, Shoot $shoot): RedirectResponse
    {
        $this->authoriseCrew($shoot);

        try {
            $request->boolean('arrived')
                ? ShootRun::backAtOffice($shoot, $request->user())
                : ShootRun::returnToOffice($shoot, $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back();
    }

    /** The footage is on a drive. */
    public function footage(Request $request, Shoot $shoot): RedirectResponse
    {
        $this->authoriseCrew($shoot);

        $data = $request->validate([
            'drive' => ['required', 'string', Rule::in((array) config('shoots.drives'))],
            'url' => ['nullable', 'url', 'max:1000'],
            'videos' => ['nullable', 'array'],
            'videos.*' => ['integer'],
        ]);

        try {
            ShootRun::fileFootage(
                $shoot, $request->user(), $data['drive'], $data['url'] ?? null,
                array_map('intval', $data['videos'] ?? []),
            );
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back();
    }

    /** After the wrap: which planner reel each filed clip is. */
    public function matchVideo(Request $request, Shoot $shoot, ShootVideo $video): RedirectResponse
    {
        $this->authoriseCrew($shoot);

        $data = $request->validate(['content_item_id' => ['nullable', 'integer']]);

        try {
            ShootRun::matchClip($shoot, $video, isset($data['content_item_id']) ? (int) $data['content_item_id'] : null);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back();
    }

    /** Call the shoot off, with the reason. */
    public function cancel(Request $request, Shoot $shoot): RedirectResponse
    {
        $this->authoriseCrew($shoot);

        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            ShootRun::cancel($shoot, $request->user(), $data['reason']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('my.shoots.run', $shoot);
    }

    /**
     * The reader's per-section log, kept to the shape the screens read and
     * nothing else: heading, shot, takes, seconds (a day at most).
     *
     * @return list<array{heading: string, shot: bool, takes: int, seconds: int}>|null
     */
    private function sectionLog(?string $json): ?array
    {
        $rows = $json ? json_decode($json, true) : null;
        if (! is_array($rows)) {
            return null;
        }

        $clean = [];
        foreach (array_slice(array_values($rows), 0, 50) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $clean[] = [
                'heading' => mb_substr(trim((string) ($row['heading'] ?? '')), 0, 255) ?: 'Section',
                'shot' => (bool) ($row['shot'] ?? false),
                'takes' => max(0, min(99, (int) ($row['takes'] ?? 0))),
                'seconds' => max(0, min(86400, (int) ($row['seconds'] ?? 0))),
            ];
        }

        return $clean ?: null;
    }

    /**
     * The client's scripts to read from on set: not shot yet first (on any
     * shoot), the ones the client has signed off before drafts, archived
     * ones never. Each carries its text so the reader opens with no request
     * -- signal on location is the thing that cannot be counted on.
     *
     * @return list<array<string, mixed>>
     */
    private function scripts(Shoot $shoot): array
    {
        if (! $shoot->client_id) {
            return [];
        }

        $shot = ShootVideo::query()->whereNotNull('script_id')
            ->selectRaw('script_id, MAX(shoot_id = ?) AS here', [$shoot->id])
            ->groupBy('script_id')
            ->pluck('here', 'script_id');

        $rank = [Script::STATUS_COMPLETED => 0, Script::STATUS_CLIENT_REVIEW => 1, Script::STATUS_READY => 2];

        return Script::query()
            ->where('client_id', $shoot->client_id)
            ->where('status', '!=', Script::STATUS_ARCHIVED)
            ->with('sections')
            ->get()
            ->sortBy(fn (Script $s) => [($shot->has($s->id) || $s->shot_at) ? 1 : 0, $rank[$s->status] ?? 3, $s->id])
            ->map(fn (Script $s) => [
                'id' => $s->id,
                'title' => $s->title,
                // Changes when the words change, so a phone can tell which script was edited.
                'rev' => self::rev($s),
                'status' => $s->status === Script::STATUS_COMPLETED ? 'Approved' : $s->statusLabel(),
                // A linked video says where; shot_at covers ones shot before videos were linked.
                'shot' => $shot->has($s->id) ? ((int) $shot[$s->id] ? 'here' : 'before') : ($s->shot_at ? 'before' : null),
                'sections' => $this->parts($s),
            ])
            ->filter(fn ($s) => $s['sections'] !== [])
            ->values()
            ->all();
    }

    /**
     * What the crew time on set, one Start/Stop each. A script written in
     * sections keeps them. One written as a single block -- most are, pasted
     * in whole -- is cut at its paragraphs, a short one-line paragraph ("First uh, Sage
     * Green...") staying with the paragraph it introduces, so each part is
     * one thing to say on camera.
     *
     * @return list<array{heading: string, body: string}>
     */
    private function parts(Script $script): array
    {
        $sections = $script->sections->reject->isEmpty()->values();
        // Each part says which section it came from, so a line fixed on set
        // is saved back into that section (parts of one section are joined).
        $part = fn ($sec, string $heading, string $body, bool $first = true) => [
            'heading' => $heading,
            'body' => $body,
            'note' => $first ? $sec->note : null,
            'section_id' => $sec->id,
            'version' => (int) ($sec->version ?: 1),
        ];

        if ($sections->count() !== 1) {
            return $sections->map(fn ($sec) => $part($sec, $sec->heading, $sec->body))->all();
        }

        $only = $sections[0];
        preg_match_all('#<p\b[^>]*>.*?</p>#s', $only->body, $m);
        $paragraphs = array_values(array_filter($m[0], fn ($p) => trim(strip_tags($p)) !== ''));

        // Only cut a body that is nothing but paragraphs: joining the parts
        // back together must give the same words, or an edit on set would
        // drop a list or a heading.
        $lossless = preg_replace('/>\s+</', '><', trim($only->body)) === preg_replace('/>\s+</', '><', implode('', $m[0]));

        if (count($paragraphs) < 2 || ! $lossless) {
            return [$part($only, $only->heading, $only->body)];
        }

        $parts = [];
        $carry = '';
        foreach ($paragraphs as $i => $p) {
            $carry .= $p;
            $words = count(preg_split('/\s+/u', trim(strip_tags($p)), -1, PREG_SPLIT_NO_EMPTY));
            if ($words <= 10 && ! str_contains($p, '<br') && $i < count($paragraphs) - 1) {
                continue;
            }
            $parts[] = $carry;
            $carry = '';
        }

        return array_map(fn ($body, $i) => $part($only, 'Part '.($i + 1).' of '.count($parts), $body, $i === 0), $parts, array_keys($parts));
    }

    /** Changes when the words (or notes) change, so a phone can tell which script was edited. */
    private static function rev(Script $s): string
    {
        return md5($s->title.'|'.$s->sections->map(fn ($sec) => $sec->heading.$sec->body.$sec->note)->implode('|'));
    }

    /**
     * A line fixed in the reader on set. Crew of this shoot only, a script of
     * the shoot's client only, with the editor's version check: a clash is
     * answered with the newer copy, never silently merged.
     */
    public function updateSection(Request $request, Shoot $shoot, Script $script, int $section): JsonResponse
    {
        $this->authoriseCrew($shoot);
        abort_unless($shoot->client_id && $script->client_id === $shoot->client_id, 404);

        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'body' => ['nullable', 'string', 'max:200000'],
        ]);
        $model = $script->sections()->findOrFail($section);

        $affected = \App\Models\ScriptSection::whereKey($model->id)
            ->where('version', $data['version'])
            ->update([
                'body' => \App\Support\Html::sanitise($data['body'] ?? null),
                'version' => DB::raw('version + 1'),
                'updated_at' => now(),
            ]);

        $model->refresh();

        if ($affected === 0) {
            return response()->json(['conflict' => true, 'version' => (int) $model->version, 'body' => $model->body], 409);
        }

        $script->touchEditedBy($request->user());

        return response()->json(['version' => (int) $model->version, 'rev' => self::rev($script->load('sections'))]);
    }

    /**
     * 404 rather than 403 for someone not on this shoot: which shoots exist
     * is not their business either.
     */
    /**
     * The live link for one of this shoot's scripts, so the crew can hand it
     * to the talent or client on set. Crew only, and only a script of the
     * shoot's own client.
     */
    public function shareScript(Shoot $shoot, Script $script): JsonResponse
    {
        $this->authoriseCrew($shoot);
        abort_unless($shoot->client_id && $script->client_id === $shoot->client_id, 404);

        return response()->json(['url' => $script->shareLink()]);
    }

    private function authoriseCrew(Shoot $shoot): void
    {
        $user = request()->user();

        $isCrew = $shoot->crew()->where('user_id', $user->id)->exists()
            || $shoot->started_by_id === $user->id
            || $user->isAdmin();

        abort_unless($isCrew, 404);
    }
}
