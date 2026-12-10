<x-app-layout :title="$client->name">
    @php
        $heroManager = $teamMembers->first(fn ($u) => (bool) $u->pivot->is_account_manager);
        $digits = preg_replace('/\D+/', '', (string) $client->phone);
        $wa = $digits ? (strlen($digits) === 10 ? '91'.$digits : $digits) : null;
        // WhatsApp goes through the studio's connected number (the inbox), never a wa.me link.
        $waHref = $wa && Route::has('whatsapp-crm.inbox.index') && auth()->user()->can('whatsapp-crm.view')
            ? (($conv = \App\Models\WhatsappConversation::query()->where('wa_id', $wa)->first())
                ? route('whatsapp-crm.inbox.show', $conv) : route('whatsapp-crm.inbox.index', ['q' => $digits]))
            : null;
        $quick = 'flex h-14 flex-col items-center justify-center gap-0.5 rounded-2xl text-[11.5px] font-semibold transition hover:-translate-y-0.5';
    @endphp
    <x-slot name="header">
        {{-- The client at a glance: who, who runs them, and the four things people do next. --}}
        <div class="setup-in flex flex-col gap-4">
            <a href="{{ route('clients.index') }}" class="inline-flex w-fit items-center gap-1 text-[13px] text-brand-100/60 hover:text-white">‹ Clients</a>
            <div class="flex flex-wrap items-center gap-4">
                <span class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-2xl {{ $client->logoUrl() ? 'bg-white' : 'bg-white/[0.06] ring-1 ring-white/10' }}">
                    @if ($client->logoUrl())
                        <img src="{{ $client->logoUrl() }}" alt="" class="h-full w-full object-contain p-1.5">
                    @else
                        <span class="text-2xl font-extrabold text-brand-300">{{ mb_strtoupper(mb_substr($client->name, 0, 1)) }}</span>
                    @endif
                </span>
                <div class="min-w-0 flex-1">
                    <h1 class="text-2xl font-bold leading-tight text-white sm:text-[28px]">{{ $client->name }}</h1>
                    <div class="mt-1.5 flex flex-wrap gap-1.5 text-[11.5px] font-semibold">
                        @unless ($client->is_active)<span class="rounded-md bg-white/10 px-2 py-0.5 text-brand-100/70">Inactive</span>@endunless
                        @if ($client->is_dm)<span class="rounded-md bg-brand-400/15 px-2 py-0.5 text-brand-200">DM client</span>@endif
                        <span class="rounded-md bg-white/[0.07] px-2 py-0.5 text-brand-100/75">{{ $client->isOccasion() ? 'Occasion'.($client->service_note ? ' — '.$client->service_note : '') : 'Regular' }}</span>
                    </div>
                </div>
            </div>

            <a href="#team"
               class="flex items-center gap-2.5 rounded-2xl px-3.5 py-2.5 text-[13px] ring-1 transition {{ $heroManager ? 'bg-white/[0.04] ring-white/[0.06] hover:bg-white/[0.07]' : 'bg-red-500/[0.08] ring-red-400/25 hover:bg-red-500/[0.12]' }}">
                @if ($heroManager)
                    <span class="flex h-7 w-7 items-center justify-center rounded-full bg-amber-400 text-[11px] font-bold text-brand-900">{{ mb_strtoupper(mb_substr($heroManager->name, 0, 1)) }}</span>
                    <span class="min-w-0 flex-1 truncate text-brand-100/80"><span class="text-brand-100/50">Account manager</span> {{ $heroManager->name }}</span>
                @else
                    <span class="flex h-7 w-7 items-center justify-center rounded-full border border-dashed border-red-300/60 text-red-300">?</span>
                    <span class="min-w-0 flex-1 font-semibold text-red-200">No account manager — assign one</span>
                @endif
                <span class="text-brand-100/40">›</span>
            </a>

            <div class="grid grid-cols-4 gap-2 sm:max-w-xl">
                @if ($digits)
                    <a href="tel:+{{ strlen($digits) === 10 ? '91'.$digits : $digits }}" class="{{ $quick }} bg-white/[0.06] text-white hover:bg-white/[0.1]">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106a1.125 1.125 0 0 0-1.173.417l-.97 1.293a1.125 1.125 0 0 1-1.21.38 12.035 12.035 0 0 1-7.143-7.143 1.125 1.125 0 0 1 .38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 4.5v2.25Z"/></svg>
                        Call
                    </a>
                    @if ($waHref)
                    <a href="{{ $waHref }}" class="{{ $quick }} bg-white/[0.06] text-white hover:bg-white/[0.1]">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8.625 12a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0ZM2.25 12.76c0 1.6 1.123 2.994 2.707 3.227 1.087.16 2.185.283 3.293.369V21l4.184-4.183a1.14 1.14 0 0 1 .778-.332 48.294 48.294 0 0 0 5.83-.498c1.585-.233 2.708-1.626 2.708-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0 0 12 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018Z"/></svg>
                        WhatsApp
                    </a>
                    @endif
                @else
                    <span class="{{ $quick }} col-span-2 bg-white/[0.03] text-brand-100/40 hover:translate-y-0">No phone saved</span>
                @endif
                @if (Route::has('shoots.create') && auth()->user()->can('shoots.create'))
                    <a href="{{ route('shoots.create', ['client_id' => $client->id]) }}" class="{{ $quick }} bg-brand-400 font-bold text-brand-900 hover:bg-brand-300">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m15.75 10.5 4.72-4.72a.75.75 0 0 1 1.28.53v11.38a.75.75 0 0 1-1.28.53l-4.72-4.72M4.5 18.75h9a2.25 2.25 0 0 0 2.25-2.25v-9a2.25 2.25 0 0 0-2.25-2.25h-9A2.25 2.25 0 0 0 2.25 7.5v9a2.25 2.25 0 0 0 2.25 2.25Z"/></svg>
                        Book shoot
                    </a>
                @endif
                @can('clients.edit')
                    <a href="{{ route('clients.edit', $client) }}" class="{{ $quick }} bg-white/[0.06] text-white hover:bg-white/[0.1]">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z"/></svg>
                        Edit
                    </a>
                @endcan
            </div>
        </div>
    </x-slot>

    {{-- Tabbed rather than one long scroll. A client record is four unrelated
         jobs -- who they are, what they told us, what we hold for them, and
         their login -- and stacking them meant the brief, the thing most often
         wanted, sat below a contact card and above an invoice table.

         Every panel is rendered and Alpine only switches which is visible, so
         switching costs nothing and find-in-page still reaches all of it. --}}
    {{-- The Instagram insights page links back with a #social fragment;
         reading it once on load is what makes that landing on the right tab
         instead of always Overview. --}}
    {{-- Five tabs: the client at a glance, what they told us, money, their
         social accounts (and competitors), and access (logins we hold, their
         login, their team). Old #fragments land on the tab that now holds them. --}}
    @php
        $isDm = \App\Support\ClientSetup::isDm($client);
        if ($isDm) {
            \App\Support\ClientSetup::sync($client);
            $setupRows = \App\Support\ClientSetup::for($client);
            $setupProg = \App\Support\ClientSetup::progress($setupRows);
            $setupLate = $setupRows->filter(fn ($r) => $r['todo']?->due_on?->lt(today()));
        }
        $fc = $hub['forecast'];
        // What needs doing on this client, most urgent first; each one opens where it is fixed.
        $attentionRows = array_values(array_filter([
            $isDm && $setupLate->isNotEmpty() ? ['red', $setupLate->count().' setup '.Str::plural('item', $setupLate->count()).' late: '.$setupLate->take(2)->map(fn ($r) => $r['item']->label)->implode(', '), 'Setup', '#setup'] : null,
            $client->is_active && ! $heroManager ? ['red', 'No account manager: nobody owns this client\'s To-dos', 'Assign', '#team'] : null,
            $fc['linked'] && $fc['status'] === 'critical' ? ['red', $fc['remaining'] ? 'Reels run out '.$fc['depletion_date']->format('j M').' and no shoot is booked' : 'No reels left and no shoot booked', 'Book shoot', Route::has('shoots.create') ? route('shoots.create', ['client_id' => $client->id]) : null] : null,
            $fc['linked'] && $fc['status'] === 'warning' ? ['amber', 'Reels run out '.$fc['depletion_date']->format('j M').'; book a shoot soon', 'Book shoot', Route::has('shoots.create') ? route('shoots.create', ['client_id' => $client->id]) : null] : null,
            ($hub['unpaidTotal'] ?? 0) > 0 ? ['amber', \App\Support\ClientHub::rupees($hub['unpaidTotal']).' unpaid across '.$hub['unpaid']->count().' '.Str::plural('invoice', $hub['unpaid']->count()), 'Money', '#money'] : null,
            $isDm && ! $setupLate->isNotEmpty() && $setupProg['missing'] ? ['amber', $setupProg['missing'].' mandatory setup '.Str::plural('item', $setupProg['missing']).' still to do', 'Setup', '#setup'] : null,
            ! $client->brief?->isSubmitted() ? ['amber', $client->brief ? 'Brand brief not finished ('.$client->brief->requiredAnswered().'/'.$client->brief->requiredTotal().')' : 'Brand brief not started', 'Brief', '#brief'] : null,
        ]));
    @endphp
    <div class="space-y-6" x-data="{ tab: 'overview',
             go() {
                 const h = window.location.hash.slice(1);
                 const t = ({ competitors: 'social', credentials: 'access', login: 'access', team: 'access' })[h] ?? (['overview', 'setup', 'brief', 'brand', 'money', 'social', 'access'].includes(h) ? h : null);
                 if (t) { this.tab = t; }
             } }"
         x-init="go()" @hashchange.window="go()">
        {{-- Pinned under the app bar on phones, so the sections are always one tap away. --}}
        <div class="sticky top-16 z-20 -mx-4 bg-brand-900/95 px-4 py-1.5 backdrop-blur sm:static sm:mx-0 sm:bg-transparent sm:p-0 sm:backdrop-blur-none">
        <div class="overflow-x-auto -mx-1 px-1 pb-1">
            <x-tab-nav model="tab" :tabs="array_filter([
                'overview' => ['label' => 'Overview', 'count' => count($attentionRows) ?: null],
                'setup' => $isDm ? ['label' => 'Setup', 'count' => $setupProg['done'].'/'.$setupProg['total']] : null,
                'brief' => ['label' => 'Brand Brief', 'count' => $client->brief?->exists
                    ? $client->brief->requiredAnswered().'/'.$client->brief->requiredTotal()
                    : null],
                'brand' => ['label' => 'Brand kit', 'count' => $client->brandAssets()->count() ?: null],
                'money' => ['label' => auth()->user()->canSeeMoney() ? 'Money & hours' : 'Hours'],
                'social' => ['label' => 'Social', 'count' => $client->socialAccounts
                    ->where('status', App\Models\SocialAccount::STATUS_CONNECTED)->count() ?: null],
                'access' => auth()->user()->can('clients.credentials') || auth()->user()->can('clients.manage')
                    ? ['label' => 'Access']
                    : null,
            ])" />
        </div>
        </div>

        {{-- Mandatory setup: its own tab for DM clients --}}
        @if ($isDm)
            <div x-show="tab === 'setup'" x-cloak class="space-y-6">
                @include('clients._setup')
            </div>
        @endif

        <div x-show="tab === 'overview'" x-cloak class="space-y-6">
            @if (auth()->user()->canSeeMoney())
                @include('clients._health')
            @endif
        @if ($attentionRows)
            <section class="setup-in rounded-2xl border border-red-400/25 bg-[#15303f] p-4 sm:p-5">
                <h2 class="text-[15px] font-bold text-white">Needs attention</h2>
                <ul class="mt-2 divide-y divide-white/[0.06]">
                    @foreach ($attentionRows as [$tone, $text, $cta, $href])
                        <li>
                            <a @if ($href) href="{{ $href }}" @endif class="flex items-center gap-3 py-3 text-[13.5px] text-white {{ $href ? 'hover:text-brand-200' : '' }}">
                                <span class="h-2 w-2 shrink-0 rounded-full {{ $tone === 'red' ? 'bg-red-400' : 'bg-amber-300' }}"></span>
                                <span class="min-w-0 flex-1">{{ $text }}</span>
                                @if ($href)<span class="shrink-0 text-xs font-semibold text-brand-300">{{ $cta }} ›</span>@endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
        @include('clients._hub')
        @if (! $isDm && $client->is_active && auth()->user()->can('clients.edit'))
            <form method="POST" action="{{ route('client-setup.dm', $client) }}" class="flex items-center gap-3 rounded-2xl border border-dashed border-white/10 px-4 py-3 text-sm text-brand-100/60">@csrf
                <span class="mr-auto">Not a DM client, so no mandatory setup checklist.</span>
                <button class="font-semibold text-brand-300 hover:text-white">Make it a DM client</button>
            </form>
        @endif

        {{-- Contact info --}}
        <x-card class="p-4 sm:p-6 border border-white/10">
            <h3 class="font-semibold text-white mb-3">Contact Info</h3>
            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                <div>
                    <dt class="text-brand-100/60">Address</dt>
                    <dd class="text-white">{{ $client->address ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-brand-100/60">Email</dt>
                    <dd class="text-white">{{ $client->email ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-brand-100/60">Phone</dt>
                    <dd class="text-white">{{ $client->phone ?: '—' }}</dd>
                </div>
                @if ($client->whatsapp_portal_enabled && $client->phone)
                    <div>
                        <dt class="text-brand-100/60">WhatsApp portal</dt>
                        <dd class="text-white">Active — runs the Client portal automation in WhatsApp CRM</dd>
                    </div>
                @endif
                @if ($ventureLabel)
                    <div>
                        <dt class="text-brand-100/60">Timesheet venture</dt>
                        <dd class="text-white">{{ $ventureLabel }}</dd>
                    </div>
                @endif
            </dl>
        </x-card>

        </div>

        <div x-show="tab === 'brief'" x-cloak class="space-y-6">
        {{-- The brand brief. Here rather than further down because it is client
             identity, not client accounting -- the same kind of thing as the
             contact card above it. Read-only: v1 has the client owning their
             own answers, and a staff edit would need to record who changed
             what before it could be trusted. --}}
        @php $brief = $client->brief; @endphp
        <x-card class="p-4 sm:p-6 border border-white/10" x-data="{ open: {{ $brief?->exists ? 'false' : 'true' }} }">
            <div class="flex flex-wrap items-start justify-between gap-3 mb-3">
                <div class="min-w-0">
                    <h3 class="font-semibold text-white">Brand brief</h3>
                    <p class="text-xs text-brand-100/60 mt-0.5">
                        @if ($brief?->isSubmitted())
                            Sent in {{ $brief->submitted_at?->format('j M Y') }}
                        @elseif ($brief?->exists)
                            {{ $brief->requiredAnswered() }} of {{ $brief->requiredTotal() }} answered
                        @else
                            Not started
                        @endif
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    {{-- x-badge's `color` is a class string, not a colour name.
                         These borrow the palette the status map already uses. --}}
                    @if ($brief?->isSubmitted())
                        <x-badge color="bg-green-400/15 text-green-200">Done</x-badge>
                    @elseif ($brief?->exists)
                        <x-badge color="bg-amber-400/15 text-amber-200">In progress</x-badge>
                    @else
                        <x-badge color="bg-white/10 text-brand-100/70">Not started</x-badge>
                    @endif

                    @if ($brief?->exists)
                        <button type="button" @click="open = !open"
                                class="text-xs font-semibold uppercase tracking-widest text-brand-300 hover:text-brand-200">
                            <span x-text="open ? 'Hide' : 'Show'">Show</span>
                        </button>
                    @endif
                </div>
            </div>

            @unless ($brief?->isSubmitted())
                @if ($client->phone)
                    @php
                        $nudge = 'Hi '.$client->name.' — before we start writing, could you fill in your brand brief? '
                            .'It takes about ten minutes: '.($brief?->publicUrl() ?? route('client.brief'));
                    @endphp
                    <div class="mb-3 flex flex-wrap items-center gap-2" x-data="{ copied: false }">
                        @can('clients.edit')
                            <form method="POST" action="{{ route('clients.brief.nudge', $client) }}">
                                @csrf
                                <button type="submit"
                                        class="inline-flex items-center gap-1.5 rounded-md bg-brand-400 px-3 py-2 text-xs font-semibold uppercase tracking-widest text-brand-900 hover:bg-brand-500">
                                    Nudge on WhatsApp
                                </button>
                            </form>
                        @endcan
                        <button type="button"
                                @click="navigator.clipboard.writeText(@js($nudge)).then(() => { copied = true; setTimeout(() => copied = false, 2000) })"
                                class="text-xs font-semibold uppercase tracking-widest text-brand-100/60 hover:text-white">
                            <span x-text="copied ? 'Copied' : 'Copy message'">Copy message</span>
                        </button>
                    </div>
                @endif
            @endunless

            {{-- The share link, and what can be done with the answers.
                 Below the nudge because issuing a link is the step before
                 sending one, and above the answers because a brief that is not
                 filled in yet has nothing to read underneath. --}}
            @can('clients.edit')
                <div class="mb-4 rounded-lg bg-brand-900/40 ring-1 ring-white/10 p-3.5" x-data="{ copied: false }">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                        <p class="text-xs font-semibold uppercase tracking-wider text-brand-100/60">Fill-in link</p>
                        @if ($brief?->isSubmitted())
                            <span class="text-[11px] text-brand-100/60">Closed — this brief has been sent in</span>
                        @elseif ($brief?->public_token)
                            <span class="text-[11px] text-brand-100/60">Open · anyone with the link can fill it once</span>
                        @endif
                    </div>

                    @if ($brief?->public_token && ! $brief->isSubmitted())
                        <div class="flex gap-2 mb-2">
                            <input type="text" readonly value="{{ $brief->publicUrl() }}" x-ref="link"
                                   class="flex-1 min-w-0 rounded-md border-white/15 bg-white/5 text-xs font-mono text-brand-100/80">
                            <button type="button"
                                    @click="$refs.link.select(); navigator.clipboard.writeText($refs.link.value); copied = true; setTimeout(() => copied = false, 2000)"
                                    class="shrink-0 rounded-md bg-white/5 px-3 py-2 text-xs font-semibold uppercase tracking-widest text-brand-100/80 ring-1 ring-white/10 hover:bg-white/[0.09]">
                                <span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
                            </button>
                        </div>
                    @endif

                    <div class="flex flex-wrap items-center gap-2">
                        @unless ($brief?->isSubmitted())
                            <form method="POST" action="{{ route('clients.brief.link', $client) }}"
                                  @if ($brief?->public_token) onsubmit="return confirm('Create a new link? The current one stops working immediately.')" @endif>
                                @csrf
                                <button type="submit" class="text-xs font-semibold uppercase tracking-widest text-brand-300 hover:text-brand-200">
                                    {{ $brief?->public_token ? 'New link' : 'Create link' }}
                                </button>
                            </form>

                            @if ($brief?->public_token)
                                <form method="POST" action="{{ route('clients.brief.link.revoke', $client) }}"
                                      onsubmit="return confirm('Close this link? Answers already saved are kept, but the client cannot get back in until you issue a new one.')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-xs font-semibold uppercase tracking-widest text-brand-100/60 hover:text-red-200">
                                        Close link
                                    </button>
                                </form>
                            @endif
                        @else
                            {{-- The escape hatch that makes "fill it once" safe
                                 to enforce: somebody will send it with a wrong
                                 answer, and retyping a client's words for them
                                 is worse than letting them fix it. --}}
                            <form method="POST" action="{{ route('clients.brief.reopen', $client) }}"
                                  onsubmit="return confirm('Reopen this brief? The client will be able to edit and send it again.')">
                                @csrf
                                <button type="submit" class="text-xs font-semibold uppercase tracking-widest text-brand-300 hover:text-brand-200">
                                    Reopen for editing
                                </button>
                            </form>
                        @endunless

                        @if ($brief?->exists)
                            <a href="{{ route('clients.brief.export', $client) }}"
                               class="ml-auto text-xs font-semibold uppercase tracking-widest text-brand-100/60 hover:text-white">
                                Export as text
                            </a>
                        @endif
                    </div>
                </div>
            @endcan

            <div x-show="open">
                @include('clients._brief', ['brief' => $brief])
            </div>
        </x-card>

        </div>

        <div x-show="tab === 'brand'" x-cloak class="space-y-6">
            @include('clients._brand')
        </div>

        <div x-show="tab === 'money'" x-cloak class="space-y-6">
        {{-- Production hours against this client --}}
        <div>
            <h3 class="font-semibold text-white mb-3">Timesheet hours</h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-card class="p-4 sm:p-5 border border-white/10">
                    <p class="text-xs text-brand-300 uppercase tracking-wide font-semibold">Total logged</p>
                    <p class="text-2xl font-bold text-white mt-1">{{ \App\Models\TimesheetEntry::formatMinutes($timesheet['minutes']) }}</p>
                    <p class="text-xs text-brand-100/60 mt-1">{{ $timesheet['entries'] }} {{ Str::plural('entry', $timesheet['entries']) }}</p>
                </x-card>
                <x-charts.horizontal-bars
                    :items="collect($timesheet['byType'])->map(fn ($row) => ['label' => $row['label'], 'minutes' => $row['minutes']])->all()"
                    :max-minutes="max(1, collect($timesheet['byType'])->max('minutes') ?: 0)"
                    title="By type"
                    :limit="4"
                    :linkable="false"
                    empty="No timesheet hours for this client yet."
                />
            </div>
        </div>

        {{-- Invoice history: admins and the accountant only (User::canSeeMoney) --}}
        @if (auth()->user()->canSeeMoney())
        <div>
            <h3 class="font-semibold text-white mb-3">Invoice History</h3>
            @if ($invoices->isEmpty())
                <x-empty-state message="No invoices for this client yet." />
            @else
                {{-- Mobile: card list --}}
                <div class="md:hidden space-y-3">
                    @foreach ($invoices as $invoice)
                        <a href="{{ route('invoices.show', $invoice) }}" class="block bg-white/5 shadow-sm rounded-lg p-4 border border-white/10">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-semibold text-white">{{ $invoice->invoice_number ?? 'Pending' }}</span>
                                <x-badge :status="$invoice->displayStatus()" />
                            </div>
                            <div class="mt-1 flex items-center justify-between text-sm text-brand-100/60">
                                <span>{{ $invoice->invoice_date->format('d/m/Y') }}</span>
                                <span class="text-white font-semibold">{{ number_format($invoice->total, 2) }}</span>
                            </div>
                        </a>
                    @endforeach
                </div>

                {{-- Desktop: table --}}
                <x-card class="hidden md:block overflow-x-auto border border-white/10">
                    <table class="min-w-full divide-y divide-white/10">
                        <thead class="bg-white/5">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-brand-100/60 uppercase">Invoice #</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-brand-100/60 uppercase">Date</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-brand-100/60 uppercase">Status</th>
                                <th class="px-6 py-3 text-right text-xs font-medium text-brand-100/60 uppercase">Total</th>
                                <th class="px-6 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/10">
                            @foreach ($invoices as $invoice)
                                <tr>
                                    <td class="px-6 py-4 text-sm font-medium text-white">{{ $invoice->invoice_number ?? 'Pending' }}</td>
                                    <td class="px-6 py-4 text-sm text-brand-100/60">{{ $invoice->invoice_date->format('d/m/Y') }}</td>
                                    <td class="px-6 py-4 text-sm"><x-badge :status="$invoice->displayStatus()" /></td>
                                    <td class="px-6 py-4 text-sm text-white text-right">{{ number_format($invoice->total, 2) }}</td>
                                    <td class="px-6 py-4 text-right text-sm">
                                        <a href="{{ route('invoices.show', $invoice) }}" class="text-brand-500 hover:text-brand-300 font-semibold">View</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-card>
            @endif
        </div>
        @endif

        </div>

        <div x-show="tab === 'social'" x-cloak class="space-y-6">
        @include('clients._social')
        </div>

        @can('competitors.view')
        <div x-show="tab === 'social'" x-cloak class="space-y-6">
            @include('clients._competitors')
        </div>
        @endcan

        <div x-show="tab === 'access'" x-cloak class="space-y-6">
        {{-- The logins the studio holds FOR them, as opposed to the login they
             sign in with below. Only rendered for somebody granted the
             separate credentials ability. --}}
        @can('clients.credentials')
            @include('clients._credentials')
        @endcan

        </div>

        <div x-show="tab === 'access'" x-cloak class="space-y-6">
        {{-- ——— Their login ———
             Password set here and handed over by phone: the app sends no real
             mail (MAIL_MAILER is log), so an invite link would go to a log
             file. That also means no self-serve reset, which is said out loud
             below rather than discovered by a client at nine at night.

             Behind `manage`, matching the route: issuing this creates an
             account that can sign in, which is more than editing a record. --}}
        @can('clients.manage')
        <x-card class="p-4 sm:p-6 border border-white/10" x-data="{ open: false }">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 class="font-semibold text-white">Client login</h3>
                    <p class="mt-1 text-sm text-brand-100/70">
                        Lets {{ $client->name }} sign into their own portal — invoices, shoots, published work,
                        their content calendar and Instagram analytics — and nothing of anyone else's.
                    </p>
                </div>

                @if ($login)
                    <span class="shrink-0 inline-flex items-center px-2.5 py-1 rounded-full bg-green-400/15 text-green-200 text-[10px] font-bold uppercase tracking-wide">
                        Active
                    </span>
                @endif
            </div>

            @if ($login)
                <div class="mt-4 rounded-lg bg-brand-900/40 ring-1 ring-white/10 p-4">
                    <p class="text-sm font-semibold text-white">{{ $login->name }}</p>
                    <p class="text-xs text-brand-100/60">{{ $login->email }}</p>
                    <p class="mt-1 text-xs text-brand-100/60">
                        Created {{ $login->created_at->format('j M Y') }}
                    </p>
                </div>

                <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <form method="POST" action="{{ route('clients.login.password', $client) }}">
                        @csrf
                        @method('PUT')
                        <x-input-label for="client_password" value="Set a new password" />
                        <x-text-input id="client_password" name="password" type="text" class="mt-1 block w-full"
                                      placeholder="At least 8 characters" required />
                        <x-input-error :messages="$errors->get('password')" class="mt-2" />
                        <x-primary-button class="mt-2">Update password</x-primary-button>
                    </form>

                    <form method="POST" action="{{ route('clients.login.destroy', $client) }}" class="flex items-end"
                          onsubmit="return confirm('Revoke this login? {{ $client->name }} will not be able to sign in.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit"
                                class="inline-flex items-center min-h-[44px] px-4 rounded-md border border-red-400/30 text-red-200
                                       text-xs font-semibold uppercase tracking-widest hover:bg-red-400/10 transition-colors">
                            Revoke login
                        </button>
                    </form>
                </div>

                <p class="mt-4 text-xs text-brand-100/60">
                    There is no self-serve password reset — the studio does not send email yet, so if they
                    forget it, set a new one here and tell them.
                </p>
            @else
                <div class="mt-4" x-show="! open">
                    <x-primary-button type="button" @click="open = true">Create a login</x-primary-button>
                </div>

                <form method="POST" action="{{ route('clients.login.store', $client) }}" class="mt-4 space-y-4"
                      x-show="open" x-cloak>
                    @csrf

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <x-input-label for="login_name" value="Their name" />
                            <x-text-input id="login_name" name="name" type="text" class="mt-1 block w-full"
                                          value="{{ old('name', $client->name) }}" required />
                            <x-input-error :messages="$errors->get('name')" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="login_email" value="Email (used as the username)" />
                            <x-text-input id="login_email" name="email" type="email" class="mt-1 block w-full"
                                          value="{{ old('email', $client->email) }}" required />
                            <x-input-error :messages="$errors->get('email')" class="mt-2" />
                            <p class="mt-1 text-xs text-brand-100/60">Nothing is sent to it — it is how they sign in.</p>
                        </div>
                    </div>

                    <div>
                        <x-input-label for="login_password" value="Password" />
                        <x-text-input id="login_password" name="password" type="text" class="mt-1 block w-full"
                                      placeholder="At least 8 characters" required />
                        <x-input-error :messages="$errors->get('password')" class="mt-2" />
                        <p class="mt-1 text-xs text-brand-100/60">Shown in plain text so you can copy it — send it to them directly.</p>
                    </div>

                    <div class="flex items-center gap-3">
                        <x-primary-button>Create login</x-primary-button>
                        <button type="button" @click="open = false" class="text-sm text-brand-100/70 hover:text-white">Cancel</button>
                    </div>
                </form>
            @endif
        </x-card>
        @endcan

        {{-- ——— Script approval link ———
             The one-at-a-time script queue (Client\ScriptApprovalController,
             PublicScriptApprovalController) on a link instead of a login, for
             the same reason the brief and proposals have one: most clients
             never sign into the portal. Only shown once the studio has turned
             the section on for this client -- a link to a queue that is not
             part of their portal would be confusing on both sides of it. --}}
        @can('scripts.approve')
        @if ($client->portalSectionEnabled('scripts'))
        <x-card class="p-4 sm:p-6 border border-white/10">
            <h3 class="font-semibold text-white">Script approval link</h3>
            <p class="mt-1 text-sm text-brand-100/70">
                Lets {{ $client->name }} review a script sent to them and approve it or send it back with a
                note, one at a time, without signing in.
            </p>

            @if ($client->script_approval_token)
                <div x-data="{ copied: false }" class="mt-4 space-y-2">
                    <input type="text" readonly value="{{ $client->scriptApprovalPublicUrl() }}" x-ref="scriptLinkUrl"
                           class="w-full bg-white/5 border-white/15 text-white rounded-md min-h-[44px] text-xs font-mono"
                           @focus="$el.select()">
                    <div class="flex flex-wrap gap-2">
                        <x-btn type="button" size="sm"
                               @click="navigator.clipboard?.writeText($refs.scriptLinkUrl.value).then(() => { copied = true; setTimeout(() => copied = false, 2000) }).catch(() => $refs.scriptLinkUrl.select())">
                            <span x-show="!copied">Copy link</span>
                            <span x-show="copied" x-cloak>Copied</span>
                        </x-btn>
                        <x-btn :href="$client->scriptApprovalPublicUrl()" variant="secondary" size="sm" target="_blank" rel="noopener">Open</x-btn>
                    </div>
                </div>
                <p class="mt-3 text-xs text-brand-100/60">
                    Created {{ $client->script_approval_token_issued_at?->diffForHumans() }}.
                </p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('clients.scripts.link', $client) }}"
                          onsubmit="return confirm('Make a new link? The current one stops working immediately.');">
                        @csrf
                        <x-btn type="submit" variant="ghost" size="sm">New link</x-btn>
                    </form>
                    <form method="POST" action="{{ route('clients.scripts.link.revoke', $client) }}"
                          onsubmit="return confirm('Close this link? {{ $client->name }} will no longer be able to open it.');">
                        @csrf
                        @method('DELETE')
                        <x-btn type="submit" variant="ghost" size="sm" class="!text-red-300">Close link</x-btn>
                    </form>
                </div>
            @else
                <form method="POST" action="{{ route('clients.scripts.link', $client) }}" class="mt-4">
                    @csrf
                    <x-primary-button>Create link</x-primary-button>
                </form>
            @endif
        </x-card>
        @endif
        @endcan

        </div>

        <div x-show="tab === 'access'" x-cloak class="space-y-6">
        @can('clients.manage')
            @include('clients._team')
        @endcan
        </div>
    </div>
</x-app-layout>
