<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A client's answer for one setup item: done or not needed, with a note and link. No row = still to do. */
class ClientSetupCheck extends Model
{
    public const DONE = 'done';

    public const NOT_NEEDED = 'not_needed';

    protected $fillable = ['client_id', 'setup_item_id', 'status', 'note', 'link', 'checked_by_id', 'checked_at'];

    protected $casts = ['checked_at' => 'datetime'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(SetupItem::class, 'setup_item_id');
    }

    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by_id');
    }
}
