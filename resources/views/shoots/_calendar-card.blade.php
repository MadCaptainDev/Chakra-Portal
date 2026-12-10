{{-- One shoot in the calendar's agenda and list. Lives inside an Alpine
     x-for with `s` (a shoot from ShootCalendarController::shoot()) and `i`. --}}
<a :href="s.url" class="sc-in group flex gap-3 rounded-2xl bg-brand-900/40 ring-1 ring-white/10 hover:ring-brand-400/50 hover:bg-white/[0.04] p-3 transition"
   :class="'sc-' + tone(s)" :style="'animation-delay:' + ((i || 0) * 40) + 'ms'">
    <div class="w-14 shrink-0">
        <b class="block text-[15px] text-white leading-tight" x-text="fmtTime(s.time)"></b>
        <span class="text-[11px] text-brand-100/50" x-text="s.duration || (s.ends ? 'to ' + fmtTime(s.ends) : '')"></span>
    </div>
    <div class="w-1 rounded-full shrink-0 sc-bar"></div>
    <div class="min-w-0 flex-1">
        <div class="flex items-start justify-between gap-2">
            <p class="font-bold text-white truncate" :class="s.status === 'cancelled' && 'line-through opacity-70'" x-text="s.client || s.short"></p>
            <span class="sc-pill shrink-0 text-[11px] font-bold rounded-full px-2 py-0.5 whitespace-nowrap" x-text="pillText(s)"></span>
        </div>
        <p class="text-[13px] text-brand-100/70 truncate mt-0.5" x-show="s.client" x-text="s.title"></p>
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 mt-2 text-xs text-brand-100/60">
            <span x-show="s.location" class="truncate max-w-[12rem]" x-text="'📍 ' + s.location"></span>
            <span x-show="s.crew.length" class="inline-flex">
                <template x-for="(m, k) in s.crew.slice(0, 4)" :key="k">
                    <i class="not-italic w-6 h-6 -ml-1.5 first:ml-0 rounded-full ring-2 ring-brand-900 bg-brand-400/20 text-brand-200 text-[10px] font-bold inline-flex items-center justify-center"
                       :title="m.name" x-text="m.initials"></i>
                </template>
                <span x-show="s.crew.length > 4" class="ml-1 self-center" x-text="'+' + (s.crew.length - 4)"></span>
            </span>
            <span x-show="!s.crew.length && s.status !== 'cancelled' && s.status !== 'completed'" class="text-amber-300/80">No crew yet</span>
            <span x-show="s.script === 'approved'" class="text-green-300/80">Script approved</span>
            <span x-show="s.mine" class="text-brand-300 font-semibold">You're on this</span>
        </div>
    </div>
</a>
