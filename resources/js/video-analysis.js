/*
 * Video Analysis (video-analysis/index.blade.php): every posted reel, loaded
 * once from /video-analysis/data and then filtered, grouped, charted and
 * sorted in the browser -- no page reloads. The numbers follow
 * App\Services\Videos\VideoAnalysis; the insights are read from them here.
 */
const median = (xs) => {
    if (!xs.length) return null;
    const s = [...xs].sort((a, b) => a - b);
    const m = s.length >> 1;
    return s.length % 2 ? s[m] : Math.round((s[m - 1] + s[m]) / 2);
};
const avg = (xs) => (xs.length ? xs.reduce((a, b) => a + b, 0) / xs.length : null);
const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const has = (v) => v !== null && v !== undefined && v !== '';
const MIN_SAMPLE = 10; // a segment needs this many reels with views before it is called better or worse

const GROUP_COL = { format: 'f', duration: 'db', edit_time: 'eb', performance: 'pb', editor: 'e', client: 'c', month: 'm' };
const FILTERS = ['format', 'client', 'editor', 'duration', 'edit_time', 'performance', 'q'];

let memoKey = null;
let memo = {};

export function videoAnalysis(urls, labels) {
    const params = new URLSearchParams(location.search);

    return {
        labels,
        rows: [],
        loading: true,
        failed: false,
        today: iso(new Date()),

        range: params.get('range') || '90',
        from: params.get('from') || '',
        to: params.get('to') || '',
        f: Object.fromEntries(FILTERS.map((k) => [k, params.get(k) || ''])),
        group: params.get('group') || 'format',
        metric: params.get('metric') || 'median',
        sortBy: params.get('sort') || 'd',
        sortDesc: params.get('dir') !== 'asc',
        shown: 60,

        groups: [
            ['format', 'Type'], ['duration', 'Length'], ['edit_time', 'Edit time'], ['performance', 'Views'],
            ['editor', 'Editor'], ['client', 'Client'], ['month', 'Month'],
        ],
        metrics: [['median', 'Median views'], ['avg', 'Average views'], ['videos', 'Reels'], ['edit', 'Avg edit time'], ['engagement', 'Engagement rate']],

        async init() {
            try {
                const r = await fetch(urls.data, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (!r.ok) throw new Error(r.status);
                const d = await r.json();
                this.today = d.today;
                this.rows = d.rows.map((x) => ({ ...x, m: x.d ? x.d.slice(0, 7) : null }));
            } catch {
                this.failed = true;
            }
            this.loading = false;
            ['range', 'from', 'to', 'group', 'metric', 'sortBy', 'sortDesc'].forEach((k) => this.$watch(k, () => this.remember()));
            this.$watch('f', () => { this.shown = 60; this.remember(); }, { deep: true });
        },

        // ——— Filters, in the address bar so a view can be shared ———
        remember() {
            const q = new URLSearchParams();
            if (this.range !== '90') q.set('range', this.range);
            if (this.range === 'custom') { if (this.from) q.set('from', this.from); if (this.to) q.set('to', this.to); }
            FILTERS.forEach((k) => { if (this.f[k]) q.set(k, this.f[k]); });
            if (this.group !== 'format') q.set('group', this.group);
            if (this.metric !== 'median') q.set('metric', this.metric);
            if (this.sortBy !== 'd') q.set('sort', this.sortBy);
            if (!this.sortDesc) q.set('dir', 'asc');
            history.replaceState(null, '', `${location.pathname}${q.toString() ? `?${q}` : ''}`);
        },
        setRange(r) { this.range = r; this.shown = 60; },
        get period() {
            const t = new Date(`${this.today}T00:00:00`);
            const back = (n) => { const d = new Date(t); d.setDate(d.getDate() - n + 1); return iso(d); };
            switch (this.range) {
                case '30': return [back(30), this.today];
                case '90': return [back(90), this.today];
                case '365': return [back(365), this.today];
                case 'month': return [`${this.today.slice(0, 7)}-01`, this.today];
                case 'custom': return [this.from || null, this.to || null];
                default: return [null, null];
            }
        },
        get activeFilters() { return FILTERS.filter((k) => this.f[k]).length; },
        clear() { FILTERS.forEach((k) => { this.f[k] = ''; }); },
        pick(key, value) {
            if (key === 'month') { this.range = 'custom'; this.from = `${value}-01`; const e = new Date(`${value}-01T00:00:00`); e.setMonth(e.getMonth() + 1, 0); this.to = iso(e); return; }
            this.f[key] = this.f[key] === value ? '' : value;
            this.$nextTick(() => document.getElementById('va-records')?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
        },

        // ——— The numbers (memoised: one pass per change of filters) ———
        get key() { return [this.rows.length, this.range, this.from, this.to, ...FILTERS.map((k) => this.f[k]), this.group, this.metric, this.sortBy, this.sortDesc].join('|'); },
        cached(name, make) {
            if (memoKey !== this.key) { memoKey = this.key; memo = {}; }
            if (!(name in memo)) memo[name] = make();
            return memo[name];
        },
        get filtered() {
            return this.cached('filtered', () => {
                const [from, to] = this.period;
                const q = this.f.q.trim().toLowerCase();
                return this.rows.filter((r) => (!from || (r.d && r.d >= from)) && (!to || (r.d && r.d <= to))
                    && (!this.f.format || r.f === this.f.format) && (!this.f.client || r.c === this.f.client)
                    && (!this.f.editor || r.e === this.f.editor) && (!this.f.duration || r.db === this.f.duration)
                    && (!this.f.edit_time || r.eb === this.f.edit_time) && (!this.f.performance || r.pb === this.f.performance)
                    && (!q || `${r.t} ${r.c || ''}`.toLowerCase().includes(q)));
            });
        },
        stats(list) {
            const views = list.map((r) => r.v).filter(has);
            const edits = list.map((r) => r.em).filter((x) => x > 0);
            const reach = list.reduce((a, r) => a + (has(r.en) && has(r.r) ? r.r : 0), 0);
            const eng = list.reduce((a, r) => a + (has(r.en) && has(r.r) ? r.en : 0), 0);
            return {
                videos: list.length,
                withViews: views.length,
                totalViews: views.length ? views.reduce((a, b) => a + b, 0) : null,
                median: median(views),
                avg: views.length ? Math.round(avg(views)) : null,
                edit: edits.length ? Math.round(avg(edits)) : null,
                editHours: Math.round(list.reduce((a, r) => a + (r.em || 0), 0) / 6) / 10,
                duration: avg(list.map((r) => r.dur).filter(has)),
                s2p: avg(list.map((r) => r.sp).filter(has)),
                engagement: reach > 0 ? eng / reach : null,
            };
        },
        get totals() { return this.cached('totals', () => this.stats(this.filtered)); },
        label(group, key) {
            if (key === null || key === '' || key === undefined) return group === 'editor' ? 'No editor' : 'None';
            if (group === 'month') return new Date(`${key}-01T00:00:00`).toLocaleDateString('en-IN', { month: 'short', year: 'numeric' });
            return this.labels[group]?.[key] ?? key;
        },
        get segments() {
            return this.cached('segments', () => {
                const col = GROUP_COL[this.group];
                const by = new Map();
                this.filtered.forEach((r) => { const k = r[col] ?? ''; if (!by.has(k)) by.set(k, []); by.get(k).push(r); });
                const overall = this.totals.median;
                let list = [...by.entries()].map(([key, rows]) => {
                    const s = this.stats(rows);
                    return { key, name: this.label(this.group, key), ...s, share: rows.length / Math.max(1, this.filtered.length), lift: overall && s.median && s.withViews >= MIN_SAMPLE ? s.median / overall : null };
                });
                const order = this.labels[this.group] ? Object.keys(this.labels[this.group]) : null;
                if (order) list.sort((a, b) => order.indexOf(a.key) - order.indexOf(b.key));
                else if (this.group === 'month') list.sort((a, b) => String(b.key).localeCompare(String(a.key)));
                else list.sort((a, b) => b.videos - a.videos);
                const value = (s) => s[this.metric] ?? 0;
                const max = Math.max(1, ...list.map(value));
                return list.map((s) => ({ ...s, bar: value(s) / max }));
            });
        },
        metricText(s) {
            const v = s[this.metric];
            if (this.metric === 'videos') return this.num(v);
            if (this.metric === 'edit') return this.mins(v);
            if (this.metric === 'engagement') return v === null ? '—' : `${(v * 100).toFixed(1)}%`;
            return this.num(v);
        },

        /** Reels and median views per month, oldest to newest (the last 12 months in the filter). */
        get trend() {
            return this.cached('trend', () => {
                const by = new Map();
                this.filtered.forEach((r) => { if (r.m) { if (!by.has(r.m)) by.set(r.m, []); by.get(r.m).push(r); } });
                const months = [...by.keys()].sort().slice(-12);
                const list = months.map((m) => { const rows = by.get(m); return { m, name: this.label('month', m), videos: rows.length, median: median(rows.map((r) => r.v).filter(has)) }; });
                const maxV = Math.max(1, ...list.map((x) => x.videos));
                const maxM = Math.max(1, ...list.map((x) => x.median || 0));
                return list.map((x) => ({ ...x, h: x.videos / maxV, mh: (x.median || 0) / maxM }));
            });
        },
        get trendLine() {
            const t = this.trend;
            if (t.length < 2) return '';
            return t.map((x, n) => `${(n + 0.5) / t.length * 100},${100 - x.mh * 88}`).join(' ');
        },

        get top() { return this.cached('top', () => this.filtered.filter((r) => has(r.v)).sort((a, b) => b.v - a.v).slice(0, 5)); },

        /** Plain-language findings, only where there is enough data to say them. */
        get insights() {
            return this.cached('insights', () => {
                const out = [];
                const rows = this.filtered;
                const overall = this.totals.median;
                if (!rows.length) return out;
                const seg = (col, labelGroup) => {
                    const by = new Map();
                    rows.forEach((r) => { const k = r[col]; if (k === null || k === undefined || k === 'untagged' || k === 'unknown' || k === 'none' || k === 'no_data') return; if (!by.has(k)) by.set(k, []); by.get(k).push(r); });
                    return [...by.entries()].map(([k, rs]) => ({ k, name: this.label(labelGroup, k), n: rs.length, med: median(rs.map((r) => r.v).filter(has)), nv: rs.filter((r) => has(r.v)).length, rows: rs }))
                        .filter((s) => s.nv >= MIN_SAMPLE && s.med);
                };
                const x = (a) => (a >= 10 ? Math.round(a) : a.toFixed(1));

                if (overall) {
                    const types = seg('f', 'format').sort((a, b) => b.med - a.med);
                    if (types.length >= 2) {
                        const best = types[0];
                        const worst = types[types.length - 1];
                        if (best.med > overall * 1.15) out.push({ tone: 'good', icon: '🏆', title: `${best.name} reels win`, text: `Median ${this.num(best.med)} views, ${x(best.med / overall)}× the usual ${this.num(overall)} (${best.nv} reels with views).`, pick: ['format', best.k] });
                        if (worst.med < overall * 0.8 && worst !== best) out.push({ tone: 'bad', icon: '📉', title: `${worst.name} under-performs`, text: `Median ${this.num(worst.med)} views, ${Math.round((1 - worst.med / overall) * 100)}% below the usual.`, pick: ['format', worst.k] });
                    }
                    const lengths = seg('db', 'duration').sort((a, b) => b.med - a.med);
                    if (lengths.length >= 2) out.push({ tone: 'info', icon: '⏱️', title: `Sweet spot: ${lengths[0].name}`, text: `Reels of this length get a median ${this.num(lengths[0].med)} views (${lengths[0].nv} reels with a known length and views).`, pick: ['duration', lengths[0].k] });

                    const withEdit = rows.filter((r) => r.em > 0 && has(r.v));
                    const quick = withEdit.filter((r) => r.em < 180).map((r) => r.v);
                    const long = withEdit.filter((r) => r.em >= 180).map((r) => r.v);
                    if (quick.length >= MIN_SAMPLE && long.length >= MIN_SAMPLE) {
                        const q = median(quick);
                        const l = median(long);
                        out.push(l > q * 1.15
                            ? { tone: 'good', icon: '🎬', title: 'Longer edits pay off', text: `Reels edited for 3h or more get a median ${this.num(l)} views, against ${this.num(q)} for quicker edits.` }
                            : q > l * 1.15
                                ? { tone: 'info', icon: '⚡', title: 'Quick edits do just as well', text: `Under-3h edits get a median ${this.num(q)} views; 3h+ edits get ${this.num(l)}. Extra editing time is not showing up in views.` }
                                : { tone: 'info', icon: '🎬', title: 'Edit time barely changes views', text: `Under 3h: median ${this.num(q)} · 3h or more: median ${this.num(l)}.` });
                    }

                    const editors = seg('e', 'editor').filter((s) => s.n >= MIN_SAMPLE).sort((a, b) => b.med - a.med);
                    if (editors.length >= 2) out.push({ tone: 'good', icon: '✂️', title: `${editors[0].name}'s reels travel furthest`, text: `Median ${this.num(editors[0].med)} views over ${editors[0].n} reels.`, pick: ['editor', editors[0].k] });
                }

                const busiest = [...rows.reduce((m, r) => (r.e ? m.set(r.e, (m.get(r.e) || 0) + 1) : m), new Map())].sort((a, b) => b[1] - a[1])[0];
                if (busiest) out.push({ tone: 'info', icon: '💪', title: `${busiest[0]} edited the most`, text: `${busiest[1]} of ${rows.length} reels (${Math.round(busiest[1] / rows.length * 100)}%).`, pick: ['editor', busiest[0]] });

                const s2p = this.totals.s2p;
                if (s2p !== null) out.push({ tone: s2p > 10 ? 'bad' : 'info', icon: '📅', title: `${x(s2p)} days from shoot to post`, text: s2p > 10 ? 'On average. Footage is waiting a while before it goes out.' : 'On average, from the shoot day to the posting day.' });

                const untagged = rows.filter((r) => r.f === 'untagged').length;
                if (untagged / rows.length > 0.3) out.push({ tone: 'warn', icon: '🏷️', title: `${Math.round(untagged / rows.length * 100)}% have no type`, text: 'Tag the content style on their scripts to make the type breakdown sharper.', pick: ['format', 'untagged'] });

                const noViews = rows.length - this.totals.withViews;
                if (noViews / rows.length > 0.4) out.push({ tone: 'warn', icon: '📡', title: `${noViews} reels have no Instagram numbers`, text: 'Their accounts are not connected, or the post was not matched yet.' });

                return out.slice(0, 8);
            });
        },

        // ——— Records ———
        sortTable(k) { if (this.sortBy === k) this.sortDesc = !this.sortDesc; else { this.sortBy = k; this.sortDesc = !['t', 'c', 'e', 'f'].includes(k); } },
        arrow(k) { return this.sortBy === k ? (this.sortDesc ? '↓' : '↑') : ''; },
        get sorted() {
            return this.cached('sorted', () => {
                const k = this.sortBy;
                const val = (r) => (k === 'f' ? this.label('format', r.f) : r[k]);
                const [present, blank] = this.filtered.reduce((acc, r) => { acc[has(val(r)) ? 0 : 1].push(r); return acc; }, [[], []]);
                present.sort((a, b) => {
                    const x = val(a);
                    const y = val(b);
                    const c = typeof x === 'number' && typeof y === 'number' ? x - y : String(x).localeCompare(String(y));
                    return this.sortDesc ? -c : c;
                });
                return present.concat(blank);
            });
        },
        get visible() { return this.sorted.slice(0, this.shown); },
        more() { this.shown += 100; },

        csv() {
            const head = ['Title', 'Client', 'Type', 'Type from', 'Posted on', 'Shoot date', 'Length (s)', 'Length from', 'Edit minutes', 'Edit started', 'Edit finished', 'Edit days', 'Shoot to post (days)', 'Editor', 'Helpers', 'Views', 'Reach', 'Likes', 'Comments', 'Shares', 'Saves', 'Engagement', 'Avg watch (s)', 'Instagram link'];
            const cell = (v) => {
                let s = v === null || v === undefined ? '' : String(v);
                if (/^[=+\-@]/.test(s)) s = `'${s}`; // never a formula in Excel
                return /[",\n]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s;
            };
            const lines = [head, ...this.sorted.map((r) => [r.t, r.c, this.label('format', r.f), r.ff, r.d, r.sd, r.dur, r.df, r.em, r.es, r.ef, r.ed, r.sp, r.e, (r.h || []).join(', '), r.v, r.r, r.l, r.cm, r.sh, r.sv, r.en, r.w, r.p])]
                .map((l) => l.map(cell).join(','));
            const blob = new Blob([`﻿${lines.join('\n')}`], { type: 'text/csv;charset=utf-8' });
            const a = Object.assign(document.createElement('a'), { href: URL.createObjectURL(blob), download: `video-analysis-${this.today}.csv` });
            a.click();
            setTimeout(() => URL.revokeObjectURL(a.href), 1000);
        },

        // ——— Options for the filters, from every reel ———
        options(col) {
            return this.cached(`opt:${col}`, () => [...new Set(this.rows.map((r) => r[col]).filter(Boolean))].sort((a, b) => a.localeCompare(b)));
        },

        // ——— Formatting ———
        num(n) {
            if (n === null || n === undefined) return '—';
            if (n >= 1e6) return `${(n / 1e6).toFixed(1).replace(/\.0$/, '')}M`;
            if (n >= 1e3) return `${(n / 1e3).toFixed(1).replace(/\.0$/, '')}K`;
            return String(Math.round(n));
        },
        mins(m) {
            if (!m) return '—';
            const h = Math.floor(m / 60);
            return h ? `${h}h${m % 60 ? ` ${m % 60}m` : ''}` : `${m}m`;
        },
        len(s) { if (!has(s)) return '—'; const t = Math.round(s); return `${Math.floor(t / 60)}:${String(t % 60).padStart(2, '0')}`; },
        days(d) { return has(d) ? (d === 1 ? '1 day' : `${Math.round(d * 10) / 10} days`) : '—'; },
        date(d) { return d ? new Date(`${d}T00:00:00`).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' }) : '—'; },

        /** Counts up to a new value instead of jumping (x-effect="count($el, value, fmt)"). */
        count(el, target, fmt = 'num') {
            const show = (v) => { el.textContent = target === null || target === undefined ? '—' : this[fmt](fmt === 'len' || fmt === 'days' ? v : Math.round(v)); };
            if (target === null || target === undefined || window.matchMedia('(prefers-reduced-motion: reduce)').matches) { show(target); el._v = target; return; }
            const from = el._v ?? 0;
            el._v = target;
            const start = performance.now();
            const step = (now) => {
                const p = Math.min(1, (now - start) / 550);
                const e = 1 - (1 - p) ** 3;
                show(from + (target - from) * e);
                if (p < 1 && el._v === target) requestAnimationFrame(step);
            };
            requestAnimationFrame(step);
        },
    };
}
