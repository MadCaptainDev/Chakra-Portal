<?php

namespace App\Services\WhatsappAutomation;

use App\Models\User;
use App\Models\WhatsappAutomation;
use App\Notifications\WhatsappAutomationAlert;
use App\Services\Push\PushMessage;
use App\Services\WhatsappSender;
use App\Support\WhatsappServiceWindow;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Tell some of the studio's own people something, on WhatsApp and the bell.
 *
 * WhatsApp picks its form per person: inside their 24-hour window the
 * automation's own (editable) text goes as a message; outside it only an
 * approved template can arrive, so the automation's template is sent -- its
 * own, or the generic portal_alert_v1 carrying the text as one line. A
 * template Meta has not approved fails here, and that failure is reported
 * in the returned lines rather than swallowed: "sent" in this app only ever
 * means Meta accepted it.
 *
 * Never throws -- these run as side effects of a crew tap or a webhook.
 */
final class StaffAlert
{
    /**
     * @param  Collection<int, User>  $users
     * @param  array{0: string, 1: list<string>}|null  $template  name + body parameters for outside the window
     * @return array{ok: int, failed: int, actions: list<string>}
     */
    public static function send(Collection $users, string $text, ?array $template = null, ?PushMessage $push = null, ?User $except = null): array
    {
        $result = ['ok' => 0, 'failed' => 0, 'actions' => []];

        if ($except) {
            $users = $users->reject(fn (User $u) => $u->id === $except->id
                || (filled($except->phone) && filled($u->phone)
                    && WhatsappSender::normalise((string) $u->phone) === WhatsappSender::normalise((string) $except->phone)));
        }

        if ($users->isEmpty()) {
            $result['actions'][] = 'Nobody to tell: no recipients are chosen for this automation.';

            return $result;
        }

        if ($push) {
            try {
                Notification::send($users, new WhatsappAutomationAlert($push));
                $result['actions'][] = 'Bell + push: '.$users->pluck('name')->implode(', ');
            } catch (Throwable $e) {
                Log::warning('WhatsApp automation push failed.', ['error' => $e->getMessage()]);
            }
        }

        foreach ($users->filter(fn (User $u) => blank($u->phone)) as $user) {
            $result['actions'][] = "{$user->name}: no phone on file, WhatsApp skipped";
        }

        $template ??= [WhatsappAutomation::TEMPLATE_PORTAL_ALERT, [self::oneLine($text)]];

        foreach (WhatsappSender::onePerPhone($users) as $user) {
            try {
                if (WhatsappServiceWindow::isOpen((string) $user->phone)) {
                    WhatsappSender::make()->sendText((string) $user->phone, $text);
                    $result['actions'][] = "WhatsApp to {$user->name} (message)";
                } else {
                    WhatsappSender::make()->sendTemplate((string) $user->phone, $template[0], bodyParameters: $template[1]);
                    $result['actions'][] = "WhatsApp to {$user->name} (template {$template[0]}, outside 24h window)";
                }
                $result['ok']++;
            } catch (Throwable $e) {
                $result['failed']++;
                $result['actions'][] = "WhatsApp to {$user->name} failed: ".mb_substr($e->getMessage(), 0, 160);
                Log::warning('WhatsApp automation staff send failed.', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            }
        }

        return $result;
    }

    /**
     * A template parameter may not hold newlines, tabs or long runs of
     * spaces -- Meta refuses the whole send for it.
     */
    public static function oneLine(string $text, int $max = 700): string
    {
        $flat = preg_replace('/\s*\R\s*/u', ' · ', trim($text)) ?? $text;
        $flat = preg_replace('/[\t ]{2,}/u', ' ', $flat) ?? $flat;

        return mb_substr($flat, 0, $max);
    }
}
