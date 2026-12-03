@php
    $stage = [
        'draft' => ['Writing', 'bg-white/10 text-brand-100/80'],
        'writing' => ['Writing', 'bg-white/10 text-brand-100/80'],
        'internal_review' => ['Waiting for approval', 'bg-amber-400/15 text-amber-300'],
        'changes_required' => ['Changes needed', 'bg-red-400/15 text-red-300'],
        'ready' => ['Approved', 'bg-emerald-400/15 text-emerald-300'],
        'client_review' => ['With client', 'bg-sky-400/15 text-sky-300'],
    ];
@endphp

<x-app-layout title="Writing desk">
    <x-slot name="header">
        <x-page-header title="Writing desk"
                       :subtitle="$everyone ? 'Every writer\'s open scripts, and every client to write for.' : 'Your scripts, and the clients you write for.'" />
    </x-slot>

    @include('scripts._tabs')

    <div class="space-y-8">
        {{-- Where things stand --}}
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <x-stat-card label="Writing" :value="$tally['writing']" accent="gray" icon="document" />
            <x-stat-card label="Changes needed" :value="$tally['changes']" :accent="$tally['changes'] ? 'red' : 'green'" icon="alert">
                {{ $tally['changes'] ? 'Fix these first' : 'Nothing sent back' }}
            </x-stat-card>
            <x-stat-card label="Waiting for approval" :value="$tally['waiting']" accent="brand" icon="clock" />
            <x-stat-card label="Approved / with client" :value="$tally['client']" accent="green" icon="check-circle" />
        </div>

        {{-- My scripts --}}
        <section>
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-[0.14em] text-brand-100/60">{{ $everyone ? 'Open scripts' : 'My scripts' }}</h2>
            @if ($mine->isEmpty())
                <x-empty-state message="No open scripts. Pick a client below to start one." />
            @else
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($mine as $script)
                        @php [$label, $tone] = $stage[$script->status] ?? [$script->statusLabel(), 'bg-white/10 text-white']; @endphp
                        <a href="{{ $script->canSubmitForApproval() ? route('scripts.edit', $script) : route('scripts.show', $script) }}"
                           class="group flex flex-col rounded-xl bg-white/5 p-4 ring-1 ring-white/10 transition hover:bg-white/[0.08] hover:ring-white/25">
                            <div class="flex items-center gap-2">
                                @if ($script->client?->logoUrl())
                                    <img src="{{ $script->client->logoUrl() }}" alt="" class="h-6 w-6 rounded bg-white object-contain p-0.5">
                                @endif
                                <span class="min-w-0 flex-1 truncate text-xs font-semibold text-brand-300">{{ $script->client?->name ?? 'No client' }}</span>
                                <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $tone }}">{{ $label }}</span>
                            </div>
                            <p class="mt-2 line-clamp-2 font-semibold leading-snug text-white">{{ $script->title }}</p>
                            <div class="mt-auto flex items-center gap-3 pt-3 text-xs text-brand-100/50">
                                @if ($script->open_highlights_count)
                                    <span class="font-semibold text-amber-300">{{ $script->open_highlights_count }} highlighted to fix</span>
                                @endif
                                @if ($script->due_on)
                                    <span @class(['font-semibold text-red-300' => $script->isOverdue()])>Due {{ $script->due_on->format('j M') }}</span>
                                @endif
                                <span class="ml-auto font-semibold text-brand-300 opacity-0 transition group-hover:opacity-100">
                                    {{ $script->canSubmitForApproval() ? 'Write →' : 'Open →' }}
                                </span>
                            </div>
                        </a>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Clients --}}
        <section x-data="{ q: '' }">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-sm font-semibold uppercase tracking-[0.14em] text-brand-100/60">Clients</h2>
                <input type="search" x-model="q" placeholder="Find a client"
                       class="h-10 w-full rounded-lg border-white/15 bg-white/5 text-sm text-white placeholder:text-brand-100/30 focus:border-brand-400 focus:ring-brand-400 sm:w-64">
            </div>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
                @foreach ($clients as $client)
                    <a href="{{ route('scripts.desk.client', $client) }}"
                       x-show="! q || {{ Illuminate\Support\Js::from(Str::lower($client->name)) }}.includes(q.toLowerCase())"
                       class="flex items-center gap-3 rounded-xl bg-white/5 p-3 ring-1 ring-white/10 transition hover:bg-white/[0.08] hover:ring-brand-300/50">
                        @if ($client->logoUrl())
                            <img src="{{ $client->logoUrl() }}" alt="" class="h-10 w-10 shrink-0 rounded-lg bg-white object-contain p-1">
                        @else
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-brand-400/20 font-bold text-brand-200">{{ Str::substr($client->name, 0, 1) }}</span>
                        @endif
                        <span class="min-w-0">
                            <span class="block truncate text-sm font-semibold text-white">{{ $client->name }}</span>
                            <span class="block text-[11px] text-brand-100/50">
                                {{ $counts->get($client->id) ? $counts->get($client->id).' open '.Str::plural('script', $counts->get($client->id)) : 'Start a script' }}
                            </span>
                        </span>
                    </a>
                @endforeach
            </div>
        </section>
    </div>
</x-app-layout>
