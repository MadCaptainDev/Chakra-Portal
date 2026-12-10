<div class="tx">
    <{{ $block['ordered'] ? 'ol' : 'ul' }}>
        @foreach ($block['items'] as $item)<li>{!! \App\Support\ProposalBlocks::inline($item) !!}</li>@endforeach
    </{{ $block['ordered'] ? 'ol' : 'ul' }}>
</div>
