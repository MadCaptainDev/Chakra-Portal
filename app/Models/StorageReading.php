<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One health / free-space check-in of a StorageDevice. */
class StorageReading extends Model
{
    protected $fillable = ['storage_device_id', 'recorded_at', 'free_bytes', 'health', 'health_percent', 'temperature_c', 'bad_sectors', 'source', 'raw'];

    protected $casts = ['recorded_at' => 'datetime', 'raw' => 'array', 'free_bytes' => 'integer'];
}
