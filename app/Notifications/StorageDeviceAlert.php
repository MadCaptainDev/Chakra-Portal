<?php

namespace App\Notifications;

use App\Models\StorageDevice;
use App\Notifications\Channels\FcmChannel;
use App\Services\Push\PushMessage;
use App\Support\StorageDevices;
use Illuminate\Notifications\Notification;

/** A storage device started failing, showed warning signs, or is nearly full. See StorageDevices::alertIfNeeded. */
class StorageDeviceAlert extends Notification
{
    public function __construct(public StorageDevice $device, public string $problem) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return [FcmChannel::class];
    }

    public function toFcm(object $notifiable): PushMessage
    {
        $d = $this->device;
        $where = $d->last_seen_on ? " (last on {$d->last_seen_on})" : '';

        [$title, $body] = match ($this->problem) {
            'failing' => ["{$d->name} is failing", "Copy its footage to another drive now{$where}. Bad sectors: ".($d->bad_sectors ?? '?').'.'],
            'warning' => ["{$d->name} shows warning signs", 'Health is slipping'.($d->temperature_c >= 60 ? " — running hot at {$d->temperature_c}°C" : '').". Plan to move its footage{$where}."],
            default => ["{$d->name} is nearly full", StorageDevices::bytes($d->free_bytes).' free of '.StorageDevices::bytes($d->capacity_bytes).$where.'.'],
        };

        return new PushMessage($title, $body, route('storage.show', $d), 'storage-'.$d->id);
    }
}
