<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * One free reel audit from the public site (App\Services\Audit\InstagramAuditor).
 * The token is the report's address: anyone holding the link can read it,
 * which is the point -- it is what the visitor shares and comes back to.
 */
class InstagramAudit extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_RUNNING = 'running';

    public const STATUS_DONE = 'done';

    public const STATUS_FAILED = 'failed';

    /** A run that has said nothing for this long died with its PHP process. */
    public const STUCK_AFTER_MINUTES = 8;

    /** The same handle within this window is answered from the last report. */
    public const REUSE_HOURS = 72;

    protected $fillable = ['username', 'name', 'phone', 'business_type', 'enquiry_id', 'ip_address'];

    protected $casts = [
        'profile' => 'array',
        'posts' => 'array',
        'stats' => 'array',
        'report' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $audit) {
            $audit->token ??= Str::random(32);
        });
    }

    public function getRouteKeyName(): string
    {
        return 'token';
    }

    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::STATUS_DONE, self::STATUS_FAILED], true);
    }

    /** The report is up and Gemini is still writing the reel ideas (until it finishes, or gives up). */
    public function aiPending(): bool
    {
        return $this->status === self::STATUS_DONE
            && ($this->report['ai_pending'] ?? false)
            && $this->finished_at?->gt(now()->subMinutes(self::STUCK_AFTER_MINUTES));
    }

    /** Still queued or running, but too long ago for any process to be on it. */
    public function isStuck(): bool
    {
        return ! $this->isFinished()
            && ($this->started_at ?? $this->created_at)?->lt(now()->subMinutes(self::STUCK_AFTER_MINUTES));
    }

    /**
     * "chakra_productions" from "@chakra_productions", an instagram.com link,
     * or the bare handle. Null for anything that cannot be an Instagram username.
     */
    public static function handleFrom(?string $input): ?string
    {
        $input = trim((string) $input);
        if (preg_match('#instagram\.com/([A-Za-z0-9._]{1,30})#i', $input, $m)) {
            $input = $m[1];
        }
        $input = ltrim($input, '@ ');

        return preg_match('/^[A-Za-z0-9._]{1,30}$/', $input) && ! in_array(strtolower($input), ['p', 'reel', 'reels', 'stories', 'explore'], true)
            ? strtolower($input)
            : null;
    }
}
