<x-app-layout title="Shoot calendar">
    <x-slot name="header">
        <x-page-header title="Shoot calendar" subtitle="Every shoot by date. Pick a day, filter, or switch to the list.">
            <x-slot name="actions">
                <x-btn :href="route('my.shoots')" variant="secondary">Shoot updater</x-btn>
                <x-btn :href="route('shoots.index')" variant="secondary">Status board</x-btn>
                @can('shoots.create')
                    <x-btn :href="route('shoots.create')">Plan a shoot</x-btn>
                @endcan
            </x-slot>
        </x-page-header>
    </x-slot>

    <script>
        window.shootCalendar = function (initial, opts) {
            return {
                data: initial,
                view: localStorage.getItem('shootCal.view') || 'cal',
                selected: null,
                loading: false,
                failed: false,
                q: '',
                mine: false,
                statuses: { planned: true, confirmed: true, completed: true, cancelled: true },
                scriptOnly: false,
                touchX: null,

                init() {
                    this.selected = this.defaultDay();
                    this.$watch('view', v => localStorage.setItem('shootCal.view', v));
                    window.addEventListener('popstate', e => {
                        const m = (e.state && e.state.month) || new URL(location).searchParams.get('month');
                        if (m) this.load(m, false);
                    });
                },

                // ---- helpers ----
                pad(n) { return String(n).padStart(2, '0'); },
                ymd(d) { return d.getFullYear() + '-' + this.pad(d.getMonth() + 1) + '-' + this.pad(d.getDate()); },
                parse(s) { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); },
                monthStart() { return this.parse(this.data.month + '-01'); },
                defaultDay() {
                    return this.data.today.slice(0, 7) === this.data.month ? this.data.today : this.data.month + '-01';
                },
                dayLabel(s, long) {
                    return this.parse(s).toLocaleDateString('en-IN', long
                        ? { weekday: 'long', day: 'numeric', month: 'long' }
                        : { weekday: 'short', day: 'numeric', month: 'short' });
                },
                fmtTime(t) {
                    if (!t) return '';
                    let [h, m] = t.split(':').map(Number);
                    const ap = h >= 12 ? 'pm' : 'am';
                    h = h % 12 || 12;
                    return h + (m ? ':' + this.pad(m) : '') + ap;
                },

                // ---- filtering ----
                visible(s) {
                    if (!this.statuses[s.status]) return false;
                    if (this.mine && !s.mine) return false;
                    if (this.scriptOnly && !s.script_pending) return false;
                    const q = this.q.trim().toLowerCase();
                    if (q && ![s.title, s.client, s.location, ...s.crew.map(c => c.name)]
                        .some(v => v && v.toLowerCase().includes(q))) return false;
                    return true;
                },
                get shown() { return this.data.shoots.filter(s => this.visible(s)); },
                get filtered() {
                    return this.q.trim() !== '' || this.mine || this.scriptOnly
                        || Object.values(this.statuses).some(v => !v);
                },
                clearFilters() {
                    this.q = ''; this.mine = false; this.scriptOnly = false;
                    Object.keys(this.statuses).forEach(k => this.statuses[k] = true);
                },
                only(status) {
                    const already = Object.entries(this.statuses).every(([k, v]) => v === (k === status));
                    Object.keys(this.statuses).forEach(k => this.statuses[k] = already ? true : k === status);
                    this.scriptOnly = false;
                },
                onDay(date) { return this.shown.filter(s => s.date === date); },

                // ---- numbers ----
                count(fn) { return this.data.shoots.filter(fn).length; },
                get stats() {
                    return {
                        total: this.data.shoots.filter(s => s.status !== 'cancelled').length,
                        confirmed: this.count(s => s.status === 'confirmed'),
                        planned: this.count(s => s.status === 'planned'),
                        script: this.count(s => s.script_pending),
                        wrapped: this.count(s => s.status === 'completed'),
                    };
                },

                // ---- grid ----
                get cells() {
                    const first = this.monthStart();
                    const start = new Date(first);
                    start.setDate(1 - ((first.getDay() + 6) % 7));
                    const last = new Date(first.getFullYear(), first.getMonth() + 1, 0);
                    const end = new Date(last);
                    end.setDate(last.getDate() + (7 - ((last.getDay() + 6) % 7) - 1));
                    const out = [];
                    for (let d = new Date(start); d <= end; d.setDate(d.getDate() + 1)) {
                        const key = this.ymd(d);
                        out.push({
                            key,
                            n: d.getDate(),
                            inMonth: d.getMonth() === first.getMonth(),
                            today: key === this.data.today,
                            past: key < this.data.today,
                            shoots: d.getMonth() === first.getMonth() ? this.onDay(key) : [],
                        });
                    }
                    return out;
                },

                // ---- list ----
                get groups() {
                    const by = {};
                    this.shown.forEach(s => (by[s.date] = by[s.date] || []).push(s));
                    return Object.keys(by).sort().map(date => ({ date, shoots: by[date], past: date < this.data.today }));
                },
                get nextUp() {
                    const now = this.data.today;
                    return this.shown.find(s => s.date > this.selected && s.date >= now && s.status !== 'cancelled') || null;
                },

                // ---- months ----
                shift(delta) {
                    const d = this.monthStart();
                    d.setMonth(d.getMonth() + delta);
                    this.load(d.getFullYear() + '-' + this.pad(d.getMonth() + 1));
                },
                goToday() {
                    const m = this.data.today.slice(0, 7);
                    if (m === this.data.month) { this.selected = this.data.today; return; }
                    this.load(m).then(() => this.selected = this.data.today);
                },
                async load(month, push = true) {
                    this.loading = true; this.failed = false;
                    try {
                        const url = new URL(opts.endpoint, location.origin);
                        url.searchParams.set('month', month);
                        url.searchParams.set('format', 'json');
                        const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                        if (!res.ok) throw new Error(res.status);
                        this.data = await res.json();
                        this.selected = this.defaultDay();
                        if (push) history.pushState({ month }, '', opts.endpoint + '?month=' + month);
                    } catch (e) {
                        this.failed = true;
                    } finally {
                        this.loading = false;
                    }
                },
                pick(key, inMonth) {
                    if (!inMonth) { this.shift(key < this.data.month + '-01' ? -1 : 1); return; }
                    this.selected = key;
                    if (window.innerWidth < 1024) this.$nextTick(() => this.$refs.agenda?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
                },
                step(days) {
                    const d = this.parse(this.selected);
                    d.setDate(d.getDate() + days);
                    const key = this.ymd(d);
                    if (key.slice(0, 7) !== this.data.month) {
                        this.load(key.slice(0, 7)).then(() => this.selected = key);
                    } else {
                        this.selected = key;
                    }
                },
                keys(e) {
                    if (/INPUT|TEXTAREA|SELECT/.test(e.target.tagName) || e.metaKey || e.ctrlKey || e.altKey) return;
                    const map = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
                    if (e.key in map && this.view === 'cal') { e.preventDefault(); this.step(map[e.key]); }
                    else if (e.key === '[') this.shift(-1);
                    else if (e.key === ']') this.shift(1);
                    else if (e.key === 't') this.goToday();
                    else if (e.key === 'c') this.view = 'cal';
                    else if (e.key === 'l') this.view = 'list';
                    else if (e.key === '/') { e.preventDefault(); this.$refs.search.focus(); }
                },
                swipeStart(e) { this.touchX = e.touches[0].clientX; },
                swipeEnd(e) {
                    if (this.touchX === null) return;
                    const dx = e.changedTouches[0].clientX - this.touchX;
                    if (Math.abs(dx) > 70) this.shift(dx < 0 ? 1 : -1);
                    this.touchX = null;
                },

                // ---- look ----
                tone(s) {
                    if (s.status === 'cancelled') return 'cancelled';
                    if (s.status === 'completed') return 'done';
                    if (s.script_pending) return 'warn';
                    return s.status === 'confirmed' ? 'ok' : 'planned';
                },
                pillText(s) {
                    if (s.status === 'cancelled') return 'Cancelled';
                    if (s.status === 'completed') return 'Wrapped';
                    if (s.script_pending) return s.script === 'none' ? 'No script yet' : 'Script pending';
                    return s.status_label;
                },
                createUrl(date) { return opts.create ? opts.create + '?date=' + date : null; },
            };
        };
    </script>

    <style>
        [x-cloak]{display:none!important}
        .sc-ok{--c:#4ade80}.sc-warn{--c:#fbbf24}.sc-planned{--c:#67bcd4}.sc-done{--c:#94a3b8}.sc-cancelled{--c:#64748b}
        .sc-dot{background:var(--c)}
        .sc-bar{background:var(--c)}
        .sc-chip{background:color-mix(in srgb,var(--c) 16%,transparent);color:color-mix(in srgb,var(--c) 85%,white)}
        .sc-pill{background:color-mix(in srgb,var(--c) 18%,transparent);color:color-mix(in srgb,var(--c) 90%,white);box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--c) 35%,transparent)}
        .sc-cancelled.sc-chip{text-decoration:line-through}
        @keyframes sc-in{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:none}}
        .sc-in{animation:sc-in .22s ease-out both}
        @media (prefers-reduced-motion:reduce){.sc-in{animation:none}}
    </style>

    @php
        $opts = [
            'endpoint' => route('shoots.calendar'),
            'create' => auth()->user()->can('shoots.create') ? route('shoots.create') : null,
        ];
    @endphp

    <div x-data="shootCalendar(@js($payload), @js($opts))" @keydown.window="keys($event)" class="space-y-4">

        {{-- Month, today, view switch --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2">
                <button type="button" @click="shift(-1)" aria-label="Previous month"
                        class="inline-flex items-center justify-center w-10 h-10 rounded-lg bg-white/10 ring-1 ring-white/15 text-brand-100/80 hover:bg-white/[0.16] hover:text-white transition">
                    <x-icon name="chevron-left" class="w-5 h-5" />
                </button>
                <div class="min-w-[9.5rem] text-center">
                    <p class="font-bold text-white text-lg leading-tight" x-text="data.label">{{ $month->format('F Y') }}</p>
                    <p class="text-[11px] text-brand-100/60 h-4">
                        <span x-show="loading" x-cloak>Loading…</span>
                        <span x-show="failed" x-cloak class="text-red-300">Couldn't load. Try again.</span>
                    </p>
                </div>
                <button type="button" @click="shift(1)" aria-label="Next month"
                        class="inline-flex items-center justify-center w-10 h-10 rounded-lg bg-white/10 ring-1 ring-white/15 text-brand-100/80 hover:bg-white/[0.16] hover:text-white transition">
                    <x-icon name="chevron-right" class="w-5 h-5" />
                </button>
                <button type="button" @click="goToday()"
                        class="ml-1 h-10 px-3 rounded-lg text-sm font-semibold text-brand-200 ring-1 ring-brand-400/40 hover:bg-brand-400/10 transition">Today</button>
            </div>

            <div class="inline-flex rounded-xl bg-white/5 ring-1 ring-white/10 p-1" role="tablist">
                <button type="button" role="tab" @click="view = 'cal'" :aria-selected="view === 'cal'"
                        :class="view === 'cal' ? 'bg-white text-brand-900' : 'text-brand-100/70 hover:text-white'"
                        class="px-4 py-1.5 rounded-lg text-sm font-semibold transition">Calendar</button>
                <button type="button" role="tab" @click="view = 'list'" :aria-selected="view === 'list'"
                        :class="view === 'list' ? 'bg-white text-brand-900' : 'text-brand-100/70 hover:text-white'"
                        class="px-4 py-1.5 rounded-lg text-sm font-semibold transition">List</button>
            </div>
        </div>

        {{-- Numbers that double as filters --}}
        <div class="grid grid-cols-2 sm:grid-cols-5 gap-2" :class="loading && 'opacity-60'">
            @foreach ([
                ['total', 'Shoots this month', 'text-white', "clearFilters()", "!filtered"],
                ['confirmed', 'Confirmed', 'text-green-300', "only('confirmed')", "statuses.confirmed && !statuses.planned && !scriptOnly"],
                ['planned', 'Not confirmed yet', 'text-brand-300', "only('planned')", "statuses.planned && !statuses.confirmed && !scriptOnly"],
                ['script', 'Script pending', 'text-amber-300', "clearFilters(); scriptOnly = true", "scriptOnly"],
                ['wrapped', 'Wrapped', 'text-slate-300', "only('completed')", "statuses.completed && !statuses.planned && !scriptOnly"],
            ] as [$key, $label, $color, $click, $active])
                <button type="button" @click="{{ $click }}"
                        :class="({{ $active }}) ? 'ring-2 ring-brand-400 bg-brand-400/10' : 'ring-1 ring-white/10 bg-brand-900/40 hover:bg-white/[0.06]'"
                        class="text-left rounded-2xl px-4 py-3 transition {{ $key === 'total' ? 'col-span-2 sm:col-span-1' : '' }}">
                    <span class="block text-2xl font-bold {{ $color }}" x-text="stats.{{ $key }}">0</span>
                    <span class="block text-[11px] text-brand-100/60 mt-0.5">{{ $label }}</span>
                </button>
            @endforeach
        </div>

        {{-- Search and filters --}}
        <div class="flex flex-wrap items-center gap-2">
            <div class="relative flex-1 min-w-[12rem] max-w-sm">
                <input x-ref="search" x-model.debounce.150ms="q" type="search" placeholder="Search client, crew, place…  ( / )"
                       class="w-full h-10 rounded-xl bg-white/5 border-0 ring-1 ring-white/10 focus:ring-2 focus:ring-brand-400 text-sm text-white placeholder:text-brand-100/40 px-3">
            </div>
            <button type="button" @click="mine = !mine" :aria-pressed="mine"
                    :class="mine ? 'bg-brand-400 text-brand-900' : 'bg-white/5 text-brand-100/80 ring-1 ring-white/10 hover:text-white'"
                    class="h-10 px-3 rounded-xl text-sm font-semibold transition">My shoots</button>
            <template x-for="[key, label] in [['planned','Planned'],['confirmed','Confirmed'],['completed','Wrapped'],['cancelled','Cancelled']]" :key="key">
                <button type="button" @click="statuses[key] = !statuses[key]" :aria-pressed="!!statuses[key]"
                        :class="statuses[key] ? 'bg-white/10 text-white ring-white/20' : 'text-brand-100/40 ring-white/10 line-through'"
                        class="h-8 px-3 rounded-full text-xs font-semibold ring-1 transition" x-text="label"></button>
            </template>
            <button type="button" x-show="filtered" x-cloak @click="clearFilters()"
                    class="text-xs font-semibold text-brand-300 hover:text-brand-200 px-2">Clear filters</button>
        </div>

        <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_380px] lg:gap-5 lg:items-start"
             :class="view === 'list' && 'lg:!block'">

            {{-- Month grid --}}
            <section x-show="view === 'cal'" class="rounded-2xl bg-brand-900/40 ring-1 ring-white/10 p-2 sm:p-3"
                     :class="loading && 'opacity-60'" @touchstart.passive="swipeStart($event)" @touchend.passive="swipeEnd($event)">
                <div class="grid grid-cols-7 gap-1 mb-1">
                    @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $label)
                        <div class="text-center lg:text-left lg:px-2 text-[11px] font-semibold text-brand-100/60 uppercase tracking-wide py-1">{{ $label }}</div>
                    @endforeach
                </div>
                <div class="grid grid-cols-7 gap-1">
                    <template x-for="c in cells" :key="c.key">
                        <button type="button" @click="pick(c.key, c.inMonth)" :aria-label="c.key + ', ' + c.shoots.length + ' shoots'"
                                :aria-pressed="selected === c.key"
                                :class="[
                                    !c.inMonth ? 'opacity-30' : '',
                                    selected === c.key ? 'bg-brand-400/15 ring-2 ring-brand-400' : 'lg:ring-1 lg:ring-white/10 hover:bg-white/[0.05]',
                                ]"
                                class="min-h-[54px] lg:min-h-[104px] rounded-xl p-1 lg:p-1.5 flex flex-col items-center lg:items-stretch gap-1 text-left transition">
                            <span class="w-7 h-7 leading-7 text-center rounded-full text-sm font-semibold shrink-0"
                                  :class="c.today ? 'bg-white text-brand-900' : (c.past ? 'text-brand-100/50' : 'text-brand-100/90')"
                                  x-text="c.n"></span>
                            {{-- phone: dots --}}
                            <span class="flex gap-0.5 lg:hidden">
                                <template x-for="s in c.shoots.slice(0, 4)" :key="s.id">
                                    <i class="w-1.5 h-1.5 rounded-full sc-dot" :class="'sc-' + tone(s)"></i>
                                </template>
                            </span>
                            {{-- desktop: chips --}}
                            <span class="hidden lg:flex flex-col gap-0.5 min-w-0">
                                <template x-for="s in c.shoots.slice(0, 3)" :key="s.id">
                                    <span class="sc-chip rounded-md px-1.5 py-0.5 text-[11px] font-semibold truncate" :class="'sc-' + tone(s)"
                                          :title="s.title" x-text="s.time + ' ' + (s.client || s.short)"></span>
                                </template>
                                <span x-show="c.shoots.length > 3" class="text-[10px] text-brand-100/60 px-1" x-text="'+' + (c.shoots.length - 3) + ' more'"></span>
                            </span>
                        </button>
                    </template>
                </div>
                <div class="flex flex-wrap gap-x-4 gap-y-1 mt-3 px-1 text-[11px] text-brand-100/60">
                    <span class="inline-flex items-center gap-1.5"><i class="w-2 h-2 rounded-full sc-dot sc-ok"></i>Confirmed</span>
                    <span class="inline-flex items-center gap-1.5"><i class="w-2 h-2 rounded-full sc-dot sc-planned"></i>Planned</span>
                    <span class="inline-flex items-center gap-1.5"><i class="w-2 h-2 rounded-full sc-dot sc-warn"></i>Script pending</span>
                    <span class="inline-flex items-center gap-1.5"><i class="w-2 h-2 rounded-full sc-dot sc-done"></i>Wrapped</span>
                    <span class="inline-flex items-center gap-1.5"><i class="w-2 h-2 rounded-full sc-dot sc-cancelled"></i>Cancelled</span>
                    <span class="hidden lg:inline ml-auto">Arrow keys move the day · [ ] change month · T today · / search</span>
                </div>
            </section>

            {{-- Day agenda (calendar view) --}}
            <section x-show="view === 'cal'" x-ref="agenda" class="mt-4 lg:mt-0 lg:sticky lg:top-4 scroll-mt-4" aria-live="polite">
                <div class="flex items-baseline justify-between mb-2 px-0.5">
                    <h2 class="text-base font-bold text-white">
                        <span x-text="dayLabel(selected, true)"></span>
                        <span x-show="selected === data.today" class="ml-1 align-middle text-[11px] font-bold text-brand-900 bg-brand-300 rounded-full px-2 py-0.5">Today</span>
                    </h2>
                    <div class="flex items-center gap-1">
                        <button type="button" @click="step(-1)" class="w-8 h-8 rounded-lg text-brand-100/70 hover:bg-white/10" aria-label="Previous day">‹</button>
                        <button type="button" @click="step(1)" class="w-8 h-8 rounded-lg text-brand-100/70 hover:bg-white/10" aria-label="Next day">›</button>
                    </div>
                </div>

                <div class="space-y-2">
                    <template x-for="(s, i) in onDay(selected)" :key="s.id">
                        @include('shoots._calendar-card')
                    </template>
                </div>

                <div x-show="onDay(selected).length === 0" class="rounded-2xl border border-dashed border-white/15 px-4 py-6 text-center">
                    <p class="text-sm text-brand-100/60" x-text="filtered && data.shoots.some(s => s.date === selected) ? 'Shoots on this day are hidden by your filters.' : 'No shoots on this day.'"></p>
                    <a x-show="createUrl(selected) && selected >= data.today" :href="createUrl(selected)"
                       class="inline-block mt-2 text-sm font-semibold text-brand-300 hover:text-brand-200">+ Plan a shoot on this day</a>
                </div>

                <template x-if="nextUp">
                    <div class="mt-5">
                        <div class="flex items-baseline justify-between mb-2 px-0.5">
                            <h3 class="text-sm font-bold text-white">Next up</h3>
                            <button type="button" class="text-xs text-brand-300 hover:text-brand-200" @click="selected = nextUp.date" x-text="dayLabel(nextUp.date) + ' →'"></button>
                        </div>
                        <template x-for="(s, i) in [nextUp]" :key="'n' + s.id">
                            @include('shoots._calendar-card')
                        </template>
                    </div>
                </template>
            </section>

            {{-- Whole month as a list --}}
            <section x-show="view === 'list'" x-cloak class="max-w-3xl mx-auto" :class="loading && 'opacity-60'">
                <template x-for="g in groups" :key="g.date">
                    <div class="mb-5" :class="g.past && 'opacity-70'">
                        <div class="flex items-baseline justify-between mb-2 px-0.5">
                            <h2 class="text-sm font-bold text-white">
                                <span x-text="dayLabel(g.date)"></span>
                                <span x-show="g.date === data.today" class="ml-1 text-[11px] font-bold text-brand-900 bg-brand-300 rounded-full px-2 py-0.5">Today</span>
                            </h2>
                            <span class="text-xs text-brand-100/50" x-text="g.shoots.length + (g.shoots.length === 1 ? ' shoot' : ' shoots')"></span>
                        </div>
                        <div class="space-y-2">
                            <template x-for="(s, i) in g.shoots" :key="s.id">
                                @include('shoots._calendar-card')
                            </template>
                        </div>
                    </div>
                </template>
                <div x-show="groups.length === 0" class="rounded-2xl border border-dashed border-white/15 px-4 py-8 text-center text-sm text-brand-100/60"
                     x-text="filtered ? 'No shoots match these filters this month.' : 'No shoots this month.'"></div>
            </section>
        </div>
    </div>
</x-app-layout>
