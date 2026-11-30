{{--
    Client portal: Account Setup (Client\SetupController). What has to be in
    place before we can run the client's marketing, in their words: what
    we still need from them first, each with what to do, then what is
    ready. Who on the team is working on it stays inside the studio.
--}}
@php
    $pct = $progress['total'] ? (int) round($progress['done'] / $progress['total'] * 100) : 100;
    $briefOn = $client->portalSectionEnabled('brief');
    $socialOn = $client->portalSectionEnabled('social');
    // The things the portal checks itself have a place the client can do them.
    $action = fn ($item) => match ($item->key) {
        'brand_brief' => $briefOn ? ['Fill in your Brand Brief', route('client.brief')] : null,
        'instagram' => $socialOn ? ['Connect Instagram', route('client.social')] : null,
        default => null,
    };
    $ask = fn ($item) => match ($item->key) {
        'brand_brief' => 'Tell us about your brand, customers and tone so every post sounds like you.',
        'instagram' => 'Connect your Instagram professional account so we can post and report on it.',
        'logo' => 'Send us your logo (and your brand colours and fonts, if you have them).',
        'credentials' => 'Share the logins for the accounts above with your account manager, so we can work without asking each time.',
        default => $item->hint,
    };
@endphp
<x-app-layout title="Account setup" dark>
    <div class="mx-auto max-w-3xl space-y-6">

        <div class="animate-rise-in">
            <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-brand-300">{{ $client->name }}</p>
            <h1 class="mt-2 text-3xl font-extrabold tracking-tight sm:text-4xl">Account setup</h1>
            <p class="mt-2 text-sm text-brand-100/70">What has to be in place for us to run your marketing: your Google and Meta accounts, social pages and brand details.</p>
        </div>

        {{-- Where it stands --}}
        <section class="setup-in flex items-center gap-5 rounded-2xl border border-white/[0.06] bg-[#15303f] p-5">
            <svg class="h-20 w-20 shrink-0 -rotate-90" viewBox="0 0 36 36" x-data="{ p: 0 }" x-init="requestAnimationFrame(() => p = {{ $pct }})" aria-hidden="true">
                <circle cx="18" cy="18" r="15.5" fill="none" stroke="rgba(255,255,255,.08)" stroke-width="3.2"/>
                <circle cx="18" cy="18" r="15.5" fill="none" stroke-width="3.2" stroke-linecap="round" pathLength="100"
                        stroke="{{ $pct === 100 ? '#34d399' : '#fbbf24' }}" :stroke-dasharray="`${p} 100`" style="transition: stroke-dasharray 1.1s cubic-bezier(.2,.8,.2,1)"/>
                <text x="18" y="21" text-anchor="middle" transform="rotate(90 18 18)" class="fill-white text-[9px] font-black">{{ $pct }}%</text>
            </svg>
            <div class="min-w-0">
                @if ($needed->isEmpty())
                    <p class="text-xl font-bold text-emerald-200">You're all set.</p>
                    <p class="mt-1 text-sm text-brand-100/65">Everything we need is in place. Thank you!</p>
                @else
                    <p class="text-xl font-bold text-white">{{ $progress['done'] }} of {{ $progress['total'] }} ready</p>
                    <p class="mt-1 text-sm text-brand-100/65">{{ $needed->count() }} {{ \Illuminate\Support\Str::plural('thing', $needed->count()) }} still to sort out. Our team is on it; some need a few minutes from you.</p>
                @endif
            </div>
        </section>

        {{-- Still needed --}}
        @if ($needed->isNotEmpty())
            <section>
                <h2 class="mb-3 text-lg font-bold text-white">Still to sort out</h2>
                <ul class="space-y-2.5">
                    @foreach ($needed as $i => $r)
                        @php $item = $r['item']; $go = $action($item); @endphp
                        <li class="setup-card flex gap-4 rounded-2xl border border-amber-400/20 bg-[#15303f] p-4" style="animation-delay: {{ $i * 50 }}ms">
                            <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full border-2 border-amber-400/60 text-xs font-bold text-amber-300">{{ $i + 1 }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold text-white">{{ $item->label }}</p>
                                <p class="mt-0.5 text-sm text-brand-100/70">{{ $ask($item) }}</p>
                                @if ($go)
                                    <a href="{{ $go[1] }}" class="mt-2.5 inline-flex min-h-[40px] items-center rounded-xl bg-brand-400 px-4 text-sm font-bold text-brand-900 transition hover:bg-brand-300">{{ $go[0] }} →</a>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        {{-- Ready --}}
        @if ($ready->isNotEmpty())
            <section>
                <h2 class="mb-3 text-lg font-bold text-white">Ready</h2>
                <ul class="divide-y divide-white/[0.05] rounded-2xl border border-white/[0.06] bg-[#15303f] px-4">
                    @foreach ($ready as $r)
                        <li class="flex items-center gap-3 py-3">
                            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-emerald-400 text-xs font-bold text-brand-900">✓</span>
                            <span class="min-w-0 flex-1 text-sm text-white/90">{{ $r['item']->label }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        {{-- Who to talk to --}}
        <section class="rounded-2xl border border-white/[0.06] bg-white/[0.03] p-4 text-sm text-brand-100/75">
            @if ($manager)
                Questions, or need a hand with any of these? <span class="font-semibold text-white">{{ $manager->name }}</span>, your account manager, will walk you through it.
            @else
                Questions, or need a hand with any of these? Message us and we'll walk you through it.
            @endif
        </section>
    </div>
</x-app-layout>
