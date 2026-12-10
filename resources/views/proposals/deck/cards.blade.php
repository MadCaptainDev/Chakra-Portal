<div class="cds" style="--c: {{ $block['columns'] }}">
    @foreach ($block['items'] as $item)
        <div>
            @if ($block['variant'] === 'stat')
                <span class="big">{{ $item['label'] }}</span><p>{!! \App\Support\ProposalBlocks::inline($item['text']) !!}</p>
            @else
                @if ($item['label'] !== '')<h3>{{ $item['label'] }}</h3>@endif
                <p>{!! \App\Support\ProposalBlocks::inline($item['text']) !!}</p>
            @endif
        </div>
    @endforeach
</div>
