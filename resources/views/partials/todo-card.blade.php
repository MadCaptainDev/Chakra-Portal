@php
    use App\Models\Todo;
    use App\Models\TodoUpdate;

    /*
     * One to-do, as it stood on the day being read.
     *
     * Three audiences, one card. $editable is the person whose job it is (or
     * who asked for it); $reviewable is a manager, who can give a verdict on
     * finished work and nothing else; everybody else reads.
     *
     * Layout: a round tick on the left finishes it in one tap; the one next
     * step (Start / Resume) is the only button showing; everything else lives
     * in the ⋯ menu, so a long list reads as a list and not a wall of buttons.
     */
    $editable = $editable ?? false;
    $reviewable = $reviewable ?? false;

    // The status it HAD on this day, replayed from the history -- not the one
    // it has now.
    $shown = $todo->statusOn($day);
    $isPast = ! $day->isToday();
    $drifted = $isPast && $shown !== $todo->status;

    $moved = (int) ($todo->deferrals_count ?? 0);
    $overdue = $todo->isOverdueOn($day);
    $span = $todo->spanDays();
    $waiting = $todo->awaitsReview();
    $open = $todo->isOpen();
    $done = $shown === Todo::STATUS_COMPLETED;
    $dropped = $shown === Todo::STATUS_CANCELLED;

    $due = $todo->due_on;
    $dueLabel = match (true) {
        $due->isToday() => 'Today',
        $due->isTomorrow() => 'Tomorrow',
        $due->isYesterday() => 'Yesterday',
        default => $due->format('D j M'),
    };

    $ring = match (true) {
        $todo->wasSentBack() => 'ring-red-400/40 bg-red-500/[0.06]',
        $overdue => 'ring-amber-400/30 bg-amber-400/[0.04]',
        $shown === Todo::STATUS_STARTED => 'ring-brand-400/30 bg-brand-400/[0.06]',
        $shown === Todo::STATUS_BLOCKED => 'ring-red-400/25 bg-white/[0.04]',
        ! $open => 'ring-white/5 bg-white/[0.02]',
        default => 'ring-white/10 bg-white/[0.04]',
    };

    $statusPill = [
        Todo::STATUS_WAITING => ['To do', 'bg-white/10 text-brand-100/70'],
        Todo::STATUS_STARTED => ['In progress', 'bg-brand-400/15 text-brand-200'],
        Todo::STATUS_BLOCKED => ['Blocked', 'bg-red-400/15 text-red-200'],
        Todo::STATUS_COMPLETED => ['Done', 'bg-emerald-400/15 text-emerald-200'],
        Todo::STATUS_CANCELLED => ['Dropped', 'bg-white/5 text-brand-100/50'],
    ][$shown] ?? [ucfirst($shown), 'bg-white/10 text-brand-100/70'];

    $other = $todo->isSelfAssigned() ? null
        : ($todo->user_id === auth()->id() ? $todo->assignedBy : $todo->user);
@endphp

<div x-data="{
        menu: false,
        panel: '{{ match (true) {
            $errors->any() && (int) old('ref') === $todo->id => 'block',
            $errors->any() && (int) old('edit_todo_id') === $todo->id => 'edit',
            $errors->any() && (int) old('review_ref') === $todo->id => 'send',
            default => '',
        } }}',
        show(p) { this.panel = this.panel === p ? '' : p; this.menu = false; },
     }"
     @keydown.escape="menu = false"
     data-todo="{{ $todo->id }}"
     class="group relative rounded-2xl ring-1 {{ $ring }} transition duration-200 hover:ring-white/20 hover:bg-white/[0.06]">
    <div class="flex items-start gap-3 p-3 sm:p-4">
        {{-- The tick. Open → done; done → back to to-do. --}}
        @if ($editable && ! $dropped)
            <form method="POST" action="{{ route('my.todos.status', $todo) }}" class="shrink-0 pt-0.5">
                @csrf
                <input type="hidden" name="status" value="{{ $open ? Todo::STATUS_COMPLETED : Todo::STATUS_WAITING }}">
                <button type="submit"
                        title="{{ $open ? 'Mark done' : 'Not done — reopen' }}"
                        aria-label="{{ $open ? 'Mark done' : 'Reopen' }}"
                        @class([
                            'grid place-items-center w-6 h-6 rounded-full ring-2 transition duration-150',
                            'ring-emerald-400 bg-emerald-400 text-brand-900' => $done,
                            'ring-white/25 text-transparent hover:ring-emerald-400 hover:text-emerald-300 hover:bg-emerald-400/10' => ! $done,
                        ])>
                    <x-icon name="check" class="w-3.5 h-3.5" />
                </button>
            </form>
        @else
            <span @class([
                'shrink-0 mt-0.5 grid place-items-center w-6 h-6 rounded-full ring-2',
                'ring-emerald-400 bg-emerald-400 text-brand-900' => $done,
                'ring-white/10 text-brand-100/40' => ! $done,
            ])>
                @if ($done)<x-icon name="check" class="w-3.5 h-3.5" />@elseif ($dropped)<span class="text-xs leading-none">–</span>@endif
            </span>
        @endif

        <div class="min-w-0 flex-1">
            <p @class([
                'leading-snug break-words font-semibold',
                'text-white' => $open,
                'text-brand-100/50 line-through decoration-brand-100/30' => ! $open,
            ])>{{ $todo->title }}</p>

            <div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[11px]">
                <span class="inline-flex items-center rounded-full px-2 py-0.5 font-bold {{ $statusPill[1] }}">{{ $statusPill[0] }}</span>

                @if ($todo->reviewLabel())
                    <span @class([
                        'inline-flex items-center gap-1 rounded-full px-2 py-0.5 font-bold',
                        'bg-emerald-400/15 text-emerald-200' => $todo->isApproved(),
                        'bg-red-400/15 text-red-200' => $todo->wasSentBack(),
                    ])>
                        <x-icon :name="$todo->isApproved() ? 'check-circle' : 'alert'" class="w-3 h-3" />
                        {{ $todo->reviewLabel() }}
                    </span>
                @elseif ($waiting)
                    <span class="inline-flex items-center rounded-full bg-indigo-400/15 px-2 py-0.5 font-bold text-indigo-200">Waiting to be checked</span>
                @endif

                @if ($todo->venture)
                    <span class="inline-flex max-w-[14rem] items-center gap-1 truncate rounded-full bg-white/[0.07] px-2 py-0.5 font-semibold text-brand-100/80">
                        <span class="w-1.5 h-1.5 shrink-0 rounded-full bg-brand-300"></span>{{ $todo->venture }}
                    </span>
                @endif

                @if ($open || $isPast)
                    <span @class([
                        'inline-flex items-center gap-1 rounded-full px-2 py-0.5 font-semibold',
                        'bg-amber-400/15 text-amber-200' => $overdue,
                        'text-brand-100/60' => ! $overdue,
                    ])>
                        <x-icon name="calendar" class="w-3 h-3" />
                        {{ $overdue ? 'Overdue · was due '.$dueLabel : 'Due '.$dueLabel }}
                    </span>
                @endif

                @if ($span > 1)
                    <span class="font-semibold text-brand-100/60">Day {{ min($todo->dayOfSpan($day), $span) }}/{{ $span }}</span>
                @endif

                @if ($other)
                    <span class="inline-flex items-center gap-1 text-brand-100/60">
                        <x-avatar :name="$other->name" :src="$other->avatarUrl()" size="xs" />
                        {{ $todo->user_id === auth()->id() ? 'from' : 'for' }} {{ $other->name }}
                    </span>
                @endif

                @if ($moved > 0)
                    <span @class([
                        'inline-flex items-center rounded-full px-2 py-0.5 font-bold',
                        'bg-white/10 text-brand-100/60' => $moved < 3,
                        'bg-amber-400/15 text-amber-200' => $moved >= 3,
                    ])>Moved {{ $moved }}&times;</span>
                @endif

                @if ($drifted)
                    <span class="text-brand-100/40">· now {{ strtolower($todo->statusLabel()) }}</span>
                @endif
            </div>

            @if ($todo->notes)
                <p class="mt-2 whitespace-pre-line text-xs leading-relaxed text-brand-100/65">{{ $todo->notes }}</p>
            @endif

            @if ($todo->kind === Todo::KIND_SETUP && $todo->client_id)
                <a href="{{ route('clients.show', $todo->client_id) }}#setup"
                   class="mt-2 inline-flex h-8 items-center gap-1.5 rounded-lg bg-brand-400/15 px-3 text-xs font-semibold text-brand-200 ring-1 ring-brand-400/30 hover:bg-brand-400/25 hover:text-white">
                    Client setup · open checklist →
                </a>
            @endif

            @if ($todo->wasSentBack() && $todo->review_note)
                <div class="mt-2.5 flex items-start gap-2 rounded-xl bg-red-400/10 px-3 py-2 ring-1 ring-red-400/20">
                    <x-icon name="alert" class="mt-0.5 w-4 h-4 shrink-0 text-red-300" />
                    <p class="min-w-0 text-xs text-red-200">
                        <span class="font-semibold">{{ $todo->reviewer?->name ?? 'A manager' }} sent this back</span> — {{ $todo->review_note }}
                    </p>
                </div>
            @endif

            @if ($shown === Todo::STATUS_BLOCKED && ($why = $todo->updates->last(fn ($u) => $u->to_status === Todo::STATUS_BLOCKED)?->note))
                <p class="mt-2 text-xs text-red-200/80"><span class="font-semibold text-red-200">Blocked:</span> {{ $why }}</p>
            @endif
        </div>

        {{-- Right side: the one next step, then the menu. --}}
        <div class="flex shrink-0 items-center gap-1.5">
            @if ($editable && $open && $todo->status !== Todo::STATUS_STARTED)
                <form method="POST" action="{{ route('my.todos.status', $todo) }}">
                    @csrf
                    <input type="hidden" name="status" value="{{ Todo::STATUS_STARTED }}">
                    <button class="inline-flex h-8 items-center gap-1 rounded-lg bg-white/[0.08] px-3 text-xs font-bold text-white ring-1 ring-white/10 transition hover:bg-brand-400 hover:text-brand-900 hover:ring-brand-400">
                        {{ $todo->status === Todo::STATUS_BLOCKED ? 'Resume' : 'Start' }}
                    </button>
                </form>
            @elseif (! $editable && $reviewable && ! $open && ! $todo->isApproved())
                <form method="POST" action="{{ route('todos.review', $todo) }}">
                    @csrf
                    <input type="hidden" name="review_state" value="{{ Todo::REVIEW_APPROVED }}">
                    <button class="inline-flex h-8 items-center gap-1 rounded-lg bg-emerald-400/15 px-3 text-xs font-bold text-emerald-200 ring-1 ring-emerald-400/30 hover:bg-emerald-400 hover:text-brand-900">
                        <x-icon name="check-circle" class="w-3.5 h-3.5" /> Looks right
                    </button>
                </form>
            @endif

            <div class="relative">
                <button type="button" @click="menu = ! menu" @click.outside="menu = false"
                        aria-label="More actions" :aria-expanded="menu"
                        class="grid place-items-center w-8 h-8 rounded-lg text-brand-100/50 transition hover:bg-white/10 hover:text-white">
                    <svg class="w-4 h-4" viewBox="0 0 20 20" fill="currentColor"><circle cx="4" cy="10" r="1.6"/><circle cx="10" cy="10" r="1.6"/><circle cx="16" cy="10" r="1.6"/></svg>
                </button>

                <div x-show="menu" x-cloak x-transition.origin.top.right.duration.120ms
                     class="absolute right-0 top-9 z-30 w-52 overflow-hidden rounded-xl bg-brand-900/95 p-1 text-sm shadow-2xl shadow-black/40 ring-1 ring-white/10 backdrop-blur">
                    @php $item = 'flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-brand-100/85 hover:bg-white/10 hover:text-white'; @endphp

                    @if ($editable)
                        @if ($open)
                            @if ($todo->status === Todo::STATUS_STARTED)
                                <form method="POST" action="{{ route('my.todos.status', $todo) }}">
                                    @csrf
                                    <input type="hidden" name="status" value="{{ Todo::STATUS_WAITING }}">
                                    <button class="{{ $item }}"><x-icon name="refresh" class="w-4 h-4" /> Not started yet</button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('my.todos.defer', $todo) }}">
                                @csrf
                                <button class="{{ $item }}"><x-icon name="chevron-right" class="w-4 h-4" /> Move to next day</button>
                            </form>
                            <button type="button" class="{{ $item }}" @click="show('block')"><x-icon name="alert" class="w-4 h-4" /> Mark blocked…</button>
                        @elseif ($todo->status === Todo::STATUS_COMPLETED)
                            <a class="{{ $item }}" href="{{ route('my.timesheet', ['month' => $todo->due_on->format('Y-m'), 'task' => $todo->title, 'venture' => $todo->venture]) }}">
                                <x-icon name="clock" class="w-4 h-4" /> Log the hours
                            </a>
                        @else
                            <form method="POST" action="{{ route('my.todos.status', $todo) }}">
                                @csrf
                                <input type="hidden" name="status" value="{{ Todo::STATUS_WAITING }}">
                                <button class="{{ $item }}"><x-icon name="refresh" class="w-4 h-4" /> Bring it back</button>
                            </form>
                        @endif
                        <button type="button" class="{{ $item }}" @click="show('edit')"><x-icon name="pencil" class="w-4 h-4" /> Edit</button>
                    @endif

                    @if ($reviewable && ! $open)
                        @if ($editable || $todo->isApproved())
                            <form method="POST" action="{{ route('todos.review', $todo) }}">
                                @csrf
                                <input type="hidden" name="review_state" value="{{ Todo::REVIEW_APPROVED }}">
                                <button class="{{ $item }}"><x-icon name="check-circle" class="w-4 h-4" /> {{ $todo->isApproved() ? 'Checked' : 'Looks right' }}</button>
                            </form>
                        @endif
                        <button type="button" class="{{ $item }}" @click="show('send')"><x-icon name="alert" class="w-4 h-4" /> Send back…</button>
                    @endif

                    <button type="button" class="{{ $item }}" @click="show('history')">
                        <x-icon name="clock" class="w-4 h-4" /> History <span class="ml-auto text-[11px] text-brand-100/40">{{ $todo->updates->count() }}</span>
                    </button>

                    @if ($editable && $open)
                        <div class="my-1 h-px bg-white/10"></div>
                        <form method="POST" action="{{ route('my.todos.status', $todo) }}"
                              onsubmit="return confirm('Drop this to-do? It stays on the record as dropped.')">
                            @csrf
                            <input type="hidden" name="status" value="{{ Todo::STATUS_CANCELLED }}">
                            <button class="{{ $item }} !text-red-300 hover:!bg-red-400/10"><x-icon name="trash" class="w-4 h-4" /> Drop</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Panels open under the card, one at a time. --}}
    @if ($editable)
        <div x-show="panel === 'block'" x-cloak x-transition.opacity.duration.150ms class="border-t border-white/10 px-4 py-3 sm:pl-[3.25rem]">
            <form method="POST" action="{{ route('my.todos.status', $todo) }}">
                @csrf
                <input type="hidden" name="status" value="{{ Todo::STATUS_BLOCKED }}">
                <input type="hidden" name="ref" value="{{ $todo->id }}">
                <x-textarea name="note" rows="2" required placeholder="What is holding this up?">{{ (int) old('ref') === $todo->id ? old('note') : '' }}</x-textarea>
                <x-input-error :messages="(int) old('ref') === $todo->id ? $errors->get('note') : []" class="mt-2" />
                <div class="mt-2 flex gap-2">
                    <x-btn size="sm" variant="danger">Mark blocked</x-btn>
                    <x-btn size="sm" variant="ghost" type="button" @click="panel = ''">Cancel</x-btn>
                </div>
            </form>
        </div>

        <div x-show="panel === 'edit'" x-cloak x-transition.opacity.duration.150ms class="border-t border-white/10 px-4 py-4 sm:pl-[3.25rem]">
            @include('my._todo-form', ['todo' => $todo, 'day' => $day])
            <div class="mt-3 flex items-center gap-2">
                <x-btn size="sm" variant="ghost" type="button" @click="panel = ''">Cancel</x-btn>
                <form method="POST" action="{{ route('my.todos.destroy', $todo) }}" class="ml-auto"
                      onsubmit="return confirm('Delete this to-do and its whole history?')">
                    @csrf
                    @method('DELETE')
                    <x-btn size="sm" variant="ghost" icon="trash">Delete</x-btn>
                </form>
            </div>
        </div>
    @endif

    @if ($reviewable)
        <div x-show="panel === 'send'" x-cloak x-transition.opacity.duration.150ms class="border-t border-white/10 px-4 py-3 sm:pl-[3.25rem]">
            <form method="POST" action="{{ route('todos.review', $todo) }}">
                @csrf
                <input type="hidden" name="review_state" value="{{ Todo::REVIEW_REJECTED }}">
                <input type="hidden" name="review_ref" value="{{ $todo->id }}">
                <x-textarea name="review_note" rows="2" required placeholder="What needs doing before this is right?">{{ (int) old('review_ref') === $todo->id ? old('review_note') : '' }}</x-textarea>
                <x-input-error :messages="(int) old('review_ref') === $todo->id ? $errors->get('review_note') : []" class="mt-2" />
                <p class="mt-1 text-[11px] text-brand-100/60">This goes straight back on their board as started.</p>
                <div class="mt-2"><x-btn size="sm" variant="danger">Send back</x-btn></div>
            </form>
        </div>
    @endif

    <div x-show="panel === 'history'" x-cloak x-transition.opacity.duration.150ms class="border-t border-white/10 px-4 py-3 sm:pl-[3.25rem]">
        <ol class="relative space-y-2.5 border-l border-white/10 pl-4">
            @forelse ($todo->updates as $update)
                <li class="relative text-xs text-brand-100/70">
                    <span class="absolute -left-[1.3rem] top-1 w-2 h-2 rounded-full bg-brand-400/70 ring-2 ring-brand-900"></span>
                    <span class="tabular-nums text-brand-100/45">{{ $update->created_at->format('j M') }} · {{ $update->timeLabel() }}</span>
                    <span class="ml-1">
                        @if ($update->action === TodoUpdate::MOVED)
                            Moved {{ $update->from_on?->format('D j M') }} → {{ $update->to_on?->format('D j M') }}
                        @elseif ($update->action === TodoUpdate::REVIEWED)
                            <span class="font-semibold">{{ $update->to_status ? 'Sent back' : 'Checked off' }}</span>
                        @elseif ($update->to_status)
                            {{ Todo::STATUSES[$update->to_status] ?? $update->to_status }}
                        @else
                            {{ $update->actionLabel() }}
                        @endif
                        @if ($update->note)<span class="text-brand-100/55">— {{ $update->note }}</span>@endif
                        @if ($update->user && $update->user_id !== $todo->user_id)<span class="text-brand-100/45">by {{ $update->user->name }}</span>@endif
                    </span>
                </li>
            @empty
                <li class="text-xs text-brand-100/50">Nothing recorded yet.</li>
            @endforelse
        </ol>
    </div>
</div>
