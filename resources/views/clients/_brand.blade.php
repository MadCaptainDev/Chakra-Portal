@php
    /*
     * Brand kit: the client's logo, wordmark, guidelines, fonts and colours, kept in the
     * studio's Google Drive (Chakra Portal / Clients / <client> / <category>). Previews are
     * small local copies; Download streams the file from Drive through the portal.
     */
    $kitReady = \App\Services\GoogleDrive\BrandKit::ready();
    $kit = \App\Services\GoogleDrive\BrandKit::grouped($client);
    $canEdit = auth()->user()->can('clients.edit');
    $total = $kit->flatten(1)->count();
@endphp

<x-card padding="md">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <x-section-heading title="Brand kit"
            subtitle="Logo, wordmark, brand guidelines, fonts and colours, kept in Google Drive. Anyone on the team can download them here." />
        @if ($kitReady && $canEdit)
            <form method="POST" action="{{ route('clients.brand.sync', $client) }}">
                @csrf
                <x-secondary-button type="submit" title="Pick up files added, renamed or deleted in Google Drive">Sync from Drive</x-secondary-button>
            </form>
        @endif
    </div>

    @if (! $kitReady)
        <div class="mt-3 rounded-xl bg-amber-400/10 px-4 py-3 text-sm text-amber-100 ring-1 ring-amber-400/25">
            Google Drive is not connected yet.
            @if (auth()->user()->isAdmin() && Route::has('google-drive.edit'))
                <a href="{{ route('google-drive.edit') }}" class="font-semibold underline">Connect it in Settings → Google Drive</a>.
            @else
                An admin connects it in Settings → Google Drive.
            @endif
        </div>
    @elseif ($canEdit)
        <form method="POST" action="{{ route('clients.brand.store', $client) }}" enctype="multipart/form-data"
              class="mt-4 flex flex-wrap items-end gap-3 rounded-xl bg-white/[0.03] p-4 ring-1 ring-white/10"
              x-data="{ busy: false, n: 0 }" @submit="busy = true">
            @csrf
            <div>
                <x-input-label for="brand_category" value="Goes in" />
                <select id="brand_category" name="category" class="mt-1 rounded-lg border-white/15 bg-brand-950 text-sm text-white">
                    @foreach (\App\Models\BrandAsset::CATEGORIES as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="min-w-[14rem] flex-1">
                <x-input-label for="brand_files" value="Files (up to 20 at once)" />
                <input id="brand_files" name="files[]" type="file" multiple required @change="n = $event.target.files.length"
                       class="mt-1 block w-full text-sm text-brand-100/80 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-500 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-brand-400" />
            </div>
            <x-primary-button ::disabled="busy">
                <span x-text="busy ? 'Uploading to Drive…' : (n > 1 ? 'Upload ' + n + ' files' : 'Upload')">Upload</span>
            </x-primary-button>
            <x-input-error :messages="array_merge($errors->get('files'), $errors->get('files.*'), $errors->get('category'))" class="w-full" />
        </form>
    @endif

    @if ($total === 0)
        <p class="mt-5 text-sm text-brand-100/60">No brand files yet.{{ $kitReady && $canEdit ? ' Upload them above, or drop them into the client\'s folder in Google Drive and press Sync from Drive.' : '' }}</p>
    @else
        <div class="mt-5 space-y-6">
            @foreach ($kit as $cat => $files)
                @continue($files->isEmpty())
                <section>
                    <h4 class="mb-2 text-[11px] font-semibold uppercase tracking-wider text-brand-100/60">
                        {{ \App\Models\BrandAsset::CATEGORIES[$cat] }} <span class="text-brand-100/40">· {{ $files->count() }}</span>
                    </h4>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                        @foreach ($files as $a)
                            <div class="group flex flex-col overflow-hidden rounded-xl bg-white/[0.04] ring-1 ring-white/10" x-data="{ menu: false }">
                                {{-- Checkerboard behind previews so a white or transparent logo still shows. --}}
                                <a href="{{ route('clients.brand.download', [$client, $a]) }}" title="Download {{ $a->name }}"
                                   class="flex aspect-[4/3] items-center justify-center p-3"
                                   style="background-color:#2a2440;background-image:linear-gradient(45deg,#ffffff0d 25%,transparent 25%,transparent 75%,#ffffff0d 75%),linear-gradient(45deg,#ffffff0d 25%,transparent 25%,transparent 75%,#ffffff0d 75%);background-size:16px 16px;background-position:0 0,8px 8px">
                                    @if ($a->thumb_path)
                                        <img src="{{ asset($a->thumb_path) }}" alt="{{ $a->name }}" loading="lazy" class="max-h-full max-w-full object-contain">
                                    @else
                                        <span class="rounded-lg bg-white/10 px-3 py-2 font-mono text-sm font-bold text-white/80">{{ $a->kind() }}</span>
                                    @endif
                                </a>
                                <div class="flex items-start justify-between gap-2 border-t border-white/10 px-3 py-2">
                                    <div class="min-w-0">
                                        <p class="truncate text-xs font-semibold text-white" title="{{ $a->name }}">{{ $a->name }}</p>
                                        <p class="text-[11px] text-brand-100/50">{{ $a->kind() }}{{ $a->sizeLabel() ? ' · '.$a->sizeLabel() : '' }}</p>
                                    </div>
                                    <div class="relative shrink-0">
                                        <button type="button" @click="menu = !menu" @click.outside="menu = false" class="rounded px-1.5 text-brand-100/60 hover:bg-white/10 hover:text-white" aria-label="More">⋯</button>
                                        <div x-show="menu" x-cloak class="absolute right-0 bottom-7 z-20 w-48 overflow-hidden rounded-lg bg-brand-950 text-xs shadow-xl ring-1 ring-white/15">
                                            <a href="{{ route('clients.brand.download', [$client, $a]) }}" class="block px-3 py-2 text-white hover:bg-white/10">Download</a>
                                            @if ($a->web_view_link && auth()->user()->isAdmin())
                                                <a href="{{ $a->web_view_link }}" target="_blank" rel="noopener" class="block px-3 py-2 text-white hover:bg-white/10">Open in Google Drive</a>
                                            @endif
                                            @if ($canEdit)
                                                @if ($a->isImage() && ! str_contains((string) $a->mime_type, 'svg'))
                                                    <form method="POST" action="{{ route('clients.brand.logo', [$client, $a]) }}">
                                                        @csrf
                                                        <button class="block w-full px-3 py-2 text-left text-white hover:bg-white/10">Use as client logo</button>
                                                    </form>
                                                @endif
                                                <form method="POST" action="{{ route('clients.brand.update', [$client, $a]) }}" class="flex items-center gap-1 border-t border-white/10 px-2 py-1.5">
                                                    @csrf
                                                    @method('PATCH')
                                                    <select name="category" class="min-w-0 flex-1 rounded border-white/15 bg-brand-900 py-1 text-xs text-white" onchange="this.form.submit()">
                                                        @foreach (\App\Models\BrandAsset::CATEGORIES as $key => $label)
                                                            <option value="{{ $key }}" @selected($key === $a->category)>{{ $key === $a->category ? 'In '.$label : 'Move to '.$label }}</option>
                                                        @endforeach
                                                    </select>
                                                </form>
                                                <form method="POST" action="{{ route('clients.brand.destroy', [$client, $a]) }}" onsubmit="return confirm('Move {{ addslashes($a->name) }} to the Google Drive bin?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="block w-full border-t border-white/10 px-3 py-2 text-left text-red-300 hover:bg-red-500/10">Delete</button>
                                                </form>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
    @endif
</x-card>
