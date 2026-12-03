{{-- Writer desk / all scripts / approvals: one strip, so nobody hunts the sidebar. --}}
@php
    $tabs = array_filter([
        ['scripts.desk', 'My desk', request()->routeIs('scripts.desk*')],
        ['scripts.index', 'All scripts', request()->routeIs('scripts.index')],
        \App\Models\Script::isApprover(auth()->user()) ? ['scripts.approvals', 'Approvals', request()->routeIs('scripts.approvals')] : null,
    ]);
@endphp
<nav class="-mx-1 mb-5 flex gap-1 overflow-x-auto" aria-label="Writing">
    @foreach ($tabs as [$route, $label, $active])
        <a href="{{ route($route) }}" @class([
            'shrink-0 rounded-full px-4 py-2 text-sm font-semibold transition',
            'bg-white text-brand-900' => $active,
            'bg-white/5 text-brand-100/70 hover:bg-white/10 hover:text-white' => ! $active,
        ])>{{ $label }}</a>
    @endforeach
</nav>
