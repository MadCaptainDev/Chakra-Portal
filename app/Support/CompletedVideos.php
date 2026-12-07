<?php

namespace App\Support;

use App\Models\TimesheetEntry;
use App\Models\Todo;
use App\Models\TodoUpdate;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Everything whose editing is completed, with exactly one owner and the day
 * the editing was completed. Notion is not the brain; the portal is:
 *
 * 1. Editing cards (Editor Updates / My Editing, from Oct 2026) are the record.
 *    - Counted once the cut is through: approved / ready, posted or delivered
 *      (or its Chakra Planner item says Video Ready / Scheduled / Published /
 *      Delivered).
 *    - Completed on: the last time the editor moved it to Done (e.g. "Uploaded
 *      v2 for review") before it went through. Not the day it was posted.
 *    - Time on it: the card's Started stretches (credited to whoever started
 *      them) plus timesheet editing entries named after it.
 * 2. Chakra Planner items with no card, only from BEFORE the editing board
 *    started (its first card, 10 Oct 2026): Reel and Post planners, status
 *    Video Ready / Scheduled / Published / Delivered, the Planner's editor,
 *    timesheet hours. After that, a Planner row with no card is a plan or a
 *    second copy of a carded video, not proof of editing.
 *
 * Cancelled is never counted: a cancelled card, or a card whose Planner item
 * is Cancelled and that never went out. (A posted card linked to a Planner
 * row that was later cancelled and re-planned is real, posted work.)
 *
 * Owner = whoever spent the most time on it; with no time recorded, the card's
 * editor (else the Planner's first editor). Everyone else who worked on it is a
 * helper: shown, never counted. The completed day is always moved back to a
 * day the owner actually worked (timesheet entry or "I'm in"), so a Sunday,
 * leave day or holiday never shows finished work.
 *
 * Video (Reel planner, Post items typed Reel, reel cards) is the main count;
 * Picture (Post planner, post cards) is separate. Stories and YouTube are not
 * counted -- a YouTube upload is the same video published again.
 */
class CompletedVideos
{
    public const DONE = ['Video Ready', 'Scheduled', 'Published', 'Delivered'];

    public const PLANNERS = ['reel', 'post'];

    /** Planner editor spellings that are not the person's first name. */
    private const ALIASES = ['nithis' => 'nitis', 'keerthi' => 'keerthivasan'];

    /**
     * @return Collection<int, object{item_id: ?int, card_id: ?int, type: string, title: string, client: ?string, state: string, day: Carbon, owner_id: int, owner_name: ?string, helper_ids: array<int>, helper_names: array<string>, minutes: array<int,int>, source: string}>
     */
    public static function all(): Collection
    {
        return once(fn () => self::build());
    }

    /** Owned by this person (counted) and helped on (shown only), in a date range. */
    public static function forUser(User $user, ?\DateTimeInterface $from = null, ?\DateTimeInterface $to = null): array
    {
        $from = $from ? Carbon::instance($from)->startOfDay() : null;
        $to = $to ? Carbon::instance($to) : null;
        $in = fn ($v) => (! $from || $v->day->gte($from)) && (! $to || $v->day->lte($to));

        return [
            'owned' => self::all()->filter(fn ($v) => $v->owner_id === $user->id && $in($v))->values(),
            'helped' => self::all()->filter(fn ($v) => in_array($user->id, $v->helper_ids, true) && $in($v))->values(),
        ];
    }

    public static function norm(?string $s): string
    {
        $s = mb_strtolower((string) $s);
        $s = preg_replace('/^\s*(edit(ing)?|re-?edit)\s*[—–:-]+\s*/u', '', $s);
        $s = preg_replace('/\((correction|corrections|changes|re-?edit)\)/u', '', $s);

        return preg_replace('/[^\p{L}\p{N}]+/u', '', $s);
    }

    private static function build(): Collection
    {
        $users = User::query()->where('role', '!=', User::ROLE_CLIENT)->get(['id', 'name']);
        $byKey = $users->keyBy(fn ($u) => self::key($u->name));
        $names = $users->pluck('name', 'id');
        $today = today()->endOfDay();

        // Days each person actually worked: any timesheet entry, or an "I'm in" tap.
        $work = [];
        foreach (DB::table('timesheet_entries')->where('status', '!=', TimesheetEntry::STATUS_CANCELLED)->select('user_id', 'worked_on as d')->distinct()->get() as $r) {
            $work[$r->user_id][substr((string) $r->d, 0, 10)] = true;
        }
        foreach (DB::table('attendance_logs')->whereNotNull('in_at')->get(['user_id', 'day']) as $r) {
            $work[$r->user_id][substr((string) $r->day, 0, 10)] = true;
        }
        foreach ($work as $uid => $days) {
            ksort($days);
            $work[$uid] = array_keys($days);
        }
        $snap = function (?int $uid, Carbon $day) use ($work): ?Carbon {
            $key = $day->toDateString();
            $best = null;
            foreach ($work[$uid] ?? [] as $d) {
                if ($d > $key) {
                    break;
                }
                $best = $d;
            }

            return $best ? Carbon::parse($best) : null;
        };

        // Timesheet editing time per title: [norm => [user_id => [minutes, last day]]]
        $sheet = [];
        foreach (TimesheetEntry::query()->where('task_type', TimesheetEntry::TASK_EDITING)
            ->where('status', '!=', TimesheetEntry::STATUS_CANCELLED)->get(['user_id', 'task', 'worked_on', 'minutes']) as $e) {
            $k = self::norm($e->task);
            if (strlen($k) < 4) {
                continue; // "Editing" alone says nothing about which video
            }
            $day = Carbon::parse($e->worked_on)->startOfDay();
            $cur = $sheet[$k][$e->user_id] ?? [0, null];
            $sheet[$k][$e->user_id] = [$cur[0] + (int) $e->minutes, $cur[1] && $cur[1]->gt($day) ? $cur[1] : $day];
        }

        $items = DB::table('content_items')->whereIn('source', self::PLANNERS)->whereNull('notion_missing_since')
            ->get(['id', 'source', 'post_type', 'status', 'title', 'venture', 'editor', 'published_date'])->keyBy('id');
        $linkedElsewhere = DB::table('content_items')->whereNotIn('source', self::PLANNERS)->pluck('id')->flip();
        $clients = DB::table('clients')->pluck('name', 'id');

        $out = collect();
        $claimedItems = [];
        $claimedTitles = [];

        // ── 1. Editing cards ─────────────────────────────────────────────
        $cards = Todo::query()->where('board', Todo::BOARD_EDITING)->whereNull('parent_id')
            ->where('status', '!=', Todo::STATUS_CANCELLED)
            ->where(fn ($q) => $q->whereNull('kind')->orWhereNotIn('kind', ['youtube', 'story']))
            ->with(['updates:id,todo_id,user_id,action,from_status,to_status,created_at'])
            ->get(['id', 'user_id', 'title', 'kind', 'client_id', 'content_item_id', 'status', 'ready_at', 'posted_at', 'venture']);

        foreach ($cards as $c) {
            if ($c->content_item_id && $linkedElsewhere->has($c->content_item_id)) {
                continue; // a Story / YouTube planner row
            }
            $item = $c->content_item_id ? $items->get($c->content_item_id) : null;
            if ($item && in_array($item->status, ['Canceled', 'Cancelled'], true) && ! $c->posted_at) {
                continue; // cancelled in the Planner and never went out
            }
            $through = $c->ready_at ?? $c->posted_at;
            $plannerDone = $item && in_array($item->status, self::DONE, true);
            if ((! $through && ! $plannerDone) || $c->status !== Todo::STATUS_COMPLETED) {
                continue; // still being edited, waiting for review, or sent back
            }
            $cutoff = $through ? Carbon::parse($through) : $today;

            // Started stretches, credited to whoever started them; the last Done before it went through.
            $mins = [];
            $since = null;
            $starter = null;
            $doneAt = null;
            $doneBy = null;
            foreach ($c->updates as $u) {
                if ($u->action !== TodoUpdate::STATUS && $u->action !== TodoUpdate::CREATED) {
                    continue;
                }
                if ($u->to_status === Todo::STATUS_STARTED && $since === null) {
                    [$since, $starter] = [$u->created_at, (int) $u->user_id];
                } elseif ($u->to_status !== Todo::STATUS_STARTED && $since !== null) {
                    $mins[$starter] = ($mins[$starter] ?? 0) + (int) $since->diffInMinutes($u->created_at);
                    $since = null;
                }
                if ($u->to_status === Todo::STATUS_COMPLETED && $u->created_at->lte($cutoff)) {
                    [$doneAt, $doneBy] = [$u->created_at, (int) $u->user_id];
                }
            }

            $norm = self::norm($item->title ?? $c->title);
            foreach ($sheet[$norm] ?? [] as $uid => [$m]) {
                $mins[(int) $uid] = ($mins[(int) $uid] ?? 0) + $m;
            }
            arsort($mins);
            $owner = $mins && reset($mins) > 0 ? (int) array_key_first($mins) : (int) $c->user_id;

            // Completed on: the owner's own last Done, else their last timesheet day on it, else the card's Done / ready day.
            $raw = match (true) {
                $doneAt !== null && $doneBy === $owner => Carbon::parse($doneAt),
                isset($sheet[$norm][$owner]) && $sheet[$norm][$owner][1]->lte($cutoff) => $sheet[$norm][$owner][1],
                $doneAt !== null => Carbon::parse($doneAt),
                default => $cutoff,
            };
            if ($raw->gt($today)) {
                continue;
            }
            $day = $snap($owner, $raw);
            if (! $day) {
                continue;
            }

            $helpers = collect(array_keys($mins))->push((int) $c->user_id)->map(fn ($id) => (int) $id)
                ->unique()->reject(fn ($id) => $id === $owner)->values()->all();
            $itemState = $item->status ?? null;

            $out->push(self::row(
                itemId: $item?->id, cardId: $c->id,
                type: $item ? (($item->source === 'reel' || $item->post_type === 'Reel') ? 'video' : 'picture') : ($c->kind === 'post' ? 'picture' : 'video'),
                title: $c->title ?: ($item->title ?? 'Untitled'),
                client: $clients[$c->client_id] ?? ($item->venture ?? $c->venture),
                state: match (true) {
                    $c->posted_at !== null => $c->kind === Todo::KIND_DELIVERED ? 'delivered' : 'posted',
                    $itemState === 'Published' => 'posted',
                    $itemState === 'Delivered' => 'delivered',
                    default => 'ready',
                },
                day: $day, owner: $owner, helpers: $helpers, minutes: $mins, names: $names, source: 'card',
            ));
            if ($item) {
                $claimedItems[$item->id] = true;
            }
            $claimedTitles[$norm.'|'.mb_strtolower((string) ($item->venture ?? $c->venture))] = true;
        }

        // ── 2. Planner items with no card ────────────────────────────────
        $reelTitles = [];
        foreach ($items as $i) {
            if ($i->source === 'reel') {
                $reelTitles[self::norm($i->title).'|'.mb_strtolower((string) $i->venture)] = true;
            }
        }
        $cardItems = $cards->pluck('content_item_id')->filter()->flip();
        // Cancelled cards still own their Planner item: it must not come back below.
        foreach (DB::table('todos')->where('board', Todo::BOARD_EDITING)->whereNotNull('content_item_id')->pluck('content_item_id') as $id) {
            $cardItems[$id] = true;
        }
        $boardStart = DB::table('todos')->where('board', Todo::BOARD_EDITING)->min('created_at');
        $boardStart = $boardStart ? Carbon::parse($boardStart)->startOfDay() : null;
        foreach ($items as $i) {
            if (! in_array($i->status, self::DONE, true) || isset($claimedItems[$i->id]) || $cardItems->has($i->id)) {
                continue; // a card owns it (counted above, or not through yet)
            }
            $norm = self::norm($i->title);
            $tk = $norm.'|'.mb_strtolower((string) $i->venture);
            if ($norm !== '' && isset($claimedTitles[$tk])) {
                continue; // an unlinked card already counted it
            }
            if ($i->source === 'post' && $norm !== '' && isset($reelTitles[$tk])) {
                continue; // the same video copied into the Post planner
            }

            $logged = $sheet[$norm] ?? [];
            $plannerIds = collect(explode(',', (string) $i->editor))
                ->map(fn ($n) => $byKey->get(self::key($n))?->id)->filter()->unique()->values();
            $mins = array_map(fn ($x) => $x[0], $logged);
            arsort($mins);
            $owner = $mins ? (int) array_key_first($mins) : $plannerIds->first();
            if (! $owner) {
                continue;
            }
            $raw = match (true) {
                isset($logged[$owner]) => $logged[$owner][1],
                $i->published_date !== null => Carbon::parse($i->published_date),
                default => null,
            };
            if (! $raw || $raw->gt($today) || ($boardStart && $raw->gte($boardStart))) {
                continue; // from the board's start, cards are the record
            }
            $day = $snap((int) $owner, $raw);
            if (! $day) {
                continue;
            }
            $helpers = collect(array_keys($mins))->concat($plannerIds)->map(fn ($id) => (int) $id)
                ->unique()->reject(fn ($id) => $id === (int) $owner)->values()->all();

            $out->push(self::row(
                itemId: $i->id, cardId: null,
                type: ($i->source === 'reel' || $i->post_type === 'Reel') ? 'video' : 'picture',
                title: trim((string) $i->title) ?: 'Untitled', client: $i->venture ?: null,
                state: $i->status === 'Published' ? 'posted' : ($i->status === 'Delivered' ? 'delivered' : 'ready'),
                day: $day, owner: (int) $owner, helpers: $helpers, minutes: $mins, names: $names, source: 'planner',
            ));
        }

        return self::merge($out->sortBy(fn ($v) => $v->day->timestamp)->values(), $snap, $names);
    }

    /**
     * One video, one entry. The same title within three weeks is the same
     * video -- two cards for one Planner item, a card plus a second Planner row,
     * two Planner rows. They merge: time added up, owner re-decided, a card
     * kept over a Planner row. The same title a month apart is new work.
     */
    private static function merge(Collection $rows, \Closure $snap, Collection $names): Collection
    {
        $kept = [];
        $last = []; // norm => index in $kept of the latest entry for that title
        foreach ($rows as $v) {
            $n = self::norm($v->title);
            $i = $last[$n] ?? null;
            if ($n === '' || $i === null || abs($v->day->diffInDays($kept[$i]->day)) > 21) {
                $kept[] = $v;
                $last[$n] = array_key_last($kept);
                continue;
            }
            $a = $kept[$i];
            $base = ($a->source === 'card' || $v->source !== 'card') ? $a : $v;
            $other = $base === $a ? $v : $a;
            $mins = $base->minutes;
            foreach ($other->minutes as $uid => $m) {
                $mins[$uid] = max($mins[$uid] ?? 0, $m); // the same timesheet hours can sit on both
            }
            arsort($mins);
            $owner = $mins && reset($mins) > 0 ? (int) array_key_first($mins) : $base->owner_id;
            $day = $owner === $base->owner_id ? $base->day : ($snap($owner, $base->day) ?? $base->day);
            $helpers = collect($base->helper_ids)->concat($other->helper_ids)->push($base->owner_id)->push($other->owner_id)
                ->map(fn ($id) => (int) $id)->unique()->reject(fn ($id) => $id === $owner)->values()->all();
            $kept[$i] = self::row(
                itemId: $base->item_id ?? $other->item_id, cardId: $base->card_id ?? $other->card_id,
                type: $base->type, title: $base->title, client: $base->client ?? $other->client,
                state: in_array('posted', [$base->state, $other->state], true) ? 'posted' : (in_array('delivered', [$base->state, $other->state], true) ? 'delivered' : 'ready'),
                day: $day, owner: $owner, helpers: $helpers, minutes: $mins, names: $names, source: $base->source,
            );
        }

        return collect($kept)->sortBy(fn ($v) => $v->day->timestamp)->values();
    }

    private static function row(?int $itemId, ?int $cardId, string $type, string $title, ?string $client, string $state, Carbon $day, int $owner, array $helpers, array $minutes, Collection $names, string $source): object
    {
        return (object) [
            'item_id' => $itemId,
            'card_id' => $cardId,
            'type' => $type,
            'title' => $title,
            'client' => $client ?: null,
            'state' => $state,
            'day' => $day->copy()->startOfDay(),
            'owner_id' => $owner,
            'owner_name' => $names[$owner] ?? null,
            'helper_ids' => $helpers,
            'helper_names' => collect($helpers)->map(fn ($id) => $names[$id] ?? null)->filter()->values()->all(),
            'minutes' => $minutes,
            'source' => $source,
        ];
    }

    private static function key(string $name): string
    {
        $k = mb_strtolower(explode(' ', trim($name))[0]);

        return self::ALIASES[$k] ?? $k;
    }
}
