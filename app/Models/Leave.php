<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\DateOnly;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Leave extends Model
{
    use DateOnly;

    protected function fromDate(): Attribute
    {
        return self::dateOnly();
    }

    protected function toDate(): Attribute
    {
        return self::dateOnly();
    }

    public const KINDS = [
        'casual' => 'Casual leave',
        'sick' => 'Sick leave',
        'medical' => 'Medical leave',
        'comp_off' => 'Comp off',
        'other' => 'Other',
    ];

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected $fillable = ['user_id', 'kind', 'from_date', 'to_date', 'half_day', 'reason', 'status',
        'decided_by_id', 'decided_at', 'decision_note', 'created_by_id'];

    protected $casts = ['half_day' => 'boolean', 'decided_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }

    public function scopeApproved(Builder $q): Builder
    {
        return $q->where('status', self::APPROVED);
    }

    public function label(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst($this->kind);
    }

    public function days(): int
    {
        return $this->from_date->diffInDays($this->to_date) + 1;
    }
}
