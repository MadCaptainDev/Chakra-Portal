{{--
    Mandatory setup for DM clients (App\Support\ClientSetup), as work:
    a summary of where it stands, then four tabs -- each client and what it
    is missing (with who owes it and by when), each person and what they
    owe, the checklist itself, and which clients are DM.
--}}
@php
    use App\Models\ClientSetupCheck;
    use Illuminate\Support\Str;

    $isAdmin = auth()->user()->isAdmin();
    $canManage = auth()->user()->can('clients.manage');
    $canEdit = auth()->user()->can('clients.edit');

    $allRows = $board->flatMap(fn ($r) => $r['rows'])->where('status', '!=', ClientSetupCheck::NOT_NEEDED);
    $doneAll = $allRows->where('status', ClientSetupCheck::DONE)->count();
    $totalAll = $allRows->count();
    $pctAll = $totalAll ? (int) round($doneAll / $totalAll * 100) : 100;
    $late = fn ($t) => $t && $t->due_on && $t->due_on->lt(today());
    $overdue = $allRows->filter(fn ($row) => $late($row['todo']))->count();
    $dueToday = $allRows->filter(fn ($row) => $row['todo'] && $row['todo']->due_on?->isToday())->count();
    $unassigned = $allRows->where('unassigned', true)->count();
    $complete = $board->filter(fn ($r) => $r['progress']['missing'] === 0)->count();

    $when = fn ($d) => $d === null ? '' : ($d->isToday() ? 'today' : ($d->isTomorrow() ? 'tomorrow' : ($d->isYesterday() ? 'yesterday' : $d->format('j M'))));
    $initials = fn (?string $n) => collect(preg_split('/\s+/', trim((string) $n)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: '?';
    $hue = fn (?int $id) => 'hsl('.((($id ?? 0) * 67) % 360).' 55% 62%)';

    $card = 'rounded-2xl border border-white/[0.06] bg-[#15303f]';
    $input = 'h-10 rounded-xl border-0 bg-[#0f2230] px-3 text-sm text-white ring-1 ring-white/10 placeholder:text-brand-100/35 focus:ring-brand-400';
    $cardFlags = $board->map(fn ($r) => [
        'n' => Str::lower($r['client']->name),
        'f' => collect([
            'work' => $r['progress']['missing'] > 0,
            'overdue' => $r['rows']->contains(fn ($row) => $row['status'] === \App\Support\ClientSetup::MISSING && $late($row['todo'])),
            'today' => $r['rows']->contains(fn ($row) => $row['status'] === \App\Support\ClientSetup::MISSING && $row['todo']?->due_on?->isToday()),
            'nobody' => $r['rows']->contains('unassigned', true),
            'complete' => $r['progress']['missing'] === 0,
            'all' => true,
        ])->filter()->keys()->values()->all(),
    ])->values();
    $tabBtn = 'relative h-10 shrink-0 rounded-lg px-4 text-sm font-semibold transition';
@endphp
<x-app-layout title="Mandatory setup">
    <x-slot name="header">
        <x-page-header title="Mandatory setup" eyebrow="Clients"
                       subtitle="What every DM client must have, and who is doing it. Each missing item is a To-do for its owner, due in 1–2 days." />
    </x-slot>

    <div class="mx-auto max-w-6xl space-y-5"
         x-data="{ tab: (['clients', 'people', 'checklist', 'dm'].includes(location.hash.slice(1)) ? location.hash.slice(1) : 'clients'), show: 'work', q: '', cards: @js($cardFlags), get none() { return !this.cards.some((c) => c.f.includes(this.show) && (!this.q || c.n.includes(this.q.toLowerCase()))); } }"
         x-init="$watch('tab', (t) => history.replaceState(null, '', '#' + t))">

        @if (session('status'))
            <p class="setup-in rounded-xl bg-emerald-400/10 px-4 py-2.5 text-sm text-emerald-200 ring-1 ring-emerald-400/20" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <p class="rounded-xl bg-red-500/10 px-4 py-2.5 text-sm text-red-200 ring-1 ring-red-400/25">{{ $errors->first() }}</p>
        @endif

        {{-- ——— Where it stands ——— --}}
        <section class="{{ $card }} setup-in grid gap-5 p-5 sm:grid-cols-[auto_1fr] sm:items-center">
            <div class="flex items-center gap-4">
                <svg class="h-24 w-24 shrink-0 -rotate-90" viewBox="0 0 36 36" x-data="{ p: 0 }" x-init="requestAnimationFrame(() => p = {{ $pctAll }})" aria-hidden="true">
                    <circle cx="18" cy="18" r="15.5" fill="none" stroke="rgba(255,255,255,.08)" stroke-width="3.2"/>
                    <circle cx="18" cy="18" r="15.5" fill="none" stroke-width="3.2" stroke-linecap="round" pathLength="100"
                            stroke="{{ $pctAll === 100 ? '#34d399' : '#fbbf24' }}" :stroke-dasharray="`${p} 100`" style="transition: stroke-dasharray 1.1s cubic-bezier(.2,.8,.2,1)"/>
                    <text x="18" y="21" text-anchor="middle" transform="rotate(90 18 18)" class="fill-white text-[9px] font-black">{{ $pctAll }}%</text>
                </svg>
                <div>
                    <p class="text-2xl font-extrabold text-white">{{ $doneAll }} <span class="text-base font-semibold text-brand-100/55">of {{ $totalAll }} done</span></p>
                    <p class="text-sm text-brand-100/60">across {{ $board->count() }} DM {{ Str::plural('client', $board->count()) }}</p>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-2 lg:grid-cols-4">
                @foreach ([
                    ['overdue', $overdue, 'Overdue', $overdue ? 'text-red-300 ring-red-400/30 bg-red-500/[0.07]' : 'text-white ring-white/[0.06]'],
                    ['today', $dueToday, 'Due today', $dueToday ? 'text-amber-200 ring-amber-400/25 bg-amber-400/[0.06]' : 'text-white ring-white/[0.06]'],
                    ['nobody', $unassigned, 'Nobody assigned', $unassigned ? 'text-red-300 ring-red-400/30 bg-red-500/[0.07]' : 'text-white ring-white/[0.06]'],
                    ['complete', $complete, 'Clients fully set up', 'text-emerald-300 ring-white/[0.06]'],
                ] as [$key, $value, $label, $tone])
                    <button type="button" @click="tab = 'clients'; show = '{{ $key }}'"
                            class="rounded-xl px-3 py-2.5 text-left ring-1 transition hover:-translate-y-0.5 {{ $tone }}"
                            :class="tab === 'clients' && show === '{{ $key }}' ? 'outline outline-2 outline-brand-400/60' : ''">
                        <span class="block text-2xl font-extrabold tabular-nums">{{ $value }}</span>
                        <span class="text-[12px] font-semibold text-brand-100/60">{{ $label }}</span>
                    </button>
                @endforeach
            </div>
        </section>

        {{-- ——— Tabs ——— --}}
        <div class="flex gap-1 overflow-x-auto rounded-xl bg-white/[0.04] p-1 ring-1 ring-white/[0.06]" role="tablist">
            @foreach ([
                ['clients', 'Clients', $board->filter(fn ($r) => $r['progress']['missing'] > 0)->count()],
                ['people', 'By person', $people->sum(fn ($p) => $p['todos']->count())],
                ['checklist', 'Checklist', $items->count()],
                ['dm', 'DM clients', $board->count()],
            ] as [$key, $label, $count])
                <button type="button" role="tab" @click="tab = '{{ $key }}'" :aria-selected="tab === '{{ $key }}'"
                        class="{{ $tabBtn }}" :class="tab === '{{ $key }}' ? 'bg-white text-brand-900 shadow' : 'text-brand-100/70 hover:text-white'">
                    {{ $label }} <span class="ml-1 rounded-full px-1.5 text-[11px]" :class="tab === '{{ $key }}' ? 'bg-brand-900/10' : 'bg-white/10'">{{ $count }}</span>
                </button>
            @endforeach
        </div>

        {{-- ═══ Clients ═══ --}}
        <section x-show="tab === 'clients'" x-transition.opacity.duration.150ms class="space-y-4">
            <div class="flex flex-wrap items-center gap-2">
                <div class="flex gap-1.5 overflow-x-auto text-xs">
                    @foreach (['work' => 'Needs work', 'overdue' => 'Overdue', 'today' => 'Due today', 'nobody' => 'Nobody assigned', 'complete' => 'Fully set up', 'all' => 'All'] as $key => $label)
                        <button type="button" @click="show = '{{ $key }}'" class="h-9 shrink-0 rounded-xl px-3.5 font-semibold ring-1 transition"
                                :class="show === '{{ $key }}' ? 'bg-white text-brand-900 ring-white' : 'text-brand-100/70 ring-white/15 hover:text-white'">{{ $label }}</button>
                    @endforeach
                </div>
                <input type="search" x-model="q" placeholder="Find a client" class="{{ $input }} ml-auto w-full sm:w-56">
            </div>

            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($board as $n => $r)
                    @php
                        $c = $r['client'];
                        $manager = $managers[$c->id] ?? null;
                        $missing = $r['rows']->where('status', \App\Support\ClientSetup::MISSING)
                            ->sortBy(fn ($row) => [$late($row['todo']) ? 0 : ($row['unassigned'] ? 1 : 2), $row['todo']?->due_on?->timestamp ?? PHP_INT_MAX]);
                        $pct = $r['progress']['total'] ? (int) round($r['progress']['done'] / $r['progress']['total'] * 100) : 100;
                    @endphp
                    <article class="setup-card {{ $card }} flex flex-col p-4 transition hover:border-brand-400/30"
                             style="animation-delay: {{ min($n, 12) * 45 }}ms"
                             x-show="cards[{{ $n }}].f.includes(show) && (!q || cards[{{ $n }}].n.includes(q.toLowerCase()))">
                        <div class="flex items-center gap-3">
                            @if ($c->logoUrl())
                                <img src="{{ $c->logoUrl() }}" alt="" class="h-11 w-11 shrink-0 rounded-xl bg-white object-contain p-0.5">
                            @else
                                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-white/10 text-sm font-bold text-white/70">{{ $initials($c->name) }}</span>
                            @endif
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('clients.show', $c) }}#setup" class="block truncate font-semibold text-white hover:text-brand-200">{{ $c->name }}</a>
                                <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-white/10">
                                    <div class="h-full rounded-full {{ $pct === 100 ? 'bg-emerald-400' : 'bg-amber-400' }} transition-all duration-700" style="width: {{ $pct }}%"></div>
                                </div>
                            </div>
                            <span class="shrink-0 text-right">
                                <span class="block text-lg font-extrabold tabular-nums {{ $pct === 100 ? 'text-emerald-300' : 'text-white' }}">{{ $r['progress']['done'] }}/{{ $r['progress']['total'] }}</span>
                                <span class="text-[10px] uppercase tracking-wider text-brand-100/45">done</span>
                            </span>
                        </div>

                        {{-- Account manager: who gets this client's setup To-dos --}}
                        <div class="mt-3 rounded-xl bg-white/[0.03] px-3 py-2" x-data="{ pick: {{ $manager ? 'false' : 'true' }} }">
                            <div class="flex items-center gap-2 text-[13px]">
                                @if ($manager)
                                    <span class="flex h-6 w-6 items-center justify-center rounded-full text-[10px] font-bold text-brand-900" style="background: {{ $hue($manager->id) }}">{{ $initials($manager->name) }}</span>
                                    <span class="min-w-0 flex-1 truncate text-brand-100/80"><span class="text-brand-100/45">Account manager</span> {{ $manager->name }}</span>
                                @else
                                    <span class="flex h-6 w-6 items-center justify-center rounded-full border border-dashed border-red-300/60 text-[11px] text-red-300">?</span>
                                    <span class="min-w-0 flex-1 truncate text-red-200">No account manager, so nobody gets these To-dos</span>
                                @endif
                                @if ($canManage && $manager)
                                    <button type="button" @click="pick = !pick" class="shrink-0 text-xs font-semibold text-brand-100/50 hover:text-white" x-text="pick ? 'Close' : 'Change'"></button>
                                @endif
                            </div>
                            @if ($canManage)
                                <form x-show="pick" x-transition method="POST" action="{{ route('client-setup.manager', $c) }}" class="mt-2 flex gap-2">
                                    @csrf
                                    <select name="user_id" required class="{{ $input }} h-9 min-w-0 flex-1 text-[13px]">
                                        <option value="">{{ $manager ? 'Change to…' : 'Choose who runs this client…' }}</option>
                                        @foreach ($staff as $u)
                                            <option value="{{ $u->id }}" @selected($manager?->id === $u->id)>{{ $u->name }}</option>
                                        @endforeach
                                    </select>
                                    <button class="h-9 shrink-0 rounded-xl bg-brand-400 px-3.5 text-[13px] font-bold text-brand-900 transition hover:bg-brand-300">{{ $manager ? 'Save' : 'Assign' }}</button>
                                </form>
                            @endif
                        </div>

                        {{-- What is missing, most urgent first --}}
                        @if ($missing->isEmpty())
                            <p class="mt-3 flex items-center gap-2 rounded-xl bg-emerald-400/[0.07] px-3 py-3 text-sm text-emerald-200">
                                <span class="flex h-6 w-6 items-center justify-center rounded-full bg-emerald-400 text-xs font-bold text-brand-900">✓</span> Everything is set up.
                            </p>
                        @else
                            <ul class="mt-3 space-y-1.5">
                                @foreach ($missing as $row)
                                    @php $t = $row['todo']; $isLate = $late($t); @endphp
                                    <li class="flex items-center gap-2 rounded-lg px-2.5 py-1.5 text-[13px] ring-1
                                        {{ $isLate ? 'bg-red-500/[0.07] ring-red-400/25' : ($row['unassigned'] ? 'border border-dashed border-white/20 ring-transparent' : 'bg-white/[0.02] ring-white/[0.06]') }}">
                                        <span class="min-w-0 flex-1 truncate text-white/90" title="{{ $row['item']->hint }}">{{ $row['item']->label }}</span>
                                        @if ($t)
                                            <span class="shrink-0 text-[11px] {{ $isLate ? 'font-semibold text-red-300' : ($t->due_on?->isToday() ? 'text-amber-200' : 'text-brand-100/50') }}">
                                                {{ $isLate ? 'late · ' : '' }}{{ $when($t->due_on) }}
                                            </span>
                                            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-[10px] font-bold text-brand-900" style="background: {{ $hue($t->user_id) }}" title="{{ $t->user?->name }}">{{ $initials($t->user?->name) }}</span>
                                        @else
                                            <span class="shrink-0 text-[11px] text-red-300">nobody</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        <a href="{{ route('clients.show', $c) }}#setup" class="mt-auto pt-3 text-right text-[13px] font-semibold text-brand-300 hover:text-white">Open checklist →</a>
                    </article>
                @endforeach
            </div>
            <p x-show="none" x-cloak class="{{ $card }} px-5 py-10 text-center text-sm text-brand-100/60" x-text="show === 'overdue' ? 'Nothing overdue.' : (show === 'nobody' ? 'Every item has someone on it.' : (show === 'complete' ? 'No client is fully set up yet.' : 'Nothing here.'))"></p>
        </section>

        {{-- ═══ By person ═══ --}}
        <section x-show="tab === 'people'" x-cloak x-transition.opacity.duration.150ms class="space-y-3">
            <p class="text-sm text-brand-100/60">Every open setup To-do, by who owes it. Late first.</p>
            @if ($unassigned)
                <div class="{{ $card }} border-red-400/30 bg-red-500/[0.05] p-4">
                    <p class="font-semibold text-red-200">Nobody assigned · {{ $unassigned }} {{ Str::plural('item', $unassigned) }}</p>
                    <p class="mt-1 text-sm text-red-100/75">
                        @foreach ($board->filter(fn ($r) => $r['rows']->contains('unassigned', true)) as $r)
                            <button type="button" @click="tab = 'clients'; show = 'nobody'" class="underline underline-offset-2 hover:text-white">{{ $r['client']->name }}</button>{{ $loop->last ? '' : ', ' }}
                        @endforeach
                        — give each an account manager on the Clients tab.
                    </p>
                </div>
            @endif
            <div class="grid gap-3 md:grid-cols-2">
                @forelse ($people as $n => $p)
                    <article class="setup-card {{ $card }} p-4" style="animation-delay: {{ min($n, 10) * 50 }}ms" x-data="{ all: false }">
                        <div class="flex items-center gap-3">
                            <span class="flex h-10 w-10 items-center justify-center overflow-hidden rounded-full text-sm font-bold text-brand-900" style="background: {{ $hue($p['user']?->id) }}">
                                @if ($p['user']?->avatarUrl())<img src="{{ $p['user']->avatarUrl() }}" alt="" class="h-full w-full object-cover">@else{{ $initials($p['user']?->name) }}@endif
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-semibold text-white">{{ $p['user']?->name ?? 'Someone' }}</p>
                                <p class="text-xs text-brand-100/55">
                                    {{ $p['todos']->count() }} open
                                    @if ($p['overdue'])<span class="text-red-300"> · {{ $p['overdue'] }} late</span>@endif
                                    @if ($p['today'])<span class="text-amber-200"> · {{ $p['today'] }} due today</span>@endif
                                </p>
                            </div>
                        </div>
                        <ul class="mt-3 space-y-1">
                            @foreach ($p['todos'] as $i => $t)
                                @php $isLate = $late($t); @endphp
                                <li x-show="all || {{ $i }} < 6" class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-[13px] hover:bg-white/[0.04]">
                                    <span class="h-2 w-2 shrink-0 rounded-full {{ $isLate ? 'bg-red-400' : ($t->due_on?->isToday() ? 'bg-amber-300' : 'bg-white/25') }}"></span>
                                    <a href="{{ route('clients.show', $t->client_id) }}#setup" class="min-w-0 flex-1 truncate text-white/90 hover:text-brand-200">
                                        <span class="text-brand-100/55">{{ $t->client?->display_name ?: $t->client?->name }} ·</span> {{ $t->setupItem?->label }}
                                    </a>
                                    <span class="shrink-0 text-[11px] {{ $isLate ? 'font-semibold text-red-300' : 'text-brand-100/50' }}">{{ $isLate ? 'late · ' : '' }}{{ $when($t->due_on) }}</span>
                                </li>
                            @endforeach
                        </ul>
                        @if ($p['todos']->count() > 6)
                            <button type="button" @click="all = !all" class="mt-1 text-xs font-semibold text-brand-300 hover:text-white" x-text="all ? 'Show fewer' : 'Show all {{ $p['todos']->count() }}'"></button>
                        @endif
                    </article>
                @empty
                    <p class="{{ $card }} px-5 py-10 text-center text-sm text-brand-100/60 md:col-span-2">No open setup To-dos.</p>
                @endforelse
            </div>
        </section>

        {{-- ═══ Checklist ═══ --}}
        <section x-show="tab === 'checklist'" x-cloak x-transition.opacity.duration.150ms class="space-y-3">
            <p class="text-sm text-brand-100/60">{{ $isAdmin ? 'What every DM client must have. A change reaches every DM client straight away: a new item becomes a To-do for each, a retired one closes them.' : 'What every DM client must have. Only admins can change the list.' }}</p>
            @foreach ($groups as $group => $groupItems)
                <div class="{{ $card }} p-4 sm:p-5">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-brand-100/45">{{ $group }}</p>
                    <ul class="mt-2 divide-y divide-white/[0.05]">
                        @foreach ($groupItems as $item)
                            <li class="py-3" x-data="{ edit: false }">
                                <div class="flex items-start gap-3">
                                    <div class="min-w-0 flex-1">
                                        <p class="text-[14px] font-medium text-white">{{ $item->label }}
                                            @if ($item->isAuto())<span class="ml-1 rounded bg-sky-400/10 px-1.5 py-px text-[10px] font-semibold text-sky-200">Automatic</span>@endif
                                        </p>
                                        <p class="text-xs text-brand-100/50">{{ $item->hint }}</p>
                                        <p class="mt-1.5 flex flex-wrap gap-1.5 text-[11px]">
                                            <span class="rounded-md bg-white/[0.06] px-2 py-0.5 text-brand-100/70">👤 {{ $item->owner?->name ?? 'Account manager' }}</span>
                                            <span class="rounded-md bg-white/[0.06] px-2 py-0.5 text-brand-100/70">⏱ {{ $item->due_days }} {{ Str::plural('day', $item->due_days) }}</span>
                                            @if ($item->needs_link)<span class="rounded-md bg-white/[0.06] px-2 py-0.5 text-brand-100/70">🔗 Link needed</span>@endif
                                        </p>
                                    </div>
                                    @if ($isAdmin)
                                        <button type="button" @click="edit = !edit" class="shrink-0 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-brand-300 hover:bg-white/[0.06] hover:text-white" x-text="edit ? 'Close' : 'Edit'"></button>
                                        <form data-quiet method="POST" action="{{ route('client-setup.items.toggle', $item) }}" onsubmit="return confirm('Retire “{{ addslashes($item->label) }}”? Its open To-dos close for every client.')">@csrf
                                            <button class="rounded-lg px-2.5 py-1.5 text-xs text-brand-100/50 hover:bg-white/[0.06] hover:text-red-300">Retire</button>
                                        </form>
                                    @endif
                                </div>
                                @if ($isAdmin)
                                    <form x-show="edit" x-cloak x-transition method="POST" action="{{ route('client-setup.items.update', $item) }}" class="mt-3 grid gap-2 rounded-xl bg-[#0f2230]/60 p-3 sm:grid-cols-2 lg:grid-cols-3">
                                        @csrf @method('PUT')
                                        <label class="text-[11px] text-brand-100/55">Name<input name="label" value="{{ $item->label }}" required maxlength="120" class="{{ $input }} mt-1 w-full"></label>
                                        <label class="text-[11px] text-brand-100/55">Group<input name="group" value="{{ $item->group }}" list="setup-groups" required maxlength="40" class="{{ $input }} mt-1 w-full"></label>
                                        <label class="text-[11px] text-brand-100/55 sm:col-span-2 lg:col-span-1">What counts as done<input name="hint" value="{{ $item->hint }}" maxlength="300" class="{{ $input }} mt-1 w-full"></label>
                                        <label class="text-[11px] text-brand-100/55">Who does it
                                            <select name="owner_id" class="{{ $input }} mt-1 w-full"><option value="">Each client's account manager</option>@foreach ($staff as $u)<option value="{{ $u->id }}" @selected($item->owner_id === $u->id)>{{ $u->name }}</option>@endforeach</select>
                                        </label>
                                        <label class="text-[11px] text-brand-100/55">Due
                                            <select name="due_days" class="{{ $input }} mt-1 w-full"><option value="1" @selected($item->due_days === 1)>In 1 day</option><option value="2" @selected($item->due_days === 2)>In 2 days</option></select>
                                        </label>
                                        <div class="flex items-end justify-between gap-3">
                                            <label class="flex h-10 items-center gap-2 text-xs text-brand-100/70"><input type="checkbox" name="needs_link" value="1" @checked($item->needs_link) class="rounded border-white/20 bg-[#0f2230]"> Link needed as proof</label>
                                            <button class="h-10 rounded-xl bg-brand-400 px-4 text-sm font-bold text-brand-900 hover:bg-brand-300">Save</button>
                                        </div>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
            <datalist id="setup-groups">@foreach ($groups->keys() as $g)<option value="{{ $g }}">@endforeach</datalist>

            @if ($isAdmin)
                <form method="POST" action="{{ route('client-setup.items.store') }}" class="{{ $card }} grid gap-2 border-dashed p-4 sm:grid-cols-2 lg:grid-cols-3" x-data="{ open: false }">
                    @csrf
                    <button type="button" x-show="!open" @click="open = true" class="text-left text-sm font-semibold text-brand-300 hover:text-white sm:col-span-2 lg:col-span-3">+ Add an item every DM client must have</button>
                    <template x-if="open"><p class="text-sm font-semibold text-white sm:col-span-2 lg:col-span-3">New item</p></template>
                    <label x-show="open" x-cloak class="text-[11px] text-brand-100/55">Name<input name="label" required maxlength="120" placeholder="e.g. Google Ads account" class="{{ $input }} mt-1 w-full"></label>
                    <label x-show="open" x-cloak class="text-[11px] text-brand-100/55">Group<input name="group" list="setup-groups" required maxlength="40" placeholder="Google & Meta" class="{{ $input }} mt-1 w-full"></label>
                    <label x-show="open" x-cloak class="text-[11px] text-brand-100/55 sm:col-span-2 lg:col-span-1">What counts as done<input name="hint" maxlength="300" class="{{ $input }} mt-1 w-full"></label>
                    <label x-show="open" x-cloak class="text-[11px] text-brand-100/55">Who does it
                        <select name="owner_id" class="{{ $input }} mt-1 w-full"><option value="">Each client's account manager</option>@foreach ($staff as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select>
                    </label>
                    <label x-show="open" x-cloak class="text-[11px] text-brand-100/55">Due
                        <select name="due_days" class="{{ $input }} mt-1 w-full"><option value="1">In 1 day</option><option value="2">In 2 days</option></select>
                    </label>
                    <div x-show="open" x-cloak class="flex items-end justify-between gap-3">
                        <label class="flex h-10 items-center gap-2 text-xs text-brand-100/70"><input type="checkbox" name="needs_link" value="1" class="rounded border-white/20 bg-[#0f2230]"> Link needed as proof</label>
                        <button class="h-10 rounded-xl bg-brand-400 px-4 text-sm font-bold text-brand-900 hover:bg-brand-300">Add to every DM client</button>
                    </div>
                </form>
                @if ($retired->isNotEmpty())
                    <p class="text-xs text-brand-100/45">Retired (tap to bring back):
                        @foreach ($retired as $item)
                            <form data-quiet method="POST" action="{{ route('client-setup.items.toggle', $item) }}" class="inline">@csrf
                                <button class="ml-1 rounded-md bg-white/[0.05] px-2 py-0.5 hover:text-white">{{ $item->label }}</button>
                            </form>
                        @endforeach
                    </p>
                @endif
            @endif
        </section>

        {{-- ═══ DM clients ═══ --}}
        <section x-show="tab === 'dm'" x-cloak x-transition.opacity.duration.150ms class="space-y-3">
            <p class="text-sm text-brand-100/60">Which clients get the mandatory setup. Switch one on and its missing items go out as To-dos; switch it off and they close.</p>
            <div class="{{ $card }} divide-y divide-white/[0.05]">
                @foreach ($clients as $c)
                    <form method="POST" action="{{ route('client-setup.dm', $c) }}" class="flex items-center gap-3 px-4 py-3">
                        @csrf
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium {{ $c->is_dm ? 'text-white' : 'text-brand-100/60' }}">{{ $c->name }}</span>
                            <span class="text-[11px] text-brand-100/40">{{ $c->client_type === 'occasion' ? 'Occasion client' : 'Regular client' }}</span>
                        </span>
                        <button type="submit" role="switch" aria-checked="{{ $c->is_dm ? 'true' : 'false' }}" aria-label="{{ $c->name }} is a DM client" @disabled(! $canEdit)
                                class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition disabled:opacity-50 {{ $c->is_dm ? 'bg-brand-400' : 'bg-white/15' }}">
                            <span class="inline-block h-5 w-5 rounded-full bg-white shadow transition {{ $c->is_dm ? 'translate-x-[22px]' : 'translate-x-0.5' }}"></span>
                        </button>
                    </form>
                @endforeach
            </div>
        </section>
    </div>
</x-app-layout>
