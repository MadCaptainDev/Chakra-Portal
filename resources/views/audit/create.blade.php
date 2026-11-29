{{--
    The free reel audit's form (FreeAuditController). The form is the lead:
    a business gives its Instagram handle and WhatsApp number, and gets a
    report a couple of minutes later on audit.show.
--}}
@php
    $input = 'w-full min-h-[48px] rounded-md bg-brand-900/60 border-white/15 text-base text-white placeholder-brand-100/30 focus:border-brand-400 focus:ring-brand-400';
    $label = 'block text-sm font-medium text-brand-100/80 mb-1.5';
@endphp

<x-public-layout
    title="Free Instagram Reel Audit — Chakra Productions, Trichy"
    description="Get a free audit of your business's Instagram in two minutes: your score, what's working, what to fix first, and 3 reel ideas made for your business.">

    <section class="max-w-5xl mx-auto px-5 sm:px-8 py-14 sm:py-20 grid lg:grid-cols-2 gap-12 items-start">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-brand-400">Free · 2 minutes · no sign-up</p>
            <h1 class="mt-3 text-3xl sm:text-5xl font-bold leading-tight">How good is your Instagram, really?</h1>
            <p class="mt-5 text-brand-100/70 text-lg leading-relaxed">
                Type your business's Instagram handle. We read your public profile and recent posts,
                watch your best reel, and show you:
            </p>
            <ul class="mt-6 space-y-3 text-brand-100/80">
                @foreach ([
                    ['Your score out of 100', 'posting rhythm, reels, reach, engagement, and how well you turn viewers into enquiries'],
                    ['What is working', 'so you keep doing it'],
                    ['What to fix first', 'the few changes that matter most, in plain words'],
                    ['3 reel ideas for your business', 'with the exact opening line to use'],
                ] as [$what, $why])
                    <li class="flex gap-3">
                        <span class="mt-1 h-5 w-5 shrink-0 rounded-full bg-brand-400/20 text-brand-300 grid place-items-center text-xs">✓</span>
                        <span><strong class="text-white">{{ $what }}</strong> — {{ $why }}</span>
                    </li>
                @endforeach
            </ul>
            <p class="mt-8 text-sm text-brand-100/50">
                Made by the team behind reels like Janet Hospitals' 6.5M-view video. We only read what anyone can see on your public profile.
            </p>
        </div>

        <div class="rounded-2xl bg-white/[0.04] ring-1 ring-white/10 p-6 sm:p-8">
            <form method="POST" action="{{ route('audit.store') }}" class="space-y-4">
                @csrf
                @if ($ref)
                    <input type="hidden" name="ref" value="{{ $ref }}">
                @endif
                <div class="hidden" aria-hidden="true">
                    <label for="website">Website</label>
                    <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
                </div>

                <div>
                    <label for="instagram" class="{{ $label }}">Your business's Instagram</label>
                    <input type="text" id="instagram" name="instagram" value="{{ old('instagram') }}" required
                           placeholder="@yourbusiness" autocapitalize="none" autocorrect="off" spellcheck="false" class="{{ $input }}">
                    @error('instagram') <p class="mt-1.5 text-sm text-red-300">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="name" class="{{ $label }}">Your name</label>
                    <input type="text" id="name" name="name" value="{{ old('name') }}" required autocomplete="name" class="{{ $input }}">
                    @error('name') <p class="mt-1.5 text-sm text-red-300">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="phone" class="{{ $label }}">WhatsApp number</label>
                    <input type="tel" id="phone" name="phone" value="{{ old('phone') }}" required autocomplete="tel" placeholder="98765 43210" class="{{ $input }}">
                    @error('phone') <p class="mt-1.5 text-sm text-red-300">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="business_type" class="{{ $label }}">Your business <span class="text-brand-100/40">(helps the reel ideas)</span></label>
                    <select id="business_type" name="business_type" class="{{ $input }}">
                        <option value="">Choose one</option>
                        @foreach ($types as $type)
                            <option value="{{ $type }}" @selected(old('business_type') === $type)>{{ $type }}</option>
                        @endforeach
                    </select>
                </div>

                <button type="submit"
                        class="w-full min-h-[52px] rounded-md bg-brand-400 px-6 text-base font-semibold text-brand-900 hover:bg-brand-300 transition-colors">
                    Audit my Instagram — free
                </button>
                <p class="text-xs text-brand-100/40 text-center">We'll only use your number to talk about your audit.</p>
            </form>
        </div>
    </section>
</x-public-layout>
