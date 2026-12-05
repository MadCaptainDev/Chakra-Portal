<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A hard drive, SSD, SD card or NAS the studio keeps footage on. See App\Support\StorageDevices. */
class StorageDevice extends Model
{
    public const KINDS = ['hdd' => 'Hard drive', 'ssd' => 'SSD', 'sd_card' => 'SD / memory card', 'nas' => 'NAS', 'other' => 'Other'];

    public const HEALTH = ['good' => 'Good', 'warning' => 'Warning', 'failing' => 'Failing', 'unknown' => 'Not checked'];

    public const STATUSES = ['active' => 'In use', 'retired' => 'Retired', 'lost' => 'Lost'];

    protected $fillable = [
        'name', 'kind', 'serial', 'model', 'capacity_bytes', 'free_bytes', 'health', 'health_percent',
        'temperature_c', 'power_on_hours', 'bad_sectors', 'status', 'location', 'notes', 'purchased_on',
        'last_seen_at', 'last_seen_on', 'last_seen_by_id', 'last_source',
    ];

    protected $casts = [
        'purchased_on' => 'date',
        'last_seen_at' => 'datetime',
        'alerted_at' => 'datetime',
        'capacity_bytes' => 'integer',
        'free_bytes' => 'integer',
    ];

    public function readings(): HasMany
    {
        return $this->hasMany(StorageReading::class)->orderByDesc('recorded_at');
    }

    public function folders(): HasMany
    {
        return $this->hasMany(StorageFolder::class)->orderBy('path');
    }

    public function lastSeenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_seen_by_id');
    }

    public function usedPercent(): ?int
    {
        if (! $this->capacity_bytes || $this->free_bytes === null) {
            return null;
        }

        return (int) round(($this->capacity_bytes - $this->free_bytes) / $this->capacity_bytes * 100);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst((string) $this->kind);
    }

    public function healthLabel(): string
    {
        return self::HEALTH[$this->health] ?? 'Not checked';
    }
}
