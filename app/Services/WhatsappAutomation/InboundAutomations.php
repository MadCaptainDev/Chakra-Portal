<?php

namespace App\Services\WhatsappAutomation;

use App\Models\Client;
use App\Models\Shoot;
use App\Models\ShootEvent;
use App\Models\User;
use App\Models\WhatsappAutomation;
use App\Models\WhatsappAutomationLog;
use App\Models\WhatsappContact;
use App\Models\WhatsappConversation;
use App\Models\WhatsappFlowSession;
use App\Models\WhatsappWebhookEvent;
use App\Services\Push\PushMessage;
use App\Services\WhatsappSender;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The inbound half of the WhatsApp automations, called by
 * WhatsappWebhookEventObserver for every message somebody sends us.
 *
 * - shootReply(): a client answering a shoot announcement (a tapped button,
 *   or a swipe-reply to it). Goes on the shoot's timeline, the chosen people
 *   are told, and the flow engine never sees it -- a "Reschedule" tap is not
 *   a menu choice.
 * - newContact(): the first message from a number nobody here knows. Logged
 *   with what happened to it, the chosen people are told, optional auto-reply.
 */
final class InboundAutomations
{
    /** Whether this number had never been seen before this message arrived. Call before the conversation is written. */
    public static function isStranger(string $waId): bool
    {
        $waId = WhatsappSender::normalise($waId);

        if (WhatsappConversation::query()->where('wa_id', $waId)->exists()
            || WhatsappContact::query()->where('phone', $waId)->exists()) {
            return false;
        }

        $suffix = substr($waId, -10);
        $matches = fn (?string $phone) => filled($phone) && substr(WhatsappSender::normalise((string) $phone), -10) === $suffix;

        return ! Client::query()->whereNotNull('phone')->pluck('phone')->contains($matches)
            && ! User::query()->whereNotNull('phone')->pluck('phone')->contains($matches);
    }

    public static function shootReply(WhatsappWebhookEvent $event): bool
    {
        $payload = (array) $event->payload;
        $buttonId = Arr::get($payload, 'button.payload') ?? Arr::get($payload, 'interactive.button_reply.id');

        $shootId = null;
        if (is_string($buttonId) && preg_match('/^shoot:(\d+):\d+$/', $buttonId, $m)) {
            $shootId = (int) $m[1];
        } elseif ($context = Arr::get($payload, 'context.id')) {
            $shootId = WhatsappAutomationLog::query()
                ->where('automation', WhatsappAutomation::SHOOT_BOOKED)
                ->where('wamid', $context)
                ->value('shoot_id');
        }

        if (! $shootId) {
            return false;
        }

        // Only the number the announcement went to can answer it.
        $suffix = substr(WhatsappSender::normalise((string) $event->wa_id), -10);
        $announced = WhatsappAutomationLog::query()
            ->where('automation', WhatsappAutomation::SHOOT_BOOKED)
            ->where('shoot_id', $shootId)
            ->whereNotNull('wa_id')
            ->pluck('wa_id')
            ->contains(fn ($wa) => substr((string) $wa, -10) === $suffix);

        $shoot = Shoot::with('client')->find($shootId);

        if (! $announced || ! $shoot) {
            return false;
        }

        try {
            self::recordShootReply($shoot, $event);
        } catch (Throwable $e) {
            Log::error('Shoot reply could not be handled.', ['shoot_id' => $shoot->id, 'error' => $e->getMessage()]);
        }

        return true;
    }

    private static function recordShootReply(Shoot $shoot, WhatsappWebhookEvent $event): void
    {
        $automation = WhatsappAutomation::for(WhatsappAutomation::SHOOT_BOOKED);
        $choice = trim((string) $event->summary) ?: 'a reply';
        $who = $shoot->client?->name ?? ($event->contact_name ?: '+'.$event->wa_id);

        ShootEvent::record($shoot, null, ShootEvent::CLIENT_REPLY, "{$who} replied: {$choice}", ['choice' => $choice, 'wa_id' => $event->wa_id]);

        $when = $shoot->starts_at?->format('D j M, g:i A') ?? '';
        $text = "📣 {$who} replied \"{$choice}\" about the shoot {$shoot->title} ({$when}).\n".route('shoots.show', $shoot);

        $actions = [];
        $result = StaffAlert::send(
            Recipients::for($automation, $shoot),
            $text,
            push: new PushMessage("{$who}: {$choice}", "Reply about {$shoot->title} ({$when})", route('shoots.show', $shoot), 'shoot-reply-'.$shoot->id),
        );
        $actions = $result['actions'];

        if ($automation->reply_enabled && filled($automation->reply)) {
            $values = ShootBookedMessage::values($shoot, $shoot->status) + ['choice' => $choice];
            try {
                WhatsappSender::make()->sendText((string) $event->wa_id, WhatsappAutomation::render((string) $automation->reply, $values));
                $actions[] = "Thank-you sent to {$who}";
            } catch (Throwable $e) {
                $actions[] = 'Thank-you to the client failed: '.mb_substr($e->getMessage(), 0, 160);
            }
        }

        WhatsappAutomationLog::create([
            'automation' => WhatsappAutomation::SHOOT_BOOKED,
            'outcome' => WhatsappAutomationLog::OUTCOME_REPLIED,
            'shoot_id' => $shoot->id,
            'wa_id' => $event->wa_id,
            'contact_name' => $who,
            'inbound' => $choice,
            'actions' => $actions,
            'meta' => ['status' => $shoot->status, 'event_id' => $event->id],
        ]);
    }

    /** After the flow engine has had its turn, so the log can say whether a flow answered. */
    public static function newContact(WhatsappWebhookEvent $event): void
    {
        $automation = WhatsappAutomation::for(WhatsappAutomation::NEW_INBOUND);
        $name = $event->contact_name ?: 'Unknown';
        $text = trim((string) $event->summary) ?: '['.($event->message_type ?? 'message').']';
        $actions = [];
        $ok = 0;
        $failed = 0;

        if (! $automation->enabled) {
            $actions[] = 'Automation switched off: nobody was told and no reply was sent.';
        } else {
            $flow = WhatsappFlowSession::query()
                ->where('wa_id', $event->wa_id)
                ->where('created_at', '>=', now()->subMinutes(2))
                ->with('flow:id,name')
                ->latest('id')
                ->first();

            if ($flow) {
                $actions[] = 'Answered by the flow "'.($flow->flow?->name ?? 'unnamed').'"'.($flow->status === 'failed' ? ' (it failed)' : '');
            }

            $values = ['name' => $name, 'phone' => (string) $event->wa_id, 'text' => $text];

            if ($automation->reply_enabled && filled($automation->reply) && ! $flow) {
                try {
                    WhatsappSender::make()->sendText((string) $event->wa_id, WhatsappAutomation::render((string) $automation->reply, $values));
                    $actions[] = 'Auto-replied';
                    $ok++;
                } catch (Throwable $e) {
                    $actions[] = 'Auto-reply failed: '.mb_substr($e->getMessage(), 0, 160);
                    $failed++;
                }
            } elseif (! $flow) {
                $actions[] = 'No auto-reply (switched off)';
            }

            $conversation = WhatsappConversation::query()->where('wa_id', $event->wa_id)->first();
            $url = $conversation ? route('whatsapp-crm.inbox.show', $conversation) : route('whatsapp-automations.index');

            $result = StaffAlert::send(
                Recipients::for($automation),
                WhatsappAutomation::render($automation->messageText(), $values)."\n".$url,
                push: new PushMessage("New WhatsApp: {$name}", mb_substr($text, 0, 140), $url, 'wa-new-'.$event->wa_id),
            );
            $actions = array_merge($actions, $result['actions']);
            $ok += $result['ok'];
            $failed += $result['failed'];
        }

        WhatsappAutomationLog::create([
            'automation' => WhatsappAutomation::NEW_INBOUND,
            'outcome' => $automation->enabled ? WhatsappAutomationLog::outcomeOf($ok, $failed) : WhatsappAutomationLog::OUTCOME_SKIPPED,
            'wa_id' => $event->wa_id,
            'contact_name' => $event->contact_name,
            'inbound' => $text,
            'actions' => $actions,
            'meta' => ['event_id' => $event->id],
        ]);
    }
}
