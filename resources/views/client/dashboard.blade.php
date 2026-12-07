@php
    use App\Models\Invoice;

    /*
     * The client's first screen. Five figures, each a link to the screen that
     * explains it. Money first, because that is what a client opens this for.
     *
     * Dark surface, matching the staff dashboard and the public site.
     */
    $money = fn ($value, $decimals = 0) => '₹'.number_format((float) $value, $decimals);
    $tile = 'text-[10px] font-semibold uppercase tracking-[0.16em] text-brand-100/70';
@endphp

<x-app-layout title="Overview" dark>
    <div class="space-y-6">

        <div class="animate-rise-in flex flex-wrap items-center gap-4">
            @if ($client->logoUrl())
                <img src="{{ $client->logoUrl() }}" alt="" class="h-12 w-auto rounded-lg bg-white/10 p-1.5">
            @endif
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-brand-300">Your account</p>
                <h1 class="mt-1.5 text-3xl sm:text-4xl font-extrabold tracking-tight">{{ $client->name }}</h1>
            </div>
        </div>

        {{-- The brief, while it is still owed. Above the money because it is the
             one thing on this page the client has to do rather than read, and
             amber because that is already this screen's "needs you" colour.
             Gone the moment it is submitted -- a permanent prompt is wallpaper. --}}
        @if ($showBrief && ! $brief?->isSubmitted())
            <a href="{{ route('client.brief') }}"
               class="block rounded-xl bg-gradient-to-br from-amber-400/20 to-white/5 ring-1 ring-amber-400/40 p-5 sm:p-6 hover:from-amber-400/30 transition-colors">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-lg sm:text-xl font-extrabold tracking-tight">Before we write for you</p>
                        <p class="mt-1.5 text-sm text-amber-100/80 leading-snug max-w-xl">
                            A few questions about your brand, so every script sounds like you. About ten minutes, once.
                        </p>
                    </div>
                    <x-icon name="chevron-right" class="w-5 h-5 shrink-0 mt-1 text-amber-100/70" />
                </div>
                <p class="mt-4 inline-flex items-center gap-1.5 text-xs font-semibold uppercase tracking-widest text-amber-100">
                    @if ($brief && $brief->requiredAnswered() > 0)
                        Continue — {{ $brief->requiredAnswered() }} of {{ $brief->requiredTotal() }} answered
                    @else
                        Start
                    @endif
                </p>
            </a>
        @endif

        {{-- Outstanding is the one number that asks for an action, so it is the
             only tile that carries the accent. Settled, it goes quiet.

             Each tile is a link into a section the studio sets per client, so
             each only appears when this client has that section -- a figure
             that 404s on the one screen built to be clicked through is worse
             than no figure. A client with none of the three skips the strip
             rather than being shown an empty row of it. --}}
        @if ($showInvoices || $showWork || $showShoots)
            <div class="grid grid-cols-2 lg:grid-cols-3 gap-3.5">
                @if ($showInvoices)
                    <a href="{{ route('client.invoices') }}" @class([
                        'block rounded-xl p-5 sm:p-6 ring-1 transition-colors col-span-2 lg:col-span-1',
                        'bg-gradient-to-br from-amber-400/20 to-white/5 ring-amber-400/40 hover:from-amber-400/30' => $outstanding > 0,
                        'bg-white/5 ring-white/10 hover:bg-white/[0.08]' => $outstanding <= 0,
                    ])>
                        <p class="text-3xl sm:text-4xl font-extrabold leading-none tabular-nums tracking-tight">{{ $money($outstanding) }}</p>
                        <p @class(['mt-2.5', $tile, 'text-amber-100' => $outstanding > 0])>Outstanding</p>
                        <p class="mt-1.5 text-xs {{ $outstanding > 0 ? 'text-amber-100/80' : 'text-brand-100/60' }}">
                            @if ($overdueCount > 0)
                                {{ $overdueCount }} overdue &middot; {{ $money($overdueAmount) }}
                            @elseif ($outstanding > 0)
                                Nothing overdue
                            @else
                                All settled — thank you
                            @endif
                        </p>
                    </a>
                @endif

                @if ($showWork)
                    <a href="{{ route('client.work') }}"
                       class="block rounded-xl bg-white/5 ring-1 ring-white/10 p-5 sm:p-6 hover:bg-white/[0.08] transition-colors">
                        <p class="text-3xl sm:text-4xl font-extrabold leading-none tabular-nums tracking-tight">{{ $publishedThisMonth }}</p>
                        <p class="mt-2.5 {{ $tile }}">Published this month</p>
                        <p class="mt-1.5 text-xs text-brand-100/60">{{ number_format($publishedTotal) }} in total</p>
                    </a>
                @endif

                @if ($showShoots)
                    <a href="{{ route('client.shoots') }}"
                       class="block rounded-xl bg-white/5 ring-1 ring-white/10 p-5 sm:p-6 hover:bg-white/[0.08] transition-colors">
                        @if ($nextShoot)
                            <p class="text-2xl sm:text-3xl font-extrabold leading-none tracking-tight">{{ $nextShoot->starts_at->format('d M') }}</p>
                            <p class="mt-2.5 {{ $tile }}">Next shoot</p>
                            <p class="mt-1.5 text-xs text-brand-100/60 truncate">{{ $nextShoot->title }}</p>
                        @else
                            <p class="text-2xl sm:text-3xl font-extrabold leading-none tracking-tight text-brand-100/40">—</p>
                            <p class="mt-2.5 {{ $tile }}">Next shoot</p>
                            <p class="mt-1.5 text-xs text-brand-100/60">Nothing scheduled</p>
                        @endif
                    </a>
                @endif
            </div>
        @endif

        {{-- Both halves of this row are the client's account, so both go with
             Invoices rather than one of them lingering on its own. --}}
        @if ($showInvoices)
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3.5">
                <div class="rounded-xl bg-white/5 ring-1 ring-white/10 p-5 sm:p-6">
                    <p class="{{ $tile }}">Invoices</p>
                    <p class="mt-3 text-2xl font-extrabold tabular-nums">{{ $invoiceCount }}</p>
                    <p class="mt-1.5 text-xs text-brand-100/60">Issued to you to date</p>
                    <a href="{{ route('client.invoices') }}"
                       class="mt-4 inline-flex items-center gap-1 text-xs font-semibold uppercase tracking-widest text-brand-300 hover:text-brand-200">
                        See all
                        <x-icon name="chevron-right" class="w-4 h-4" />
                    </a>
                </div>

                <div class="rounded-xl bg-white/5 ring-1 ring-white/10 p-5 sm:p-6">
                    <p class="{{ $tile }}">Last payment received</p>
                    @if ($lastPayment)
                        <p class="mt-3 text-2xl font-extrabold tabular-nums">{{ $money($lastPayment->amount, 2) }}</p>
                        <p class="mt-1.5 text-xs text-brand-100/60">
                            {{ $lastPayment->paid_on?->format('j M Y') }}
                            @if ($lastPayment->method) &middot; {{ $lastPayment->method }} @endif
                        </p>
                    @else
                        <p class="mt-3 text-2xl font-extrabold tabular-nums text-brand-100/40">—</p>
                        <p class="mt-1.5 text-xs text-brand-100/60">Nothing recorded yet</p>
                    @endif
                </div>
            </div>
        @endif

        {{-- Team / AMC: each only renders when there is something real to
             say -- see DashboardController's own doc block. Same two-tile
             grid as Invoices/Last payment above, so a client with both
             sees four peers, not two primary tiles and two afterthoughts. --}}
        @if ($teamMembers->isNotEmpty() || $saasProducts->isNotEmpty())
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3.5">
                @if ($teamMembers->isNotEmpty())
                    <div class="rounded-xl bg-white/5 ring-1 ring-white/10 p-5 sm:p-6">
                        <p class="{{ $tile }}">Your team</p>
                        <ul class="mt-3 space-y-2.5">
                            @foreach ($teamMembers as $member)
                                <li class="flex items-center justify-between gap-3">
                                    <span class="text-sm text-white truncate">{{ $member->name }}</span>
                                    @if ($member->pivot->role)
                                        <span class="text-xs text-brand-100/60 shrink-0">{{ $member->pivot->role }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($saasProducts->isNotEmpty())
                    <div class="rounded-xl bg-white/5 ring-1 ring-white/10 p-5 sm:p-6">
                        <p class="{{ $tile }}">{{ $saasProducts->count() > 1 ? 'Your products' : 'Your product' }}</p>
                        <ul class="mt-3 space-y-3">
                            @foreach ($saasProducts as $product)
                                <li>
                                    <div class="flex items-center justify-between gap-3">
                                        <span class="text-sm text-white truncate">{{ $product->name }}</span>
                                        <x-badge :status="$product->status()" />
                                    </div>
                                    <p class="mt-0.5 text-xs text-brand-100/60">
                                        @if ($product->amc_paid_until)
                                            {{ $product->status() === \App\Models\SaasProduct::STATUS_OVERDUE ? 'Renewal was due' : 'Renews' }}
                                            {{ $product->amc_paid_until->format('j M Y') }}
                                        @else
                                            No renewal date on file
                                        @endif
                                    </p>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        @endif

        {{-- Announcements: opted in per-notice by staff, so an empty list
             here is the common case, not a broken feature -- see
             Announcement::scopeVisibleToClients(). --}}
        @if ($announcements->isNotEmpty())
            <div class="space-y-2.5">
                <p class="{{ $tile }} px-1">From the studio</p>
                @foreach ($announcements as $announcement)
                    <div class="rounded-xl bg-white/5 ring-1 ring-white/10 p-4 sm:p-5">
                        <p class="text-sm font-semibold text-white">{{ $announcement->title }}</p>
                        <p class="mt-1 text-sm text-brand-100/70 whitespace-pre-line">{{ $announcement->body }}</p>
                        <p class="mt-2 text-[11px] text-brand-100/45">{{ $announcement->created_at->diffForHumans() }}</p>
                    </div>
                @endforeach
            </div>
        @endif

        {{-- Said here rather than left for a client to discover at 9pm. --}}
        <p class="text-xs text-brand-100/45">
            Something look wrong? Anything on this screen is a question for the studio — we will sort it out.
        </p>
    </div>
</x-app-layout>
