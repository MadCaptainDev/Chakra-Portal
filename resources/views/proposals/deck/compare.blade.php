@php
    $isYes = fn ($v) => in_array(strtolower(trim($v)), ['yes', '✓'], true);
    $isNo = fn ($v) => in_array(strtolower(trim($v)), ['no', '—', '-', ''], true);
@endphp
@if ($block['diff_toggle'])
    <label class="sm" style="display:inline-flex;gap:8px;align-items:center;margin-bottom:12px"><input type="checkbox" class="diffonly"> Show only the differences</label>
@endif
<div class="cw"><table class="cmp">
    @if (array_filter($block['header']))
        <thead><tr>@foreach ($block['header'] as $c => $h)<th @if ($c > 0) data-c="{{ $c }}" @endif>{{ $h }}</th>@endforeach</tr></thead>
    @endif
    <tbody>
        @foreach ($block['rows'] as $row)
            @php($rest = array_slice($row, 1))
            <tr @class(['same' => count($rest) > 1 && count(array_unique(array_map('strtolower', array_map('trim', $rest)))) === 1])>
                @foreach ($row as $c => $v)
                    @if ($c === 0)
                        <td>{{ $v }}</td>
                    @else
                        <td data-c="{{ $c }}" @class(['y' => $isYes($v), 'x' => $isNo($v)])>{{ $isYes($v) ? 'Yes' : ($isNo($v) ? '—' : $v) }}</td>
                    @endif
                @endforeach
            </tr>
        @endforeach
    </tbody>
</table></div>
