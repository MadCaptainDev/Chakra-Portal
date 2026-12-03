<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A phrase a reviewer marked in a script, and what they want done about it. */
class ScriptHighlight extends Model
{
    public const SOURCE_STUDIO = 'studio';

    public const SOURCE_CLIENT = 'client';

    protected $fillable = [
        'script_id',
        'script_section_id',
        'quote',
        'note',
        'source',
        'user_id',
        'author_name',
    ];

    protected $casts = [
        'resolved_at' => 'datetime',
    ];

    public function script(): BelongsTo
    {
        return $this->belongsTo(Script::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(ScriptSection::class, 'script_section_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('resolved_at');
    }

    public function authorLabel(): string
    {
        return $this->user?->name ?? $this->author_name ?? ($this->source === self::SOURCE_CLIENT ? 'Client' : 'Studio');
    }

    /** @return array<string, mixed> */
    public function toPayload(): array
    {
        return [
            'id' => $this->id,
            'section_id' => $this->script_section_id,
            'quote' => $this->quote,
            'note' => $this->note,
            'source' => $this->source,
            'author' => $this->authorLabel(),
            'at' => $this->created_at?->diffForHumans(),
            'resolved' => $this->resolved_at !== null,
        ];
    }
}
