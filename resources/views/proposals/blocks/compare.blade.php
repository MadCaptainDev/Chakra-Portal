@php($cell = fn ($v) => match (strtolower(trim($v))) { 'yes', '✓' => '✓', 'no', '—', '-', '' => '—', default => $v })
<table class="cp-table">
    @if (array_filter($block['header']))
        <thead><tr>@foreach ($block['header'] as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
    @endif
    <tbody>
        @foreach ($block['rows'] as $row)
            <tr>@foreach ($row as $c => $v)<td @if ($c === 0) style="font-weight:600" @endif>{{ $c === 0 ? $v : $cell($v) }}</td>@endforeach</tr>
        @endforeach
    </tbody>
</table>
