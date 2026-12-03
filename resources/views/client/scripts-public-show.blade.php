{{-- The same full-screen review as the client portal, on the no-login link. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $script->title }} — {{ $client->name }}</title>
    <meta name="robots" content="noindex, nofollow">
    @include('partials.favicon')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="antialiased bg-brand-900 text-white">
    @include('scripts._review', [
        'script' => $script,
        'mode' => 'client',
        'showNotes' => false,
        'backUrl' => route('client.scripts.public', $token),
        'highlightUrl' => route('client.scripts.public.highlights', [$token, $script]),
        'approveUrl' => route('client.scripts.public.approve', [$token, $script]),
        'rejectUrl' => route('client.scripts.public.request-changes', [$token, $script]),
        'commentUrl' => route('client.scripts.public.comment', [$token, $script]),
    ])
</body>
</html>
