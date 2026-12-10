{{-- On paper a video is its title, a still if there is one, and where to watch it. --}}
@php($source = \App\Support\ProposalBlocks::videoSource($block))
@if ($source['kind'] !== 'none')
    <div class="cp-callout cp-callout--outline">
        <strong>▶ {{ $block['title'] !== '' ? $block['title'] : 'Video' }}</strong>
        @if ($block['caption'] !== '')<br>{!! \App\Support\ProposalBlocks::inline($block['caption']) !!}@endif
        <br><a href="{{ $block['url'] !== '' ? $block['url'] : $source['src'] }}">{{ $block['url'] !== '' ? $block['url'] : 'Watch the video' }}</a>
    </div>
    @if ($block['poster'] !== '')
        <figure class="cp-picture cp-picture--medium"><img src="{{ asset($block['poster']) }}" alt="{{ $block['title'] }}" loading="lazy"></figure>
    @endif
@endif
