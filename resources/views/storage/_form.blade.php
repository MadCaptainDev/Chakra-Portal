{{-- Add or edit a storage device's details. $device null = new. --}}
@php
    use App\Models\StorageDevice;
    $v = fn ($k, $d = null) => old($k, $device?->{$k} ?? $d);
    $field = 'mt-1 block h-10 w-full rounded-lg border-0 bg-white/[0.06] text-sm text-white ring-1 ring-white/10 placeholder:text-brand-100/35 focus:ring-brand-400 [color-scheme:dark]';
    $label = 'text-[11px] font-semibold uppercase tracking-wider text-brand-100/55';
@endphp
<form method="POST" action="{{ $device ? route('storage.update', $device) : route('storage.store') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
    @csrf
    @if ($device) @method('PUT') @endif
    <label class="block"><span class="{{ $label }}">Name</span>
        <input name="name" required maxlength="120" value="{{ $v('name') }}" placeholder="e.g. Blue WD 4TB — Archive 1" class="{{ $field }}">
        <x-input-error :messages="$errors->get('name')" class="mt-1" /></label>
    <label class="block"><span class="{{ $label }}">Type</span>
        <select name="kind" class="{{ $field }}">
            @foreach (StorageDevice::KINDS as $k => $l)<option value="{{ $k }}" @selected($v('kind', 'hdd') === $k)>{{ $l }}</option>@endforeach
        </select></label>
    <label class="block"><span class="{{ $label }}">Capacity (GB)</span>
        <input name="capacity_gb" type="number" step="0.1" min="0" value="{{ old('capacity_gb', $device?->capacity_bytes ? round($device->capacity_bytes / 1e9, 1) : '') }}" placeholder="4000" class="{{ $field }}"></label>
    <label class="block"><span class="{{ $label }}">Model</span>
        <input name="model" maxlength="190" value="{{ $v('model') }}" placeholder="WD Elements" class="{{ $field }}"></label>
    <label class="block"><span class="{{ $label }}">Serial number</span>
        <input name="serial" maxlength="128" value="{{ $v('serial') }}" placeholder="Links it to Chakra Planner" class="{{ $field }}">
        <x-input-error :messages="$errors->get('serial')" class="mt-1" /></label>
    <label class="block"><span class="{{ $label }}">Where it is</span>
        <input name="location" maxlength="190" value="{{ $v('location') }}" placeholder="Office shelf A / with Gokul" class="{{ $field }}"></label>
    <label class="block"><span class="{{ $label }}">Status</span>
        <select name="status" class="{{ $field }}">
            @foreach (StorageDevice::STATUSES as $k => $l)<option value="{{ $k }}" @selected($v('status', 'active') === $k)>{{ $l }}</option>@endforeach
        </select></label>
    <label class="block"><span class="{{ $label }}">Bought on</span>
        <input name="purchased_on" type="date" value="{{ old('purchased_on', $device?->purchased_on?->toDateString()) }}" class="{{ $field }}"></label>
    @unless ($device)
        <label class="block"><span class="{{ $label }}">Health</span>
            <select name="health" class="{{ $field }}">
                @foreach (StorageDevice::HEALTH as $k => $l)<option value="{{ $k }}" @selected(old('health', 'unknown') === $k)>{{ $l }}</option>@endforeach
            </select></label>
    @endunless
    <label class="block sm:col-span-2 lg:col-span-3"><span class="{{ $label }}">Notes</span>
        <textarea name="notes" rows="2" maxlength="2000" class="mt-1 block w-full rounded-lg border-0 bg-white/[0.06] text-sm text-white ring-1 ring-white/10 focus:ring-brand-400">{{ $v('notes') }}</textarea></label>
    <div class="sm:col-span-2 lg:col-span-3"><x-btn>{{ $device ? 'Save details' : 'Add device' }}</x-btn></div>
</form>
