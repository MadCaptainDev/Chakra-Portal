<div class="cp-grid cp-grid--stat" style="--cols: {{ max(1, min(4, count($block['items']))) }}">
    @foreach ($block['items'] as $item)
        <div class="cp-card">
            <div class="cp-stat__value">{{ $item['value'] }}</div>
            <div class="cp-stat__text">{{ $item['label'] }}</div>
        </div>
    @endforeach
</div>
@if ($block['caption'] !== '')
    <p class="cp-fine">{!! \App\Support\ProposalBlocks::inline($block['caption']) !!}</p>
@endif
