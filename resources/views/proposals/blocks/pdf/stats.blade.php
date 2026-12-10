@include('proposals.blocks.pdf.cards', ['block' => ['variant' => 'stat', 'columns' => max(1, min(4, count($block['items']))),
    'items' => array_map(fn ($i) => ['label' => $i['value'], 'text' => $i['label']], $block['items'])]])
@if ($block['caption'] !== '')<p class="cp-fine">{!! \App\Support\ProposalBlocks::inline($block['caption']) !!}</p>@endif
