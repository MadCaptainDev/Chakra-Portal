{{--
    A free reel audit's report (FreeAuditController@show). While the audit
    runs, this page waits and polls audit.status, then reloads into the report.
    Every number here comes from AuditStats; only the headline, the best-reel
    notes and the reel ideas are written by the AI.
--}}
@php
    $s = $audit->stats ?? [];
    $r = $audit->report ?? [];
    $p = $audit->profile ?? [];
    $ai = $r['ai'] ?? null;
    $parts = [
        'rhythm' => ['Posting rhythm', 25], 'reels' => ['Reels', 20], 'reach' => ['Reach', 25],
        'engagement' => ['Engagement', 20], 'enquiries' => ['Turning views into enquiries', 10],
    ];
    $best = collect($audit->posts ?? [])->firstWhere('short_code', $s['best_post'] ?? null);
    $num = fn ($n) => $n === null ? '—' : ($n >= 1000000 ? round($n / 1000000, 1).'M' : ($n >= 1000 ? round($n / 1000, 1).'K' : number_format($n)));
    $scoreColour = ($audit->score ?? 0) >= 70 ? 'text-emerald-300' : (($audit->score ?? 0) >= 45 ? 'text-amber-300' : 'text-rose-300');
    $card = 'rounded-2xl bg-white/[0.04] ring-1 ring-white/10 p-6';
@endphp

<x-public-layout
    title="Instagram audit for {{ '@'.$audit->username }} — Chakra Productions"
    description="A free reel audit of {{ '@'.$audit->username }} by Chakra Productions.">

    <div class="max-w-4xl mx-auto px-5 sm:px-8 py-12 sm:py-16">

        @if (! $audit->isFinished())
            <div class="{{ $card }} text-center py-16"
                 x-data="{ step: 0, steps: ['Reading your profile…', 'Looking at your recent posts…', 'Watching your best reel…', 'Writing your reel ideas…'] }"
                 x-init="
                    setInterval(() => { step = Math.min(step + 1, steps.length - 1) }, 20000);
                    setInterval(async () => {
                        try {
                            const r = await fetch('{{ route('audit.status', $audit) }}', { headers: { Accept: 'application/json' } });
                            if ((await r.json()).finished) location.reload();
                        } catch (e) {}
                    }, 4000);
                 ">
                <div class="mx-auto h-12 w-12 rounded-full border-4 border-brand-400/30 border-t-brand-400 animate-spin"></div>
                <h1 class="mt-6 text-2xl font-bold">Auditing {{ '@'.$audit->username }}</h1>
                <p class="mt-2 text-brand-100/70" x-text="steps[step]">Reading your profile…</p>
                <p class="mt-6 text-sm text-brand-100/40">This takes about two minutes. Keep this page open — it updates by itself.</p>
            </div>

        @elseif ($audit->status === \App\Models\InstagramAudit::STATUS_FAILED)
            <div class="{{ $card }} text-center py-14">
                <h1 class="text-2xl font-bold">We couldn't finish the audit</h1>
                <p class="mt-3 text-brand-100/70 max-w-xl mx-auto">{{ $audit->error }}</p>
                <div class="mt-8 flex flex-col sm:flex-row gap-3 justify-center">
                    @if ($whatsapp)
                        <a href="{{ $whatsapp }}" target="_blank" rel="noopener" data-track="whatsapp" data-track-label="Audit failed"
                           class="inline-flex items-center justify-center min-h-[48px] rounded-md bg-[#25D366] px-6 font-semibold text-brand-900">Message us on WhatsApp</a>
                    @endif
                    <a href="{{ route('audit.create') }}" class="inline-flex items-center justify-center min-h-[48px] rounded-md ring-1 ring-white/20 px-6 font-semibold">Try another handle</a>
                </div>
            </div>

        @else
            {{-- Header: who, and the score --}}
            <div class="{{ $card }} flex flex-col sm:flex-row sm:items-center gap-6">
                <div class="flex items-center gap-4 flex-1 min-w-0">
                    @if ($p['picture'] ?? null)
                        <img src="{{ asset($p['picture']) }}" alt="" class="h-16 w-16 rounded-full ring-2 ring-white/10 object-cover">
                    @else
                        <div class="h-16 w-16 rounded-full bg-brand-400/20 grid place-items-center text-2xl font-bold text-brand-300">{{ strtoupper(substr($audit->username, 0, 1)) }}</div>
                    @endif
                    <div class="min-w-0">
                        <p class="text-xs uppercase tracking-[0.2em] text-brand-400">Free reel audit</p>
                        <h1 class="text-2xl font-bold truncate">{{ '@'.$audit->username }}</h1>
                        <p class="text-sm text-brand-100/60 truncate">{{ collect([$p['full_name'] ?? null, $p['category'] ?? null])->filter()->implode(' · ') }}</p>
                    </div>
                </div>
                <div class="text-center sm:text-right">
                    <p class="text-5xl font-bold {{ $scoreColour }}">{{ $audit->score }}<span class="text-xl text-brand-100/40">/100</span></p>
                    <p class="text-xs text-brand-100/50 mt-1">Instagram score</p>
                </div>
            </div>

            @if ($ai['headline'] ?? null)
                <p class="mt-6 text-xl sm:text-2xl font-semibold leading-snug">{{ $ai['headline'] }}</p>
            @endif

            {{-- Share to a story: the picture (StoryCard) and the link that credits this audit. --}}
            @php
                $proud = \App\Services\Audit\StoryCard::showsScore($audit);
                $storyUrl = route('audit.story', $audit);
            @endphp
            <div class="mt-6 rounded-2xl bg-gradient-to-r from-fuchsia-500/15 via-brand-400/10 to-emerald-400/10 ring-1 ring-white/10 p-5 flex flex-col sm:flex-row sm:items-center gap-4"
                 x-data="{
                    file: null, copied: false, note: '',
                    link: @js($shareLink),
                    async init() {
                        // Fetched ahead: a phone only opens the share sheet straight from the tap.
                        try {
                            const blob = await (await fetch(@js($storyUrl))).blob();
                            this.file = new File([blob], 'my-instagram-audit.jpg', { type: 'image/jpeg' });
                        } catch (e) {}
                    },
                    copy() {
                        navigator.clipboard?.writeText(this.link).then(() => { this.copied = true; setTimeout(() => this.copied = false, 2500) });
                    },
                    share() {
                        this.copy();
                        if (this.file && navigator.canShare && navigator.canShare({ files: [this.file] })) {
                            navigator.share({ files: [this.file] }).catch(() => {});
                            this.note = 'Link copied — in Instagram add the Link sticker and paste it; on WhatsApp paste it as the caption.';
                        } else {
                            window.location = @js($storyUrl.'?download=1');
                            this.note = 'Picture saved and link copied — post it as a story and paste the link.';
                        }
                    },
                 }">
                <img src="{{ $storyUrl }}" alt="Your story picture" loading="lazy" class="w-20 aspect-[9/16] rounded-lg object-cover ring-1 ring-white/10 shrink-0 self-center">
                <div class="flex-1">
                    <p class="font-semibold">{{ $proud ? 'Proud of '.$audit->score.'/100? Share it to your story' : 'Share your plan to your story' }}</p>
                    <p class="text-sm text-brand-100/60 mt-1">A ready-made Instagram / WhatsApp story with your {{ $proud ? 'score' : 'progress' }}. One tap.</p>
                    <p x-show="note" x-text="note" x-cloak class="text-xs text-emerald-300 mt-2"></p>
                </div>
                <div class="flex flex-col gap-2 sm:w-56">
                    <button type="button" @click="share()" data-track="share" data-track-label="Audit story"
                            class="min-h-[48px] rounded-md bg-white px-4 font-semibold text-brand-900 hover:bg-brand-100">Share to my story</button>
                    <button type="button" @click="copy()" class="min-h-[40px] rounded-md ring-1 ring-white/20 px-4 text-sm"
                            x-text="copied ? 'Link copied ✓' : 'Copy link'">Copy link</button>
                </div>
            </div>

            {{-- The numbers --}}
            <div class="mt-6 grid grid-cols-2 sm:grid-cols-5 gap-3">
                @foreach ([
                    ['Followers', $num($s['followers'] ?? null)],
                    ['Posts a week', $s['posts_per_week'] ?? '—'],
                    ['Reels', ($s['reels_share'] ?? 0).'%'],
                    ['Typical reel views', $num($s['median_views'] ?? null)],
                    ['Engagement', isset($s['engagement_rate']) ? $s['engagement_rate'].'%' : '—'],
                ] as [$label, $value])
                    <div class="rounded-xl bg-white/[0.04] ring-1 ring-white/10 p-4">
                        <p class="text-2xl font-bold">{{ $value }}</p>
                        <p class="text-xs text-brand-100/50 mt-1">{{ $label }}</p>
                    </div>
                @endforeach
            </div>
            <p class="mt-2 text-xs text-brand-100/40">From your {{ $s['sample'] ?? 0 }} latest public posts.</p>

            {{-- How the score is made --}}
            <div class="mt-8 {{ $card }}">
                <h2 class="font-semibold">How your score adds up</h2>
                <div class="mt-4 space-y-3">
                    @foreach ($parts as $key => [$label, $max])
                        @php $got = $r['score'][$key] ?? 0; @endphp
                        <div>
                            <div class="flex justify-between text-sm"><span class="text-brand-100/80">{{ $label }}</span><span class="text-brand-100/50">{{ $got }}/{{ $max }}</span></div>
                            <div class="mt-1 h-2 rounded-full bg-white/10 overflow-hidden"><div class="h-full rounded-full bg-brand-400" style="width: {{ round($got / $max * 100) }}%"></div></div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="mt-8 grid md:grid-cols-2 gap-6">
                <div class="{{ $card }}">
                    <h2 class="font-semibold text-emerald-300">What's working</h2>
                    <ul class="mt-4 space-y-4">
                        @forelse ($r['checks']['good'] ?? [] as $item)
                            <li><p class="font-medium">{{ $item['title'] }}</p><p class="text-sm text-brand-100/60 mt-1">{{ $item['detail'] }}</p></li>
                        @empty
                            <li class="text-sm text-brand-100/60">Plenty of room to grow — which means quick wins are close.</li>
                        @endforelse
                    </ul>
                </div>
                <div class="{{ $card }}">
                    <h2 class="font-semibold text-amber-300">Fix these first</h2>
                    <ul class="mt-4 space-y-4">
                        @forelse ($r['checks']['fix'] ?? [] as $item)
                            <li><p class="font-medium">{{ $item['title'] }}</p><p class="text-sm text-brand-100/60 mt-1">{{ $item['detail'] }}</p></li>
                        @empty
                            <li class="text-sm text-brand-100/60">Nothing urgent — you're doing the basics right.</li>
                        @endforelse
                    </ul>
                </div>
            </div>

            {{-- The best reel --}}
            @if ($best)
                <div class="mt-8 {{ $card }} flex flex-col sm:flex-row gap-6">
                    @if ($best['image'] ?? null)
                        <a href="{{ $best['url'] }}" target="_blank" rel="noopener" class="shrink-0">
                            <img src="{{ asset($best['image']) }}" alt="" class="w-full sm:w-40 aspect-[9/16] rounded-xl object-cover ring-1 ring-white/10">
                        </a>
                    @endif
                    <div>
                        <h2 class="font-semibold">Your best recent reel</h2>
                        <p class="text-sm text-brand-100/50 mt-1">
                            {{ $best['views'] ? $num($best['views']).' views · ' : '' }}{{ $num($best['likes']) }} likes · {{ $num($best['comments']) }} comments
                            · <a href="{{ $best['url'] }}" target="_blank" rel="noopener" class="text-brand-300 underline underline-offset-2">open</a>
                        </p>
                        @if ($ai['best_reel']['why'] ?? null)
                            <p class="mt-4 text-brand-100/80"><strong class="text-white">Why it worked:</strong> {{ $ai['best_reel']['why'] }}</p>
                        @endif
                        @if ($ai['best_reel']['hook'] ?? null)
                            <p class="mt-3 text-brand-100/80"><strong class="text-white">The hook:</strong> {{ $ai['best_reel']['hook'] }}</p>
                        @endif
                    </div>
                </div>
            @endif

            {{-- Reel ideas --}}
            <div class="mt-8">
                <h2 class="text-xl font-bold">3 reels to make next</h2>
                @if ($audit->aiPending())
                    <div class="mt-4 {{ $card }} flex items-center gap-4"
                         x-data x-init="setInterval(async () => {
                            try {
                                const r = await fetch('{{ route('audit.status', $audit) }}', { headers: { Accept: 'application/json' } });
                                if (! (await r.json()).ai_pending) location.reload();
                            } catch (e) {}
                         }, 5000)">
                        <div class="h-8 w-8 shrink-0 rounded-full border-4 border-brand-400/30 border-t-brand-400 animate-spin"></div>
                        <p class="text-brand-100/70">We're watching your best reel and writing 3 ideas for you. Keep reading — this fills in by itself.</p>
                    </div>
                @elseif ($ai['ideas'] ?? null)
                    <div class="mt-4 grid md:grid-cols-3 gap-4">
                        @foreach ($ai['ideas'] as $i => $idea)
                            <div class="{{ $card }}">
                                <p class="text-xs font-semibold text-brand-400">Idea {{ $i + 1 }}</p>
                                <p class="mt-2 font-semibold">{{ $idea['title'] }}</p>
                                @if ($idea['hook'])
                                    <p class="mt-3 text-sm italic text-brand-100/80">“{{ $idea['hook'] }}”</p>
                                @endif
                                <p class="mt-3 text-sm text-brand-100/60">{{ $idea['why'] }}</p>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="mt-3 text-brand-100/70">Our script team is writing 3 reel ideas just for {{ '@'.$audit->username }} — we'll send them to you on WhatsApp.</p>
                @endif
            </div>

            {{-- The ask --}}
            <div class="mt-10 rounded-2xl bg-brand-400/10 ring-1 ring-brand-400/30 p-6 sm:p-8 text-center">
                <h2 class="text-2xl font-bold">Want us to make these reels for you?</h2>
                <p class="mt-2 text-brand-100/70">We script, shoot, edit and post — idea to posted. Message us and we'll plan your first month.</p>
                <div class="mt-6 flex flex-col sm:flex-row gap-3 justify-center">
                    @if ($whatsapp)
                        <a href="{{ $whatsapp }}" target="_blank" rel="noopener" data-track="whatsapp" data-track-label="Audit report"
                           class="inline-flex items-center justify-center min-h-[52px] rounded-md bg-[#25D366] px-8 font-semibold text-brand-900">Chat with us on WhatsApp</a>
                    @endif
                    <a href="{{ route('portfolio') }}" class="inline-flex items-center justify-center min-h-[52px] rounded-md ring-1 ring-white/20 px-8 font-semibold">See our work</a>
                </div>
            </div>
        @endif
    </div>
</x-public-layout>
