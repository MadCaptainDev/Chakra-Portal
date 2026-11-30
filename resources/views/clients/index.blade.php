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
        {{-- Server-rendered, not the Alpine x-tab-nav switch: the list
             underneath is paginated per status, so a tab here is a real
             navigation, not a client-side toggle over data already on the
             page. --}}
        <div class="flex max-w-full items-center gap-1 overflow-x-auto rounded-xl bg-white/[0.04] p-1 ring-1 ring-white/10 sm:inline-flex">
            @foreach ([
                'active' => ['label' => 'Active', 'count' => $activeCount],
                'dm' => ['label' => 'DM', 'count' => $dmCount],
                'unassigned' => ['label' => 'No manager', 'count' => $unassignedCount],
                'inactive' => ['label' => 'Inactive', 'count' => $inactiveCount],
                'all' => ['label' => 'All', 'count' => $activeCount + $inactiveCount],
            ] as $key => $tab)
                <a href="{{ route('clients.index', ['status' => $key]) }}"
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

        @if ($clients->isEmpty())
            <x-empty-state :message="$status === 'inactive' ? 'No inactive clients.' : 'No clients yet.'">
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
