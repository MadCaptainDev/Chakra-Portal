<?php

namespace App\Services\WhatsappAutomation;

use App\Models\Shoot;
use App\Models\User;
use App\Models\WhatsappAutomation;
use Illuminate\Support\Collection;

/**
 * Who an automation's staff side reaches, from the boxes ticked on its card:
 * all admins, the client's account manager(s), the shoot's crew, and/or
 * named people. Kinds that need a shoot (account manager, crew) quietly
 * add nobody without one.
 */
final class Recipients
{
    /** @return Collection<int, User> */
    public static function for(WhatsappAutomation $automation, ?Shoot $shoot = null, ?\App\Models\Client $client = null): Collection
    {
        $kinds = $automation->definition()['kinds'];
        $users = collect();

        if (in_array('admins', $kinds, true) && $automation->wants('admins')) {
            $users = $users->merge(User::query()->where('role', User::ROLE_ADMIN)->get());
        }

        if ($shoot && in_array('account_manager', $kinds, true) && $automation->wants('account_manager') && $shoot->client) {
            $users = $users->merge($shoot->client->loadMissing('teamMembers')->accountManagers());
        }

        if ($client && in_array('account_manager', $kinds, true) && $automation->wants('account_manager')) {
            $users = $users->merge($client->loadMissing('teamMembers')->accountManagers());
        }

        if ($shoot && in_array('crew', $kinds, true) && $automation->wants('crew')) {
            $users = $users->merge($shoot->loadMissing('crew.user')->crew->pluck('user')->filter());
        }

        if (in_array('users', $kinds, true) && $automation->userIds() !== []) {
            $users = $users->merge(User::query()->whereKey($automation->userIds())->get());
        }

        return $users->unique('id')->values();
    }
}
