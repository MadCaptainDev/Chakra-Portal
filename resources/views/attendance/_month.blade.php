{{-- A month as Mon-Sun rows, each day coloured by its attendance status. --}}
@php
    use App\Support\AttendanceBook;
    $first = $month->copy()->startOfMonth();
    $pad = ($first->dayOfWeekIso - 1);
@endphp
<div class="grid grid-cols-7 gap-1.5 text-center text-[11px]">
    @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $w)
        <div class="pb-1 font-semibold uppercase tracking-wider text-brand-100/50">{{ $w }}</div>
    @endforeach
    @for ($i = 0; $i < $pad; $i++)<div></div>@endfor
    @foreach ($days as $d)
        @php [$label, $bg, $text] = AttendanceBook::STATUS[$d['status']]; @endphp
        <div class="relative min-h-[64px] rounded-lg p-1.5 text-left ring-1 ring-white/10 {{ $d['date']->isToday() ? 'ring-2 ring-brand-300' : '' }} bg-white/[0.03]"
             title="{{ $d['date']->format('D j M') }} · {{ $label }}{{ $d['minutes'] ? ' · '.\App\Models\TimesheetEntry::formatMinutes($d['minutes']).' logged' : '' }}{{ $d['in_at'] ? ' · in '.$d['in_at']->format('g:i A') : '' }}{{ $d['out_at'] ? ' · out '.$d['out_at']->format('g:i A') : '' }}"
             data-day="{{ $d['date']->toDateString() }}" data-status="{{ $d['status'] }}">
            <div class="flex items-center justify-between">
                <span class="font-semibold text-white">{{ $d['date']->day }}</span>
                <span class="h-2.5 w-2.5 rounded-full {{ $bg }}"></span>
            </div>
            <p class="mt-1 line-clamp-2 leading-tight {{ $text }}">{{ $label }}</p>
            @if ($d['in_at'])
                <p class="leading-tight text-brand-100/50">{{ $d['in_at']->format('g:i') }}{{ $d['out_at'] ? '–'.$d['out_at']->format('g:i') : '' }}</p>
            @elseif ($d['minutes'])
                <p class="leading-tight text-brand-100/50">{{ \App\Models\TimesheetEntry::formatMinutes($d['minutes']) }}</p>
            @endif
            @if ($d['pending'])
                <p class="leading-tight text-amber-200">Leave asked</p>
            @endif
        </div>
    @endforeach
</div>
