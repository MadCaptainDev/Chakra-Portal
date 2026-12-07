@php use App\Models\Leave; use App\Models\AttendanceLog; @endphp
<x-app-layout title="Attendance">
    <x-slot name="header">
        <x-page-header :title="$viewingOther ? $user->name.' · Attendance' : 'My attendance'" eyebrow="Team"
                       subtitle="A day with a timesheet entry is a present day. Sunday is the weekly off; working a Sunday or holiday earns a comp off." />
    </x-slot>

    <div class="space-y-6">
        @if (session('status'))
            <p class="rounded-lg bg-emerald-400/10 px-3 py-2 text-sm text-emerald-200 ring-1 ring-emerald-400/20">{{ session('status') }}</p>
        @endif

        @unless ($viewingOther)
            {{-- Log attendance --}}
            <div class="flex flex-wrap items-center gap-4 rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10 sm:p-6" data-log-attendance>
                <div class="min-w-0 flex-1">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-brand-300">Today · {{ today()->format('l j M') }}</p>
                    <p class="mt-1 text-sm text-brand-100/80">
                        @if ($today?->out_at)
                            In at <strong class="text-white">{{ $today->in_at->format('g:i A') }}</strong>, out at <strong class="text-white">{{ $today->out_at->format('g:i A') }}</strong>.
                        @elseif ($today?->in_at)
                            You marked in at <strong class="text-white">{{ $today->in_at->format('g:i A') }}</strong> ({{ AttendanceLog::PLACES[$today->where] ?? 'Office' }}).
                        @else
                            Not marked in yet. Logging a timesheet entry also counts as present.
                        @endif
                    </p>
                </div>
                @if (! $today?->in_at)
                    <form method="POST" action="{{ route('attendance.tap') }}" class="flex items-center gap-2">
                        @csrf <input type="hidden" name="action" value="in">
                        <select name="where" class="rounded-md border-white/15 bg-white/5 text-sm text-white">
                            @foreach (AttendanceLog::PLACES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                        </select>
                        <button class="min-h-[44px] rounded-md bg-emerald-500 px-5 text-xs font-semibold uppercase tracking-widest text-white hover:bg-emerald-400">I'm in</button>
                    </form>
                @elseif (! $today->out_at)
                    <form method="POST" action="{{ route('attendance.tap') }}">
                        @csrf <input type="hidden" name="action" value="out">
                        <button class="min-h-[44px] rounded-md bg-brand-400 px-5 text-xs font-semibold uppercase tracking-widest text-brand-900 hover:bg-brand-500">I'm leaving</button>
                    </form>
                @endif
            </div>
        @endunless

        {{-- Summary --}}
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
            @foreach ([['Present', $summary['present'], 'text-emerald-200'], ['Absent', $summary['absent'], 'text-red-200'], ['Leave', $summary['leave'], 'text-violet-200'], ['Comp off taken', $summary['comp_off'], 'text-teal-200'], ['Comp off balance', $compOff['balance'], 'text-sky-200']] as [$l, $v, $c])
                <div class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-brand-100/60">{{ $l }}</p>
                    <p class="mt-1 text-3xl font-bold tabular-nums {{ $c }}">{{ rtrim(rtrim(number_format($v, 1), '0'), '.') }}</p>
                </div>
            @endforeach
        </div>
        <p class="-mt-3 text-xs text-brand-100/50">Comp off: {{ $compOff['earned'] }} earned (Sundays/holidays worked) − {{ rtrim(rtrim(number_format($compOff['used'], 1), '0'), '.') }} taken. Joined {{ $joined?->format('j M Y') ?? '—' }}.</p>

        {{-- Month --}}
        <div class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10 sm:p-6">
            <div class="mb-4 flex items-center justify-between">
                <a href="{{ route('attendance.index', array_filter(['month' => $month->copy()->subMonth()->format('Y-m'), 'user' => $viewingOther ? $user->id : null])) }}" class="rounded-full bg-white/[0.06] px-3 py-1 text-xs font-semibold text-brand-100/80 hover:bg-white/10">←</a>
                <h3 class="font-semibold text-white">{{ $month->format('F Y') }}</h3>
                <a href="{{ route('attendance.index', array_filter(['month' => $month->copy()->addMonth()->format('Y-m'), 'user' => $viewingOther ? $user->id : null])) }}" class="rounded-full bg-white/[0.06] px-3 py-1 text-xs font-semibold text-brand-100/80 hover:bg-white/10">→</a>
            </div>
            @include('attendance._month')
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            @unless ($viewingOther)
                {{-- Ask for leave --}}
                <form method="POST" action="{{ route('attendance.leave') }}" class="space-y-3 rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10 sm:p-6" x-data="{ kind: '{{ old('kind', 'casual') }}', half: false }">
                    @csrf
                    <h3 class="font-semibold text-white">Ask for leave or comp off</h3>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="col-span-2 text-xs text-brand-100/70">Type
                            <select name="kind" x-model="kind" class="mt-1 block w-full rounded-md border-white/15 bg-white/5 text-sm text-white">
                                @foreach (Leave::KINDS as $k => $v)<option value="{{ $k }}">{{ $v }}{{ $k === 'comp_off' ? ' ('.$compOff['balance'].' left)' : '' }}</option>@endforeach
                            </select>
                        </label>
                        <label class="text-xs text-brand-100/70">From
                            <input type="date" name="from_date" required value="{{ old('from_date', today()->addDay()->toDateString()) }}" class="mt-1 block w-full rounded-md border-white/15 bg-white/5 text-sm text-white">
                        </label>
                        <label class="text-xs text-brand-100/70" x-show="!half">To
                            <input type="date" name="to_date" value="{{ old('to_date') }}" class="mt-1 block w-full rounded-md border-white/15 bg-white/5 text-sm text-white">
                        </label>
                        <label class="col-span-2 inline-flex items-center gap-2 text-sm text-brand-100/80">
                            <input type="checkbox" name="half_day" value="1" x-model="half" class="rounded border-white/25 bg-white/10 text-brand-400"> Half day
                        </label>
                        <label class="col-span-2 text-xs text-brand-100/70">Reason
                            <input type="text" name="reason" maxlength="255" value="{{ old('reason') }}" class="mt-1 block w-full rounded-md border-white/15 bg-white/5 text-sm text-white">
                        </label>
                    </div>
                    <x-input-error :messages="$errors->get('kind')" />
                    <x-input-error :messages="$errors->get('to_date')" />
                    <button class="rounded-md bg-brand-400 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-brand-900 hover:bg-brand-500">Send for approval</button>
                </form>
            @endunless

            <div class="rounded-2xl bg-white/[0.04] ring-1 ring-white/10">
                <h3 class="p-4 font-semibold text-white sm:px-6">Leave</h3>
                @forelse ($leaves as $l)
                    <div class="flex flex-wrap items-center gap-3 border-t border-white/5 px-4 py-2.5 text-sm sm:px-6">
                        <span class="min-w-0 flex-1 text-white">{{ $l->label() }}{{ $l->half_day ? ' (half day)' : '' }}<span class="block text-xs text-brand-100/60">{{ $l->from_date->format('j M Y') }}{{ $l->days() > 1 ? ' – '.$l->to_date->format('j M Y').' · '.$l->days().' days' : '' }}{{ $l->reason ? ' · '.$l->reason : '' }}</span></span>
                        <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ ['approved' => 'bg-emerald-400/15 text-emerald-200', 'pending' => 'bg-amber-400/15 text-amber-200', 'rejected' => 'bg-red-400/15 text-red-200'][$l->status] }}">{{ ucfirst($l->status) }}</span>
                        @if ($l->status === Leave::PENDING || auth()->user()->isAdmin())
                            <form method="POST" action="{{ route('attendance.leave.cancel', $l) }}" onsubmit="return confirm('Remove this leave?')">@csrf @method('DELETE')<button class="text-xs text-brand-100/50 hover:text-red-200">Remove</button></form>
                        @endif
                    </div>
                @empty
                    <p class="border-t border-white/5 px-4 py-6 text-sm text-brand-100/60 sm:px-6">No leave yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-app-layout>
