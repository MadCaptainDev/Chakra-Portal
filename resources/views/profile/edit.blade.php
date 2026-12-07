<x-app-layout title="My profile">
    <x-slot name="header">
        <x-page-header :title="__('Profile')" />
    </x-slot>

    <div class="space-y-6">
        {{-- The employee's own traffic light: last month, with this month so far. --}}
        @if ($user->logsWork())
            <x-scorecard :card="\App\Support\Scorecard::for($user, \App\Support\Scorecard::lastMonth())"
                         :current="\App\Support\Scorecard::for($user, now())" title="My scorecard" />
        @endif

        <x-card class="p-4 sm:p-8">
            <div class="max-w-xl">
                @include('profile.partials.update-profile-information-form')
            </div>
        </x-card>

        {{-- Staff do not set their own password; an admin resets it from the
             Users screen. The route refuses them too -- hiding the form while
             leaving the endpoint open is not removing it. --}}
        @if ($user->isAdmin())
            <x-card class="p-4 sm:p-8">
                <div class="max-w-xl">
                    @include('profile.partials.update-password-form')
                </div>
            </x-card>
        @else
            <x-card class="p-4 sm:p-8">
                <div class="max-w-xl">
                    <h2 class="text-lg font-medium text-white">Password</h2>
                    <p class="mt-1 text-sm text-brand-100/70">
                        {{ $user->isClient() ? 'Ask the studio to reset your password.' : 'Ask the studio to reset your password — they can set a new one from the Users screen.' }}
                    </p>
                </div>
            </x-card>
        @endif

        {{-- Not shown to clients -- push is staff-only. Placed immediately
             above browser-sessions on purpose: "which devices get
             notified" and "where you're signed in" are the same mental
             model, and this partial reuses that one's device-kind icons. --}}
        @unless ($user->isClient())
            <x-card class="p-4 sm:p-8">
                <div class="max-w-xl">
                    @include('profile.partials.push-notifications')
                </div>
            </x-card>
        @endunless

        @unless ($user->isClient())
            <x-card class="p-4 sm:p-8">
                <div class="max-w-xl">
                    @include('profile.partials.phone-widget')
                </div>
            </x-card>
        @endunless

        {{-- Everyone gets this, admin or not. Losing a phone is not a
             privilege of rank. --}}
        <x-card class="p-4 sm:p-8">
            <div class="max-w-xl">
                @include('profile.partials.browser-sessions')
            </div>
        </x-card>

        {{-- Staff only: the MCP endpoint and its OAuth sign-in refuse
             clients, so a client could make a token that never works. --}}
        @unless ($user->isClient())
            <x-card class="p-4 sm:p-8">
                <div class="max-w-xl">
                    @include('profile.partials.mcp-tokens')
                </div>
            </x-card>
        @endunless

        @if ($user->isAdmin())
            <x-card class="p-4 sm:p-8">
                <div class="max-w-xl">
                    @include('profile.partials.delete-user-form')
                </div>
            </x-card>
        @endif
    </div>
</x-app-layout>
