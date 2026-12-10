@php
    use App\Models\Todo;
    $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
    $role = $user->employeeRecord?->role ?: ($user->isAdmin() ? 'Admin' : 'Team member');
    $card = $s['scorecard'];
    $lightBg = ['green' => 'bg-emerald-400', 'amber' => 'bg-amber-400', 'red' => 'bg-red-400', 'none' => 'bg-white/25'];
    $lightText = ['green' => 'text-emerald-300', 'amber' => 'text-amber-300', 'red' => 'text-red-300', 'none' => 'text-brand-100/60'];
    // Attendance chip per day. Labels are generic on purpose: a leave's reason never shows here.
    $chip = [
        'present' => ['P', 'Present', 'bg-emerald-500 text-white'],
        'sunday_worked' => ['P', 'Worked Sunday', 'bg-emerald-500 text-white'],
        'holiday_worked' => ['P', 'Worked holiday', 'bg-emerald-500 text-white'],
        'absent' => ['A', 'Absent', 'bg-red-500 text-white'],
        'leave' => ['L', 'Leave', 'bg-violet-500 text-white'],
        'comp_off' => ['L', 'Leave', 'bg-violet-500 text-white'],
        'half_leave' => ['½', 'Half day leave', 'bg-violet-400 text-white'],
        'holiday' => ['H', 'Holiday', 'bg-sky-500/70 text-white'],
        'weekly_off' => ['–', 'Sunday', 'bg-white/[0.06] text-brand-100/40'],
        'today' => ['•', 'Today', 'bg-white/15 text-white'],
    ];
    $panels = ['this' => $s['months']['this'], 'last' => $s['months']['last']];
    // Posted, Delivered, Ready (editing done, not posted yet).
    $state = [
        'posted' => ['Posted', 'bg-brand-400', 'bg-brand-400/15 text-brand-200 ring-brand-400/25'],
        'delivered' => ['Delivered', 'bg-teal-300', 'bg-teal-300/15 text-teal-200 ring-teal-300/25'],
        'ready' => ['Ready, not posted', 'bg-amber-300', 'bg-amber-300/15 text-amber-200 ring-amber-300/25'],
    ];
    $open = fn ($v) => $v->item_id ? route('planner.index', ['item' => $v->item_id]) : null;
@endphp
<x-app-layout :title="$user->name">
    <x-slot name="header">
        <x-page-header :title="$user->name" eyebrow="Employee details" :subtitle="$role.($s['joined'] ? ' · Joined '.$s['joined']->format('j M Y').' · '.$s['tenure'] : '')">
            <x-slot name="actions">
                <x-btn :href="route('attendance.index', ['user' => $user->id])" variant="secondary">Attendance</x-btn>
                <x-btn :href="route('users.edit', $user)">Edit</x-btn>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="space-y-6" data-employee-details x-data="{ tab: 'this' }">

        {{-- ── Profile + score ─────────────────────────────────────── --}}
        <div class="grid gap-4 lg:grid-cols-3">
            <div class="flex items-center gap-5 rounded-2xl bg-white/[0.04] p-5 ring-1 ring-white/10 lg:col-span-2">
                <x-avatar :name="$user->name" :src="$user->avatarUrl()" size="xl" />
                <dl class="grid flex-1 grid-cols-2 gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
                    <div><dt class="text-[11px] font-semibold uppercase tracking-wider text-brand-100/50">Role</dt><dd class="mt-0.5 font-semibold text-white">{{ $role }}</dd></div>
                    <div><dt class="text-[11px] font-semibold uppercase tracking-wider text-brand-100/50">Joined</dt><dd class="mt-0.5 font-semibold text-white">{{ $s['joined']?->format('j M Y') ?? '—' }}</dd></div>
                    <div><dt class="text-[11px] font-semibold uppercase tracking-wider text-brand-100/50">With us</dt><dd class="mt-0.5 font-semibold text-white">{{ $s['tenure'] ?? '—' }}</dd></div>
                    <div><dt class="text-[11px] font-semibold uppercase tracking-wider text-brand-100/50">Phone</dt><dd class="mt-0.5 text-white">{{ $user->phone ?: '—' }}</dd></div>
                    <div class="min-w-0"><dt class="text-[11px] font-semibold uppercase tracking-wider text-brand-100/50">Email</dt><dd class="mt-0.5 truncate text-white">{{ $user->email }}</dd></div>
                    <div class="min-w-0"><dt class="text-[11px] font-semibold uppercase tracking-wider text-brand-100/50">Reports to</dt><dd class="mt-0.5 truncate text-white">{{ $user->managers->pluck('name')->implode(', ') ?: '—' }}</dd></div>
                </dl>
            </div>

            <div class="flex items-center gap-5 rounded-2xl bg-white/[0.04] p-5 ring-1 ring-white/10">
                <div class="flex flex-col gap-1.5 rounded-xl bg-black/30 p-2 ring-1 ring-white/10" aria-hidden="true">
                    @foreach (['red', 'amber', 'green'] as $l)
                        <span class="block h-5 w-5 rounded-full {{ $card['light'] === $l ? $lightBg[$l] : 'bg-white/10' }}"></span>
                    @endforeach
                </div>
                <div class="min-w-0 flex-1">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-brand-100/50">Score · {{ $card['month']->format('F') }}</p>
                    <p class="mt-1 text-4xl font-extrabold tabular-nums text-white">{{ $card['max'] ? $card['total'] : '—' }}<span class="text-xl text-brand-100/40">{{ $card['max'] ? '/'.$card['max'] : '' }}</span></p>
                    <p class="text-sm font-semibold {{ $lightText[$card['light']] }}">{{ \App\Support\Scorecard::LIGHTS[$card['light']][1] }}</p>
                </div>
                <div class="text-right">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-brand-100/50">Attendance</p>
                    <p class="mt-1 text-4xl font-extrabold tabular-nums text-white">{{ $s['rate'] !== null ? $s['rate'].'%' : '—' }}</p>
                    <p class="text-xs text-brand-100/50">{{ number_format($s['videosTotal']) }} videos · {{ number_format($s['picturesTotal']) }} pictures</p>
                </div>
            </div>
        </div>

        {{-- ── Month switch ────────────────────────────────────────── --}}
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-xl font-bold text-white">Month in detail</h2>
                <p class="text-sm text-brand-100/60">From the editing cards on Editor Updates (and the Chakra Planner before the board started). A video counts once it is approved, posted or delivered, on the day the editor marked it done, never on a day they did not work. Half-done or cancelled work is not counted. Videos are the main count; pictures are separate; stories and YouTube are not counted. Shoots are the shoots they were on the crew for. Each video belongs to one editor, whoever spent the most time on it; others who worked on it show as helped.</p>
            </div>
            <x-tab-nav :tabs="[
                'this' => ['label' => $panels['this']['month']->format('F').' (so far)', 'count' => $panels['this']['videos']],
                'last' => ['label' => $panels['last']['month']->format('F'), 'count' => $panels['last']['videos']],
            ]" />
        </div>

        @foreach ($panels as $key => $m)
            <div x-show="tab === '{{ $key }}'" @if ($key !== 'this') x-cloak @endif class="space-y-5" data-month-panel="{{ $key }}">

                {{-- Headline numbers for the month --}}
                <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <div class="col-span-2 rounded-xl bg-brand-400/10 p-4 ring-1 ring-brand-400/30 sm:p-5 lg:col-span-1">
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-brand-200">Videos completed</p>
                        <p class="mt-1 text-5xl font-extrabold tabular-nums text-white">{{ $m['videos'] }}</p>
                        <p class="mt-1 text-xs text-brand-100/70">{{ $m['posted'] }} posted · {{ $m['delivered'] }} delivered · {{ $m['ready'] }} ready{{ $m['helped'] ? ' · helped on '.$m['helped'] : '' }}</p>
                    </div>
                    <x-stat-card label="Pictures" :value="$m['pictures']" accent="amber">counted separately</x-stat-card>
                    <x-stat-card label="Videos per day worked" :value="$m['perDay'] ?? '—'" accent="brand">
                        @if ($m['best'])Best: {{ $m['best']['videos']->count() }} on {{ $m['best']['date']->format('D j M') }}@else No videos yet @endif
                    </x-stat-card>
                    <x-stat-card label="Hours logged" :value="number_format($m['hours'])" accent="gray">from timesheets</x-stat-card>
                </div>
                <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <x-stat-card label="Shoots" :value="$m['shoots']" accent="brand">on the crew</x-stat-card>
                    <x-stat-card label="Present" :value="$fmt($m['present'])" accent="green">days</x-stat-card>
                    <x-stat-card label="Absent" :value="$fmt($m['absent'])" accent="red">days</x-stat-card>
                    <x-stat-card label="Leave" :value="$fmt($m['leave'])" accent="amber">days</x-stat-card>
                </div>

                {{-- Day by day chart --}}
                <div class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10 sm:p-6">
                    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                        <h3 class="text-lg font-bold text-white">Videos completed, day by day · {{ $m['month']->format('F Y') }}</h3>
                        <div class="flex flex-wrap gap-4 text-xs text-brand-100/70">
                            @foreach ($state as [$label, $bar])<span class="flex items-center gap-1.5"><i class="h-3 w-3 rounded-sm {{ $bar }}"></i>{{ $label }}</span>@endforeach
                            <span class="flex items-center gap-1.5"><i class="flex h-4 w-4 items-center justify-center rounded bg-emerald-500 text-[9px] font-bold text-white">P</i>Present</span>
                            <span class="flex items-center gap-1.5"><i class="flex h-4 w-4 items-center justify-center rounded bg-red-500 text-[9px] font-bold text-white">A</i>Absent</span>
                            <span class="flex items-center gap-1.5"><i class="flex h-4 w-4 items-center justify-center rounded bg-violet-500 text-[9px] font-bold text-white">L</i>Leave</span>
                        </div>
                    </div>
                    <div class="overflow-x-auto pb-1">
                        <div class="grid min-w-[760px] items-end gap-1" style="grid-template-columns: repeat({{ $m['days']->count() }}, minmax(0, 1fr))">
                            @foreach ($m['days'] as $d)
                                @php
                                    $n = $d['videos']->count();
                                    $unit = 170 / $m['peak'];
                                    $c = $chip[$d['status']] ?? null;
                                    $tip = $d['date']->format('D j M').': '.$n.' '.\Illuminate\Support\Str::plural('video', $n).($c ? ' · '.$c[1] : '');
                                @endphp
                                <div class="flex flex-col items-center gap-1 {{ $d['date']->isSunday() ? 'opacity-60' : '' }}" title="{{ $tip }}">
                                    <div class="flex h-[196px] w-full flex-col items-center justify-end">
                                        @if ($n)<span class="mb-1 text-xs font-bold tabular-nums text-white">{{ $n }}</span>@endif
                                        <div class="flex w-full max-w-[26px] flex-col overflow-hidden rounded-t-md">
                                            @foreach (['ready', 'delivered', 'posted'] as $st)
                                                @php $k = $d['videos']->where('state', $st)->count(); @endphp
                                                @if ($k)<div class="{{ $state[$st][1] }}" style="height: {{ $k * $unit }}px"></div>@endif
                                            @endforeach
                                        </div>
                                        @unless ($n)<div class="h-[3px] w-full max-w-[26px] rounded bg-white/10"></div>@endunless
                                    </div>
                                    <span class="text-[11px] font-semibold tabular-nums {{ $d['date']->isToday() ? 'text-brand-200' : 'text-brand-100/70' }}">{{ $d['date']->day }}</span>
                                    <span class="flex h-5 w-5 items-center justify-center rounded text-[10px] font-bold {{ $c[2] ?? 'text-transparent' }}">{{ $c[0] ?? '' }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="grid gap-5 xl:grid-cols-3">
                    {{-- Day by day table --}}
                    <div class="overflow-hidden rounded-2xl bg-white/[0.04] ring-1 ring-white/10 xl:col-span-2">
                        <h3 class="px-5 pb-3 pt-5 text-lg font-bold text-white">Every day</h3>
                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[640px] text-sm">
                                <thead>
                                    <tr class="border-y border-white/10 bg-brand-900/40 text-left text-[11px] uppercase tracking-wider text-brand-100/50">
                                        <th class="px-5 py-2.5 font-semibold">Day</th>
                                        <th class="px-3 py-2.5 font-semibold">Attendance</th>
                                        <th class="px-3 py-2.5 text-right font-semibold">Hours</th>
                                        <th class="px-3 py-2.5 text-right font-semibold">Videos</th>
                                        <th class="px-3 py-2.5 text-right font-semibold">Pictures</th>
                                        <th class="px-5 py-2.5 font-semibold">Completed</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-white/5">
                                    @php
                                        $rows = $m['days']->filter(fn ($d) => $d['date']->lte(today())
                                            && ! in_array($d['status'], ['not_joined', 'no_record'], true)
                                            && (! in_array($d['status'], ['weekly_off', 'holiday'], true) || $d['videos']->isNotEmpty() || $d['pictures']->isNotEmpty() || $d['helped']->isNotEmpty() || $d['shoots']->isNotEmpty()))->reverse();
                                    @endphp
                                    @forelse ($rows as $d)
                                        @php $c = $chip[$d['status']] ?? null; $n = $d['videos']->count(); @endphp
                                        <tr class="{{ $d['status'] === 'absent' ? 'bg-red-500/[0.06]' : '' }} align-top">
                                            <td class="whitespace-nowrap px-5 py-3">
                                                <p class="font-semibold text-white">{{ $d['date']->format('j M') }}</p>
                                                <p class="text-xs text-brand-100/50">{{ $d['date']->format('l') }}</p>
                                            </td>
                                            <td class="whitespace-nowrap px-3 py-3">
                                                @if ($c)
                                                    <span class="inline-flex items-center gap-2"><span class="flex h-6 w-6 items-center justify-center rounded text-xs font-bold {{ $c[2] }}">{{ $c[0] }}</span><span class="text-brand-100/80">{{ $c[1] }}</span></span>
                                                @endif
                                                @if ($d['in_at'])<p class="mt-1 text-xs text-brand-100/50">In {{ $d['in_at']->format('g:i A') }}{{ $d['out_at'] ? ' · Out '.$d['out_at']->format('g:i A') : '' }}</p>@endif
                                            </td>
                                            <td class="px-3 py-3 text-right tabular-nums text-brand-100/80">{{ $d['minutes'] ? $fmt($d['minutes'] / 60) : '—' }}</td>
                                            <td class="px-3 py-3 text-right">
                                                <span class="text-lg font-bold tabular-nums {{ $n ? 'text-white' : 'text-brand-100/30' }}">{{ $n }}</span>
                                            </td>
                                            <td class="px-3 py-3 text-right">
                                                <span class="text-base font-semibold tabular-nums {{ $d['pictures']->count() ? 'text-amber-200' : 'text-brand-100/30' }}">{{ $d['pictures']->count() }}</span>
                                            </td>
                                            <td class="px-5 py-3">
                                                <div class="flex flex-wrap gap-1.5">
                                                    @foreach ($d['videos'] as $v)
                                                        <{{ $open($v) ? 'a' : 'span' }} @if ($open($v)) href="{{ $open($v) }}" @endif
                                                           class="inline-flex max-w-[18rem] items-center gap-1 rounded-md px-2 py-0.5 text-xs ring-1 {{ $state[$v->state][2] }} {{ $open($v) ? 'hover:brightness-125' : '' }}"
                                                           title="{{ $v->client ? $v->client.' · ' : '' }}{{ $v->title }} · {{ $state[$v->state][0] }}{{ $v->helper_names ? ' · helped by '.implode(', ', $v->helper_names) : '' }}">
                                                            <span class="truncate">{{ $v->title }}</span>
                                                            @if ($v->helper_names)<span class="shrink-0 rounded bg-white/10 px-1 text-[10px] text-brand-100/70">+{{ count($v->helper_names) }}</span>@endif
                                                        </{{ $open($v) ? 'a' : 'span' }}>
                                                    @endforeach
                                                    @foreach ($d['shoots'] as $sh)
                                                        <a href="{{ route('shoots.show', $sh->id) }}" class="inline-flex max-w-[18rem] items-center gap-1 rounded-md bg-sky-400/10 px-2 py-0.5 text-xs text-sky-100 ring-1 ring-sky-400/25 hover:brightness-125" title="Shoot: {{ $sh->title }}">
                                                            <span class="shrink-0 text-[10px] uppercase tracking-wide text-sky-200/70">Shoot</span><span class="truncate">{{ $sh->title }}</span>
                                                        </a>
                                                    @endforeach
                                                    @foreach ($d['pictures'] as $v)
                                                        <{{ $open($v) ? 'a' : 'span' }} @if ($open($v)) href="{{ $open($v) }}" @endif
                                                           class="inline-flex max-w-[18rem] items-center gap-1 rounded-md bg-amber-300/10 px-2 py-0.5 text-xs text-amber-100 ring-1 ring-amber-300/25 hover:brightness-125"
                                                           title="Picture · {{ $v->client ? $v->client.' · ' : '' }}{{ $v->title }}">
                                                            <span class="shrink-0 text-[10px] uppercase tracking-wide text-amber-200/70">Pic</span><span class="truncate">{{ $v->title }}</span>
                                                        </{{ $open($v) ? 'a' : 'span' }}>
                                                    @endforeach
                                                    @foreach ($d['helped'] as $v)
                                                        <{{ $open($v) ? 'a' : 'span' }} @if ($open($v)) href="{{ $open($v) }}" @endif
                                                           class="inline-flex max-w-[18rem] items-center gap-1 rounded-md border border-dashed border-white/20 px-2 py-0.5 text-xs text-brand-100/60 hover:text-white"
                                                           title="Helped {{ $v->owner_name ?? 'another editor' }} on: {{ $v->title }} (not counted)">
                                                            <span class="shrink-0 text-[10px] uppercase tracking-wide text-brand-100/40">Helped</span><span class="truncate">{{ $v->title }}</span>
                                                        </{{ $open($v) ? 'a' : 'span' }}>
                                                    @endforeach
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="6" class="px-5 py-8 text-center text-brand-100/50">Nothing recorded this month yet.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- By client --}}
                    <div class="rounded-2xl bg-white/[0.04] p-5 ring-1 ring-white/10">
                        <h3 class="text-lg font-bold text-white">By client</h3>
                        <p class="mb-4 text-xs text-brand-100/50">Videos completed in {{ $m['month']->format('F') }} (pictures not included)</p>
                        @php $top = max(1, $m['byClient']->max() ?? 1); @endphp
                        <div class="space-y-3">
                            @forelse ($m['byClient'] as $client => $count)
                                <div>
                                    <div class="mb-1 flex justify-between gap-3 text-sm"><span class="truncate text-white">{{ $client }}</span><span class="font-bold tabular-nums text-white">{{ $count }}</span></div>
                                    <div class="h-2 overflow-hidden rounded-full bg-white/10"><div class="h-full rounded-full bg-brand-400" style="width: {{ $count / $top * 100 }}%"></div></div>
                                </div>
                            @empty
                                <p class="text-sm text-brand-100/50">No finished videos.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        @endforeach

        {{-- ── Month by month ──────────────────────────────────────── --}}
        <div class="overflow-hidden rounded-2xl bg-white/[0.04] ring-1 ring-white/10" data-history>
            <div class="px-5 pb-3 pt-5">
                <h2 class="text-xl font-bold text-white">Month by month</h2>
                <p class="text-sm text-brand-100/60">Attendance counts from {{ $s['since']?->format('j M Y') ?? 'their first timesheet' }}, when the portal's records for them begin.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-sm">
                    <thead>
                        <tr class="border-y border-white/10 bg-brand-900/40 text-left text-[11px] uppercase tracking-wider text-brand-100/50">
                            <th class="px-5 py-2.5 font-semibold">Month</th>
                            <th class="w-[32%] px-3 py-2.5 font-semibold">Attendance</th>
                            <th class="px-3 py-2.5 text-right font-semibold text-emerald-300/80">P</th>
                            <th class="px-3 py-2.5 text-right font-semibold text-red-300/80">A</th>
                            <th class="px-3 py-2.5 text-right font-semibold text-violet-300/80">L</th>
                            <th class="px-3 py-2.5 text-right font-semibold">Videos</th>
                            <th class="px-3 py-2.5 text-right font-semibold">Pictures</th>
                            <th class="px-3 py-2.5 text-right font-semibold">Shoots</th>
                            <th class="px-5 py-2.5 text-right font-semibold">Hours</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @foreach ($s['history'] as $h)
                            @php $tot = max(1, $h['present'] + $h['absent'] + $h['leave']); @endphp
                            <tr>
                                <td class="whitespace-nowrap px-5 py-3 font-semibold text-white">{{ $h['month']->format('F Y') }}</td>
                                <td class="px-3 py-3">
                                    <div class="flex items-center gap-3">
                                        <div class="flex h-3 flex-1 overflow-hidden rounded-full bg-white/10">
                                            <div class="bg-emerald-400" style="width: {{ $h['present'] / $tot * 100 }}%"></div>
                                            <div class="bg-violet-400" style="width: {{ $h['leave'] / $tot * 100 }}%"></div>
                                            <div class="bg-red-400" style="width: {{ $h['absent'] / $tot * 100 }}%"></div>
                                        </div>
                                        <span class="w-10 text-right font-semibold tabular-nums text-white">{{ $h['rate'] !== null ? $h['rate'].'%' : '—' }}</span>
                                    </div>
                                </td>
                                <td class="px-3 py-3 text-right font-semibold tabular-nums text-emerald-200">{{ $fmt($h['present']) }}</td>
                                <td class="px-3 py-3 text-right font-semibold tabular-nums text-red-200">{{ $fmt($h['absent']) }}</td>
                                <td class="px-3 py-3 text-right font-semibold tabular-nums text-violet-200">{{ $fmt($h['leave']) }}</td>
                                <td class="px-3 py-3 text-right text-base font-bold tabular-nums text-white">{{ $h['videos'] }}</td>
                                <td class="px-3 py-3 text-right tabular-nums text-amber-200">{{ $h['pictures'] }}</td>
                                <td class="px-3 py-3 text-right tabular-nums text-sky-200">{{ $h['shoots'] }}</td>
                                <td class="px-5 py-3 text-right tabular-nums text-brand-100/80">{{ number_format($h['hours']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- ── Score breakdown, trend and leave ───────────────────── --}}
        <div class="grid gap-5 xl:grid-cols-3">
            <div class="xl:col-span-2">
                <x-scorecard :card="$card" title="Why this score" />
            </div>
            <div class="space-y-5">
                <div class="rounded-2xl bg-white/[0.04] p-5 ring-1 ring-white/10" data-score-trend>
                    <h3 class="mb-4 text-lg font-bold text-white">Score by month</h3>
                    <div class="space-y-3">
                        @forelse ($s['trend'] as $c)
                            <div class="flex items-center gap-3">
                                <span class="w-9 text-xs font-semibold text-brand-100/70">{{ $c['month']->format('M') }}</span>
                                <div class="h-3 flex-1 overflow-hidden rounded-full bg-white/10"><div class="h-full rounded-full {{ $lightBg[$c['light']] }}" style="width: {{ $c['pct'] ?? 0 }}%"></div></div>
                                <span class="w-12 text-right text-sm font-bold tabular-nums text-white">{{ $c['total'] }}/{{ $c['max'] }}</span>
                            </div>
                        @empty
                            <p class="text-sm text-brand-100/50">No months to score yet.</p>
                        @endforelse
                    </div>
                </div>
                <div class="rounded-2xl bg-white/[0.04] p-5 ring-1 ring-white/10">
                    <h3 class="mb-3 text-lg font-bold text-white">Leave taken</h3>
                    @forelse ($s['leaves'] as $l)
                        <div class="flex items-center justify-between gap-2 border-b border-white/5 py-2 text-sm last:border-0">
                            <span class="text-white">{{ $l->from_date->format('j M Y') }}@unless ($l->from_date->eq($l->to_date)) – {{ $l->to_date->format('j M') }}@endunless <span class="text-brand-100/50">· {{ $l->days() }} {{ \Illuminate\Support\Str::plural('day', $l->days()) }}</span></span>
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ ['approved' => 'bg-emerald-400/15 text-emerald-200', 'pending' => 'bg-amber-400/15 text-amber-200'][$l->status] ?? 'bg-white/10 text-brand-100/70' }}">{{ ucfirst($l->status) }}</span>
                        </div>
                    @empty
                        <p class="text-sm text-brand-100/50">No leave taken.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
