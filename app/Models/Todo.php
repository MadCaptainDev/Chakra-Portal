<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One piece of work somebody means to do, spanning one day or several.
 *
 * The statuses are plain strings with a label map, the way every other status
 * in this app is done. Every transition is allowed, including going back:
 * people mis-tap, and blocked work unblocks. The history is the safety net, so
 * there is nothing here refusing a move.
 */
class Todo extends Model
{
    public const STATUS_WAITING = 'waiting';

    public const STATUS_STARTED = 'started';

    public const STATUS_BLOCKED = 'blocked';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    /**
     * The keys are chosen to match what x-badge already styles for "completed"
     * and "cancelled", so those two need nothing added to the component.
     *
     * @var array<string, string>
     */
    public const STATUSES = [
        self::STATUS_WAITING => 'Waiting to Start',
        self::STATUS_STARTED => 'Started',
        self::STATUS_BLOCKED => 'Blocked',
        self::STATUS_COMPLETED => 'Completed',
        self::STATUS_CANCELLED => 'Cancelled',
    ];

    /** Still on somebody's plate. */
    public const OPEN_STATUSES = [self::STATUS_WAITING, self::STATUS_STARTED, self::STATUS_BLOCKED];

    /**
     * How a day's list reads top to bottom: what is in flight, then what is
     * stuck and needs somebody, then what has not been picked up, then the
     * settled work. Not the order the statuses are declared in -- that one is
     * the lifecycle, which is the wrong order for a board.
     *
     * @var list<string>
     */
    public const BOARD_ORDER = [
        self::STATUS_STARTED,
        self::STATUS_BLOCKED,
        self::STATUS_WAITING,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    /** Off it, one way or the other. */
    public const FINISHED_STATUSES = [self::STATUS_COMPLETED, self::STATUS_CANCELLED];

    public const REVIEW_APPROVED = 'approved';

    public const REVIEW_REJECTED = 'rejected';

    /**
     * A manager's verdict on finished work. No "pending" value: null is
     * waiting, so an undecided to-do and one nobody has looked at cannot drift
     * apart -- the same reasoning behind timesheet_days storing no pending row.
     *
     * @var array<string, string>
     */
    public const REVIEW_STATES = [
        self::REVIEW_APPROVED => 'Checked',
        self::REVIEW_REJECTED => 'Sent back',
    ];

    /**
     * status and closed_on are missing on purpose. They move together, and only
     * through moveTo(), which also writes the history row that says when -- a
     * form posting a status straight in would leave the record with a hole.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'assigned_by_id',
        'title',
        'venture',
        'notes',
        'starts_on',
        'due_on',
        'parent_id',
        'content_item_id',
        'kind',
        'board',
        'post_url',
    ];

    /**
     * The column carries the same default, but a database default is only
     * applied on the way in -- the instance create() hands back would still
     * have a null status, and the history row written next to it would record
     * the to-do as starting from nowhere.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => self::STATUS_WAITING,
    ];

    protected $casts = [
        'starts_on' => 'date',
        'due_on' => 'date',
        'closed_on' => 'date',
        'reviewed_at' => 'datetime',
        'posted_at' => 'datetime',
        'youtube_posted_at' => 'datetime',
        'youtube_skipped_at' => 'datetime',
        'ready_at' => 'datetime',
        'publish_at' => 'datetime',
        'scheduled_at' => 'datetime',
        'publish_reminded_at' => 'datetime',
        'notes_seen_at' => 'datetime',
    ];

    /** Who confirmed reading the notes on this video (see VideoNotes::seen). */
    public function notesSeenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'notes_seen_by_id');
    }

    /** Whose job it is. The board is grouped by this. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Who asked for it. Null once that account has been deleted. */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_id');
    }

    /** Which manager checked the finished work. */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }

    /** Oldest first, because the timeline is read top to bottom. */
    public function updates(): HasMany
    {
        return $this->hasMany(TodoUpdate::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * Where a reviewed video went -- see the My Editing screen. Posted as one
     * as a Reel, Post, Story or YouTube video, or Delivered: handed to the
     * client, not posted by us.
     */
    public const KINDS = ['reel' => 'Reel', 'post' => 'Post', 'story' => 'Story', 'youtube' => 'YouTube', 'delivered' => 'Delivered'];

    public const POST_KINDS = ['reel', 'post', 'story', 'youtube'];

    public const KIND_DELIVERED = 'delivered';

    /** Mandatory setup for a DM client (Google Business Profile, Meta ad account, ...). */
    public const KIND_SETUP = 'setup';

    /*
     * Which screen a row belongs to. To-dos (My To-dos, the tracker) and
     * editing videos (My Editing, Editor Updates, reviews) share this table;
     * this column is what keeps each off the other's board.
     */
    public const BOARD_TODO = 'todo';

    public const BOARD_EDITING = 'editing';

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function setupItem(): BelongsTo
    {
        return $this->belongsTo(SetupItem::class);
    }

    /** The video a correction belongs to. */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** Corrections to this video, oldest first. */
    /** Who marked the reel's YouTube Short posted. */
    public function youtubeSkippedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'youtube_skipped_by_id');
    }

    public function youtubePostedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'youtube_posted_by_id');
    }

    /** The newest review upload (video or picture post) for this card. */
    public function latestReview(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ReviewVideo::class)->latestOfMany('version');
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('id');
    }

    public function contentItem(): BelongsTo
    {
        return $this->belongsTo(ContentItem::class);
    }

    /**
     * Chakra Planner shows who is editing a planner item and how far they
     * are (ContentItem::editingTodos). Touching the item when its card moves
     * is what puts that change in the app's ?updated_since= and, through
     * ContentItem's own saved hook, in the live event.
     */
    protected static function booted(): void
    {
        // Videos are made in many places (the editing board, reviews, Editor
        // Updates, the Planner app); plain to-dos in two (My To-dos and the
        // create_todo tool), which say so. So an unmarked row is a video --
        // except client setup, which lives on the To-dos screen. A correction
        // always goes with its video.
        static::creating(function (self $todo) {
            if ($todo->kind === self::KIND_SETUP) {
                $todo->board = self::BOARD_TODO;
            } elseif ($todo->parent_id || isset(self::KINDS[$todo->kind ?? ''])) {
                $todo->board = self::BOARD_EDITING;
            }
            $todo->board ??= self::BOARD_EDITING;
        });

        // A setup To-do finished from the To do list ticks the client's
        // mandatory-setup checklist too. See App\Support\ClientSetup.
        static::saved(function (self $todo) {
            if ($todo->kind === self::KIND_SETUP && $todo->wasChanged('status') && $todo->status === self::STATUS_COMPLETED) {
                \App\Support\ClientSetup::todoFinished($todo);
            }
        });
        static::saved(function (self $todo) {
            if ($todo->content_item_id && $todo->parent_id === null
                && ($todo->wasRecentlyCreated || $todo->wasChanged(['status', 'posted_at', 'ready_at', 'publish_at', 'user_id', 'content_item_id']))) {
                ContentItem::query()->find($todo->content_item_id)?->touch();
            }
        });
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by_id');
    }

    public function isPosted(): bool
    {
        return $this->posted_at !== null;
    }

    /** Approved in review, waiting to be published at publish_at. */
    public function isReady(): bool
    {
        return $this->status === self::STATUS_COMPLETED && $this->ready_at !== null && $this->posted_at === null;
    }

    /** Ready and past its publish time with nothing posted (a scheduled one goes out on its own). */
    public function isLateToPublish(?Carbon $now = null): bool
    {
        return $this->isReady() && ! $this->isScheduled() && $this->publish_at !== null && $this->publish_at->lt($now ?? now());
    }

    public function scheduledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scheduled_by_id');
    }

    /** Ready, and scheduled on Instagram or YouTube for its publishing time. */
    public function isScheduled(): bool
    {
        return $this->isReady() && $this->scheduled_at !== null;
    }

    /** The four stages after Done, as the screens name them. */
    public function stage(): ?string
    {
        return match (true) {
            $this->status !== self::STATUS_COMPLETED => null,
            $this->posted_at !== null => $this->kind === self::KIND_DELIVERED ? 'delivered' : 'posted',
            $this->ready_at !== null => 'ready',
            default => 'review',
        };
    }

    /**
     * Minutes spent in Started, from the status history: every stretch
     * between moving to started and moving away from it, the open one up to
     * now. Needs `updates` loaded to avoid a query each.
     */
    public function workingMinutes(): int
    {
        $total = 0;
        $since = null;
        foreach ($this->updates as $u) {
            if ($u->action !== TodoUpdate::STATUS && $u->action !== TodoUpdate::CREATED) {
                continue;
            }
            $to = $u->to_status;
            if ($to === self::STATUS_STARTED && $since === null) {
                $since = $u->created_at;
            } elseif ($to !== self::STATUS_STARTED && $since !== null) {
                $total += $since->diffInMinutes($u->created_at);
                $since = null;
            }
        }
        if ($since !== null && $this->status === self::STATUS_STARTED) {
            $total += $since->diffInMinutes(now());
        }

        return (int) $total;
    }

    /**
     * What was on the board on one day: it had started by then, and it had not
     * closed before then.
     *
     * Both halves are inequalities against a boundary rather than an equality
     * or a whereBetween, for the reason TimesheetEntry::scopeForMonth spells
     * out: these are DATE columns that the model casts, so Eloquent writes
     * "2026-08-14 00:00:00". MySQL truncates that on the way in; SQLite -- the
     * test database -- keeps the string, and "2026-08-14 00:00:00" sorts AFTER
     * "2026-08-14". A to-do starting today would drop off today's board under
     * the tests while production looked fine. Comparing against the first
     * instant of the next day is correct on both.
     *
     * closed_on >= day rather than = day is what keeps old days honest: work
     * finished on Friday was genuinely open on Monday, and Monday's board has
     * to still show it.
     */
    public function scopeOnDay(Builder $query, Carbon $day): void
    {
        $query->where('starts_on', '<', $day->copy()->addDay()->toDateString())
            ->where(fn (Builder $q) => $q
                ->whereNull('closed_on')
                ->orWhere('closed_on', '>=', $day->toDateString()));
    }

    /** Only editing videos (and their corrections): My Editing, Editor Updates, reviews. */
    public function scopeEditing(Builder $query): void
    {
        $query->where('todos.board', self::BOARD_EDITING);
    }

    /** Only plain to-dos -- no videos, no client-setup items (those render as checklists). */
    public function scopeTodoBoard(Builder $query): void
    {
        $query->where('todos.board', self::BOARD_TODO)
            ->where(fn (Builder $q) => $q->whereNull('kind')->orWhere('kind', '!=', self::KIND_SETUP));
    }

    /** Leaves out mandatory-setup To-dos: they are not videos, so not for the editing and review boards. */
    public function scopeNotSetup(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('kind')->orWhere('kind', '!=', self::KIND_SETUP));
    }

    /**
     * Client setup To-dos for the To-dos screens: every open one (whatever
     * its day -- it stays until done) and the ones finished on $day, with
     * what the checklist cards need.
     *
     * @param  callable(Builder): mixed  $scope  whose
     * @return \Illuminate\Database\Eloquent\Collection<int, self>
     */
    public static function setupChecklist(Carbon $day, callable $scope): \Illuminate\Database\Eloquent\Collection
    {
        $query = self::query()->where('kind', self::KIND_SETUP)->whereNotNull('client_id')
            ->where(fn (Builder $q) => $q->whereIn('status', self::OPEN_STATUSES)
                ->orWhere(fn (Builder $w) => $w->where('status', self::STATUS_COMPLETED)->whereDate('closed_on', $day->toDateString())))
            ->with(['client:id,name,display_name', 'setupItem:id,label,sort_order,needs_link', 'user:id,name']);
        $scope($query);

        return $query->get();
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', self::OPEN_STATUSES);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    /** Written for themselves, rather than handed over by somebody else. */
    public function isSelfAssigned(): bool
    {
        return $this->assigned_by_id === null || $this->assigned_by_id === $this->user_id;
    }

    public function isApproved(): bool
    {
        return $this->review_state === self::REVIEW_APPROVED;
    }

    public function wasSentBack(): bool
    {
        return $this->review_state === self::REVIEW_REJECTED;
    }

    /** Finished, and nobody has looked at it yet. */
    public function awaitsReview(): bool
    {
        return $this->status === self::STATUS_COMPLETED && $this->review_state === null;
    }

    public function reviewLabel(): ?string
    {
        return self::REVIEW_STATES[$this->review_state] ?? null;
    }

    /**
     * May this person act on it?
     *
     * Both ends of the handover: the person who has to do it, and the person
     * who asked for it. Nobody else, admin included -- an admin who wants to
     * close somebody's job can assign one, which leaves a record, rather than
     * quietly editing work that is not theirs.
     */
    public function isWritableBy(User $user): bool
    {
        return $this->user_id === $user->id || $this->assigned_by_id === $user->id;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    /**
     * Where this sits in a day's list. Sorted in PHP rather than with an
     * ORDER BY FIELD(), which MySQL has and SQLite does not -- and a day's list
     * is a handful of rows, not something worth a portability problem over.
     */
    public function boardRank(): int
    {
        $rank = array_search($this->status, self::BOARD_ORDER, true);

        return $rank === false ? count(self::BOARD_ORDER) : $rank;
    }

    /**
     * The status this to-do had on a given day, replayed from its history.
     *
     * The board can be pointed at last Tuesday, and rendering today's status
     * against it would be an audit screen that lies -- "Started" beside a day
     * the thing sat untouched. Reads the loaded relation, so the board pays for
     * the history once and not once per row.
     */
    public function statusOn(Carbon $day): string
    {
        $cutoff = $day->copy()->startOfDay()->addDay();

        $last = $this->updates
            ->filter(fn (TodoUpdate $u) => $u->to_status !== null && $u->created_at->lt($cutoff))
            ->last();

        return $last?->to_status ?? self::STATUS_WAITING;
    }

    /** Past its promised day and still not done, as of the day being read. */
    public function isOverdueOn(Carbon $day): bool
    {
        return $this->isOpen() && $this->due_on->lt($day->copy()->startOfDay());
    }

    /**
     * How many days it is planned to take, counting both ends.
     *
     * Carbon 3's diffInDays returns a signed float, so the cast is not
     * decoration -- without it these leak "3.0" into the markup.
     */
    public function spanDays(): int
    {
        return (int) $this->starts_on->diffInDays($this->due_on) + 1;
    }

    /** Which day of that span the given date is -- "day 2 of 3". */
    public function dayOfSpan(Carbon $day): int
    {
        return max(1, (int) $this->starts_on->diffInDays($day->copy()->startOfDay()) + 1);
    }

    /**
     * Move to a new status, and write down when.
     *
     * closed_on is stamped from today rather than from whatever day the screen
     * is looking at -- finishing something is an act with a time, not an
     * assertion about the past. Reopening clears it, which is right: the work
     * is on somebody's plate again.
     */
    public function moveTo(string $status, ?User $actor = null, ?string $note = null): void
    {
        $from = $this->status;

        $this->forceFill([
            'status' => $status,
            'closed_on' => in_array($status, self::FINISHED_STATUSES, true) ? today()->toDateString() : null,
            // A verdict was about the work in the state it was checked in. The
            // moment that changes it stops meaning anything, so it goes rather
            // than sitting there describing something that no longer happened.
            'review_state' => null,
            'review_note' => null,
            'reviewed_at' => null,
            'reviewed_by_id' => null,
        ])->save();

        TodoUpdate::record($this, $actor, TodoUpdate::STATUS, [
            'from_status' => $from,
            'to_status' => $status,
            'note' => $note,
        ]);
    }

    /**
     * A manager's verdict on finished work.
     *
     * Marking your own work done is a claim; this is what makes it a fact.
     * Sending something back puts it straight back on the board as started --
     * left sitting in the settled pile with a red flag on it, it is work
     * nobody scrolls far enough to find.
     *
     * Written in one save, and one history row, rather than by calling moveTo
     * first: that would clear the verdict it was in the middle of recording,
     * and leave the timeline reading "Started" before "Sent back".
     */
    public function review(string $state, User $reviewer, ?string $note = null, string $reopenAs = self::STATUS_STARTED): void
    {
        $from = $this->status;
        $sendingBack = $state === self::REVIEW_REJECTED && ! $this->isOpen();

        $attributes = [
            'review_state' => $state,
            'review_note' => $note,
            'reviewed_at' => now(),
            'reviewed_by_id' => $reviewer->id,
        ];

        if ($sendingBack) {
            $attributes['status'] = $reopenAs;
            $attributes['closed_on'] = null;
        }

        $this->forceFill($attributes)->save();

        TodoUpdate::record($this, $reviewer, TodoUpdate::REVIEWED, [
            'from_status' => $sendingBack ? $from : null,
            'to_status' => $sendingBack ? $reopenAs : null,
            'note' => $note,
        ]);
    }

    /**
     * Push the promised day by one. Returns false if there was nothing to push.
     *
     * starts_on never moves. It is what the board is anchored to, so shifting
     * it would retroactively lift the item off the days it was actually worked.
     *
     * The lt(today()) branch is the part that is easy to get wrong: something
     * already two days overdue must land on tomorrow, not on a day that is also
     * in the past, where pressing the button would look like it did nothing.
     *
     * A started to-do stays started -- this changes a date, not a state.
     */
    public function defer(?User $actor = null, ?string $note = null): bool
    {
        if (! $this->isOpen()) {
            return false;
        }

        $from = $this->due_on->copy();
        $to = ($from->lt(today()) ? today() : $from->copy())->addDay();

        $this->forceFill(['due_on' => $to->toDateString()])->save();

        TodoUpdate::record($this, $actor, TodoUpdate::MOVED, [
            'from_on' => $from,
            'to_on' => $to,
            'note' => $note,
        ]);

        return true;
    }
}
