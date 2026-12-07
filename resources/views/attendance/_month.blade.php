{{-- One person's month as Mon-Sun rows: big coloured days with their letter. --}}
@php
    use App\Support\AttendanceBook as Book;
    $pad = $month->copy()->startOfMonth()->dayOfWeekIso - 1;
    $cell = [
        'present' => 'bg-emerald-500/80', 'sunday_worked' => 'bg-sky-500/80', 'holiday_worked' => 'bg-sky-500/80',
        'absent' => 'bg-red-500/80', 'leave' => 'bg-violet-500/80', 'half_leave' => 'bg-violet-400/60', 'comp_off' => 'bg-violet-500/80',
        'holiday' => 'bg-white/20', 'weekly_off' => 'bg-white/[0.04]', 'today' => 'bg-amber-400/25 ring-2 ring-amber-300', 'upcoming' => 'bg-white/[0.03]',
        'not_joined' => 'bg-transparent ring-1 ring-white/5', 'no_record' => 'bg-transparent ring-1 ring-white/5',
    ];
@endphp
<div class="grid grid-cols-7 gap-2">
    @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $w)
        <div class="pb-1 text-center text-[11px] font-semibold uppercase tracking-wider text-brand-100/50">{{ $w }}</div>
    @endforeach
    @for ($i = 0; $i < $pad; $i++)<div></div>@endfor
    @foreach ($days as $d)
        @php $label = $d['status'] === 'holiday' ? $d['holiday'] : ($d['status'] === 'leave' ? $d['leave']->label() : Book::STATUS[$d['status']][0]); @endphp
        <div class="flex min-h-[78px] flex-col rounded-xl p-2 sm:min-h-[92px] {{ $cell[$d['status']] }}"
             title="{{ $d['date']->format('D j M') }} · {{ $label }}{{ $d['leave']?->reason ? ' · '.$d['leave']->reason : '' }}"
             data-day="{{ $d['date']->toDateString() }}" data-status="{{ $d['status'] }}">
            <div class="flex items-start justify-between">
                <span class="text-sm font-bold text-white">{{ $d['date']->day }}</span>
                <span class="text-lg font-extrabold leading-none text-white/90">{{ Book::LETTER[$d['status']] }}</span>
            </div>
            <p class="mt-auto truncate text-[11px] leading-tight text-white/80">{{ in_array($d['status'], ['upcoming', 'weekly_off', 'not_joined', 'no_record'], true) ? '' : $label }}</p>
            @if ($d['in_at'])
                <p class="text-[11px] leading-tight text-white/70">{{ $d['in_at']->format('g:i') }}{{ $d['out_at'] ? '–'.$d['out_at']->format('g:i') : '' }}</p>
            @elseif ($d['minutes'])
                <p class="text-[11px] leading-tight text-white/70">{{ \App\Models\TimesheetEntry::formatMinutes($d['minutes']) }}</p>
            @endif
            @if ($d['pending'])<p class="text-[11px] font-semibold leading-tight text-amber-200">Leave asked</p>@endif
        </div>
    @endforeach
</div>
