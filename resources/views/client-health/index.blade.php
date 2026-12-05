@php
    use App\Support\ClientHealth;

    $bandStyle = [
        'risk' => ['At risk', 'text-red-200', 'bg-red-400/15 ring-red-400/30', '#f87171'],
        'watch' => ['Watch', 'text-amber-200', 'bg-amber-400/15 ring-amber-400/30', '#fbbf24'],
        'healthy' => ['Healthy', 'text-emerald-200', 'bg-emerald-400/15 ring-emerald-400/30', '#34d399'],
        'unknown' => ['No data yet', 'text-brand-100/60', 'bg-white/[0.06] ring-white/10', 'rgba(255,255,255,.25)'],
    ];
    $toneBar = ['good' => 'bg-emerald-400', 'warn' => 'bg-amber-400', 'bad' => 'bg-red-400'];
    $scored = $healths->whereNotNull('score');
    $avg = $scored->isNotEmpty() ? (int) round($scored->avg('score')) : null;
@endphp

<x-app-layout title="Client health">
    <x-slot name="header">
        <x-page-header title="Client health" eyebrow="Clients"
                       subtitle="Every active client scored 0–100 from delivery, payments, Instagram views, video stock, shoots and setup. Worst first." />
    </x-slot>

    <div class="space-y-5" x-data="{ band: 'all', open: null }">
        {{-- Summary --}}
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            @foreach (['risk', 'watch', 'healthy'] as $b)
                <button type="button" @click="band = band === '{{ $b }}' ? 'all' : '{{ $b }}'"
                        :class="band === '{{ $b }}' ? 'ring-2 ring-white/40' : ''"
                        class="rounded-2xl p-4 text-left ring-1 transition hover:brightness-110 {{ $bandStyle[$b][2] }}">
                    <p class="text-xs font-semibold uppercase tracking-wider {{ $bandStyle[$b][1] }}">{{ $bandStyle[$b][0] }}</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums text-white">{{ $counts[$b] ?? 0 }}</p>
                </button>
            @endforeach
            <div class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10">
                <p class="text-xs font-semibold uppercase tracking-wider text-brand-100/60">Studio average</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-white">{{ $avg ?? '—' }}</p>
            </div>
        </div>

        {{-- Clients --}}
        <div class="space-y-2">
            @foreach ($healths as $i => $h)
                @php
                    $c = $h['client'];
                    $style = $bandStyle[$h['band']];
                    $then = $weekAgo[$c->id] ?? null;
                    $delta = $then !== null && $h['score'] !== null ? $h['score'] - $then : null;
                    $circ = 2 * M_PI * 20;
                @endphp
                <div x-show="band === 'all' || band === '{{ $h['band'] }}'"
                     class="rounded-2xl bg-white/[0.04] ring-1 ring-white/10 transition hover:bg-white/[0.06]"
                     data-client-health="{{ $c->id }}">
                    <button type="button" @click="open = open === {{ $c->id }} ? null : {{ $c->id }}"
                            class="flex w-full items-center gap-4 p-3 text-left sm:p-4">
                        {{-- Score ring --}}
                        <div class="relative h-12 w-12 shrink-0">
                            <svg viewBox="0 0 48 48" class="h-12 w-12 -rotate-90" aria-hidden="true">
                                <circle cx="24" cy="24" r="20" fill="none" stroke="rgba(255,255,255,.1)" stroke-width="5" />
                                @if ($h['score'] !== null)
                                    <circle cx="24" cy="24" r="20" fill="none" stroke="{{ $style[3] }}" stroke-width="5" stroke-linecap="round"
                                            stroke-dasharray="{{ $circ }}" stroke-dashoffset="{{ $circ * (1 - $h['score'] / 100) }}" />
                                @endif
                            </svg>
                            <span class="absolute inset-0 grid place-items-center text-sm font-bold tabular-nums text-white">{{ $h['score'] ?? '—' }}</span>
                        </div>

                        @if ($c->logoUrl())
                            <img src="{{ $c->logoUrl() }}" alt="" class="hidden h-9 w-9 shrink-0 rounded-lg object-cover sm:block">
                        @endif

                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="truncate font-semibold text-white">{{ $c->display_name ?: $c->name }}</p>
                                <span class="rounded-full px-2 py-0.5 text-[11px] font-bold ring-1 {{ $style[2] }} {{ $style[1] }}">{{ $style[0] }}</span>
                                @if ($delta !== null && $delta !== 0)
                                    <span class="text-[11px] font-bold {{ $delta > 0 ? 'text-emerald-300' : 'text-red-300' }}"
                                          title="Change since a week ago">{{ $delta > 0 ? '▲' : '▼' }} {{ abs($delta) }}</span>
                                @endif
                                @if ($h['limited'] && $h['score'] !== null)
                                    <span class="text-[11px] text-brand-100/45" title="Only {{ count($h['signals']) }} signal(s) available">limited data</span>
                                @endif
                            </div>
                            <p class="mt-0.5 truncate text-xs {{ $h['worst'] ? 'text-brand-100/75' : 'text-brand-100/45' }}">
                                {{ $h['worst'] ?? ($h['score'] === null ? 'Nothing to score yet — no target, invoices, shoots or Instagram linked.' : 'Nothing needs attention.') }}
                            </p>
                        </div>

                        {{-- Mini bars: one per signal --}}
                        <div class="hidden items-end gap-1 md:flex" aria-hidden="true">
                            @foreach (ClientHealth::LABELS as $key => $label)
                                @php $s = $h['signals'][$key] ?? null; @endphp
                                <div class="flex h-8 w-2.5 items-end overflow-hidden rounded-sm bg-white/[0.06]" title="{{ $label }}: {{ $s['reason'] ?? 'no data' }}">
                                    @if ($s)
                                        <div class="w-full rounded-sm {{ $toneBar[$s['tone']] }}" style="height: {{ max(8, (int) round($s['score'] * 100)) }}%"></div>
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        <x-icon name="chevron-right" class="h-4 w-4 shrink-0 text-brand-100/40 transition" x-bind:class="open === {{ $c->id }} ? 'rotate-90' : ''" />
                    </button>

                    {{-- Breakdown --}}
                    <div x-show="open === {{ $c->id }}" x-cloak class="border-t border-white/10 px-4 pb-4 pt-3">
                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach (ClientHealth::LABELS as $key => $label)
                                @php $s = $h['signals'][$key] ?? null; @endphp
                                <div class="rounded-xl bg-black/10 px-3 py-2.5 ring-1 ring-white/5">
                                    <div class="flex items-center justify-between gap-2">
                                        <p class="text-xs font-semibold text-white">{{ $label }}</p>
                                        <p class="text-[11px] tabular-nums text-brand-100/50">
                                            {{ $s ? (int) round($s['score'] * 100).' / 100' : 'not counted' }}
                                        </p>
                                    </div>
                                    <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-white/[0.06]">
                                        @if ($s)
                                            <div class="h-full rounded-full {{ $toneBar[$s['tone']] }}" style="width: {{ max(3, (int) round($s['score'] * 100)) }}%"></div>
                                        @endif
                                    </div>
                                    <p class="mt-1.5 text-[11px] text-brand-100/65">{{ $s['reason'] ?? 'No data for this client, so it is left out of the score.' }}</p>
                                </div>
                            @endforeach
                        </div>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <x-btn size="sm" variant="secondary" :href="route('clients.show', $c)">Open client</x-btn>
                            <x-btn size="sm" variant="ghost" :href="route('clients.show', $c).'#money'">Invoices</x-btn>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <p class="px-1 text-xs text-brand-100/45">
            How it is scored: content delivered vs target (30), payments (25), Instagram views vs the 30 days before (20),
            videos in stock (15), shoots (10), setup for DM clients (10). A signal with no data is left out, not counted as bad.
            Arrows compare with the score a week ago.
        </p>
    </div>
</x-app-layout>
