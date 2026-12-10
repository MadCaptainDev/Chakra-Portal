@include('proposals.blocks.pdf.cards', ['block' => ['variant' => 'plain', 'columns' => max(1, min(3, count($block['items']))),
    'items' => array_map(fn ($i) => ['label' => '**'.$i['name'].'** · '.$i['price'], 'text' => trim($i['tagline'].' '.$i['delivery'].'. '.$i['maintenance'].' '.implode('; ', $i['features']))], $block['items'])]])
@if ($block['note'] !== '')<p class="cp-fine">{!! \App\Support\ProposalBlocks::inline($block['note']) !!}</p>@endif
