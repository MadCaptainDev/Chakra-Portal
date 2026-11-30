{{-- One mandatory-setup item on a client's checklist (see clients/_setup). --}}
@php
    use App\Models\ClientSetupCheck;
    $item = $r['item'];
    $done = $r['status'] === ClientSetupCheck::DONE;
    $skip = $r['status'] === ClientSetupCheck::NOT_NEEDED;
    $t = $r['todo'];
    $isLate = $late($t);
@endphp
<li class="py-3" x-data="{ edit: false }">
    <div class="flex items-start gap-3">
        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold transition
            {{ $done ? 'bg-emerald-400 text-brand-900' : ($skip ? 'bg-white/10 text-brand-100/50' : ($isLate ? 'border-2 border-red-400 text-red-300' : 'border-2 border-amber-400/60 text-amber-300')) }}">
            {{ $done ? '✓' : ($skip ? '–' : '') }}
        </span>
        <div class="min-w-0 flex-1">
            <p class="text-[14px] {{ $skip ? 'text-brand-100/50 line-through decoration-white/20' : 'text-white' }}">
                {{ $item->label }}
                @if ($r['auto'])<span class="ml-1 rounded bg-sky-400/10 px-1.5 py-px text-[10px] font-semibold text-sky-200" title="The portal checks this itself">Automatic</span>@endif
                @if ($item->needs_link && ! $done && ! $skip)<span class="ml-1 rounded bg-white/[0.06] px-1.5 py-px text-[10px] font-semibold text-brand-100/60">🔗 link needed</span>@endif
            </p>
            @unless ($done || $skip)<p class="text-xs text-brand-100/50">{{ $item->hint }}</p>@endunless

            @if ($t)
                <p class="mt-1 inline-flex items-center gap-1.5 rounded-md px-2 py-0.5 text-[11px] {{ $isLate ? 'bg-red-500/10 font-semibold text-red-200' : ($t->due_on?->isToday() ? 'bg-amber-400/10 text-amber-200' : 'bg-white/[0.05] text-brand-100/70') }}">
                    {{ $t->user?->name ?? 'Someone' }} · {{ $isLate ? 'late, was due '.$when($t->due_on) : 'due '.$when($t->due_on) }}
                </p>
            @elseif ($r['unassigned'])
                <p class="mt-1 inline-flex rounded-md bg-red-500/10 px-2 py-0.5 text-[11px] text-red-200">Nobody assigned</p>
            @endif

            @if ($r['note'] || $r['link'])
                <p class="mt-1 text-xs text-brand-100/75">
                    {{ $r['note'] }}
                    @if ($r['link'])<a href="{{ $r['link'] }}" target="_blank" rel="noopener" class="ml-1 text-brand-300 underline underline-offset-2 hover:text-white">Open link ↗</a>@endif
                </p>
            @endif
            @if ($r['by'] && ($done || $skip) && ! $r['auto'])
                <p class="mt-0.5 text-[11px] text-brand-100/35">{{ $skip ? 'Not needed' : 'Done' }} · {{ $r['by'] }}, {{ $r['at']?->format('j M Y') }}</p>
            @endif
        </div>

        @if ($canEdit)
            <div class="flex shrink-0 flex-wrap justify-end gap-1.5">
                @if (! $done && ! $skip && ! $r['auto'] && $item->needs_link && blank($r['link']))
                    <button type="button" @click="edit = true; $nextTick(() => { $refs.st.value = 'done'; $refs.link.focus() })"
                            class="{{ $btn }} bg-emerald-400/15 text-emerald-200 ring-1 ring-emerald-400/30 hover:bg-emerald-400/25">✓ Done…</button>
                @elseif (! $done && ! $skip && ! $r['auto'])
                    <form method="POST" action="{{ route('client-setup.update', [$client, $item]) }}">@csrf @method('PUT')
                        <input type="hidden" name="status" value="done"><input type="hidden" name="note" value="{{ $r['note'] }}"><input type="hidden" name="link" value="{{ $r['link'] }}">
                        <button class="{{ $btn }} bg-emerald-400/15 text-emerald-200 ring-1 ring-emerald-400/30 hover:bg-emerald-400/25">✓ Done</button>
                    </form>
                @endif
                @if (($done && ! $r['auto']) || $skip)
                    <form method="POST" action="{{ route('client-setup.update', [$client, $item]) }}">@csrf @method('PUT')
                        <input type="hidden" name="status" value="missing">
                        <button class="{{ $btn }} text-brand-100/55 hover:bg-white/[0.06] hover:text-white">Undo</button>
                    </form>
                @endif
                <button type="button" @click="edit = !edit" class="{{ $btn }} text-brand-100/55 hover:bg-white/[0.06] hover:text-white" x-text="edit ? 'Close' : 'More'"></button>
            </div>
        @endif
    </div>

    @if ($canEdit)
        <form x-show="edit" x-cloak x-transition method="POST" action="{{ route('client-setup.update', [$client, $item]) }}"
              class="mt-3 grid gap-2 rounded-xl bg-[#0f2230]/60 p-3 sm:ml-9 sm:grid-cols-[1fr_1fr_auto]">
            @csrf @method('PUT')
            <input name="link" type="url" x-ref="link" value="{{ $r['link'] }}" maxlength="500" placeholder="{{ $item->needs_link ? 'Link (required to mark done)' : 'Link (optional)' }}" class="{{ $input }}">
            <input name="note" value="{{ $r['note'] }}" maxlength="500" placeholder="Note (e.g. asked the client on 2 Dec)" class="{{ $input }}">
            <div class="flex gap-1.5">
                <select name="status" x-ref="st" class="{{ $input }} px-2">
                    @if (! $r['auto'])<option value="done" @selected($done)>Done</option>@endif
                    <option value="missing" @selected(! $done && ! $skip)>{{ $r['auto'] ? 'Automatic' : 'Not done yet' }}</option>
                    <option value="not_needed" @selected($skip)>Not needed</option>
                </select>
                <button class="{{ $btn }} h-9 bg-brand-400 px-3 text-brand-900 hover:bg-brand-300">Save</button>
            </div>
        </form>
    @endif
</li>
