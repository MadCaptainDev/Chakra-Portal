@if ($block['prompt'] !== '')
    <p class="cp-muted">{{ $block['prompt'] }}</p>
@endif
<div class="cp-grid cp-grid--labelled" style="--cols: 2">
    @foreach ($block['items'] as $n => $item)
        <div class="cp-card">
            <div class="cp-card__label">{{ str_pad($n + 1, 2, '0', STR_PAD_LEFT) }} · {{ $item['title'] }}</div>
            <div class="cp-card__text">{!! \App\Support\ProposalBlocks::inline($item['text']) !!}
                @if ($item['fix'] !== '')<br><strong>The fix:</strong> {!! \App\Support\ProposalBlocks::inline($item['fix']) !!}@endif
            </div>
        </div>
    @endforeach
</div>
