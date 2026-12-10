@include('proposals.blocks.pdf.cards', ['block' => ['variant' => 'plain', 'columns' => 2,
    'items' => array_map(fn ($i) => ['label' => '**'.$i['title'].'**', 'text' => $i['text'].($i['fix'] !== '' ? ' **The fix:** '.$i['fix'] : '')], $block['items'])]])
