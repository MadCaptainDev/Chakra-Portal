{{--
    The kit picker as a packing game (resources/js/kit-grid.js): equipment on
    a shelf as 3D photo tiles; tap or drag one into the kit bag below. Tap a
    packed item in the bag to take one out. Its bundle comes along.
    $gridItems: list of [id, name, identifier, category, order, total, free,
      available, statusLabel, accessoryIds, brings, image]
    $action:    where the picked kit is posted
    $style:     'rows' → items[i][equipment_item_id] + items[i][quantity] (shoot page)
                'ids'  → items[] + qty[id] (crew run page)
--}}
@once
<style>
    /* ---- shelf tiles ---- */
    .kg-shelf{perspective:900px}
    .kg-tile{--rx:0deg;--ry:0deg;--gx:50%;--gy:30%;position:relative;transform-style:preserve-3d;transform:rotateX(var(--rx)) rotateY(var(--ry));transition:transform .18s ease-out;touch-action:pan-y;user-select:none;-webkit-user-select:none;-webkit-touch-callout:none}
    .kg-tile .kg-face{position:relative;border-radius:16px;overflow:hidden;background:linear-gradient(160deg,#f8fafc,#dfe7ee);box-shadow:0 1px 0 rgba(255,255,255,.7) inset,0 -6px 0 rgba(15,23,42,.18) inset,0 10px 18px -8px rgba(0,0,0,.55),0 2px 0 #9fb1bf;transform:translateZ(8px)}
    .kg-tile .kg-face::after{content:"";position:absolute;inset:0;background:radial-gradient(circle at var(--gx) var(--gy),rgba(255,255,255,.55),transparent 55%);pointer-events:none;mix-blend-mode:soft-light}
    .kg-tile img{width:100%;height:100%;object-fit:contain;padding:10%;mix-blend-mode:multiply;filter:drop-shadow(0 6px 6px rgba(0,0,0,.25));transform:translateZ(18px)}
    .kg-tile .kg-shadow{position:absolute;left:12%;right:12%;bottom:-6px;height:12px;border-radius:50%;background:rgba(0,0,0,.45);filter:blur(6px);transform:translateZ(-10px)}
    .kg-tile:active .kg-face{transform:translateZ(2px) scale(.97)}
    .kg-tile.kg-in .kg-face{box-shadow:0 0 0 3px #34d399,0 -6px 0 rgba(15,23,42,.18) inset,0 12px 20px -8px rgba(16,185,129,.6)}
    .kg-tile.kg-off{filter:grayscale(1);opacity:.45}
    @keyframes kg-float{0%,100%{translate:0 0}50%{translate:0 -3px}}
    .kg-tile.kg-in{animation:kg-float 2.6s ease-in-out infinite}

    /* ---- flying / dragged copy ---- */
    .kg-ghost{position:fixed;left:0;top:0;z-index:200;pointer-events:none;border-radius:14px;background:linear-gradient(160deg,#f8fafc,#dfe7ee);box-shadow:0 18px 30px -10px rgba(0,0,0,.6);display:flex;align-items:center;justify-content:center;transform-style:preserve-3d;will-change:transform}
    .kg-ghost img{width:100%;height:100%;object-fit:contain;padding:10%;mix-blend-mode:multiply}
    .kg-ghost span{font-size:28px;font-weight:800;color:#284250}
    .kg-drag{width:80px;height:80px;transition:none;opacity:.95}

    /* ---- the bag ---- */
    .kg-bagwrap{perspective:700px}
    .kg-bag{position:relative;height:132px;transform:rotateX(14deg);transform-origin:50% 100%;transition:transform .2s}
    .kg-bag.kg-over{transform:rotateX(4deg) scale(1.03)}
    .kg-bag.kg-gulp{animation:kg-gulp .45s cubic-bezier(.3,1.6,.5,1)}
    @keyframes kg-gulp{0%{transform:rotateX(14deg) scale(1)}35%{transform:rotateX(14deg) scale(1.06,.92)}70%{transform:rotateX(14deg) scale(.98,1.03)}100%{transform:rotateX(14deg) scale(1)}}
    .kg-back{position:absolute;left:4%;right:4%;top:8px;bottom:28px;border-radius:18px 18px 8px 8px;background:linear-gradient(#0b1820,#16303f)}
    .kg-handle{position:absolute;left:50%;top:-14px;width:34%;height:34px;translate:-50% 0;border:7px solid #1f2f38;border-bottom:none;border-radius:40px 40px 0 0}
    .kg-inside{position:absolute;left:7%;right:7%;top:14px;bottom:44px;display:flex;align-items:flex-end;gap:4px;overflow-x:auto;overflow-y:hidden;padding:0 4px 2px;scrollbar-width:none}
    .kg-inside::-webkit-scrollbar{display:none}
    .kg-packed{position:relative;flex:none;width:52px;height:52px;border-radius:12px;background:linear-gradient(160deg,#f8fafc,#d5dfe7);box-shadow:0 6px 10px -4px rgba(0,0,0,.6);transform:rotate(var(--r,0deg));transition:transform .15s}
    .kg-packed:hover{transform:translateY(-6px) rotate(0)}
    .kg-packed img{width:100%;height:100%;object-fit:contain;padding:12%;mix-blend-mode:multiply}
    @keyframes kg-drop{0%{transform:translateY(-40px) scale(.6);opacity:0}70%{transform:translateY(4px) scale(1.05)}100%{transform:rotate(var(--r,0deg))}}
    .kg-packed{animation:kg-drop .35s ease-out}
    .kg-front{position:absolute;left:0;right:0;bottom:0;height:62%;border-radius:12px 12px 22px 22px;background:linear-gradient(180deg,#3a5566 0%,#284250 45%,#1b2f3b 100%);box-shadow:0 -2px 0 #4f6e80 inset,0 14px 24px -10px rgba(0,0,0,.7);transform-origin:50% 100%;transition:transform .3s}
    .kg-front::before{content:"";position:absolute;inset:10px 12px 12px;border:2px dashed rgba(171,218,231,.28);border-radius:10px 10px 16px 16px}
    .kg-zip{position:absolute;left:10px;right:10px;top:-3px;height:6px;border-radius:3px;background:repeating-linear-gradient(90deg,#9fb6c3 0 3px,#5b7686 3px 6px)}
    .kg-tag{position:absolute;right:16px;top:-10px;width:14px;height:22px;border-radius:3px;background:#67bcd4;box-shadow:0 2px 0 #2f6e84}
    .kg-label{position:absolute;left:0;right:0;bottom:12px;text-align:center}
    .kg-meter{height:5px;border-radius:3px;background:rgba(255,255,255,.12);overflow:hidden;margin:6px auto 0;width:60%}
    .kg-meter i{display:block;height:100%;background:linear-gradient(90deg,#67bcd4,#34d399);transition:width .35s}

    /* ---- pop lines ---- */
    @keyframes kg-pop{0%{opacity:0;transform:translateY(8px) scale(.9)}15%{opacity:1;transform:none}80%{opacity:1}100%{opacity:0;transform:translateY(-26px)}}
    .kg-pop{animation:kg-pop 1.3s ease-out forwards}

    @media (prefers-reduced-motion:reduce){.kg-tile,.kg-bag,.kg-packed,.kg-tile.kg-in{animation:none!important;transition:none!important;transform:none!important}}
</style>
@endonce

<div x-data="kitGrid(@js($gridItems))" class="flex min-h-0 flex-1 flex-col"
     @pointermove.window="move($event)" @pointerup.window="up()" @pointercancel.window="cancel()">
    <div class="shrink-0 space-y-2 pb-2">
        <input x-model="q" type="search" placeholder="Search kit…" autocomplete="off"
               class="h-11 w-full rounded-xl border-0 bg-white/10 px-3.5 text-sm text-white placeholder:text-white/35 focus:ring-2 focus:ring-brand-400">
        <div class="-mx-1 flex gap-1.5 overflow-x-auto px-1 pb-1">
            <button type="button" @click="cat = ''" class="h-8 shrink-0 rounded-full px-3 text-xs font-semibold ring-1 transition" :class="cat === '' ? 'bg-white text-brand-900 ring-white' : 'text-white/70 ring-white/15'">All</button>
            <template x-for="c in categories" :key="c">
                <button type="button" @click="cat = cat === c ? '' : c" class="h-8 shrink-0 rounded-full px-3 text-xs font-semibold ring-1 transition" :class="cat === c ? 'bg-white text-brand-900 ring-white' : 'text-white/70 ring-white/15'" x-text="c"></button>
            </template>
        </div>
    </div>

    {{-- The shelf --}}
    <div class="kg-shelf min-h-0 flex-1 overflow-y-auto overflow-x-hidden px-1 pt-2 pb-4">
        <div class="grid grid-cols-3 gap-x-3 gap-y-5 sm:grid-cols-4 lg:grid-cols-5">
            <template x-for="item in shown" :key="item.id">
                <div class="kg-tile cursor-grab active:cursor-grabbing" :class="{ 'kg-in': qty(item.id) > 0, 'kg-off': !item.available }"
                     role="button" tabindex="0" :aria-label="'Pack ' + item.name" :aria-disabled="!item.available"
                     @pointerdown="down($event, item, $el)" @pointermove="tilt($event, $el)" @pointerleave="untilt($el)"
                     @keydown.enter.prevent="tap(item, $el)" @keydown.space.prevent="tap(item, $el)">
                    <div class="kg-shadow"></div>
                    <div class="kg-face aspect-square">
                        <template x-if="item.image"><img :src="item.image" alt="" loading="lazy" draggable="false"></template>
                        <template x-if="!item.image">
                            <span class="flex h-full w-full items-center justify-center text-4xl font-extrabold text-brand-800/40" x-text="initial(item)"></span>
                        </template>
                        <span x-show="qty(item.id)" x-cloak class="absolute right-1.5 top-1.5 flex h-7 min-w-7 items-center justify-center rounded-full bg-emerald-500 px-1.5 text-sm font-bold text-white shadow" x-text="'×' + qty(item.id)"></span>
                        <span x-show="!!row(item.id)?.auto" x-cloak class="absolute left-1.5 top-1.5 rounded-full bg-violet-500 px-1.5 py-0.5 text-[10px] font-bold text-white">with</span>
                    </div>
                    <div class="mt-2 px-0.5">
                        <span class="block truncate text-[12px] font-semibold leading-tight text-white" x-text="item.name"></span>
                        <span class="block truncate text-[10px]" :class="!item.available ? 'text-red-300' : (item.free <= 0 ? 'text-amber-300' : 'text-white/45')"
                              x-text="!item.available ? item.statusLabel : (item.free <= 0 ? 'None free' : (item.total > 1 ? item.free + ' of ' + item.total + ' free' : 'Free'))"></span>
                        <span x-show="!!item.brings" class="block truncate text-[10px] text-violet-200/70" x-text="'+ ' + item.brings"></span>
                    </div>
                </div>
            </template>
        </div>
        <p x-show="!shown.length" x-cloak class="py-10 text-center text-sm text-white/40">Nothing matches.</p>
    </div>

    {{-- The bag --}}
    <div class="kg-bagwrap relative shrink-0 border-t border-white/10 pt-6">
        <div class="pointer-events-none absolute inset-x-0 -top-2 z-10 flex flex-col items-center gap-1">
            <template x-for="p in pops" :key="p.id">
                <span class="kg-pop rounded-full px-3 py-1 text-xs font-bold shadow-lg"
                      :class="p.tone === 'out' ? 'bg-white/90 text-brand-900' : (p.tone === 'warn' ? 'bg-amber-400 text-amber-950' : 'bg-emerald-500 text-white')"
                      x-text="p.text"></span>
            </template>
        </div>

        <div x-ref="bag" class="kg-bag mx-auto max-w-xl" :class="{ 'kg-gulp': gulp, 'kg-over': overBag }">
            <div class="kg-handle"></div>
            <div class="kg-back"></div>
            <div x-ref="mouth" class="kg-inside">
                <template x-for="(s, k) in packed" :key="s.id">
                    <button type="button" class="kg-packed" :style="'--r:' + (((s.id * 37) % 13) - 6) + 'deg'"
                            @click="less(s.id)" :title="'Take one ' + s.item.name + ' out'" :aria-label="'Take one ' + s.item.name + ' out'">
                        <template x-if="s.item.image"><img :src="s.item.image" alt="" draggable="false"></template>
                        <template x-if="!s.item.image"><span class="flex h-full items-center justify-center text-lg font-extrabold text-brand-800/50" x-text="initial(s.item)"></span></template>
                        <span x-show="s.quantity > 1" class="absolute -right-1 -top-1 rounded-full bg-emerald-500 px-1.5 text-[10px] font-bold text-white" x-text="'×' + s.quantity"></span>
                    </button>
                </template>
            </div>
            <div class="kg-front" :style="'transform:scaleY(' + (1 + fullness * 0.06) + ') scaleX(' + (1 + fullness * 0.02) + ')'">
                <div class="kg-zip"></div>
                <div class="kg-tag"></div>
                <div class="kg-label">
                    <p class="text-sm font-bold text-white" x-text="count ? count + (count === 1 ? ' item' : ' items') + ' in the bag' : (drag && drag.moved ? 'Drop it in!' : 'Kit bag')"></p>
                    <p class="text-[11px] text-brand-100/60" x-text="count ? 'Tap an item in the bag to take one out' : 'Tap or drag kit from the shelf'"></p>
                    <div class="kg-meter"><i :style="'width:' + (fullness * 100) + '%'"></i></div>
                </div>
            </div>
        </div>

        <form method="POST" action="{{ $action }}" class="mt-3">
            @csrf
            <template x-for="(s, i) in selected" :key="s.id">
                <span>
                    @if ($style === 'rows')
                        <input type="hidden" :name="'items[' + i + '][equipment_item_id]'" :value="s.id">
                        <input type="hidden" :name="'items[' + i + '][quantity]'" :value="s.quantity">
                    @else
                        <input type="hidden" name="items[]" :value="s.id">
                        <input type="hidden" :name="'qty[' + s.id + ']'" :value="s.quantity">
                    @endif
                </span>
            </template>
            <div class="flex items-center gap-2">
                <button type="button" x-show="selected.length" x-cloak @click="clear()" class="h-12 rounded-xl px-3 text-xs font-semibold text-white/60 ring-1 ring-white/15 hover:text-white">Empty bag</button>
                <button type="submit" :disabled="!selected.length"
                        class="h-12 flex-1 rounded-xl bg-emerald-500 px-4 text-sm font-bold text-white shadow-lg shadow-emerald-900/40 transition hover:bg-emerald-400 disabled:opacity-40 disabled:shadow-none"
                        x-text="selected.length ? 'Zip it up · add ' + count + ' to the shoot' : 'Pack something first'"></button>
            </div>
        </form>
    </div>
</div>
