/**
 * The kit picker as a packing game (shoots._kit-grid): equipment sits on a
 * shelf as 3D photo tiles; tap one -- or drag it -- and it flies into the
 * open kit bag below. Tap again for one more; tap it in the bag to take one
 * out. What always travels with it (batteries, cage, charger --
 * EquipmentItem::bundle) comes along, marked "with". Category chips and a
 * search narrow the shelf. Used on the shoot page and the crew's run page.
 *
 * The data model (selected rows) and the form post are unchanged: the game
 * is only the way in.
 */
export function kitGrid(items) {
    const still = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

    return {
        items,
        q: '',
        cat: '',
        selected: [], // { id, quantity, max, auto }
        pops: [], // floating "+1 Sony FX30" lines over the bag
        gulp: false,
        drag: null, // { item, x, y, sx, sy, moved, el }
        overBag: false,

        get categories() {
            const seen = new Map();
            this.items.forEach((i) => { if (!seen.has(i.category)) seen.set(i.category, i.order ?? 99); });
            return [...seen.entries()].sort((a, b) => a[1] - b[1] || a[0].localeCompare(b[0])).map(([name]) => name);
        },
        get shown() {
            const q = this.q.trim().toLowerCase();
            return this.items
                .filter((i) => (!this.cat || i.category === this.cat) && (!q || `${i.name} ${i.identifier || ''} ${i.category}`.toLowerCase().includes(q)))
                .sort((a, b) => (a.order ?? 99) - (b.order ?? 99) || a.name.localeCompare(b.name));
        },
        get count() { return this.selected.reduce((n, s) => n + s.quantity, 0); },
        get packed() { return this.selected.map((s) => ({ ...s, item: this.find(s.id) })).filter((s) => s.item); },
        /** 0..1, how full the bag looks. */
        get fullness() { return Math.min(1, this.count / 18); },
        find(id) { return this.items.find((i) => i.id === id); },
        row(id) { return this.selected.find((s) => s.id === id); },
        qty(id) { return this.row(id)?.quantity ?? 0; },
        initial(item) { return (item?.name || '?').charAt(0).toUpperCase(); },

        /** Tap: add it (with what goes with it), or one more of it. */
        tap(item, el) {
            if (!item.available) return;
            const row = this.row(item.id);
            if (row && row.quantity >= row.max) { this.pop('All ' + row.max + ' packed', 'warn'); this.shake(el); return; }
            const before = this.selected.length;
            if (row) { row.quantity++; row.auto = false; } else { this.add(item); }
            const extra = this.selected.length - before - (row ? 0 : 1);
            this.fly(el, item);
            this.pop('+1 ' + item.name + (extra > 0 ? '  · with ' + extra + ' more' : ''));
            navigator.vibrate?.(12);
        },
        add(item, auto = false) {
            if (this.row(item.id)) return;
            this.selected.push({ id: item.id, quantity: 1, max: Math.max(1, item.total || 1), auto });
            (item.accessoryIds || []).forEach((id) => {
                const acc = this.find(id);
                if (acc && acc.available) this.add(acc, true);
            });
        },
        less(id) {
            const row = this.row(id);
            if (!row) return;
            this.pop('−1 ' + (this.find(id)?.name ?? ''), 'out');
            if (row.quantity <= 1) { this.selected = this.selected.filter((s) => s.id !== id); return; }
            row.quantity--;
        },
        clear() { this.selected = []; this.pop('Bag emptied', 'out'); },
        name(id) { return this.find(id)?.name ?? ''; },

        // ---------- feel ----------

        pop(text, tone = 'in') {
            const id = Math.random();
            this.pops.push({ id, text, tone });
            setTimeout(() => { this.pops = this.pops.filter((p) => p.id !== id); }, 1300);
        },
        shake(el) {
            el?.animate?.([{ transform: 'translateX(0)' }, { transform: 'translateX(-5px)' }, { transform: 'translateX(5px)' }, { transform: 'translateX(0)' }], { duration: 260 });
        },
        bounceBag() {
            this.gulp = false;
            requestAnimationFrame(() => { this.gulp = true; setTimeout(() => (this.gulp = false), 450); });
        },

        /** Put the item's photo (or its first letter) inside a ghost. */
        face(el, item) {
            const inner = document.createElement(item.image ? 'img' : 'span');
            if (item.image) { inner.src = item.image; inner.alt = ''; } else { inner.textContent = this.initial(item); }
            el.appendChild(inner);
        },

        /** A copy of the tile's photo arcs from where it was into the bag's mouth. */
        fly(fromEl, item, from = null) {
            const mouth = this.$refs.mouth;
            if (!mouth || still || !document.body.animate) { this.bounceBag(); return; }
            const a = from || fromEl?.getBoundingClientRect();
            if (!a) { this.bounceBag(); return; }
            const b = mouth.getBoundingClientRect();
            const size = Math.min(a.width, 96);
            const ghost = document.createElement('div');
            ghost.className = 'kg-ghost';
            ghost.style.width = ghost.style.height = size + 'px';
            this.face(ghost, item);
            document.body.appendChild(ghost);
            const x0 = a.left + a.width / 2 - size / 2, y0 = a.top + a.height / 2 - size / 2;
            const x1 = b.left + b.width / 2 - size / 2 + (Math.random() * 60 - 30), y1 = b.top + b.height / 2 - size / 2;
            const lift = Math.min(160, Math.max(70, (y1 - y0) * 0.35));
            const mx = (x0 + x1) / 2, my = Math.min(y0, y1) - lift;
            const spin = Math.random() > 0.5 ? 1 : -1;
            ghost.animate([
                { transform: `translate(${x0}px,${y0}px) rotateX(0) rotateY(0) scale(1)`, opacity: 1 },
                { transform: `translate(${mx}px,${my}px) rotateX(25deg) rotateY(${180 * spin}deg) scale(.9)`, opacity: 1, offset: 0.5 },
                { transform: `translate(${x1}px,${y1}px) rotateX(60deg) rotateY(${360 * spin}deg) scale(.35)`, opacity: 0.9 },
            ], { duration: 620, easing: 'cubic-bezier(.3,.6,.4,1)' }).onfinish = () => { ghost.remove(); this.bounceBag(); };
        },

        /** Tilt a tile toward the finger or pointer. */
        tilt(e, el) {
            if (still) return;
            const r = el.getBoundingClientRect();
            const px = (e.clientX - r.left) / r.width - 0.5, py = (e.clientY - r.top) / r.height - 0.5;
            el.style.setProperty('--ry', (px * 22).toFixed(1) + 'deg');
            el.style.setProperty('--rx', (-py * 22).toFixed(1) + 'deg');
            el.style.setProperty('--gx', ((px + 0.5) * 100).toFixed(0) + '%');
            el.style.setProperty('--gy', ((py + 0.5) * 100).toFixed(0) + '%');
        },
        untilt(el) { el.style.setProperty('--rx', '0deg'); el.style.setProperty('--ry', '0deg'); },

        // ---------- drag into the bag ----------
        // Mouse: drag straight away. Touch: press and hold (~0.3s) first, so
        // an ordinary swipe still scrolls the shelf.

        init() {
            window.addEventListener('touchmove', (e) => { if (this.drag?.armed && this.drag.touch) e.preventDefault(); }, { passive: false });
        },
        down(e, item, el) {
            if (!item.available || e.button > 0) return;
            const touch = e.pointerType === 'touch';
            const d = { item, el, touch, sx: e.clientX, sy: e.clientY, x: e.clientX, y: e.clientY, moved: false, armed: !touch, ghost: null, timer: null };
            if (touch) {
                d.timer = setTimeout(() => { if (this.drag === d) { d.armed = true; this.lift(d); navigator.vibrate?.(15); } }, 300);
            }
            this.drag = d;
        },
        lift(d) {
            if (d.ghost) return;
            d.moved = true;
            const g = document.createElement('div');
            g.className = 'kg-ghost kg-drag';
            this.face(g, d.item);
            document.body.appendChild(g);
            d.ghost = g;
            this.place(d);
        },
        place(d) {
            d.ghost.style.transform = `translate(${d.x - 40}px,${d.y - 40}px) rotate(${(d.x - d.sx) / 20}deg) scale(1.08)`;
            const b = this.$refs.bag?.getBoundingClientRect();
            this.overBag = !!b && d.x > b.left && d.x < b.right && d.y > b.top - 40 && d.y < b.bottom;
        },
        move(e) {
            const d = this.drag;
            if (!d) return;
            d.x = e.clientX; d.y = e.clientY;
            const far = Math.hypot(d.x - d.sx, d.y - d.sy) > 12;
            if (!d.armed) { if (far) this.cancel(); return; } // a scroll, not a drag
            if (!d.ghost && far) this.lift(d);
            if (d.ghost) this.place(d);
        },
        cancel() {
            const d = this.drag;
            if (!d) return;
            clearTimeout(d.timer);
            d.ghost?.remove();
            this.drag = null;
            this.overBag = false;
        },
        up() {
            const d = this.drag;
            if (!d) return;
            clearTimeout(d.timer);
            this.drag = null;
            if (!d.ghost) { this.overBag = false; if (Math.hypot(d.x - d.sx, d.y - d.sy) <= 12) this.tap(d.item, d.el); return; }
            const from = d.ghost.getBoundingClientRect();
            d.ghost.remove();
            if (this.overBag) {
                const row = this.row(d.item.id);
                if (row && row.quantity >= row.max) { this.pop('All ' + row.max + ' packed', 'warn'); }
                else {
                    const before = this.selected.length;
                    if (row) { row.quantity++; row.auto = false; } else { this.add(d.item); }
                    const extra = this.selected.length - before - (row ? 0 : 1);
                    this.fly(null, d.item, from);
                    this.pop('+1 ' + d.item.name + (extra > 0 ? '  · with ' + extra + ' more' : ''));
                    navigator.vibrate?.([10, 40, 10]);
                }
            }
            this.overBag = false;
        },
    };
}
