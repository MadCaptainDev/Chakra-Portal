<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Carbon;

/**
 * A plain Y-m-d column read as Carbon. The built-in "date" cast writes
 * "Y-m-d 00:00:00", which then stops matching where('day', 'Y-m-d') on
 * SQLite -- these columns are looked up by day everywhere.
 */
trait DateOnly
{
    protected static function dateOnly(): Attribute
    {
        return Attribute::make(
            get: fn ($v) => $v === null ? null : Carbon::parse($v)->startOfDay(),
            set: fn ($v) => $v === null ? null : Carbon::parse($v)->toDateString(),
        );
    }
}
