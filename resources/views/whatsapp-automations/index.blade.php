@php
    /*
     * Every WhatsApp message the portal sends by itself, one card each:
     * switch, who it reaches, its words with a live preview, and a test to
     * your own phone. Below, the log of what each one actually did -- new
     * contacts first, because those are the ones somebody has to answer.
     */
    $outcomeTone = [
        'sent' => 'bg-emerald-400/15 text-emerald-200',
        'replied' => 'bg-sky-400/15 text-sky-200',
        'partial' => 'bg-amber-400/15 text-amber-200',
        'failed' => 'bg-red-400/15 text-red-200',
        'skipped' => 'bg-white/10 text-brand-100/70',
        'test' => 'bg-purple-400/15 text-purple-200',
    ];
@endphp

<x-settings-layout title="WhatsApp alerts">
    <x-slot name="header">
        <x-page-header title="WhatsApp alerts & auto-replies" eyebrow="WhatsApp"
                       subtitle="What the portal sends on its own, to whom, and in what words. Sent from +91 78455 54933." />
    </x-slot>

    <div class="space-y-6">
        <x-card padding="md">
            <div class="flex flex-wrap gap-x-8 gap-y-3 text-sm text-brand-100/80">
                <p><span class="font-semibold text-white">The 24-hour rule.</span> Your words below go out as written only to someone who messaged us in the last 24 hours. Anyone else gets the card's approved template — Meta's fixed wording — or nothing if Meta has not approved it yet.</p>
                <p>
                    Your phone: <span class="text-white font-medium">{{ $me->phone ?: 'not set — tests need it' }}</span>
                    @if ($me->phone)
                        · window {!! $myWindowOpen ? '<span class="text-emerald-300">open</span> (tests arrive as messages)' : '<span class="text-amber-300">closed</span> (tests arrive as the template — message the number to open it)' !!}
                    @endif
                </p>
            </div>
        </x-card>

        @foreach ($automations as $automation)
            @php
                $def = $automation->definition();
                $tplStatus = $def['template'] && $templates !== null ? ($templates[$def['template']] ?? 'NOT SUBMITTED') : null;
                $selectedUsers = $automation->userIds();
            @endphp
            <x-card padding="md" id="{{ $automation->key }}">
                <form method="POST" action="{{ route('whatsapp-automations.update', $automation->key) }}"
                      x-data="{
                          on: @js((bool) $automation->enabled),
                          message: @js($automation->messageText()),
                          options: @js($automation->buttonLabels()),
                          reply: @js((string) $automation->reply),
                          replyOn: @js((bool) $automation->reply_enabled),
                          sample: @js($def['sample']),
                          fill(t) { return (t || '').replace(/\{(\w+)\}/g, (m, k) => this.sample[k] ?? m) },
                      }">
                    @csrf
                    @method('PUT')

                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div class="min-w-0 max-w-2xl">
                            <h3 class="text-base font-semibold text-white">{{ $def['label'] }}</h3>
                            <p class="mt-1 text-sm text-brand-100/70">{{ $def['description'] }}</p>
                            @if ($def['template'])
                                <p class="mt-2 text-xs text-brand-100/60">
                                    Outside the 24h window: template <code class="text-brand-100">{{ $def['template'] }}</code>
                                    @if ($tplStatus === 'APPROVED')
                                        <span class="ml-1 rounded px-1.5 py-0.5 bg-emerald-400/15 text-emerald-200">approved</span>
                                    @elseif ($tplStatus)
                                        <span class="ml-1 rounded px-1.5 py-0.5 bg-amber-400/15 text-amber-200">{{ strtolower($tplStatus) }} — only people inside the window will get it</span>
                                    @endif
                                </p>
                            @endif
                        </div>
                        <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                            <input type="hidden" name="enabled" value="0">
                            <input type="checkbox" name="enabled" value="1" x-model="on" class="peer sr-only">
                            <span class="relative h-6 w-11 rounded-full bg-white/15 transition peer-checked:bg-emerald-500
                                         after:absolute after:top-0.5 after:left-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
                            <span class="text-sm font-semibold" :class="on ? 'text-emerald-300' : 'text-brand-100/60'" x-text="on ? 'On' : 'Off'"></span>
                        </label>
                    </div>

                    <div class="mt-5 grid gap-6 lg:grid-cols-2" :class="on ? '' : 'opacity-60'">
                        <div class="space-y-5">
                            <div>
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-brand-100/60 mb-2">{{ $def['recipients_label'] }}</p>
                                @if ($def['kinds'] === [])
                                    <p class="text-sm text-brand-100/70">Fixed — {{ strtolower($def['recipients_label']) }}.</p>
                                @else
                                    <div class="flex flex-wrap gap-2">
                                        @foreach ($def['kinds'] as $kind)
                                            @continue($kind === 'users')
                                            <label class="inline-flex items-center gap-2 rounded-lg bg-white/5 px-3 py-2 text-sm text-white ring-1 ring-white/10 cursor-pointer">
                                                <input type="hidden" name="recipients[{{ $kind }}]" value="0">
                                                <input type="checkbox" name="recipients[{{ $kind }}]" value="1" @checked($automation->wants($kind)) class="rounded border-white/30 bg-transparent text-brand-400">
                                                {{ \App\Models\WhatsappAutomation::RECIPIENT_KINDS[$kind] }}
                                            </label>
                                        @endforeach
                                    </div>
                                    @if (in_array('users', $def['kinds'], true))
                                        <details class="mt-3" @if ($selectedUsers) open @endif>
                                            <summary class="cursor-pointer text-sm text-brand-200 hover:text-white">
                                                Specific people ({{ count($selectedUsers) }} chosen)
                                            </summary>
                                            <div class="mt-2 max-h-48 overflow-y-auto rounded-lg ring-1 ring-white/10 divide-y divide-white/5">
                                                @foreach ($people as $person)
                                                    <label class="flex items-center justify-between gap-3 px-3 py-2 text-sm cursor-pointer hover:bg-white/5">
                                                        <span class="flex items-center gap-2 text-white">
                                                            <input type="checkbox" name="recipients[users][]" value="{{ $person->id }}" @checked(in_array($person->id, $selectedUsers, true)) class="rounded border-white/30 bg-transparent text-brand-400">
                                                            {{ $person->name }}
                                                        </span>
                                                        <span class="text-xs {{ $person->phone ? 'text-brand-100/50' : 'text-amber-300' }}">{{ $person->phone ?: 'no phone — bell only' }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        </details>
                                    @endif
                                @endif
                            </div>

                            @if ($def['editable'])
                                <div>
                                    <label class="text-[11px] font-semibold uppercase tracking-wider text-brand-100/60" for="msg-{{ $automation->key }}">Message</label>
                                    <textarea id="msg-{{ $automation->key }}" name="message" rows="5" x-model="message" maxlength="1000"
                                              class="mt-2 w-full rounded-lg border-white/15 bg-white/5 text-sm text-white focus:border-brand-400 focus:ring-brand-400"></textarea>
                                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                                        @foreach ($def['placeholders'] as $token => $meaning)
                                            <button type="button" title="{{ $meaning }}" @click="message += '{{ '{'.$token.'}' }}'"
                                                    class="rounded bg-white/10 px-2 py-0.5 text-xs text-brand-100 hover:bg-white/20">{{ '{'.$token.'}' }}</button>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            @if (array_key_exists('options', $def))
                                <div>
                                    <p class="text-[11px] font-semibold uppercase tracking-wider text-brand-100/60 mb-2">Reply buttons (up to 3, 20 characters)</p>
                                    <div class="grid grid-cols-3 gap-2">
                                        @for ($i = 0; $i < 3; $i++)
                                            <input type="text" name="options[]" maxlength="20" x-model="options[{{ $i }}]"
                                                   class="rounded-lg border-white/15 bg-white/5 text-sm text-white focus:border-brand-400 focus:ring-brand-400">
                                        @endfor
                                    </div>
                                    <p class="mt-1 text-xs text-brand-100/50">The template's buttons are fixed at Confirm / Reschedule / Call me.</p>
                                </div>
                            @endif

                            @if (array_key_exists('reply', $def))
                                <div>
                                    <label class="inline-flex items-center gap-2 text-sm text-white cursor-pointer">
                                        <input type="hidden" name="reply_enabled" value="0">
                                        <input type="checkbox" name="reply_enabled" value="1" x-model="replyOn" class="rounded border-white/30 bg-transparent text-brand-400">
                                        {{ $def['reply_label'] }}
                                    </label>
                                    <textarea name="reply" rows="3" x-model="reply" maxlength="1000" x-show="replyOn"
                                              class="mt-2 w-full rounded-lg border-white/15 bg-white/5 text-sm text-white focus:border-brand-400 focus:ring-brand-400"></textarea>
                                </div>
                            @endif
                        </div>

                        <div>
                            @if ($def['editable'])
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-brand-100/60 mb-2">Preview (sample values)</p>
                                <div class="rounded-2xl bg-[#0b141a] p-4">
                                    <div class="max-w-sm rounded-lg rounded-tl-none bg-[#202c33] px-3 py-2 text-sm text-[#e9edef] whitespace-pre-line" x-text="fill(message)"></div>
                                    <template x-if="options.filter(o => o && o.trim()).length">
                                        <div class="mt-1 max-w-sm space-y-1">
                                            <template x-for="o in options.filter(o => o && o.trim())" :key="o">
                                                <div class="rounded-lg bg-[#202c33] py-1.5 text-center text-sm text-[#53bdeb]" x-text="o"></div>
                                            </template>
                                        </div>
                                    </template>
                                    <template x-if="replyOn && reply">
                                        <div class="mt-3 ml-auto max-w-sm rounded-lg rounded-tr-none bg-[#005c4b] px-3 py-2 text-sm text-[#e9edef] whitespace-pre-line" x-text="fill(reply)"></div>
                                    </template>
                                </div>
                            @else
                                <p class="text-sm text-brand-100/70">Wording is the approved template <code>{{ $def['template'] }}</code>. Only the switch applies here.</p>
                            @endif
                            @if ($automation->updated_at)
                                <p class="mt-3 text-xs text-brand-100/50">Last changed {{ $automation->updated_at->diffForHumans() }}{{ $automation->updatedBy ? ' by '.$automation->updatedBy->name : '' }}.</p>
                            @endif
                        </div>
                    </div>

                    <div class="mt-5 flex flex-wrap gap-2 border-t border-white/10 pt-4">
                        <x-btn size="sm">Save</x-btn>
                        @if ($def['editable'])
                            <x-btn size="sm" variant="secondary" formaction="{{ route('whatsapp-automations.test', $automation->key) }}"
                                   onclick="this.form.querySelector('input[name=_method]').disabled = true">Send test to me</x-btn>
                        @endif
                    </div>
                </form>
            </x-card>
        @endforeach

        <x-card padding="md" id="log">
            <x-section-heading title="What the automations did"
                               :subtitle="$newContacts.' new '.Str::plural('contact', $newContacts).' in the last 7 days. Every send, reply and failure, newest first.'" />

            <div class="mt-3 flex flex-wrap gap-1.5">
                @foreach (['all' => 'All'] + collect(\App\Models\WhatsappAutomation::DEFINITIONS)->map(fn ($d) => $d['label'])->all() as $value => $label)
                    <a href="{{ route('whatsapp-automations.index', ['log' => $value]) }}#log"
                       class="rounded-full px-3 py-1 text-xs font-semibold {{ $filter === $value ? 'bg-brand-400 text-brand-900' : 'bg-white/10 text-brand-100 hover:bg-white/20' }}">{{ $label }}</a>
                @endforeach
            </div>

            @if ($logs->isEmpty())
                <x-empty-state message="Nothing yet." />
            @else
                <div class="mt-4 overflow-x-auto -mx-4 sm:-mx-6">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-left text-[11px] font-semibold uppercase tracking-wider text-brand-100/60 border-b border-white/10">
                                <th class="px-4 sm:px-6 py-2">When</th>
                                <th class="px-3 py-2">Automation</th>
                                <th class="px-3 py-2">Who</th>
                                <th class="px-3 py-2">They said</th>
                                <th class="px-4 sm:px-6 py-2">What happened</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/10 align-top">
                            @foreach ($logs as $log)
                                <tr>
                                    <td class="px-4 sm:px-6 py-2.5 whitespace-nowrap text-brand-100/70" title="{{ $log->created_at }}">{{ $log->created_at->format('j M, g:i A') }}</td>
                                    <td class="px-3 py-2.5">
                                        <span class="rounded px-1.5 py-0.5 text-xs {{ $outcomeTone[$log->outcome] ?? 'bg-white/10' }}">{{ $log->outcome }}</span>
                                        <span class="block mt-1 text-brand-100/80">{{ $log->label() }}</span>
                                        @if ($log->shoot)
                                            <a href="{{ route('shoots.show', $log->shoot) }}" class="text-xs text-brand-200 hover:text-white">{{ $log->shoot->title }}</a>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2.5 text-white">
                                        {{ $log->contact_name ?: '—' }}
                                        @if ($log->wa_id)<span class="block text-xs text-brand-100/50">+{{ $log->wa_id }}</span>@endif
                                    </td>
                                    <td class="px-3 py-2.5 text-brand-100/80 max-w-xs">{{ $log->inbound ?: '—' }}</td>
                                    <td class="px-4 sm:px-6 py-2.5">
                                        <ul class="space-y-0.5 text-brand-100/80">
                                            @foreach ($log->actions ?? [] as $line)
                                                <li @class(['text-red-300' => str_contains($line, 'failed') || str_contains($line, 'could not')])>{{ $line }}</li>
                                            @endforeach
                                        </ul>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-4">{{ $logs->fragment('log')->links() }}</div>
            @endif
        </x-card>
    </div>
</x-settings-layout>
