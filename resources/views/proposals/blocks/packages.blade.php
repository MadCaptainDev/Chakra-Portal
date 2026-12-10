<div class="cp-grid cp-grid--labelled" style="--cols: {{ max(1, min(3, count($block['items']))) }}">
    @foreach ($block['items'] as $n => $item)
        <div class="cp-card">
            <div class="cp-card__label">Package {{ str_pad($n + 1, 2, '0', STR_PAD_LEFT) }} · {{ $item['name'] }}</div>
            <div class="cp-card__text">
                @if ($item['tagline'] !== ''){{ $item['tagline'] }}<br>@endif
                <strong>{{ $item['price'] }}</strong>@if ($item['delivery'] !== '') · {{ $item['delivery'] }}@endif
                @if ($item['maintenance'] !== '')<br>{{ $item['maintenance'] }}@endif
                @foreach ($item['features'] as $feature)<br>✓ {!! \App\Support\ProposalBlocks::inline($feature) !!}@endforeach
            </div>
        </div>
    @endforeach
</div>
@if ($block['note'] !== '')
    <p class="cp-fine">{!! \App\Support\ProposalBlocks::inline($block['note']) !!}</p>
@endif
