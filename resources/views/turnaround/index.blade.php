@php
    use App\Support\Turnaround;

    $stageKeys = array_keys(Turnaround::STAGES);
    $slowest = collect($stageKeys)->sortByDesc(fn ($k) => $summary[$k]['median'] ?? -1)->first();
    $stageTone = [
        'No cut yet' => 'bg-white/10 text-brand-100/80',
        'Cut waiting for review' => 'bg-sky-400/15 text-sky-200',
        'Changes asked' => 'bg-amber-400/15 text-amber-200',
        'Approved, not posted' => 'bg-emerald-400/15 text-emerald-200',
    ];
@endphp

<x-app-layout title="Shoot to posted">
    <x-slot name="header">
        <x-page-header title="Shoot to posted" eyebrow="Content"
                       subtitle="How long reels and posts take at each step, from the portal's own dates. Middle value (median), so one stuck video does not skew it." />
    </x-slot>

    <div class="space-y-6">
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <span class="text-brand-100/60">Videos posted in the last</span>
            @foreach ([7, 30, 90] as $d)
                <a href="{{ route('turnaround.index', ['days' => $d]) }}"
                   class="rounded-full px-3 py-1 font-semibold {{ $days === $d ? 'bg-brand-400 text-brand-900' : 'bg-white/[0.06] text-brand-100/80 hover:bg-white/10' }}">{{ $d }} days</a>
            @endforeach
            <span class="ml-auto text-brand-100/60">{{ $videos->count() }} posted</span>
        </div>

        {{-- The pipeline --}}
        <div class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10 sm:p-6">
            <div class="grid gap-3 sm:grid-cols-4">
                @foreach ($stageKeys as $key)
                    @php $s = $summary[$key]; $isSlowest = $key === $slowest && $s['median'] !== null; @endphp
                    <div class="rounded-xl p-4 ring-1 {{ $isSlowest ? 'bg-red-400/10 ring-red-400/30' : 'bg-white/[0.03] ring-white/10' }}" data-stage="{{ $key }}">
                        <p class="text-xs font-semibold text-brand-100/70">{{ $s['label'] }}</p>
                        <p class="mt-1 text-3xl font-bold tabular-nums text-white">{{ Turnaround::human($s['median']) }}</p>
                        <p class="mt-1 text-[11px] text-brand-100/50">
                            @if ($isSlowest) <span class="font-semibold text-red-200">Slowest step</span> · @endif
                            from {{ $s['count'] }} {{ Str::plural('video', $s['count']) }}
                        </p>
                    </div>
                @endforeach
            </div>
            <div class="mt-4 flex flex-wrap gap-x-8 gap-y-1 text-sm text-brand-100/80">
                <span>Shoot → posted: <strong class="text-white tabular-nums">{{ Turnaround::human($summary['shoot_total']['median']) }}</strong></span>
                <span>On editor's board → posted: <strong class="text-white tabular-nums">{{ Turnaround::human($summary['total']['median']) }}</strong></span>
            </div>
        </div>

        {{-- Stuck now --}}
        <div class="rounded-2xl bg-white/[0.04] ring-1 ring-white/10">
            <div class="flex items-baseline justify-between p-4 sm:px-6">
                <h3 class="font-semibold text-white">Not posted yet</h3>
                <span class="text-xs text-brand-100/60">{{ $waiting->count() }} · longest wait first</span>
            </div>
            @forelse ($waiting->take(30) as $w)
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-white/5 px-4 py-2.5 text-sm sm:px-6">
                    <span class="min-w-0 flex-1 truncate text-white">{{ $w['title'] }}</span>
                    <span class="text-xs text-brand-100/60">{{ $w['editor'] ?: 'No editor' }}</span>
                    <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $stageTone[$w['stage']] ?? 'bg-white/10' }}">{{ $w['stage'] }}</span>
                    <span class="w-14 text-right font-semibold tabular-nums {{ ($w['waiting_hours'] ?? 0) >= 48 ? 'text-red-200' : 'text-brand-100/80' }}">{{ Turnaround::human($w['waiting_hours']) }}</span>
                </div>
            @empty
                <p class="border-t border-white/5 px-4 py-6 text-sm text-brand-100/60 sm:px-6">Nothing waiting. Every card is posted.</p>
            @endforelse
        </div>

        {{-- By editor / by client --}}
        <div class="grid gap-6 lg:grid-cols-2">
            @foreach (['By editor' => $editors, 'By client' => $clients] as $heading => $rows)
                <div class="overflow-x-auto rounded-2xl bg-white/[0.04] ring-1 ring-white/10">
                    <h3 class="p-4 font-semibold text-white sm:px-6">{{ $heading }}</h3>
                    <table class="w-full text-sm">
                        <thead class="text-left text-[11px] uppercase tracking-wider text-brand-100/50">
                            <tr>
                                <th class="px-4 py-2 sm:pl-6"></th>
                                <th class="px-2 py-2 text-right">Videos</th>
                                <th class="px-2 py-2 text-right">Shoot→board</th>
                                <th class="px-2 py-2 text-right">→ cut</th>
                                <th class="px-2 py-2 text-right">→ approved</th>
                                <th class="px-2 py-2 text-right">→ posted</th>
                                <th class="px-4 py-2 text-right sm:pr-6">Board→posted</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rows as $r)
                                <tr class="border-t border-white/5">
                                    <td class="px-4 py-2 text-white sm:pl-6">{{ $r['name'] }}</td>
                                    <td class="px-2 py-2 text-right tabular-nums text-brand-100/70">{{ $r['videos'] }}</td>
                                    @foreach ($stageKeys as $key)
                                        <td class="px-2 py-2 text-right tabular-nums text-brand-100/80">{{ Turnaround::human($r['stages'][$key]['median']) }}</td>
                                    @endforeach
                                    <td class="px-4 py-2 text-right font-semibold tabular-nums text-white sm:pr-6">{{ Turnaround::human($r['stages']['total']['median']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="px-4 py-6 text-brand-100/60 sm:px-6">No videos posted in this period.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endforeach
        </div>
    </div>
</x-app-layout>
