<?php

namespace App\Notifications;

use App\Notifications\Channels\FcmChannel;
use App\Services\Push\PushMessage;
use Illuminate\Notifications\Notification;

/** A meeting reminder or change: push, the app inbox and the portal bell. */
class MeetingNotice extends Notification
{
    public function __construct(public string $title, public string $body, public string $url, public string $tag) {}

    public function via(object $notifiable): array
    {
        return [FcmChannel::class];
    }

    public function toFcm(object $notifiable): PushMessage
    {
        return new PushMessage($this->title, $this->body, $this->url, $this->tag);
    }
}
