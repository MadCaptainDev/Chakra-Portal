<?php

namespace App\Models;

use App\Models\Concerns\DateOnly;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceLog extends Model
{
    use DateOnly;

    protected function day(): Attribute
    {
        return self::dateOnly();
    }

    protected $fillable = ['user_id', 'day', 'in_at', 'out_at', 'where', 'note', 'marked_by_id'];

    protected $casts = ['in_at' => 'datetime', 'out_at' => 'datetime'];

    public const PLACES = ['office' => 'Office', 'remote' => 'Remote', 'shoot' => 'On a shoot'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
