<x-app-layout :title="'Review: '.$script->title">
    @include('scripts._review', [
        'script' => $script,
        'mode' => 'studio',
        'showNotes' => true,
        'backUrl' => route('scripts.approvals'),
        'highlightUrl' => route('scripts.highlights.store', $script),
        'approveUrl' => route('scripts.decide', $script),
        'rejectUrl' => route('scripts.decide', $script),
        'nextId' => $nextId,
        'canSend' => (bool) $script->client?->portalSectionEnabled('scripts'),
    ])
</x-app-layout>
