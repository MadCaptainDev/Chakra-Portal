<x-guest-layout title="Instagram">
    @if ($ok)
        <h2 class="text-2xl sm:text-3xl font-extrabold">You're connected</h2>
        <p class="mt-3 text-sm text-brand-100/80">{{ $message }} Thank you. You can close this page.</p>
    @else
        <h2 class="text-2xl sm:text-3xl font-extrabold">Not connected</h2>
        <p class="mt-3 text-sm text-brand-100/80">{{ $message ?: 'That link has expired or was already used.' }}</p>
        <p class="mt-3 text-sm text-brand-100/60">Open the link we sent you again, or message Chakra Productions for a new one.</p>
    @endif
</x-guest-layout>
