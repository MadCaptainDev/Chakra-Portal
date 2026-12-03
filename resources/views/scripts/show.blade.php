@php
    /*
    | The read-only script.
    |
    | A real route rather than a client-side toggle, for three reasons: it is
    | what a view-only user gets, it is shareable with a director who is not
    | going to edit anything, and it prints.
    */
    $meta = array_filter([
        'Client' => $script->clientLabel(),
        'Campaign' => $script->campaign,
        'Type' => $script->scriptTypeTerm?->name,
        'Platform' => $script->platformTerm?->name,
        'Language' => $script->languageTerm?->name,
        'Style' => $script->contentStyleTerm?->name,
        'Purpose' => $script->contentPurposeTerm?->name,
        'Target' => $script->durationLabel(),
        'Writer' => $script->writer?->name,
        'Editor' => $script->editor?->name,
        'Deadline' => $script->due_on?->format('d M Y'),
    ]);
@endphp

<x-app-layout :title="$script->title">
    <x-slot name="header">
        <x-page-header :title="$script->title" :eyebrow="'Script #'.$script->id" :subtitle="$script->clientLabel() ?: 'No client set'">
            <x-slot name="actions">
                @can('scripts.approve')
                    @if ($script->canSendToClient() && $script->client?->portalSectionEnabled('scripts'))
                        <form method="POST" action="{{ route('scripts.send-to-client', $script) }}">
                            @csrf
                            <x-btn type="submit" icon="mail">Send to client</x-btn>
                        </form>
                    @endif
                @endcan
                @can('scripts.edit')
                    <x-btn :href="route('scripts.edit', $script)" icon="pencil">Edit</x-btn>
                @endcan
                <x-btn :href="route('scripts.index')" variant="secondary">All scripts</x-btn>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="max-w-3xl mx-auto space-y-5">
        @include('scripts._notion-reel')

        {{-- Hook ideas: five stronger opening lines from Gemini. --}}
        <x-card class="p-4 print:hidden"
                x-data="hookIdeas(@js(route('scripts.hooks', $script)), @js(route('scripts.hooks.use', $script)), @js(\App\Http\Controllers\ScriptHookController::last($script)), @js(auth()->user()->can('scripts.edit')))"
                @hook-added.window="setTimeout(() => location.reload(), 900)">
            <details :open="hooks.length > 0">
                <summary class="flex cursor-pointer list-none items-center gap-2">
                    <x-icon name="sparkles" class="h-4 w-4 text-amber-300" />
                    <span class="text-sm font-semibold text-white">Hook ideas</span>
                    <span class="text-xs text-brand-100/50">Five stronger opening lines, ready to shoot</span>
                </summary>
                <div class="mt-3">@include('scripts._hooks')</div>
            </details>
        </x-card>

        {{-- The live link for the shoot: one script, read and edited on any
             phone with no login (LiveScriptController). --}}
        @can('scripts.edit')
            <x-card class="p-4 print:hidden" x-data="{ copied: false }">
                <div class="flex flex-wrap items-center gap-3">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-white">Live link for the shoot</p>
                        <p class="text-xs text-brand-100/50">
                            @if ($script->share_token)
                                Anyone with this link can read and edit this script, no login. Changes show on every phone within seconds.
                            @else
                                Share just this script with the talent, director or client on set. They can read and fix lines live.
                            @endif
                        </p>
                    </div>
                    @if ($script->share_token)
                        @php($liveUrl = route('scripts.live', $script->share_token))
                        <x-btn type="button" size="sm" icon="globe"
                               @click="navigator.clipboard.writeText('{{ $liveUrl }}'); copied = true; setTimeout(() => copied = false, 2000)">
                            <span x-text="copied ? 'Copied' : 'Copy link'"></span>
                        </x-btn>
                        <x-btn :href="$liveUrl" target="_blank" size="sm" variant="secondary">Open</x-btn>
                        <form method="POST" action="{{ route('scripts.live-link.revoke', $script) }}" onsubmit="return confirm('Turn off the live link? Anyone holding it loses access.')">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-xs text-red-300 hover:text-red-200">Turn off</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('scripts.live-link', $script) }}">
                            @csrf
                            <x-btn type="submit" size="sm" icon="globe">Make live link</x-btn>
                        </form>
                    @endif
                </div>
                @if ($script->share_token)
                    <p class="mt-2 truncate rounded-md bg-white/5 px-2.5 py-1.5 font-mono text-xs text-brand-100/70">{{ $liveUrl }}</p>
                @endif
            </x-card>
        @endcan


        <div class="flex flex-wrap items-center gap-2 print:hidden">
            <x-badge :status="$script->status" />
            @if ($script->due_on)
                <span class="text-xs font-semibold {{ $script->isOverdue() ? 'text-red-300' : 'text-brand-100/60' }}">
                    {{ $script->isOverdue() ? 'Overdue' : 'Due' }} {{ $script->due_on->format('d M') }}
                </span>
            @endif
        </div>

        @if ($meta)
            <x-card class="p-4 sm:p-5 print:shadow-none">
                <dl class="grid grid-cols-2 sm:grid-cols-3 gap-4 text-sm">
                    @foreach ($meta as $label => $value)
                        <div>
                            <dt class="text-[10px] font-semibold uppercase tracking-[0.14em] text-brand-100/50">{{ $label }}</dt>
                            <dd class="mt-0.5 text-white">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
            </x-card>
        @endif

        {{-- print:hidden: this goes on set, and the brief is not part of the
             script anybody reads from a stand. --}}
        <div class="print:hidden">
            @include('scripts._brief-drawer')
        </div>

        @if ($script->sections->isEmpty())
            <x-empty-state message="Nothing written yet.">
                @can('scripts.edit')
                    <x-btn :href="route('scripts.edit', $script)" size="sm">Start writing</x-btn>
                @endcan
            </x-empty-state>
        @else
            <x-card class="p-6 sm:p-8 print:shadow-none print:ring-0">
                <div class="space-y-7">
                    @foreach ($script->sections as $section)
                        <section>
                            <h2 class="text-xs font-semibold uppercase tracking-[0.16em] text-brand-300">{{ $section->heading }}</h2>
                            <div class="mt-2 h-px bg-white/10"></div>

                            <div class="script-read mt-3 text-[15px] leading-relaxed text-white">
                                @if ($section->isEmpty())
                                    <p class="text-brand-100/50 italic">Nothing written in this section yet.</p>
                                @else
                                    {{-- Unescaped by necessity: this is the rich text the
                                         writer composed. It is safe because every write
                                         goes through App\Support\Html's allowlist -- see
                                         ScriptSection::setBodyAttribute and the section
                                         update endpoint. Nothing else on this page is
                                         rendered raw. --}}
                                    {!! $section->body !!}
                                @endif
                            </div>
                        </section>
                    @endforeach
                </div>
            </x-card>
        @endif

        <p class="text-xs text-brand-100/50 print:hidden">
            @if ($script->lastEditorName())
                Last edited by {{ $script->lastEditorName() }} {{ $script->last_edited_at?->diffForHumans() }}.
            @endif
            Created {{ $script->created_at->format('d M Y') }}@if ($script->createdBy) by {{ $script->createdBy->name }}@endif.
        </p>

        {{-- "Check from each other" -- a flat review thread, not part of the
             printed script itself. --}}
        <div id="comments" class="print:hidden">
            <x-card class="p-4 sm:p-5">
                <x-section-label dark>Comments</x-section-label>

                <div class="mt-3 space-y-3">
                    @forelse ($script->comments as $comment)
                        <div class="flex gap-2.5">
                            <div class="w-7 h-7 shrink-0 rounded-full bg-brand-400/20 text-brand-200 text-xs font-semibold flex items-center justify-center">
                                {{ Str::of($comment->user?->name ?? '?')->substr(0, 1) }}
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs text-brand-100/50">
                                    <span class="text-white font-semibold">{{ $comment->user?->name ?? 'Someone' }}</span>
                                    · {{ $comment->created_at->diffForHumans() }}
                                </p>
                                <p class="text-sm text-brand-100/90 whitespace-pre-wrap">{{ $comment->body }}</p>
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-brand-100/50">No comments yet.</p>
                    @endforelse
                </div>

                @can('scripts.comment')
                    <form method="POST" action="{{ route('scripts.comments.store', $script) }}" class="mt-4 pt-4 border-t border-white/10">
                        @csrf
                        <textarea name="body" rows="2" required maxlength="2000" placeholder="Leave a note for whoever's writing or editing this…"
                                  class="w-full rounded-md border-white/15 bg-white/5 text-sm text-white placeholder:text-brand-100/40"></textarea>
                        <x-input-error :messages="$errors->get('body')" class="mt-2" />
                        <x-btn type="submit" size="sm" class="mt-2">Comment</x-btn>
                    </form>
                @endcan
            </x-card>
        </div>
    </div>

    @push('styles')
    <style>
        .script-read ul { list-style: disc; padding-left: 1.4rem; margin: .4rem 0; }
        .script-read ol { list-style: decimal; padding-left: 1.4rem; margin: .4rem 0; }
        .script-read p { margin: 0 0 .6rem; }
        .script-read a { color: #8ACCE0; text-decoration: underline; }
        @media print {
            .script-read { font-size: 12pt; }
        }
    </style>
    @endpush
</x-app-layout>
