<div class="st">
    @foreach ($block['items'] as $item)
        <div><b>{{ $item['value'] }}</b><span>{{ $item['label'] }}</span></div>
    @endforeach
</div>
@if ($block['caption'] !== '')<p class="sm" style="margin-top:16px">{!! \App\Support\ProposalBlocks::inline($block['caption']) !!}</p>@endif
