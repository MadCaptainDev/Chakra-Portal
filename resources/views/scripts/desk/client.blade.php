@php
    use App\Support\BrandBrief;
    use App\Support\ClientReels;

    $stage = [
        'draft' => ['Writing', 'bg-white/10 text-brand-100/80'],
        'writing' => ['Writing', 'bg-white/10 text-brand-100/80'],
        'internal_review' => ['Waiting for approval', 'bg-amber-400/15 text-amber-300'],
        'changes_required' => ['Changes needed', 'bg-red-400/15 text-red-300'],
        'ready' => ['Approved', 'bg-emerald-400/15 text-emerald-300'],
        'client_review' => ['With client', 'bg-sky-400/15 text-sky-300'],
        'completed' => ['Client approved', 'bg-emerald-400/15 text-emerald-300'],
    ];
    $brief = $client->brief;
@endphp

<x-app-layout :title="$client->name.' — writing'">
    <x-slot name="header">
        <x-page-header :title="$client->name" eyebrow="Writing desk" subtitle="Everything you need to write for them, and nothing you don't.">
            <x-slot name="actions">
                <x-btn :href="route('scripts.desk')" variant="secondary">All clients</x-btn>
            </x-slot>
        </x-page-header>
    </x-slot>

    @include('scripts._tabs')

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_380px]">
        <div class="min-w-0 space-y-6">

            {{-- Start a script --}}
            @if (auth()->user()->isAdmin() || auth()->user()->hasPermission('scripts', 'create'))
                <x-card class="p-4 sm:p-5">
                    <form method="POST" action="{{ route('scripts.desk.store', $client) }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                        @csrf
                        <div class="min-w-0 flex-1">
                            <x-input-label for="title" value="New script for {{ $client->name }}" />
                            <x-text-input id="title" name="title" class="mt-1 w-full" required maxlength="255"
                                          placeholder="Working title, e.g. Diwali offer reel" :value="old('title')" />
                            <x-input-error :messages="$errors->get('title')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="due_on" value="Due (optional)" />
                            <x-text-input id="due_on" name="due_on" type="date" class="mt-1" :value="old('due_on')" />
                        </div>
                        <x-btn type="submit" icon="plus">Start writing</x-btn>
                    </form>
                    <p class="mt-2 text-xs text-brand-100/50">Opens the editor with Hook, Body and CTA ready to fill.</p>
                </x-card>
            @endif

            {{-- Their scripts --}}
            <section>
                <h2 class="mb-3 text-sm font-semibold uppercase tracking-[0.14em] text-brand-100/60">Scripts</h2>
                @forelse ($scripts as $script)
                    @php [$label, $tone] = $stage[$script->status] ?? [$script->statusLabel(), 'bg-white/10 text-white']; @endphp
                    <a href="{{ $script->canSubmitForApproval() ? route('scripts.edit', $script) : route('scripts.show', $script) }}"
                       class="mb-2 flex items-center gap-3 rounded-xl bg-white/5 px-4 py-3 ring-1 ring-white/10 transition hover:bg-white/[0.08]">
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-semibold text-white">{{ $script->title }}</span>
                            <span class="block text-xs text-brand-100/50">
                                {{ $script->sections_count }} {{ Str::plural('section', $script->sections_count) }} · edited {{ $script->updated_at->diffForHumans() }}
                                @if ($script->open_highlights_count) · <span class="font-semibold text-amber-300">{{ $script->open_highlights_count }} to fix</span> @endif
                            </span>
                        </span>
                        <span class="shrink-0 rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $tone }}">{{ $label }}</span>
                    </a>
                @empty
                    <p class="rounded-xl bg-white/5 px-4 py-8 text-center text-sm text-brand-100/50 ring-1 ring-white/10">No scripts for {{ $client->name }} yet.</p>
                @endforelse
            </section>

            {{-- Reels --}}
            @foreach (['top' => ['Best performing', 'What travelled furthest — study the hook and pacing.'], 'recent' => ['Recent videos', 'What they posted lately, so you don\'t repeat it.']] as $key => [$heading, $hint])
                <section>
                    <div class="mb-3">
                        <h2 class="text-sm font-semibold uppercase tracking-[0.14em] text-brand-100/60">{{ $heading }}</h2>
                        <p class="text-xs text-brand-100/40">{{ $hint }}</p>
                    </div>
                    @if ($reels[$key]->isEmpty())
                        <p class="rounded-xl bg-white/5 px-4 py-6 text-center text-sm text-brand-100/50 ring-1 ring-white/10">
                            No reels synced for this client yet.
                        </p>
                    @else
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                            @foreach ($reels[$key] as $reel)
                                <a href="{{ $reel['url'] }}" target="_blank" rel="noopener"
                                   class="group overflow-hidden rounded-xl bg-white/5 ring-1 ring-white/10 transition hover:ring-brand-300/50">
                                    <div class="relative aspect-[9/16] bg-black/40">
                                        @if ($reel['thumbnail'])
                                            <img src="{{ $reel['thumbnail'] }}" alt="" loading="lazy" referrerpolicy="no-referrer"
                                                 class="h-full w-full object-cover transition group-hover:scale-[1.03]" onerror="this.remove()">
                                        @endif
                                        <span class="absolute bottom-2 left-2 rounded-md bg-black/70 px-2 py-0.5 text-xs font-bold text-white">
                                            ▶ {{ ClientReels::views($reel['views']) }}
                                        </span>
                                        @if ($key === 'top' && $loop->first)
                                            <span class="absolute right-2 top-2 rounded-md bg-amber-400 px-2 py-0.5 text-[11px] font-bold text-brand-900">Top</span>
                                        @endif
                                    </div>
                                    <div class="p-2.5">
                                        <p class="line-clamp-2 text-xs text-white/85">{{ $reel['caption'] ?: 'No caption' }}</p>
                                        <p class="mt-1 text-[11px] text-brand-100/40">{{ $reel['posted'] }}</p>
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </section>
            @endforeach
        </div>

        {{-- Brief: only the answers that change what you write. No contact details. --}}
        <aside class="space-y-4 lg:sticky lg:top-4 lg:self-start">
            {{-- This month's mix: how many of each purpose, noted while writing -- never mandatory. --}}
            <x-card class="p-4 sm:p-5">
                <div class="mb-3">
                    <h2 class="font-semibold text-white">{{ now()->format('F Y') }} plan</h2>
                    <p class="text-xs text-brand-100/50">Written so far vs. the mix planned for {{ $client->name }}.</p>
                </div>

                @if ($canEditContentPlan)
                    <form method="POST" action="{{ route('scripts.desk.content-plan', $client) }}" class="space-y-3">
                        @csrf
                        @foreach ($contentPlan as $row)
                            <div class="flex items-center gap-3">
                                <label for="target-{{ $row['purpose']->id }}" class="min-w-0 flex-1 text-sm text-brand-100/80">{{ $row['purpose']->name }}</label>
                                <span class="shrink-0 text-xs text-brand-100/50">{{ $row['actual'] }} /</span>
                                <x-text-input id="target-{{ $row['purpose']->id }}" name="targets[{{ $row['purpose']->id }}]" type="number" min="0" max="999"
                                              class="w-16 shrink-0 text-center" :value="old('targets.'.$row['purpose']->id, $row['target'])" placeholder="—" />
                            </div>
                        @endforeach
                        <x-btn type="submit" size="sm" class="w-full">Save plan</x-btn>
                    </form>
                @else
                    @php $hasPlan = collect($contentPlan)->contains(fn ($row) => $row['target'] !== null || $row['actual'] > 0); @endphp
                    @if ($hasPlan)
                        <div class="space-y-3">
                            @foreach ($contentPlan as $row)
                                @continue($row['target'] === null && $row['actual'] === 0)
                                @php
                                    $target = $row['target'];
                                    $pct = $target ? min(100, intdiv($row['actual'] * 100, $target)) : 100;
                                    $over = $target !== null && $row['actual'] > $target;
                                @endphp
                                <div>
                                    <div class="mb-1 flex items-center justify-between text-xs">
                                        <span class="text-brand-100/70">{{ $row['purpose']->name }}</span>
                                        <span class="font-semibold {{ $over ? 'text-amber-300' : 'text-white' }}">{{ $row['actual'] }}{{ $target !== null ? ' / '.$target : '' }}</span>
                                    </div>
                                    <div class="h-1.5 w-full overflow-hidden rounded-full bg-white/10">
                                        <div class="h-full rounded-full {{ $over ? 'bg-amber-400' : 'bg-brand-300' }}" style="width: {{ $pct }}%"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="text-sm text-brand-100/50">No plan set for this month.</p>
                    @endif
                @endif
            </x-card>

            <x-card class="p-4 sm:p-5">
                <div class="mb-3 flex items-center gap-3">
                    @if ($client->logoUrl())
                        <img src="{{ $client->logoUrl() }}" alt="" class="h-12 w-12 rounded-xl bg-white object-contain p-1">
                    @endif
                    <div class="min-w-0">
                        <h2 class="truncate font-semibold text-white">Brief</h2>
                        <p class="text-xs text-brand-100/50">What they told us about their brand.</p>
                    </div>
                </div>
                @if ($brief?->exists && $brief->answers->isNotEmpty())
                    @include('clients._brief', ['brief' => $brief, 'keys' => BrandBrief::WRITER_KEYS, 'compact' => true])
                @else
                    <p class="text-sm text-brand-100/50">No brief yet. Ask the account manager what to know before writing.</p>
                @endif
            </x-card>
        </aside>
    </div>
</x-app-layout>
