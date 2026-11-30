{{--
    Mandatory setup for a digital-marketing client (App\Support\ClientSetup):
    Google Business Profile, Meta ad account, social accounts, brand and
    paperwork. Items marked "Automatic" turn done by themselves.
--}}
@php
    use App\Models\ClientSetupCheck;
    use App\Support\ClientSetup;
    $setupRows = ClientSetup::for($client);
    $setupProgress = ClientSetup::progress($setupRows);
    $setupPct = $setupProgress['total'] ? round($setupProgress['done'] / $setupProgress['total'] * 100) : 100;
    $canEdit = auth()->user()->can('clients.edit');
    $btn = 'inline-flex h-8 items-center rounded-lg px-2.5 text-xs font-semibold transition';
@endphp

<section id="setup" class="scroll-mt-24 rounded-2xl border bg-[#15303f] p-4 sm:p-5 {{ $setupProgress['missing'] ? 'border-amber-400/30' : 'border-emerald-400/25' }}">
    <div class="flex flex-wrap items-center gap-3">
        <div class="mr-auto">
            <h3 class="text-[15px] font-semibold text-white">Mandatory setup</h3>
            <p class="text-xs text-brand-100/55">Every DM client needs these before we run their marketing.</p>
        </div>
        <span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $setupProgress['missing'] ? 'bg-amber-400/15 text-amber-200' : 'bg-emerald-400/15 text-emerald-200' }}">
            {{ $setupProgress['missing'] ? $setupProgress['missing'].' missing' : 'All set' }} · {{ $setupProgress['done'] }}/{{ $setupProgress['total'] }}
        </span>
        <a href="{{ route('client-setup.index') }}" class="text-[13px] text-brand-300 hover:text-white">All clients →</a>
    </div>
    <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-white/10">
        <div class="h-full rounded-full transition-all duration-700 {{ $setupProgress['missing'] ? 'bg-amber-400' : 'bg-emerald-400' }}" style="width: {{ $setupPct }}%"></div>
    </div>

    @foreach ($setupRows->groupBy(fn ($r) => $r['item']->group) as $group => $rows)
        <p class="mt-4 text-[11px] font-semibold uppercase tracking-wider text-brand-100/45">{{ $group }}</p>
        <ul class="mt-1 divide-y divide-white/[0.05]">
            @foreach ($rows as $r)
                @php $item = $r['item']; $done = $r['status'] === ClientSetupCheck::DONE; $skip = $r['status'] === ClientSetupCheck::NOT_NEEDED; @endphp
                <li class="py-2.5" x-data="{ edit: false }">
                    <div class="flex items-start gap-3">
                        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold
                            {{ $done ? 'bg-emerald-400 text-brand-900' : ($skip ? 'bg-white/10 text-brand-100/50' : 'border-2 border-amber-400/60 text-amber-300') }}">
                            {{ $done ? '✓' : ($skip ? '–' : '!') }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-[14px] {{ $skip ? 'text-brand-100/50 line-through decoration-white/20' : 'text-white' }}">
                                {{ $item->label }}
                                @if ($r['auto'])<span class="ml-1 rounded bg-sky-400/10 px-1.5 py-px text-[10px] font-semibold text-sky-200" title="The portal checks this itself">Automatic</span>@endif
                            </p>
                            <p class="text-xs text-brand-100/50">{{ $item->hint }}</p>
                            @if ($r['note'] || $r['link'])
                                <p class="mt-1 text-xs text-brand-100/75">
                                    {{ $r['note'] }}
                                    @if ($r['link'])<a href="{{ $r['link'] }}" target="_blank" rel="noopener" class="ml-1 text-brand-300 underline underline-offset-2 hover:text-white">Open link</a>@endif
                                </p>
                            @endif
                            @if ($r['by'] && ($done || $skip) && ! $r['auto'])
                                <p class="mt-0.5 text-[11px] text-brand-100/35">{{ $skip ? 'Not needed' : 'Done' }} · {{ $r['by'] }}, {{ $r['at']?->format('j M Y') }}</p>
                            @endif
                        </div>
                        @if ($canEdit)
                            <div class="flex shrink-0 flex-wrap justify-end gap-1.5">
                                @if (! $done && ! $skip && ! $r['auto'])
                                    <form method="POST" action="{{ route('client-setup.update', [$client, $item]) }}">@csrf @method('PUT')
                                        <input type="hidden" name="status" value="done"><input type="hidden" name="note" value="{{ $r['note'] }}"><input type="hidden" name="link" value="{{ $r['link'] }}">
                                        <button class="{{ $btn }} bg-emerald-400/15 text-emerald-200 ring-1 ring-emerald-400/30 hover:bg-emerald-400/25">✓ Done</button>
                                    </form>
                                @endif
                                @if ($done && ! $r['auto'] || $skip)
                                    <form method="POST" action="{{ route('client-setup.update', [$client, $item]) }}">@csrf @method('PUT')
                                        <input type="hidden" name="status" value="missing">
                                        <button class="{{ $btn }} text-brand-100/55 hover:text-white">Undo</button>
                                    </form>
                                @endif
                                <button type="button" @click="edit = !edit" class="{{ $btn }} text-brand-100/55 hover:bg-white/[0.06] hover:text-white" x-text="edit ? 'Close' : 'Note'"></button>
                            </div>
                        @endif
                    </div>
                    @if ($canEdit)
                        <form x-show="edit" x-cloak x-transition method="POST" action="{{ route('client-setup.update', [$client, $item]) }}" class="mt-2 grid gap-2 pl-9 sm:grid-cols-[1fr_1fr_auto]">
                            @csrf @method('PUT')
                            <input name="note" value="{{ $r['note'] }}" maxlength="500" placeholder="Note (e.g. asked the client on 2 Dec)" class="h-9 rounded-lg border-0 bg-[#0f2230] px-3 text-sm text-white ring-1 ring-white/10 placeholder:text-brand-100/35">
                            <input name="link" type="url" value="{{ $r['link'] }}" maxlength="500" placeholder="Link (profile, ad account…)" class="h-9 rounded-lg border-0 bg-[#0f2230] px-3 text-sm text-white ring-1 ring-white/10 placeholder:text-brand-100/35">
                            <div class="flex gap-1.5">
                                <select name="status" class="h-9 rounded-lg border-0 bg-[#0f2230] px-2 text-sm text-white ring-1 ring-white/10">
                                    @if (! $r['auto'])<option value="done" @selected($done)>Done</option>@endif
                                    <option value="missing" @selected(! $done && ! $skip)>{{ $r['auto'] ? 'Automatic' : 'Not done yet' }}</option>
                                    <option value="not_needed" @selected($skip)>Not needed</option>
                                </select>
                                <button class="{{ $btn }} h-9 bg-brand-400 px-3 text-brand-900 hover:bg-brand-300">Save</button>
                            </div>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endforeach
</section>
