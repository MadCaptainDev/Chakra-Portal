{{-- This client's health score (App\Support\ClientHealth), money-seers only. --}}
@php
    $h = \App\Support\ClientHealth::for($client);
    $tone = ['risk' => ['At risk', 'text-red-200 bg-red-400/15 ring-red-400/30', '#f87171'], 'watch' => ['Watch', 'text-amber-200 bg-amber-400/15 ring-amber-400/30', '#fbbf24'], 'healthy' => ['Healthy', 'text-emerald-200 bg-emerald-400/15 ring-emerald-400/30', '#34d399'], 'unknown' => ['No data yet', 'text-brand-100/60 bg-white/[0.06] ring-white/10', 'rgba(255,255,255,.25)']][$h['band']];
    $bar = ['good' => 'bg-emerald-400', 'warn' => 'bg-amber-400', 'bad' => 'bg-red-400'];
    $circ = 2 * M_PI * 20;
@endphp
<section class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10" data-testid="client-health">
    <div class="flex flex-wrap items-center gap-4">
        <div class="relative h-14 w-14 shrink-0">
            <svg viewBox="0 0 48 48" class="h-14 w-14 -rotate-90" aria-hidden="true">
                <circle cx="24" cy="24" r="20" fill="none" stroke="rgba(255,255,255,.1)" stroke-width="5" />
                @if ($h['score'] !== null)
                    <circle cx="24" cy="24" r="20" fill="none" stroke="{{ $tone[2] }}" stroke-width="5" stroke-linecap="round" stroke-dasharray="{{ $circ }}" stroke-dashoffset="{{ $circ * (1 - $h['score'] / 100) }}" />
                @endif
            </svg>
            <span class="absolute inset-0 grid place-items-center font-bold tabular-nums text-white">{{ $h['score'] ?? '—' }}</span>
        </div>
        <div class="min-w-0 flex-1">
            <div class="flex items-center gap-2">
                <h3 class="font-semibold text-white">Client health</h3>
                <span class="rounded-full px-2 py-0.5 text-[11px] font-bold ring-1 {{ $tone[1] }}">{{ $tone[0] }}</span>
                @if ($h['limited'] && $h['score'] !== null)<span class="text-[11px] text-brand-100/45">limited data</span>@endif
            </div>
            <p class="mt-0.5 text-sm text-brand-100/70">{{ $h['worst'] ?? 'Nothing needs attention.' }}</p>
        </div>
        <a href="{{ route('client-health.index') }}" class="text-xs font-semibold text-brand-300 hover:text-white">All clients →</a>
    </div>
    @if ($h['signals'])
        <div class="mt-3 grid gap-x-4 gap-y-2 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($h['signals'] as $key => $s)
                <div>
                    <div class="flex justify-between text-[11px]"><span class="font-semibold text-brand-100/80">{{ \App\Support\ClientHealth::LABELS[$key] }}</span><span class="tabular-nums text-brand-100/45">{{ (int) round($s['score'] * 100) }}</span></div>
                    <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-white/[0.06]"><div class="h-full rounded-full {{ $bar[$s['tone']] }}" style="width: {{ max(3, (int) round($s['score'] * 100)) }}%"></div></div>
                    <p class="mt-0.5 truncate text-[11px] text-brand-100/55" title="{{ $s['reason'] }}">{{ $s['reason'] }}</p>
                </div>
            @endforeach
        </div>
    @endif
</section>
