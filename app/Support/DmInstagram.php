<?php

namespace App\Support;

use App\Http\Controllers\InstagramLinkController;
use App\Models\Client;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\WhatsappAutomation;
use App\Models\WhatsappAutomationLog;
use App\Services\Push\PushMessage;
use App\Services\WhatsappAutomation\Recipients;
use App\Services\WhatsappAutomation\StaffAlert;
use Illuminate\Support\Collection;

/**
 * Every DM client must have Instagram connected -- it is how the studio
 * reports on the work. This finds the ones that are not (never connected,
 * disconnected, expired or revoked) and tells the people responsible, with
 * the one-use link they can forward to the client.
 */
class DmInstagram
{
    /** @return Collection<int, array{client: Client, reason: string, link: string}> */
    public static function missing(): Collection
    {
        return ClientSetup::dmClients()
            ->load(['socialAccounts', 'teamMembers'])
            ->map(function (Client $client) {
                $ig = $client->socialAccounts->firstWhere('platform', SocialAccount::PLATFORM_INSTAGRAM);
                if ($ig && ! $ig->needsReconnect()) {
                    return null;
                }

                return [
                    'client' => $client,
                    'reason' => match (true) {
                        ! $ig => 'never connected',
                        $ig->isExpired() => 'expired',
                        default => 'disconnected',
                    },
                    'link' => InstagramLinkController::urlFor($client),
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * Tell each recipient about the clients that are theirs. Returns how many
     * clients were missing; 0 sends nothing.
     */
    public static function alert(): int
    {
        $automation = WhatsappAutomation::for(WhatsappAutomation::DM_INSTAGRAM);
        $missing = self::missing();

        if (! $automation->enabled || $missing->isEmpty()) {
            return $missing->count();
        }

        // Keep the setup checklist's To-dos in step with what we are about to say.
        $missing->each(fn (array $m) => ClientSetup::sync($m['client']));

        /** @var array<int, array{user: User, rows: list<array>}> $byUser */
        $byUser = [];
        foreach ($missing as $m) {
            foreach (Recipients::for($automation, client: $m['client']) as $user) {
                $byUser[$user->id]['user'] = $user;
                $byUser[$user->id]['rows'][] = $m;
            }
        }

        $actions = [];
        $ok = $failed = 0;
        foreach ($byUser as ['user' => $user, 'rows' => $rows]) {
            $list = collect($rows)->map(fn ($m) => '• '.($m['client']->display_name ?: $m['client']->name)." ({$m['reason']}): {$m['link']}")->implode("\n");
            $text = WhatsappAutomation::render($automation->messageText(), ['count' => (string) count($rows), 'list' => $list]);
            $names = collect($rows)->map(fn ($m) => $m['client']->display_name ?: $m['client']->name)->implode(', ');

            $result = StaffAlert::send(collect([$user]), $text,
                push: new PushMessage('Instagram not connected: '.count($rows).' DM client(s)', $names, route('client-setup.index'), 'dm-instagram-'.today()->toDateString()));
            $ok += $result['ok'];
            $failed += $result['failed'];
            $actions = array_merge($actions, $result['actions']);
        }

        WhatsappAutomationLog::create([
            'automation' => WhatsappAutomation::DM_INSTAGRAM,
            'outcome' => $byUser === [] ? WhatsappAutomationLog::OUTCOME_SKIPPED : WhatsappAutomationLog::outcomeOf($ok, $failed),
            'contact_name' => mb_substr($missing->map(fn ($m) => $m['client']->name)->implode(', '), 0, 250),
            'actions' => $byUser === [] ? ['Nobody to tell: no recipients are chosen for this automation.'] : $actions,
        ]);

        return $missing->count();
    }
}
