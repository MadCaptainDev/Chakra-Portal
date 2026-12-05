{{-- The competitor brain: what works now, the reels it learned from, ask it, turn it into a client script. CompetitorBrainController. --}}
@php
    use App\Models\CompetitorBrainNote;
    use App\Services\Competitors\BrainQueue;
    use App\Services\Competitors\CompetitorBrain;
    $events = [
        'scripted' => ['📜', 'text-brand-200'], 'learned' => ['💡', 'text-emerald-300'], 'confirmed' => ['✓', 'text-emerald-200'],
        'contradicted' => ['↯', 'text-amber-200'], 'retired' => ['✕', 'text-rose-300'], 'asked' => ['❓', 'text-sky-200'], 'failed' => ['!', 'text-rose-300'],
        'paused' => ['⏸', 'text-amber-200'], 'scraped' => ['⤓', 'text-brand-200'], 'merged' => ['⇢', 'text-brand-200'], 'tidied' => ['✨', 'text-emerald-200'],
        'wrote' => ['✍', 'text-violet-200'],
    ];
    $total = $notes->flatten()->count();
    $views = fn ($n) => $n === null ? '—' : ($n >= 1e6 ? round($n / 1e6, 1).'M' : ($n >= 1e3 ? round($n / 1e3, 1).'K' : $n));
    $dailyPause = $pausedUntil && $pausedUntil->diffInMinutes(now(), true) > 15;
@endphp
<x-app-layout title="Competitor brain">
    <x-slot name="header">
        <x-page-header title="Competitor brain" eyebrow="Competitors"
                       subtitle="What makes competitors' reels get views, learned reel by reel. Ask it anything, or turn it into a script for a client.">
            <x-slot name="actions">
                <x-btn :href="route('competitors.index')" variant="secondary">All competitors</x-btn>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="mx-auto max-w-6xl space-y-4" x-data>
        {{-- Scope --}}
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <a href="{{ route('competitors.brain') }}" class="rounded-full px-3 py-1.5 ring-1 {{ ! $account ? 'bg-white text-brand-900 ring-white' : 'text-brand-100/70 ring-white/15 hover:text-white' }}">All competitors</a>
            @foreach ($accounts as $a)
                <a href="{{ route('competitors.brain', ['account' => $a->id]) }}" class="rounded-full px-3 py-1.5 ring-1 {{ $account?->id === $a->id ? 'bg-white text-brand-900 ring-white' : 'text-brand-100/70 ring-white/15 hover:text-white' }}">{{ '@'.$a->username }}</a>
            @endforeach
            <span class="ml-auto text-xs text-brand-100/55">{{ $studied }} {{ Str::plural('reel', $studied) }} studied · {{ $total }} {{ Str::plural('note', $total) }}</span>
        </div>

        {{-- Where it stands, in one line --}}
        @if ($pausedUntil)
            <div class="rounded-xl bg-amber-400/10 p-3 text-sm text-amber-100 ring-1 ring-amber-400/30" data-testid="brain-state">
                ⏸ {{ $dailyPause ? "Paused: Google's free Gemini limit for today is used up." : 'Paused for a few minutes: Gemini is busy.' }}
                It carries on by itself after <b>{{ $pausedUntil->format('j M, g:i a') }}</b>{{ $pending ? " ({$pending} ".Str::plural('step', $pending).' waiting)' : '' }}.
            </div>
        @elseif ($pending > 0)
            <div x-init="setTimeout(() => location.reload(), 20000)" class="rounded-xl bg-violet-400/10 p-3 text-sm text-violet-200 ring-1 ring-violet-400/30" data-testid="brain-state">
                🧠 Learning: {{ $pending }} {{ Str::plural('step', $pending) }} left{{ $busy ? ', working on one now' : '' }}. This page refreshes itself.
            </div>
        @else
            <div class="rounded-xl bg-emerald-400/10 p-3 text-sm text-emerald-100 ring-1 ring-emerald-400/25" data-testid="brain-state">
                ✓ Up to date. New reels are fetched every {{ BrainQueue::SCRAPE_EVERY_DAYS }} days for competitors it is learning from.
            </div>
        @endif
        <p class="-mt-2 flex flex-wrap gap-x-4 gap-y-1 px-1 text-[11px] text-brand-100/45">
            @foreach ($accounts as $a)
                <span>{{ '@'.$a->username }}: {{ $a->learning_requested_at ? 'learning' : 'not learning yet' }} · reels fetched {{ $a->last_scraped_at?->diffForHumans() ?? 'never' }}</span>
            @endforeach
        </p>

        {{-- What works now --}}
        @if ($works->isNotEmpty() || $flat->isNotEmpty())
            <x-card padding="md">
                <div class="grid gap-6 lg:grid-cols-[1.6fr_1fr]">
                    <div>
                        <h2 class="text-lg font-bold text-white">What works now</h2>
                        <p class="text-xs text-brand-100/55">The strongest lessons. A reel far above its account's average counts double.</p>
                        <ol class="mt-3 space-y-3">
                            @foreach ($works as $i => $n)
                                <li class="flex gap-3">
                                    <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-emerald-400/15 text-sm font-bold text-emerald-200">{{ $i + 1 }}</span>
                                    <div class="min-w-0 flex-1">
                                        <p class="text-sm text-white">{{ $n->insight }}</p>
                                        <p class="mt-0.5 flex flex-wrap items-center gap-x-2 text-[11px] text-brand-100/50">
                                            <span>{{ CompetitorBrainNote::CATEGORIES[$n->category] ?? $n->category }}</span>
                                            <span>· strength {{ $n->strength }} · {{ count($n->evidence ?? []) }} {{ Str::plural('reel', count($n->evidence ?? [])) }}</span>
                                            @if ($canScript)
                                                <button type="button" class="font-semibold text-violet-200 hover:text-white" @click="$dispatch('brain-script', { focus: @js($n->insight) })">✍ Script with this</button>
                                            @endif
                                        </p>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                    @if ($flat->isNotEmpty())
                        <div class="rounded-xl bg-rose-400/[0.06] p-4 ring-1 ring-rose-400/20">
                            <h3 class="text-sm font-bold text-rose-200">What falls flat</h3>
                            <ul class="mt-2 space-y-2 text-sm text-brand-100/80">
                                @foreach ($flat as $n)<li class="flex gap-2"><span class="text-rose-300">✕</span><span>{{ $n->insight }}</span></li>@endforeach
                            </ul>
                        </div>
                    @endif
                </div>
            </x-card>
        @endif

        {{-- Ask + write --}}
        <div class="grid gap-4 {{ $canScript ? 'lg:grid-cols-2' : '' }}">
            <x-card padding="md">
                <h2 class="font-semibold text-white">Ask the brain</h2>
                <form method="POST" action="{{ route('competitors.brain.ask') }}" class="mt-2 flex flex-col gap-2 sm:flex-row">
                    @csrf
                    @if ($account)<input type="hidden" name="account" value="{{ $account->id }}">@endif
                    <x-text-input name="question" class="flex-1" :value="old('question')" required maxlength="1000"
                                  placeholder="e.g. Which hooks get the most views? 3 hooks for a pet clinic." />
                    <x-btn type="submit">Ask</x-btn>
                </form>
                @if ($answer)
                    <div class="mt-4 rounded-xl bg-brand-900/40 p-4">
                        <p class="text-xs text-brand-100/50">❓ {{ $answer['question'] }}</p>
                        <div class="ai-md mt-2">{!! \App\Support\AiMarkdown::html($answer['answer']) !!}</div>
                        @if ($canScript)
                            <button type="button" class="mt-3 text-xs font-semibold text-violet-200 hover:text-white"
                                    @click="$dispatch('brain-script', { focus: @js(Str::limit($answer['question']."\n\n".$answer['answer'], 1400)) })">✍ Turn this into a script</button>
                        @endif
                    </div>
                @endif
            </x-card>

            @if ($canScript)
                <x-card padding="md" id="brain-script"
                        x-data="{ focus: @js(old('focus', '')) }"
                        @brain-script.window="focus = $event.detail.focus; $el.scrollIntoView({ behavior: 'smooth', block: 'center' }); $nextTick(() => $refs.client.focus())">
                    <h2 class="font-semibold text-white">Write a script for a client</h2>
                    <p class="text-xs text-brand-100/55">Uses what the brain has learned and the client's Brand Brief. Saved to their Scripts as a Draft. Nothing is sent.</p>
                    <form method="POST" action="{{ route('competitors.brain.script') }}" class="mt-3 space-y-2"
                          x-data="{ busy: false }" @submit="busy = true">
                        @csrf
                        <select name="client_id" x-ref="client" required class="h-10 w-full rounded-lg border-0 bg-white/[0.06] text-sm text-white ring-1 ring-white/10 focus:ring-brand-400">
                            <option value="">Which client?</option>
                            @foreach ($clients as $c)
                                <option value="{{ $c->id }}" @selected((int) old('client_id') === $c->id)>{{ $c->display_name ?: $c->name }}</option>
                            @endforeach
                        </select>
                        <textarea name="focus" x-model="focus" rows="3" maxlength="1500"
                                  class="w-full rounded-lg border-0 bg-white/[0.06] text-sm text-white ring-1 ring-white/10 placeholder:text-brand-100/35 focus:ring-brand-400"
                                  placeholder="Optional: the idea or angle (e.g. our Diwali offer, keep it under 30 seconds)"></textarea>
                        <x-btn type="submit" ::disabled="busy"><span x-text="busy ? 'Writing… (about 20 seconds)' : '✍ Write the script'"></span></x-btn>
                    </form>
                </x-card>
            @endif
        </div>

        {{-- The reels that did best --}}
        @if ($topReels->isNotEmpty())
            <x-card padding="md">
                <x-section-heading title="Reels it learned from" subtitle="Most views first. 2.0× = twice the account's average." />
                <div class="divide-y divide-white/[0.06]">
                    @foreach ($topReels as $r)
                        @php $ratio = CompetitorBrain::ratio($r); @endphp
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2.5 text-sm">
                            <span class="w-14 shrink-0 font-bold tabular-nums text-white">{{ $views($r->play_count) }}</span>
                            <span @class(['w-12 shrink-0 rounded-full px-1.5 py-0.5 text-center text-[11px] font-bold',
                                'bg-emerald-400/15 text-emerald-200' => $ratio !== null && $ratio >= 1.5,
                                'bg-white/[0.06] text-brand-100/70' => $ratio === null || ($ratio >= 0.7 && $ratio < 1.5),
                                'bg-rose-400/10 text-rose-200' => $ratio !== null && $ratio < 0.7])>{{ $ratio !== null ? $ratio.'×' : '—' }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-brand-100/85" title="{{ $r->analysis?->hook }}">{{ $r->analysis?->hook ?: Str::limit($r->caption, 120) }}</span>
                                <span class="text-[11px] text-brand-100/45">{{ '@'.$r->account?->username }}{{ $r->analysis?->format ? ' · '.$r->analysis->format : '' }}{{ $r->posted_at ? ' · '.$r->posted_at->format('j M') : '' }}</span>
                            </span>
                            @if ($r->permalink())<a href="{{ $r->permalink() }}" target="_blank" rel="noopener" class="text-xs text-brand-200 hover:text-white">Watch ↗</a>@endif
                        </div>
                    @endforeach
                </div>
            </x-card>
        @endif

        {{-- Everything it believes --}}
        <details class="group rounded-2xl bg-white/[0.04] ring-1 ring-white/10" @if ($total <= 8) open @endif>
            <summary class="flex cursor-pointer items-center justify-between gap-3 px-5 py-4">
                <span class="font-semibold text-white">All {{ $total }} {{ Str::plural('note', $total) }}, by topic</span>
                @can('competitors.create')
                    <form method="POST" action="{{ route('competitors.brain.tidy') }}" data-quiet>
                        @csrf
                        <button @click.stop class="text-xs text-brand-100/60 hover:text-white" title="Merge notes that say the same thing">✨ Merge duplicates</button>
                    </form>
                @endcan
            </summary>
            <div class="grid gap-4 px-5 pb-5 md:grid-cols-2">
                @foreach (CompetitorBrainNote::CATEGORIES as $key => $label)
                    @continue(! isset($notes[$key]))
                    <div>
                        <h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-brand-300">{{ $label }} <span class="text-brand-100/40">{{ $notes[$key]->count() }}</span></h3>
                        <ul class="space-y-2.5">
                            @foreach ($notes[$key] as $n)
                                <li class="flex items-start gap-3" x-data="{ open: false }">
                                    <span class="mt-0.5 shrink-0 rounded-md bg-white/10 px-1.5 py-0.5 text-[11px] font-bold text-white" title="Strength">{{ $n->strength }}</span>
                                    <div class="min-w-0 flex-1">
                                        <p class="text-sm text-brand-100/85">{{ $n->insight }}</p>
                                        <p class="mt-0.5 text-[11px] text-brand-100/45">
                                            {{ $n->competitor_account_id ? '@'.$n->account?->username : 'All competitors' }} ·
                                            <button type="button" @click="open = !open" class="underline decoration-dotted hover:text-white">{{ count($n->evidence ?? []) }} {{ Str::plural('reel', count($n->evidence ?? [])) }}</button>
                                            · {{ $n->last_confirmed_at?->diffForHumans() }}
                                            @if ($canScript)· <button type="button" class="text-violet-200 hover:text-white" @click="$dispatch('brain-script', { focus: @js($n->insight) })">✍</button>@endif
                                        </p>
                                        <ul x-show="open" x-cloak class="mt-1.5 space-y-1 border-l border-white/10 pl-3 text-[11px] text-brand-100/60">
                                            @foreach ($n->evidence ?? [] as $rid)
                                                @php $er = $evidence[$rid] ?? null; @endphp
                                                @if ($er)
                                                    <li>
                                                        <b class="text-white">{{ $views($er->play_count) }}</b>
                                                        @if (($ra = CompetitorBrain::ratio($er)) !== null)({{ $ra }}×)@endif
                                                        · {{ Str::limit($er->analysis?->hook ?: $er->caption, 90) }}
                                                        @if ($er->permalink())<a href="{{ $er->permalink() }}" target="_blank" rel="noopener" class="text-brand-200 hover:text-white">↗</a>@endif
                                                    </li>
                                                @endif
                                            @endforeach
                                        </ul>
                                    </div>
                                    @can('competitors.create')
                                        <form method="POST" action="{{ route('competitors.brain.retire', $n) }}" onsubmit="return confirm('Retire this note? The brain stops using it.')">
                                            @csrf
                                            <button class="text-[11px] text-brand-100/40 hover:text-rose-300" title="Wrong or out of date">Retire</button>
                                        </form>
                                    @endcan
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
            @if ($total === 0)
                <div class="px-5 pb-5"><x-empty-state message="The brain has not learned anything yet. Open a competitor and press 🧠 Learn from all reels." /></div>
            @endif
        </details>

        {{-- How it learned --}}
        <details class="rounded-2xl bg-white/[0.04] ring-1 ring-white/10">
            <summary class="cursor-pointer px-5 py-4 font-semibold text-white">Learning log <span class="text-xs font-normal text-brand-100/50">· newest first</span></summary>
            <ol class="space-y-2.5 px-5 pb-5">
                @forelse ($log as $e)
                    @php
                        [$icon, $tone] = $events[$e->event] ?? ['·', 'text-brand-100/60'];
                        $text = in_array($e->event, ['failed', 'paused'], true) ? BrainQueue::plain($e->note) : Str::limit($e->note, 220);
                    @endphp
                    <li class="text-sm" x-data="{ open: false }">
                        <div class="flex gap-2">
                            <span class="w-4 shrink-0 text-center {{ $tone }}">{{ $icon }}</span>
                            <div class="min-w-0">
                                <p class="text-brand-100/80"><span class="font-semibold {{ $tone }}">{{ ucfirst($e->event) }}</span> · {{ $text }}</p>
                                <p class="text-[11px] text-brand-100/40">{{ $e->created_at?->diffForHumans() }}@if ($e->account) · {{ '@'.$e->account->username }}@endif @if ($e->user) · {{ $e->user->name }}@endif
                                    @if ($e->detail)<button type="button" @click="open = !open" class="ml-1 underline">why</button>@endif</p>
                                @if ($e->detail)<div x-show="open" x-cloak class="ai-md mt-1 text-xs">{!! \App\Support\AiMarkdown::html($e->detail) !!}</div>@endif
                            </div>
                        </div>
                    </li>
                @empty
                    <li class="text-sm text-brand-100/50">Nothing yet.</li>
                @endforelse
            </ol>
        </details>
    </div>
</x-app-layout>
