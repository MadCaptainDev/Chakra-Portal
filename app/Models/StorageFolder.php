<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A footage folder on a StorageDevice, matched to a client and month when its path says so. */
class StorageFolder extends Model
{
    protected $fillable = ['storage_device_id', 'path', 'client_id', 'month', 'size_bytes', 'files_count', 'source', 'notes', 'seen_at'];

    protected $casts = ['seen_at' => 'datetime', 'size_bytes' => 'integer'];

    public function device(): BelongsTo
    {
        return $this->belongsTo(StorageDevice::class, 'storage_device_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
