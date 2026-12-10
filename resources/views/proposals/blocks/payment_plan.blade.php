{{-- The schedule of every package, one after another; the deck shows the chosen one. --}}
@foreach ($packages ?? [] as $n => $item)
    @if ($item['schedule'] || $item['milestones'])
        <h3>Package {{ str_pad($n + 1, 2, '0', STR_PAD_LEFT) }} · {{ $item['name'] }}</h3>
        <table class="cp-table">
            <tbody>
                @foreach ($item['schedule'] as $row)
                    <tr><td>{{ $row['label'] }}@if ($row['percent']) · {{ $row['percent'] }}%@endif</td><td style="text-align:right"><strong>{{ \App\Support\ProposalBlocks::rupees($row['amount']) }}</strong></td></tr>
                @endforeach
                @if ($item['maintenance_amount'] !== '')
                    <tr><td>Monthly maintenance</td><td style="text-align:right"><strong>{{ \App\Support\ProposalBlocks::rupees($item['maintenance_amount']) }} / month</strong></td></tr>
                @endif
                @foreach ($item['milestones'] as $m)
                    <tr><td>{{ $m['when'] }}</td><td><strong>{{ $m['title'] }}</strong>@if ($m['text'] !== '') — {{ $m['text'] }}@endif</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endforeach
@if ($block['caption'] !== '')
    <p class="cp-fine">{!! \App\Support\ProposalBlocks::inline($block['caption']) !!}</p>
@endif
@if ($block['gst_rate'] > 0)
    <p class="cp-fine">All figures exclude GST at {{ $block['gst_rate'] }}%.</p>
@endif
