<div class="tx">
    @foreach (\App\Support\ProposalBlocks::paragraphs($block['text']) as $p)
        <p @if ($block['tone'] !== 'default') class="sm" @endif>{!! \App\Support\ProposalBlocks::inline($p) !!}</p>
    @endforeach
</div>
