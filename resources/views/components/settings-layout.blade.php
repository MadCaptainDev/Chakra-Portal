@props(['title' => null])

{{--
    One "Settings" destination in the sidebar, tabbed rather than nine
    separate links -- each tab is still its own real page (own controller,
    own form, own Alpine state), just wrapped in a shared strip so moving
    between them reads as one screen instead of nine unrelated ones.

    Full width on purpose: several of these used to sit in a narrow
    max-w-2xl/3xl centered card, which read as cramped next to every other
    admin screen in the app running the full max-w-7xl x-app-layout gives
    everything else. This component's own slot renders at that same width.
--}}

<x-app-layout :title="$title">
    @isset($header)
        <x-slot name="header">{{ $header }}</x-slot>
    @endisset

    @php
        // Order matches the old Setup section of the sidebar. Each entry is
        // skipped if its route was never registered (a settings screen this
        // deploy doesn't have), same guard the sidebar used to apply itself.
        $settingsTabs = [
            'settings.edit' => 'Company',
            'whatsapp.edit' => 'WhatsApp',
            'whatsapp-automations.index' => 'WhatsApp alerts',
            'instagram-settings.edit' => 'Instagram',
            'notion.edit' => 'Notion',
            'google-drive.edit' => 'Google Drive',
            'ai.edit' => 'Assistant',
            'push.edit' => 'Notifications',
            'competitor-settings.edit' => 'Competitor Analysis',
            'content-accounts.edit' => 'Notion ↔ Clients',
            'brief-questions.index' => 'Brief Questions',
            'invoice-template.edit' => 'PDF Template',
        ];
    @endphp

    <div class="mb-6 -mt-1 border-b border-white/10 overflow-x-auto">
        <nav class="flex gap-1 min-w-max">
            @foreach ($settingsTabs as $routeName => $label)
                @continue(! Route::has($routeName))
                @php $module = explode('.', $routeName)[0]; @endphp
                <a href="{{ route($routeName) }}"
                   class="px-3.5 py-2.5 text-sm font-semibold border-b-2 whitespace-nowrap transition-colors
                          {{ request()->routeIs($module.'.*')
                              ? 'border-brand-400 text-white'
                              : 'border-transparent text-brand-100/60 hover:text-white hover:border-white/25' }}">
                    {{ $label }}
                </a>
            @endforeach
        </nav>
    </div>

    {{ $slot }}
</x-app-layout>
