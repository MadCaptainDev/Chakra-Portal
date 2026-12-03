{{--
    Client setup To-dos (Google Business Profile, Meta ad account, ...) as one
    checklist card per client, instead of a card per item. Ticking an item is
    the same status change as finishing the To-do, which also ticks the
    client's own checklist (Todo::booted -> ClientSetup::todoFinished).

    $setup     Collection<Todo> from Todo::setupChecklist()
    $title     section heading
    $subtitle  optional
--}}
@php
    use App\Models\Todo;

    $viewer = auth()->user();
    $waited = function (Todo $t): string {
        $m = (int) $t->created_at->diffInMinutes(now());

        return $m >= 2880 ? intdiv($m, 1440).'d '.intdiv($m % 1440, 60).'h'
            : ($m >= 60 ? intdiv($m, 60).'h '.str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT).'m' : $m.'m');
    };
    $late = fn (Todo $t) => $t->isOpen() && $t->due_on && $t->due_on->lt(today());

    $cards = $setup->groupBy('client_id')->map(function ($items) use ($late) {
        $open = $items->filter->isOpen();

        return [
            'client' => $items->first()->client,
            'items' => $items->sortBy(fn (Todo $t) => [$t->isOpen() ? 0 : 1, $t->setupItem?->sort_order ?? 999, $t->id])->values(),
            'open' => $open->count(),
            'late' => $open->filter($late)->count(),
            'oldest' => $open->min('created_at'),
            'people' => $open->pluck('user.name')->filter()->unique()->values(),
        ];
    })->sortBy(fn ($c) => [$c['open'] ? 0 : 1, -$c['late'], $c['oldest']?->timestamp ?? PHP_INT_MAX, $c['client']?->name])->values();

    $openTotal = $setup->filter->isOpen()->count();
    $lateTotal = $cards->sum('late');
@endphp

@if ($cards->isNotEmpty())
    <section class="space-y-3" data-testid="setup-checklist">
        <div class="flex flex-wrap items-end justify-between gap-2 px-1">
            <div>
                <h2 class="text-base font-semibold text-white">{{ $title ?? 'Client setup' }}</h2>
                <p class="text-xs text-brand-100/60">
                    {{ $subtitle ?? '' }}
                    {{ $openTotal }} {{ Str::plural('item', $openTotal) }} left across {{ $cards->where('open', '>', 0)->count() }} {{ Str::plural('client', $cards->where('open', '>', 0)->count()) }}
                    @if ($lateTotal)
                        · <span class="font-semibold text-red-300">{{ $lateTotal }} overdue</span>
                    @endif
                </p>
            </div>
            <a href="{{ route('client-setup.index') }}" class="text-xs font-semibold text-brand-300 hover:text-white">All clients' setup →</a>
        </div>

        <div class="grid gap-3 lg:grid-cols-2">
            @foreach ($cards as $card)
                @php $client = $card['client']; @endphp
                <div @class([
                        'rounded-xl p-4 ring-1',
                        'bg-red-500/[0.06] ring-red-400/30' => $card['late'] > 0,
                        'bg-white/[0.04] ring-white/10' => $card['late'] === 0,
                     ])
                     data-client="{{ $client?->id }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate font-semibold text-white">{{ $client?->display_name ?: $client?->name ?: 'Client' }}</p>
                            <p class="mt-0.5 text-xs text-brand-100/60">
                                @if ($card['open'])
                                    {{ $card['open'] }} left
                                    @if ($card['people']->isNotEmpty()) · {{ $card['people']->join(', ') }} @endif
                                    @if ($card['oldest']) · waiting since {{ $card['oldest']->format('D j M') }} @endif
                                @else
                                    <span class="text-emerald-300">All done for this day ✓</span>
                                @endif
                            </p>
                        </div>
                        @if ($client)
                            <a href="{{ route('clients.show', $client->id) }}#setup"
                               class="inline-flex h-8 shrink-0 items-center rounded-lg bg-brand-400/15 px-2.5 text-xs font-semibold text-brand-200 ring-1 ring-brand-400/30 hover:bg-brand-400/25 hover:text-white">
                                Checklist →
                            </a>
                        @endif
                    </div>

                    <ul class="mt-3 divide-y divide-white/[0.06]">
                        @foreach ($card['items'] as $t)
                            @php
                                $isLate = $late($t);
                                $label = $t->setupItem?->label ?? \Illuminate\Support\Str::after($t->title, ' — ');
                                $canTick = $t->isOpen() && $t->isWritableBy($viewer);
                            @endphp
                            <li class="flex items-center gap-3 py-2">
                                @if ($canTick)
                                    <form method="POST" action="{{ route('my.todos.status', $t) }}" class="shrink-0">
                                        @csrf
                                        <input type="hidden" name="status" value="{{ Todo::STATUS_COMPLETED }}">
                                        <button type="submit" title="Mark {{ $label }} done" aria-label="Mark {{ $label }} done"
                                                class="flex h-7 w-7 items-center justify-center rounded-full border-2 border-white/30 text-transparent hover:border-emerald-400 hover:bg-emerald-400/15 hover:text-emerald-300">
                                            ✓
                                        </button>
                                    </form>
                                @elseif ($t->isOpen())
                                    <span class="h-7 w-7 shrink-0 rounded-full border-2 border-white/15" aria-hidden="true"></span>
                                @else
                                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-emerald-500/80 text-sm font-bold text-white" aria-label="Done">✓</span>
                                @endif

                                <div class="min-w-0 flex-1">
                                    <p @class(['truncate text-sm', 'text-white' => $t->isOpen(), 'text-brand-100/50 line-through' => ! $t->isOpen()])>{{ $label }}</p>
                                    @if ($t->isOpen())
                                        <p class="text-[11px] text-brand-100/55">
                                            {{ $t->user?->name }}
                                            @if ($t->setupItem?->needs_link) · needs the link on the checklist @endif
                                        </p>
                                    @endif
                                </div>

                                @if ($t->isOpen())
                                    <span @class([
                                            'shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold',
                                            'bg-red-500/20 text-red-200' => $isLate,
                                            'bg-amber-400/15 text-amber-200' => ! $isLate && $t->due_on?->isToday(),
                                            'bg-white/[0.08] text-brand-100/70' => ! $isLate && ! $t->due_on?->isToday(),
                                          ])
                                          title="Due {{ $t->due_on?->format('D j M') }}">
                                        {{ $isLate ? 'overdue · ' : '' }}waiting {{ $waited($t) }}
                                    </span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </section>
@endif
