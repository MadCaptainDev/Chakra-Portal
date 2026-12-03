<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One run of one WhatsApp automation: what set it off, and a plain list of
 * what it did ("Auto-replied", "Told Sanjai (WhatsApp)", "Client not
 * messaged: no phone on file"). Failures are written as plainly as
 * successes -- this is where "why did nobody hear about it" gets answered.
 */
class WhatsappAutomationLog extends Model
{
    public const OUTCOME_SENT = 'sent';

    public const OUTCOME_PARTIAL = 'partial';

    public const OUTCOME_FAILED = 'failed';

    public const OUTCOME_SKIPPED = 'skipped';

    public const OUTCOME_REPLIED = 'replied';

    public const OUTCOME_TEST = 'test';

    protected $fillable = ['automation', 'outcome', 'shoot_id', 'wa_id', 'contact_name', 'inbound', 'wamid', 'actions', 'meta'];

    protected $casts = [
        'actions' => 'array',
        'meta' => 'array',
    ];

    public function shoot(): BelongsTo
    {
        return $this->belongsTo(Shoot::class);
    }

    public function label(): string
    {
        return WhatsappAutomation::DEFINITIONS[$this->automation]['label'] ?? $this->automation;
    }

    /**
     * "Sent" only meant Meta accepted it. When Meta later says it failed
     * (most often 131047: outside the 24h window), the log says so too.
     */
    public static function applyStatus(?string $wamid, ?string $status, ?string $error = null): void
    {
        if (! $wamid || $status !== 'failed') {
            return;
        }

        foreach (self::where('wamid', $wamid)->get() as $log) {
            $log->forceFill([
                'outcome' => self::OUTCOME_FAILED,
                'actions' => array_merge($log->actions ?? [], ['WhatsApp could not deliver it: '.($error ?: 'no reason given')]),
            ])->save();

            if ($log->shoot) {
                ShootEvent::record($log->shoot, null, ShootEvent::CLIENT_MESSAGED, 'WhatsApp to the client was not delivered: '.($error ?: 'no reason given'), ['outcome' => 'failed']);
            }
        }
    }

    /** Outcome from a list of [ok, line] results: all ok, none ok, or some. */
    public static function outcomeOf(int $ok, int $failed): string
    {
        return match (true) {
            $ok === 0 && $failed === 0 => self::OUTCOME_SKIPPED,
            $failed === 0 => self::OUTCOME_SENT,
            $ok === 0 => self::OUTCOME_FAILED,
            default => self::OUTCOME_PARTIAL,
        };
    }
}
