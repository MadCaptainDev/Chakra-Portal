@php
    $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
    $dot = ['green' => 'bg-emerald-400', 'amber' => 'bg-amber-400', 'red' => 'bg-red-400', 'none' => 'bg-white/20'];
@endphp
<x-app-layout title="Users">
    <x-slot name="header">
        <x-page-header title="Users" eyebrow="Team access"
                       :subtitle="$users->count().' '.Str::plural('account', $users->count()).' can sign in to the portal.'">
            <x-slot name="actions">
                <x-btn :href="route('users.create')" icon="plus">Add staff</x-btn>
            </x-slot>
        </x-page-header>
    </x-slot>

    {{-- Mobile: card list --}}
    <div class="md:hidden space-y-3">
        @foreach ($users as $user)
            <x-card padding="sm">
                <div class="flex items-start gap-3">
                    <x-avatar :name="$user->name" :src="$user->avatarUrl()" />

                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            <a href="{{ route('users.show', $user) }}" class="font-semibold text-white truncate hover:text-brand-200">{{ $user->name }}</a>
                            @if ($user->id === auth()->id())
                                <span class="text-[11px] font-medium text-brand-100/50">(you)</span>
                            @endif
                        </div>
                        <p class="text-sm text-brand-100/60 truncate">{{ $user->email }}</p>

                        <div class="mt-2">
                            <x-badge :status="$user->isAdmin() ? 'active' : 'pending'">
                                {{ $user->isAdmin() ? 'Admin' : 'Employee' }}
                            </x-badge>
                        </div>

                        @if ($r = $rows[$user->id] ?? null)
                            <div class="mt-2 flex items-center gap-3 text-sm font-semibold tabular-nums">
                                <span class="text-emerald-200">P {{ $fmt($r['month']['present']) }}</span>
                                <span class="text-red-200">A {{ $fmt($r['month']['absent']) }}</span>
                                <span class="text-violet-200">L {{ $fmt($r['month']['leave']) }}</span>
                                <span class="ml-auto flex items-center gap-1.5 text-white"><i class="h-2.5 w-2.5 rounded-full {{ $dot[$r['card']['light']] }}"></i>{{ $r['card']['max'] ? $r['card']['total'].'/'.$r['card']['max'] : '—' }}</span>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="flex items-center gap-2 mt-3 pt-3 border-t border-white/10">
                    <x-btn :href="route('users.edit', $user)" variant="secondary" size="sm" class="flex-1">Edit</x-btn>
                    @unless ($user->id === auth()->id())
                        <form method="POST" action="{{ route('users.destroy', $user) }}" class="flex-1"
                              onsubmit="return confirm('Remove this staff account?');">
                            @csrf
                            @method('DELETE')
                            <x-btn variant="secondary" size="sm" class="w-full !text-red-300 hover:!bg-red-400/10">Remove</x-btn>
                        </form>
                    @endunless
                </div>
            </x-card>
        @endforeach
    </div>

    {{-- Desktop: table --}}
    <x-card class="hidden md:block overflow-hidden">
        <table class="min-w-full">
            <thead>
                <tr class="border-b border-white/10 bg-brand-900/40">
                    <th class="px-6 py-3 text-left text-[11px] font-bold text-brand-100/60 uppercase tracking-wider">Name</th>
                    <th class="px-4 py-3 text-left text-[11px] font-bold text-brand-100/60 uppercase tracking-wider">Joined</th>
                    <th class="px-4 py-3 text-center text-[11px] font-bold text-brand-100/60 uppercase tracking-wider" title="{{ now()->format('F') }} so far">P · A · L <span class="normal-case font-medium">({{ now()->format('M') }})</span></th>
                    <th class="px-4 py-3 text-left text-[11px] font-bold text-brand-100/60 uppercase tracking-wider" title="Last month's score">Score <span class="normal-case font-medium">({{ \App\Support\Scorecard::lastMonth()->format('M') }})</span></th>
                    <th class="px-6 py-3 text-left text-[11px] font-bold text-brand-100/60 uppercase tracking-wider">Access</th>
                    <th class="px-6 py-3 text-right text-[11px] font-bold text-brand-100/60 uppercase tracking-wider">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-white/10">
                @foreach ($users as $user)
                    <tr class="hover:bg-white/[0.09] transition">
                        <td class="px-6 py-3.5">
                            <div class="flex items-center gap-3">
                                <x-avatar :name="$user->name" :src="$user->avatarUrl()" size="sm" />
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-white truncate">
                                        <a href="{{ route('users.show', $user) }}" class="hover:text-brand-200">{{ $user->name }}</a>
                                        @if ($user->id === auth()->id())
                                            <span class="text-xs font-normal text-brand-100/50">(you)</span>
                                        @endif
                                    </p>
                                    <p class="text-xs text-brand-100/60 truncate max-w-xs">{{ $user->employeeRecord?->role ?: $user->email }}</p>
                                </div>
                            </div>
                        </td>
                        @php $r = $rows[$user->id] ?? null; $joined = \App\Support\AttendanceBook::joinedOn($user); @endphp
                        <td class="px-4 py-3.5 text-sm text-brand-100/70 whitespace-nowrap">{{ $joined?->format('j M Y') ?? '—' }}</td>
                        <td class="px-4 py-3.5">
                            @if ($r)
                                <div class="flex justify-center gap-1.5 text-sm font-bold tabular-nums">
                                    <span class="min-w-[2.25rem] rounded-md bg-emerald-400/15 px-2 py-1 text-center text-emerald-200">{{ $fmt($r['month']['present']) }}</span>
                                    <span class="min-w-[2.25rem] rounded-md bg-red-400/15 px-2 py-1 text-center text-red-200">{{ $fmt($r['month']['absent']) }}</span>
                                    <span class="min-w-[2.25rem] rounded-md bg-violet-400/15 px-2 py-1 text-center text-violet-200">{{ $fmt($r['month']['leave']) }}</span>
                                </div>
                            @else
                                <p class="text-center text-sm text-brand-100/40">—</p>
                            @endif
                        </td>
                        <td class="px-4 py-3.5">
                            @if ($r)
                                <span class="flex items-center gap-2 text-sm font-bold tabular-nums text-white"><i class="h-3 w-3 rounded-full {{ $dot[$r['card']['light']] }}"></i>{{ $r['card']['max'] ? $r['card']['total'].'/'.$r['card']['max'] : '—' }}</span>
                            @else
                                <span class="text-sm text-brand-100/40">—</span>
                            @endif
                        </td>
                        <td class="px-6 py-3.5">
                            <x-badge :status="$user->isAdmin() ? 'active' : 'pending'">
                                {{ $user->isAdmin() ? 'Admin' : 'Employee' }}
                            </x-badge>
                        </td>
                        <td class="px-6 py-3.5">
                            <div class="flex items-center justify-end gap-3">
                                <a href="{{ route('users.show', $user) }}"
                                   class="text-sm font-semibold text-brand-300 hover:text-brand-200">Details</a>
                                <a href="{{ route('users.edit', $user) }}"
                                   class="text-sm font-semibold text-brand-300 hover:text-brand-200">Edit</a>
                                @unless ($user->id === auth()->id())
                                    <form method="POST" action="{{ route('users.destroy', $user) }}"
                                          onsubmit="return confirm('Remove this staff account?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-sm font-semibold text-red-300 hover:text-red-200">Remove</button>
                                    </form>
                                @endunless
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-card>
</x-app-layout>
