<?php

namespace App\Models;

use App\Models\Concerns\DateOnly;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeetingSession extends Model
{
    use DateOnly;

    protected function day(): Attribute
    {
        return self::dateOnly();
    }

    protected $fillable = ['meeting_id', 'day', 'note_taker_id', 'started_at', 'started_by_id', 'ended_at', 'ended_by_id',
        'notes', 'notes_by_id', 'notes_at', 'skipped', 'reminded_at'];

    protected $casts = ['started_at' => 'datetime', 'ended_at' => 'datetime', 'notes_at' => 'datetime',
        'reminded_at' => 'datetime', 'skipped' => 'boolean'];

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function noteTaker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'note_taker_id');
    }

    public function notesBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'notes_by_id');
    }

    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by_id');
    }

    public function state(): string
    {
        return match (true) {
            $this->skipped => 'skipped',
            $this->ended_at !== null => 'ended',
            $this->started_at !== null => 'live',
            default => 'planned',
        };
    }

    public function durationMinutes(): ?int
    {
        return $this->started_at && $this->ended_at ? (int) $this->started_at->diffInMinutes($this->ended_at) : null;
    }
}
