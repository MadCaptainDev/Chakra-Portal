@php use App\Models\Leave; use App\Support\AttendanceBook; @endphp
<x-app-layout title="Team attendance">
    <x-slot name="header">
        <x-page-header title="Team attendance" eyebrow="Team"
                       subtitle="Live from timesheets and I'm-in taps. Approve leave, add holidays, set joining dates." />
    </x-slot>

    <div class="space-y-6">
        @if (session('status'))
            <p class="rounded-lg bg-emerald-400/10 px-3 py-2 text-sm text-emerald-200 ring-1 ring-emerald-400/20">{{ session('status') }}</p>
        @endif

        {{-- Waiting for approval --}}
        @if ($pending->isNotEmpty())
            <div class="rounded-2xl bg-amber-400/10 ring-1 ring-amber-400/30">
                <h3 class="p-4 font-semibold text-white sm:px-6">Waiting for approval</h3>
                @foreach ($pending as $l)
                    <div class="flex flex-wrap items-center gap-3 border-t border-white/10 px-4 py-3 text-sm sm:px-6">
                        <span class="min-w-0 flex-1 text-white"><strong>{{ $l->user->name }}</strong> · {{ $l->label() }}{{ $l->half_day ? ' (half day)' : '' }}
                            <span class="block text-xs text-brand-100/70">{{ $l->from_date->format('D j M') }}{{ $l->days() > 1 ? ' – '.$l->to_date->format('D j M').' · '.$l->days().' days' : '' }}{{ $l->reason ? ' · '.$l->reason : '' }}{{ $l->kind === 'comp_off' ? ' · balance '.AttendanceBook::compOff($l->user)['balance'] : '' }}</span></span>
                        @foreach ([Leave::APPROVED => ['Approve', 'bg-emerald-500 text-white'], Leave::REJECTED => ['Reject', 'bg-white/10 text-brand-100']] as $d => [$t, $c])
                            <form method="POST" action="{{ route('attendance.leave.decide', $l) }}">@csrf<input type="hidden" name="decision" value="{{ $d }}">
                                <button class="rounded-md px-3 py-1.5 text-xs font-semibold {{ $c }}">{{ $t }}</button></form>
                        @endforeach
                    </div>
                @endforeach
            </div>
        @endif

        {{-- Today --}}
        <div class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10 sm:p-6">
            <h3 class="mb-3 font-semibold text-white">Today · {{ today()->format('l j M') }}</h3>
            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($grid as $row)
                    @php $d = $row['days']->get(today()->toDateString()); $log = $todayLogs->get($row['user']->id); [$label, $bg] = AttendanceBook::STATUS[$d['status'] ?? 'upcoming']; @endphp
                    <div class="flex items-center gap-3 rounded-xl bg-white/[0.03] p-3 ring-1 ring-white/10">
                        <span class="h-3 w-3 rounded-full {{ $d['status'] === 'today' ? 'bg-white/20' : $bg }}"></span>
                        <span class="min-w-0 flex-1 truncate text-sm text-white">{{ $row['user']->name }}</span>
                        <span class="text-xs text-brand-100/70">{{ $log?->in_at ? 'In '.$log->in_at->format('g:i A').($log->out_at ? ' · out '.$log->out_at->format('g:i A') : '') : ($d['status'] === 'today' ? 'Not in yet' : $label) }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Month grid --}}
        <div class="overflow-x-auto rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10 sm:p-6">
            <div class="mb-4 flex items-center gap-3">
                <a href="{{ route('attendance.team', ['month' => $month->copy()->subMonth()->format('Y-m')]) }}" class="rounded-full bg-white/[0.06] px-3 py-1 text-xs font-semibold text-brand-100/80">←</a>
                <h3 class="font-semibold text-white">{{ $month->format('F Y') }}</h3>
                <a href="{{ route('attendance.team', ['month' => $month->copy()->addMonth()->format('Y-m')]) }}" class="rounded-full bg-white/[0.06] px-3 py-1 text-xs font-semibold text-brand-100/80">→</a>
                <span class="ml-auto flex flex-wrap gap-3 text-[11px] text-brand-100/60">
                    @foreach (['present', 'absent', 'leave', 'comp_off', 'sunday_worked', 'weekly_off', 'holiday'] as $s)
                        <span class="inline-flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-full {{ AttendanceBook::STATUS[$s][1] }}"></span>{{ Str::before(AttendanceBook::STATUS[$s][0], ' (') }}</span>
                    @endforeach
                </span>
            </div>
            <table class="w-full text-xs">
                <thead><tr>
                    <th class="sticky left-0 bg-brand-900 pr-3 text-left font-semibold text-brand-100/60"></th>
                    @foreach ($grid->first()['days'] ?? [] as $d)
                        <th class="px-0.5 pb-1 text-center font-normal {{ $d['date']->isSunday() ? 'text-brand-100/30' : 'text-brand-100/60' }}">{{ $d['date']->day }}</th>
                    @endforeach
                    <th class="pl-3 text-right font-semibold text-brand-100/60">P</th><th class="pl-2 text-right font-semibold text-brand-100/60">A</th><th class="pl-2 text-right font-semibold text-brand-100/60">L</th><th class="pl-2 text-right font-semibold text-brand-100/60">Comp</th>
                </tr></thead>
                <tbody>
                    @foreach ($grid as $row)
                        <tr class="border-t border-white/5">
                            <td class="sticky left-0 whitespace-nowrap bg-brand-900 py-1.5 pr-3"><a href="{{ route('attendance.index', ['user' => $row['user']->id, 'month' => $month->format('Y-m')]) }}" class="font-semibold text-white hover:text-brand-200">{{ $row['user']->name }}</a></td>
                            @foreach ($row['days'] as $d)
                                <td class="px-0.5 py-1.5 text-center" title="{{ $d['date']->format('D j M') }} · {{ AttendanceBook::STATUS[$d['status']][0] ?: '' }}{{ $d['leave']?->reason ? ' · '.$d['leave']->reason : '' }}">
                                    <span class="mx-auto block h-3.5 w-3.5 rounded {{ AttendanceBook::STATUS[$d['status']][1] }} {{ $d['pending'] ? 'ring-2 ring-amber-300' : '' }}"></span>
                                </td>
                            @endforeach
                            <td class="pl-3 text-right tabular-nums text-emerald-200">{{ $row['summary']['present'] }}</td>
                            <td class="pl-2 text-right tabular-nums text-red-200">{{ $row['summary']['absent'] }}</td>
                            <td class="pl-2 text-right tabular-nums text-violet-200">{{ $row['summary']['leave'] + $row['summary']['comp_off'] }}</td>
                            <td class="pl-2 text-right tabular-nums text-sky-200" title="earned {{ $row['comp']['earned'] }}, taken {{ $row['comp']['used'] }}">{{ $row['comp']['balance'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="grid gap-6 lg:grid-cols-3">
            {{-- Add leave for someone --}}
            <form method="POST" action="{{ route('attendance.leave.add') }}" class="space-y-2 rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10">
                @csrf
                <h3 class="font-semibold text-white">Add leave (approved)</h3>
                <select name="user_id" class="block w-full rounded-md border-white/15 bg-white/5 text-sm text-white">@foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
                <select name="kind" class="block w-full rounded-md border-white/15 bg-white/5 text-sm text-white">@foreach (Leave::KINDS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                <div class="grid grid-cols-2 gap-2">
                    <input type="date" name="from_date" required class="rounded-md border-white/15 bg-white/5 text-sm text-white">
                    <input type="date" name="to_date" class="rounded-md border-white/15 bg-white/5 text-sm text-white">
                </div>
                <input type="text" name="reason" placeholder="Reason" class="block w-full rounded-md border-white/15 bg-white/5 text-sm text-white">
                <button class="rounded-md bg-brand-400 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-brand-900">Add</button>
            </form>

            {{-- Holidays --}}
            <div class="space-y-2 rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10">
                <h3 class="font-semibold text-white">Holidays</h3>
                <form method="POST" action="{{ route('attendance.holiday') }}" class="flex gap-2">@csrf
                    <input type="date" name="day" required class="w-36 rounded-md border-white/15 bg-white/5 text-sm text-white">
                    <input type="text" name="name" required placeholder="Pongal" class="min-w-0 flex-1 rounded-md border-white/15 bg-white/5 text-sm text-white">
                    <button class="rounded-md bg-brand-400 px-3 text-xs font-semibold text-brand-900">Add</button>
                </form>
                @foreach ($holidays as $h)
                    <div class="flex items-center justify-between text-sm"><span class="text-white">{{ $h->day->format('D j M Y') }} <span class="text-brand-100/60">· {{ $h->name }}</span></span>
                        <form method="POST" action="{{ route('attendance.holiday.remove', $h) }}">@csrf @method('DELETE')<button class="text-xs text-brand-100/50 hover:text-red-200">Remove</button></form></div>
                @endforeach
            </div>

            {{-- Joining dates + mark present --}}
            <div class="space-y-3 rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10">
                <h3 class="font-semibold text-white">Joining dates</h3>
                @foreach ($grid as $row)
                    <form method="POST" action="{{ route('attendance.joined', $row['user']) }}" class="flex items-center gap-2 text-sm">@csrf
                        <span class="min-w-0 flex-1 truncate text-white">{{ $row['user']->name }}</span>
                        <input type="date" name="joined_on" value="{{ $row['user']->joined_on ? \Illuminate\Support\Carbon::parse($row['user']->joined_on)->toDateString() : '' }}" placeholder="{{ $row['joined']?->toDateString() }}" class="w-36 rounded-md border-white/15 bg-white/5 text-xs text-white">
                        <button class="text-xs font-semibold text-brand-300">Save</button>
                    </form>
                @endforeach
                <h3 class="pt-2 font-semibold text-white">Mark present</h3>
                <form method="POST" x-data="{ u: '{{ $people->first()?->id }}' }" :action="'{{ url('attendance/team') }}/' + u + '/mark'" class="flex flex-wrap items-center gap-2">@csrf
                    <select x-model="u" class="rounded-md border-white/15 bg-white/5 text-xs text-white">@foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
                    <input type="date" name="day" required max="{{ today()->toDateString() }}" class="w-36 rounded-md border-white/15 bg-white/5 text-xs text-white">
                    <select name="present" class="rounded-md border-white/15 bg-white/5 text-xs text-white"><option value="1">Present</option><option value="0">Clear mark</option></select>
                    <button class="text-xs font-semibold text-brand-300">Save</button>
                </form>
            </div>
        </div>

        @if ($recent->isNotEmpty())
            <div class="rounded-2xl bg-white/[0.04] ring-1 ring-white/10">
                <h3 class="p-4 font-semibold text-white sm:px-6">Recent leave</h3>
                @foreach ($recent as $l)
                    <div class="flex flex-wrap items-center gap-3 border-t border-white/5 px-4 py-2 text-sm sm:px-6">
                        <span class="min-w-0 flex-1 text-white">{{ $l->user->name }} · {{ $l->label() }} <span class="text-xs text-brand-100/60">{{ $l->from_date->format('j M') }}{{ $l->days() > 1 ? ' – '.$l->to_date->format('j M Y').' ('.$l->days().' days)' : '' }}{{ $l->reason ? ' · '.$l->reason : '' }}</span></span>
                        <span class="text-xs {{ $l->status === 'approved' ? 'text-emerald-200' : 'text-red-200' }}">{{ ucfirst($l->status) }}</span>
                        <form method="POST" action="{{ route('attendance.leave.cancel', $l) }}" onsubmit="return confirm('Remove this leave?')">@csrf @method('DELETE')<button class="text-xs text-brand-100/50 hover:text-red-200">Remove</button></form>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-app-layout>
