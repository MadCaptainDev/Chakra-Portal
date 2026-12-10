<div class="pains-w">
    @if ($block['prompt'] !== '')<p class="sm" style="margin-bottom:14px">{{ $block['prompt'] }}</p>@endif
    <div class="pains">
        @foreach ($block['items'] as $n => $item)
            <button type="button" class="card pain" data-k="{{ $item['points_to'] }}" aria-pressed="false">
                <span class="n">{{ str_pad($n + 1, 2, '0', STR_PAD_LEFT) }}</span>
                <h3>{{ $item['title'] }}</h3>
                <p>{!! \App\Support\ProposalBlocks::inline($item['text']) !!}</p>
                @if ($item['fix'] !== '')<p class="fx"><b>The fix:</b> {!! \App\Support\ProposalBlocks::inline($item['fix']) !!}</p>@endif
                <span class="tg">Tap: this hurts us</span>
            </button>
        @endforeach
    </div>
    <div class="reco" aria-live="polite"></div>
</div>
