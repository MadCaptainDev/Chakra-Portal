<?php

namespace App\Services\WhatsappAutomation;

use App\Models\Shoot;
use App\Models\ShootEvent;
use App\Models\WhatsappAutomation;
use App\Models\WhatsappAutomationLog;
use App\Services\WhatsappSender;
use App\Support\WhatsappServiceWindow;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * "Your shoot is confirmed: date, time, place, scripts -- Confirm /
 * Reschedule / Call me", to the client, when a shoot is booked as Planned or
 * becomes Confirmed.
 *
 * Inside the client's 24-hour window the card's own text goes with its own
 * buttons. Outside it Meta only delivers an approved template, so
 * shoot_booked_v1 goes instead -- fixed wording, no scripts, the same three
 * buttons. Each button carries "shoot:{id}:{n}" so ShootReply knows which
 * shoot a tap was about.
 *
 * Once per shoot per status; past and cancelled shoots are never announced.
 * Every attempt, sent or not, is a line on the shoot's timeline and a row in
 * the automation log -- including why nothing went.
 */
final class ShootBookedMessage
{
    /** Called from Shoot's model events; defers the send until after the response. */
    public static function queue(Shoot $shoot): void
    {
        if (! in_array($shoot->status, [Shoot::STATUS_PLANNED, Shoot::STATUS_CONFIRMED], true)) {
            return;
        }

        if (! WhatsappAutomation::isOn(WhatsappAutomation::SHOOT_BOOKED)) {
            return;
        }

        $id = $shoot->id;
        $status = $shoot->status;

        \Illuminate\Support\defer(function () use ($id, $status) {
            try {
                if ($shoot = Shoot::find($id)) {
                    self::send($shoot, $status);
                }
            } catch (Throwable $e) {
                Log::error('Shoot booked WhatsApp failed.', ['shoot_id' => $id, 'error' => $e->getMessage()]);
            }
        });
    }

    public static function send(Shoot $shoot, string $status): ?WhatsappAutomationLog
    {
        $automation = WhatsappAutomation::for(WhatsappAutomation::SHOOT_BOOKED);

        if (! $automation->enabled || $shoot->status !== $status) {
            return null;
        }

        if ($shoot->starts_at === null || $shoot->starts_at->isPast()) {
            return null;
        }

        $already = WhatsappAutomationLog::query()
            ->where('automation', WhatsappAutomation::SHOOT_BOOKED)
            ->where('shoot_id', $shoot->id)
            ->where('meta->status', $status)
            ->whereIn('outcome', [WhatsappAutomationLog::OUTCOME_SENT, WhatsappAutomationLog::OUTCOME_REPLIED])
            ->exists();

        if ($already) {
            return null;
        }

        $shoot->loadMissing(['client', 'scripts']);
        $client = $shoot->client;

        if ($client === null || blank($client->phone)) {
            return self::finish($shoot, $status, null, WhatsappAutomationLog::OUTCOME_SKIPPED, null,
                $client === null ? 'Client not messaged: the shoot has no client.' : "Client not messaged: {$client->name} has no phone on file.");
        }

        $values = self::values($shoot, $status);
        $phone = (string) $client->phone;
        $labels = $automation->buttonLabels();

        try {
            if (WhatsappServiceWindow::isOpen($phone)) {
                $body = WhatsappAutomation::render($automation->messageText(), $values);
                $buttons = array_map(fn ($label, $i) => ['id' => "shoot:{$shoot->id}:{$i}", 'title' => $label], $labels, array_keys($labels));
                $sent = WhatsappSender::make()->sendButtons($phone, $body, $buttons);
                $how = 'as a message with buttons ('.implode(' / ', $labels).')';
            } else {
                $sent = WhatsappSender::make()->sendTemplate(
                    $phone,
                    WhatsappAutomation::TEMPLATE_SHOOT_BOOKED,
                    bodyParameters: self::templateParameters($values),
                    quickReplyPayloads: ["shoot:{$shoot->id}:0", "shoot:{$shoot->id}:1", "shoot:{$shoot->id}:2"],
                );
                $how = 'as template '.WhatsappAutomation::TEMPLATE_SHOOT_BOOKED.' (outside their 24h window)';
            }
        } catch (Throwable $e) {
            return self::finish($shoot, $status, $phone, WhatsappAutomationLog::OUTCOME_FAILED, null,
                "WhatsApp to {$client->name} failed: ".mb_substr($e->getMessage(), 0, 200));
        }

        return self::finish($shoot, $status, $phone, WhatsappAutomationLog::OUTCOME_SENT, $sent['wamid'],
            "WhatsApp to {$client->name} {$how}. Accepted by WhatsApp; delivery is confirmed separately.");
    }

    /** @return array<string, string> */
    public static function values(Shoot $shoot, string $status): array
    {
        $scripts = $shoot->relationLoaded('scripts') ? $shoot->scripts : $shoot->scripts()->get();

        return [
            'client' => $shoot->client?->name ?? $shoot->title,
            'status' => $status === Shoot::STATUS_CONFIRMED ? 'confirmed' : 'planned',
            'shoot' => $shoot->title,
            'date' => $shoot->starts_at->format('D j M Y'),
            'time' => $shoot->hasStartTime()
                ? $shoot->starts_at->format('g:i A').($shoot->ends_at ? ' – '.$shoot->ends_at->format('g:i A') : '')
                : 'to be confirmed',
            'location' => $shoot->location ?: 'to be confirmed',
            'scripts' => $scripts->pluck('title')->filter()->implode(', ') ?: 'to be shared',
        ];
    }

    /**
     * shoot_booked_v1's four variables: client, status, date and time, location.
     *
     * @param  array<string, string>  $values
     * @return list<string>
     */
    public static function templateParameters(array $values): array
    {
        return [
            StaffAlert::oneLine($values['client'], 60),
            $values['status'],
            StaffAlert::oneLine($values['date'].', '.$values['time'], 80),
            StaffAlert::oneLine($values['location'], 120),
        ];
    }

    private static function finish(Shoot $shoot, string $status, ?string $phone, string $outcome, ?string $wamid, string $line): WhatsappAutomationLog
    {
        ShootEvent::record($shoot, null, ShootEvent::CLIENT_MESSAGED, $line, ['status' => $status, 'outcome' => $outcome]);

        return WhatsappAutomationLog::create([
            'automation' => WhatsappAutomation::SHOOT_BOOKED,
            'outcome' => $outcome,
            'shoot_id' => $shoot->id,
            'wa_id' => $phone ? WhatsappSender::normalise($phone) : null,
            'contact_name' => $shoot->client?->name,
            'wamid' => $wamid,
            'actions' => [$line],
            'meta' => ['status' => $status],
        ]);
    }
}
