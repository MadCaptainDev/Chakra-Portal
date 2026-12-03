<?php

namespace App\Services;

use App\Models\Shoot;
use App\Models\User;
use App\Models\WhatsappAutomation;
use App\Models\WhatsappAutomationLog;
use App\Services\WhatsappAutomation\Recipients;
use App\Services\WhatsappAutomation\StaffAlert;

/**
 * "The crew are on location", on WhatsApp, to the people chosen on the
 * "Crew reached location" card of /whatsapp-automations (admins by
 * default) -- never to the person who tapped, who already knows.
 *
 * Inside someone's 24-hour window the card's own text goes; outside it the
 * approved template Shoot::WHATSAPP_TEMPLATE_REACHED. One bad number or an
 * unapproved template is logged, never thrown -- the crew member's tap must
 * not fail because a producer's number did.
 */
final class ShootReachedAlert
{
    public static function send(Shoot $shoot, User $reachedBy): int
    {
        $automation = WhatsappAutomation::for(WhatsappAutomation::SHOOT_REACHED);

        if (! $automation->enabled) {
            return 0;
        }

        $shoot->loadMissing('client');

        $where = $shoot->location ?: ($shoot->client?->name ?? 'no location set');
        $time = ($shoot->reached_at ?? now())->format('g:i A');

        $text = WhatsappAutomation::render($automation->messageText(), [
            'crew' => $reachedBy->name,
            'shoot' => $shoot->title,
            'client' => $shoot->client?->name ?? '',
            'location' => $where,
            'time' => $time,
        ]);

        $result = StaffAlert::send(
            Recipients::for($automation, $shoot),
            $text,
            [Shoot::WHATSAPP_TEMPLATE_REACHED, [$reachedBy->name, $shoot->title, $where, $time]],
            except: $reachedBy,
        );

        WhatsappAutomationLog::create([
            'automation' => WhatsappAutomation::SHOOT_REACHED,
            'outcome' => WhatsappAutomationLog::outcomeOf($result['ok'], $result['failed']),
            'shoot_id' => $shoot->id,
            'actions' => $result['actions'],
        ]);

        return $result['ok'];
    }
}
