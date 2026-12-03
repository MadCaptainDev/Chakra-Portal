<?php

namespace App\Console\Commands;

use App\Models\WhatsappAutomation;
use App\Services\WhatsappTemplateService;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * One-off setup: submit the two templates the WhatsApp automations fall
 * back to outside the 24-hour window, for Meta's approval.
 *
 * - shoot_booked_v1: the client's shoot announcement, with the three
 *   Confirm / Reschedule / Call me quick replies.
 * - portal_alert_v1: a generic staff alert carrying one line of text, for
 *   automations without a template of their own (late alerts, new contacts).
 *
 * Until Meta approves them, sends outside the window fail and the
 * automation log says so.
 */
class SeedAutomationTemplates extends Command
{
    protected $signature = 'app:seed-automation-templates';

    protected $description = 'Submit the shoot_booked_v1 and portal_alert_v1 WhatsApp templates to Meta for approval';

    public function handle(): int
    {
        $templates = [
            [
                'name' => WhatsappAutomation::TEMPLATE_SHOOT_BOOKED,
                'category' => 'UTILITY',
                'language' => 'en_US',
                'body' => 'Hi {{1}}, your shoot with Chakra Groups is {{2}}. Date and time: {{3}}. Location: {{4}}. Please tap an option below so our team can plan the day for you.',
                'body_example' => ['SVA Silks', 'confirmed', 'Fri 12 Dec 2026, 10:30 AM', 'Anna Nagar, Chennai'],
                'footer' => 'Chakra Groups',
                'buttons' => [
                    ['type' => 'QUICK_REPLY', 'text' => 'Confirm'],
                    ['type' => 'QUICK_REPLY', 'text' => 'Reschedule'],
                    ['type' => 'QUICK_REPLY', 'text' => 'Call me'],
                ],
            ],
            [
                'name' => WhatsappAutomation::TEMPLATE_PORTAL_ALERT,
                'category' => 'UTILITY',
                'language' => 'en_US',
                'body' => 'Chakra portal update for the team: {{1}}. Please open the portal for the full details.',
                'body_example' => ['SVA Silks reels has not started, booked 10:00 AM and now 25 min late'],
                'footer' => 'Chakra Groups',
            ],
        ];

        $failed = false;

        foreach ($templates as $template) {
            try {
                $response = WhatsappTemplateService::make()->create($template);
                $this->info("{$template['name']}: submitted, status ".($response['status'] ?? 'unknown').'.');
            } catch (RuntimeException $e) {
                $this->error("{$template['name']}: Meta rejected the submission: {$e->getMessage()}");
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
