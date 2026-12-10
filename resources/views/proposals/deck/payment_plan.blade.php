<p class="lede planlede" style="margin-top:0">Pick a package to see its payment schedule and delivery steps.</p>
@if ($block['gst_rate'] > 0)
    <label class="sm" style="display:inline-flex;gap:8px;align-items:center;margin:12px 0 18px"><input type="checkbox" class="gst" data-rate="{{ $block['gst_rate'] }}"> Show with {{ $block['gst_rate'] }}% GST included</label>
@endif
@foreach ($packages as $n => $item)
    <div class="pbox {{ $n === count($packages) - 1 ? 'on' : '' }}" data-plan="{{ $n + 1 }}"><div class="plan">
        @if ($item['schedule'] || $item['maintenance_amount'] !== '')
            <div class="card"><h3>Payment schedule · {{ $item['name'] }}</h3>
                <div class="pp">
                    @foreach ($item['schedule'] as $row)
                        <div class="r"><span>{{ $row['label'] }}@if ($row['percent']) · {{ $row['percent'] }}%@endif</span><b @if ($row['amount'] !== '') data-amt="{{ $row['amount'] }}" @endif></b>@if ($row['percent'])<i style="width:{{ $row['percent'] }}%"></i>@endif</div>
                    @endforeach
                </div>
                @if ($item['maintenance_amount'] !== '')<div class="mn">Monthly maintenance<b data-amt="{{ $item['maintenance_amount'] }}" data-sfx=" / month"></b></div>@endif
            </div>
        @endif
        @if ($item['milestones'])
            <div class="card"><h3>{{ count($item['milestones']) > 3 ? count($item['milestones']).' milestones' : 'Delivery steps' }}</h3>
                <div class="ms">
                    @foreach ($item['milestones'] as $m)
                        <div>@if ($m['when'] !== '')<small>{{ $m['when'] }}</small>@endif<b>{{ $m['title'] }}</b>@if ($m['text'] !== '')<span>{{ $m['text'] }}</span>@endif</div>
                    @endforeach
                </div>
            </div>
        @endif
    </div></div>
@endforeach
@if ($block['caption'] !== '')<p class="sm" style="margin-top:14px">{!! \App\Support\ProposalBlocks::inline($block['caption']) !!}</p>@endif
