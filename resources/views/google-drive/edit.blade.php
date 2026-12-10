@php
    /* Settings -> Google Drive. The studio's Google One account, signed in once. */
    $connected = $settings->isConnected();
@endphp

<x-settings-layout title="Google Drive">
    <x-slot name="header">
        <x-page-header
            title="Google Drive"
            subtitle="Client brand kits (logo, wordmark, brand guidelines, fonts, colours) are kept in the studio's Google Drive, under Chakra Portal / Clients. The team downloads them from each client's page without needing access to the Drive." />
    </x-slot>

    <div class="space-y-6">
        <x-card padding="md">
            <div class="flex flex-wrap items-center gap-x-8 gap-y-4">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-brand-100/60 mb-1.5">Status</p>
                    @if ($connected)
                        <x-badge status="active">Connected</x-badge>
                    @elseif ($settings->hasClient())
                        <x-badge status="pending">Ready to connect</x-badge>
                    @else
                        <x-badge status="overdue">Not set up</x-badge>
                    @endif
                </div>
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-brand-100/60 mb-1.5">Account</p>
                    <p class="text-sm font-medium text-white">{{ $connected ? ($settings->account_email ?? '—') : '—' }}</p>
                </div>
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-brand-100/60 mb-1.5">Brand kit files</p>
                    <p class="text-sm font-medium text-white">{{ number_format($files) }}</p>
                </div>
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-brand-100/60 mb-1.5">Last synced</p>
                    <p class="text-sm font-medium text-white">{{ $settings->last_synced_at?->diffForHumans() ?? 'Never' }}</p>
                </div>
                <div class="ml-auto flex gap-2">
                    @if ($settings->hasClient())
                        <form method="POST" action="{{ route('google-drive.connect') }}">
                            @csrf
                            <x-primary-button>{{ $connected ? 'Reconnect' : 'Connect Google Drive' }}</x-primary-button>
                        </form>
                    @endif
                    @if ($connected)
                        <form method="POST" action="{{ route('google-drive.disconnect') }}" onsubmit="return confirm('Disconnect Google Drive? The files stay in Drive; the portal just stops reaching them.')">
                            @csrf
                            <x-secondary-button type="submit">Disconnect</x-secondary-button>
                        </form>
                    @endif
                </div>
            </div>
        </x-card>

        <x-card padding="md">
            <x-section-heading title="One-time setup in Google Cloud"
                subtitle="About 10 minutes, signed in as the Google account that has the storage plan." />
            <ol class="mt-2 list-decimal space-y-2.5 pl-5 text-sm text-brand-100/80">
                <li>Open <a href="https://console.cloud.google.com/projectcreate" target="_blank" rel="noopener" class="text-brand-300 underline">console.cloud.google.com</a> and create a project called <span class="font-semibold text-white">Chakra Portal</span> (or pick the one your Firebase push already uses).</li>
                <li>Turn on the <a href="https://console.cloud.google.com/apis/library/drive.googleapis.com" target="_blank" rel="noopener" class="text-brand-300 underline">Google Drive API</a> for that project.</li>
                <li><span class="font-semibold text-white">Google Auth Platform → Branding:</span> app name <span class="font-mono text-white">Chakra Portal</span>, your email as support and developer contact. <span class="font-semibold text-white">Audience:</span> External.</li>
                <li><span class="font-semibold text-white">Audience → Publish app</span> (status "In production"). Skip verification. Without this Google signs the portal out every 7 days.</li>
                <li><span class="font-semibold text-white">Clients → Create client:</span> type <span class="font-semibold text-white">Web application</span>. Under <span class="font-semibold text-white">Authorised redirect URIs</span> add exactly:
                    <div class="mt-1.5 flex items-center gap-2" x-data="{ copied: false }">
                        <code class="rounded bg-black/30 px-2 py-1 font-mono text-xs text-white break-all">{{ $redirectUri }}</code>
                        <button type="button" class="text-xs text-brand-300 hover:text-white" @click="navigator.clipboard.writeText(@js($redirectUri)); copied = true; setTimeout(() => copied = false, 1500)" x-text="copied ? 'Copied' : 'Copy'"></button>
                    </div>
                </li>
                <li>Copy the <span class="font-semibold text-white">Client ID</span> and <span class="font-semibold text-white">Client secret</span> into the form below and save.</li>
                <li>Press <span class="font-semibold text-white">Connect Google Drive</span> and sign in with the Google One account. Google warns the app is unverified: choose <span class="font-semibold text-white">Advanced → Go to Chakra Portal</span>, then allow access to Drive.</li>
            </ol>
        </x-card>

        <x-card padding="md">
            <form method="POST" action="{{ route('google-drive.update') }}" class="space-y-4">
                @csrf
                @method('PUT')
                <x-section-heading title="OAuth client" subtitle="From Google Cloud → Google Auth Platform → Clients." />
                <div>
                    <x-input-label for="oauth_client_id" value="Client ID" />
                    <x-text-input id="oauth_client_id" name="oauth_client_id" class="mt-1 w-full font-mono"
                                  :value="old('oauth_client_id', $settings->oauth_client_id)" placeholder="1234567890-abc.apps.googleusercontent.com" />
                    <x-input-error :messages="$errors->get('oauth_client_id')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="oauth_client_secret" value="Client secret" />
                    <x-text-input id="oauth_client_secret" name="oauth_client_secret" type="password" class="mt-1 w-full font-mono" autocomplete="new-password"
                                  placeholder="{{ filled($settings->oauth_client_secret) ? 'Saved — leave blank to keep it' : 'GOCSPX-...' }}" />
                    <x-input-error :messages="$errors->get('oauth_client_secret')" class="mt-2" />
                    <p class="text-xs text-brand-100/60 mt-1">Stored encrypted and never shown again. Changing the client signs Drive out; connect again after.</p>
                </div>
                <div class="flex items-center gap-3">
                    <x-primary-button>Save</x-primary-button>
                    @if ($settings->updatedBy)
                        <span class="text-xs text-brand-100/60">Last changed by {{ $settings->updatedBy->name }}, {{ $settings->updated_at->diffForHumans() }}</span>
                    @endif
                </div>
            </form>
        </x-card>
    </div>
</x-settings-layout>
