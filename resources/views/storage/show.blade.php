@php
    use App\Models\StorageDevice;
    use App\Support\StorageDevices;

    $d = $device;
    $used = $d->usedPercent();
    $healthStyle = [
        'good' => 'bg-emerald-400/15 text-emerald-200 ring-emerald-400/30',
        'warning' => 'bg-amber-400/15 text-amber-200 ring-amber-400/30',
        'failing' => 'bg-red-400/15 text-red-200 ring-red-400/40',
        'unknown' => 'bg-white/[0.06] text-brand-100/60 ring-white/10',
    ];
    $clientName = fn ($c) => $c?->display_name ?: $c?->name;
    $byClient = $d->folders->groupBy(fn ($f) => $f->client_id ? $clientName($f->client) : 'Not matched to a client')->sortKeys();
    $field = 'h-10 rounded-lg border-0 bg-white/[0.06] text-sm text-white ring-1 ring-white/10 placeholder:text-brand-100/35 focus:ring-brand-400 [color-scheme:dark]';

    // Free space over time, oldest → newest, for the sparkline.
    $points = $readings->reverse()->whereNotNull('free_bytes')->values();
    $spark = '';
    if ($points->count() > 1 && $d->capacity_bytes) {
        $w = 300; $h = 50;
        $spark = $points->map(fn ($r, $i) => round($i / ($points->count() - 1) * $w, 1).','.round($h - ($d->capacity_bytes - $r->free_bytes) / $d->capacity_bytes * $h, 1))->implode(' ');
    }
@endphp

<x-app-layout :title="$d->name">
    <x-slot name="header">
        <x-page-header :title="$d->name" eyebrow="Storage device" :subtitle="$d->kindLabel().($d->model ? ' · '.$d->model : '').($d->serial ? ' · S/N '.$d->serial : '')">
            <x-slot name="actions">
                <x-btn variant="secondary" :href="route('storage.index')" icon="chevron-left">All devices</x-btn>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="space-y-5" x-data="{ editing: {{ $errors->hasAny(['name', 'kind', 'serial']) ? 'true' : 'false' }} }">
        <div data-quiet-region="storage-health" class="space-y-5">
        @if ($problem)
            <div @class(['flex items-start gap-3 rounded-2xl p-4 ring-1', 'bg-red-400/10 ring-red-400/30 text-red-200' => $problem === 'failing', 'bg-amber-400/10 ring-amber-400/30 text-amber-200' => $problem !== 'failing'])>
                <x-icon name="alert" class="mt-0.5 h-5 w-5 shrink-0" />
                <p class="text-sm font-medium">
                    @if ($problem === 'failing') This device is failing. Copy everything on it to another drive now.
                    @elseif ($problem === 'warning') Health is slipping. Plan to move its footage to a healthier drive soon.
                    @else Nearly full — only {{ StorageDevices::bytes($d->free_bytes) }} left.
                    @endif
                </p>
            </div>
        @endif

        {{-- Health + space --}}
        <div class="grid gap-3 lg:grid-cols-3">
            <section class="rounded-2xl bg-white/[0.04] p-5 ring-1 ring-white/10 lg:col-span-2">
                <div class="flex items-center justify-between">
                    <h2 class="font-semibold text-white">Health and space</h2>
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-bold ring-1 {{ $healthStyle[$d->health] ?? $healthStyle['unknown'] }}">{{ $d->healthLabel() }}</span>
                </div>
                <div class="mt-4">
                    <div class="flex justify-between text-sm"><span class="text-white">{{ StorageDevices::bytes($d->free_bytes) }} free</span><span class="text-brand-100/55">{{ $used !== null ? $used.'% used of '.StorageDevices::bytes($d->capacity_bytes) : StorageDevices::bytes($d->capacity_bytes) }}</span></div>
                    <div class="mt-1.5 h-3 overflow-hidden rounded-full bg-white/[0.07]">
                        @if ($used !== null)<div class="h-full rounded-full {{ $used >= 90 ? 'bg-red-400' : ($used >= 75 ? 'bg-amber-400' : 'bg-brand-400') }}" style="width: {{ max(2, $used) }}%"></div>@endif
                    </div>
                </div>
                <dl class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                    @foreach ([
                        'Temperature' => $d->temperature_c !== null ? $d->temperature_c.'°C' : '—',
                        'Life left' => $d->health_percent !== null ? $d->health_percent.'%' : '—',
                        'Bad sectors' => $d->bad_sectors ?? '—',
                        'Hours powered on' => $d->power_on_hours !== null ? number_format($d->power_on_hours) : '—',
                    ] as $k => $val)
                        <div class="rounded-xl bg-black/10 px-3 py-2"><dt class="text-[11px] text-brand-100/50">{{ $k }}</dt><dd class="font-semibold tabular-nums text-white">{{ $val }}</dd></div>
                    @endforeach
                </dl>
                @if ($spark)
                    <div class="mt-4">
                        <p class="text-[11px] text-brand-100/50">Space used over the last {{ $points->count() }} checks</p>
                        <svg viewBox="0 0 300 50" class="mt-1 h-12 w-full" preserveAspectRatio="none" aria-hidden="true">
                            <polyline points="{{ $spark }}" fill="none" stroke="#67BCD4" stroke-width="2" vector-effect="non-scaling-stroke" />
                        </svg>
                    </div>
                @endif
                <p class="mt-3 text-xs text-brand-100/45">
                    @if ($d->last_seen_at)
                        Last checked {{ $d->last_seen_at->format('D j M, g:i A') }}{{ $d->last_seen_on ? ' on '.$d->last_seen_on : '' }}{{ $d->lastSeenBy ? ' · '.$d->lastSeenBy->name : '' }}{{ $d->last_source === 'manual' ? ' (by hand)' : ' (Chakra Planner)' }}
                    @else
                        Never checked yet.
                    @endif
                </p>
            </section>

            {{-- Manual check --}}
            <section class="rounded-2xl bg-white/[0.04] p-5 ring-1 ring-white/10">
                <h2 class="font-semibold text-white">Record a check by hand</h2>
                <p class="mt-0.5 text-xs text-brand-100/55">For cards and drives Chakra Planner can't read.</p>
                <form method="POST" action="{{ route('storage.reading', $d) }}" class="mt-3 space-y-2" data-quiet>
                    @csrf
                    <input name="free_gb" type="number" step="0.1" min="0" placeholder="Free space now (GB)" class="{{ $field }} w-full">
                    <select name="health" class="{{ $field }} w-full">
                        @foreach (StorageDevice::HEALTH as $k => $l)<option value="{{ $k }}" @selected($d->health === $k)>{{ $l }}</option>@endforeach
                    </select>
                    <input name="temperature_c" type="number" placeholder="Temperature °C (optional)" class="{{ $field }} w-full">
                    <x-btn size="sm">Save check</x-btn>
                </form>
            </section>
        </div>

        </div>

        {{-- Footage --}}
        <section class="rounded-2xl bg-white/[0.04] p-5 ring-1 ring-white/10" data-quiet-region="storage-folders" data-quiet-forms>
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="font-semibold text-white">Footage on this device</h2>
                <p class="text-xs text-brand-100/55">{{ $d->folders->count() }} {{ Str::plural('folder', $d->folders->count()) }} · {{ StorageDevices::bytes($d->folders->sum('size_bytes') ?: null) }}</p>
            </div>

            @forelse ($byClient as $client => $folders)
                <div class="mt-4">
                    <p class="text-xs font-bold uppercase tracking-wider text-brand-100/60">{{ $client }} <span class="font-normal text-brand-100/40">· {{ $folders->count() }}</span></p>
                    <div class="mt-1.5 divide-y divide-white/[0.05] rounded-xl bg-black/10 ring-1 ring-white/5">
                        @foreach ($folders->sortByDesc('month') as $f)
                            <div class="flex items-center gap-3 px-3 py-2 text-sm">
                                <span class="min-w-0 flex-1 truncate text-brand-100/85" title="{{ $f->path }}">{{ $f->path }}</span>
                                @if ($f->month)<span class="shrink-0 text-xs text-brand-100/55">{{ \Illuminate\Support\Carbon::parse($f->month.'-01')->format('M Y') }}</span>@endif
                                <span class="w-16 shrink-0 text-right text-xs tabular-nums text-brand-100/55">{{ StorageDevices::bytes($f->size_bytes) }}</span>
                                @if ($f->source === 'manual')
                                    <form method="POST" action="{{ route('storage.folders.destroy', [$d, $f]) }}" onsubmit="return confirm('Remove this entry?')">
                                        @csrf @method('DELETE')
                                        <button class="text-brand-100/40 hover:text-red-300" aria-label="Remove">✕</button>
                                    </form>
                                @else
                                    <span class="w-3 shrink-0" title="Found by Chakra Planner"></span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @empty
                <p class="mt-3 text-sm text-brand-100/55">Nothing listed yet. Chakra Planner lists the folders when the drive is plugged in, or add one below.</p>
            @endforelse

            <form method="POST" action="{{ route('storage.folders.store', $d) }}" class="mt-5 flex flex-wrap items-end gap-2 border-t border-white/10 pt-4">
                @csrf
                <input name="path" required maxlength="500" placeholder="Folder, e.g. Mahavir/Nov - 2026" class="{{ $field }} min-w-[14rem] flex-1">
                <select name="client_id" class="{{ $field }}">
                    <option value="">Client (auto)</option>
                    @foreach ($clients as $c)<option value="{{ $c->id }}">{{ $clientName($c) }}</option>@endforeach
                </select>
                <input name="month" type="month" class="{{ $field }}">
                <input name="size_gb" type="number" step="0.1" min="0" placeholder="GB" class="{{ $field }} w-24">
                <x-btn size="sm" icon="plus">Add footage</x-btn>
            </form>
        </section>

        {{-- Details --}}
        <section class="rounded-2xl bg-white/[0.04] p-5 ring-1 ring-white/10">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold text-white">Details</h2>
                <button type="button" @click="editing = ! editing" class="text-xs font-semibold text-brand-300 hover:text-white" x-text="editing ? 'Cancel' : 'Edit'"></button>
            </div>
            <dl x-show="! editing" class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-3">
                <div><dt class="text-[11px] text-brand-100/50">Where it is</dt><dd class="text-white">{{ $d->location ?: '—' }}</dd></div>
                <div><dt class="text-[11px] text-brand-100/50">Status</dt><dd class="text-white">{{ StorageDevice::STATUSES[$d->status] ?? $d->status }}</dd></div>
                <div><dt class="text-[11px] text-brand-100/50">Bought on</dt><dd class="text-white">{{ $d->purchased_on?->format('j M Y') ?? '—' }}</dd></div>
                @if ($d->notes)<div class="sm:col-span-3"><dt class="text-[11px] text-brand-100/50">Notes</dt><dd class="whitespace-pre-line text-white">{{ $d->notes }}</dd></div>@endif
            </dl>
            <div x-show="editing" x-cloak class="mt-4">
                @include('storage._form', ['device' => $d])
                <form method="POST" action="{{ route('storage.destroy', $d) }}" class="mt-4 border-t border-white/10 pt-4" onsubmit="return confirm('Delete {{ addslashes($d->name) }} and its history? Footage on the drive itself is not touched.')">
                    @csrf @method('DELETE')
                    <x-btn size="sm" variant="ghost" icon="trash">Delete this device from the portal</x-btn>
                </form>
            </div>
        </section>

        {{-- History --}}
        @if ($readings->isNotEmpty())
            <details class="rounded-2xl bg-white/[0.04] p-5 ring-1 ring-white/10">
                <summary class="cursor-pointer font-semibold text-white">Check history <span class="text-sm font-normal text-brand-100/50">({{ $readings->count() }})</span></summary>
                <div class="mt-3 divide-y divide-white/[0.05] text-sm">
                    @foreach ($readings as $r)
                        <div class="flex flex-wrap gap-x-4 py-1.5 text-brand-100/70">
                            <span class="w-36 tabular-nums text-brand-100/50">{{ $r->recorded_at->format('j M Y, g:i A') }}</span>
                            <span>{{ StorageDevice::HEALTH[$r->health] ?? '—' }}</span>
                            <span>{{ StorageDevices::bytes($r->free_bytes) }} free</span>
                            @if ($r->temperature_c !== null)<span>{{ $r->temperature_c }}°C</span>@endif
                            @if ($r->bad_sectors)<span class="text-red-200">{{ $r->bad_sectors }} bad sectors</span>@endif
                            <span class="text-brand-100/40">{{ $r->source === 'manual' ? 'by hand' : 'Planner' }}</span>
                        </div>
                    @endforeach
                </div>
            </details>
        @endif
    </div>
</x-app-layout>
