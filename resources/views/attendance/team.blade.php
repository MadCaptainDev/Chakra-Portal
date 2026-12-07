@php
    use App\Models\Leave;
    use App\Support\AttendanceBook as Book;
    $daysInMonth = $grid->first()['days'] ?? collect();
    $cell = [
        'present' => 'bg-emerald-500/80 text-white', 'sunday_worked' => 'bg-sky-500/80 text-white', 'holiday_worked' => 'bg-sky-500/80 text-white',
        'absent' => 'bg-red-500/80 text-white', 'leave' => 'bg-violet-500/80 text-white', 'half_leave' => 'bg-violet-400/60 text-white', 'comp_off' => 'bg-violet-500/80 text-white',
        'holiday' => 'bg-white/20 text-white/80', 'weekly_off' => 'bg-white/[0.04]', 'today' => 'bg-amber-400/30 ring-1 ring-amber-300', 'upcoming' => 'bg-white/[0.03]',
        'not_joined' => 'bg-transparent', 'no_record' => 'bg-transparent',
    ];
@endphp
<x-app-layout title="Team attendance">
    <x-slot name="header">
        <x-page-header title="Attendance" eyebrow="Team"
                       subtitle="Present means a timesheet was logged or they tapped I'm in. Sundays and holidays are off.">
            <x-slot name="actions">
                <x-btn :href="route('holidays.index')" variant="secondary" icon="calendar">Holidays</x-btn>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="space-y-5">
        @if (session('status'))
            <p class="rounded-lg bg-emerald-400/10 px-3 py-2 text-sm text-emerald-200 ring-1 ring-emerald-400/20">{{ session('status') }}</p>
        @endif

        {{-- Today: one slim strip --}}
        <div class="flex flex-wrap items-center gap-x-5 gap-y-2 rounded-xl bg-white/[0.04] px-4 py-2.5 ring-1 ring-white/10" data-today-strip>
            <span class="text-[11px] font-semibold uppercase tracking-[0.16em] text-brand-300">Today</span>
            @foreach ($grid as $row)
                @php $t = $row['today']; $log = $todayLogs->get($row['user']->id); @endphp
                <span class="inline-flex items-center gap-1.5 text-sm" title="{{ Book::STATUS[$t['status']][0] }}">
                    <span class="h-2.5 w-2.5 rounded-full {{ $t['status'] === 'today' ? 'bg-white/25' : Book::STATUS[$t['status']][1] }}"></span>
                    <span class="text-white">{{ Str::before($row['user']->name, ' ') }}</span>
                    <span class="text-xs text-brand-100/60">{{ $log?->in_at ? $log->in_at->format('g:i').($log->out_at ? '–'.$log->out_at->format('g:i') : '') : ($t['status'] === 'today' ? 'not in' : (Book::LETTER[$t['status']] ?: Book::STATUS[$t['status']][0])) }}</span>
                </span>
            @endforeach
        </div>

        {{-- Waiting for approval --}}
        @foreach ($pending as $l)
            <div class="flex flex-wrap items-center gap-3 rounded-xl bg-amber-400/10 px-4 py-3 text-sm ring-1 ring-amber-400/30">
                <span class="min-w-0 flex-1 text-white"><strong>{{ $l->user->name }}</strong> asked for {{ strtolower($l->label()) }}{{ $l->half_day ? ' (half day)' : '' }}
                    · {{ $l->from_date->format('D j M') }}{{ $l->days() > 1 ? ' – '.$l->to_date->format('D j M').' ('.$l->days().' days)' : '' }}
                    @if ($l->reason)<span class="text-brand-100/70">· {{ $l->reason }}</span>@endif</span>
                @foreach ([Leave::APPROVED => ['Approve', 'bg-emerald-500 text-white'], Leave::REJECTED => ['Reject', 'bg-white/10 text-brand-100']] as $d => [$t, $c])
                    <form method="POST" action="{{ route('attendance.leave.decide', $l) }}">@csrf<input type="hidden" name="decision" value="{{ $d }}">
                        <button class="rounded-md px-3 py-1.5 text-xs font-semibold {{ $c }}">{{ $t }}</button></form>
                @endforeach
            </div>
        @endforeach

        {{-- The month --}}
        <div class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10 sm:p-6">
            <div class="mb-5 flex flex-wrap items-center gap-3">
                <a href="{{ route('attendance.team', ['month' => $month->copy()->subMonth()->format('Y-m')]) }}" class="flex h-9 w-9 items-center justify-center rounded-full bg-white/[0.06] text-brand-100/80 hover:bg-white/10">←</a>
                <h3 class="min-w-[9rem] text-center text-xl font-bold text-white">{{ $month->format('F Y') }}</h3>
                <a href="{{ route('attendance.team', ['month' => $month->copy()->addMonth()->format('Y-m')]) }}" class="flex h-9 w-9 items-center justify-center rounded-full bg-white/[0.06] text-brand-100/80 hover:bg-white/10">→</a>
                <div class="ml-auto flex flex-wrap gap-x-4 gap-y-1 text-xs text-brand-100/70">
                    @foreach (['present' => 'Present', 'absent' => 'Absent', 'leave' => 'Leave', 'sunday_worked' => 'Worked Sunday / holiday', 'holiday' => 'Holiday'] as $s => $t)
                        <span class="inline-flex items-center gap-1.5"><span class="inline-flex h-4 w-4 items-center justify-center rounded text-[9px] font-bold {{ $cell[$s] }}">{{ Book::LETTER[$s] }}</span>{{ $t }}</span>
                    @endforeach
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[900px] border-separate" style="border-spacing: 3px">
                    <thead>
                        <tr>
                            <th class="w-40 pb-1 text-left"></th>
                            @foreach ($daysInMonth as $d)
                                <th class="pb-1 text-center font-normal leading-tight {{ $d['date']->isSunday() ? 'text-brand-100/30' : 'text-brand-100/70' }} {{ $d['date']->isToday() ? 'text-amber-200' : '' }}">
                                    <span class="block text-[10px] uppercase">{{ substr($d['date']->format('D'), 0, 1) }}</span>
                                    <span class="block text-xs font-semibold">{{ $d['date']->day }}</span>
                                </th>
                            @endforeach
                            <th class="w-12 pb-1 text-center text-xs font-bold text-emerald-300">P</th>
                            <th class="w-12 pb-1 text-center text-xs font-bold text-red-300">A</th>
                            <th class="w-12 pb-1 text-center text-xs font-bold text-violet-300">L</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($grid as $row)
                            <tr>
                                <td class="pr-3">
                                    <a href="{{ route('users.show', $row['user']) }}" class="flex items-center gap-2 hover:text-brand-200">
                                        <x-avatar :name="$row['user']->name" :src="$row['user']->avatarUrl()" size="sm" />
                                        <span class="truncate text-sm font-semibold text-white">{{ $row['user']->name }}</span>
                                    </a>
                                </td>
                                @foreach ($row['days'] as $d)
                                    <td class="h-10 rounded-md text-center align-middle text-xs font-bold {{ $cell[$d['status']] }} {{ $d['pending'] ? 'outline outline-2 outline-amber-300' : '' }}"
                                        title="{{ $row['user']->name }} · {{ $d['date']->format('D j M') }} · {{ Book::STATUS[$d['status']][0] }}{{ $d['leave']?->reason ? ' · '.$d['leave']->reason : '' }}{{ $d['holiday'] ? ' · '.$d['holiday'] : '' }}{{ $d['in_at'] ? ' · in '.$d['in_at']->format('g:i A') : '' }}{{ $d['minutes'] ? ' · '.\App\Models\TimesheetEntry::formatMinutes($d['minutes']).' logged' : '' }}">
                                        {{ Book::LETTER[$d['status']] }}
                                    </td>
                                @endforeach
                                <td class="text-center text-lg font-bold tabular-nums text-emerald-200">{{ $row['summary']['present'] }}</td>
                                <td class="text-center text-lg font-bold tabular-nums text-red-200">{{ $row['summary']['absent'] }}</td>
                                <td class="text-center text-lg font-bold tabular-nums text-violet-200">{{ rtrim(rtrim(number_format($row['summary']['leave'], 1), '0'), '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="grid gap-5 lg:grid-cols-2">
            <form method="POST" action="{{ route('attendance.leave.add') }}" class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10 sm:p-5">
                @csrf
                <h3 class="mb-3 font-semibold text-white">Add leave</h3>
                <div class="grid grid-cols-2 gap-2">
                    <select name="user_id" class="rounded-md border-white/15 bg-white/5 text-sm text-white">@foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
                    <select name="kind" class="rounded-md border-white/15 bg-white/5 text-sm text-white">@foreach (\Illuminate\Support\Arr::except(Leave::KINDS, ['comp_off']) as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    <input type="date" name="from_date" required class="rounded-md border-white/15 bg-white/5 text-sm text-white">
                    <input type="date" name="to_date" class="rounded-md border-white/15 bg-white/5 text-sm text-white">
                    <input type="text" name="reason" placeholder="Reason" class="col-span-2 rounded-md border-white/15 bg-white/5 text-sm text-white">
                </div>
                <button class="mt-3 rounded-md bg-brand-400 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-brand-900 hover:bg-brand-500">Add leave</button>
            </form>

            <form method="POST" x-data="{ u: '{{ $people->first()?->id }}' }" :action="'{{ url('attendance/team') }}/' + u + '/mark'" class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10 sm:p-5">
                @csrf
                <h3 class="mb-3 font-semibold text-white">Mark present</h3>
                <p class="mb-3 text-xs text-brand-100/60">For someone who worked but forgot to log.</p>
                <div class="grid grid-cols-2 gap-2">
                    <select x-model="u" class="rounded-md border-white/15 bg-white/5 text-sm text-white">@foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
                    <input type="date" name="day" required max="{{ today()->toDateString() }}" class="rounded-md border-white/15 bg-white/5 text-sm text-white">
                    <select name="present" class="col-span-2 rounded-md border-white/15 bg-white/5 text-sm text-white"><option value="1">Present</option><option value="0">Clear a mark</option></select>
                </div>
                <button class="mt-3 rounded-md bg-brand-400 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-brand-900 hover:bg-brand-500">Save</button>
            </form>
        </div>

        @if ($recent->isNotEmpty())
            <div class="rounded-2xl bg-white/[0.04] ring-1 ring-white/10">
                <h3 class="p-4 font-semibold text-white sm:px-5">Recent leave</h3>
                @foreach ($recent as $l)
                    <div class="flex flex-wrap items-center gap-3 border-t border-white/5 px-4 py-2.5 text-sm sm:px-5">
                        <span class="min-w-0 flex-1 text-white">{{ $l->user->name }} · {{ $l->label() }} <span class="text-xs text-brand-100/60">{{ $l->from_date->format('j M') }}{{ $l->days() > 1 ? ' – '.$l->to_date->format('j M Y').' ('.$l->days().' days)' : ' '.$l->from_date->format('Y') }}{{ $l->reason ? ' · '.$l->reason : '' }}</span></span>
                        <span class="text-xs {{ $l->status === 'approved' ? 'text-emerald-200' : 'text-red-200' }}">{{ ucfirst($l->status) }}</span>
                        <form method="POST" action="{{ route('attendance.leave.cancel', $l) }}" onsubmit="return confirm('Remove this leave?')">@csrf @method('DELETE')<button class="text-xs text-brand-100/50 hover:text-red-200">Remove</button></form>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-app-layout>
