<?php

namespace App\Models;

use App\Support\TimesheetVenture;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Script extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_WRITING = 'writing';

    public const STATUS_INTERNAL_REVIEW = 'internal_review';

    public const STATUS_CHANGES_REQUIRED = 'changes_required';

    public const STATUS_READY = 'ready';

    /** Sitting in this client's one-at-a-time approval queue -- see markSentToClient(). */
    public const STATUS_CLIENT_REVIEW = 'client_review';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_ARCHIVED = 'archived';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_WRITING => 'Writing',
        self::STATUS_INTERNAL_REVIEW => 'Internal Review',
        self::STATUS_CHANGES_REQUIRED => 'Changes Required',
        self::STATUS_READY => 'Ready',
        self::STATUS_CLIENT_REVIEW => 'Client Review',
        self::STATUS_COMPLETED => 'Completed',
        self::STATUS_ARCHIVED => 'Archived',
    ];

    /** Statuses that mean the script is finished with, for the default filter. */
    public const CLOSED_STATUSES = [self::STATUS_COMPLETED, self::STATUS_ARCHIVED];

    public const PRIORITY_LOW = 'low';

    public const PRIORITY_NORMAL = 'normal';

    public const PRIORITY_HIGH = 'high';

    public const PRIORITIES = [
        self::PRIORITY_LOW => 'Low',
        self::PRIORITY_NORMAL => 'Normal',
        self::PRIORITY_HIGH => 'High',
    ];

    /** Master lists this model draws on, mirroring PortfolioItem::TERM_FIELDS. */
    public const TERM_FIELDS = [
        'platform_id' => TaxonomyTerm::TYPE_PLATFORM,
        'script_type_id' => TaxonomyTerm::TYPE_SCRIPT_TYPE,
        'language_id' => TaxonomyTerm::TYPE_LANGUAGE,
        'content_style_id' => TaxonomyTerm::TYPE_CONTENT_STYLE,
        'content_purpose_id' => TaxonomyTerm::TYPE_CONTENT_PURPOSE,
    ];

    /*
     * last_edited_by_id and last_edited_at are absent from $fillable. They are
     * stamped by the save path itself, never accepted from a form -- otherwise
     * a crafted request could claim someone else wrote the last edit.
     */
    protected $fillable = [
        'client_id',
        'content_item_id',
        'title',
        'status',
        'priority',
        'writer_id',
        'editor_id',
        'created_by_id',
        'campaign',
        'platform_id',
        'script_type_id',
        'language_id',
        'content_style_id',
        'content_purpose_id',
        'target_seconds',
        'due_on',
    ];

    protected $casts = [
        'due_on' => 'date',
        'target_seconds' => 'integer',
        'last_edited_at' => 'datetime',
        'sent_to_client_at' => 'datetime',
        'shot_at' => 'datetime',
        'share_issued_at' => 'datetime',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    /** Where a writer can still change the words without asking anyone. */
    public const WRITABLE_STATUSES = [self::STATUS_DRAFT, self::STATUS_WRITING, self::STATUS_CHANGES_REQUIRED];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * The Notion-synced video/reel/post this script was written for --
     * set only by the Google Keep bulk importer (GoogleKeepImport),
     * matched by title. A script created the ordinary way has none.
     */
    public function contentItem(): BelongsTo
    {
        return $this->belongsTo(ContentItem::class);
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'writer_id');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'editor_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function lastEditedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_edited_by_id');
    }

    /*
     * Named platformTerm() rather than platform() for the reason PortfolioItem
     * documents: a same-named column would shadow the relation.
     */
    public function platformTerm(): BelongsTo
    {
        return $this->belongsTo(TaxonomyTerm::class, 'platform_id');
    }

    public function scriptTypeTerm(): BelongsTo
    {
        return $this->belongsTo(TaxonomyTerm::class, 'script_type_id');
    }

    public function languageTerm(): BelongsTo
    {
        return $this->belongsTo(TaxonomyTerm::class, 'language_id');
    }

    public function contentStyleTerm(): BelongsTo
    {
        return $this->belongsTo(TaxonomyTerm::class, 'content_style_id');
    }

    public function contentPurposeTerm(): BelongsTo
    {
        return $this->belongsTo(TaxonomyTerm::class, 'content_purpose_id');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(ScriptSection::class)->orderBy('position')->orderBy('id');
    }

    /** "Check from each other" -- a flat review thread, oldest first. */
    /** Videos shot from this script on set (ShootRunController links them). */
    public function shootVideos(): HasMany
    {
        return $this->hasMany(ShootVideo::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ScriptComment::class)->with('user')->oldest();
    }

    public function highlights(): HasMany
    {
        return $this->hasMany(ScriptHighlight::class)->with('user:id,name')->oldest();
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    /** Anyone who may approve: admins and the scripts "approve" ability. */
    public static function isApprover(User $user): bool
    {
        return $user->isAdmin() || $user->hasPermission('scripts', 'approve');
    }

    /**
     * Writers open and write their own scripts. Approvers and managers can
     * open any; an unassigned script is anyone's to pick up.
     */
    public function canBeWrittenBy(User $user): bool
    {
        return self::isApprover($user)
            || $user->hasPermission('scripts', 'manage')
            || $this->writer_id === null
            || in_array($user->id, [$this->writer_id, $this->editor_id, $this->created_by_id], true);
    }

    /**
     * A script whose reel is Published in the Reel Planner, or that has been
     * shot, was approved by everyone -- it counts as client AND studio
     * approved, and drops off the desk and the approval board. Two bulk
     * UPDATEs, cheap enough to run whenever those screens open (the
     * scheduler cannot be relied on to do it).
     */
    public static function syncPublished(): void
    {
        static::query()
            ->whereNotIn('status', self::CLOSED_STATUSES)
            ->where(fn (Builder $q) => $q->whereNotNull('shot_at')
                ->orWhereHas('contentItem', fn (Builder $c) => $c->where('status', 'Published')))
            ->update(['status' => self::STATUS_COMPLETED]);

        static::query()
            ->where('status', self::STATUS_COMPLETED)
            ->whereNull('approved_at')
            ->update(['approved_at' => \Illuminate\Support\Facades\DB::raw('COALESCE(shot_at, updated_at)')]);
    }

    public function canSubmitForApproval(): bool
    {
        return in_array($this->status, self::WRITABLE_STATUSES, true);
    }

    public function submitForApproval(): void
    {
        $this->forceFill([
            'status' => self::STATUS_INTERNAL_REVIEW,
            'submitted_at' => now(),
            'approved_at' => null,
            'approved_by_id' => null,
        ])->save();
    }

    /** The studio signed it off; next stop is the client. */
    public function approveByStudio(User $by): void
    {
        $this->forceFill([
            'status' => self::STATUS_READY,
            'approved_at' => now(),
            'approved_by_id' => $by->id,
        ])->save();
    }

    /** Back to the writer, with the reason on the script's own thread. */
    public function rejectByStudio(User $by, string $note): void
    {
        $this->forceFill([
            'status' => self::STATUS_CHANGES_REQUIRED,
            'approved_at' => null,
            'approved_by_id' => null,
        ])->save();

        $this->comments()->create(['user_id' => $by->id, 'body' => $note]);
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereNotIn('status', self::CLOSED_STATUSES);
    }

    public function scopeForWriter(Builder $query, User $writer): void
    {
        $query->where('writer_id', $writer->id);
    }

    /**
     * One client's one-at-a-time approval queue, oldest sent first. Shared by
     * the authenticated portal (Client\ScriptApprovalController) and the
     * no-login link (PublicScriptApprovalController) so the two screens
     * cannot disagree about which script is "next".
     */
    public function scopePendingClientReview(Builder $query, int $clientId): void
    {
        $query->where('client_id', $clientId)
            ->where('status', self::STATUS_CLIENT_REVIEW)
            ->orderBy('sent_to_client_at');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst(str_replace('_', ' ', (string) $this->status));
    }

    public function priorityLabel(): string
    {
        return self::PRIORITIES[$this->priority] ?? ucfirst((string) $this->priority);
    }

    /**
     * The client this was written for, as the studio spells it. Falls back to
     * nothing rather than guessing -- an unassigned script is a real state.
     */
    public function clientLabel(): ?string
    {
        return $this->client ? TimesheetVenture::canonicalForClient($this->client) : null;
    }

    /** "30 sec" / "1 min 30 sec", or null when no target was set. */
    public function durationLabel(): ?string
    {
        $seconds = $this->target_seconds;

        if ($seconds === null || $seconds <= 0) {
            return null;
        }

        $minutes = intdiv($seconds, 60);
        $rest = $seconds % 60;

        return trim(($minutes ? $minutes.' min ' : '').($rest ? $rest.' sec' : ''));
    }

    public function isClosed(): bool
    {
        return in_array($this->status, self::CLOSED_STATUSES, true);
    }

    public function isOverdue(): bool
    {
        return $this->due_on !== null && ! $this->isClosed() && $this->due_on->isPast();
    }

    /**
     * Record who last touched the writing. Called from the section save path,
     * which is the only thing that knows an edit happened.
     */
    public function touchEditedBy(User $user): void
    {
        $this->forceFill([
            'last_edited_by_id' => $user->id,
            'last_edited_at' => now(),
            'last_edited_by_guest' => null,
        ])->save();
    }

    /** An edit from the live link (set/{token}), by whatever name they typed. */
    public function touchEditedByGuest(?string $name): void
    {
        $this->forceFill([
            'last_edited_by_id' => null,
            'last_edited_at' => now(),
            'last_edited_by_guest' => filled($name) ? mb_substr(trim($name), 0, 80) : 'Someone on the live link',
        ])->save();
    }

    public function lastEditorName(): ?string
    {
        return $this->lastEditedBy?->name ?? $this->last_edited_by_guest;
    }

    /**
     * The live link for the shoot: anyone holding it reads and edits this
     * one script, no login. An existing link is kept, so a URL already sent
     * to the set keeps working; revokeShareLink() turns it off.
     */
    public function shareLink(): string
    {
        if (! $this->share_token) {
            $this->forceFill(['share_token' => \Illuminate\Support\Str::random(48), 'share_issued_at' => now()])->save();
        }

        return route('scripts.live', $this->share_token);
    }

    public function revokeShareLink(): void
    {
        $this->forceFill(['share_token' => null, 'share_issued_at' => null])->save();
    }

    /**
     * Whether a "Send to client" button has anything to do. Ready is the
     * ordinary path; Changes Required is also allowed because that is where
     * a script lands after the client asks for a rewrite, and the writer
     * needs a way to put the fixed version back in front of them without the
     * studio first bouncing it through Ready again.
     */
    public function canSendToClient(): bool
    {
        return $this->client_id !== null
            && in_array($this->status, [self::STATUS_READY, self::STATUS_CHANGES_REQUIRED], true);
    }

    /**
     * Puts this in the client's one-at-a-time approval queue
     * (Client\ScriptApprovalController::index() reads sent_to_client_at to
     * decide whose turn is next).
     */
    public function markSentToClient(): void
    {
        $this->forceFill([
            'status' => self::STATUS_CLIENT_REVIEW,
            'sent_to_client_at' => now(),
        ])->save();
    }

    /** The client signed off in their own portal -- nothing left but delivery. */
    public function approveByClient(): void
    {
        // The client's yes implies the studio's: it only reached them approved.
        $this->forceFill(['status' => self::STATUS_COMPLETED, 'approved_at' => $this->approved_at ?? now()])->save();
    }

    /**
     * Back to the writer, with the client's own note attached to the same
     * thread the studio's internal comments live on -- one place to read
     * everything anyone has said about this script, not two.
     */
    public function requestChangesByClient(User $client, string $note): void
    {
        $this->forceFill(['status' => self::STATUS_CHANGES_REQUIRED])->save();

        $this->comments()->create([
            'user_id' => $client->id,
            'body' => $note,
        ]);
    }

    /**
     * The script has been shot: it is Completed (not left in Draft or
     * review), with the day it was shot. An archived script stays archived,
     * and a shot day already on record is kept.
     */
    public function markRecorded(?\Illuminate\Support\Carbon $at = null): void
    {
        if ($this->status !== self::STATUS_ARCHIVED) {
            $this->status = self::STATUS_COMPLETED;
            $this->approved_at ??= $at ?? now();
        }
        $this->shot_at ??= $at ?? now();

        if ($this->isDirty()) {
            $this->save();
        }
    }
}