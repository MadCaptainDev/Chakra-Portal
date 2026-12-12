@php
    use App\Services\Videos\VideoAnalysis as VA;

    /*
     * Every planner video, five ways: format, duration, edit time,
     * performance, editor (plus client, month and status). The tiles are the
     * segments of the chosen grouping; clicking one filters the records to it.
     */
    $num = fn ($n) => $n === null ? '—' : ($n >= 1_000_000 ? round($n / 1_000_000, 1).'M' : ($n >= 1_000 ? round($n / 1_000, 1).'K' : number_format($n)));
    $days = fn ($d) => $d === null ? '—' : ($d == 1 ? '1 day' : rtrim(rtrim(number_format($d, 1), '0'), '.').' days');
    $t = $summary['totals'];
    $q = request()->query();
    $url = fn (array $with = [], array $without = []) => route('video-analysis.index', array_merge(\Illuminate\Support\Arr::except($q, array_merge($without, ['page'])), $with));
    // The filter each grouping's tile sets.
    $segmentFilter = ['format' => 'format', 'duration' => 'duration', 'edit_time' => 'edit_time', 'performance' => 'performance', 'editor' => 'editor', 'client' => 'client', 'status' => 'status'];
    $sortLink = function (string $col) use ($url, $sort, $desc) {
        $active = $sort === $col;

        return $url(['sort' => $col, 'dir' => $active && $desc ? 'asc' : 'desc']);
    };
    $arrow = fn (string $col) => $sort === $col ? ($desc ? ' ↓' : ' ↑') : '';
    $field = 'h-9 rounded-lg border-0 bg-white/5 py-0 pl-3 pr-8 text-[13px] text-white ring-1 ring-white/10 focus:ring-brand-400';
    $active = collect($filters)->except(['from', 'to'])->isNotEmpty();
@endphp

<x-app-layout title="Video Analysis">
    <x-slot name="header">
        <x-page-header title="Video Analysis"
                       subtitle="Every Chakra Planner video by format, length, edit time, performance and editor." />
    </x-slot>

    <div class="space-y-5">
        @include('planner._tabs')

        {{-- ——— Filters ——— --}}
        <form method="GET" action="{{ route('video-analysis.index') }}" class="space-y-3">
            <input type="hidden" name="group" value="{{ $group }}">
            <div class="flex flex-wrap items-center gap-2 text-xs">
                @foreach (['30' => 'Last 30 days', '90' => 'Last 90 days', 'month' => 'This month', '365' => 'Last 12 months', 'all' => 'All time'] as $key => $label)
                    <a href="{{ $url(['range' => $key], ['from', 'to']) }}"
                       @class(['rounded-lg px-3 py-1.5 ring-1 transition',
                           'bg-brand-500/20 font-semibold text-white ring-brand-400/40' => $range === $key,
                           'text-brand-100/70 ring-white/10 hover:text-white' => $range !== $key])>{{ $label }}</a>
                @endforeach
                <span class="ml-1 inline-flex items-center gap-1.5 text-brand-100/60">
                    <input type="date" name="from" value="{{ $range === 'custom' ? ($filters['from'] ?? '') : '' }}" class="{{ $field }} pr-2 [color-scheme:dark]" aria-label="From">
                    to
                    <input type="date" name="to" value="{{ $range === 'custom' ? ($filters['to'] ?? '') : '' }}" class="{{ $field }} pr-2 [color-scheme:dark]" aria-label="To">
                    <button type="submit" name="range" value="custom" class="h-9 rounded-lg px-3 text-brand-300 ring-1 ring-white/10 hover:text-white">Dates</button>
                </span>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($range !== 'custom')
                    <input type="hidden" name="range" value="{{ $range }}">
                @endif
                <select name="format" class="{{ $field }}" aria-label="Format" onchange="this.form.submit()">
                    <option value="">Every format</option>
                    @foreach (VA::FORMATS as $k => $l)
                        <option value="{{ $k }}" @selected(($filters['format'] ?? '') === $k)>{{ $l }}</option>
                    @endforeach
                </select>
                <select name="client" class="{{ $field }} max-w-[200px]" aria-label="Client" onchange="this.form.submit()">
                    <option value="">Every client</option>
                    @foreach ($clients as $c)
                        <option value="{{ $c }}" @selected(($filters['client'] ?? '') === $c)>{{ $c }}</option>
                    @endforeach
                </select>
                <select name="editor" class="{{ $field }}" aria-label="Editor" onchange="this.form.submit()">
                    <option value="">Every editor</option>
                    @foreach ($editors as $name => $id)
                        <option value="{{ $id ?? $name }}" @selected(($filters['editor'] ?? '') === (string) ($id ?? $name))>{{ $name }}</option>
                    @endforeach
                </select>
                <select name="duration" class="{{ $field }}" aria-label="Length" onchange="this.form.submit()">
                    <option value="">Any length</option>
                    @foreach (VA::DURATIONS as $k => $l)
                        <option value="{{ $k }}" @selected(($filters['duration'] ?? '') === $k)>{{ $l }}</option>
                    @endforeach
                </select>
                <select name="edit_time" class="{{ $field }}" aria-label="Edit time" onchange="this.form.submit()">
                    <option value="">Any edit time</option>
                    @foreach (VA::EDIT_TIMES as $k => $l)
                        <option value="{{ $k }}" @selected(($filters['edit_time'] ?? '') === $k)>{{ $l }}</option>
                    @endforeach
                </select>
                <select name="performance" class="{{ $field }}" aria-label="Performance" onchange="this.form.submit()">
                    <option value="">Any performance</option>
                    @foreach (VA::PERFORMANCE as $k => $l)
                        <option value="{{ $k }}" @selected(($filters['performance'] ?? '') === $k)>{{ $l }}</option>
                    @endforeach
                </select>
                <select name="status" class="{{ $field }}" aria-label="Status" onchange="this.form.submit()">
                    <option value="">Any status</option>
                    @foreach ($statuses as $s)
                        <option value="{{ $s }}" @selected(($filters['status'] ?? '') === $s)>{{ $s }}</option>
                    @endforeach
                </select>
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search titles" class="{{ $field }} w-48 pr-3 placeholder:text-brand-100/40">
                @if ($active)
                    <a href="{{ route('video-analysis.index', ['range' => $range, 'group' => $group]) }}" class="text-xs text-brand-300 hover:text-white">Clear filters</a>
                @endif
                <a href="{{ route('video-analysis.export', \Illuminate\Support\Arr::except($q, ['page', 'group'])) }}"
                   class="ml-auto inline-flex h-9 items-center gap-1.5 rounded-lg bg-white/10 px-3.5 text-[13px] font-semibold text-white hover:bg-white/15">
                    <x-icon name="document" class="h-4 w-4" /> Export CSV
                </a>
            </div>
        </form>

        {{-- ——— Totals ——— --}}
        <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
            <x-stat-card label="Videos" :value="number_format($t['videos'])" accent="brand">{{ $t['published'] }} out</x-stat-card>
            <x-stat-card label="Average length" :value="VA::length($t['avg_duration_seconds'])">from the last cut</x-stat-card>
            <x-stat-card label="Editing" :value="number_format($t['edit_hours']).' h'">avg {{ VA::minutes($t['avg_edit_minutes']) }} a video</x-stat-card>
            <x-stat-card label="Shoot to post" :value="$days($t['avg_shoot_to_post_days'])">average</x-stat-card>
            <x-stat-card label="Views" :value="$num($t['total_views'])" accent="green">median {{ $num($t['median_views']) }} · {{ $t['with_views'] }} with data</x-stat-card>
            <x-stat-card label="Avg engagement" :value="$num($t['avg_engagement'])">likes, comments, shares, saves</x-stat-card>
        </div>

        {{-- ——— Segments ——— --}}
        <x-card padding="md">
            <div class="mb-4 flex flex-wrap items-center gap-1 border-b border-white/10" role="tablist" aria-label="Group by">
                @foreach (VA::GROUPS as $key => $label)
                    <a href="{{ $url(['group' => $key]) }}" role="tab" aria-selected="{{ $group === $key ? 'true' : 'false' }}"
                       @class(['-mb-px border-b-2 px-3 py-2 text-[13px] font-semibold transition',
                           'border-brand-400 text-white' => $group === $key,
                           'border-transparent text-brand-100/55 hover:text-white' => $group !== $key])>{{ $label }}</a>
                @endforeach
            </div>
            @php $segments = $summary['groups'][$group]['segments']; @endphp
            @if (! $segments)
                <p class="text-sm text-brand-100/60">No videos match these filters.</p>
            @else
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                    @foreach ($segments as $s)
                        @php
                            $filterKey = $segmentFilter[$group] ?? null;
                            $value = $group === 'editor' ? (string) ($editors[$s['key']] ?? $s['key']) : $s['key'];
                            $href = $filterKey && $s['key'] !== '' ? $url([$filterKey => $value]) : ($group === 'month' && $s['key'] ? $url(['range' => 'custom', 'from' => $s['key'].'-01', 'to' => \Illuminate\Support\Carbon::parse($s['key'].'-01')->endOfMonth()->toDateString()]) : null);
                            $share = $t['videos'] ? round($s['videos'] / $t['videos'] * 100) : 0;
                        @endphp
                        <a @if ($href) href="{{ $href }}#records" @endif class="block rounded-xl bg-white/5 p-4 ring-1 ring-white/10 transition hover:bg-white/[0.08] hover:ring-white/20">
                            <div class="flex items-baseline justify-between gap-2">
                                <p class="truncate text-sm font-semibold text-white">{{ $group === 'month' && $s['key'] ? \Illuminate\Support\Carbon::parse($s['key'].'-01')->format('F Y') : $s['label'] }}</p>
                                <p class="shrink-0 text-lg font-bold tabular-nums text-brand-200">{{ $s['videos'] }}</p>
                            </div>
                            <div class="mt-1 h-1 overflow-hidden rounded-full bg-white/10"><div class="h-full rounded-full bg-brand-400" style="width: {{ $share }}%"></div></div>
                            <dl class="mt-3 grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
                                <dt class="text-brand-100/50">Avg views</dt><dd class="text-right tabular-nums text-white">{{ $num($s['avg_views']) }}</dd>
                                <dt class="text-brand-100/50">Median views</dt><dd class="text-right tabular-nums text-white">{{ $num($s['median_views']) }}</dd>
                                <dt class="text-brand-100/50">Avg edit</dt><dd class="text-right tabular-nums text-white">{{ VA::minutes($s['avg_edit_minutes']) }}</dd>
                                <dt class="text-brand-100/50">Edit hours</dt><dd class="text-right tabular-nums text-white">{{ number_format($s['edit_hours'], 1) }}</dd>
                                <dt class="text-brand-100/50">Avg length</dt><dd class="text-right tabular-nums text-white">{{ VA::length($s['avg_duration_seconds']) }}</dd>
                                <dt class="text-brand-100/50">Shoot → post</dt><dd class="text-right tabular-nums text-white">{{ $days($s['avg_shoot_to_post_days']) }}</dd>
                            </dl>
                        </a>
                    @endforeach
                </div>
            @endif
        </x-card>

        @if ($money)
            {{-- Only for people who may see money (User::canSeeMoney). --}}
            <x-card padding="md">
                <x-section-heading title="Invoiced per video" subtitle="What each client was invoiced in this period, over its videos here. Money is shown only to admins and accounts." />
                <div class="-mx-4 overflow-x-auto sm:mx-0">
                    <table class="w-full min-w-[32rem] text-sm">
                        <thead><tr class="border-b border-white/10 text-[11px] uppercase tracking-wider text-brand-100/50">
                            <th class="px-4 py-2 text-left font-semibold sm:px-2">Client</th><th class="px-2 py-2 text-right font-semibold">Videos</th><th class="px-2 py-2 text-right font-semibold">Invoiced</th><th class="px-2 py-2 text-right font-semibold">Per video</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($money as $m)
                                <tr class="border-b border-white/5">
                                    <td class="px-4 py-2 text-white sm:px-2">{{ $m['client'] }}</td>
                                    <td class="px-2 py-2 text-right tabular-nums text-brand-100/80">{{ $m['videos'] }}</td>
                                    <td class="px-2 py-2 text-right tabular-nums text-white">₹{{ number_format($m['invoiced']) }}</td>
                                    <td class="px-2 py-2 text-right tabular-nums text-brand-200">{{ $m['per_video'] !== null ? '₹'.number_format($m['per_video']) : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
        @endif

        {{-- ——— Records ——— --}}
        <x-card padding="none" id="records">
            <div class="flex flex-wrap items-baseline gap-2 p-4 sm:p-5">
                <h2 class="text-sm font-semibold text-white">Records</h2>
                <p class="text-xs text-brand-100/55">{{ number_format($records->total()) }} videos · click a heading to sort · a title opens it in the Planner</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[1200px] text-[13px]">
                    <thead class="text-left text-[11px] font-semibold uppercase tracking-wider text-brand-100/50">
                        <tr class="border-y border-white/10">
                            @foreach ([['title', 'Video', 'left'], ['client', 'Client', 'left'], ['format', 'Format', 'left'], ['status', 'Status', 'left'], ['published_date', 'Publish', 'left'], ['duration', 'Length', 'right'], ['edit_minutes', 'Edit time', 'right'], ['edit_days', 'Edit days', 'right'], ['shoot_to_post_days', 'Shoot→post', 'right'], ['editor', 'Editor', 'left'], ['views', 'Views', 'right'], ['likes', 'Likes', 'right'], ['engagement', 'Engage', 'right']] as [$col, $label, $align])
                                <th class="whitespace-nowrap px-3 py-2.5 {{ $align === 'right' ? 'text-right' : '' }}">
                                    <a href="{{ $sortLink($col) }}#records" class="hover:text-white {{ $sort === $col ? 'text-white' : '' }}">{{ $label }}{{ $arrow($col) }}</a>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($records as $r)
                            <tr class="border-b border-white/5 hover:bg-white/[0.03]">
                                <td class="max-w-[300px] px-3 py-2">
                                    <a href="{{ $r['planner_url'] }}" class="block truncate font-medium text-white hover:text-brand-200" title="{{ $r['title'] }}">{{ $r['title'] }}</a>
                                    @if ($r['helpers'])
                                        <span class="block truncate text-[11px] text-brand-100/45">helped: {{ implode(', ', $r['helpers']) }}</span>
                                    @endif
                                </td>
                                <td class="max-w-[160px] truncate px-3 py-2 text-brand-100/75">{{ $r['client'] ?? '—' }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-brand-100/75">{{ VA::FORMATS[$r['format']] ?? $r['format'] }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-brand-100/75">{{ $r['status'] ?? '—' }}</td>
                                <td class="whitespace-nowrap px-3 py-2 tabular-nums text-brand-100/75">{{ $r['published_date'] ? \Illuminate\Support\Carbon::parse($r['published_date'])->format('j M Y') : '—' }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-brand-100/75" title="{{ $r['duration_from'] === 'take' ? 'Length of the take filed on the shoot, not the cut' : 'Length of the last cut uploaded to Video review' }}">
                                    {{ VA::length($r['duration_seconds']) }}@if ($r['duration_from'] === 'take')<span class="text-brand-100/40">*</span>@endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-white">{{ VA::minutes($r['edit_minutes']) }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-brand-100/75" title="{{ $r['edit_started'] ? 'Started '.$r['edit_started'].($r['edit_finished'] ? ', finished '.$r['edit_finished'] : '') : '' }}">{{ $r['edit_days'] ?? '—' }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-brand-100/75">{{ $r['shoot_to_post_days'] ?? '—' }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-brand-100/75">{{ $r['editor'] ?? '—' }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-white">
                                    @if ($r['permalink'])
                                        <a href="{{ $r['permalink'] }}" target="_blank" rel="noopener" class="hover:text-brand-200">{{ $num($r['views']) }}</a>
                                    @else
                                        {{ $num($r['views']) }}
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-brand-100/75">{{ $num($r['likes']) }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-brand-100/75">{{ $num($r['engagement']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="13" class="px-4 py-10 text-center text-brand-100/50">No videos match these filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($records->hasPages())
                <div class="p-4">{{ $records->fragment('records')->links() }}</div>
            @endif
            <p class="px-4 pb-4 text-[11px] text-brand-100/40 sm:px-5">
                Length is the last cut uploaded to Video review; * marks the take filed on the shoot instead. Edit time is the editing card's Started time plus timesheet editing entries named after the video.
                The editor is whoever spent the most time on it. Views come from the last Instagram sync, only for connected accounts.
            </p>
        </x-card>
    </div>
</x-app-layout>
