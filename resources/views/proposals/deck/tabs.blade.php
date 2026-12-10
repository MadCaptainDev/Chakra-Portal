<div class="mods">
    <div class="ml" role="tablist">
        @foreach ($block['items'] as $n => $item)
            <button type="button" data-m="{{ $n }}" aria-selected="{{ $n === 0 ? 'true' : 'false' }}"><i>{{ str_pad($n + 1, 2, '0', STR_PAD_LEFT) }}</i>{{ $item['label'] }}</button>
        @endforeach
    </div>
    <div class="md">
        @foreach ($block['items'] as $n => $item)
            <div class="mp {{ $n === 0 ? 'on' : '' }}">
                <h3>{{ $item['title'] ?: $item['label'] }}</h3>
                <p>{!! \App\Support\ProposalBlocks::inline($item['text']) !!}</p>
                @if ($item['footnote'] !== '')<p class="pk">{{ $item['footnote'] }}</p>@endif
            </div>
        @endforeach
    </div>
</div>
