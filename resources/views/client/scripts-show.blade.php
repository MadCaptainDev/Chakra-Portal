{{-- One script, full screen: read, highlight words, then Approve or Request
     changes. "Reject" is never the client's word -- Request changes always
     carries a note so the writer has something to act on. --}}
<x-app-layout :title="$script->title" dark>
    @include('scripts._review', [
        'script' => $script,
        'mode' => 'client',
        'showNotes' => false,
        'backUrl' => route('client.scripts'),
        'highlightUrl' => route('client.scripts.highlights', $script),
        'approveUrl' => route('client.scripts.approve', $script),
        'rejectUrl' => route('client.scripts.request-changes', $script),
        'commentUrl' => route('client.scripts.comment', $script),
    ])
</x-app-layout>
