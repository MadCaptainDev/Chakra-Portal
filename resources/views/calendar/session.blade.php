@php
    use App\Models\Meeting;
    $state = $session->exists ? $session->state() : 'planned';
    $base = [$meeting, $day->toDateString()];
@endphp
<x-app-layout :title="$meeting->title">
    <x-slot name="header">
        <x-page-header :title="$meeting->title" :eyebrow="Meeting::KINDS[$meeting->kind] ?? 'Meeting'"
                       :subtitle="$day->format('l j M Y').' · '.$meeting->timeLabel().' · '.(Meeting::PLACES[$meeting->place] ?? '')" />
    </x-slot>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            @if (session('status'))
                <p class="rounded-lg bg-emerald-400/10 px-3 py-2 text-sm text-emerald-200 ring-1 ring-emerald-400/20">{{ session('status') }}</p>
            @endif

            {{-- Run it --}}
            <div class="flex flex-wrap items-center gap-3 rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10" data-session-state="{{ $state }}">
                <div class="min-w-0 flex-1 text-sm">
                    @if ($state === 'live')
                        <p class="font-semibold text-red-200">● Live · started {{ $session->started_at->format('g:i A') }} by {{ $session->startedBy?->name }}</p>
                    @elseif ($state === 'ended')
                        <p class="font-semibold text-white">Held {{ $session->started_at->format('g:i A') }} – {{ $session->ended_at->format('g:i A') }} <span class="text-brand-100/60">({{ $session->durationMinutes() }} min)</span></p>
                    @elseif ($state === 'skipped')
                        <p class="font-semibold text-brand-100/70">Not held this day.</p>
                    @else
                        <p class="text-brand-100/70">Not started yet.</p>
                    @endif
                </div>
                @if ($meeting->meeting_url)
                    <a href="{{ $meeting->meeting_url }}" target="_blank" rel="noopener" class="rounded-md bg-emerald-500 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white">Join online</a>
                @endif
                @if ($canRun)
                    @foreach (array_filter([
                        $state === 'planned' ? ['start', 'Start meeting', 'bg-brand-400 text-brand-900'] : null,
                        $state === 'live' ? ['end', 'End meeting', 'bg-red-500 text-white'] : null,
                        $state === 'planned' ? ['skip', 'Not held', 'bg-white/10 text-brand-100'] : null,
                        $state === 'skipped' ? ['unskip', 'Undo', 'bg-white/10 text-brand-100'] : null,
                    ]) as [$a, $t, $c])
                        <form method="POST" action="{{ route('meetings.act', $base) }}">@csrf<input type="hidden" name="action" value="{{ $a }}">
                            <button class="rounded-md px-4 py-2 text-xs font-semibold uppercase tracking-widest {{ $c }}">{{ $t }}</button></form>
                    @endforeach
                @endif
            </div>

            {{-- Notes: autosaved, anyone in the meeting can write --}}
            <div class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10"
                 x-data="{ notes: @js($session->notes ?? ''), saved: @js($session->notes_at ? 'Saved '.$session->notes_at->format('g:i A').' by '.($session->notesBy?->name ?? '') : ''), t: null,
                          save() { clearTimeout(this.t); this.t = setTimeout(() => fetch('{{ route('meetings.notes', $base) }}', { method: 'PUT', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify({ notes: this.notes }) })
                              .then(r => r.json()).then(d => this.saved = 'Saved ' + d.saved + ' by ' + d.by).catch(() => this.saved = 'Not saved, check your connection'), 800) } }">
                <div class="mb-2 flex items-baseline justify-between">
                    <h3 class="font-semibold text-white">Notes</h3>
                    <span class="text-xs text-brand-100/50" x-text="saved"></span>
                </div>
                <textarea x-model="notes" @input="save()" rows="14" placeholder="What was discussed, decisions, who does what by when…"
                          class="block w-full rounded-lg border-white/15 bg-black/20 font-mono text-sm leading-relaxed text-white"></textarea>
                <p class="mt-2 text-xs text-brand-100/50">Saves as you type. Taking notes today: <strong class="text-brand-100/80">{{ $session->noteTaker?->name ?? '—' }}</strong></p>
            </div>

            @if ($earlier->isNotEmpty())
                <div class="rounded-2xl bg-white/[0.04] ring-1 ring-white/10">
                    <h3 class="p-4 font-semibold text-white">Earlier notes</h3>
                    @foreach ($earlier as $e)
                        <details class="border-t border-white/5 px-4 py-2">
                            <summary class="cursor-pointer text-sm text-white"><a href="{{ route('meetings.session', [$meeting, $e->day->toDateString()]) }}" class="hover:underline">{{ $e->day->format('D j M') }}</a>
                                <span class="text-xs text-brand-100/50">{{ $e->started_at ? $e->started_at->format('g:i').($e->ended_at ? '–'.$e->ended_at->format('g:i A') : '') : '' }}</span></summary>
                            <pre class="mt-2 whitespace-pre-wrap font-sans text-sm text-brand-100/80">{{ $e->notes }}</pre>
                        </details>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="space-y-4">
            <div class="space-y-2 rounded-2xl bg-white/[0.04] p-4 text-sm ring-1 ring-white/10">
                <p><span class="text-brand-100/60">Host</span> <span class="float-right text-white">{{ $meeting->host?->name ?? '—' }}</span></p>
                <p><span class="text-brand-100/60">Notes</span> <span class="float-right text-white">{{ $session->noteTaker?->name ?? '—' }}</span></p>
                @if ($meeting->client)<p><span class="text-brand-100/60">Client</span> <span class="float-right text-white">{{ $meeting->client->name }}</span></p>@endif
                <p><span class="text-brand-100/60">Where</span> <span class="float-right text-white">{{ Meeting::PLACES[$meeting->place] }}{{ $meeting->location ? ' · '.$meeting->location : '' }}</span></p>
                <p><span class="text-brand-100/60">Repeats</span> <span class="float-right text-white">{{ Meeting::REPEATS[$meeting->repeat] }}</span></p>
                @if ($canRun && count($meeting->note_taker_ids ?? []) + $people->count() > 1)
                    <form method="POST" action="{{ route('meetings.act', $base) }}" class="flex items-center gap-2 pt-2">@csrf<input type="hidden" name="action" value="note_taker">
                        <select name="note_taker_id" class="min-w-0 flex-1 rounded-md border-white/15 bg-white/5 text-xs text-white">
                            @foreach ($people as $p)<option value="{{ $p->id }}" @selected($session->note_taker_id === $p->id)>{{ $p->name }}</option>@endforeach
                        </select>
                        <button class="text-xs font-semibold text-brand-300">Swap note taker</button>
                    </form>
                @endif
            </div>
            @if ($meeting->agenda)
                <div class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10">
                    <h3 class="mb-1 text-sm font-semibold text-white">Agenda</h3>
                    <p class="whitespace-pre-line text-sm text-brand-100/80">{{ $meeting->agenda }}</p>
                </div>
            @endif
            <div class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10">
                <h3 class="mb-2 text-sm font-semibold text-white">People</h3>
                <div class="flex flex-wrap gap-1.5">@foreach ($people as $p)<span class="rounded-full bg-white/10 px-2 py-0.5 text-xs text-brand-100/80">{{ $p->name }}</span>@endforeach</div>
            </div>
            @if ($canManage)
                <a href="{{ route('meetings.edit', $meeting) }}" class="block text-center text-xs font-semibold uppercase tracking-widest text-brand-300 hover:text-white">Edit meeting</a>
            @endif
        </div>
    </div>
</x-app-layout>
