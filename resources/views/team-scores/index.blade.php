<x-app-layout title="Team scores">
    <x-slot name="header">
        <x-page-header title="Team scores" eyebrow="Team"
                       subtitle="Each employee's traffic light: attendance, timesheet on time, delivered on time and approved first time, 5 points each. Lowest first." />
    </x-slot>

    <div class="space-y-5" x-data="{ open: null }">
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <a href="{{ route('team-scores.index', ['month' => $month->copy()->subMonth()->format('Y-m')]) }}" class="rounded-full bg-white/[0.06] px-3 py-1 font-semibold text-brand-100/80 hover:bg-white/10">← {{ $month->copy()->subMonth()->format('M') }}</a>
            <span class="px-2 text-sm font-semibold text-white">{{ $month->format('F Y') }}</span>
            @if ($month->copy()->addMonth()->lte(now()))
                <a href="{{ route('team-scores.index', ['month' => $month->copy()->addMonth()->format('Y-m')]) }}" class="rounded-full bg-white/[0.06] px-3 py-1 font-semibold text-brand-100/80 hover:bg-white/10">{{ $month->copy()->addMonth()->format('M') }} →</a>
            @endif
        </div>

        @php $dot = ['green' => 'bg-emerald-400', 'amber' => 'bg-amber-400', 'red' => 'bg-red-400', 'none' => 'bg-white/30']; @endphp
        <div class="space-y-2">
            @forelse ($cards as $row)
                @php $c = $row['card']; $u = $row['user']; @endphp
                <div class="rounded-2xl bg-white/[0.04] ring-1 ring-white/10">
                    <button type="button" @click="open = open === {{ $u->id }} ? null : {{ $u->id }}" class="flex w-full items-center gap-4 p-3 text-left sm:p-4">
                        <span class="h-4 w-4 shrink-0 rounded-full {{ $dot[$c['light']] }}"></span>
                        <x-avatar :name="$u->name" :src="$u->avatarUrl()" size="sm" />
                        <span class="min-w-0 flex-1 truncate font-semibold text-white">{{ $u->name }}</span>
                        <span class="hidden gap-4 text-xs text-brand-100/70 sm:flex">
                            @foreach ($c['categories'] as $cat)
                                <span>{{ Str::before($cat['label'], ' ') }} <strong class="tabular-nums text-white">{{ $cat['score'] ?? '—' }}</strong></span>
                            @endforeach
                        </span>
                        <span class="w-16 text-right text-lg font-bold tabular-nums text-white">{{ $c['total'] }}<span class="text-xs text-brand-100/50">/{{ $c['max'] }}</span></span>
                    </button>
                    <div x-show="open === {{ $u->id }}" x-cloak class="px-3 pb-3 sm:px-4 sm:pb-4">
                        <x-scorecard :card="$c" :title="$u->name" />
                    </div>
                </div>
            @empty
                <p class="text-sm text-brand-100/60">No employees log work yet.</p>
            @endforelse
        </div>
    </div>
</x-app-layout>
