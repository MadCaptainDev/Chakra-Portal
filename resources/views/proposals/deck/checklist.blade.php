<div class="dec" data-message="{{ $block['message'] }}" data-signoff="{{ $block['signoff'] }}">
    <div class="steps">
        @foreach ($block['items'] as $n => $item)
            <label class="card"><input type="checkbox"><span><b>{{ str_pad($n + 1, 2, '0', STR_PAD_LEFT) }}</b> {!! \App\Support\ProposalBlocks::inline($item) !!}</span></label>
        @endforeach
    </div>
    @if ($packages)
        <div class="cta"><button type="button" class="btn decide" data-label="{{ $block['button'] }}">Choose a package first</button><span class="sm dh"></span></div>
        <div class="done"><strong>Decision noted.</strong><pre class="dm"></pre>
            <button type="button" class="btn copy">Copy message</button>
            <a class="btn gh wa" href="#" target="_blank" rel="noopener" style="margin-left:8px">Send on WhatsApp</a>
        </div>
    @endif
</div>
