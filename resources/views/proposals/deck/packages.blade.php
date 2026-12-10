<div class="pks">
    @foreach ($block['items'] as $n => $item)
        <button type="button" class="card pkg" data-n="{{ $n + 1 }}" aria-pressed="false" @if (count($block['items']) === 1) data-default @endif>
            <span class="bd">Fits your answers</span>
            <span class="no">PACKAGE {{ str_pad($n + 1, 2, '0', STR_PAD_LEFT) }}</span>
            <h3>{{ $item['name'] }}</h3>
            @if ($item['tagline'] !== '')<span class="tl">{{ $item['tagline'] }}</span>@endif
            @if ($item['price'] !== '')<span class="pr">{{ $item['price'] }}</span>@endif
            @if ($item['delivery'] !== '')<span class="dl">{{ $item['delivery'] }}</span>@endif
            @if ($item['maintenance'] !== '')<span class="mt"><b>{{ $item['maintenance'] }}</b></span>@endif
            @if ($item['features'])
                <ul>@foreach ($item['features'] as $f)<li>{!! \App\Support\ProposalBlocks::inline($f) !!}</li>@endforeach</ul>
            @endif
            <span class="pick">Choose this package</span>
        </button>
    @endforeach
</div>
@if ($block['note'] !== '')<p class="sm" style="margin-top:14px">{!! \App\Support\ProposalBlocks::inline($block['note']) !!}</p>@endif
