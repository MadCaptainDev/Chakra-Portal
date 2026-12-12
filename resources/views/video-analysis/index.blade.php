{{--
    Video Analysis: every posted reel by type, length, edit time, views and
    editor. A shell drawn by resources/js/video-analysis.js from one fetch of
    video-analysis/data; every filter, grouping and sort happens in the
    browser, so nothing reloads.
--}}
@php
    $chip = 'h-9 rounded-full px-3.5 text-[13px] font-semibold ring-1 transition duration-200';
    $select = 'h-9 rounded-full border-0 bg-white/[0.06] py-0 pl-3.5 pr-8 text-[13px] text-white ring-1 ring-white/10 transition hover:ring-white/25 focus:ring-brand-400';
    $tiles = [
        ['Posted reels', 'totals.videos', 'num', 'text-brand-200', "'in this period'"],
        ['Total views', 'totals.totalViews', 'num', 'text-emerald-300', "totals.withViews + ' with Instagram numbers'"],
        ['Median views', 'totals.median', 'num', 'text-white', "'average ' + num(totals.avg)"],
        ['Engagement rate', null, null, 'text-white', "'likes, comments, shares, saves ÷ reach'"],
        ['Avg edit time', 'totals.edit', 'mins', 'text-white', "totals.editHours + ' h of editing in all'"],
        ['Shoot → post', 'totals.s2p', 'days', 'text-white', "'average · typical length ' + len(totals.duration)"],
    ];
@endphp
<x-app-layout title="Video Analysis">
    <style>
        @keyframes va-rise { from { opacity: 0; transform: translateY(8px) } to { opacity: 1; transform: none } }
        .va-rise { animation: va-rise .45s cubic-bezier(.2,.8,.2,1) both }
        .va-bar { transition: width .6s cubic-bezier(.2,.8,.2,1), height .6s cubic-bezier(.2,.8,.2,1), background-color .3s }
        .va-shimmer { background: linear-gradient(90deg, rgba(255,255,255,.04) 25%, rgba(255,255,255,.09) 37%, rgba(255,255,255,.04) 63%); background-size: 400% 100%; animation: va-shimmer 1.4s ease infinite }
        @keyframes va-shimmer { 0% { background-position: 100% 50% } 100% { background-position: 0 50% } }
        @media (prefers-reduced-motion: reduce) { .va-rise, .va-shimmer { animation: none } .va-bar { transition: none } }
    </style>

    <div class="mx-auto max-w-[1400px] space-y-5 pb-16" x-data="videoAnalysis(@js(['data' => route('video-analysis.data')]), @js($labels))">
        @include('planner._tabs')

        {{-- ——— Heading ——— --}}
        <header class="flex flex-wrap items-end gap-3">
            <div class="mr-auto">
                <h1 class="text-[28px] font-extrabold tracking-tight text-white">Video Analysis</h1>
                <p class="text-sm text-brand-100/60">Every posted reel: what type, how long, how long it took, how it did, who made it.</p>
            </div>
            <button type="button" @click="csv()" :disabled="loading || !filtered.length"
                    class="inline-flex h-10 items-center gap-2 rounded-xl bg-white/10 px-4 text-sm font-semibold text-white transition hover:bg-white/15 disabled:opacity-40">
                <x-icon name="document" class="h-4 w-4" /> Export CSV
            </button>
        </header>

        {{-- ——— Filters: instant, and kept in the address bar ——— --}}
        <div class="sticky top-0 z-20 -mx-2 space-y-2 rounded-2xl bg-[#132a38]/85 px-2 py-2 backdrop-blur-md">
            <div class="flex flex-wrap items-center gap-2">
                <template x-for="r in [['30', '30 days'], ['90', '90 days'], ['month', 'This month'], ['365', '12 months'], ['all', 'All time'], ['custom', 'Dates']]" :key="r[0]">
                    <button type="button" @click="setRange(r[0])" class="{{ $chip }}"
                            :class="range === r[0] ? 'bg-brand-400 text-brand-900 ring-brand-400' : 'text-brand-100/70 ring-white/15 hover:text-white'" x-text="r[1]"></button>
                </template>
                <span x-show="range === 'custom'" x-cloak x-transition.opacity class="inline-flex items-center gap-1.5 text-xs text-brand-100/60">
                    <input type="date" x-model="from" class="{{ $select }} pr-3 [color-scheme:dark]" aria-label="From">
                    to
                    <input type="date" x-model="to" class="{{ $select }} pr-3 [color-scheme:dark]" aria-label="To">
                </span>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <select x-model="f.format" class="{{ $select }}" aria-label="Type">
                    <option value="">Every type</option>
                    <template x-for="(name, key) in labels.format" :key="key"><option :value="key" x-text="name" :selected="f.format === key"></option></template>
                </select>
                <select x-model="f.client" class="{{ $select }} max-w-[190px]" aria-label="Client">
                    <option value="">Every client</option>
                    <template x-for="c in options('c')" :key="c"><option :value="c" x-text="c" :selected="f.client === c"></option></template>
                </select>
                <select x-model="f.editor" class="{{ $select }}" aria-label="Editor">
                    <option value="">Every editor</option>
                    <template x-for="e in options('e')" :key="e"><option :value="e" x-text="e" :selected="f.editor === e"></option></template>
                </select>
                <select x-model="f.duration" class="{{ $select }}" aria-label="Length">
                    <option value="">Any length</option>
                    <template x-for="(name, key) in labels.duration" :key="key"><option :value="key" x-text="name" :selected="f.duration === key"></option></template>
                </select>
                <select x-model="f.edit_time" class="{{ $select }}" aria-label="Edit time">
                    <option value="">Any edit time</option>
                    <template x-for="(name, key) in labels.edit_time" :key="key"><option :value="key" x-text="name" :selected="f.edit_time === key"></option></template>
                </select>
                <select x-model="f.performance" class="{{ $select }}" aria-label="Views">
                    <option value="">Any views</option>
                    <template x-for="(name, key) in labels.performance" :key="key"><option :value="key" x-text="name" :selected="f.performance === key"></option></template>
                </select>
                <input type="search" x-model.debounce.150ms="f.q" placeholder="Search titles"
                       class="h-9 w-48 rounded-full border-0 bg-white/[0.06] px-3.5 text-[13px] text-white ring-1 ring-white/10 placeholder:text-brand-100/40 focus:ring-brand-400">
                <button type="button" x-show="activeFilters" x-cloak x-transition.opacity @click="clear()" class="text-xs font-semibold text-brand-300 hover:text-white"
                        x-text="'Clear ' + activeFilters + (activeFilters === 1 ? ' filter' : ' filters')"></button>
                <span class="ml-auto text-xs tabular-nums text-brand-100/50" x-show="!loading" x-text="filtered.length + ' of ' + rows.length + ' reels'"></span>
            </div>
        </div>

        {{-- ——— Loading / failed ——— --}}
        <template x-if="loading">
            <div class="space-y-4">
                <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
                    @for ($n = 0; $n < 6; $n++)<div class="va-shimmer h-[104px] rounded-2xl"></div>@endfor
                </div>
                <div class="grid gap-3 md:grid-cols-3">@for ($n = 0; $n < 3; $n++)<div class="va-shimmer h-[92px] rounded-2xl"></div>@endfor</div>
                <div class="va-shimmer h-[340px] rounded-2xl"></div>
            </div>
        </template>
        <p x-show="failed" x-cloak class="rounded-2xl bg-red-500/10 p-5 text-sm text-red-200 ring-1 ring-red-400/30">Could not load the reels. Refresh the page to try again.</p>

        <template x-if="!loading && !failed">
            <div class="space-y-5">
                {{-- ——— The headline numbers (they count up when a filter changes) ——— --}}
                <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
                    @foreach ($tiles as $n => [$label, $value, $fmt, $color, $sub])
                        <div class="va-rise relative overflow-hidden rounded-2xl bg-white/[0.05] p-4 ring-1 ring-white/10" style="animation-delay: {{ $n * 40 }}ms">
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-brand-100/55">{{ $label }}</p>
                            @if ($value === null)
                                <p class="mt-2 text-2xl font-bold tabular-nums {{ $color }}" x-text="totals.engagement === null ? '—' : (totals.engagement * 100).toFixed(1) + '%'"></p>
                            @else
                                <p class="mt-2 text-2xl font-bold tabular-nums {{ $color }}" x-effect="count($el, {{ $value }}, '{{ $fmt }}')">—</p>
                            @endif
                            <p class="mt-1 truncate text-xs text-brand-100/50" x-text="{{ $sub }}"></p>
                        </div>
                    @endforeach
                </div>

                {{-- ——— What the numbers say ——— --}}
                <section x-show="insights.length" class="space-y-2">
                    <h2 class="text-sm font-semibold text-white">What stands out</h2>
                    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        <template x-for="(i, n) in insights" :key="i.title">
                            <button type="button" @click="i.pick && pick(i.pick[0], i.pick[1])"
                                    class="va-rise group flex items-start gap-3 rounded-2xl p-4 text-left ring-1 transition duration-200 hover:-translate-y-0.5"
                                    :style="`animation-delay:${n * 60}ms`"
                                    :class="{ good: 'bg-emerald-400/[0.07] ring-emerald-300/20 hover:ring-emerald-300/40', bad: 'bg-red-400/[0.07] ring-red-300/20 hover:ring-red-300/40', warn: 'bg-amber-400/[0.07] ring-amber-300/20 hover:ring-amber-300/40', info: 'bg-white/[0.04] ring-white/10 hover:ring-white/25' }[i.tone]">
                                <span class="text-xl leading-none" x-text="i.icon"></span>
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold text-white" x-text="i.title"></span>
                                    <span class="mt-0.5 block text-xs leading-relaxed text-brand-100/65" x-text="i.text"></span>
                                    <span x-show="!!i.pick" class="mt-1.5 block text-[11px] font-semibold text-brand-300 opacity-0 transition group-hover:opacity-100">Show these reels →</span>
                                </span>
                            </button>
                        </template>
                    </div>
                </section>

                <div class="grid gap-5 xl:grid-cols-[1fr_380px]">
                    {{-- ——— Breakdown ——— --}}
                    <section class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10 sm:p-5">
                        <div class="flex flex-wrap items-center gap-3">
                            <div class="flex flex-wrap gap-1 rounded-xl bg-black/20 p-1" role="tablist" aria-label="Break down by">
                                <template x-for="g in groups" :key="g[0]">
                                    <button type="button" role="tab" @click="group = g[0]" :aria-selected="group === g[0] ? 'true' : 'false'"
                                            class="h-8 rounded-lg px-3 text-[13px] font-semibold transition duration-200"
                                            :class="group === g[0] ? 'bg-white text-brand-900 shadow' : 'text-brand-100/60 hover:text-white'" x-text="g[1]"></button>
                                </template>
                            </div>
                            <label class="ml-auto inline-flex items-center gap-2 text-xs text-brand-100/55">
                                Bars show
                                <select x-model="metric" class="{{ $select }} h-8">
                                    <template x-for="m in metrics" :key="m[0]"><option :value="m[0]" x-text="m[1]" :selected="metric === m[0]"></option></template>
                                </select>
                            </label>
                        </div>

                        <div class="mt-4 grid grid-cols-[minmax(0,1fr)_56px_64px_64px_60px] items-center gap-x-3 px-2 text-[10.5px] font-semibold uppercase tracking-wider text-brand-100/40">
                            <span>Segment</span><span class="text-right">Reels</span><span class="text-right">Median</span><span class="text-right">Edit</span><span class="text-right">vs usual</span>
                        </div>
                        <div class="mt-1 space-y-1">
                            <template x-for="(s, n) in segments" :key="group + ':' + s.key">
                                <button type="button" @click="pick(group, s.key)"
                                        class="va-rise grid w-full grid-cols-[minmax(0,1fr)_56px_64px_64px_60px] items-center gap-x-3 rounded-xl px-2 py-2 text-left text-[13px] transition hover:bg-white/[0.05]"
                                        :style="`animation-delay:${Math.min(n, 12) * 25}ms`"
                                        :class="f[group] !== undefined && f[group] !== '' && f[group] === s.key ? 'bg-brand-400/10 ring-1 ring-brand-400/50' : ''">
                                    <span class="min-w-0">
                                        <span class="flex items-baseline justify-between gap-2">
                                            <span class="truncate font-medium text-white" x-text="s.name"></span>
                                            <span class="shrink-0 text-[11px] tabular-nums text-brand-100/50" x-text="metricText(s)"></span>
                                        </span>
                                        <span class="mt-1 block h-1.5 overflow-hidden rounded-full bg-white/[0.06]">
                                            <span class="va-bar block h-full rounded-full"
                                                  :class="s.lift === null ? 'bg-brand-400/60' : (s.lift >= 1.15 ? 'bg-emerald-400' : (s.lift <= 0.85 ? 'bg-red-400/80' : 'bg-brand-400'))"
                                                  :style="`width:${Math.max(2, s.bar * 100)}%`"></span>
                                        </span>
                                    </span>
                                    <span class="text-right tabular-nums text-brand-100/80" x-text="s.videos"></span>
                                    <span class="text-right tabular-nums text-white" x-text="num(s.median)"></span>
                                    <span class="text-right tabular-nums text-brand-100/70" x-text="mins(s.edit)"></span>
                                    <span class="text-right text-[12px] font-semibold tabular-nums"
                                          :class="s.lift === null ? 'text-brand-100/30' : (s.lift >= 1.15 ? 'text-emerald-300' : (s.lift <= 0.85 ? 'text-red-300' : 'text-brand-100/60'))"
                                          x-text="s.lift === null ? '—' : (s.lift >= 1 ? '+' : '') + Math.round((s.lift - 1) * 100) + '%'"></span>
                                </button>
                            </template>
                            <p x-show="!segments.length" class="py-10 text-center text-sm text-brand-100/50">No reels match these filters.</p>
                        </div>
                        <p class="mt-3 text-[11px] text-brand-100/40">"vs usual" compares a segment's median views with every reel shown (it needs 10 reels with views). Click a row to filter to it; click again to undo.</p>
                    </section>

                    <div class="space-y-5">
                        {{-- ——— Month by month ——— --}}
                        <section class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10 sm:p-5">
                            <div class="flex items-baseline justify-between">
                                <h2 class="text-sm font-semibold text-white">Month by month</h2>
                                <span class="flex items-center gap-3 text-[11px] text-brand-100/50">
                                    <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-sm bg-brand-400/70"></span>reels</span>
                                    <span class="inline-flex items-center gap-1"><span class="h-0.5 w-3 rounded bg-emerald-300"></span>median views</span>
                                </span>
                            </div>
                            <div class="relative mt-6 h-40" x-show="trend.length">
                                <div class="absolute inset-0 flex items-end gap-1.5">
                                    <template x-for="m in trend" :key="m.m">
                                        <button type="button" @click="pick('month', m.m)" class="group relative flex h-full flex-1 flex-col justify-end" :aria-label="m.name + ': ' + m.videos + ' reels, median ' + num(m.median) + ' views'">
                                            <span class="va-bar block w-full rounded-t-md bg-brand-400/55 group-hover:bg-brand-300" :style="`height:${Math.max(3, m.h * 88)}%`"></span>
                                            <span class="pointer-events-none absolute left-1/2 top-0 z-10 -translate-x-1/2 -translate-y-full whitespace-nowrap rounded-md bg-white px-1.5 py-0.5 text-[10px] font-semibold text-brand-900 opacity-0 shadow transition group-hover:opacity-100" x-text="m.videos + ' reels · ' + num(m.median)"></span>
                                        </button>
                                    </template>
                                </div>
                                <svg class="pointer-events-none absolute inset-0 h-full w-full overflow-visible" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                                    <polyline :points="trendLine" fill="none" stroke="rgb(110 231 183)" stroke-width="2" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke-linecap="round"></polyline>
                                </svg>
                            </div>
                            <div class="mt-1.5 flex gap-1.5" x-show="trend.length">
                                <template x-for="m in trend" :key="'l' + m.m"><span class="flex-1 truncate text-center text-[10px] text-brand-100/45" x-text="m.name.split(' ')[0]"></span></template>
                            </div>
                            <p x-show="!trend.length" class="py-8 text-center text-xs text-brand-100/45">Nothing to chart.</p>
                        </section>

                        {{-- ——— Best reels ——— --}}
                        <section class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10 sm:p-5">
                            <h2 class="text-sm font-semibold text-white">Top reels by views</h2>
                            <ol class="mt-3 space-y-1">
                                <template x-for="(r, n) in top" :key="r.id">
                                    <li class="va-rise" :style="`animation-delay:${n * 50}ms`">
                                        <a :href="r.p || ('/planner?item=' + r.id)" :target="r.p ? '_blank' : '_self'" rel="noopener"
                                           class="flex items-center gap-3 rounded-xl px-2 py-2 transition hover:bg-white/[0.05]">
                                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-xs font-bold"
                                                  :class="n === 0 ? 'bg-amber-300 text-brand-900' : 'bg-white/10 text-brand-100/70'" x-text="n + 1"></span>
                                            <span class="min-w-0 flex-1">
                                                <span class="block truncate text-[13px] font-medium text-white" x-text="r.t"></span>
                                                <span class="block truncate text-[11px] text-brand-100/50" x-text="[label('format', r.f), r.e, len(r.dur)].filter((x) => x && x !== '—').join(' · ')"></span>
                                            </span>
                                            <span class="shrink-0 text-sm font-bold tabular-nums text-emerald-300" x-text="num(r.v)"></span>
                                        </a>
                                    </li>
                                </template>
                            </ol>
                            <p x-show="!top.length" class="py-6 text-center text-xs text-brand-100/45">No Instagram numbers for these reels.</p>
                        </section>
                    </div>
                </div>

                {{-- ——— Records ——— --}}
                <section id="va-records" class="scroll-mt-28 overflow-hidden rounded-2xl bg-white/[0.04] ring-1 ring-white/10">
                    <div class="flex flex-wrap items-baseline gap-2 p-4 sm:p-5">
                        <h2 class="text-sm font-semibold text-white">Records</h2>
                        <p class="text-xs text-brand-100/50" x-text="filtered.length + ' reels · click a heading to sort · a title opens it in the Planner'"></p>
                    </div>
                    <div class="max-h-[70vh] overflow-auto">
                        <table class="w-full min-w-[1150px] text-[13px]">
                            <thead class="sticky top-0 z-10 bg-[#17303e] text-left text-[11px] font-semibold uppercase tracking-wider text-brand-100/50 shadow-[0_1px_0_rgba(255,255,255,.08)]">
                                <tr>
                                    <template x-for="h in [['t', 'Reel', ''], ['c', 'Client', ''], ['f', 'Type', ''], ['d', 'Posted', ''], ['dur', 'Length', 'text-right'], ['em', 'Edit time', 'text-right'], ['ed', 'Edit days', 'text-right'], ['sp', 'Shoot→post', 'text-right'], ['e', 'Editor', ''], ['v', 'Views', 'text-right'], ['l', 'Likes', 'text-right'], ['en', 'Engage', 'text-right']]" :key="h[0]">
                                        <th class="whitespace-nowrap px-3 py-2.5" :class="h[2]" :aria-sort="sortBy === h[0] ? (sortDesc ? 'descending' : 'ascending') : 'none'">
                                            <button type="button" @click="sortTable(h[0])" class="uppercase tracking-wider transition hover:text-white" :class="sortBy === h[0] ? 'text-white' : ''">
                                                <span x-text="h[1]"></span> <span class="text-brand-300" x-text="arrow(h[0])"></span>
                                            </button>
                                        </th>
                                    </template>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="r in visible" :key="r.id">
                                    <tr class="border-b border-white/[0.04] transition-colors hover:bg-white/[0.04]">
                                        <td class="max-w-[300px] px-3 py-2">
                                            <a :href="'/planner?item=' + r.id" class="block truncate font-medium text-white hover:text-brand-200" :title="r.t" x-text="r.t"></a>
                                            <span x-show="r.h && r.h.length" class="block truncate text-[11px] text-brand-100/45" x-text="'helped: ' + (r.h || []).join(', ')"></span>
                                        </td>
                                        <td class="max-w-[160px] truncate px-3 py-2 text-brand-100/75" x-text="r.c || '—'"></td>
                                        <td class="whitespace-nowrap px-3 py-2">
                                            <button type="button" @click="pick('format', r.f)" class="rounded-md px-1.5 py-0.5 text-[12px] font-medium transition"
                                                    :class="r.f === 'untagged' ? 'text-brand-100/40 hover:text-white' : 'bg-brand-400/15 text-brand-200 hover:bg-brand-400/25'"
                                                    :title="r.ff === 'title' ? 'Read from the title (no tagged script)' : (r.ff === 'script' ? 'From the script' : 'No type on the script, and the title names none')"
                                                    x-text="label('format', r.f) + (r.ff === 'title' ? ' *' : '')"></button>
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-2 tabular-nums text-brand-100/75" x-text="date(r.d)"></td>
                                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-brand-100/75" :title="r.df === 'take' ? 'The take filed on the shoot, not the cut' : 'The last cut uploaded to Video review'" x-text="len(r.dur) + (r.df === 'take' ? '*' : '')"></td>
                                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-white" x-text="mins(r.em)"></td>
                                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-brand-100/75" :title="r.es ? 'Started ' + date(r.es) + (r.ef ? ', finished ' + date(r.ef) : '') : ''" x-text="r.ed ?? '—'"></td>
                                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-brand-100/75" x-text="r.sp ?? '—'"></td>
                                        <td class="whitespace-nowrap px-3 py-2 text-brand-100/75" x-text="r.e || '—'"></td>
                                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">
                                            <a x-show="!!r.p" :href="r.p" target="_blank" rel="noopener" class="font-semibold text-white hover:text-emerald-300" x-text="num(r.v)"></a>
                                            <span x-show="!r.p" class="text-brand-100/50" x-text="num(r.v)"></span>
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-brand-100/75" x-text="num(r.l)"></td>
                                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-brand-100/75" x-text="num(r.en)"></td>
                                    </tr>
                                </template>
                                <tr x-show="!filtered.length"><td colspan="12" class="px-4 py-12 text-center text-brand-100/50">No reels match these filters.</td></tr>
                            </tbody>
                        </table>
                        <div x-show="visible.length < sorted.length" class="p-4 text-center">
                            <button type="button" @click="more()" class="rounded-xl bg-white/10 px-4 py-2 text-sm font-semibold text-white transition hover:bg-white/15"
                                    x-text="'Show more (' + (sorted.length - visible.length) + ' left)'"></button>
                        </div>
                    </div>
                    <p class="border-t border-white/[0.06] px-4 py-3 text-[11px] leading-relaxed text-brand-100/40 sm:px-5">
                        Only reels that went out: Published, a card marked posted, or a matched Instagram post. A reel also put on YouTube is one reel.
                        Type is the content style on the reel's script; * means it was read from the title. Length is the last cut uploaded to Video review; * is the shoot take.
                        Edit time is the editing card's Started time plus timesheet editing entries named after it. The editor is whoever spent the most time. Views are from the last Instagram sync.
                    </p>
                </section>
            </div>
        </template>
    </div>
</x-app-layout>
