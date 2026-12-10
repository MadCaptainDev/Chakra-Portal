<ol class="cp-boxed">
    @foreach ($block['items'] as $item)
        <li>{!! \App\Support\ProposalBlocks::inline($item) !!}</li>
    @endforeach
</ol>
