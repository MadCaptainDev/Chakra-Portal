@php
    use App\Models\Meeting;
    $editing = $meeting->exists;
    $takers = old('note_taker_ids', $meeting->note_taker_ids ?? []);
    $invited = old('attendee_ids', $editing ? $meeting->attendees->pluck('id')->all() : []);
    $field = 'mt-1 block w-full rounded-md border-white/15 bg-white/5 text-sm text-white';
@endphp
<x-app-layout :title="$editing ? 'Edit meeting' : 'New meeting'">
    <x-slot name="header">
        <x-page-header :title="$editing ? 'Edit meeting' : 'New meeting'" eyebrow="Calendar" />
    </x-slot>

    <form method="POST" action="{{ $editing ? route('meetings.update', $meeting) : route('meetings.store') }}"
          class="max-w-3xl space-y-5 rounded-2xl bg-white/[0.04] p-4 ring-1 ring-white/10 sm:p-6"
          x-data="{ place: '{{ old('place', $meeting->place) }}', repeat: '{{ old('repeat', $meeting->repeat) }}', kind: '{{ old('kind', $meeting->kind) }}' }">
        @csrf @if ($editing) @method('PUT') @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <label class="text-xs text-brand-100/70 sm:col-span-2">Title
                <input name="title" required maxlength="150" value="{{ old('title', $meeting->title) }}" placeholder="Status meeting" class="{{ $field }}">
                <x-input-error :messages="$errors->get('title')" />
            </label>
            <label class="text-xs text-brand-100/70">Type
                <select name="kind" x-model="kind" class="{{ $field }}">@foreach (Meeting::KINDS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
            </label>
            <label class="text-xs text-brand-100/70" x-show="kind === 'client'">Client
                <select name="client_id" class="{{ $field }}"><option value="">—</option>@foreach ($clients as $c)<option value="{{ $c->id }}" @selected(old('client_id', $meeting->client_id) == $c->id)>{{ $c->name }}</option>@endforeach</select>
            </label>
        </div>

        <div class="grid gap-4 sm:grid-cols-4">
            <label class="text-xs text-brand-100/70 sm:col-span-2">Date
                <input type="date" name="starts_on" required value="{{ old('starts_on', $meeting->starts_on ? \Illuminate\Support\Carbon::parse($meeting->starts_on)->toDateString() : '') }}" class="{{ $field }}">
            </label>
            <label class="text-xs text-brand-100/70">Starts
                <input type="time" name="start_time" required value="{{ old('start_time', substr((string) $meeting->start_time, 0, 5)) }}" class="{{ $field }}">
            </label>
            <label class="text-xs text-brand-100/70">Ends
                <input type="time" name="end_time" required value="{{ old('end_time', substr((string) $meeting->end_time, 0, 5)) }}" class="{{ $field }}">
                <x-input-error :messages="$errors->get('end_time')" />
            </label>
            <label class="text-xs text-brand-100/70 sm:col-span-2">Repeats
                <select name="repeat" x-model="repeat" class="{{ $field }}">@foreach (Meeting::REPEATS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
            </label>
            <label class="text-xs text-brand-100/70 sm:col-span-2" x-show="repeat !== 'none'">Until (optional)
                <input type="date" name="repeat_until" value="{{ old('repeat_until', $meeting->repeat_until?->toDateString()) }}" class="{{ $field }}">
            </label>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <label class="text-xs text-brand-100/70">Where
                <select name="place" x-model="place" class="{{ $field }}">@foreach (Meeting::PLACES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
            </label>
            <label class="text-xs text-brand-100/70" x-show="place !== 'online'">Location
                <input name="location" value="{{ old('location', $meeting->location) }}" placeholder="Office / client's shop" class="{{ $field }}">
            </label>
            <label class="text-xs text-brand-100/70 sm:col-span-2" x-show="place !== 'office'">Meeting link (Google Meet, Zoom…)
                <input type="url" name="meeting_url" value="{{ old('meeting_url', $meeting->meeting_url) }}" placeholder="https://meet.google.com/…" class="{{ $field }}">
                <x-input-error :messages="$errors->get('meeting_url')" />
            </label>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <label class="text-xs text-brand-100/70">Hosted by
                <select name="host_id" class="{{ $field }}"><option value="">—</option>@foreach ($staff as $s)<option value="{{ $s->id }}" @selected(old('host_id', $meeting->host_id) == $s->id)>{{ $s->name }}</option>@endforeach</select>
            </label>
            <label class="text-xs text-brand-100/70">Remind before (minutes)
                <input type="number" name="remind_minutes" min="0" max="1440" value="{{ old('remind_minutes', $meeting->remind_minutes) }}" class="{{ $field }}">
            </label>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <fieldset>
                <legend class="text-xs text-brand-100/70">Takes notes <span class="text-brand-100/40">(pick more than one to take turns)</span></legend>
                <div class="mt-2 grid grid-cols-2 gap-1.5">
                    @foreach ($staff as $s)
                        <label class="inline-flex items-center gap-2 text-sm text-brand-100/80"><input type="checkbox" name="note_taker_ids[]" value="{{ $s->id }}" @checked(in_array($s->id, $takers)) class="rounded border-white/25 bg-white/10 text-brand-400">{{ $s->name }}</label>
                    @endforeach
                </div>
            </fieldset>
            <fieldset x-data>
                <legend class="text-xs text-brand-100/70">Invite <button type="button" class="ml-2 text-brand-300" @click="$el.closest('fieldset').querySelectorAll('input').forEach(i => i.checked = true)">Everyone</button></legend>
                <div class="mt-2 grid grid-cols-2 gap-1.5">
                    @foreach ($staff as $s)
                        <label class="inline-flex items-center gap-2 text-sm text-brand-100/80"><input type="checkbox" name="attendee_ids[]" value="{{ $s->id }}" @checked(in_array($s->id, $invited)) class="rounded border-white/25 bg-white/10 text-brand-400">{{ $s->name }}</label>
                    @endforeach
                </div>
            </fieldset>
        </div>

        <label class="block text-xs text-brand-100/70">Agenda
            <textarea name="agenda" rows="3" class="{{ $field }}">{{ old('agenda', $meeting->agenda) }}</textarea>
        </label>

        <div class="flex items-center gap-4">
            <x-primary-button>{{ $editing ? 'Save' : 'Add to calendars' }}</x-primary-button>
            <a href="{{ route('calendar.index') }}" class="text-sm text-brand-100/70 hover:text-white">Cancel</a>
        </div>
    </form>

    @if ($editing)
        <form method="POST" action="{{ route('meetings.destroy', $meeting) }}" class="mt-4" onsubmit="return confirm('Cancel this meeting for everyone, including future repeats?')">
            @csrf @method('DELETE')
            <button class="text-xs font-semibold uppercase tracking-widest text-red-200/80 hover:text-red-200">Cancel meeting</button>
        </form>
    @endif
</x-app-layout>
