@php
    $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
    $peak = max(1, $s['months']->max(fn ($m) => $m['summary']['present'] + $m['summary']['absent'] + $m['summary']['leave']));
    $light = ['green' => 'bg-emerald-400', 'amber' => 'bg-amber-400', 'red' => 'bg-red-400', 'none' => 'bg-white/20'];
    $role = $user->employeeRecord?->role;
@endphp
<x-app-layout :title="$user->name">
    <x-slot name="header">
        <x-page-header :title="$user->name" eyebrow="Employee details" :subtitle="$role ?: ($user->isAdmin() ? 'Admin' : 'Team member')" />
    </x-slot>

    <div class="space-y-6" data-employee-details>
        {{-- Who they are --}}
        <div class="flex flex-wrap items-center gap-5 rounded-2xl bg-gradient-to-br from-brand-500/20 to-white/[0.03] p-5 ring-1 ring-white/10 sm:p-7">
            <x-avatar :name="$user->name" :src="$user->avatarUrl()" size="lg" />
            <div class="min-w-0 flex-1 space-y-1">
                <p class="text-2xl font-bold text-white">{{ $user->name }}</p>
                <p class="text-sm text-brand-100/70">
                    {{ $role ?: ($user->isAdmin() ? 'Admin' : 'Team member') }}
                    @if ($s['joined']) · Joined {{ $s['joined']->format('j M Y') }} <span class="text-brand-100/50">({{ $s['tenure'] }})</span>@endif
                </p>
                <p class="text-sm text-brand-100/60">
                    {{ $user->email }}@if ($user->phone) · {{ $user->phone }}@endif
                    @if ($user->managers->isNotEmpty()) · Reports to {{ $user->managers->pluck('name')->implode(', ') }}@endif
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('attendance.index', ['user' => $user->id]) }}" class="rounded-md bg-white/[0.08] px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-white/15">Attendance</a>
                <a href="{{ route('users.edit', $user) }}" class="rounded-md bg-brand-400 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-brand-900 hover:bg-brand-500">Edit</a>
            </div>
        </div>

        {{-- Headline numbers --}}
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            @foreach ([
                ['Attendance', $s['rate'] !== null ? $s['rate'].'%' : '—', 'of working days present', 'text-white'],
                ['Present', $fmt($s['all']['present']), $fmt($s['thisMonth']['present']).' this month', 'text-emerald-200'],
                ['Absent', $fmt($s['all']['absent']), $fmt($s['thisMonth']['absent']).' this month', 'text-red-200'],
                ['Leave', $fmt($s['all']['leave']), $fmt($s['thisMonth']['leave']).' this month', 'text-violet-200'],
                ['Hours logged', number_format($s['hours']['total']), $s['hours']['month'].' this month', 'text-white'],
                ['Videos delivered', number_format($s['videos']['total']), $s['videos']['month'].' this month', 'text-white'],
                ['Meetings hosted', $s['meetings']['hosted'], 'started in the portal', 'text-white'],
                ['Meeting notes', $s['meetings']['notes'], 'written by them', 'text-white'],
            ] as [$label, $value, $sub, $tone])
                <div class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10 sm:p-5">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-brand-100/60">{{ $label }}</p>
                    <p class="mt-1 text-3xl font-extrabold tabular-nums sm:text-4xl {{ $tone }}">{{ $value }}</p>
                    <p class="mt-0.5 text-xs text-brand-100/50">{{ $sub }}</p>
                </div>
            @endforeach
        </div>
        <p class="-mt-3 text-xs text-brand-100/40">Attendance totals count from {{ collect([\App\Support\AttendanceBook::recordsFrom(), $s['joined']])->filter()->max()?->format('j M Y') ?? 'their first timesheet' }}, the first day the portal has records for them.</p>

        {{-- Attendance, month by month --}}
        <div class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10 sm:p-6" data-attendance-chart>
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <h3 class="text-lg font-bold text-white">Attendance by month</h3>
                <div class="flex gap-4 text-xs text-brand-100/70">
                    <span class="flex items-center gap-1.5"><i class="h-3 w-3 rounded-sm bg-emerald-400"></i>Present</span>
                    <span class="flex items-center gap-1.5"><i class="h-3 w-3 rounded-sm bg-red-400"></i>Absent</span>
                    <span class="flex items-center gap-1.5"><i class="h-3 w-3 rounded-sm bg-violet-400"></i>Leave</span>
                </div>
            </div>
            @if ($s['months']->isEmpty())
                <p class="text-sm text-brand-100/60">No attendance records yet.</p>
            @else
                <div class="overflow-x-auto">
                    <div class="flex h-72 min-w-[560px] items-end gap-3">
                        @foreach ($s['months'] as $m)
                            @php $sm = $m['summary']; @endphp
                            <div class="flex h-full flex-1 flex-col items-center justify-end gap-2" title="{{ $m['month']->format('F Y') }}: {{ $fmt($sm['present']) }} present, {{ $fmt($sm['absent']) }} absent, {{ $fmt($sm['leave']) }} leave">
                                <span class="text-sm font-bold tabular-nums text-white">{{ $fmt($sm['present']) }}</span>
                                <div class="flex w-full max-w-[56px] flex-col-reverse overflow-hidden rounded-t-lg">
                                    <div class="bg-emerald-400" style="height: {{ $sm['present'] / $peak * 210 }}px"></div>
                                    <div class="bg-violet-400" style="height: {{ $sm['leave'] / $peak * 210 }}px"></div>
                                    <div class="bg-red-400" style="height: {{ $sm['absent'] / $peak * 210 }}px"></div>
                                </div>
                                <span class="text-xs font-semibold text-brand-100/70">{{ $m['month']->format('M') }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="mt-5 overflow-x-auto">
                    <table class="w-full min-w-[560px] text-sm">
                        <thead><tr class="text-left text-[11px] uppercase tracking-wider text-brand-100/50">
                            <th class="py-2 pr-3 font-semibold">Month</th><th class="px-3 text-right font-semibold">P</th><th class="px-3 text-right font-semibold">A</th><th class="px-3 text-right font-semibold">L</th><th class="pl-3 text-right font-semibold">Present</th>
                        </tr></thead>
                        <tbody class="divide-y divide-white/5">
                            @foreach ($s['months']->reverse() as $m)
                                @php $sm = $m['summary']; $n = $sm['present'] + $sm['absent']; @endphp
                                <tr>
                                    <td class="py-2 pr-3 text-white">{{ $m['month']->format('F Y') }}</td>
                                    <td class="px-3 text-right font-semibold tabular-nums text-emerald-200">{{ $fmt($sm['present']) }}</td>
                                    <td class="px-3 text-right font-semibold tabular-nums text-red-200">{{ $fmt($sm['absent']) }}</td>
                                    <td class="px-3 text-right font-semibold tabular-nums text-violet-200">{{ $fmt($sm['leave']) }}</td>
                                    <td class="pl-3 text-right tabular-nums text-brand-100/70">{{ $n ? round($sm['present'] / $n * 100).'%' : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- Score --}}
        <div class="grid gap-4 lg:grid-cols-3">
            <div class="lg:col-span-2">
                <x-scorecard :card="$s['scorecard']" title="Score" />
            </div>
            <div class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10 sm:p-6" data-score-trend>
                <h3 class="mb-4 text-sm font-bold uppercase tracking-wider text-brand-100/70">Score by month</h3>
                <div class="space-y-3">
                    @forelse ($s['trend'] as $c)
                        <div class="flex items-center gap-3">
                            <span class="w-10 text-xs font-semibold text-brand-100/70">{{ $c['month']->format('M') }}</span>
                            <div class="h-3 flex-1 overflow-hidden rounded-full bg-white/10">
                                <div class="h-full rounded-full {{ $light[$c['light']] }}" style="width: {{ $c['pct'] ?? 0 }}%"></div>
                            </div>
                            <span class="w-12 text-right text-sm font-bold tabular-nums text-white">{{ $c['max'] ? $c['total'].'/'.$c['max'] : '—' }}</span>
                        </div>
                    @empty
                        <p class="text-sm text-brand-100/60">No months to score yet.</p>
                    @endforelse
                    <div class="flex items-center gap-3 border-t border-white/10 pt-3">
                        <span class="w-10 text-xs font-semibold text-brand-100/70">{{ $s['current']['month']->format('M') }}</span>
                        <div class="h-3 flex-1 overflow-hidden rounded-full bg-white/10">
                            <div class="h-full rounded-full opacity-60 {{ $light[$s['current']['light']] }}" style="width: {{ $s['current']['pct'] ?? 0 }}%"></div>
                        </div>
                        <span class="w-12 text-right text-sm font-bold tabular-nums text-white/70">{{ $s['current']['max'] ? $s['current']['total'].'/'.$s['current']['max'] : '—' }}</span>
                    </div>
                    <p class="text-xs text-brand-100/40">{{ $s['current']['month']->format('F') }} so far.</p>
                </div>
            </div>
        </div>

        {{-- Leave --}}
        <div class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10 sm:p-6">
            <h3 class="mb-3 text-lg font-bold text-white">Leave</h3>
            @forelse ($s['leaves'] as $l)
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-white/5 py-2 last:border-0">
                    <span class="text-sm text-white">{{ $l->from_date->format('j M Y') }}@unless ($l->from_date->eq($l->to_date)) – {{ $l->to_date->format('j M Y') }}@endunless</span>
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ ['approved' => 'bg-emerald-400/15 text-emerald-200', 'pending' => 'bg-amber-400/15 text-amber-200'][$l->status] ?? 'bg-white/10 text-brand-100/70' }}">{{ ucfirst($l->status) }}</span>
                </div>
            @empty
                <p class="text-sm text-brand-100/60">No leave taken.</p>
            @endforelse
        </div>
    </div>
</x-app-layout>
