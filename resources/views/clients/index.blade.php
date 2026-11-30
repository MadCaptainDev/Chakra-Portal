<x-app-layout title="Clients">
    <x-slot name="header">
        <x-page-header title="Clients" eyebrow="Clients"
                       subtitle="Studios, brands, and the briefs attached to them.">
            <x-slot name="actions">
                <x-btn :href="route('client-setup.index')" variant="secondary" icon="check">Mandatory setup</x-btn>
                <x-btn :href="route('clients.create')" icon="plus">Add client</x-btn>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="space-y-4">
        {{-- Find a client --}}
        <form method="GET" action="{{ route('clients.index') }}" class="flex gap-2" role="search">
            <input type="hidden" name="status" value="{{ $status }}">
            <input type="hidden" name="sort" value="{{ $sort }}">
            <label class="flex h-12 min-w-0 flex-1 items-center gap-2.5 rounded-2xl bg-[#0f2230] px-4 ring-1 ring-white/10 focus-within:ring-brand-400">
                <svg class="h-[18px] w-[18px] shrink-0 text-brand-100/50" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                <input type="search" name="q" value="{{ $q }}" placeholder="Search clients, phone, town" aria-label="Search clients"
                       class="min-w-0 flex-1 border-0 bg-transparent p-0 text-[15px] text-white placeholder:text-brand-100/40 focus:ring-0">
            </label>
            @if ($q !== '')
                <a href="{{ route('clients.index', ['status' => $status, 'sort' => $sort]) }}" class="inline-flex h-12 items-center rounded-2xl px-4 text-sm font-semibold text-brand-100/70 ring-1 ring-white/10 hover:text-white">Clear</a>
            @endif
        </form>

        {{-- Needs attention, across the whole book --}}
        @php
            $tiles = array_values(array_filter([
                $attention['setupLate'] ? [$attention['setupLate'], Str::plural('setup item', $attention['setupLate']).' late', 'text-red-300', route('client-setup.index').'#people'] : null,
                $attention['runningOut'] ? [$attention['runningOut'], Str::plural('client', $attention['runningOut']).' running out of reels', 'text-amber-200', Route::has('forecast.index') && auth()->user()->can('forecast.view') ? route('forecast.index') : null] : null,
                $money && $attention['owed'] > 0 ? [\App\Support\ClientHub::rupees($attention['owed']), 'unpaid, '.$attention['owedClients'].' '.Str::plural('client', $attention['owedClients']), 'text-amber-200', Route::has('invoices.index') ? route('invoices.index') : null] : null,
                $unassignedCount ? [$unassignedCount, Str::plural('client', $unassignedCount).' with no account manager', 'text-red-300', route('clients.index', ['status' => 'unassigned'])] : null,
            ]));
        @endphp
        @if ($tiles)
            <section class="setup-in rounded-2xl bg-[#15303f] p-4 ring-1 ring-red-400/20">
                <h2 class="text-[15px] font-bold text-white">Needs attention</h2>
                <div class="mt-3 grid grid-cols-2 gap-2 {{ count($tiles) > 2 ? 'lg:grid-cols-4' : '' }}">
                    @foreach ($tiles as [$value, $label, $tone, $href])
                        <a @if ($href) href="{{ $href }}" @endif class="block rounded-xl bg-black/20 px-3 py-2.5 transition {{ $href ? 'hover:bg-black/30' : '' }}">
                            <span class="block text-xl font-extrabold tabular-nums {{ $tone }}">{{ $value }}</span>
                            <span class="block text-[11.5px] leading-snug text-brand-100/70">{{ $label }}</span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Which clients; a real navigation, the list is built on the server. --}}
        <div class="flex flex-wrap items-center gap-2">
        <div class="flex max-w-full items-center gap-1 overflow-x-auto rounded-xl bg-white/[0.04] p-1 ring-1 ring-white/10">
            @foreach ([
                'active' => ['label' => 'Active', 'count' => $activeCount],
                'dm' => ['label' => 'DM', 'count' => $dmCount],
                'unassigned' => ['label' => 'No manager', 'count' => $unassignedCount],
                'inactive' => ['label' => 'Inactive', 'count' => $inactiveCount],
                'all' => ['label' => 'All', 'count' => $activeCount + $inactiveCount],
            ] as $key => $tab)
                <a href="{{ route('clients.index', ['status' => $key, 'sort' => $sort, 'q' => $q ?: null]) }}"
                   @class([
                       'inline-flex shrink-0 items-center gap-1.5 px-3 py-2 min-h-[40px] rounded-lg text-sm font-semibold transition duration-150',
                       'bg-white/[0.14] text-white ring-1 ring-white/15' => $status === $key,
                       'text-brand-100/60 hover:text-white' => $status !== $key,
                   ])>
                    {{ $tab['label'] }}
                    <span @class([
                        'inline-flex items-center justify-center min-w-[20px] px-1 h-5 rounded-full text-[11px] font-bold tabular-nums',
                        'bg-brand-400/20 text-brand-200' => $status === $key,
                        'bg-white/10 text-brand-100/60' => $status !== $key,
                    ])>{{ $tab['count'] }}</span>
                </a>
            @endforeach
        </div>
            <div class="ml-auto flex items-center gap-1 text-xs">
                <span class="text-brand-100/50">Sort</span>
                @foreach (['urgent' => 'Most urgent', 'name' => 'A–Z'] as $key => $label)
                    <a href="{{ route('clients.index', ['status' => $status, 'sort' => $key, 'q' => $q ?: null]) }}" class="inline-flex h-8 items-center rounded-lg px-2.5 font-semibold {{ $sort === $key ? 'bg-white/10 text-white' : 'text-brand-100/55 hover:text-white' }}">{{ $label }}</a>
                @endforeach
            </div>
        </div>

        @if ($clients->isEmpty())
            <x-empty-state :message="$q !== '' ? 'No client matches “'.$q.'”.' : ($status === 'inactive' ? 'No inactive clients.' : 'No clients yet.')">
                <x-btn :href="route('clients.create')" icon="plus" size="sm">Add your first client</x-btn>
            </x-empty-state>
        @else
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($clients as $i => $client)
                    @php
                        $s = $setup[$client->id] ?? null;
                        $sPct = $s && $s['total'] ? (int) round($s['done'] / $s['total'] * 100) : null;
                        $manager = $client->teamMembers->first(fn ($u) => (bool) $u->pivot->is_account_manager);
                        $brief = $client->brief;
                        $place = $client->address ? trim(\Illuminate\Support\Str::afterLast(rtrim($client->address, ' ,.'), ',')) : null;
                        $meta = implode(' · ', array_filter([$manager?->name, $client->phone, $place ?: null])) ?: 'No contact details';
                    @endphp
                    <article @class([
                        'setup-card group relative flex flex-col rounded-2xl border border-white/[0.07] bg-[#15303f] transition duration-200 hover:-translate-y-0.5 hover:border-brand-400/40 hover:shadow-lg hover:shadow-black/20',
                        'opacity-60 hover:opacity-100' => ! $client->is_active,
                    ]) style="animation-delay: {{ min($i, 12) * 35 }}ms" x-data="{ menu: false }" @keydown.escape="menu = false">
                        <a href="{{ route('clients.show', $client) }}" class="flex items-center gap-3 p-4 pr-14 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand-400 rounded-2xl">
                            <span class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-xl {{ $client->logoUrl() ? 'bg-white' : 'bg-white/[0.06] ring-1 ring-white/10' }}">
                                @if ($client->logoUrl())
                                    <img src="{{ $client->logoUrl() }}" alt="" loading="lazy" class="h-full w-full object-contain p-1">
                                @else
                                    <span class="text-lg font-bold text-brand-300">{{ mb_strtoupper(mb_substr($client->name, 0, 1)) }}</span>
                                @endif
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-[15px] font-semibold text-white group-hover:text-brand-200">{{ $client->name }}</span>
                                <span class="mt-0.5 block truncate text-[12.5px] text-brand-100/55">
                                    {{ $meta }}
                                </span>
                            </span>
                        </a>

                        {{-- What needs attention, labelled --}}
                        <div class="flex flex-wrap items-center gap-1.5 px-4 pb-4 text-[11.5px] font-semibold">
                            @unless ($client->is_active)
                                <span class="rounded-md bg-white/10 px-2 py-1 text-brand-100/70">Inactive</span>
                            @endunless
                            @if ($client->is_active && ! $manager)
                                <a href="{{ route('clients.show', $client) }}#team" class="rounded-md bg-red-500/10 px-2 py-1 text-red-200 ring-1 ring-red-400/25">No account manager</a>
                            @endif
                            @if ($s)
                                <a href="{{ route('clients.show', $client) }}#setup" title="Mandatory setup: {{ $s['done'] }} of {{ $s['total'] }} done{{ $s['late'] ? ', '.$s['late'].' late' : '' }}"
                                   class="inline-flex items-center gap-1.5 rounded-md px-2 py-1 ring-1 transition {{ $s['late'] ? 'bg-red-500/10 text-red-200 ring-red-400/25' : ($s['missing'] ? 'bg-amber-400/10 text-amber-200 ring-amber-400/20' : 'bg-emerald-400/10 text-emerald-200 ring-emerald-400/20') }}">
                                    <span class="rounded bg-brand-400/20 px-1 text-[10px] text-brand-200">DM</span>
                                    Setup {{ $s['done'] }}/{{ $s['total'] }}
                                    <span class="h-1 w-8 overflow-hidden rounded-full bg-white/15"><span class="block h-full rounded-full {{ $s['missing'] ? ($s['late'] ? 'bg-red-400' : 'bg-amber-300') : 'bg-emerald-400' }}" style="width: {{ $sPct }}%"></span></span>
                                    @if ($s['late'])<span>· {{ $s['late'] }} late</span>@endif
                                </a>
                            @endif
                            @php $run = $runway[$client->id] ?? null; $o = $owed[$client->id] ?? null; @endphp
                            @if ($client->is_active && $run && $run['depletion_date'])
                                <span class="rounded-md px-2 py-1 ring-1 {{ $run['status'] === 'critical' ? 'bg-red-500/10 text-red-200 ring-red-400/25' : ($run['status'] === 'warning' ? 'bg-amber-400/10 text-amber-200 ring-amber-400/20' : 'bg-white/[0.06] text-brand-100/70 ring-white/10') }}"
                                      title="Reels in hand, and the day the last one goes out at the target pace">{{ $run['remaining'] }} {{ Str::plural('reel', $run['remaining']) }} left · {{ $run['remaining'] ? 'runs out '.$run['depletion_date']->format('j M') : 'out now' }}</span>
                            @endif
                            @if ($o)
                                <span class="rounded-md px-2 py-1 ring-1 {{ $o['overdue'] ? 'bg-red-500/10 text-red-200 ring-red-400/25' : 'bg-amber-400/10 text-amber-200 ring-amber-400/20' }}">{{ \App\Support\ClientHub::rupees($o['total']) }} unpaid{{ $o['overdue'] ? ' · overdue' : '' }}</span>
                            @endif
                            @if ($brief?->isSubmitted())
                                <span class="rounded-md bg-emerald-400/10 px-2 py-1 text-emerald-200 ring-1 ring-emerald-400/20">Brief ✓</span>
                            @elseif ($brief)
                                <span class="rounded-md bg-white/[0.06] px-2 py-1 text-brand-100/70 ring-1 ring-white/10" title="Brand brief: {{ $brief->requiredAnswered() }} of {{ $brief->requiredTotal() }} required answers">Brief {{ $brief->requiredAnswered() }}/{{ $brief->requiredTotal() }}</span>
                            @elseif ($s)
                                <span class="rounded-md bg-white/[0.06] px-2 py-1 text-brand-100/50 ring-1 ring-white/10">Brief not started</span>
                            @endif
                        </div>

                        {{-- Actions, out of the way: Delete is never one stray tap from the list --}}
                        <div class="absolute right-2 top-2">
                            <button type="button" @click="menu = !menu" :aria-expanded="menu" aria-label="Actions for {{ $client->name }}"
                                    class="flex h-10 w-10 items-center justify-center rounded-xl text-xl leading-none text-brand-100/50 transition hover:bg-white/[0.08] hover:text-white">⋯</button>
                            <div x-show="menu" x-cloak x-transition.origin.top.right @click.outside="menu = false"
                                 class="absolute right-0 z-20 mt-1 w-48 overflow-hidden rounded-xl bg-[#0f2230] py-1 text-sm shadow-2xl ring-1 ring-white/10">
                                <a href="{{ route('clients.edit', $client) }}" class="block px-4 py-2.5 text-white hover:bg-white/[0.06]">Edit details</a>
                                @if ($s)
                                    <a href="{{ route('clients.show', $client) }}#setup" class="block px-4 py-2.5 text-white hover:bg-white/[0.06]">Mandatory setup</a>
                                @endif
                                <form method="POST" action="{{ route('clients.destroy', $client) }}" onsubmit="return confirm('Delete {{ addslashes($client->name) }}? This cannot be undone.');" class="border-t border-white/[0.06]">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="block w-full px-4 py-2.5 text-left text-red-300 hover:bg-red-500/10">Delete client</button>
                                </form>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif

        <div>
            {{ $clients->links() }}
        </div>
    </div>
</x-app-layout>
