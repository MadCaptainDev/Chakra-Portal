@php
    $tones = [
        'writing' => ['dot' => 'bg-white/40', 'ring' => 'ring-white/20'],
        'waiting' => ['dot' => 'bg-amber-400', 'ring' => 'ring-amber-400/50'],
        'changes' => ['dot' => 'bg-red-400', 'ring' => 'ring-red-400/50'],
        'approved' => ['dot' => 'bg-emerald-400', 'ring' => 'ring-emerald-400/50'],
        'client' => ['dot' => 'bg-sky-400', 'ring' => 'ring-sky-400/50'],
        'done' => ['dot' => 'bg-emerald-300/60', 'ring' => 'ring-emerald-300/30'],
    ];
    $columnData = $columns->map(fn ($c) => ['key' => $c['key'], 'label' => $c['label'], 'cards' => $c['cards']->all()])->all();
@endphp

<x-app-layout title="Script approvals">
    <x-slot name="header">
        <x-page-header title="Script approvals"
                       subtitle="Drag a card to decide. Open it to read full screen, highlight words and approve or reject." />
    </x-slot>

    @include('scripts._tabs')

    <div x-data="approvalBoard({{ Illuminate\Support\Js::from(['columns' => $columnData, 'moveUrl' => route('scripts.approvals.move', 0)]) }})" class="space-y-4">

        <div class="flex flex-wrap items-center gap-3">
            <form method="GET" class="flex items-center gap-2">
                <x-select name="client" onchange="this.form.submit()" class="min-w-[200px]">
                    <option value="">All clients</option>
                    @foreach ($clients as $c)
                        <option value="{{ $c->id }}" @selected($clientId === $c->id)>{{ $c->name }}</option>
                    @endforeach
                </x-select>
            </form>
            <p class="text-sm text-brand-100/60">
                <span class="font-semibold text-amber-300" x-text="count('waiting')"></span> waiting for approval
            </p>
            <template x-if="firstWaiting">
                <a :href="firstWaiting.review" class="ml-auto inline-flex h-10 items-center gap-2 rounded-lg bg-amber-400 px-4 text-sm font-bold text-brand-900 hover:bg-amber-300">
                    Start reviewing <span aria-hidden="true">→</span>
                </a>
            </template>
        </div>

        <p x-show="toast" x-cloak x-text="toast" class="rounded-lg bg-white/10 px-4 py-2.5 text-sm" role="status"></p>

        <div class="-mx-4 overflow-x-auto pb-4 sm:mx-0">
            <div class="flex gap-3 px-4 sm:px-0" style="min-width: max(100%, 1500px)">
                @foreach ($columns as $column)
                    <section class="flex w-[250px] shrink-0 flex-col xl:flex-1"
                             @dragover.prevent="over = '{{ $column['key'] }}'"
                             @dragleave="over === '{{ $column['key'] }}' && (over = null)"
                             @drop.prevent="drop('{{ $column['key'] }}')">
                        <div class="mb-2 flex items-center gap-2 px-1">
                            <span class="h-2 w-2 rounded-full {{ $tones[$column['key']]['dot'] }}"></span>
                            <h2 class="truncate text-sm font-semibold">{{ $column['label'] }}</h2>
                            <span class="ml-auto rounded-full bg-white/10 px-2 text-[11px] font-semibold text-brand-100/70" x-text="count('{{ $column['key'] }}')"></span>
                        </div>
                        <div class="min-h-[60vh] flex-1 space-y-2 rounded-xl bg-white/5 p-2 ring-1 transition"
                             :class="over === '{{ $column['key'] }}' ? 'ring-2 {{ $tones[$column['key']]['ring'] }} bg-white/10' : 'ring-white/10'">
                            <template x-for="card in cards('{{ $column['key'] }}')" :key="card.id">
                                <article draggable="true"
                                         @dragstart="dragging = card.id; $event.dataTransfer.setData('text/plain', card.id)"
                                         @dragend="dragging = null; over = null"
                                         class="group cursor-grab rounded-lg bg-brand-900/70 p-3 shadow-sm ring-1 ring-white/10 transition hover:ring-white/25 active:cursor-grabbing"
                                         :class="[dragging === card.id ? 'opacity-40' : '', busy === card.id ? 'animate-pulse' : '']">
                                    <div class="flex items-start gap-2">
                                        <template x-if="card.logo">
                                            <img :src="card.logo" alt="" class="h-7 w-7 shrink-0 rounded-md bg-white object-contain p-0.5">
                                        </template>
                                        <div class="min-w-0 flex-1">
                                            <p class="truncate text-[11px] font-semibold uppercase tracking-wider text-brand-300" x-text="card.client || 'No client'"></p>
                                            <a :href="card.review" class="line-clamp-2 text-sm font-semibold leading-snug text-white hover:underline" x-text="card.title"></a>
                                        </div>
                                    </div>
                                    <div class="mt-2.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-[11px] text-brand-100/60">
                                        <span class="inline-flex items-center gap-1" x-show="card.writer">
                                            <span class="flex h-4 w-4 items-center justify-center rounded-full bg-brand-400/30 text-[9px] font-bold text-white" x-text="(card.writer || '?').charAt(0)"></span>
                                            <span x-text="(card.writer || '').split(' ')[0]"></span>
                                        </span>
                                        <span x-text="card.sections + ' sec'"></span>
                                        <span x-show="card.highlights > 0" class="rounded bg-amber-400/15 px-1.5 font-semibold text-amber-300" x-text="card.highlights + ' to fix'"></span>
                                        <span x-show="card.due" :class="card.overdue ? 'font-semibold text-red-300' : ''" x-text="'Due ' + card.due"></span>
                                        <span x-show="card.submitted" class="w-full text-brand-100/40" x-text="'Sent ' + card.submitted"></span>
                                    </div>
                                    <div class="mt-2.5 flex items-center gap-1.5">
                                        <a :href="card.review" class="flex-1 rounded-md bg-white/10 py-1.5 text-center text-xs font-semibold hover:bg-white/15">Review</a>
                                        {{-- Touch and keyboard: drag does not exist there. --}}
                                        <select @change="move(card, $event.target.value); $event.target.value = ''" aria-label="Move card"
                                                class="h-7 w-24 rounded-md border-0 bg-white/10 py-0 pl-2 pr-6 text-xs text-white focus:ring-1 focus:ring-amber-400">
                                            <option value="">Move…</option>
                                            <template x-for="c in columns.filter(c => c.key !== where(card.id) && c.key !== 'done')" :key="c.key">
                                                <option :value="c.key" x-text="c.label"></option>
                                            </template>
                                        </select>
                                    </div>
                                </article>
                            </template>
                            <p x-show="count('{{ $column['key'] }}') === 0" class="px-2 py-8 text-center text-xs text-brand-100/40">
                                {{ $column['key'] === 'waiting' ? 'Nothing waiting. Nice.' : 'Empty' }}
                            </p>
                        </div>
                    </section>
                @endforeach
            </div>
        </div>

        {{-- Reason for sending back --}}
        <div x-show="rejecting" x-cloak class="fixed inset-0 z-[70] flex items-end justify-center bg-black/50 sm:items-center sm:p-4" @click.self="rejecting = null">
            <div class="w-full max-w-md rounded-t-2xl bg-brand-800 p-5 ring-1 ring-white/10 sm:rounded-2xl">
                <h2 class="text-lg font-bold">Send back to the writer</h2>
                <p class="mt-1 truncate text-sm text-brand-100/60" x-text="rejecting?.title"></p>
                <textarea x-ref="reason" x-model="reason" rows="4" maxlength="2000" placeholder="What needs to change?"
                          class="mt-4 w-full rounded-lg border-white/15 bg-white/5 text-sm text-white focus:border-red-400 focus:ring-red-400"></textarea>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" @click="rejecting = null" class="h-11 rounded-lg px-4 text-sm font-semibold text-brand-100/70">Cancel</button>
                    <button type="button" @click="confirmReject()" :disabled="!reason.trim()"
                            class="h-11 rounded-lg bg-red-500 px-5 text-sm font-bold text-white disabled:opacity-50">Reject</button>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        function approvalBoard({ columns, moveUrl }) {
            return {
                columns,
                dragging: null,
                over: null,
                busy: null,
                rejecting: null,
                reason: '',
                toast: '',
                cards(key) { return this.columns.find(c => c.key === key).cards; },
                count(key) { return this.cards(key).length; },
                where(id) { return this.columns.find(c => c.cards.some(x => x.id === id))?.key; },
                get firstWaiting() { return this.cards('waiting')[0] || null; },
                say(text) { this.toast = text; clearTimeout(this._t); this._t = setTimeout(() => this.toast = '', 5000); },

                drop(to) {
                    this.over = null;
                    const card = this.columns.flatMap(c => c.cards).find(c => c.id === this.dragging);
                    this.dragging = null;
                    if (card) this.move(card, to);
                },
                move(card, to) {
                    if (!to || this.where(card.id) === to) return;
                    if (to === 'done') { this.say('Only the client can give the final approval.'); return; }
                    if (to === 'changes') { this.rejecting = card; this.reason = ''; this.$nextTick(() => this.$refs.reason?.focus()); return; }
                    this.send(card, to, null);
                },
                confirmReject() {
                    const card = this.rejecting;
                    this.rejecting = null;
                    this.send(card, 'changes', this.reason);
                },
                async send(card, to, note) {
                    const from = this.where(card.id);
                    this.place(card, to);
                    this.busy = card.id;
                    try {
                        const res = await fetch(moveUrl.replace(/0\/move$/, card.id + '/move'), {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                            body: JSON.stringify({ to, note }),
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok) throw new Error(data.message || 'That move did not work.');
                        Object.assign(card, data.card);
                        this.say({ approved: 'Approved: ', changes: 'Sent back: ', client: 'Sent to client: ', waiting: 'Back for approval: ', writing: 'Back to writing: ' }[to] + card.title);
                    } catch (e) {
                        this.place(card, from);
                        this.say(e.message);
                    } finally {
                        this.busy = null;
                    }
                },
                place(card, to) {
                    this.columns.forEach(c => { c.cards = c.cards.filter(x => x.id !== card.id); });
                    this.cards(to).unshift(card);
                },
            };
        }
    </script>
    @endpush
</x-app-layout>
