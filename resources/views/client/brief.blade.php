@php
    /*
     * The brand brief, as a signed-in client fills it.
     *
     * The wizard itself is shared with the public link -- see
     * brief/_wizard.blade.php. This page is only the chrome around it, which
     * is the part that differs: a portal client has a sidebar to go back to,
     * and may revise after submitting.
     */
@endphp

<x-app-layout title="Brand Brief" dark>
    <div class="space-y-6 pb-10">

        <h1 class="sr-only">Brand brief — {{ $client->display_name ?: $client->name }}</h1>

        @include('brief._wizard', [
            'brief' => $brief,
            'client' => $client,
            'saveUrl' => route('client.brief.update'),
            'submitUrl' => route('client.brief.submit'),
            'exitUrl' => route('client.dashboard'),
            'showName' => false,
            'submitLabel' => $brief->isSubmitted() ? 'Send changes' : 'Submit onboarding',
            'confirm' => $brief->isSubmitted()
                ? 'Send your updated answers to the studio?'
                : 'Send your brand brief to the studio?',
        ])
    </div>
</x-app-layout>
