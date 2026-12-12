{{--
    Reviewing a cut, together. The player (tap to play, double-tap a side to
    skip, drag the timeline), everyone's comments and the AI's flags pinned
    on it, who else is watching and where, replies and "agree" on comments,
    and a verdict that takes a deliberate press-and-hold.
    Drawn by resources/js/video-review.js (videoReview).
--}}
@php
    $card = $video->todo;
    $vertical = $video->height && $video->width && $video->height > $video->width;
    $state['duration'] = $video->duration;
    $tones = [
        'good_to_go' => ['text-emerald-300', 'bg-emerald-400/15 ring-emerald-400/30', '#34d399'],
        'minor_fixes' => ['text-amber-200', 'bg-amber-400/15 ring-amber-400/30', '#fbbf24'],
        'needs_fixes' => ['text-red-300', 'bg-red-400/15 ring-red-400/30', '#f87171'],
    ];
    $btn = 'inline-flex items-center justify-center gap-1.5 rounded-xl font-semibold transition active:scale-[.97] disabled:opacity-40 disabled:active:scale-100';
@endphp
<x-app-layout :title="'Review · '.$card->title" dark>
    <div class="mx-auto max-w-7xl pb-44 lg:pb-12"
         x-data="videoReview(@js([
             'live' => route('reviews.live', $video),
             'comment' => route('reviews.comment', $video),
             'resolve' => route('reviews.comment.resolve', ['comment' => '__ID__']),
             'like' => route('reviews.comment.like', ['comment' => '__ID__']),
             'approve' => route('reviews.approve', $video),
             'changes' => route('reviews.changes', $video),
             'recheck' => route('reviews.recheck', $video),
             'edit' => route('reviews.comment.edit', ['comment' => '__ID__']),
             'transcribe' => route('reviews.comment.transcribe', ['comment' => '__ID__']),
             'fix' => route('reviews.comment.fix', ['comment' => '__ID__']),
             'file' => $video->hasFile() ? route('reviews.file', $video) : null,
             'size' => $video->size,
         ]), @js($state))">

        {{-- ——— Top bar ——— --}}
        <header class="animate-rise-in mb-4 flex flex-wrap items-center gap-3">
            <a href="{{ route('reviews.index') }}" class="flex h-11 w-11 items-center justify-center rounded-xl text-brand-100/60 transition hover:bg-white/10 hover:text-white" aria-label="All reviews">
                <x-icon name="chevron-left" class="h-5 w-5" />
            </a>
            <div class="min-w-0 flex-1">
                <p class="truncate text-xs text-brand-100/55">
                    {{ $card->contentItem?->venture ?? $card->venture ?? 'Video' }} · {{ $card->user?->name }} · v{{ $video->version }}
                    @if ($pub = $video->publishLabel()) · <span class="font-semibold text-sky-200">🚀 Publishes {{ $pub }}</span>@endif
                    · {{ $video->created_at->format('j M, g:i A') }}
                </p>
                <h1 class="truncate text-xl font-extrabold tracking-tight text-white sm:text-2xl"><a href="{{ route('videos.card', $card) }}" class="hover:underline" title="The whole story of this video">{{ $card->title }}</a></h1>
            </div>

            {{-- Who else is here --}}
            <div class="flex items-center -space-x-2" x-show="s.watching.length" x-cloak x-transition.opacity>
                <template x-for="w in s.watching" :key="w.id">
                    <button type="button" @click="follow(w)" :title="w.name + (w.playing ? ' is watching at ' : ' is paused at ') + clock(w.at) + ' · tap to go there'"
                            class="rv-ping relative flex h-9 w-9 items-center justify-center rounded-full text-[11px] font-bold text-brand-900 ring-2 ring-brand-900 transition hover:z-10 hover:scale-110"
                            :style="`background:${hue(w.id)};color:${hue(w.id)}`">
                        <template x-if="w.avatar"><img :src="w.avatar" alt="" class="h-full w-full rounded-full object-cover"></template>
                        <span x-show="!w.avatar" class="text-brand-900" x-text="initials(w.name)"></span>
                    </button>
                </template>
                <span class="pl-3 text-xs text-brand-100/60" x-text="s.watching.length === 1 ? s.watching[0].name.split(' ')[0] + ' is watching' : s.watching.length + ' watching'"></span>
            </div>

            {{-- Verdict on phones lives up here, away from the comment box at the bottom. --}}
            <div x-show="s.can_review && s.status === 'pending'" class="flex w-full gap-2 sm:w-auto lg:hidden">
                <button type="button" @click="decide('changes')" class="{{ $btn }} h-10 flex-1 bg-amber-400/90 px-3 text-xs font-bold text-brand-900 sm:flex-none">↩ Send back<span x-show="open.length" x-text="' (' + open.length + ')'"></span></button>
                <button type="button" x-show="!s.i_approved" @click="decide('approve')" class="{{ $btn }} h-10 flex-1 bg-emerald-400/90 px-3 text-xs font-bold text-brand-900 sm:flex-none">
                    ✓ I approve <span x-show="s.sign_off.needed" class="opacity-70" x-text="'(' + s.sign_off.done + '/' + s.sign_off.needed + ')'"></span>
                </button>
                <button type="button" x-show="s.i_approved" x-cloak @click="unapprove()" class="{{ $btn }} h-10 flex-1 bg-emerald-400/15 px-3 text-xs font-bold text-emerald-200 ring-1 ring-emerald-400/40 sm:flex-none">✓ Approved · Undo</button>
            </div>

            <span class="rounded-full px-3 py-1.5 text-xs font-bold ring-1 transition"
                  :class="{ pending: 'bg-sky-400/15 text-sky-200 ring-sky-400/30', approved: 'bg-emerald-400/15 text-emerald-200 ring-emerald-400/30', changes: 'bg-amber-400/15 text-amber-200 ring-amber-400/30' }[s.status]"
                  x-text="s.status_label"></span>


        </header>

        {{-- Every version of this cut, always in view --}}
        <nav x-show="s.versions.length > 1" class="-mx-4 mb-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:px-0" aria-label="Versions">
            <template x-for="v in s.versions" :key="v.id">
                <a :href="v.url" class="flex shrink-0 items-center gap-2.5 rounded-2xl px-3.5 py-2 ring-1 transition"
                   :class="v.current ? 'bg-white text-brand-900 ring-white shadow-lg' : 'bg-white/[0.05] text-white ring-white/10 hover:bg-white/10'" :aria-current="v.current ? 'page' : null">
                    <span class="text-lg font-black" x-text="'v' + v.version"></span>
                    <span class="leading-tight">
                        <span class="block text-xs font-semibold" :class="{ pending: v.current ? 'text-sky-700' : 'text-sky-200', approved: v.current ? 'text-emerald-700' : 'text-emerald-300', changes: v.current ? 'text-amber-700' : 'text-amber-200' }[v.status]" x-text="v.label"></span>
                        <span class="block text-[11px] opacity-60" x-text="v.when"></span>
                    </span>
                </a>
            </template>
        </nav>

        {{-- What a comment does now --}}
        <template x-if="s.status === 'changes' && s.latest">
            <p class="animate-rise-in mb-4 rounded-2xl border border-amber-400/30 bg-amber-400/[0.08] px-4 py-3 text-sm text-amber-100/90">
                <span class="font-semibold">Sent back<span x-show="s.reviewed_by" x-text="' by ' + s.reviewed_by"></span>.</span>
                Comments added now still go straight to the editor's To do as changes, until they upload the next version.
            </p>
        </template>
        <template x-if="!s.latest">
            <p class="mb-4 rounded-2xl border border-white/10 bg-white/[0.04] px-4 py-3 text-sm text-brand-100/80">
                This is an older version. Comments here are notes only; review the latest version to decide.
            </p>
        </template>

        <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_400px]">
            {{-- ——— Player column (sticky on phones so the video stays in view while reading) ——— --}}
            {{-- No blur/transform on this block: either would trap the fixed comment bar inside it.
                 top-16 clears the app's own top bar on phones. --}}
            <div class="sticky top-16 -mx-4 bg-brand-900 px-4 pb-2 pt-1 sm:mx-0 sm:px-0 lg:static lg:top-0 lg:bg-transparent lg:p-0" :class="fs ? 'z-[100]' : 'z-20'">
              {{-- Full screen: the picture, timeline, controls and a comment box fill the screen.
                   Works on every phone (iPhones have no full-screen for a page element, so it is drawn). --}}
              <div x-ref="theatre" :class="fs ? 'fixed inset-0 z-[100] flex flex-col justify-center gap-2 overflow-y-auto bg-black px-3 pb-[max(.75rem,env(safe-area-inset-bottom))] pt-[max(.75rem,env(safe-area-inset-top))] sm:px-8' : ''">
                <div x-ref="stage" class="group relative overflow-hidden rounded-2xl bg-black shadow-2xl ring-1 ring-white/10" :class="fs ? 'rounded-none ring-0 shadow-none' : ''">
                    @if ($video->isImages() && $video->hasFile())
                        {{-- A picture post: one slide at a time; t is the slide --}}
                        <div class="relative select-none">
                            <template x-for="(sl, i) in s.slides" :key="'s' + i">
                                <img x-show="Math.round(t) === i" :src="sl.url" alt="" draggable="false" @contextmenu.prevent
                                     class="mx-auto block h-auto max-h-[38vh] w-auto max-w-full sm:max-h-[60vh] lg:max-h-[70vh]"
                                     :class="fs ? '!max-h-[calc(100dvh-190px)]' : ((at !== null || body.trim()) ? 'max-lg:max-h-[26vh]' : '')">
                            </template>
                            <template x-if="s.slides.length > 1">
                                <div>
                                    <button type="button" @click.stop="skip(-1)" x-show="Math.round(t) > 0" class="absolute left-2 top-1/2 flex h-11 w-11 -translate-y-1/2 items-center justify-center rounded-full bg-black/55 text-2xl text-white hover:bg-black/75" aria-label="Previous slide">‹</button>
                                    <button type="button" @click.stop="skip(1)" x-show="Math.round(t) < s.slides.length - 1" class="absolute right-2 top-1/2 flex h-11 w-11 -translate-y-1/2 items-center justify-center rounded-full bg-black/55 text-2xl text-white hover:bg-black/75" aria-label="Next slide">›</button>
                                    <span class="absolute left-3 top-3 rounded-full bg-black/60 px-2.5 py-1 text-xs font-bold text-white" x-text="(Math.round(t) + 1) + ' / ' + s.slides.length"></span>
                                </div>
                            </template>
                            <button type="button" @click.stop="full()" class="absolute right-3 top-3 flex h-11 w-11 items-center justify-center rounded-full bg-black/55 text-white shadow-lg hover:bg-black/75" :aria-label="fs ? 'Leave full screen' : 'Full screen'">
                                <svg x-show="!fs" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg>
                                <svg x-show="fs" x-cloak class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M9 4v5H4M15 4v5h5M9 20v-5H4M15 20v-5h5"/></svg>
                            </button>
                            <button type="button" @click.stop="startComment()" class="absolute bottom-3 right-3 flex h-12 items-center gap-1.5 rounded-full bg-amber-400 px-4 text-sm font-bold text-brand-900 shadow-xl transition hover:scale-105 active:scale-95">
                                💬 <span class="hidden sm:inline">Comment on</span> <span x-text="clock(t)"></span>
                            </button>
                        </div>
                    @elseif ($video->hasFile())
                        <video x-ref="video" src="{{ route('reviews.file', $video) }}" @if ($video->poster_path) poster="{{ route('reviews.poster', $video) }}" @endif
                               preload="metadata" playsinline controlsList="nodownload" disablePictureInPicture
                               class="mx-auto block select-none bg-black {{ $vertical ? 'h-auto w-auto max-w-full max-h-[38vh] sm:max-h-[60vh] lg:max-h-[70vh]' : 'w-full max-h-[38vh] sm:max-h-[60vh] lg:max-h-[70vh]' }}"
                               :class="fs ? '!max-h-[calc(100dvh-190px)] !w-auto !max-w-full' : ((at !== null || body.trim()) ? 'max-lg:max-h-[26vh]' : '')"
                               @contextmenu.prevent></video>

                        {{-- Tap layer: tap = play/pause, double-tap a side = 5s --}}
                        <div class="absolute inset-0 cursor-pointer" @click="tapVideo($event)"></div>

                        {{-- The big icon, on every play/pause --}}
                        <template x-if="flash">
                            <span :key="flash.k" class="rv-flash pointer-events-none absolute left-1/2 top-1/2 flex h-20 w-20 items-center justify-center rounded-full bg-black/55 text-white">
                                <svg x-show="flash.icon === 'play'" class="h-9 w-9 translate-x-0.5" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>
                                <svg x-show="flash.icon === 'pause'" class="h-9 w-9" viewBox="0 0 24 24" fill="currentColor"><path d="M6 5h4v14H6zM14 5h4v14h-4z"/></svg>
                            </span>
                        </template>
                        <template x-if="ripple">
                            <span :key="ripple.k" class="pointer-events-none absolute inset-y-0 flex w-1/3 items-center justify-center" :class="ripple.side < 0 ? 'left-0' : 'right-0'">
                                <span class="rv-ripple absolute h-40 w-40 rounded-full bg-white/30"></span>
                                <span class="relative text-sm font-bold text-white drop-shadow" x-text="ripple.side < 0 ? '« 5s' : '5s »'"></span>
                            </span>
                        </template>

                        {{-- Paused: a calm play button --}}
                        <button type="button" x-show="!playing && !flash" x-transition.opacity.duration.200ms @click.stop="toggle()"
                                class="absolute left-1/2 top-1/2 flex h-16 w-16 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-brand-900 shadow-xl transition hover:scale-105" aria-label="Play">
                            <svg class="h-7 w-7 translate-x-0.5" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>
                        </button>

                        {{-- Full screen, on the picture itself --}}
                        <button type="button" @click.stop="full()" class="absolute right-3 top-3 flex h-11 w-11 items-center justify-center rounded-full bg-black/55 text-white shadow-lg transition hover:bg-black/75 active:scale-95"
                                :aria-label="fs ? 'Leave full screen' : 'Full screen'">
                            <svg x-show="!fs" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg>
                            <svg x-show="fs" x-cloak class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M9 4v5H4M15 4v5h5M9 20v-5H4M15 20v-5h5"/></svg>
                        </button>

                        {{-- Comment on this exact moment, from the picture itself --}}
                        <button type="button" @click.stop="startComment()"
                                class="absolute bottom-3 right-3 flex h-12 items-center gap-1.5 rounded-full bg-amber-400 px-4 text-sm font-bold text-brand-900 shadow-xl transition hover:scale-105 active:scale-95">
                            💬 <span class="hidden sm:inline">Comment at</span> <span class="font-mono" x-text="clock(t)"></span>
                        </button>

                        {{-- v2 on: the version before, small in the corner, playing in step --}}
                        <template x-if="s.previous">
                            <button type="button" @click.stop="compare = !compare"
                                    class="absolute left-3 top-3 flex h-11 items-center gap-1.5 rounded-full px-3.5 text-xs font-bold shadow-lg transition"
                                    :class="compare ? 'bg-sky-300 text-brand-900' : 'bg-black/55 text-white hover:bg-black/75'"
                                    :title="'Play v' + s.previous.version + ' beside this one, at the same moment'">
                                ⇆ <span x-text="compare ? 'Hide v' + s.previous.version : 'Compare with v' + s.previous.version"></span>
                            </button>
                        </template>
                        <template x-if="s.previous && compare">
                            <div class="absolute bottom-16 left-3 w-[34%] max-w-[260px] overflow-hidden rounded-xl bg-black shadow-2xl ring-2 ring-sky-300" @click.stop>
                                <video data-prev :src="s.previous.url" muted playsinline preload="auto" class="block w-full" x-init="$nextTick(() => syncPrev(true))"></video>
                                <span class="absolute left-1.5 top-1.5 rounded bg-sky-300 px-1.5 py-0.5 text-[10px] font-black text-brand-900" x-text="'v' + s.previous.version + ' (before)'"></span>
                            </div>
                        </template>

                        {{-- v2 on: at the moment a change was asked on the last version, say so on the picture --}}
                        <template x-if="fixHere">
                            <div class="absolute inset-x-3 top-16 mx-auto max-w-md rounded-2xl bg-brand-900/90 p-3 text-left shadow-2xl ring-2 backdrop-blur"
                                 :class="fixHere.state === 'confirmed' ? 'ring-emerald-400' : (fixHere.state === 'not_fixed' ? 'ring-red-400' : 'ring-amber-300')" @click.stop x-transition.opacity>
                                <p class="flex flex-wrap items-center gap-1.5 text-[11px] font-semibold text-amber-200">
                                    <span class="rounded bg-amber-300 px-1.5 py-0.5 font-black text-brand-900" x-text="'Change asked on v' + fixHere.version"></span>
                                    <span class="font-mono" x-text="fixHere.stamp"></span>
                                    <span class="text-brand-100/55" x-text="'· ' + fixHere.by"></span>
                                    <span :class="fixHere.editor_done ? 'text-sky-200' : 'text-amber-200'" x-text="fixHere.editor_done ? '· Editor: fixed' : '· Editor: not marked fixed'"></span>
                                </p>
                                <p class="mt-1 text-sm font-semibold text-white" x-text="fixHere.body"></p>
                                <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                    <template x-if="s.can_review && !fixHere.state">
                                        <div class="flex gap-1.5">
                                            <button type="button" @click="checkFix(fixHere, 'confirmed')" class="{{ $btn }} h-9 bg-emerald-400 px-3 text-xs text-brand-900">✓ Fixed</button>
                                            <button type="button" @click="checkFix(fixHere, 'not_fixed')" class="{{ $btn }} h-9 bg-red-400 px-3 text-xs text-brand-900">✗ Not fixed</button>
                                        </div>
                                    </template>
                                    <span x-show="!!fixHere.state" class="text-xs font-semibold" :class="fixHere.state === 'confirmed' ? 'text-emerald-300' : 'text-red-300'"
                                          x-text="(fixHere.state === 'confirmed' ? '✓ Confirmed by ' : '✗ Not fixed, said ') + fixHere.checked_by"></span>
                                    <button type="button" x-show="s.previous && !compare" @click="compare = true" class="ml-auto text-xs font-semibold text-sky-200 underline underline-offset-2">See v<span x-text="s.previous ? s.previous.version : ''"></span> here</button>
                                </div>
                            </div>
                        </template>

                        {{-- After a verdict --}}
                        <template x-if="done">
                            <div class="pointer-events-none absolute inset-0 flex items-center justify-center bg-black/40">
                                <div class="relative">
                                    <template x-for="n in 12" :key="n">
                                        <span class="rv-burst absolute left-1/2 top-1/2 -ml-1 -mt-1 h-2 w-2 rounded-full" :style="`--r:${n * 30}deg;background:${done === 'approve' ? '#34d399' : '#fbbf24'}`"></span>
                                    </template>
                                    <span class="rv-done flex h-24 w-24 items-center justify-center rounded-full text-4xl font-black text-brand-900 shadow-2xl"
                                          :class="done === 'approve' ? 'bg-emerald-400' : 'bg-amber-400'" x-text="done === 'approve' ? '✓' : '↩'"></span>
                                </div>
                            </div>
                        </template>
                    @else
                        <div class="flex aspect-video items-center justify-center p-6 text-center text-sm text-brand-100/50">
                            This review copy was deleted after the {{ $video->isImages() ? 'post' : 'video' }} went out.
                        </div>
                    @endif
                </div>

                @if ($video->isImages() && $video->hasFile() && count($video->slides) > 1)
                    {{-- Every slide, with how many open comments sit on it --}}
                    <div class="mt-2 flex gap-2 overflow-x-auto pb-1 sm:mt-3">
                        <template x-for="(sl, i) in s.slides" :key="'th' + i">
                            <button type="button" @click="seek(i)" class="relative h-16 w-14 shrink-0 overflow-hidden rounded-lg ring-2 transition" :class="Math.round(t) === i ? 'ring-amber-400' : 'ring-white/10 opacity-70 hover:opacity-100'" :aria-label="'Slide ' + (i + 1)">
                                <img :src="sl.url" alt="" class="h-full w-full object-cover" loading="lazy">
                                <span x-show="s.comments.filter((c) => c.at != null && !c.resolved && Math.round(c.at) === i).length" class="absolute right-0.5 top-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-amber-400 px-1 text-[10px] font-bold text-brand-900" x-text="s.comments.filter((c) => c.at != null && !c.resolved && Math.round(c.at) === i).length"></span>
                            </button>
                        </template>
                    </div>
                @endif

                @if ($video->hasFile() && ! $video->isImages())
                    {{-- ——— Timeline: drag to scrub; pins for comments, diamonds for AI flags, dots for others watching ——— --}}
                    <div class="mt-2 select-none sm:mt-3">
                        <div x-ref="track" class="relative h-11 cursor-pointer touch-none sm:h-12"
                             @pointerdown="scrubStart($event)" @pointermove="scrubMove($event)" @pointerup="scrubEnd()" @pointercancel="scrubEnd()" @pointerleave="if (!dragging) hover = null">
                            <div class="absolute inset-x-0 top-1/2 h-1.5 -translate-y-1/2 overflow-hidden rounded-full bg-white/10 transition-all" :class="dragging || hover ? 'h-2.5' : ''">
                                <div class="absolute inset-y-0 left-0 bg-white/15" :style="`width:${pos(buffered)}`"></div>
                                <div class="absolute inset-y-0 left-0 bg-brand-400" :style="`width:${pos(t)}`"></div>
                            </div>
                            {{-- Comment pins (above) --}}
                            <template x-for="c in timed" :key="'p' + c.id">
                                <button type="button" @pointerdown.stop @click.stop="goTo(c)"
                                        class="rv-pin absolute top-0 flex h-6 w-6 -translate-x-1/2 items-center justify-center rounded-full text-[9px] font-bold text-brand-900 ring-2 ring-brand-900 transition hover:z-10 hover:scale-125"
                                        :class="c.resolved ? 'opacity-40' : ''" :style="`left:${pos(c.at)};background:${hue(c.by_id)}`" :title="c.stamp + ' ' + c.by + ': ' + c.body" x-text="initials(c.by)"></button>
                            </template>
                            {{-- AI flags (below) --}}
                            <template x-for="(i, n) in ((s.ai_applies && s.ai.report && s.ai.report.issues) || []).filter((i) => i.at != null)" :key="'a' + n">
                                <button type="button" @pointerdown.stop @click.stop="jump(i.at); tab = 'ai'"
                                        class="absolute bottom-0 h-3 w-3 -translate-x-1/2 rotate-45 rounded-[2px] transition hover:scale-150" :class="i.severity === 'high' ? 'bg-red-400' : 'bg-amber-300'"
                                        :style="`left:${pos(i.at)}`" :title="'AI ' + clock(i.at) + ': ' + i.note"></button>
                            </template>
                            {{-- Changes asked on the last version (below): amber to check, green fixed, red not fixed --}}
                            <template x-for="f in (s.previous_changes || []).filter((f) => f.at != null)" :key="'pc' + f.id">
                                <button type="button" @pointerdown.stop @click.stop="jump(f.at)"
                                        class="absolute bottom-0 h-3.5 w-1.5 -translate-x-1/2 rounded-sm transition hover:scale-150"
                                        :class="f.state === 'confirmed' ? 'bg-emerald-400' : (f.state === 'not_fixed' ? 'bg-red-400' : 'bg-amber-300')"
                                        :style="`left:${pos(f.at)}`" :title="'Change asked on v' + f.version + ' at ' + f.stamp + ': ' + f.body"></button>
                            </template>
                            {{-- Others' playheads --}}
                            <template x-for="w in s.watching.filter((w) => w.at != null)" :key="'w' + w.id">
                                <span class="pointer-events-none absolute top-1/2 h-4 w-1 -translate-x-1/2 -translate-y-1/2 rounded-full transition-all duration-700" :style="`left:${pos(w.at)};background:${hue(w.id)}`"></span>
                            </template>
                            {{-- Playhead --}}
                            <span class="pointer-events-none absolute top-1/2 h-4 w-4 -translate-x-1/2 -translate-y-1/2 rounded-full bg-white shadow-lg ring-4 ring-brand-400/40 transition-transform" :class="dragging ? 'scale-125' : ''" :style="`left:${pos(t)}`"></span>
                            {{-- Time preview --}}
                            <span x-show="hover" x-cloak class="pointer-events-none absolute -top-7 -translate-x-1/2 rounded-md bg-white px-1.5 py-0.5 font-mono text-[11px] font-bold text-brand-900 shadow" :style="`left:${hover ? hover.x : 0}%`" x-text="hover ? clock(hover.t) : ''"></span>
                        </div>

                        {{-- Controls --}}
                        <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-brand-100/60">
                            <button type="button" @click="skip(-5)" class="{{ $btn }} hidden h-10 w-10 bg-white/[0.06] text-white hover:bg-white/10 sm:inline-flex" aria-label="Back 5 seconds">«5</button>
                            <button type="button" @click="toggle()" class="{{ $btn }} h-10 w-12 bg-white text-brand-900" :aria-label="playing ? 'Pause' : 'Play'">
                                <svg x-show="!playing" class="h-5 w-5 translate-x-px" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>
                                <svg x-show="playing" x-cloak class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor"><path d="M6 5h4v14H6zM14 5h4v14h-4z"/></svg>
                            </button>
                            <button type="button" @click="skip(5)" class="{{ $btn }} hidden h-10 w-10 bg-white/[0.06] text-white hover:bg-white/10 sm:inline-flex" aria-label="On 5 seconds">5»</button>
                            <span class="ml-1 font-mono tabular-nums text-white/80" x-text="clock(t) + ' / ' + clock(duration)"></span>
                            <span class="ml-auto"></span>
                            <button type="button" @click="setRate()" class="{{ $btn }} h-10 min-w-[44px] bg-white/[0.06] px-2 font-mono text-white hover:bg-white/10" x-text="rate + '×'" aria-label="Speed"></button>
                            <button type="button" @click="mute()" class="{{ $btn }} hidden h-10 w-10 bg-white/[0.06] text-white hover:bg-white/10 sm:inline-flex" :aria-label="muted ? 'Sound on' : 'Mute'" x-text="muted ? '🔇' : '🔊'"></button>
                            <button type="button" @click="full()" class="{{ $btn }} h-10 w-10 bg-white/[0.06] text-white hover:bg-white/10" :aria-label="fs ? 'Leave full screen' : 'Full screen'" x-text="fs ? '✕' : '⛶'"></button>
                        </div>

                        {{-- This device's copy of the video --}}
                        <div class="mt-1 flex min-h-[16px] items-center gap-2 truncate text-[11px]">
                            <template x-if="cache.state === 'saving'">
                                <span class="flex items-center gap-2 text-brand-100/60">
                                    <span class="h-1.5 w-24 overflow-hidden rounded-full bg-white/10"><span class="block h-full bg-brand-300 transition-all" :style="`width:${cache.pct}%`"></span></span>
                                    Saving to this device <span x-text="cache.pct + '%'"></span>
                                </span>
                            </template>
                            <template x-if="cache.state === 'saved'">
                                <span class="text-emerald-300/80">✓ Saved on this device · plays instantly, even offline <button type="button" @click="forgetCopy()" class="ml-1 text-brand-100/40 underline underline-offset-2 hover:text-white">remove</button></span>
                            </template>
                            <template x-if="cache.state === 'ask'">
                                <button type="button" @click="deviceCopy(true)" class="inline-flex items-center gap-1 rounded-full bg-white/[0.06] px-2.5 py-1 text-brand-200 ring-1 ring-white/10 hover:bg-white/10 hover:text-white">⬇ Save to this device ({{ number_format($video->size / 1048576) }} MB) — smooth seeking, works offline</button>
                            </template>
                            <template x-if="cache.state === 'big'"><span class="text-brand-100/40">Too big to keep on the device; plays from the portal.</span></template>
                        </div>
                        <p class="mt-1.5 hidden text-[11px] text-brand-100/35 lg:block" x-show="!fs">Space play · J / L 5s · ← → 2s · Shift + ← → one frame · C comment · M mute · F full screen</p>

                        {{-- Commenting without leaving full screen --}}
                        <form x-show="fs" x-cloak @submit.prevent="send()" class="mx-auto mt-2 flex w-full max-w-3xl items-end gap-2">
                            <span class="mb-3 shrink-0 rounded-full bg-amber-400/15 px-2.5 py-1 font-mono text-xs font-bold text-amber-200" x-text="'📍 ' + clock(at ?? t)"></span>
                            @include('reviews._voice-recorder', ['target' => "'main'"])
                            <textarea x-show="!recording('main')" x-model="body" rows="1" maxlength="2000" @focus="startComment(false)" @keydown.enter.ctrl.prevent="send()" @keydown.enter.meta.prevent="send()"
                                      placeholder="Comment on this moment…" class="min-h-[48px] flex-1 resize-none rounded-2xl border-0 bg-white/10 px-4 py-3 text-[16px] text-white placeholder:text-white/40 focus:ring-2 focus:ring-amber-400/70"></textarea>
                            @include('reviews._voice-mic', ['target' => "'main'", 'when' => '!body.trim()'])
                            <button type="submit" x-show="body.trim()" :disabled="!body.trim() || !!busy.send" aria-label="Send comment" class="{{ $btn }} h-12 w-12 shrink-0 rounded-full bg-amber-400 text-brand-900">
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor"><path d="M3.4 20.4 21 12 3.4 3.6 3.4 10l12.6 2-12.6 2z"/></svg>
                            </button>
                        </form>
                    </div>
                @endif
              </div>

                {{-- ——— Writing a comment: fixed at the bottom on phones, under the player on computers.
                     Enter makes a new line; only Send (or Ctrl/Cmd + Enter) posts. ——— --}}
                <form @submit.prevent="send()"
                      class="fixed inset-x-0 bottom-0 z-40 border-t border-white/10 bg-[#11283a]/95 px-3 pb-[max(.75rem,env(safe-area-inset-bottom))] pt-2.5 shadow-[0_-12px_30px_rgba(0,0,0,.35)] backdrop-blur
                             lg:static lg:mt-4 lg:rounded-2xl lg:border lg:border-white/[0.08] lg:bg-[#15303f] lg:p-3 lg:shadow-none">
                    <div class="mx-auto max-w-3xl">
                        {{-- The moment it is about --}}
                        <div class="mb-2 flex items-center gap-1.5 text-xs">
                            <template x-if="pin">
                                <span class="flex items-center gap-1 rounded-full bg-amber-400/15 py-0.5 pl-2.5 pr-1 text-amber-200 ring-1 ring-amber-400/40">
                                    📍 <span class="font-mono font-bold" x-text="clock(at ?? t)"></span>
                                    <button type="button" @click="nudge(-1)" class="flex h-7 w-7 items-center justify-center rounded-full hover:bg-white/10" aria-label="One second earlier">−</button>
                                    <button type="button" @click="nudge(1)" class="flex h-7 w-7 items-center justify-center rounded-full hover:bg-white/10" aria-label="One second later">+</button>
                                </span>
                            </template>
                            <button type="button" @click="pin = !pin" class="h-8 rounded-full px-3 ring-1 transition" :class="pin ? 'text-brand-100/60 ring-white/10 hover:text-white' : 'bg-white/10 text-white ring-white/20'"
                                    x-text="pin ? 'On the whole video instead' : 'Whole video · tap to pin to a moment'"></button>
                            <span x-show="at !== null && !playing" class="hidden text-brand-100/40 sm:inline">Video paused while you write</span>
                        </div>

                        {{-- Quick phrases: they fill the box, they never send --}}
                        <div x-show="at !== null || body.trim()" x-cloak x-transition.opacity class="-mx-1 mb-2 flex gap-1.5 overflow-x-auto px-1 pb-1">
                            <template x-for="q in quick" :key="q">
                                <button type="button" @click="useQuick(q)" class="h-8 shrink-0 rounded-full bg-white/[0.07] px-3 text-xs text-white ring-1 ring-white/10 transition hover:bg-white/15 active:scale-95" x-text="q"></button>
                            </template>
                        </div>

                        @include('reviews._voice-recorder', ['target' => "'main'"])
                        <div x-show="!recording('main')" class="flex items-end gap-2">
                            <textarea x-ref="comment" x-model="body" rows="1" maxlength="2000"
                                      x-effect="body; $nextTick(() => { $el.style.height = 'auto'; $el.style.height = Math.min($el.scrollHeight, 140) + 'px' })"
                                      @focus="startComment(false)" @keydown.enter.ctrl.prevent="send()" @keydown.enter.meta.prevent="send()" @keydown.escape="$el.blur()"
                                      placeholder="Comment on this moment…"
                                      class="max-h-[140px] min-h-[48px] flex-1 resize-none rounded-2xl border-0 bg-[#0b1d29] px-4 py-3 text-[16px] leading-snug text-white placeholder:text-brand-100/35 focus:ring-2 focus:ring-amber-400/70"></textarea>
                            @include('reviews._voice-mic', ['target' => "'main'", 'when' => '!body.trim()'])
                            <button type="submit" x-show="body.trim()" :disabled="!body.trim() || !!busy.send" aria-label="Send comment"
                                    class="{{ $btn }} h-12 w-12 shrink-0 rounded-full bg-amber-400 text-brand-900 shadow-lg hover:bg-amber-300">
                                <span x-show="busy.send" class="h-4 w-4 animate-spin rounded-full border-2 border-brand-900/30 border-t-brand-900"></span>
                                <svg x-show="!busy.send" class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor"><path d="M3.4 20.4 21 12 3.4 3.6 3.4 10l12.6 2-12.6 2z"/></svg>
                            </button>
                        </div>
                        <div x-show="body.trim()" x-cloak class="mt-1 flex items-center justify-between px-1 text-[11px] text-brand-100/40">
                            <span>Draft kept if you leave · Ctrl/⌘ + Enter sends</span>
                            <button type="button" @click="clearComment()" class="hover:text-white">Clear</button>
                        </div>
                    </div>
                </form>
            </div>

            {{-- ——— Side: tabs ——— --}}
            <div class="min-w-0">
                <div class="mb-3 grid grid-cols-3 rounded-xl bg-white/[0.05] p-1 text-sm font-semibold ring-1 ring-white/10" role="tablist">
                    <button type="button" role="tab" @click="tab = 'comments'" :aria-selected="tab === 'comments'" class="h-10 rounded-lg transition" :class="tab === 'comments' ? 'bg-white text-brand-900 shadow' : 'text-brand-100/70 hover:text-white'">
                        Comments <span class="ml-0.5 rounded-full px-1.5 text-[11px]" :class="tab === 'comments' ? 'bg-brand-900/10' : 'bg-white/10'" x-text="open.length"></span>
                    </button>
                    <button x-show="!s.ai_applies" type="button" role="tab" @click="tab = 'check'" :aria-selected="tab === 'check'" class="relative h-10 rounded-lg transition" :class="tab === 'check' ? 'bg-white text-brand-900 shadow' : 'text-brand-100/70 hover:text-white'">
                        To check <span class="ml-0.5 rounded-full px-1.5 text-[11px]" :class="[tab === 'check' ? 'bg-brand-900/10' : 'bg-white/10', fixesLeft ? '' : 'text-emerald-500']" x-text="fixesLeft || '✓'"></span>
                    </button>
                    <button x-show="s.ai_applies" type="button" role="tab" @click="tab = 'ai'" :aria-selected="tab === 'ai'" class="relative h-10 rounded-lg transition" :class="tab === 'ai' ? 'bg-white text-brand-900 shadow' : 'text-brand-100/70 hover:text-white'">
                        AI check
                        <span x-show="['queued', 'running'].includes(s.ai.status)" class="absolute right-2 top-2 h-2 w-2 animate-pulse rounded-full bg-brand-300"></span>
                        <span x-show="s.ai.verdict" class="absolute right-2 top-2 h-2 w-2 rounded-full" :style="`background:${(@js(collect($tones)->map(fn ($t) => $t[2])))[s.ai.verdict] || '#999'}`"></span>
                    </button>
                    <button type="button" role="tab" @click="tab = 'details'" :aria-selected="tab === 'details'" class="h-10 rounded-lg transition" :class="tab === 'details' ? 'bg-white text-brand-900 shadow' : 'text-brand-100/70 hover:text-white'">Details</button>
                </div>

                {{-- ——— Comments ——— --}}
                <section x-show="tab === 'comments'" x-transition.opacity.duration.150ms class="space-y-3">
                    {{-- Filters --}}
                    <div class="flex gap-1.5 overflow-x-auto pb-0.5 text-xs">
                        <template x-for="f in [['open', 'Open'], ['all', 'All'], ['mine', 'Mine'], ['resolved', 'Resolved']]" :key="f[0]">
                            <button type="button" @click="filter = f[0]" class="{{ $btn }} h-9 shrink-0 px-3.5 ring-1" :class="filter === f[0] ? 'bg-white text-brand-900 ring-white' : 'text-brand-100/70 ring-white/15 hover:text-white'" x-text="f[1]"></button>
                        </template>
                    </div>

                    {{-- The list --}}
                    <ul class="space-y-2.5">
                        <template x-for="c in shown" :key="c.id">
                            <li :id="'c-' + c.id" class="rounded-2xl bg-[#15303f] p-3.5 ring-1 transition"
                                :class="[glow[c.id] ? 'rv-glow ring-amber-400/60' : (isNow(c) ? 'ring-amber-400/70 bg-amber-400/[0.06]' : 'ring-white/[0.07]'), c.resolved ? 'opacity-60' : '']"
                                x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 -translate-y-2" x-transition:enter-end="opacity-100 translate-y-0">
                                <div class="flex items-start gap-3">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-full text-[11px] font-bold text-brand-900" :style="`background:${hue(c.by_id)}`">
                                        <template x-if="c.avatar"><img :src="c.avatar" alt="" class="h-full w-full object-cover"></template>
                                        <span x-show="!c.avatar" x-text="initials(c.by)"></span>
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <p class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs">
                                            <span class="font-semibold text-white" x-text="c.by"></span>
                                            <button type="button" x-show="c.at != null" @click="jump(c.at)" class="rounded-md bg-white/10 px-1.5 py-0.5 font-mono text-[11px] font-bold text-amber-200 transition hover:bg-amber-400/20" x-text="c.stamp"></button>
                                            <span class="text-brand-100/40" x-text="c.when"></span>
                                            <span x-show="isNew(c)" class="rounded-full bg-brand-400 px-1.5 text-[10px] font-bold text-brand-900">NEW</span>
                                            <span x-show="c.correction" class="rounded-full bg-amber-400/15 px-1.5 text-[10px] font-semibold text-amber-200">sent as a correction</span>
                                        </p>
                                        @include('reviews._voice-bubble', ['v' => 'c'])
                                        <p x-show="editing !== c.id && (!c.voice || c.voice_state === 'done' || c.edited)" class="mt-1 whitespace-pre-line break-words text-[15px] leading-relaxed text-white/95" :class="c.resolved ? 'line-through decoration-white/30' : ''">
                                            <span x-text="c.body"></span><span x-show="c.edited" class="ml-1 text-[11px] text-brand-100/35">(edited)</span>
                                        </p>
                                        <form x-show="editing === c.id" x-cloak @submit.prevent="saveEdit(c)" class="mt-1.5">
                                            <textarea :id="'edit-' + c.id" x-model="editBody" rows="2" maxlength="2000" @keydown.escape="editing = null" @keydown.enter.ctrl.prevent="saveEdit(c)" @keydown.enter.meta.prevent="saveEdit(c)"
                                                      class="w-full resize-none rounded-xl border-0 bg-[#0f2230] p-2.5 text-[15px] text-white focus:ring-2 focus:ring-amber-400/70"></textarea>
                                            <div class="mt-1.5 flex gap-2">
                                                <button type="submit" :disabled="!editBody.trim()" class="{{ $btn }} h-9 bg-white px-4 text-xs font-bold text-brand-900">Save</button>
                                                <button type="button" @click="editing = null" class="{{ $btn }} h-9 px-3 text-xs text-brand-100/60">Cancel</button>
                                            </div>
                                        </form>

                                        {{-- Actions: big enough for a thumb, spaced so one tap cannot hit two --}}
                                        <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                            <button type="button" @click="like(c)" :disabled="!!busy['l' + c.id]" class="{{ $btn }} h-9 px-3 text-xs ring-1"
                                                    :class="c.liked ? 'bg-sky-400/15 text-sky-200 ring-sky-400/40' : 'bg-white/[0.04] text-brand-100/70 ring-white/10 hover:text-white'"
                                                    :title="c.liked_by.length ? 'Agreed: ' + c.liked_by.join(', ') : 'Agree'">
                                                <span :class="c.liked ? 'rv-like' : ''" :key="'lk' + c.id + c.liked">👍</span>
                                                <span x-text="c.likes ? c.likes : 'Agree'"></span>
                                            </button>
                                            <button type="button" x-show="c.mine && !c.correction && editing !== c.id" @click="startEdit(c)" class="{{ $btn }} h-9 bg-white/[0.04] px-3 text-xs text-brand-100/70 ring-1 ring-white/10 hover:text-white">✎ Edit</button>
                                            <button type="button" x-show="!c.resolved" @click="resolve(c)" class="{{ $btn }} h-9 bg-white/[0.04] px-3 text-xs text-emerald-300 ring-1 ring-white/10 hover:bg-emerald-400/10">✓ Resolve</button>
                                            <button type="button" x-show="c.resolved" x-cloak @click="resolve(c, false)" class="{{ $btn }} h-9 bg-white/[0.04] px-3 text-xs text-brand-100/70 ring-1 ring-white/10">Reopen</button>
                                            <button type="button" x-show="c.mine && !c.correction" @click="remove(c)" class="{{ $btn }} ml-auto h-9 w-9 text-brand-100/35 hover:bg-red-400/10 hover:text-red-300" aria-label="Delete comment">🗑</button>
                                        </div>
                                        <p x-show="c.liked_by.length" class="mt-1 text-[11px] text-brand-100/40" x-text="'Agreed: ' + c.liked_by.join(', ')"></p>

                                        {{-- Replies --}}
                                        <template x-if="c.replies.length">
                                            <ul class="mt-2.5 space-y-2 border-l-2 border-white/10 pl-3">
                                                <template x-for="r in c.replies" :key="r.id">
                                                    <li :id="'c-' + r.id" class="rounded-xl p-1.5 transition" :class="glow[r.id] ? 'rv-glow' : ''">
                                                        <p class="flex flex-wrap items-center gap-x-2 text-xs">
                                                            <span class="h-2 w-2 rounded-full" :style="`background:${hue(r.by_id)}`"></span>
                                                            <span class="font-semibold text-white" x-text="r.by"></span>
                                                            <span class="text-brand-100/40" x-text="r.when"></span>
                                                        </p>
                                                        @include('reviews._voice-bubble', ['v' => 'r'])
                                                        <p x-show="!r.voice || r.voice_state === 'done'" class="mt-0.5 whitespace-pre-line break-words text-[14px] text-white/90" x-text="r.body"></p>
                                                        <div class="mt-1 flex items-center gap-1.5">
                                                            <button type="button" @click="like(r)" class="{{ $btn }} h-8 px-2.5 text-[11px] ring-1" :class="r.liked ? 'bg-sky-400/15 text-sky-200 ring-sky-400/40' : 'text-brand-100/60 ring-white/10'">
                                                                👍 <span x-text="r.likes || ''"></span>
                                                            </button>
                                                            <button type="button" x-show="r.mine" @click="remove(r)" class="{{ $btn }} h-8 w-8 text-brand-100/35 hover:text-red-300" aria-label="Delete reply">🗑</button>
                                                        </div>
                                                    </li>
                                                </template>
                                            </ul>
                                        </template>

                                        {{-- Reply: always one tap away, under the thread --}}
                                        <div class="mt-2.5">
                                            <button type="button" x-show="!replyOpen[c.id]" @click="openReply(c)"
                                                    class="flex h-10 w-full items-center gap-2 rounded-xl bg-white/[0.04] px-3 text-left text-sm text-brand-100/45 ring-1 ring-white/[0.07] transition hover:bg-white/[0.07] hover:text-brand-100/70">
                                                ↳ <span x-text="c.replies.length ? 'Reply to ' + c.by.split(' ')[0] + '…' : 'Reply…'"></span>
                                            </button>
                                            <form x-show="!!replyOpen[c.id] || recording(c.id)" x-cloak x-transition.opacity @submit.prevent="reply(c)" class="flex items-end gap-2">
                                                @include('reviews._voice-recorder', ['target' => 'c.id'])
                                                <textarea x-show="!recording(c.id)" :id="'reply-' + c.id" x-model="replies[c.id]" rows="1" maxlength="2000"
                                                          x-effect="replies[c.id]; $nextTick(() => { $el.style.height = 'auto'; $el.style.height = Math.min($el.scrollHeight, 120) + 'px' })"
                                                          @keydown.enter.ctrl.prevent="reply(c)" @keydown.enter.meta.prevent="reply(c)" @keydown.escape="if (!(replies[c.id] || '').trim()) replyOpen[c.id] = false"
                                                          :placeholder="'Reply to ' + c.by.split(' ')[0] + '…'"
                                                          class="min-h-[44px] flex-1 resize-none rounded-xl border-0 bg-[#0f2230] px-3 py-2.5 text-[15px] text-white placeholder:text-brand-100/35 focus:ring-2 focus:ring-amber-400/70"></textarea>
                                                @include('reviews._voice-mic', ['target' => 'c.id', 'when' => "!(replies[c.id] || '').trim()", 'size' => 'h-11 w-11'])
                                                <button type="submit" x-show="(replies[c.id] || '').trim()" :disabled="!(replies[c.id] || '').trim() || !!busy['r' + c.id]" aria-label="Send reply"
                                                        class="{{ $btn }} h-11 w-11 shrink-0 rounded-full bg-white text-brand-900">
                                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><path d="M3.4 20.4 21 12 3.4 3.6 3.4 10l12.6 2-12.6 2z"/></svg>
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </li>
                        </template>
                    </ul>
                    <div x-show="!shown.length" class="rounded-2xl border border-dashed border-white/10 px-5 py-8 text-center">
                        <p class="text-2xl">💬</p>
                        <p class="mt-1 text-sm text-brand-100/60" x-text="filter === 'open' ? 'No open comments. Pause where something is wrong and add one.' : 'Nothing here.'"></p>
                    </div>
                </section>

                {{-- ——— To check (version 2 on): the changes asked on the version before. Only the first cut gets the AI check. ——— --}}
                <section x-show="tab === 'check'" x-cloak x-transition.opacity.duration.150ms class="space-y-3">
                    <div class="rounded-2xl bg-[#15303f] p-4 text-sm ring-1 ring-white/[0.07]">
                        <p class="font-semibold text-white" x-text="'What to check in v' + s.version"></p>
                        <p class="mt-1 text-[13px] leading-relaxed text-brand-100/60" x-text="s.previous_changes.length
                            ? 'Each change asked on the last version. Tap the time to see that moment in this version, then mark it Fixed or Not fixed. Watch the whole cut too: anything new goes in Comments.'
                            : 'No changes were asked on the last version. Watch it through and comment as usual.'"></p>
                        <p x-show="s.previous_changes.length && !fixesLeft" class="mt-2 font-semibold text-emerald-300">✓ All checked. Approve it, or send it back with what is still wrong.</p>
                    </div>
                    {{-- Changes asked on earlier versions: did the editor fix them? --}}
                    <template x-if="s.previous_changes.length">
                        <div class="rounded-2xl bg-[#15303f] p-4 ring-1 ring-white/[0.07]" x-data="{ openList: true }">
                            <button type="button" @click="openList = !openList" class="flex w-full items-center gap-2 text-left">
                                <span class="text-sm font-semibold text-white">Changes from earlier versions</span>
                                <span class="rounded-full px-2 py-0.5 text-[11px] font-bold"
                                      :class="!fixesLeft ? 'bg-emerald-400/15 text-emerald-200' : 'bg-white/10 text-brand-100/70'"
                                      x-text="(s.previous_changes.length - fixesLeft) + ' of ' + s.previous_changes.length + ' checked'"></span>
                                <span class="ml-auto text-brand-100/50" x-text="openList ? '▴' : '▾'"></span>
                            </button>
                            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-white/10">
                                <div class="h-full rounded-full bg-emerald-400 transition-all duration-700" :style="`width:${s.previous_changes.length ? (s.previous_changes.length - fixesLeft) / s.previous_changes.length * 100 : 0}%`"></div>
                            </div>
                            <ul x-show="openList" x-transition class="mt-3 space-y-2">
                                <template x-for="f in s.previous_changes" :key="'f' + f.id">
                                    <li class="rounded-xl p-3 ring-1 transition"
                                        :class="f.state === 'confirmed' ? 'bg-emerald-400/[0.06] ring-emerald-400/25' : (f.state === 'not_fixed' ? 'bg-red-400/[0.06] ring-red-400/25' : 'bg-white/[0.03] ring-white/10')">
                                        <div class="flex items-start gap-2">
                                            <button type="button" x-show="f.at != null" @click="jump(f.at)" class="shrink-0 rounded-md bg-white/10 px-1.5 py-0.5 font-mono text-[11px] font-bold text-amber-200" x-text="f.stamp" title="See this moment in this version"></button>
                                            <div class="min-w-0 flex-1">
                                                <p class="text-[14px] text-white/90" :class="f.state === 'confirmed' ? 'line-through decoration-white/30' : ''" x-text="f.body"></p>
                                                <p class="mt-1 flex flex-wrap gap-x-2 gap-y-1 text-[11px]">
                                                    <span class="text-brand-100/45" x-text="'v' + f.version + ' · ' + f.by"></span>
                                                    <span :class="f.editor_done ? 'text-sky-200' : 'text-amber-200'" x-text="f.editor_done ? 'Editor: fixed' + (f.editor_note ? ' (' + f.editor_note + ')' : '') : 'Editor: not marked fixed'"></span>
                                                    <span x-show="f.state" :class="f.state === 'confirmed' ? 'text-emerald-300' : 'text-red-300'" x-text="(f.state === 'confirmed' ? '✓ Confirmed by ' : '✗ Not fixed, said ') + f.checked_by"></span>
                                                </p>
                                            </div>
                                        </div>
                                        <div x-show="s.can_review" class="mt-2 flex gap-1.5">
                                            <template x-if="!f.state">
                                                <div class="flex gap-1.5">
                                                    <button type="button" @click="checkFix(f, 'confirmed')" class="{{ $btn }} h-9 bg-emerald-400/15 px-3 text-xs text-emerald-200 ring-1 ring-emerald-400/30 hover:bg-emerald-400/25">✓ Fixed</button>
                                                    <button type="button" @click="checkFix(f, 'not_fixed')" class="{{ $btn }} h-9 bg-red-400/10 px-3 text-xs text-red-200 ring-1 ring-red-400/30 hover:bg-red-400/20">✗ Not fixed</button>
                                                </div>
                                            </template>
                                            <button type="button" x-show="!!f.state" @click="checkFix(f, 'clear')" class="{{ $btn }} h-9 px-3 text-xs text-brand-100/50 hover:text-white">Undo</button>
                                        </div>
                                    </li>
                                </template>
                            </ul>
                            <p x-show="openList" class="mt-2 text-[11px] text-brand-100/40">"Not fixed" raises it again here, on this version, at the same moment.</p>
                        </div>
                    </template>

                </section>

                {{-- ——— AI check ——— --}}
                <section x-show="tab === 'ai'" x-cloak x-transition.opacity.duration.150ms class="space-y-3">
                    <template x-if="['queued', 'running'].includes(s.ai.status) || (s.ai.status === 'failed' && s.ai.stage === 'retrying')">
                        <div class="rounded-2xl bg-[#15303f] p-4 ring-1 ring-white/[0.07]">
                            <div class="flex items-baseline justify-between">
                                <p class="text-sm font-semibold text-white" x-text="s.ai.stage === 'retrying' ? 'Gemini was busy — trying again' : (s.ai.status === 'queued' ? 'Starting within a minute…' : 'Gemini is checking the cut')"></p>
                                <span class="font-mono text-xs text-brand-100/60" x-show="s.ai.status === 'running'" x-text="aiPct + '%'"></span>
                            </div>
                            {{-- One bar for the whole check --}}
                            <div class="mt-2.5 h-2 overflow-hidden rounded-full bg-white/10">
                                <div class="relative h-full rounded-full bg-gradient-to-r from-brand-400 to-amber-300 transition-all duration-700" :style="`width:${s.ai.stage === 'retrying' ? 100 : aiPct}%`">
                                    <span class="rv-shimmer absolute inset-0"></span>
                                </div>
                            </div>
                            <template x-if="s.ai.stage === 'retrying'">
                                <p class="mt-3 text-xs text-amber-200/90" x-text="'Google said it is overloaded. The portal tries again by itself in a few minutes (attempt ' + s.ai.attempt + ' of 4) — nothing to do.'"></p>
                            </template>
                            <ol x-show="s.ai.stage !== 'retrying'" class="mt-3 space-y-2">
                                <template x-for="step in aiSteps" :key="step.key">
                                    <li class="flex items-center gap-2.5 text-[13px]" :class="step.state === 'next' ? 'text-brand-100/40' : 'text-white'">
                                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-[11px] font-bold transition"
                                              :class="step.state === 'done' ? 'bg-emerald-400 text-brand-900' : (step.state === 'now' ? 'bg-amber-400 text-brand-900' : 'bg-white/10')">
                                            <span x-show="step.state === 'done'">✓</span>
                                            <span x-show="step.state === 'now'" class="h-2.5 w-2.5 animate-spin rounded-full border-2 border-brand-900/30 border-t-brand-900"></span>
                                        </span>
                                        <span class="flex-1" x-text="step.label"></span>
                                        <span class="font-mono text-[11px] text-brand-100/50" x-text="step.extra"></span>
                                    </li>
                                </template>
                            </ol>
                            <p x-show="s.ai.status === 'running'" class="mt-3 text-[11px] text-brand-100/40" x-text="'Running for ' + aiSecs + 's in this step. You can keep reviewing meanwhile.'"></p>
                        </div>
                    </template>
                    <template x-if="['skipped', 'none'].includes(s.ai.status) || (s.ai.status === 'failed' && s.ai.stage !== 'retrying')">
                        <div class="rounded-2xl bg-[#15303f] p-4 text-sm ring-1 ring-white/[0.07]">
                            <p class="text-amber-200/90"><span x-text="s.ai.status === 'failed' ? 'The check did not finish' : 'Not checked'"></span><span x-show="s.ai.error" x-text="': ' + s.ai.error"></span></p>
                            <button type="button" @click="recheck()" class="{{ $btn }} mt-3 h-10 bg-white/10 px-4 text-sm text-white">Check again</button>
                        </div>
                    </template>
                    <template x-if="s.ai.status === 'done' && s.ai.report">
                        <div class="space-y-3">
                            <div class="flex items-center gap-4 rounded-2xl bg-[#15303f] p-4 ring-1 ring-white/[0.07]">
                                {{-- Score ring --}}
                                <svg class="h-20 w-20 shrink-0 -rotate-90" viewBox="0 0 36 36" x-data="{ shown: 0 }" x-init="setTimeout(() => shown = (s.ai.report.score || 0) / 10, 80)">
                                    <circle cx="18" cy="18" r="15.5" fill="none" stroke="rgba(255,255,255,.1)" stroke-width="3"/>
                                    <circle cx="18" cy="18" r="15.5" fill="none" stroke-width="3" stroke-linecap="round" pathLength="100"
                                            :stroke="(@js(collect($tones)->map(fn ($t) => $t[2])))[s.ai.verdict] || '#94a3b8'"
                                            :stroke-dasharray="`${shown * 100} 100`" style="transition: stroke-dasharray 1s cubic-bezier(.2,.8,.2,1)"/>
                                    <text x="18" y="21.5" text-anchor="middle" transform="rotate(90 18 18)" class="fill-white text-[10px] font-black" x-text="s.ai.report.score || '–'"></text>
                                </svg>
                                <div class="min-w-0">
                                    <span class="inline-block rounded-full px-2.5 py-0.5 text-xs font-bold ring-1"
                                          :class="(@js(collect($tones)->map(fn ($t) => $t[1].' '.$t[0])))[s.ai.verdict]" x-text="s.ai.verdict_label"></span>
                                    <p class="mt-1.5 text-[14px] leading-relaxed text-white/90" x-text="s.ai.report.summary"></p>
                                </div>
                            </div>
                            <ul class="space-y-2">
                                <template x-for="(i, n) in s.ai.report.issues" :key="n">
                                    <li class="rounded-2xl bg-[#15303f] p-3.5 ring-1 ring-white/[0.07]" :style="`animation: settleIn .38s cubic-bezier(.2,.8,.2,1) ${n * 60}ms both`">
                                        <div class="flex items-start gap-2.5">
                                            <button type="button" x-show="i.at != null" @click="jump(i.at)" class="shrink-0 rounded-md bg-white/10 px-1.5 py-0.5 font-mono text-[11px] font-bold text-white hover:bg-white/20" x-text="clock(i.at)"></button>
                                            <div class="min-w-0 flex-1">
                                                <p class="text-[10px] font-black uppercase tracking-wider" :class="i.severity === 'high' ? 'text-red-300' : 'text-amber-200'" x-text="i.type + (i.severity === 'high' ? ' · important' : '')"></p>
                                                <p class="mt-0.5 text-[14px] text-white/90" x-text="i.note"></p>
                                            </div>
                                        </div>
                                        <button type="button" @click="adopt(i)" :disabled="isAdopted(i)" class="{{ $btn }} mt-2 h-9 px-3 text-xs ring-1"
                                                :class="isAdopted(i) ? 'bg-emerald-400/10 text-emerald-200 ring-emerald-400/30' : 'bg-white/[0.06] text-white ring-white/10 hover:bg-white/10'"
                                                x-text="isAdopted(i) ? '✓ Added as a comment' : '+ Add as a comment'"></button>
                                    </li>
                                </template>
                            </ul>
                            <p x-show="!s.ai.report.issues.length" class="rounded-2xl bg-emerald-400/[0.07] px-4 py-3 text-sm text-emerald-200">No problems found.</p>
                            <p x-show="s.ai.report.good && s.ai.report.good.length" class="text-xs text-brand-100/55" x-text="'Works well: ' + (s.ai.report.good || []).join(' · ')"></p>
                            <p class="text-[11px] text-brand-100/35">The AI flags; people decide.</p>
                        </div>
                    </template>
                </section>

                {{-- ——— Details ——— --}}
                <section x-show="tab === 'details'" x-cloak x-transition.opacity.duration.150ms class="space-y-3">
                    <dl class="grid grid-cols-[110px_1fr] gap-x-3 gap-y-2 rounded-2xl bg-[#15303f] p-4 text-sm ring-1 ring-white/[0.07]">
                        <dt class="text-brand-100/50">Editor</dt><dd class="text-white">{{ $card->user?->name }}</dd>
                        <dt class="text-brand-100/50">Uploaded</dt><dd class="text-white">{{ $video->created_at->format('D j M, g:i A') }} by {{ $video->uploadedBy?->name ?? '—' }}</dd>
                        <dt class="text-brand-100/50">File</dt><dd class="truncate text-white">{{ $video->original_name }} · {{ number_format($video->size / 1048576, 1) }} MB</dd>
                        @if ($video->width)<dt class="text-brand-100/50">Size</dt><dd class="text-white">{{ $video->width }}×{{ $video->height }} {{ $vertical ? '(vertical)' : '' }}</dd>@endif
                        <dt class="text-brand-100/50">Decision</dt><dd class="text-white"><span x-text="s.status_label"></span><span x-show="s.reviewed_by" x-text="' · ' + s.reviewed_by + ', ' + s.reviewed_at"></span></dd>
                        <template x-if="s.review_note"><dt class="text-brand-100/50">Note</dt></template>
                        <template x-if="s.review_note"><dd class="text-white" x-text="s.review_note"></dd></template>
                    </dl>
                    @if ($card->contentItem?->caption)
                        <div class="rounded-2xl bg-[#15303f] p-4 ring-1 ring-white/[0.07]">
                            <p class="text-xs font-semibold uppercase tracking-wider text-brand-100/50">Caption</p>
                            <p class="mt-2 whitespace-pre-line text-[13px] text-brand-100/85">{{ $card->contentItem->caption }}</p>
                        </div>
                    @endif
                </section>

                {{-- ——— Sign-off: everyone on the list has to approve ——— --}}
                <div x-show="s.sign_off.needed > 0 || s.sign_off.extra.length" class="mt-4 rounded-2xl bg-[#15303f] p-4 ring-1 ring-white/[0.07]">
                    <div class="flex items-baseline justify-between">
                        <p class="text-sm font-semibold text-white">Approvals</p>
                        <span class="text-xs" :class="s.sign_off.complete ? 'text-emerald-300' : 'text-brand-100/60'" x-text="s.sign_off.complete ? 'All approved ✓' : s.sign_off.done + ' of ' + s.sign_off.needed"></span>
                    </div>
                    <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-white/10">
                        <div class="h-full rounded-full bg-emerald-400 transition-all duration-700" :style="`width:${s.sign_off.needed ? (s.sign_off.done / s.sign_off.needed) * 100 : (s.sign_off.complete ? 100 : 0)}%`"></div>
                    </div>
                    <ul class="mt-3 space-y-1.5">
                        <template x-for="a in s.sign_off.required" :key="'r' + a.id">
                            <li class="flex items-center gap-2.5 text-[13px]">
                                <span class="flex h-7 w-7 items-center justify-center rounded-full text-[11px] font-bold transition"
                                      :class="a.approved ? 'bg-emerald-400 text-brand-900' : 'bg-white/10 text-brand-100/60'" x-text="a.approved ? '✓' : initials(a.name)"></span>
                                <span class="flex-1 text-white" x-text="a.name"></span>
                                <span class="text-[11px]" :class="a.approved ? 'text-emerald-300/80' : 'text-brand-100/40'" x-text="a.approved ? (a.by ? 'by ' + a.by.split(' ')[0] + ' · ' : '') + a.at : 'waiting'"></span>
                            </li>
                        </template>
                        <template x-for="a in s.sign_off.extra" :key="'x' + a.id">
                            <li class="flex items-center gap-2.5 text-[13px] text-brand-100/70">
                                <span class="flex h-7 w-7 items-center justify-center rounded-full bg-sky-400/20 text-[11px] font-bold text-sky-200">✓</span>
                                <span class="flex-1" x-text="a.name + ' (also OK)'"></span>
                                <span class="text-[11px] text-brand-100/40" x-text="a.at"></span>
                            </li>
                        </template>
                    </ul>
                </div>

                {{-- ——— Verdict (desktop) ——— --}}
                <div x-show="s.can_review && s.status === 'pending'" class="mt-3 hidden gap-2 lg:grid lg:grid-cols-2">
                    <button type="button" @click="decide('changes')" class="{{ $btn }} h-12 bg-amber-400 text-sm font-bold text-brand-900 hover:bg-amber-300">
                        ↩ Send back<span x-show="open.length" x-text="' (' + open.length + ')'"></span>
                    </button>
                    <button type="button" x-show="!s.i_approved" @click="decide('approve')" class="{{ $btn }} h-12 bg-emerald-400 text-sm font-bold text-brand-900 hover:bg-emerald-300">✓ I approve</button>
                    <button type="button" x-show="s.i_approved" x-cloak @click="unapprove()" :disabled="!!busy.verdict" class="{{ $btn }} h-12 bg-emerald-400/15 text-sm font-bold text-emerald-200 ring-1 ring-emerald-400/40" title="Take your approval back">✓ You approved · Undo</button>
                </div>
            </div>
        </div>

        {{-- ——— The verdict sheet: read what will happen, then press and hold ——— --}}
        <template x-teleport="body">
            <div x-show="!!sheet" x-cloak class="fixed inset-0 z-[90] flex items-end justify-center sm:items-center sm:p-4" role="dialog" aria-modal="true"
                 @keydown.escape.window="if (!busy.verdict) sheet = null">
                <div class="absolute inset-0 bg-black/65" x-show="!!sheet" x-transition.opacity @click="if (!busy.verdict) sheet = null"></div>
                <div x-show="!!sheet" class="rv-sheet theme-dark relative w-full max-w-lg rounded-t-3xl bg-[#15303f] p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] text-white shadow-2xl ring-1 ring-white/10 sm:rounded-3xl">
                    <div class="mx-auto mb-4 h-1.5 w-10 rounded-full bg-white/15 sm:hidden"></div>
                    <template x-if="sheet === 'approve'">
                        <div>
                            <p class="text-3xl">✅</p>
                            <h3 class="mt-1 text-xl font-extrabold">Approve version {{ $video->version }}?</h3>
                            <p class="mt-1 text-sm text-brand-100/70" x-show="s.sign_off.needed && s.sign_off.done + 1 < s.sign_off.needed && !forAll"
                               x-text="'Your OK is recorded. It is approved when ' + s.sign_off.required.filter((a) => !a.approved && a.id !== s.me.id).map((a) => a.name.split(' ')[0]).join(' and ') + ' approve too — they are told now.'"></p>
                            <p class="mt-1 text-sm text-brand-100/70" x-show="!s.sign_off.needed || s.sign_off.done + 1 >= s.sign_off.needed || forAll">
                                This completes the approval. {{ $card->user?->name ? Str::before($card->user->name, ' ') : 'The editor' }} is told and can make it Video ready.
                            </p>
                            <p x-show="s.sign_off.needed && !s.sign_off.required.some((a) => a.id === s.me.id) && !forAll" class="mt-2 text-xs text-brand-100/50">You are not on the approvers list, so your OK shows as "also OK".</p>
                            {{-- One approver can sign off for the rest (when they are away). --}}
                            <label x-show="s.can_approve_all && s.sign_off.required.some((a) => !a.approved && a.id !== s.me.id)" class="mt-3 flex cursor-pointer items-start gap-3 rounded-xl bg-emerald-400/10 px-3 py-2.5 ring-1 ring-emerald-400/25">
                                <input type="checkbox" x-model="forAll" class="mt-0.5 h-5 w-5 rounded border-white/30 bg-transparent text-emerald-400 focus:ring-emerald-400">
                                <span class="text-sm text-white">Approve for everyone
                                    <span class="block text-xs text-brand-100/60" x-text="'Gives ' + s.sign_off.required.filter((a) => !a.approved && a.id !== s.me.id).map((a) => a.name.split(' ')[0]).join(' and ') + '\'s OK too, so it is approved now. They are told.'"></span></span>
                            </label>
                            <p x-show="open.length" class="mt-3 rounded-xl bg-amber-400/10 px-3 py-2 text-sm text-amber-200" x-text="open.length + (open.length === 1 ? ' comment is' : ' comments are') + ' still open. They stay on the video but are not sent as changes.'"></p>
                        </div>
                    </template>
                    <template x-if="sheet === 'changes'">
                        <div>
                            <p class="text-3xl">↩️</p>
                            <h3 class="mt-1 text-xl font-extrabold">Send back for changes?</h3>
                            <p class="mt-1 text-sm text-brand-100/70" x-text="open.length ? 'Each open comment becomes a correction on the editor\'s card:' : 'There are no open comments. Write what to change in the note.'"></p>
                            <ul x-show="open.length" class="mt-2 max-h-40 space-y-1 overflow-y-auto rounded-xl bg-[#0f2230] p-2 text-[13px]">
                                <template x-for="c in open" :key="'s' + c.id">
                                    <li class="flex gap-2"><span class="shrink-0 font-mono text-amber-200" x-text="c.stamp || '—'"></span><span class="truncate text-white/85" x-text="c.body"></span><span x-show="c.likes" class="shrink-0 text-sky-200" x-text="'+' + c.likes"></span></li>
                                </template>
                            </ul>
                        </div>
                    </template>

                    <textarea x-model="note" rows="2" maxlength="1000" placeholder="Note for the editor (optional)"
                              class="mt-4 w-full resize-none rounded-xl border-0 bg-[#0f2230] p-3 text-sm text-white placeholder:text-brand-100/35 focus:ring-1 focus:ring-amber-400"></textarea>

                    {{-- Press and hold: a stray tap does nothing --}}
                    <button type="button" :disabled="!!busy.verdict"
                            @pointerdown.prevent="holdStart()" @pointerup="holdEnd()" @pointerleave="holdEnd()" @pointercancel="holdEnd()" @contextmenu.prevent
                            @keydown.enter.prevent="holdStart()" @keyup.enter="holdEnd()" @keydown.space.prevent="holdStart()" @keyup.space="holdEnd()"
                            class="relative mt-4 h-14 w-full select-none overflow-hidden rounded-2xl text-base font-extrabold text-brand-900 disabled:opacity-60"
                            :class="sheet === 'approve' ? 'bg-emerald-400/40' : 'bg-amber-400/40'" style="touch-action: none">
                        <span class="absolute inset-y-0 left-0" :class="sheet === 'approve' ? 'bg-emerald-400' : 'bg-amber-400'" :style="`width:${hold * 100}%`"></span>
                        <span class="relative" x-text="busy.verdict ? 'Saving…' : (hold > 0 ? 'Keep holding…' : (sheet === 'approve' ? 'Press and hold to approve' : 'Press and hold to send back'))"></span>
                    </button>
                    <button type="button" @click="sheet = null" :disabled="!!busy.verdict" class="mt-2 h-11 w-full rounded-xl text-sm text-brand-100/60 hover:text-white">Cancel</button>
                </div>
            </div>
        </template>

        {{-- ——— Toasts ——— --}}
        <template x-teleport="body">
            <div class="pointer-events-none fixed inset-x-0 bottom-40 z-[95] flex flex-col items-center gap-2 px-4 lg:bottom-6 lg:items-end lg:pr-6">
                <template x-for="t in toasts" :key="t.id">
                    <div class="rv-toast pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-2xl px-4 py-3 shadow-2xl ring-1"
                         :class="t.bad ? 'bg-red-500 text-white ring-red-300/30' : 'bg-white text-brand-900 ring-black/5'">
                        <button type="button" class="min-w-0 flex-1 text-left" @click="t.onClick && t.onClick(); closeToast(t)">
                            <p class="text-sm font-bold" x-text="t.title"></p>
                            <p x-show="t.body" class="mt-0.5 line-clamp-2 text-xs opacity-75" x-text="t.body"></p>
                        </button>
                        <button type="button" x-show="!!t.undo" @click="t.undo(); closeToast(t)" class="shrink-0 rounded-lg bg-brand-900 px-3 py-1.5 text-xs font-bold text-white">Undo</button>
                    </div>
                </template>
            </div>
        </template>
    </div>
</x-app-layout>
