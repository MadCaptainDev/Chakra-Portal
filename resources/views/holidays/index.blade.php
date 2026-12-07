<x-app-layout title="Holidays">
    <x-slot name="header">
        <x-page-header title="Holidays" eyebrow="Team"
                       subtitle="Studio holidays. Nobody is marked absent on these days, and anyone who works one earns a comp off." />
    </x-slot>

    <div class="max-w-3xl space-y-5">
        @if (session('status'))
            <p class="rounded-lg bg-emerald-400/10 px-3 py-2 text-sm text-emerald-200 ring-1 ring-emerald-400/20">{{ session('status') }}</p>
        @endif

        <form method="POST" action="{{ route('holidays.store') }}" class="flex flex-wrap items-end gap-3 rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10 sm:p-5">
            @csrf
            <label class="text-xs text-brand-100/70">Date
                <input type="date" name="day" required class="mt-1 block rounded-md border-white/15 bg-white/5 text-sm text-white">
            </label>
            <label class="min-w-0 flex-1 text-xs text-brand-100/70">Name
                <input type="text" name="name" required maxlength="100" placeholder="Pongal" class="mt-1 block w-full rounded-md border-white/15 bg-white/5 text-sm text-white">
            </label>
            <x-primary-button>Add holiday</x-primary-button>
            <x-input-error :messages="$errors->get('day')" class="w-full" />
        </form>

        <div class="rounded-2xl bg-white/[0.04] ring-1 ring-white/10">
            <div class="flex items-center justify-between p-4 sm:px-5">
                <a href="{{ route('holidays.index', ['year' => $year - 1]) }}" class="rounded-full bg-white/[0.06] px-3 py-1 text-xs font-semibold text-brand-100/80 hover:bg-white/10">← {{ $year - 1 }}</a>
                <h3 class="text-lg font-semibold text-white">{{ $year }} <span class="text-sm font-normal text-brand-100/60">· {{ $holidays->count() }} {{ Str::plural('holiday', $holidays->count()) }}</span></h3>
                <a href="{{ route('holidays.index', ['year' => $year + 1]) }}" class="rounded-full bg-white/[0.06] px-3 py-1 text-xs font-semibold text-brand-100/80 hover:bg-white/10">{{ $year + 1 }} →</a>
            </div>
            @forelse ($holidays as $h)
                <div class="flex items-center gap-4 border-t border-white/5 px-4 py-3 sm:px-5 {{ $h->day->isPast() && ! $h->day->isToday() ? 'opacity-60' : '' }}">
                    <div class="w-14 shrink-0 rounded-lg bg-white/[0.06] py-1.5 text-center">
                        <p class="text-[10px] font-semibold uppercase text-brand-300">{{ $h->day->format('M') }}</p>
                        <p class="text-lg font-bold leading-none text-white">{{ $h->day->day }}</p>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-white">{{ $h->name }}</p>
                        <p class="text-xs text-brand-100/60">{{ $h->day->format('l') }}{{ $h->day->isFuture() ? ' · in '.today()->diffInDays($h->day).' days' : '' }}</p>
                    </div>
                    <form method="POST" action="{{ route('holidays.destroy', $h) }}" onsubmit="return confirm('Remove {{ $h->name }}?')">@csrf @method('DELETE')
                        <button class="text-xs text-brand-100/50 hover:text-red-200">Remove</button></form>
                </div>
            @empty
                <p class="border-t border-white/5 px-4 py-8 text-center text-sm text-brand-100/60">No holidays for {{ $year }} yet.</p>
            @endforelse
        </div>
    </div>
</x-app-layout>
