@php
    use App\Models\Todo;

    /*
     * My To-dos. Plain to-dos only -- editing videos live on My Editing /
     * Editor Updates (Todo::scopeTodoBoard), client setup renders as
     * per-client checklists under the list.
     */
    $statusOn = fn ($todo) => $todo->statusOn($day);

    $open = $todos->filter(fn ($todo) => in_array($statusOn($todo), Todo::OPEN_STATUSES, true));
    $finished = $todos->reject(fn ($todo) => in_array($statusOn($todo), Todo::OPEN_STATUSES, true));
    $doneCount = $finished->filter(fn ($todo) => $statusOn($todo) === Todo::STATUS_COMPLETED)->count();
    $sentBack = $todos->filter(fn ($todo) => $todo->wasSentBack());

    $overdue = $open->filter(fn ($todo) => $todo->isOverdueOn($day));
    $rest = $open->reject(fn ($todo) => $todo->isOverdueOn($day));
    $groups = [
        ['key' => 'overdue', 'title' => 'Overdue', 'dot' => 'bg-amber-400', 'items' => $overdue],
        ['key' => 'started', 'title' => 'In progress', 'dot' => 'bg-brand-400', 'items' => $rest->filter(fn ($t) => $statusOn($t) === Todo::STATUS_STARTED)],
        ['key' => 'waiting', 'title' => 'To do', 'dot' => 'bg-white/40', 'items' => $rest->filter(fn ($t) => $statusOn($t) === Todo::STATUS_WAITING)],
        ['key' => 'blocked', 'title' => 'Blocked', 'dot' => 'bg-red-400', 'items' => $rest->filter(fn ($t) => $statusOn($t) === Todo::STATUS_BLOCKED)],
    ];

    // Progress counts only work that was meant to be done (dropped is neither).
    $counted = $open->count() + $doneCount;
    $pct = $counted ? (int) round($doneCount / $counted * 100) : 0;
    $circ = 2 * M_PI * 26;

    $setupOpen = $setup->filter->isOpen()->count();
    $tabs = [
        'mine' => ['label' => 'My day', 'count' => $open->count()],
        'asked' => ['label' => 'I asked for', 'count' => $assigned->filter->isOpen()->count() + $setupAsked->filter->isOpen()->count()],
        'later' => ['label' => 'Coming up', 'count' => $later->count()],
    ];

    $greeting = match (true) {
        now()->hour < 12 => 'Good morning',
        now()->hour < 17 => 'Good afternoon',
        default => 'Good evening',
    };
    $firstName = Str::of(auth()->user()->name)->before(' ');
@endphp

<x-app-layout title="My to-dos">
    <x-slot name="header">
        <x-page-header title="To-dos" eyebrow="Your work"
                       subtitle="Your own jobs and the ones handed to you. Editing videos live on My Editing.">
            <x-slot name="actions">
                <x-btn :href="route('my.editing')" variant="secondary" icon="film-cut">My Editing</x-btn>
                <x-btn :href="route('my.timesheet')" variant="secondary" icon="clock">Timesheet</x-btn>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="mx-auto max-w-4xl space-y-5" data-quiet-forms
         x-data="{ tab: '{{ $todos->isEmpty() && $setup->isEmpty() && ($assigned->isNotEmpty() || $setupAsked->isNotEmpty()) ? 'asked' : 'mine' }}' }">

        {{-- ——— Hero: the day, how far through it, and the week around it ——— --}}
        <section data-quiet-region="todo-hero" class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-brand-700/40 via-brand-800/40 to-brand-900/60 p-5 sm:p-6 ring-1 ring-white/10">
            <div class="pointer-events-none absolute -right-16 -top-16 h-56 w-56 rounded-full bg-brand-400/10 blur-3xl"></div>

            <div class="relative flex flex-wrap items-center justify-between gap-5">
                <div class="flex items-center gap-4">
                    <div class="relative h-16 w-16 shrink-0">
                        <svg viewBox="0 0 64 64" class="h-16 w-16 -rotate-90">
                            <circle cx="32" cy="32" r="26" fill="none" stroke="currentColor" stroke-width="6" class="text-white/10" />
                            <circle cx="32" cy="32" r="26" fill="none" stroke="currentColor" stroke-width="6" stroke-linecap="round"
                                    class="{{ $pct === 100 ? 'text-emerald-400' : 'text-brand-400' }} transition-all duration-700"
                                    stroke-dasharray="{{ $circ }}" stroke-dashoffset="{{ $circ * (1 - $pct / 100) }}" />
                        </svg>
                        <span class="absolute inset-0 grid place-items-center text-sm font-bold tabular-nums text-white">{{ $pct }}%</span>
                    </div>
                    <div class="min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-wider text-brand-200/70">
                            {{ $day->isToday() ? $greeting.', '.$firstName : ($day->isPast() ? 'Looking back' : 'Looking ahead') }}
                        </p>
                        <h2 class="text-2xl font-bold leading-tight text-white">
                            {{ $day->isToday() ? 'Today' : ($day->isTomorrow() ? 'Tomorrow' : ($day->isYesterday() ? 'Yesterday' : $day->format('l'))) }}
                            <span class="font-medium text-brand-100/50">· {{ $day->format('j M') }}</span>
                        </h2>
                        <p class="mt-0.5 text-sm text-brand-100/70">
                            @if ($counted === 0)
                                Nothing planned yet.
                            @elseif ($open->isEmpty())
                                All {{ $doneCount }} done. Nice.
                            @else
                                <span class="font-semibold text-white">{{ $open->count() }} left</span> · {{ $doneCount }} done
                                @if ($overdue->isNotEmpty()) · <span class="font-semibold text-amber-200">{{ $overdue->count() }} overdue</span>@endif
                            @endif
                        </p>
                    </div>
                </div>

                {{-- Week strip --}}
                <nav class="flex items-center gap-1" aria-label="Pick a day">
                    <a href="{{ route('my.todos', ['date' => $day->copy()->subWeek()->toDateString()]) }}"
                       class="grid h-9 w-7 place-items-center rounded-lg text-brand-100/50 hover:bg-white/10 hover:text-white" aria-label="Previous week">
                        <x-icon name="chevron-left" class="h-4 w-4" />
                    </a>
                    @foreach ($week as $w)
                        @php
                            $sel = $w['date']->isSameDay($day);
                            $isToday = $w['date']->isToday();
                        @endphp
                        <a href="{{ route('my.todos', ['date' => $w['date']->toDateString()]) }}"
                           @class([
                               'flex w-10 flex-col items-center rounded-xl py-1.5 transition',
                               'bg-white text-brand-900 shadow-lg shadow-black/20' => $sel,
                               'text-brand-100/70 hover:bg-white/10 hover:text-white' => ! $sel,
                           ])
                           @if ($sel) aria-current="date" @endif>
                            <span class="text-[10px] font-semibold uppercase">{{ $w['date']->format('D') }}</span>
                            <span @class(['text-sm font-bold tabular-nums', 'text-brand-300' => $isToday && ! $sel])>{{ $w['date']->format('j') }}</span>
                            <span class="mt-0.5 flex h-1.5 items-center gap-0.5">
                                @for ($i = 0; $i < min($w['open'], 3); $i++)
                                    <span @class(['h-1 w-1 rounded-full', 'bg-brand-600' => $sel, 'bg-brand-300' => ! $sel])></span>
                                @endfor
                            </span>
                        </a>
                    @endforeach
                    <a href="{{ route('my.todos', ['date' => $day->copy()->addWeek()->toDateString()]) }}"
                       class="grid h-9 w-7 place-items-center rounded-lg text-brand-100/50 hover:bg-white/10 hover:text-white" aria-label="Next week">
                        <x-icon name="chevron-right" class="h-4 w-4" />
                    </a>
                </nav>
            </div>

            @unless ($day->isToday())
                <a href="{{ route('my.todos') }}" class="relative mt-3 inline-flex text-xs font-semibold text-brand-300 hover:text-white">← Back to today</a>
            @endunless
        </section>

        {{-- Work sent back: the one thing here somebody else is waiting on. --}}
        <div data-quiet-region="todo-sent-back">
        @if ($sentBack->isNotEmpty())
            <div class="flex items-start gap-3 rounded-2xl bg-red-400/10 p-4 ring-1 ring-red-400/30">
                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-red-400/15 text-red-300"><x-icon name="alert" class="h-5 w-5" /></span>
                <div class="min-w-0">
                    <p class="font-semibold text-red-200">{{ $sentBack->count() }} {{ Str::plural('to-do', $sentBack->count()) }} sent back to you</p>
                    <p class="mt-0.5 text-sm text-red-200/80">The reason is on the card — it is back on your list as in progress.</p>
                </div>
            </div>
        @endif
        </div>

        <div data-quiet-region="todo-composer">@include('my._todo-composer', ['day' => $day])</div>

        <div data-quiet-region="todo-tabs"><x-tab-nav :tabs="$tabs" /></div>

        {{-- ——— My day ——— --}}
        <div x-show="tab === 'mine'" x-cloak class="space-y-6" data-quiet-region="todo-mine">
            @if ($todos->isEmpty())
                <div class="rounded-2xl border border-dashed border-white/10 px-6 py-10 text-center">
                    <div class="mx-auto grid h-12 w-12 place-items-center rounded-2xl bg-emerald-400/10 text-emerald-300 ring-1 ring-emerald-400/20">
                        <x-icon name="check-circle" class="h-6 w-6" />
                    </div>
                    <p class="mt-3 font-semibold text-white">Clear for {{ $day->isToday() ? 'today' : $day->format('D j M') }}</p>
                    <p class="mt-1 text-sm text-brand-100/60">Type in the box above to add one — press <kbd class="rounded bg-white/10 px-1">/</kbd> to jump there.</p>
                </div>
            @endif

            @foreach ($groups as $group)
                @continue($group['items']->isEmpty())
                <section>
                    <h3 class="mb-2 flex items-center gap-2 px-1 text-xs font-bold uppercase tracking-wider text-brand-100/60">
                        <span class="h-2 w-2 rounded-full {{ $group['dot'] }}"></span>
                        {{ $group['title'] }}
                        <span class="rounded-full bg-white/10 px-1.5 py-px text-[10px] tabular-nums text-brand-100/70">{{ $group['items']->count() }}</span>
                    </h3>
                    <div class="space-y-2">
                        @foreach ($group['items'] as $todo)
                            @include('partials.todo-card', ['todo' => $todo, 'day' => $day, 'editable' => true])
                        @endforeach
                    </div>
                </section>
            @endforeach

            @if ($finished->isNotEmpty())
                <section x-data="{ showDone: JSON.parse(sessionStorage.getItem('todos.showDone') ?? '{{ $open->isEmpty() || $finished->count() <= 3 ? 'true' : 'false' }}') }"
                         x-init="$watch('showDone', v => sessionStorage.setItem('todos.showDone', JSON.stringify(v)))">
                    <button type="button" @click="showDone = ! showDone"
                            class="mb-2 flex w-full items-center gap-2 px-1 text-xs font-bold uppercase tracking-wider text-brand-100/60 hover:text-white">
                        <span class="h-2 w-2 rounded-full bg-emerald-400"></span>
                        Done
                        <span class="rounded-full bg-white/10 px-1.5 py-px text-[10px] tabular-nums text-brand-100/70">{{ $finished->count() }}</span>
                        <x-icon name="chevron-right" class="h-3.5 w-3.5 transition" x-bind:class="showDone ? 'rotate-90' : ''" />
                    </button>
                    <div x-show="showDone" x-cloak class="space-y-2">
                        @foreach ($finished as $todo)
                            @include('partials.todo-card', ['todo' => $todo, 'day' => $day, 'editable' => true])
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($setup->isNotEmpty())
                <section x-data="{ showSetup: JSON.parse(sessionStorage.getItem('todos.showSetup') ?? '{{ $todos->isEmpty() ? 'true' : 'false' }}') }"
                         x-init="$watch('showSetup', v => sessionStorage.setItem('todos.showSetup', JSON.stringify(v)))" class="rounded-2xl bg-white/[0.02] p-1 ring-1 ring-white/10">
                    <button type="button" @click="showSetup = ! showSetup"
                            class="flex w-full items-center gap-3 rounded-xl px-4 py-3 text-left hover:bg-white/[0.04]">
                        <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-brand-400/15 text-brand-300"><x-icon name="clipboard-list" class="h-5 w-5" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-semibold text-white">Client setup checklists</span>
                            <span class="block text-xs text-brand-100/60">{{ $setupOpen }} {{ Str::plural('item', $setupOpen) }} left · ticking one ticks the client's checklist too</span>
                        </span>
                        <x-icon name="chevron-right" class="h-4 w-4 text-brand-100/50 transition" x-bind:class="showSetup ? 'rotate-90' : ''" />
                    </button>
                    <div x-show="showSetup" x-cloak class="px-3 pb-3 pt-1">
                        @include('partials.setup-checklist', ['setup' => $setup, 'title' => ' ', 'subtitle' => ''])
                    </div>
                </section>
            @endif
        </div>

        {{-- ——— I asked for ——— --}}
        <div x-show="tab === 'asked'" x-cloak class="space-y-2" data-quiet-region="todo-asked">
            @forelse ($assigned as $todo)
                @include('partials.todo-card', ['todo' => $todo, 'day' => $day, 'editable' => true])
            @empty
                @if ($setupAsked->isEmpty())
                    <div class="rounded-2xl border border-dashed border-white/10 px-6 py-10 text-center">
                        <p class="font-semibold text-white">You haven't handed anyone a job for this day</p>
                        <p class="mt-1 text-sm text-brand-100/60">In the box above, pick a person instead of “Me” to hand work over — they get a notification.</p>
                    </div>
                @endif
            @endforelse

            @if ($setupAsked->isNotEmpty())
                <div class="pt-4">
                    @include('partials.setup-checklist', ['setup' => $setupAsked, 'title' => 'Client setup you assigned'])
                </div>
            @endif
        </div>

        {{-- ——— Coming up ——— --}}
        <div x-show="tab === 'later'" x-cloak class="space-y-5" data-quiet-region="todo-later">
            @forelse ($later->groupBy(fn ($t) => $t->starts_on->toDateString()) as $date => $items)
                @php $d = \Illuminate\Support\Carbon::parse($date); @endphp
                <section>
                    <h3 class="mb-2 px-1 text-xs font-bold uppercase tracking-wider text-brand-100/60">
                        {{ $d->isTomorrow() ? 'Tomorrow' : $d->format('l j M') }}
                    </h3>
                    <div class="space-y-2">
                        @foreach ($items as $todo)
                            @include('partials.todo-card', ['todo' => $todo, 'day' => $todo->starts_on, 'editable' => true])
                        @endforeach
                    </div>
                </section>
            @empty
                <div class="rounded-2xl border border-dashed border-white/10 px-6 py-10 text-center">
                    <p class="font-semibold text-white">Nothing lined up after {{ $day->format('D j M') }}</p>
                    <p class="mt-1 text-sm text-brand-100/60">Open “More” in the add box to start a job on a later day.</p>
                </div>
            @endforelse
        </div>
    </div>
</x-app-layout>
