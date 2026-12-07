@csrf

<div class="mb-4">
    <x-input-label for="name" value="Name" />
    <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" value="{{ old('name', $client->name ?? '') }}" required autofocus />
    <x-input-error :messages="$errors->get('name')" class="mt-2" />
</div>

{{-- Logo. Shown on the public case study to credit the brand with its own
     mark. Kept optional -- a client without one simply reads as text. --}}
<div class="mb-4" x-data="{ preview: null }">
    <x-input-label :value="isset($client) && $client->logo_path ? 'Replace logo' : 'Logo'" for="logo" />

    <div class="mt-1 flex items-center gap-4">
        <div class="w-24 h-24 shrink-0 rounded-md border border-white/10 bg-brand-900/40 overflow-hidden flex items-center justify-center">
            <template x-if="preview">
                <img :src="preview" alt="" class="w-full h-full object-contain">
            </template>

            <template x-if="! preview">
                <div class="w-full h-full flex items-center justify-center">
                    @if (isset($client) && $client->logoUrl())
                        <img src="{{ $client->logoUrl() }}" alt="{{ $client->name }} logo" class="w-full h-full object-contain">
                    @else
                        <span class="text-[10px] text-brand-100/50">No logo</span>
                    @endif
                </div>
            </template>
        </div>

        <div class="min-w-0 flex-1">
            <input id="logo" name="logo" type="file" accept="image/*"
                   @change="preview = $event.target.files.length ? URL.createObjectURL($event.target.files[0]) : null"
                   class="block w-full text-sm text-brand-100/70 file:mr-3 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-xs file:font-semibold file:uppercase file:tracking-widest file:bg-brand-400 file:text-brand-900 hover:file:bg-brand-500">
            <p class="mt-1 text-xs text-brand-100/60">PNG on a transparent background works best. Max 2&nbsp;MB.</p>
            <x-input-error :messages="$errors->get('logo')" class="mt-2" />

            @if (isset($client) && $client->logo_path)
                <label class="mt-2 inline-flex items-center gap-2 text-sm text-brand-100/70">
                    <input type="checkbox" name="remove_logo" value="1" class="rounded bg-white/10 border-white/25 text-brand-400 focus:ring-brand-400">
                    Remove logo
                </label>
            @endif
        </div>
    </div>
</div>

{{-- The sector. Also answered by the client on their brand brief, which writes
     back here -- so this field is how the studio sees and corrects it. --}}
<div class="mb-4">
    <x-input-label for="industry_id" value="Industry" />
    <x-select id="industry_id" name="industry_id" class="mt-1">
        <option value="">—</option>
        @foreach ($industries as $industry)
            <option value="{{ $industry->id }}" @selected((string) old('industry_id', $client->industry_id ?? '') === (string) $industry->id)>
                {{ $industry->name }}
            </option>
        @endforeach
    </x-select>
    {{-- Master Data is admin-only, so the link is too. Somebody with the
         Clients module and nothing else would get a 403 from it. --}}
    @if (auth()->user()?->isAdmin())
        <p class="mt-1 text-xs text-brand-100/60">Managed on <a href="{{ route('taxonomy.index', ['type' => 'industry']) }}" class="text-brand-500 hover:text-brand-300">Master Data</a>.</p>
    @endif
    <x-input-error :messages="$errors->get('industry_id')" class="mt-2" />
</div>

<div class="mb-4">
    <x-input-label for="address" value="Address" />
    <x-text-input id="address" name="address" type="text" class="mt-1 block w-full" value="{{ old('address', $client->address ?? '') }}" />
    <x-input-error :messages="$errors->get('address')" class="mt-2" />
</div>

<div class="mb-4">
    <x-input-label for="email" value="Email" />
    <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" value="{{ old('email', $client->email ?? '') }}" />
    <x-input-error :messages="$errors->get('email')" class="mt-2" />
</div>

<div class="mb-4">
    <x-input-label for="phone" value="Phone" />
    <x-text-input id="phone" name="phone" type="text" class="mt-1 block w-full" value="{{ old('phone', $client->phone ?? '') }}" />
    <x-input-error :messages="$errors->get('phone')" class="mt-2" />
</div>

{{-- Regular: full social media management -- targets, Forecast, monthly
     reports all apply. Occasion: a bounded job (shoot-only, edit-only, a
     one-off event) -- the studio hands the video back, the client posts it
     themselves, and none of the above applies. See App\Models\Client. --}}
<div class="mb-4" x-data="{ occasion: {{ old('client_type', $client->client_type ?? \App\Models\Client::CLIENT_TYPE_REGULAR) === \App\Models\Client::CLIENT_TYPE_OCCASION ? 'true' : 'false' }} }">
    <x-input-label for="client_type" value="Client type" />
    <x-select id="client_type" name="client_type" class="mt-1" @change="occasion = ($event.target.value === '{{ \App\Models\Client::CLIENT_TYPE_OCCASION }}')">
        @foreach (\App\Models\Client::CLIENT_TYPES as $value => $label)
            <option value="{{ $value }}" @selected(old('client_type', $client->client_type ?? \App\Models\Client::CLIENT_TYPE_REGULAR) === $value)>{{ $label }}</option>
        @endforeach
    </x-select>
    <p class="mt-1 text-xs text-brand-100/60">
        Occasion clients are left out of targets, Forecast and monthly Instagram reports -- none of that applies to a bounded job.
    </p>
    <x-input-error :messages="$errors->get('client_type')" class="mt-2" />

    <div x-show="occasion" x-cloak class="mt-3">
        <x-input-label for="service_note" value="Scope (optional)" />
        <x-text-input id="service_note" name="service_note" type="text" class="mt-1 block w-full"
                      value="{{ old('service_note', $client->service_note ?? '') }}"
                      placeholder="e.g. Editing only, Wedding — one-time, Shooting only" />
        <x-input-error :messages="$errors->get('service_note')" class="mt-2" />
    </div>
</div>

{{-- Card offload: where Chakra Planner copies this client's footage off a
     camera card. See App\Support\FootageFolder. --}}
<fieldset class="mb-6 rounded-xl border border-white/10 p-4">
    <legend class="px-1 text-sm font-semibold text-white">Footage folders</legend>
    <p class="mb-3 text-xs text-brand-100/60">
        Chakra Planner copies each video's clips to <span class="font-mono">drive root / pending folder / prefix - video name</span>.
    </p>
    <div class="mb-3">
        <x-input-label for="drive_root" value="Drive root" />
        <x-text-input id="drive_root" name="drive_root" type="text" class="mt-1 block w-full font-mono text-sm"
                      value="{{ old('drive_root', $client->drive_root ?? '') }}" placeholder="/Volumes/Chakra/Clients/Squad" />
        <x-input-error :messages="$errors->get('drive_root')" class="mt-2" />
    </div>
    <div class="mb-3">
        <x-input-label for="folder_prefix" value="Folder prefix" />
        <x-text-input id="folder_prefix" name="folder_prefix" type="text" class="mt-1 block w-full"
                      value="{{ old('folder_prefix', $client->folder_prefix ?? '') }}" placeholder="{{ $client->name ?? 'e.g. SVA Tier 2' }}" />
        <p class="mt-1 text-xs text-brand-100/60">Blank uses the client's name.</p>
        <x-input-error :messages="$errors->get('folder_prefix')" class="mt-2" />
    </div>
    <div>
        <x-input-label for="pending_path_template" value="Pending folder" />
        <x-text-input id="pending_path_template" name="pending_path_template" type="text" class="mt-1 block w-full font-mono text-sm"
                      value="{{ old('pending_path_template', $client->pending_path_template ?? '') }}" placeholder="{{ \App\Support\FootageFolder::DEFAULT_TEMPLATE }}" />
        <p class="mt-1 text-xs text-brand-100/60">
            Blank uses <span class="font-mono">{{ \App\Support\FootageFolder::DEFAULT_TEMPLATE }}</span>. Placeholders, from the shoot date:
            <span class="font-mono">{month_short}</span> Nov, <span class="font-mono">{MONTH_SHORT}</span> NOV, <span class="font-mono">{month}</span> November, <span class="font-mono">{year}</span> 2026, <span class="font-mono">{mm}</span> 11.
        </p>
        <x-input-error :messages="$errors->get('pending_path_template')" class="mt-2" />
    </div>
</fieldset>

<div class="mb-6">
    <label class="inline-flex items-start gap-2.5 text-sm text-brand-100/80">
        <input type="hidden" name="is_active" value="0">
        <input type="checkbox" name="is_active" value="1"
               @checked(old('is_active', $client->is_active ?? true))
               class="mt-0.5 rounded bg-white/10 border-white/25 text-brand-400 focus:ring-brand-400">
        <span>
            <span class="font-semibold text-white">Active</span>
            <span class="block mt-0.5 text-xs text-brand-100/60">
                Off for a client the studio has stopped or paused work for. Nothing is deleted -- an inactive client stays on record and can be turned back on any time.
            </span>
        </span>
    </label>
    <x-input-error :messages="$errors->get('is_active')" class="mt-2" />
</div>

<div class="mb-6">
    <label class="inline-flex items-start gap-2.5 text-sm text-brand-100/80">
        <input type="checkbox" name="whatsapp_portal_enabled" value="1"
               @checked(old('whatsapp_portal_enabled', $client->whatsapp_portal_enabled ?? false))
               class="mt-0.5 rounded bg-white/10 border-white/25 text-brand-400 focus:ring-brand-400">
        <span>
            <span class="font-semibold text-white">WhatsApp self-service portal</span>
            <span class="block mt-0.5 text-xs text-brand-100/60">
                When this number messages the studio, your active <a href="{{ route('whatsapp-crm.flows.index') }}" class="text-brand-300 hover:text-white underline">Client portal automation</a> runs (WhatsApp CRM → Automations).
            </span>
        </span>
    </label>
    <x-input-error :messages="$errors->get('whatsapp_portal_enabled')" class="mt-2" />
</div>

{{-- Which screens this client's own sign-in shows them.

     A property of the client, not of their login, so it lives here rather
     than on the login panel: revoking a login and issuing a new one must
     not quietly hand back the sections somebody decided to take away.

     The hidden marker is what tells ClientRequest this form carried the
     checklist at all. Without it, "every box unticked" and "this form does
     not have the field" arrive identically, and the invoice modal's quick
     edit -- which has no checklist -- would blank the list on save. --}}
@php
    $portalSections = old(
        'portal_sections',
        isset($client) ? $client->enabledPortalSections() : \App\Models\Client::defaultPortalSections(),
    );
@endphp

<div class="mb-6">
    <input type="hidden" name="portal_sections_form" value="1">

    <p class="text-sm font-semibold text-white">Client portal</p>
    <p class="mt-0.5 text-xs text-brand-100/60">
        What this client sees in their sidebar when they sign in. Overview is always there. Unticking a section removes its link and closes the page behind it, so an old bookmark stops working too.
    </p>

    <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-2">
        @foreach (\App\Models\Client::PORTAL_SECTIONS as $key => $label)
            <label class="inline-flex items-center gap-2.5 text-sm text-brand-100/80">
                <input type="checkbox" name="portal_sections[]" value="{{ $key }}"
                       @checked(in_array($key, $portalSections, true))
                       class="rounded bg-white/10 border-white/25 text-brand-400 focus:ring-brand-400">
                {{ $label }}
            </label>
        @endforeach
    </div>

    <x-input-error :messages="$errors->get('portal_sections_disabled')" class="mt-2" />
</div>

<div class="flex items-center gap-4">
    <x-primary-button>Save</x-primary-button>
    <a href="{{ route('clients.index') }}" class="text-sm text-brand-100/70 hover:text-white">Cancel</a>
</div>
