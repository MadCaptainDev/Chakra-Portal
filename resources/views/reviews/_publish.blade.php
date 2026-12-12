{{--
    By publishing date: each video's latest cut under the day it goes out
    (the Video ready time, else the planner's date). Coming days first,
    soonest on top; then the last two weeks; then videos with no date.
--}}
@php
    $label = function (string $date) {
        $d = \Illuminate\Support\Carbon::parse($date);

        return $d->isToday() ? 'Publishing today' : ($d->isTomorrow() ? 'Publishing tomorrow' : ($d->isYesterday() ? 'Was due yesterday' : $d->format($d->isCurrentYear() ? 'l, j M' : 'j M Y')));
    };
    $groups = $publishGroups['upcoming']->map(fn ($vs, $d) => ['key' => $d, 'title' => $label($d), 'videos' => $vs])->values()
        ->concat($publishGroups['earlier']->filter(fn ($vs, $d) => $d >= today()->subDays(14)->toDateString())->map(fn ($vs, $d) => ['key' => $d, 'title' => $label($d), 'videos' => $vs, 'past' => true])->values());
    if ($publishGroups['none']->isNotEmpty()) {
        $groups->push(['key' => 'none', 'title' => 'No publishing date', 'videos' => $publishGroups['none']]);
    }
@endphp

<section class="space-y-2">
    @forelse ($groups as $g)
        @php
            $vs = $g['videos'];
            $wait = $vs->where('status', \App\Models\ReviewVideo::PENDING)->count();
            $ok = $vs->where('status', \App\Models\ReviewVideo::APPROVED)->count();
            $back = $vs->where('status', \App\Models\ReviewVideo::CHANGES)->count();
        @endphp
        <div class="pt-3 first:pt-0 {{ ! empty($g['past']) ? 'opacity-80' : '' }}">
            <p class="mb-2 flex flex-wrap items-center gap-2 text-xs font-semibold uppercase tracking-[0.14em] text-brand-100/55">
                {{ $g['title'] }}
                <span class="rounded-full bg-white/10 px-2 py-0.5 text-[11px] normal-case tracking-normal text-white">{{ $vs->count() }} {{ Str::plural('video', $vs->count()) }} for review</span>
                @if ($wait)<span class="rounded-full bg-amber-300/15 px-2 py-0.5 text-[11px] normal-case tracking-normal text-amber-200">{{ $wait }} waiting</span>@endif
                @if ($ok)<span class="rounded-full bg-emerald-400/15 px-2 py-0.5 text-[11px] normal-case tracking-normal text-emerald-200">{{ $ok }} approved</span>@endif
                @if ($back)<span class="rounded-full bg-rose-400/15 px-2 py-0.5 text-[11px] normal-case tracking-normal text-rose-200">{{ $back }} sent back</span>@endif
                <span class="h-px flex-1 bg-white/10"></span>
            </p>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($vs->sortBy('id') as $v)
                    @include('reviews._tile', ['v' => $v])
                @endforeach
            </div>
        </div>
    @empty
        <p class="rounded-2xl bg-white/[0.04] px-5 py-8 text-center text-sm text-brand-100/60">No videos in review yet.</p>
    @endforelse
</section>
