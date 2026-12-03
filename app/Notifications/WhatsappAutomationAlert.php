<?php

namespace App\Notifications;

use App\Notifications\Channels\FcmChannel;
use App\Services\Push\PushMessage;
use Illuminate\Notifications\Notification;

/** The bell/push half of a WhatsApp automation's staff alert -- see StaffAlert. */
class WhatsappAutomationAlert extends Notification
{
    public function __construct(public PushMessage $message) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return [FcmChannel::class];
    }

    public function toFcm(object $notifiable): PushMessage
    {
        return $this->message;
    }
}
