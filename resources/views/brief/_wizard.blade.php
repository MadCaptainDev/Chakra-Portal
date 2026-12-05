@php
    use App\Support\BrandBrief;

    /*
    | The brand brief wizard, shared by the portal and the public link.
    |
    | A port of the design's Onboarding.jsx: seven steps, a clickable rail over
    | a progress bar, a review screen, and a success screen -- in the portal's
    | dark palette rather than the kit's light one.
    |
    | Everything is ONE form. Steps are shown and hidden by Alpine rather than
    | posted per step, so the client can jump back to step two from the review
    | without a round trip, and one submit carries every answer.
    |
    | Required by the caller:
    |   $brief      ClientBrief (may not exist yet)
    |   $saveUrl    where autosave and "save & exit" post
    |   $submitUrl  where the final submit posts
    |   $exitUrl    where "save & exit" sends them afterwards, or null
    |   $showName   whether to ask who is filling it in (public link only)
    */
    $answers = $brief->exists ? $brief->answerMap() : [];
    // The seven shared groups, plus this client's own group when they have
    // one. The controller has already said whose brief this is.
    $steps = BrandBrief::stepsForClient();
    $answered = $brief->exists ? $brief->requiredAnswered() : 0;
    $total = $brief->exists ? $brief->requiredTotal() : count(BrandBrief::requiredKeys());
    $submitted = $brief->exists && $brief->isSubmitted();
    $client = $client ?? $brief->client;

    /*
     * Which steps are really finished, from the saved answers -- not from
     * how far this visit has clicked. Before this, a submitted brief opened
     * on "Step 1 of 7" with every later step greyed out, which read as
     * "not completed" to the very client who had completed it.
     * A step is done when none of its required questions are missing and it
     * has at least one answer (or the whole brief has been sent in).
     */
    $missing = $brief->exists ? $brief->missingRequired() : BrandBrief::requiredKeys();
    $stepDone = array_map(function (array $step) use ($brief, $missing, $submitted) {
        $keys = array_keys($step['questions']);
        if (array_intersect($keys, $missing)) {
            return false;
        }

        return $submitted || ($brief->exists && $brief->sectionProgress($step['id'])['answered'] > 0);
    }, $steps);
    $firstOpen = array_search(false, $stepDone, true);
    $hasOld = old('_step') !== null;
    $startAt = $hasOld ? (int) old('_step') : ($submitted || $firstOpen === false ? 0 : $firstOpen);
    $furthest = $submitted || $firstOpen === false ? count($steps) - 1 : max($startAt, $firstOpen);
    // A finished brief opens on its summary, not on question one.
    $openOnReview = ! $hasOld && ($submitted || ($firstOpen === false && $brief->exists));
    $pctNow = $total ? (int) round($answered / $total * 100) : 0;
@endphp

<div x-data="briefWizard({
        steps: {{ count($steps) }},
        saveUrl: @js($saveUrl),
        answered: {{ $answered }},
        total: {{ $total }},
        startAt: {{ $startAt }},
        furthest: {{ $furthest }},
        review: {{ $openOnReview ? 'true' : 'false' }},
        stepDone: @js(array_values(array_keys(array_filter($stepDone)))),
        submitted: {{ $submitted ? 'true' : 'false' }},
        titles: @js(array_column($steps, 'title')),
     })"
     x-init="init()"
     class="mx-auto w-full max-w-5xl">

    {{-- Step rail. Completed steps stay clickable so a client can go back and
         fix an answer; steps ahead are inert until reached. Collapses to the
         bar alone on narrow screens, as the design specifies. --}}
    {{-- Whose brief this is, and where it stands -- the first thing on the page. --}}
    @if ($client)
        <div class="relative mb-4 overflow-hidden rounded-3xl bg-gradient-to-br from-brand-600/40 via-brand-800/50 to-brand-900/70 p-5 ring-1 ring-white/10 sm:p-6" data-testid="brief-client">
            <div class="pointer-events-none absolute -right-10 -top-10 h-40 w-40 rounded-full bg-brand-400/15 blur-3xl"></div>
            <div class="relative flex flex-wrap items-center gap-4">
                @if ($client->logoUrl())
                    <img src="{{ $client->logoUrl() }}" alt="" class="h-14 w-14 shrink-0 rounded-2xl object-cover ring-2 ring-white/15 sm:h-16 sm:w-16">
                @else
                    <span class="grid h-14 w-14 shrink-0 place-items-center rounded-2xl bg-brand-400/20 text-xl font-extrabold text-brand-100 ring-2 ring-white/10 sm:h-16 sm:w-16">
                        {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($client->display_name ?: $client->name, 0, 1)) }}
                    </span>
                @endif
                <div class="min-w-0 flex-1">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-brand-300">Brand brief</p>
                    <h2 class="mt-0.5 break-words text-2xl font-extrabold leading-tight tracking-tight text-white sm:text-3xl">{{ $client->display_name ?: $client->name }}</h2>
                    <p class="mt-1 text-sm text-brand-100/70">
                        @if ($submitted)
                            You can change any answer, any time. Tap Edit on a section.
                        @else
                            About ten minutes. Every answer saves itself, so you can stop and come back.
                        @endif
                    </p>
                </div>
                @if ($submitted)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-400/15 px-3 py-1.5 text-xs font-bold text-emerald-200 ring-1 ring-emerald-400/30">
                        <x-icon name="check-circle" class="h-4 w-4" /> Submitted {{ $brief->submitted_at?->format('j M Y') }}
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-400/15 px-3 py-1.5 text-xs font-bold text-amber-200 ring-1 ring-amber-400/30">
                        <span x-text="answered"></span>&nbsp;of&nbsp;<span x-text="total"></span>&nbsp;required answered
                    </span>
                @endif
            </div>
        </div>
    @endif

    <div class="rounded-2xl bg-white/5 ring-1 ring-white/10 p-3.5 sm:p-4 mb-4">
        <div class="flex flex-wrap items-baseline justify-between gap-2 mb-3">
            <p class="text-sm font-semibold text-white" x-text="reviewing ? (submitted ? 'Your brief' : 'Final review') : stepTitle"></p>
            <p class="text-xs text-brand-100/60"
               x-text="reviewing ? (submitted ? 'All {{ count($steps) }} steps complete' : 'All {{ count($steps) }} steps saved') : `Step ${step + 1} of {{ count($steps) }}`"></p>
        </div>

        <div class="-mx-1 mb-2.5 flex items-center gap-1.5 overflow-x-auto px-1 pb-1 sm:flex-wrap sm:overflow-visible">
            @foreach ($steps as $i => $step)
                @if ($i > 0)
                    <span class="shrink-0 text-white/20"><x-icon name="chevron-right" class="w-3.5 h-3.5" /></span>
                @endif
                <button type="button" @click="goTo({{ $i }})"
                        :disabled="{{ $i }} > furthest"
                        class="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap px-0.5 py-1 text-xs font-semibold transition-colors disabled:cursor-default"
                        :class="step === {{ $i }} && ! reviewing ? 'text-brand-200'
                              : ({{ $i }} < furthest || done.includes({{ $i }}) ? 'text-brand-100/70 hover:text-white' : 'text-brand-100/30')">
                    <span class="w-[18px] h-[18px] rounded-full flex items-center justify-center text-[10px] font-bold shrink-0"
                          :class="step === {{ $i }} && ! reviewing ? 'bg-brand-400 text-brand-900'
                                : (done.includes({{ $i }}) ? 'bg-emerald-400/25 text-emerald-200' : 'bg-white/10 text-brand-100/40')">
                        <template x-if="done.includes({{ $i }}) && (step !== {{ $i }} || reviewing)">
                            <svg class="w-2.5 h-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                            </svg>
                        </template>
                        <template x-if="! (done.includes({{ $i }}) && (step !== {{ $i }} || reviewing))">
                            <span>{{ $i + 1 }}</span>
                        </template>
                    </span>
                    {{ $step['label'] }}
                </button>
            @endforeach
        </div>

        <div class="h-1 rounded-full bg-white/10 overflow-hidden">
            <div class="h-full rounded-full bg-brand-400 transition-[width] duration-300" :style="`width: ${pct}%`"></div>
        </div>
    </div>

    <form method="POST" action="{{ $submitUrl }}" x-ref="form" @submit="dirty = false">
        @csrf

        {{-- Which step to reopen on if the server bounces this back with
             errors. Without it a validation failure dumps the client on step
             one with no idea which answer was refused. --}}
        <input type="hidden" name="_step" :value="step">

        @foreach ($steps as $i => $step)
            <div x-show="! reviewing && step === {{ $i }}" x-cloak
                 class="rounded-2xl bg-white/5 ring-1 ring-white/10 p-5 sm:p-6 grid gap-7">
                <div>
                    <h2 class="text-xl font-bold tracking-tight text-white">{{ $step['title'] }}</h2>
                    <p class="mt-1 text-sm text-brand-100/60">{{ $step['blurb'] }}</p>
                </div>

                @foreach ($step['questions'] as $key => $q)
                    @php $visible = BrandBrief::isVisible($key, $answers); @endphp
                    {{-- Conditional questions are rendered but hidden, and the
                         condition is re-evaluated live by Alpine: a client who
                         answers "Yes" must see the follow-up immediately, not
                         after a save. --}}
                    <div @if (isset($q['showIf']))
                            x-show="answers[@js($q['showIf'][0])] === @js($q['showIf'][1])"
                            x-cloak
                         @endif>
                        @include('brief._question', ['key' => $key, 'q' => $q, 'brief' => $brief])
                    </div>
                @endforeach
            </div>
        @endforeach

        {{-- Review. Every step, every answer, each with a way back to it. --}}
        <div x-show="reviewing" x-cloak class="grid gap-4">
            @unless ($submitted)
                <div class="rounded-2xl bg-white/5 ring-1 ring-white/10 p-5">
                    <h2 class="text-lg font-bold text-white">Review your information</h2>
                    <p class="mt-1 text-sm text-brand-100/60">
                        Check anything that looks off before it reaches the team. You can still edit every section.
                    </p>
                </div>
            @endunless

            @foreach ($steps as $i => $step)
                <div class="rounded-2xl bg-white/5 ring-1 ring-white/10 overflow-hidden">
                    <div class="flex items-center justify-between gap-3 px-5 py-3.5 border-b border-white/10">
                        <p class="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.12em] text-brand-300">
                            @if ($stepDone[$i])
                                <span class="grid h-4 w-4 place-items-center rounded-full bg-emerald-400/25 text-emerald-200"><svg class="h-2.5 w-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg></span>
                            @else
                                <span class="rounded-full bg-amber-400/15 px-1.5 py-px text-[9px] tracking-wider text-amber-200">Needs answers</span>
                            @endif
                            {{ $step['label'] }}
                        </p>
                        <button type="button" @click="goTo({{ $i }}); reviewing = false"
                                class="rounded-lg bg-white/10 px-3 py-1.5 text-xs font-semibold uppercase tracking-widest text-white ring-1 ring-white/15 hover:bg-white/15">
                            Edit
                        </button>
                    </div>
                    <dl class="grid gap-x-8 px-5 pb-2 sm:grid-cols-2">
                        @foreach ($step['questions'] as $key => $q)
                            @continue (! BrandBrief::isVisible($key, $answers))
                            @php
                                $shown = $brief->exists ? $brief->displayAnswer($key) : '';
                            @endphp
                            <div @class(['py-3 border-b border-white/5', 'sm:col-span-2' => mb_strlen($shown) > 140])>
                                <dt class="text-xs text-brand-100/50 mb-1">{{ $q['label'] }}</dt>
                                <dd class="text-sm leading-relaxed whitespace-pre-line {{ $shown !== '' ? 'text-white' : (($q['required'] ?? false) ? 'font-semibold text-amber-300' : 'text-brand-100/30') }}">{{ $shown !== '' ? trim($shown) : (($q['required'] ?? false) ? 'Still needed' : 'Not answered') }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            @endforeach

            @if ($showName)
                {{-- Asked last: a name field at the top is the one most likely
                     to make somebody close the tab, and by here they have
                     already decided to send it. --}}
                <div class="rounded-2xl bg-white/5 ring-1 ring-white/10 p-5">
                    <label for="submitted_name" class="block text-base font-semibold text-white">Who is filling this in?</label>
                    <p class="mt-1 text-xs text-brand-100/60">So we know who to come back to with questions.</p>
                    <input type="text" id="submitted_name" name="submitted_name" value="{{ old('submitted_name') }}"
                           placeholder="Your name" autocomplete="name"
                           class="mt-2 block w-full max-w-sm rounded-lg border-0 bg-white/10 px-3.5 py-2.5 text-sm text-white placeholder-brand-100/40 ring-1 ring-inset ring-white/15 focus:ring-2 focus:ring-inset focus:ring-brand-400">
                </div>
            @endif
        </div>

        {{-- Controls. Back / Save & exit / Continue, and on the review screen
             the one irreversible button on the page. --}}
        <div class="flex flex-wrap items-center justify-between gap-2.5 mt-4">
            <button type="button" @click="back()" x-show="step > 0 || reviewing"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-white/10 px-4 py-2.5 text-xs font-semibold uppercase tracking-widest text-white ring-1 ring-white/15 hover:bg-white/15 transition-colors">
                <x-icon name="chevron-left" class="w-4 h-4" /> Back
            </button>
            <div x-show="step === 0 && ! reviewing"></div>

            <div class="flex flex-wrap items-center gap-2.5">
                @if ($exitUrl)
                    <button type="button" @click="saveNow().then(() => window.location = @js($exitUrl))"
                            class="rounded-lg px-4 py-2.5 text-xs font-semibold uppercase tracking-widest text-brand-100/70 hover:text-white transition-colors">
                        Save &amp; exit
                    </button>
                @endif

                <button type="button" x-show="! reviewing" @click="next()"
                        class="rounded-lg bg-brand-400 px-5 py-2.5 text-xs font-semibold uppercase tracking-widest text-brand-900 hover:bg-brand-300 transition-colors">
                    <span x-text="step === {{ count($steps) - 1 }} ? 'Save & review' : 'Save & continue'"></span>
                </button>

                <button type="submit" x-show="reviewing" x-cloak @click="confirmSubmit"
                        class="rounded-lg bg-brand-400 px-5 py-2.5 text-xs font-semibold uppercase tracking-widest text-brand-900 hover:bg-brand-300 transition-colors">
                    {{ $submitLabel }}
                </button>
            </div>
        </div>

        {{-- A failed save gets its own loud, differently-coloured line rather
             than folding into the calm status text below -- that text used
             to say "Answers save as you type" regardless of whether saving
             had ever actually succeeded, which is exactly how a real
             client's brief went unsaved for a full session without them
             noticing anything was wrong. --}}
        <p class="mt-3.5 text-center text-xs" x-show="saveFailed" x-cloak>
            <span class="text-red-300 font-semibold">Your answers aren't saving right now.</span>
            <span class="text-brand-100/50">Please don't close this tab -- try reloading the page in a new tab to check your connection, or contact us if this continues.</span>
        </p>
        <p class="mt-3.5 text-center text-xs text-brand-100/40" x-show="! saveFailed">
            <span x-show="saving">Saving…</span>
            <span x-show="! saving && savedAt" x-cloak>Saved automatically. You can close this and pick up where you left off.</span>
            <span x-show="! saving && ! savedAt">Answers save as you type. You can close this and pick up where you left off.</span>
        </p>
    </form>
</div>

@once
    @push('scripts')
        <script>
            /*
             * The wizard's behaviour, kept out of the markup because three
             * components share it. Autosave is debounced and posts the whole
             * form -- the payload is small and the alternative is tracking
             * which field changed, which is more code and one more thing to
             * get wrong.
             */
            document.addEventListener('alpine:init', () => {
                Alpine.data('briefWizard', (config) => ({
                    step: config.startAt || 0,
                    furthest: config.furthest ?? config.startAt ?? 0,
                    done: [],
                    stepDone: config.stepDone || [],
                    submitted: !! config.submitted,
                    reviewing: !! config.review,
                    saving: false,
                    savedAt: null,
                    dirty: false,
                    answered: config.answered,
                    total: config.total,
                    answers: {},
                    timer: null,
                    saveFailed: false,

                    init() {
                        this.readAnswers();
                        this.markDone();

                        // Any change anywhere in the form schedules a save and
                        // refreshes the live showIf answers.
                        this.$root.addEventListener('input', () => this.touched());
                        this.$root.addEventListener('change', () => this.touched());

                        window.addEventListener('beforeunload', (e) => {
                            if (this.dirty) { e.preventDefault(); e.returnValue = ''; }
                        });
                    },

                    /* Required questions answered -- the truth, not how far this
                       visit has clicked. A sent-in brief is 100%. */
                    get pct() {
                        if (this.submitted) return 100;
                        return this.total ? Math.round((this.answered / this.total) * 100) : 0;
                    },

                    get stepTitle() {
                        return config.titles[this.step] || '';
                    },

                    /* Mirror the form into a plain object so showIf conditions
                       can be evaluated without a round trip. */
                    readAnswers() {
                        const data = new FormData(this.$refs.form);
                        const next = {};
                        for (const [k, v] of data.entries()) {
                            const m = k.match(/^answers\[([^\]]+)\](\[\])?$/);
                            if (!m) continue;
                            if (m[2]) { (next[m[1]] ||= []).push(v); } else { next[m[1]] = v; }
                        }
                        this.answers = next;
                    },

                    touched() {
                        this.dirty = true;
                        this.readAnswers();
                        clearTimeout(this.timer);
                        this.timer = setTimeout(() => this.saveNow(), 900);
                    },

                    async saveNow() {
                        clearTimeout(this.timer);
                        this.saving = true;
                        try {
                            const res = await fetch(config.saveUrl, {
                                method: 'POST',
                                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                                body: new FormData(this.$refs.form),
                            });
                            /*
                             * fetch() only rejects on a NETWORK failure (DNS,
                             * connection refused) -- an HTTP error response
                             * (419, 422, 500, a throttle 429) resolves
                             * normally with res.ok === false and would
                             * previously fall straight through this block
                             * silently, with nothing telling the client their
                             * answers were not actually being saved. This is
                             * the exact bug that lost a real client's brief
                             * (Thillai Pets Clinic): the session expired
                             * partway through a long form, every autosave
                             * after that quietly 419'd, and the one visible
                             * signal ("Saved automatically" vs "Answers save
                             * as you type") never distinguished "saving" from
                             * "has never once succeeded" clearly enough to
                             * notice.
                             */
                            if (res.ok) {
                                const json = await res.json();
                                this.answered = json.answered;
                                this.total = json.total;
                                this.savedAt = json.saved_at;
                                this.dirty = false;
                                this.saveFailed = false;
                            } else {
                                this.saveFailed = true;
                            }
                        } catch (e) {
                            // A genuine network failure -- same visible
                            // treatment as an HTTP error response. The
                            // answers are still in the form and beforeunload
                            // still guards the tab either way, but the client
                            // needs to know saving is NOT currently working
                            // rather than assume it is.
                            this.saveFailed = true;
                        }
                        this.saving = false;
                    },

                    markDone() {
                        const done = new Set(this.stepDone);
                        for (let i = 0; i < this.step; i++) done.add(i);
                        this.done = [...done];
                    },

                    goTo(i) {
                        if (i > this.furthest) return;
                        this.reviewing = false;
                        this.step = i;
                        this.markDone();
                        window.scrollTo({ top: 0, behavior: 'smooth' });
                    },

                    next() {
                        this.saveNow();
                        if (this.step === config.steps - 1) {
                            this.reviewing = true;
                            this.furthest = config.steps - 1;
                        } else {
                            this.step += 1;
                            this.furthest = Math.max(this.furthest, this.step);
                        }
                        this.markDone();
                        window.scrollTo({ top: 0, behavior: 'smooth' });
                    },

                    back() {
                        if (this.reviewing) { this.reviewing = false; return; }
                        this.step = Math.max(0, this.step - 1);
                        this.markDone();
                        window.scrollTo({ top: 0, behavior: 'smooth' });
                    },

                    confirmSubmit(e) {
                        if (!window.confirm(@js($confirm))) e.preventDefault();
                    },
                }));

                Alpine.data('chipGroup', (config) => ({
                    multi: config.multi,
                    name: config.name,
                    selected: config.selected || [],

                    has(option) { return this.selected.includes(option); },

                    toggle(option) {
                        if (!this.multi) {
                            this.selected = this.has(option) ? [] : [option];
                            return;
                        }
                        // "None" is exclusive: it is the answer that says there
                        // is nothing to list, so it cannot sit beside items.
                        if (option === 'None') {
                            this.selected = this.has('None') ? [] : ['None'];
                            return;
                        }
                        this.selected = this.has(option)
                            ? this.selected.filter((x) => x !== option)
                            : [...this.selected.filter((x) => x !== 'None'), option];
                    },
                }));

                Alpine.data('urlList', (config) => ({
                    rows: config.rows,
                    max: config.max,
                    valid(v) { return /^https?:\/\/[^\s.]+\.[^\s]{2,}$/i.test((v || '').trim()); },
                }));
            });
        </script>
    @endpush
@endonce
