<?php

namespace App\Notifications;

use App\Models\Script;
use App\Notifications\Channels\FcmChannel;
use App\Services\Push\PushMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Tells the writer the studio approved their script, or sent it back. */
class ScriptReviewedByStudio extends Notification
{
    use Queueable;

    public function __construct(public Script $script, public bool $approved) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return [FcmChannel::class];
    }

    public function toFcm(object $notifiable): PushMessage
    {
        return new PushMessage(
            title: $this->approved ? 'Script approved' : 'Changes needed on your script',
            body: $this->script->title.($this->approved ? ' was approved.' : ' — see the highlights and note.'),
            url: route('scripts.edit', $this->script),
            tag: 'script-reviewed-'.$this->script->id,
        );
    }
}
