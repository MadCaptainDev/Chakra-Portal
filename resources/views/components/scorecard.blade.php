@props(['card', 'title' => null, 'current' => null])
@php
    $tone = [
        'green' => ['bg-emerald-400', 'text-emerald-200', 'ring-emerald-400/30', 'bg-emerald-400/10'],
        'amber' => ['bg-amber-400', 'text-amber-200', 'ring-amber-400/30', 'bg-amber-400/10'],
        'red' => ['bg-red-400', 'text-red-200', 'ring-red-400/30', 'bg-red-400/10'],
        'none' => ['bg-white/30', 'text-brand-100/70', 'ring-white/10', 'bg-white/[0.04]'],
    ][$card['light']];
    [$lightName, $lightSays] = \App\Support\Scorecard::LIGHTS[$card['light']];
@endphp

{{-- One employee's traffic light for a month: the light, the points, and
     the reason behind every point, so nobody has to ask why. --}}
<div {{ $attributes->merge(['class' => 'rounded-2xl p-4 sm:p-6 ring-1 '.$tone[2].' '.$tone[3]]) }} data-scorecard="{{ $card['light'] }}">
    <div class="flex flex-wrap items-center gap-4">
        {{-- The light itself --}}
        <div class="flex flex-col gap-1.5 rounded-xl bg-black/30 p-2 ring-1 ring-white/10" aria-hidden="true">
            @foreach (['red', 'amber', 'green'] as $l)
                <span class="block h-4 w-4 rounded-full {{ $card['light'] === $l ? $tone[0].' shadow-[0_0_12px_currentColor] '.$tone[1] : 'bg-white/10' }}"></span>
            @endforeach
        </div>
        <div class="min-w-0 flex-1">
            <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-brand-300">{{ $title ?? 'Scorecard' }} · {{ $card['month']->format('F Y') }}</p>
            <p class="mt-1 text-xl font-bold {{ $tone[1] }}">{{ $lightName }} <span class="text-sm font-medium text-brand-100/70">· {{ $lightSays }}</span></p>
        </div>
        <div class="text-right">
            <p class="text-3xl font-extrabold tabular-nums text-white">{{ $card['total'] }}<span class="text-lg text-brand-100/50">/{{ $card['max'] }}</span></p>
            @if ($card['pct'] !== null)<p class="text-xs text-brand-100/60">{{ $card['pct'] }}%</p>@endif
        </div>
    </div>

    <div class="mt-5 space-y-3">
        @foreach ($card['categories'] as $key => $c)
            <div data-category="{{ $key }}">
                <div class="flex items-baseline justify-between gap-3">
                    <p class="text-sm font-semibold text-white">{{ $c['label'] }}</p>
                    <p class="text-sm font-bold tabular-nums {{ $c['score'] === null ? 'text-brand-100/40' : 'text-white' }}">
                        {{ $c['score'] === null ? '—' : $c['score'].' / '.$c['max'] }}
                    </p>
                </div>
                <div class="mt-1.5 flex gap-1">
                    @for ($i = 1; $i <= $c['max']; $i++)
                        @php
                            $dot = $c['score'] === null ? 'bg-white/5'
                                : ($i > $c['score'] ? 'bg-white/10'
                                : ($c['score'] >= 4 ? 'bg-emerald-400' : ($c['score'] >= 3 ? 'bg-amber-400' : 'bg-red-400')));
                        @endphp
                        <span class="h-2 flex-1 rounded-full {{ $dot }}"></span>
                    @endfor
                </div>
                <p class="mt-1 text-xs text-brand-100/60">{{ $c['why'] }}</p>
            </div>
        @endforeach
    </div>

    @if ($current)
        <p class="mt-5 border-t border-white/10 pt-3 text-xs text-brand-100/70">
            {{ $current['month']->format('F') }} so far:
            <strong class="text-white tabular-nums">{{ $current['total'] }}/{{ $current['max'] }}</strong>
            · {{ \App\Support\Scorecard::LIGHTS[$current['light']][0] }}
        </p>
    @endif

    <p class="mt-3 text-[11px] text-brand-100/40">From the portal's own records: timesheets, editing cards and video reviews. Green is 80% or more, amber 60%, red below. Leave, Sundays and holidays don't count against attendance.</p>
</div>
