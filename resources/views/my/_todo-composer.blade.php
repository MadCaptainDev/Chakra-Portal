{{--
    The quick-add bar at the top of My To-dos. One line to type what needs
    doing; who, which client and by when sit right under it as chips, so a
    to-do is one sentence and two taps rather than a form.

    Posts to the same route as the full form (my.todos.store) with the same
    field names, so validation and old() behave identically.
--}}
@php
    $isTarget = ! old('edit_todo_id') && ! old('ref') && ! old('review_ref');
    $was = fn (string $key, $fallback) => $isTarget ? old($key, $fallback) : $fallback;
    $errorsFor = fn (string $key) => $isTarget ? $errors->get($key) : [];

    $allVentures = \App\Support\TimesheetVenture::ALL_CLIENTS;
    $clientOptions = collect($ventureOptions)->reject(fn ($o) => $o['value'] === $allVentures);
    $start = $was('starts_on', $day->toDateString());
    $chip = 'h-9 rounded-lg bg-white/[0.06] ring-1 ring-white/10 border-0 text-xs font-semibold text-brand-100 '
        .'focus:ring-2 focus:ring-brand-400 hover:bg-white/10 transition';
@endphp

<form method="POST" action="{{ route('my.todos.store') }}"
      x-data="{
          title: @js($was('title', '')),
          more: {{ $isTarget && ($errors->has('notes') || $errors->has('starts_on')) ? 'true' : 'false' }},
          startsOn: @js($start),
          dueOn: @js($was('due_on', $start)),
          syncDue() { if (! this.dueOn || this.dueOn < this.startsOn) this.dueOn = this.startsOn; },
          get days() {
              if (! this.startsOn || ! this.dueOn) return 1;
              return Math.round((new Date(this.dueOn) - new Date(this.startsOn)) / 86400000) + 1;
          },
      }"
      class="group relative rounded-2xl bg-gradient-to-br from-brand-400/[0.10] via-white/[0.04] to-white/[0.02] p-1.5 ring-1 ring-white/10 shadow-lg shadow-black/20 focus-within:ring-brand-400/50 transition"
      data-testid="todo-composer">
    @csrf

    <div class="flex items-center gap-3 px-3 pt-2">
        <span class="grid place-items-center w-8 h-8 shrink-0 rounded-full bg-brand-400/15 text-brand-300 ring-1 ring-brand-400/30">
            <x-icon name="plus" class="w-4 h-4" />
        </span>
        <input type="text" name="title" x-model="title" required maxlength="255" autocomplete="off"
               x-ref="title" @keydown.window.slash="if (! ['INPUT','TEXTAREA','SELECT'].includes(document.activeElement.tagName)) { $event.preventDefault(); $refs.title.focus() }"
               placeholder="Add a to-do…  e.g. Send Mahavir the shoot plan"
               class="min-w-0 flex-1 bg-transparent border-0 px-0 py-2 text-base sm:text-lg font-medium text-white placeholder:text-brand-100/35 focus:ring-0">
        <kbd class="hidden sm:inline-flex shrink-0 items-center rounded-md bg-white/[0.06] px-1.5 py-0.5 text-[10px] font-semibold text-brand-100/50 ring-1 ring-white/10" x-show="! title">/</kbd>
    </div>
    <x-input-error :messages="$errorsFor('title')" class="px-14" />

    <div class="mt-2 flex flex-wrap items-center gap-2 rounded-xl bg-black/10 px-2.5 py-2">
        <label class="sr-only" for="composer_for">Who is doing it</label>
        <select id="composer_for" name="user_id" class="{{ $chip }} pl-3 pr-8 max-w-[11rem]" required>
            @foreach ($people as $person)
                <option value="{{ $person->id }}" @selected((int) $was('user_id', auth()->id()) === $person->id)>
                    {{ $person->id === auth()->id() ? '👤 Me' : '→ '.$person->name }}
                </option>
            @endforeach
        </select>

        <label class="sr-only" for="composer_venture">Client</label>
        <select id="composer_venture" name="venture" class="{{ $chip }} pl-3 pr-8 max-w-[14rem]" required>
            <option value="">🏷 Client…</option>
            @foreach ($clientOptions as $option)
                <option value="{{ $option['value'] }}" @selected($was('venture', '') === $option['value'])>{{ $option['label'] }}</option>
            @endforeach
            <option value="{{ $allVentures }}" @selected($was('venture', '') === $allVentures)>{{ $allVentures }}</option>
        </select>

        <label class="inline-flex items-center gap-1.5 {{ $chip }} px-3 cursor-pointer">
            <x-icon name="calendar" class="w-3.5 h-3.5 text-brand-300" />
            <span class="text-brand-100/60">Due</span>
            <input type="date" name="due_on" x-model="dueOn" :min="startsOn"
                   class="bg-transparent border-0 p-0 text-xs font-semibold text-white focus:ring-0 [color-scheme:dark]">
        </label>
        <span x-show="days > 1" x-cloak class="text-[11px] font-semibold text-brand-300" x-text="days + '-day job'"></span>

        <button type="button" @click="more = ! more"
                class="inline-flex h-9 items-center gap-1 rounded-lg px-2.5 text-xs font-semibold text-brand-100/60 hover:text-white">
            <span x-text="more ? 'Less' : 'More'"></span>
        </button>

        <button type="submit" :disabled="! title.trim()"
                class="ml-auto inline-flex h-9 items-center gap-1.5 rounded-lg bg-brand-400 px-4 text-sm font-bold text-brand-900 shadow-md shadow-brand-400/20 transition hover:bg-brand-300 disabled:opacity-40 disabled:shadow-none">
            Add
            <span class="hidden sm:inline text-[10px] font-semibold opacity-70">↵</span>
        </button>
    </div>

    <div x-show="more" x-cloak x-transition.opacity.duration.150ms class="grid gap-3 px-3 pb-2 pt-3 sm:grid-cols-[12rem_1fr]">
        <div>
            <label for="composer_start" class="text-[11px] font-semibold uppercase tracking-wider text-brand-100/50">Starts</label>
            <input id="composer_start" type="date" name="starts_on" x-model="startsOn" @change="syncDue()" required
                   class="mt-1 block w-full {{ $chip }} px-3 [color-scheme:dark]">
            <x-input-error :messages="$errorsFor('starts_on')" class="mt-1" />
        </div>
        <div>
            <label for="composer_notes" class="text-[11px] font-semibold uppercase tracking-wider text-brand-100/50">Notes</label>
            <textarea id="composer_notes" name="notes" rows="2" maxlength="2000"
                      class="mt-1 block w-full rounded-lg bg-white/[0.06] ring-1 ring-white/10 border-0 text-sm text-white placeholder:text-brand-100/35 focus:ring-2 focus:ring-brand-400"
                      placeholder="Links, details, anything they need">{{ $was('notes', '') }}</textarea>
        </div>
    </div>

    @foreach (['user_id', 'venture', 'due_on'] as $field)
        <x-input-error :messages="$errorsFor($field)" class="px-3 pb-1" />
    @endforeach
</form>
