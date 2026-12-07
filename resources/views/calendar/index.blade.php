@php
    use App\Models\Meeting;
    $tone = ['meeting' => 'bg-brand-400', 'shoot' => 'bg-amber-400', 'leave' => 'bg-violet-400', 'holiday' => 'bg-white/40'];
    $state = ['live' => ['Live now', 'bg-red-500 text-white'], 'ended' => ['Done', 'bg-white/10 text-brand-100/70'], 'skipped' => ['Not held', 'bg-white/10 text-brand-100/50']];
    $google = 'https://calendar.google.com/calendar/r?cid='.urlencode(preg_replace('#^https?://#', 'webcal://', $feedUrl));
    $webcal = preg_replace('#^https?://#', 'webcal://', $feedUrl);
@endphp
<x-app-layout title="My calendar">
    <x-slot name="header">
        <x-page-header title="My calendar" eyebrow="Today"
                       subtitle="Your meetings, shoots, leave and holidays. Only what involves you." />
    </x-slot>

    <div class="space-y-6" x-data="{ sync: false }">
        @if (session('status'))
            <p class="rounded-lg bg-emerald-400/10 px-3 py-2 text-sm text-emerald-200 ring-1 ring-emerald-400/20">{{ session('status') }}</p>
        @endif

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('calendar.index', ['from' => $from->copy()->subDays(14)->toDateString()]) }}" class="rounded-full bg-white/[0.06] px-3 py-1.5 text-xs font-semibold text-brand-100/80 hover:bg-white/10">←</a>
            <a href="{{ route('calendar.index') }}" class="rounded-full bg-white/[0.06] px-3 py-1.5 text-xs font-semibold text-brand-100/80 hover:bg-white/10">Today</a>
            <a href="{{ route('calendar.index', ['from' => $from->copy()->addDays(14)->toDateString()]) }}" class="rounded-full bg-white/[0.06] px-3 py-1.5 text-xs font-semibold text-brand-100/80 hover:bg-white/10">→</a>
            <span class="px-2 text-sm font-semibold text-white">{{ $from->format('j M') }} – {{ $to->format('j M Y') }}</span>
            <span class="ml-auto flex gap-2">
                <button type="button" @click="sync = !sync" class="rounded-md border border-brand-300 px-3 py-2 text-xs font-semibold uppercase tracking-widest text-brand-200 hover:bg-white/10">Add to phone</button>
                <a href="{{ route('meetings.create') }}" class="rounded-md bg-brand-400 px-3 py-2 text-xs font-semibold uppercase tracking-widest text-brand-900 hover:bg-brand-500">New meeting</a>
            </span>
        </div>

        {{-- Google / iPhone --}}
        <div x-show="sync" x-cloak class="space-y-3 rounded-2xl bg-white/[0.04] p-4 text-sm ring-1 ring-white/10 sm:p-6">
            <p class="text-brand-100/80">Subscribe once and your Chakra meetings, shoots and leave appear in your phone's calendar with reminders. It updates by itself (Google can take a few hours; iPhone checks every hour).</p>
            <div class="flex flex-wrap gap-2">
                <a href="{{ $google }}" target="_blank" rel="noopener" class="rounded-md bg-white px-3 py-2 text-xs font-semibold text-gray-900">Add to Google Calendar</a>
                <a href="{{ $webcal }}" class="rounded-md bg-white px-3 py-2 text-xs font-semibold text-gray-900">Add to iPhone / Mac</a>
            </div>
            <div class="flex items-center gap-2" x-data="{ c: false }">
                <input readonly value="{{ $feedUrl }}" x-ref="f" onclick="this.select()" class="min-w-0 flex-1 rounded-md border-white/15 bg-white/5 text-xs text-brand-100/80">
                <button type="button" @click="navigator.clipboard.writeText($refs.f.value); c = true" class="rounded-md border border-brand-300 px-3 py-2 text-xs font-semibold text-brand-200"><span x-text="c ? 'Copied' : 'Copy'"></span></button>
            </div>
            <p class="text-xs text-brand-100/50">This link is private to you. If it was shared by mistake,
                <form method="POST" action="{{ route('calendar.feed.reset') }}" class="inline">@csrf<button class="underline">make a new one</button></form>.</p>
        </div>

        <div class="space-y-4">
            @for ($d = $from->copy(); $d->lte($to); $d->addDay())
                @php $items = $events->get($d->toDateString(), collect()); @endphp
                <div class="rounded-2xl ring-1 {{ $d->isToday() ? 'bg-brand-400/[0.07] ring-brand-400/40' : 'bg-white/[0.03] ring-white/10' }}" data-calendar-day="{{ $d->toDateString() }}">
                    <div class="flex items-baseline justify-between px-4 pt-3 sm:px-5">
                        <p class="text-sm font-semibold {{ $d->isSunday() ? 'text-brand-100/50' : 'text-white' }}">{{ $d->isToday() ? 'Today' : ($d->isTomorrow() ? 'Tomorrow' : $d->format('l')) }} <span class="font-normal text-brand-100/60">· {{ $d->format('j M') }}</span></p>
                        <a href="{{ route('meetings.create', ['day' => $d->toDateString()]) }}" class="text-xs text-brand-300 hover:text-white">+ Add</a>
                    </div>
                    <div class="space-y-1 p-2 sm:p-3">
                        @forelse ($items as $e)
                            <a @if ($e['url']) href="{{ $e['url'] }}" @endif class="flex items-center gap-3 rounded-xl px-3 py-2 hover:bg-white/[0.05]">
                                <span class="h-8 w-1 rounded-full {{ $tone[$e['type']] }}"></span>
                                <span class="w-28 shrink-0 text-xs tabular-nums text-brand-100/70">{{ $e['starts'] ? $e['starts']->format('g:i A').($e['ends'] ?? null ? ' – '.$e['ends']->format('g:i A') : '') : 'All day' }}</span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-semibold text-white">{{ $e['title'] }}</span>
                                    @if ($e['type'] === 'meeting')
                                        <span class="block truncate text-xs text-brand-100/60">
                                            {{ Meeting::PLACES[$e['meeting']->place] ?? '' }}{{ $e['meeting']->location ? ' · '.$e['meeting']->location : '' }}
                                            · Host {{ $e['meeting']->host?->name ?? '—' }}{{ $e['note_taker'] ? ' · Notes '.$e['note_taker'] : '' }}
                                        </span>
                                    @elseif (! empty($e['location']))
                                        <span class="block truncate text-xs text-brand-100/60">{{ $e['location'] }}</span>
                                    @endif
                                </span>
                                @if (! empty($e['role']) && $e['type'] === 'meeting')
                                    <span class="rounded-full bg-brand-400/15 px-2 py-0.5 text-[11px] font-semibold text-brand-200">{{ $e['role'] }}</span>
                                @endif
                                @if (($e['state'] ?? 'planned') !== 'planned')
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $state[$e['state']][1] }}">{{ $state[$e['state']][0] }}</span>
                                @endif
                                @if ($e['type'] === 'meeting' && $e['meeting']->meeting_url && $d->isToday())
                                    <span onclick="event.preventDefault(); window.open('{{ $e['meeting']->meeting_url }}', '_blank')" class="rounded-md bg-emerald-500 px-2.5 py-1 text-[11px] font-semibold text-white">Join</span>
                                @endif
                            </a>
                        @empty
                            <p class="px-3 py-1 text-xs text-brand-100/40">{{ $d->isSunday() ? 'Sunday off' : 'Nothing' }}</p>
                        @endforelse
                    </div>
                </div>
            @endfor
        </div>
    </div>
</x-app-layout>
