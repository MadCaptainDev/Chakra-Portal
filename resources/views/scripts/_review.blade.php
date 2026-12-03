@php
    /*
     * Full-screen script review, shared by the studio (scripts.review), the
     * client portal and the client's no-login link.
     *
     * Select any words to highlight them with a note; highlights are anchored
     * by the quoted text, so they land on the right words even after edits
     * elsewhere. Approve / Reject (Request changes, for the client) sit in a
     * bar that never scrolls away.
     *
     * Section bodies are rendered once by Blade and marked up by JS -- never
     * re-rendered by Alpine, so a highlight's <mark> is not wiped out.
     *
     * $mode        'studio' | 'client'
     * $showNotes   writer's per-section notes (studio only)
     * $backUrl, $highlightUrl, $approveUrl, $rejectUrl, $commentUrl?, $nextId?, $canSend?
     */
    $isStudio = $mode === 'studio';
    $commentUrl = $commentUrl ?? null;
    $nextId = $nextId ?? null;
    $canSend = $canSend ?? false;
    $highlightData = $script->highlights->map->toPayload()->values();
    $words = str_word_count(strip_tags($script->sections->pluck('body')->implode(' ')));
@endphp

<script>
    function scriptReview(config) {
        const MARK = 'review-mark';
        return {
            highlights: config.highlights,
            panel: window.innerWidth >= 1024,
            tab: 'highlights',
            size: Number(localStorage.getItem('review-size') || 19),
            picked: null,      // { sectionId, quote, top, left }
            composing: null,   // { sectionId, quote }
            note: '',
            saving: false,
            deciding: null,    // 'reject' | null
            rejectNote: '',
            error: '',
            focusId: null,

            init() {
                this.highlights.filter(h => !h.resolved).forEach(h => this.mark(h));
                let t;
                document.addEventListener('selectionchange', () => {
                    clearTimeout(t);
                    t = setTimeout(() => this.readSelection(), 180);
                });
                this.$refs.page.addEventListener('scroll', () => { this.picked = null; }, { passive: true });
            },

            get open() { return this.highlights.filter(h => !h.resolved); },

            bigger() { this.size = Math.min(30, this.size + 1); localStorage.setItem('review-size', this.size); },
            smaller() { this.size = Math.max(14, this.size - 1); localStorage.setItem('review-size', this.size); },

            readSelection() {
                if (this.composing) return;
                const sel = window.getSelection();
                if (!sel || sel.isCollapsed || !sel.rangeCount) { this.picked = null; return; }
                const body = (n) => (n?.nodeType === 3 ? n.parentElement : n)?.closest('[data-section-body]');
                const a = body(sel.anchorNode), b = body(sel.focusNode);
                const quote = sel.toString().replace(/\s+/g, ' ').trim();
                if (!a || a !== b || quote.length < 2) { this.picked = null; return; }
                const rect = sel.getRangeAt(0).getBoundingClientRect();
                this.picked = {
                    sectionId: Number(a.dataset.sectionBody),
                    quote: quote.slice(0, 500),
                    top: Math.min(window.innerHeight - 70, rect.bottom + 10),
                    left: Math.max(12, Math.min(window.innerWidth - 180, rect.left + rect.width / 2 - 80)),
                };
            },

            startHighlight() {
                this.composing = { sectionId: this.picked.sectionId, quote: this.picked.quote };
                this.picked = null;
                this.note = '';
                this.error = '';
                this.$nextTick(() => this.$refs.note?.focus());
            },
            cancelHighlight() { this.composing = null; window.getSelection()?.removeAllRanges(); },

            async saveHighlight() {
                if (!this.composing || this.saving) return;
                this.saving = true;
                this.error = '';
                try {
                    const res = await fetch(config.urls.highlight, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                        },
                        body: JSON.stringify({ section_id: this.composing.sectionId, quote: this.composing.quote, note: this.note }),
                    });
                    if (!res.ok) throw new Error();
                    const h = await res.json();
                    this.highlights.push(h);
                    window.getSelection()?.removeAllRanges();
                    this.mark(h);
                    this.composing = null;
                    this.tab = 'highlights';
                } catch (e) {
                    this.error = 'Could not save the highlight. Check the connection and try again.';
                } finally {
                    this.saving = false;
                }
            },

            // Wrap the quoted words in <mark>, ignoring whitespace differences
            // (a selection across paragraphs reads back with line breaks).
            mark(h) {
                const root = this.$root.querySelector('[data-section-body="' + h.section_id + '"]');
                const target = (h.quote || '').replace(/\s+/g, '');
                if (!root || !target) return;
                const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
                const map = [];
                let flat = '', n;
                while ((n = walker.nextNode())) {
                    const t = n.nodeValue;
                    for (let i = 0; i < t.length; i++) if (!/\s/.test(t[i])) { flat += t[i]; map.push([n, i]); }
                }
                const at = flat.indexOf(target);
                if (at < 0) return;
                const spans = new Map();
                for (let k = at; k < at + target.length; k++) {
                    const [node, i] = map[k];
                    const s = spans.get(node);
                    s ? (s[1] = i) : spans.set(node, [i, i]);
                }
                spans.forEach(([a, b], node) => {
                    const range = document.createRange();
                    range.setStart(node, a);
                    range.setEnd(node, b + 1);
                    const m = document.createElement('mark');
                    m.className = MARK + (h.source === 'client' ? ' is-client' : '');
                    m.dataset.h = h.id;
                    m.addEventListener('click', () => this.show(h.id, false));
                    try { range.surroundContents(m); } catch (e) {}
                });
            },

            show(id, scroll = true) {
                this.focusId = id;
                this.panel = true;
                this.tab = 'highlights';
                if (scroll) this.$root.querySelector('mark[data-h="' + id + '"]')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                this.$nextTick(() => this.$root.querySelector('[data-card="' + id + '"]')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }));
                setTimeout(() => { if (this.focusId === id) this.focusId = null; }, 2500);
            },

            startReject() {
                if (!this.rejectNote) {
                    this.rejectNote = this.open
                        .map(h => '• “' + h.quote.slice(0, 80) + (h.quote.length > 80 ? '…' : '') + '”' + (h.note ? ' — ' + h.note : ''))
                        .join('\n');
                }
                this.deciding = 'reject';
                this.$nextTick(() => this.$refs.rejectNote?.focus());
            },
        };
    }
</script>

<div x-data="scriptReview({{ Illuminate\Support\Js::from([
        'highlights' => $highlightData,
        'urls' => ['highlight' => $highlightUrl],
    ]) }})"
     @keydown.escape.window="composing ? cancelHighlight() : (deciding = null)"
     class="fixed inset-0 z-[60] flex flex-col bg-brand-900 text-white"
     :style="'--review-size:' + size + 'px'">

    {{-- Top bar --}}
    <header class="flex items-center gap-3 border-b border-white/10 bg-brand-900/95 px-3 py-2.5 backdrop-blur sm:px-5">
        <a href="{{ $backUrl }}" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg text-white/60 hover:bg-white/10 hover:text-white" aria-label="Close review">
            <span class="text-lg leading-none" aria-hidden="true">✕</span>
        </a>
        @if ($script->client?->logoUrl())
            <img src="{{ $script->client->logoUrl() }}" alt="" class="hidden h-9 w-9 shrink-0 rounded-lg bg-white object-contain p-0.5 sm:block">
        @endif
        <div class="min-w-0 flex-1">
            <p class="truncate text-[11px] font-semibold uppercase tracking-[0.16em] text-brand-300">
                {{ $script->client?->name ?? 'Script' }}
                @if ($isStudio && $script->writer) <span class="text-brand-100/40">· by {{ $script->writer->name }}</span> @endif
            </p>
            <h1 class="truncate text-base font-bold sm:text-lg">{{ $script->title }}</h1>
        </div>
        <span class="hidden shrink-0 text-xs text-brand-100/50 md:inline">{{ $words }} words · ~{{ max(1, (int) round($words / 2.5)) }}s read</span>
        <div class="flex shrink-0 items-center gap-1">
            <button type="button" @click="smaller()" class="h-9 w-9 rounded-lg bg-white/5 text-xs font-bold hover:bg-white/10" aria-label="Smaller text">A−</button>
            <button type="button" @click="bigger()" class="h-9 w-9 rounded-lg bg-white/5 text-sm font-bold hover:bg-white/10" aria-label="Bigger text">A+</button>
            <button type="button" @click="panel = !panel"
                    class="ml-1 flex h-9 items-center gap-1.5 rounded-lg px-3 text-sm font-semibold transition"
                    :class="panel ? 'bg-amber-400 text-brand-900' : 'bg-white/10 text-white hover:bg-white/15'">
                <span class="h-2 w-2 rounded-full" :class="panel ? 'bg-brand-900' : 'bg-amber-400'"></span>
                <span x-text="open.length"></span><span class="hidden sm:inline">&nbsp;highlights</span>
            </button>
        </div>
    </header>

    <div class="flex min-h-0 flex-1">
        {{-- The words --}}
        <main x-ref="page" class="min-w-0 flex-1 overflow-y-auto">
            <div class="mx-auto max-w-2xl px-5 pb-40 pt-8 sm:px-8">
                <p class="mb-8 rounded-xl bg-white/5 px-4 py-3 text-sm text-brand-100/70 ring-1 ring-white/10">
                    <span class="font-semibold text-amber-300">Tip:</span>
                    select any words to highlight them and say what should change.
                </p>

                @forelse ($script->sections as $section)
                    <section class="mb-10">
                        <div class="mb-3 flex items-center gap-3">
                            <h2 class="text-xs font-bold uppercase tracking-[0.2em] text-brand-300">{{ $section->heading }}</h2>
                            <span class="h-px flex-1 bg-white/10"></span>
                        </div>
                        @if ($showNotes && filled($section->note))
                            <p class="mb-3 flex gap-2 rounded-lg bg-amber-400/10 px-3 py-2 text-xs leading-relaxed text-amber-200/90 ring-1 ring-amber-400/20">
                                <span class="shrink-0 font-semibold uppercase tracking-wider text-amber-300">Note</span>
                                <span class="whitespace-pre-line">{{ $section->note }}</span>
                            </p>
                        @endif
                        {{-- Sanitised on every write (ScriptSection::setBodyAttribute / Html::sanitise). --}}
                        <div data-section-body="{{ $section->id }}" class="review-body text-white/95">
                            @if ($section->isEmpty())
                                <p class="italic text-brand-100/40">Nothing written in this section.</p>
                            @else
                                {!! $section->body !!}
                            @endif
                        </div>
                    </section>
                @empty
                    <p class="text-brand-100/50">Nothing written yet.</p>
                @endforelse
            </div>
        </main>

        {{-- Highlights & comments --}}
        <aside x-show="panel" x-cloak
               x-transition:enter="transition ease-out duration-200" x-transition:enter-start="translate-x-full lg:translate-x-0 lg:opacity-0" x-transition:enter-end="translate-x-0"
               class="fixed inset-x-0 bottom-[72px] top-[57px] z-10 flex flex-col border-l border-white/10 bg-brand-900 lg:static lg:w-[380px] lg:shrink-0">
            <div class="flex border-b border-white/10 px-3 pt-2">
                <button type="button" @click="tab = 'highlights'" class="flex-1 border-b-2 px-3 pb-2 text-sm font-semibold"
                        :class="tab === 'highlights' ? 'border-amber-400 text-white' : 'border-transparent text-brand-100/50'">
                    Highlights <span class="text-brand-100/50" x-text="'(' + open.length + ')'"></span>
                </button>
                <button type="button" @click="tab = 'comments'" class="flex-1 border-b-2 px-3 pb-2 text-sm font-semibold"
                        :class="tab === 'comments' ? 'border-amber-400 text-white' : 'border-transparent text-brand-100/50'">
                    Comments ({{ $script->comments->count() }})
                </button>
                <button type="button" @click="panel = false" class="mb-2 ml-1 h-8 w-8 rounded-md text-white/50 hover:bg-white/10 lg:hidden" aria-label="Hide panel">✕</button>
            </div>

            <div class="flex-1 space-y-3 overflow-y-auto p-3" x-show="tab === 'highlights'">
                <template x-if="highlights.length === 0">
                    <div class="px-4 py-10 text-center">
                        <p class="text-sm font-semibold text-white">No highlights yet</p>
                        <p class="mt-1 text-sm text-brand-100/50">Select words in the script to mark them.</p>
                    </div>
                </template>
                <template x-for="h in highlights" :key="h.id">
                    <button type="button" :data-card="h.id" @click="show(h.id)"
                            class="block w-full rounded-xl p-3 text-left ring-1 transition"
                            :class="[h.resolved ? 'opacity-50 ring-white/5 bg-white/[0.03]' : 'bg-white/5 ring-white/10 hover:ring-amber-400/40', focusId === h.id ? '!ring-2 !ring-amber-400' : '']">
                        <p class="border-l-2 pl-2.5 text-sm italic leading-snug text-white/90"
                           :class="h.source === 'client' ? 'border-sky-400' : 'border-amber-400'" x-text="'“' + h.quote + '”'"></p>
                        <p class="mt-2 whitespace-pre-line text-sm text-white" x-show="h.note" x-text="h.note"></p>
                        <p class="mt-2 flex items-center gap-1.5 text-[11px] text-brand-100/50">
                            <span class="rounded px-1.5 py-0.5 font-semibold uppercase tracking-wider"
                                  :class="h.source === 'client' ? 'bg-sky-400/15 text-sky-300' : 'bg-amber-400/15 text-amber-300'"
                                  x-text="h.source === 'client' ? 'Client' : 'Studio'"></span>
                            <span x-text="h.author"></span> · <span x-text="h.at"></span>
                            <span x-show="h.resolved" class="ml-auto font-semibold text-emerald-300">Fixed</span>
                        </p>
                    </button>
                </template>
            </div>

            <div class="flex-1 overflow-y-auto p-3" x-show="tab === 'comments'" x-cloak>
                <div class="space-y-3">
                    @forelse ($script->comments as $comment)
                        <div class="rounded-xl bg-white/5 p-3 ring-1 ring-white/10">
                            <p class="text-[11px] text-brand-100/50"><span class="font-semibold text-white">{{ $comment->user?->name ?? 'Someone' }}</span> · {{ $comment->created_at->diffForHumans() }}</p>
                            <p class="mt-1 whitespace-pre-wrap text-sm text-brand-100/90">{{ $comment->body }}</p>
                        </div>
                    @empty
                        <p class="py-8 text-center text-sm text-brand-100/50">No comments yet.</p>
                    @endforelse
                </div>
                @if ($commentUrl)
                    <form method="POST" action="{{ $commentUrl }}" class="mt-4 border-t border-white/10 pt-4">
                        @csrf
                        <textarea name="body" rows="3" required maxlength="2000" placeholder="A general note — questions, anything."
                                  class="w-full rounded-lg border-white/15 bg-white/5 text-sm text-white placeholder:text-brand-100/30 focus:border-amber-400 focus:ring-amber-400"></textarea>
                        <button type="submit" class="mt-2 rounded-lg bg-white/10 px-4 py-2 text-sm font-semibold hover:bg-white/15">Comment</button>
                    </form>
                @endif
            </div>
        </aside>
    </div>

    {{-- Decision bar --}}
    <footer class="relative z-20 border-t border-white/10 bg-brand-900/95 px-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] pt-3 backdrop-blur sm:px-5">
        <div class="mx-auto flex max-w-5xl items-center gap-2">
            <p class="hidden min-w-0 flex-1 truncate text-sm text-brand-100/60 sm:block">
                <span x-show="open.length === 0">Nothing highlighted — looks good?</span>
                <span x-show="open.length > 0" x-cloak><span class="font-semibold text-amber-300" x-text="open.length"></span> to fix</span>
            </p>
            <button type="button" @click="startReject()"
                    class="h-12 flex-1 rounded-xl bg-red-500/15 px-5 text-sm font-bold text-red-200 ring-1 ring-red-400/30 transition hover:bg-red-500/25 sm:flex-none">
                {{ $isStudio ? 'Reject' : 'Request changes' }}
            </button>
            <form method="POST" action="{{ $approveUrl }}" class="flex flex-1 gap-2 sm:flex-none">
                @csrf
                @if ($isStudio)
                    <input type="hidden" name="decision" value="approve">
                    @if ($nextId) <input type="hidden" name="next" value="{{ $nextId }}"> @endif
                    @if ($canSend)
                        <button type="submit" name="decision" value="approve_send"
                                class="hidden h-12 rounded-xl bg-white/10 px-4 text-sm font-bold text-white transition hover:bg-white/15 md:block">
                            Approve &amp; send to client
                        </button>
                    @endif
                @endif
                <button type="submit" class="h-12 flex-1 rounded-xl bg-emerald-500 px-6 text-sm font-bold text-white shadow-lg shadow-emerald-500/20 transition hover:bg-emerald-400 active:scale-[0.98] sm:flex-none">
                    Approve
                </button>
            </form>
        </div>
        @if ($isStudio && $nextId)
            <p class="mx-auto mt-1.5 max-w-5xl text-right text-[11px] text-brand-100/40">After deciding, the next script waiting opens.</p>
        @endif
    </footer>

    {{-- Floating "Highlight" button at the selection --}}
    <button type="button" x-show="picked" x-cloak @mousedown.prevent @click="startHighlight()"
            :style="picked && ('top:' + picked.top + 'px;left:' + picked.left + 'px')"
            class="fixed z-[70] flex items-center gap-2 rounded-full bg-amber-400 px-4 py-2.5 text-sm font-bold text-brand-900 shadow-xl shadow-black/40">
        <span class="h-3 w-3 rounded-sm bg-brand-900/80"></span> Highlight
    </button>

    {{-- Highlight composer --}}
    <div x-show="composing" x-cloak class="fixed inset-0 z-[75] flex items-end justify-center bg-black/50 p-0 sm:items-center sm:p-4" @click.self="cancelHighlight()">
        <div class="w-full max-w-md rounded-t-2xl bg-brand-800 p-5 shadow-2xl ring-1 ring-white/10 sm:rounded-2xl">
            <p class="text-xs font-semibold uppercase tracking-wider text-amber-300">Highlight</p>
            <p class="mt-2 max-h-28 overflow-y-auto border-l-2 border-amber-400 pl-3 text-sm italic text-white/90" x-text="composing && ('“' + composing.quote + '”')"></p>
            <textarea x-ref="note" x-model="note" rows="3" maxlength="1000"
                      @keydown.meta.enter="saveHighlight()" @keydown.ctrl.enter="saveHighlight()"
                      placeholder="What should change here? (optional)"
                      class="mt-4 w-full rounded-lg border-white/15 bg-white/5 text-sm text-white placeholder:text-brand-100/30 focus:border-amber-400 focus:ring-amber-400"></textarea>
            <p class="mt-2 text-sm text-red-300" x-show="error" x-text="error"></p>
            <div class="mt-4 flex justify-end gap-2">
                <button type="button" @click="cancelHighlight()" class="h-11 rounded-lg px-4 text-sm font-semibold text-brand-100/70 hover:text-white">Cancel</button>
                <button type="button" @click="saveHighlight()" :disabled="saving"
                        class="h-11 rounded-lg bg-amber-400 px-5 text-sm font-bold text-brand-900 disabled:opacity-60" x-text="saving ? 'Saving…' : 'Save highlight'"></button>
            </div>
        </div>
    </div>

    {{-- Reject / Request changes --}}
    <div x-show="deciding === 'reject'" x-cloak class="fixed inset-0 z-[75] flex items-end justify-center bg-black/50 sm:items-center sm:p-4" @click.self="deciding = null">
        <form method="POST" action="{{ $rejectUrl }}" class="w-full max-w-lg rounded-t-2xl bg-brand-800 p-5 shadow-2xl ring-1 ring-white/10 sm:rounded-2xl">
            @csrf
            @if ($isStudio)
                <input type="hidden" name="decision" value="reject">
                @if ($nextId) <input type="hidden" name="next" value="{{ $nextId }}"> @endif
            @endif
            <h2 class="text-lg font-bold">{{ $isStudio ? 'Send back to the writer' : 'What needs to change?' }}</h2>
            <p class="mt-1 text-sm text-brand-100/60">Your highlights stay on the script. Add anything they don't cover.</p>
            <textarea x-ref="rejectNote" x-model="rejectNote" name="note" rows="6" required maxlength="2000"
                      class="mt-4 w-full rounded-lg border-white/15 bg-white/5 text-sm text-white focus:border-red-400 focus:ring-red-400"></textarea>
            <div class="mt-4 flex justify-end gap-2">
                <button type="button" @click="deciding = null" class="h-11 rounded-lg px-4 text-sm font-semibold text-brand-100/70 hover:text-white">Cancel</button>
                <button type="submit" class="h-11 rounded-lg bg-red-500 px-5 text-sm font-bold text-white hover:bg-red-400">
                    {{ $isStudio ? 'Reject' : 'Send back for changes' }}
                </button>
            </div>
        </form>
    </div>
</div>

<style>
    [x-cloak] { display: none !important; }
    .review-body { font-size: var(--review-size, 19px); line-height: 1.75; }
    .review-body p { margin: 0 0 1em; }
    .review-body ul { list-style: disc; padding-left: 1.4rem; margin: .4rem 0 1em; }
    .review-body ol { list-style: decimal; padding-left: 1.4rem; margin: .4rem 0 1em; }
    .review-body a { color: #8ACCE0; text-decoration: underline; }
    .review-body ::selection { background: rgba(251, 191, 36, .35); }
    mark.review-mark { background: rgba(251, 191, 36, .28); color: inherit; border-bottom: 2px solid rgb(251, 191, 36); border-radius: 2px; cursor: pointer; padding: 0 1px; }
    mark.review-mark.is-client { background: rgba(56, 189, 248, .22); border-bottom-color: rgb(56, 189, 248); }
</style>
