{{--
    Mandatory setup for a DM client (App\Support\ClientSetup): what is
    still missing first -- most urgent on top, with who owes it and by
    when -- then what is done, folded away. "Automatic" items turn done by
    themselves; Google Business Profile, Meta and YouTube need a link.
--}}
@php
    use App\Models\ClientSetupCheck;
    use App\Support\ClientSetup;
    use Illuminate\Support\Str;

    ClientSetup::sync($client); // a brief submitted, a login saved: their To-dos close here
    $setupRows = ClientSetup::for($client);
    $setupProgress = ClientSetup::progress($setupRows);
    $setupPct = $setupProgress['total'] ? (int) round($setupProgress['done'] / $setupProgress['total'] * 100) : 100;
    $canEdit = auth()->user()->can('clients.edit');
    $canManage = auth()->user()->can('clients.manage');
    $manager = $client->teamMembers()->wherePivot('is_account_manager', true)->first();
    $staff = $canManage ? \App\Models\User::query()->whereIn('role', [\App\Models\User::ROLE_ADMIN, \App\Models\User::ROLE_EMPLOYEE])->orderBy('name')->get(['id', 'name']) : collect();

    $late = fn ($t) => $t && $t->due_on && $t->due_on->lt(today());
    $when = fn ($d) => $d === null ? '' : ($d->isToday() ? 'today' : ($d->isTomorrow() ? 'tomorrow' : ($d->isYesterday() ? 'yesterday' : $d->format('D j M'))));
    $missing = $setupRows->where('status', ClientSetup::MISSING)
        ->sortBy(fn ($r) => [$late($r['todo']) ? 0 : ($r['unassigned'] ? 1 : 2), $r['todo']?->due_on?->timestamp ?? PHP_INT_MAX, $r['item']->sort_order]);
    $settled = $setupRows->where('status', '!=', ClientSetup::MISSING);
    $lateCount = $missing->filter(fn ($r) => $late($r['todo']))->count();

    $btn = 'inline-flex h-8 items-center rounded-lg px-2.5 text-xs font-semibold transition';
    $input = 'h-9 rounded-lg border-0 bg-[#0f2230] px-3 text-sm text-white ring-1 ring-white/10 placeholder:text-brand-100/35 focus:ring-brand-400';
@endphp

<section id="setup" data-quiet-region="client-setup" data-quiet-forms class="scroll-mt-24 rounded-2xl border bg-[#15303f] p-4 sm:p-5 {{ $lateCount ? 'border-red-400/30' : ($setupProgress['missing'] ? 'border-amber-400/25' : 'border-emerald-400/25') }}">
    {{-- Where it stands --}}
    <div class="flex flex-wrap items-center gap-4">
        <svg class="h-14 w-14 shrink-0 -rotate-90" viewBox="0 0 36 36" x-data="{ p: 0 }" x-init="requestAnimationFrame(() => p = {{ $setupPct }})" aria-hidden="true">
            <circle cx="18" cy="18" r="15" fill="none" stroke="rgba(255,255,255,.08)" stroke-width="4"/>
            <circle cx="18" cy="18" r="15" fill="none" stroke-width="4" stroke-linecap="round" pathLength="100"
                    stroke="{{ $setupProgress['missing'] ? '#fbbf24' : '#34d399' }}" :stroke-dasharray="`${p} 100`" style="transition: stroke-dasharray 1s cubic-bezier(.2,.8,.2,1)"/>
        </svg>
        <div class="mr-auto min-w-0">
            <h3 class="text-[16px] font-semibold text-white">Mandatory setup</h3>
            <p class="text-[13px] {{ $lateCount ? 'text-red-300' : 'text-brand-100/60' }}">
                @if (! $setupProgress['missing'])
                    All {{ $setupProgress['total'] }} done.
                @else
                    {{ $setupProgress['done'] }} of {{ $setupProgress['total'] }} done · {{ $setupProgress['missing'] }} to go{{ $lateCount ? ' · '.$lateCount.' late' : '' }}
                @endif
            </p>
        </div>
        <a href="{{ route('client-setup.index') }}" class="text-[13px] font-semibold text-brand-300 hover:text-white">All clients →</a>
    </div>

    @if ($errors->has('link'))
        <p class="mt-3 rounded-lg bg-red-500/10 px-3 py-2 text-xs text-red-200 ring-1 ring-red-400/25">{{ $errors->first('link') }}</p>
    @endif

    {{-- Who it goes to --}}
    <div class="mt-4 rounded-xl bg-white/[0.03] px-3 py-2.5" x-data="{ pick: {{ $manager ? 'false' : 'true' }} }">
        <div class="flex items-center gap-2 text-[13px]">
            @if ($manager)
                <span class="text-brand-100/50">Account manager</span>
                <span class="font-semibold text-white">{{ $manager->name }}</span>
                <span class="text-brand-100/40">— gets every item without its own owner</span>
            @else
                <span class="font-semibold text-red-200">No account manager</span>
                <span class="text-red-100/60">— items without their own owner have nobody on them</span>
            @endif
            @if ($canManage && $manager)
                <button type="button" @click="pick = !pick" class="ml-auto shrink-0 text-xs font-semibold text-brand-100/50 hover:text-white" x-text="pick ? 'Close' : 'Change'"></button>
            @endif
        </div>
        @if ($canManage)
            <form x-show="pick" x-transition method="POST" action="{{ route('client-setup.manager', $client) }}" class="mt-2 flex gap-2">
                @csrf
                <select name="user_id" required class="{{ $input }} min-w-0 flex-1">
                    <option value="">{{ $manager ? 'Change to…' : 'Choose who runs this client…' }}</option>
                    @foreach ($staff as $u)<option value="{{ $u->id }}" @selected($manager?->id === $u->id)>{{ $u->name }}</option>@endforeach
                </select>
                <button class="{{ $btn }} h-9 bg-brand-400 px-3.5 text-brand-900 hover:bg-brand-300">{{ $manager ? 'Save' : 'Assign' }}</button>
            </form>
        @endif
    </div>

    @if ($missing->isNotEmpty())
        <p class="mt-5 text-[11px] font-semibold uppercase tracking-wider text-brand-100/45">Still to do</p>
        <ul class="mt-1 divide-y divide-white/[0.05]">
            @foreach ($missing as $r)
                @include('clients._setup-row', compact('r', 'client', 'canEdit', 'late', 'when', 'btn', 'input'))
            @endforeach
        </ul>
    @endif

    @if ($settled->isNotEmpty())
        <div class="mt-4 border-t border-white/[0.05] pt-3" x-data="{ open: {{ $missing->isEmpty() ? 'true' : 'false' }} }">
            <button type="button" @click="open = !open" class="flex w-full items-center gap-2 text-left text-[13px] font-semibold text-emerald-200/90 hover:text-emerald-100">
                <span class="flex h-5 w-5 items-center justify-center rounded-full bg-emerald-400 text-[10px] font-bold text-brand-900">✓</span>
                {{ $settled->where('status', ClientSetupCheck::DONE)->count() }} done{{ $settled->where('status', ClientSetupCheck::NOT_NEEDED)->count() ? ', '.$settled->where('status', ClientSetupCheck::NOT_NEEDED)->count().' not needed' : '' }}
                <span class="ml-auto text-brand-100/40 transition-transform duration-300" :class="open ? 'rotate-180' : ''">▾</span>
            </button>
            <div class="grid transition-[grid-template-rows] duration-300 ease-out" :class="open ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'">
                <ul class="min-h-0 divide-y divide-white/[0.05] overflow-hidden">
                    @foreach ($settled as $r)
                        @include('clients._setup-row', compact('r', 'client', 'canEdit', 'late', 'when', 'btn', 'input'))
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    @if ($canEdit)
        <form method="POST" action="{{ route('client-setup.dm', $client) }}" class="mt-4 text-right"
              onsubmit="return confirm('Take {{ addslashes($client->name) }} off the DM list? Its open setup To-dos close.')">@csrf
            <button class="text-[12px] text-brand-100/40 hover:text-red-300">Not a DM client?</button>
        </form>
    @endif
</section>
