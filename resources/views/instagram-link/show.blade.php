<x-guest-layout title="Connect Instagram">
    <h2 class="text-2xl sm:text-3xl font-extrabold">Connect your Instagram</h2>
    <p class="mt-3 text-sm text-brand-100/80">
        Hi {{ $client->name }}. Chakra Productions needs your OK to read your Instagram analytics
        (views, reach, followers) so we can report on your reels.
    </p>

    <ul class="mt-4 space-y-1.5 text-sm text-brand-100/70 list-disc pl-5">
        <li>Instagram asks you to sign in and approve. We never see your password.</li>
        <li>We can only read your numbers. We can't post, comment or message as you.</li>
        <li>The account must be a Business or Creator account.</li>
    </ul>

    @if (session('status'))
        <p class="mt-4 text-sm text-amber-200 bg-amber-400/10 ring-1 ring-amber-400/20 rounded-lg px-3 py-2">{{ session('status') }}</p>
    @endif

    @if ($configured)
        <form method="POST" action="{{ route('instagram.link.start', $client->instagram_link_token) }}" class="mt-6">
            @csrf
            <button type="submit"
                    class="w-full rounded-md bg-brand-400 px-4 py-3 text-sm font-semibold uppercase tracking-widest text-brand-900 hover:bg-brand-500">
                Continue to Instagram
            </button>
        </form>
    @else
        <p class="mt-6 text-sm text-amber-200">This link can't be used right now. Please message Chakra Productions.</p>
    @endif
</x-guest-layout>
