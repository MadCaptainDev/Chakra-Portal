{{--
    Mandatory setup across every DM client (App\Support\ClientSetup): one
    row per client, one dot per item, the least set up first. Below, the
    list itself, which admins can add to, rename and retire.
--}}
@php
    use App\Models\ClientSetupCheck;
    $isAdmin = auth()->user()->isAdmin();
    $incomplete = $board->filter(fn ($r) => $r['progress']['missing'] > 0);
    $unassigned = $board->flatMap(fn ($r) => $r['rows'])->where('unassigned', true)->count();
    $noManager = $board->filter(fn ($r) => $r['rows']->contains('unassigned', true))->map(fn ($r) => $r['client']);
    $overdue = $board->flatMap(fn ($r) => $r['rows'])->filter(fn ($row) => $row['todo'] && $row['todo']->due_on && $row['todo']->due_on->lt(today()))->count();
    $initials = fn (?string $n) => collect(explode(' ', (string) $n))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $input = 'h-10 rounded-xl border-0 bg-[#0f2230] px-3 text-sm text-white ring-1 ring-white/10 placeholder:text-brand-100/35';
@endphp
<x-app-layout title="Mandatory setup">
    <x-slot name="header">
        <x-page-header title="Mandatory setup"
                       subtitle="What every DM client must have: Google Business Profile, Meta ad account, social accounts, brand and paperwork. Each missing item is a To-do for its owner, due in 1–2 days." />
    </x-slot>

    <div class="mx-auto max-w-6xl space-y-6" x-data="{ only: 'missing' }">
        @if (session('status'))
            <p class="rounded-xl bg-emerald-400/10 px-4 py-2.5 text-sm text-emerald-200 ring-1 ring-emerald-400/20">{{ session('status') }}</p>
        @endif

        {{-- Which clients are DM --}}
        <details class="rounded-2xl border border-white/[0.06] bg-[#15303f] p-4 sm:p-5" @if ($clients->where('is_dm', true)->isEmpty()) open @endif>
            <summary class="cursor-pointer text-[15px] font-semibold text-white">
                DM clients <span class="ml-1 text-sm font-normal text-brand-100/55">{{ $clients->where('is_dm', true)->count() }} of {{ $clients->count() }} active clients · tap to change</span>
            </summary>
            <p class="mt-1 text-xs text-brand-100/55">Switch a client on and every missing item becomes a To-do for its owner, due in 1–2 days. Switch it off and its open setup To-dos close.</p>
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach ($clients as $c)
                    <form method="POST" action="{{ route('client-setup.dm', $c) }}">@csrf
                        <button class="inline-flex h-9 items-center gap-2 rounded-xl px-3 text-sm ring-1 transition {{ $c->is_dm ? 'bg-brand-400/15 text-white ring-brand-400/40' : 'text-brand-100/55 ring-white/10 hover:text-white' }}"
                                @disabled(! auth()->user()->can('clients.edit'))>
                            <span class="flex h-4 w-4 items-center justify-center rounded border {{ $c->is_dm ? 'border-brand-400 bg-brand-400 text-[10px] text-brand-900' : 'border-white/30' }}">{{ $c->is_dm ? '✓' : '' }}</span>
                            {{ $c->name }}@if ($c->client_type === 'occasion')<span class="text-[10px] text-brand-100/40">occasion</span>@endif
                        </button>
                    </form>
                @endforeach
            </div>
        </details>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-2xl border border-white/[0.06] bg-[#15303f] p-4">
                <p class="text-[26px] font-bold text-white">{{ $board->count() }}</p><p class="text-[13px] text-brand-100/60">DM clients</p>
            </div>
            <div class="rounded-2xl border border-amber-400/25 bg-[#15303f] p-4">
                <p class="text-[26px] font-bold text-amber-200">{{ $incomplete->count() }}</p><p class="text-[13px] text-brand-100/60">with something missing</p>
            </div>
            <div class="rounded-2xl border border-white/[0.06] bg-[#15303f] p-4">
                <p class="text-[26px] font-bold text-white">{{ $board->sum(fn ($r) => $r['progress']['missing']) }}</p><p class="text-[13px] text-brand-100/60">items missing in all</p>
            </div>
            <div class="rounded-2xl border {{ $overdue ? 'border-red-400/30' : 'border-white/[0.06]' }} bg-[#15303f] p-4">
                <p class="text-[26px] font-bold {{ $overdue ? 'text-red-300' : 'text-white' }}">{{ $overdue }}</p><p class="text-[13px] text-brand-100/60">To-dos overdue</p>
            </div>
        </div>

        @if ($unassigned)
            <div class="rounded-2xl border border-red-400/30 bg-red-500/[0.07] p-4 text-sm text-red-100">
                <p class="font-semibold">{{ $unassigned }} {{ Str::plural('item', $unassigned) }} with nobody assigned, so no To-do was sent.</p>
                <p class="mt-1 text-red-100/80">These clients have no account manager: 
                    @foreach ($noManager as $c)<a href="{{ route('clients.show', $c) }}#access" class="underline underline-offset-2 hover:text-white">{{ $c->name }}</a>{{ $loop->last ? '' : ', ' }}@endforeach.
                    Set one on the client's Access tab, or give an item its own owner below. Their To-dos go out straight away.</p>
            </div>
        @endif

        <div class="flex gap-1.5 text-xs">
            <button type="button" @click="only = 'missing'" class="h-9 rounded-xl px-3.5 font-semibold ring-1" :class="only === 'missing' ? 'bg-white text-brand-900 ring-white' : 'text-brand-100/70 ring-white/15'">Missing something</button>
            <button type="button" @click="only = 'all'" class="h-9 rounded-xl px-3.5 font-semibold ring-1" :class="only === 'all' ? 'bg-white text-brand-900 ring-white' : 'text-brand-100/70 ring-white/15'">All DM clients</button>
        </div>

        {{-- Every client, one dot per item --}}
        <div class="overflow-x-auto rounded-2xl border border-white/[0.06] bg-[#15303f]">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="text-left text-[11px] uppercase tracking-wide text-brand-100/50">
                        <th class="sticky left-0 bg-[#15303f] px-4 py-3 font-semibold">Client</th>
                        @foreach ($items as $item)
                            <th class="px-1.5 py-3 text-center font-semibold" title="{{ $item->label }}{{ $item->hint ? ' — '.$item->hint : '' }}">
                                <span class="inline-block max-w-[72px] truncate align-bottom normal-case tracking-normal">{{ $item->label }}</span>
                            </th>
                        @endforeach
                        <th class="px-4 py-3 text-right font-semibold">Done</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-white/[0.05]">
                    @foreach ($board as $r)
                        <tr x-show="only === 'all' || {{ $r['progress']['missing'] > 0 ? 'true' : 'false' }}" class="hover:bg-white/[0.03]">
                            <td class="sticky left-0 bg-[#15303f] px-4 py-2.5">
                                <a href="{{ route('clients.show', $r['client']) }}#setup" class="font-semibold text-white hover:text-brand-200">{{ $r['client']->name }}</a>
                            </td>
                            @foreach ($r['rows'] as $row)
                                @php $s = $row['status']; @endphp
                                <td class="px-1.5 py-2.5 text-center">
                                    @php $t = $row['todo']; $late = $t && $t->due_on && $t->due_on->lt(today()); @endphp
                                    <span class="inline-flex h-7 w-7 items-center justify-center rounded-full text-[10px] font-bold
                                        {{ $s === ClientSetupCheck::DONE ? 'bg-emerald-400 text-brand-900' : ($s === ClientSetupCheck::NOT_NEEDED ? 'bg-white/10 text-brand-100/40' : ($late ? 'border-2 border-red-400 bg-red-500/15 text-red-200' : 'border-2 border-amber-400/60 text-amber-200')) }}"
                                          title="{{ $row['item']->label }}: {{ $s === ClientSetupCheck::DONE ? 'done' : ($s === ClientSetupCheck::NOT_NEEDED ? 'not needed' : 'missing'.($t ? ' — '.($t->user?->name ?? 'unassigned').($late ? ', overdue' : ', due '.$t->due_on?->format('j M')) : '')) }}{{ $row['note'] ? ' — '.$row['note'] : '' }}">
                                        {{ $s === ClientSetupCheck::DONE ? '✓' : ($s === ClientSetupCheck::NOT_NEEDED ? '–' : ($t ? $initials($t->user?->name) : ($row['unassigned'] ? '?' : '!'))) }}
                                    </span>
                                </td>
                            @endforeach
                            <td class="px-4 py-2.5 text-right font-semibold tabular-nums {{ $r['progress']['missing'] ? 'text-amber-200' : 'text-emerald-300' }}">
                                {{ $r['progress']['done'] }}/{{ $r['progress']['total'] }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p x-show="only === 'missing' && {{ $incomplete->isEmpty() ? 'true' : 'false' }}" class="px-4 py-8 text-center text-sm text-emerald-200">Every DM client is fully set up.</p>
        </div>
        <p class="text-xs text-brand-100/45">Letters are who owns a missing item (red when overdue). Open a client to tick items, mark one not needed, or add a note and link. "Automatic" items (Instagram connected, brief submitted, logo, saved logins) turn done by themselves.</p>

        {{-- The list --}}
        <section class="rounded-2xl border border-white/[0.06] bg-[#15303f] p-4 sm:p-5">
            <h2 class="text-[15px] font-semibold text-white">The checklist</h2>
            <p class="text-xs text-brand-100/55">{{ $isAdmin ? 'Add, rename or retire items. A retired item stops counting for every client; past ticks are kept.' : 'Only admins can change the list.' }}</p>
            @foreach ($groups as $group => $groupItems)
                <p class="mt-4 text-[11px] font-semibold uppercase tracking-wider text-brand-100/45">{{ $group }}</p>
                <ul class="mt-1 divide-y divide-white/[0.05]">
                    @foreach ($groupItems as $item)
                        <li class="py-2" x-data="{ edit: false }">
                            <div class="flex items-center gap-3">
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm text-white">{{ $item->label }} @if ($item->isAuto())<span class="ml-1 rounded bg-sky-400/10 px-1.5 py-px text-[10px] font-semibold text-sky-200">Automatic</span>@endif</p>
                                    <p class="text-xs text-brand-100/50">{{ $item->hint }}</p>
                                    <p class="text-[11px] text-brand-100/40">{{ $item->owner?->name ?? 'Account manager' }} · due in {{ $item->due_days }} {{ $item->due_days === 1 ? 'day' : 'days' }}{{ $item->needs_link ? ' · link needed' : '' }}</p>
                                </div>
                                @if ($isAdmin)
                                    <button type="button" @click="edit = !edit" class="text-xs text-brand-300 hover:text-white" x-text="edit ? 'Close' : 'Edit'"></button>
                                    <form method="POST" action="{{ route('client-setup.items.toggle', $item) }}">@csrf
                                        <button class="text-xs text-brand-100/50 hover:text-red-300">Retire</button>
                                    </form>
                                @endif
                            </div>
                            @if ($isAdmin)
                                <form x-show="edit" x-cloak method="POST" action="{{ route('client-setup.items.update', $item) }}" class="mt-2 grid gap-2 sm:grid-cols-[150px_1fr_1fr] lg:grid-cols-[140px_1fr_1fr_150px_130px_auto_auto]">
                                    @csrf @method('PUT')
                                    <input name="group" value="{{ $item->group }}" required maxlength="40" class="{{ $input }}">
                                    <input name="label" value="{{ $item->label }}" required maxlength="120" class="{{ $input }}">
                                    <input name="hint" value="{{ $item->hint }}" maxlength="300" class="{{ $input }}">
                                    <select name="owner_id" class="{{ $input }}"><option value="">Account manager</option>@foreach ($staff as $u)<option value="{{ $u->id }}" @selected($item->owner_id === $u->id)>{{ $u->name }}</option>@endforeach</select>
                                    <select name="due_days" class="{{ $input }}"><option value="1" @selected($item->due_days === 1)>Due in 1 day</option><option value="2" @selected($item->due_days === 2)>Due in 2 days</option></select>
                                    <label class="flex items-center gap-2 text-xs text-brand-100/70"><input type="checkbox" name="needs_link" value="1" @checked($item->needs_link) class="rounded border-white/20 bg-[#0f2230]"> Link needed</label>
                                    <button class="h-10 rounded-xl bg-brand-400 px-4 text-sm font-bold text-brand-900 hover:bg-brand-300">Save</button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endforeach

            @if ($isAdmin)
                <form method="POST" action="{{ route('client-setup.items.store') }}" class="mt-5 grid gap-2 border-t border-white/[0.06] pt-4 sm:grid-cols-[150px_1fr_1fr] lg:grid-cols-[140px_1fr_1fr_150px_130px_auto_auto]">
                    @csrf
                    <input name="group" list="setup-groups" required maxlength="40" placeholder="Group" class="{{ $input }}">
                    <datalist id="setup-groups">@foreach ($groups->keys() as $g)<option value="{{ $g }}">@endforeach</datalist>
                    <input name="label" required maxlength="120" placeholder="New item (e.g. Google Ads account)" class="{{ $input }}">
                    <input name="hint" maxlength="300" placeholder="What counts as done" class="{{ $input }}">
                    <select name="owner_id" class="{{ $input }}"><option value="">Account manager</option>@foreach ($staff as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select>
                    <select name="due_days" class="{{ $input }}"><option value="1">Due in 1 day</option><option value="2">Due in 2 days</option></select>
                    <label class="flex items-center gap-2 text-xs text-brand-100/70"><input type="checkbox" name="needs_link" value="1" class="rounded border-white/20 bg-[#0f2230]"> Link needed</label>
                    <button class="h-10 rounded-xl bg-brand-400 px-4 text-sm font-bold text-brand-900 hover:bg-brand-300">Add</button>
                </form>
                @if ($retired->isNotEmpty())
                    <p class="mt-4 text-xs text-brand-100/45">Retired:
                        @foreach ($retired as $item)
                            <form method="POST" action="{{ route('client-setup.items.toggle', $item) }}" class="inline">@csrf
                                <button class="ml-1 underline underline-offset-2 hover:text-white" title="Make mandatory again">{{ $item->label }}</button>
                            </form>
                        @endforeach
                    </p>
                @endif
            @endif
        </section>
    </div>
</x-app-layout>
