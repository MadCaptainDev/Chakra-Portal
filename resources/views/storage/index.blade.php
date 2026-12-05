@php
    use App\Models\StorageDevice;
    use App\Support\StorageDevices;

    $active = $devices->where('status', 'active');
    $capacity = $active->sum('capacity_bytes');
    $free = $active->sum('free_bytes');
    $problems = $active->filter(fn ($d) => StorageDevices::problem($d));
    $healthStyle = [
        'good' => 'bg-emerald-400/15 text-emerald-200 ring-emerald-400/30',
        'warning' => 'bg-amber-400/15 text-amber-200 ring-amber-400/30',
        'failing' => 'bg-red-400/15 text-red-200 ring-red-400/40',
        'unknown' => 'bg-white/[0.06] text-brand-100/60 ring-white/10',
    ];
    $kindIcon = ['hdd' => '🖴', 'ssd' => '⚡', 'sd_card' => '💾', 'nas' => '🗄', 'other' => '📦'];
    $clientName = fn ($c) => $c?->display_name ?: $c?->name;
@endphp

<x-app-layout title="Storage devices">
    <x-slot name="header">
        <x-page-header title="Storage devices" eyebrow="Footage"
                       subtitle="Every drive, SSD, card and NAS: health, free space, where it is and which footage is on it. Chakra Planner updates it whenever a drive is plugged in.">
            <x-slot name="actions">
                <x-btn type="button" x-data @click="$dispatch('add-device')" icon="plus">Add device</x-btn>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="space-y-6" x-data="{ adding: {{ $errors->any() ? 'true' : 'false' }} }" @add-device.window="adding = true">
        {{-- Totals --}}
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10">
                <p class="text-xs font-semibold uppercase tracking-wider text-brand-100/60">Devices in use</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-white">{{ $active->count() }}</p>
            </div>
            <div class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10">
                <p class="text-xs font-semibold uppercase tracking-wider text-brand-100/60">Total space</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-white">{{ StorageDevices::bytes($capacity ?: null) }}</p>
            </div>
            <div class="rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10">
                <p class="text-xs font-semibold uppercase tracking-wider text-brand-100/60">Free</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-white">{{ StorageDevices::bytes($free ?: null) }}</p>
            </div>
            <div class="rounded-2xl p-4 ring-1 {{ $problems->isNotEmpty() ? 'bg-red-400/10 ring-red-400/30' : 'bg-emerald-400/10 ring-emerald-400/25' }}">
                <p class="text-xs font-semibold uppercase tracking-wider {{ $problems->isNotEmpty() ? 'text-red-200' : 'text-emerald-200' }}">Need attention</p>
                <p class="mt-1 text-3xl font-bold tabular-nums text-white">{{ $problems->count() }}</p>
            </div>
        </div>

        {{-- Add device --}}
        <div x-show="adding" x-cloak class="rounded-2xl bg-white/[0.04] p-5 ring-1 ring-white/10">
            <h2 class="font-semibold text-white">Add a device by hand</h2>
            <p class="mb-4 text-xs text-brand-100/60">Drives Chakra Planner sees are added on their own. Use this for cards, a NAS, or a drive that lives on a shelf.</p>
            @include('storage._form', ['device' => null])
        </div>

        {{-- Footage finder --}}
        <section class="rounded-2xl bg-white/[0.04] p-5 ring-1 ring-white/10">
            <h2 class="font-semibold text-white">Where is the footage?</h2>
            <form method="GET" action="{{ route('storage.index') }}" class="mt-3 flex flex-wrap items-end gap-2">
                <select name="client" class="h-10 rounded-lg border-0 bg-white/[0.06] text-sm text-white ring-1 ring-white/10 focus:ring-brand-400">
                    <option value="">Any client</option>
                    @foreach ($clients as $c)
                        <option value="{{ $c->id }}" @selected($filters['client'] === $c->id)>{{ $clientName($c) }}</option>
                    @endforeach
                </select>
                <input type="month" name="month" value="{{ $filters['month'] }}" class="h-10 rounded-lg border-0 bg-white/[0.06] text-sm text-white ring-1 ring-white/10 [color-scheme:dark] focus:ring-brand-400">
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="or search a folder name…" class="h-10 min-w-[12rem] flex-1 rounded-lg border-0 bg-white/[0.06] text-sm text-white ring-1 ring-white/10 placeholder:text-brand-100/35 focus:ring-brand-400">
                <x-btn>Find</x-btn>
                @if ($searching)<x-btn variant="ghost" :href="route('storage.index')">Clear</x-btn>@endif
            </form>

            @if ($searching)
                <div class="mt-4 divide-y divide-white/[0.06]">
                    @forelse ($found as $f)
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2.5 text-sm">
                            <span class="min-w-0 flex-1 truncate text-white" title="{{ $f->path }}">{{ $f->path }}</span>
                            @if ($f->client)<span class="rounded-full bg-white/[0.07] px-2 py-0.5 text-[11px] font-semibold text-brand-100/80">{{ $clientName($f->client) }}</span>@endif
                            @if ($f->month)<span class="text-xs text-brand-100/60">{{ \Illuminate\Support\Carbon::parse($f->month.'-01')->format('M Y') }}</span>@endif
                            <span class="text-xs tabular-nums text-brand-100/60">{{ StorageDevices::bytes($f->size_bytes) }}</span>
                            <a href="{{ route('storage.show', $f->device) }}" class="inline-flex items-center gap-1 rounded-lg bg-brand-400/15 px-2.5 py-1 text-xs font-semibold text-brand-200 ring-1 ring-brand-400/30 hover:text-white">
                                {{ $kindIcon[$f->device->kind] ?? '' }} {{ $f->device->name }}
                            </a>
                        </div>
                    @empty
                        <p class="py-4 text-sm text-brand-100/60">No footage found on any device for that.</p>
                    @endforelse
                </div>
            @endif

            @if ($singleCopy->isNotEmpty())
                <details class="mt-4 rounded-xl bg-amber-400/[0.07] p-3 ring-1 ring-amber-400/20">
                    <summary class="cursor-pointer text-sm font-semibold text-amber-200">
                        {{ $singleCopy->count() }} client-{{ Str::plural('month', $singleCopy->count()) }} of footage on only one device — no backup copy
                    </summary>
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        @foreach ($singleCopy as $s)
                            <a href="{{ route('storage.index', ['client' => $s->client_id, 'month' => $s->month]) }}"
                               class="rounded-full bg-white/[0.06] px-2.5 py-1 text-xs text-brand-100/80 hover:text-white">
                                {{ $clientName($clients->firstWhere('id', $s->client_id)) }} · {{ \Illuminate\Support\Carbon::parse($s->month.'-01')->format('M Y') }}
                                <span class="text-brand-100/45">({{ $deviceNames[$s->device_id] ?? '' }})</span>
                            </a>
                        @endforeach
                    </div>
                </details>
            @endif
        </section>

        {{-- Devices --}}
        @if ($devices->isEmpty())
            <div class="rounded-2xl border border-dashed border-white/10 px-6 py-12 text-center">
                <p class="text-3xl">🖴</p>
                <p class="mt-2 font-semibold text-white">No storage devices yet</p>
                <p class="mt-1 text-sm text-brand-100/60">Plug a drive into a computer running Chakra Planner, or add one by hand.</p>
            </div>
        @else
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($devices as $d)
                    @php
                        $used = $d->usedPercent();
                        $problem = StorageDevices::problem($d);
                    @endphp
                    <a href="{{ route('storage.show', $d) }}" data-device="{{ $d->id }}"
                       @class([
                           'group block rounded-2xl p-4 ring-1 transition hover:bg-white/[0.07]',
                           'bg-red-400/[0.07] ring-red-400/40' => $problem === 'failing',
                           'bg-amber-400/[0.05] ring-amber-400/30' => in_array($problem, ['warning', 'full'], true),
                           'bg-white/[0.04] ring-white/10' => ! $problem,
                           'opacity-50' => $d->status !== 'active',
                       ])>
                        <div class="flex items-start gap-3">
                            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-white/[0.06] text-xl">{{ $kindIcon[$d->kind] ?? '📦' }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-semibold text-white">{{ $d->name }}</p>
                                <p class="truncate text-xs text-brand-100/55">{{ $d->kindLabel() }}{{ $d->model ? ' · '.$d->model : '' }}{{ $d->status !== 'active' ? ' · '.StorageDevice::STATUSES[$d->status] : '' }}</p>
                            </div>
                            <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-bold ring-1 {{ $healthStyle[$d->health] ?? $healthStyle['unknown'] }}">{{ $d->healthLabel() }}</span>
                        </div>

                        <div class="mt-4">
                            <div class="flex justify-between text-xs">
                                <span class="text-brand-100/60">{{ StorageDevices::bytes($d->free_bytes) }} free</span>
                                <span class="tabular-nums text-brand-100/50">{{ StorageDevices::bytes($d->capacity_bytes) }}</span>
                            </div>
                            <div class="mt-1 h-2 overflow-hidden rounded-full bg-white/[0.07]">
                                @if ($used !== null)
                                    <div class="h-full rounded-full {{ $used >= 90 ? 'bg-red-400' : ($used >= 75 ? 'bg-amber-400' : 'bg-brand-400') }}" style="width: {{ max(2, $used) }}%"></div>
                                @endif
                            </div>
                        </div>

                        <div class="mt-3 flex flex-wrap gap-x-3 gap-y-1 text-[11px] text-brand-100/55">
                            @if ($d->temperature_c !== null)<span @class(['text-amber-200' => $d->temperature_c >= 55])>🌡 {{ $d->temperature_c }}°C</span>@endif
                            @if ($d->health_percent !== null)<span>Life {{ $d->health_percent }}%</span>@endif
                            @if ($d->bad_sectors)<span class="text-red-200">{{ $d->bad_sectors }} bad sectors</span>@endif
                            <span>📁 {{ $d->folders_count }} {{ Str::plural('folder', $d->folders_count) }}</span>
                            @if ($d->location)<span>📍 {{ $d->location }}</span>@endif
                        </div>
                        <p class="mt-2 text-[11px] text-brand-100/45">
                            @if ($d->last_seen_at)
                                Checked {{ $d->last_seen_at->diffForHumans() }}{{ $d->last_seen_on ? ' on '.$d->last_seen_on : '' }}{{ $d->last_source === 'manual' ? ' (by hand)' : '' }}
                            @else
                                Never checked
                            @endif
                        </p>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</x-app-layout>
