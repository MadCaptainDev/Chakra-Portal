<table class="cp-table">
    <tbody>
        @foreach ($block['items'] as $item)
            <tr>
                <td style="width: 30%"><strong>{{ $item['label'] }}</strong></td>
                <td>{!! \App\Support\ProposalBlocks::inline($item['text']) !!}
                    @if ($item['footnote'] !== '')<br><span class="cp-muted">{{ $item['footnote'] }}</span>@endif
                </td>
            </tr>
        @endforeach
    </tbody>
</table>
