@php($source = \App\Support\ProposalBlocks::videoSource($block))
@if ($source['kind'] !== 'none')
    <figure class="vd {{ $block['shape'] }}" style="margin:0">
        @if ($source['kind'] === 'file')
            <div class="fr"><video controls playsinline preload="metadata" src="{{ $source['src'] }}" @if ($block['poster'] !== '') poster="{{ asset($block['poster']) }}" @endif></video></div>
        @elseif ($source['kind'] === 'embed')
            <div class="fr"><iframe src="{{ $source['src'] }}" title="{{ $block['title'] ?: 'Video' }}" loading="lazy" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div>
        @else
            <a class="btn" href="{{ $source['src'] }}" target="_blank" rel="noopener">▶ Watch {{ $block['title'] ?: 'the video' }}</a>
        @endif
        @if ($block['title'] !== '' || $block['caption'] !== '')
            <figcaption class="cap">
                @if ($block['title'] !== '')<div class="ti">{{ $block['title'] }}</div>@endif
                @if ($block['caption'] !== '')<div class="sm">{!! \App\Support\ProposalBlocks::inline($block['caption']) !!}</div>@endif
            </figcaption>
        @endif
    </figure>
@endif
