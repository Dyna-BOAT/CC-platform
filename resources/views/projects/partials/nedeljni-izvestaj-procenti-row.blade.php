@php
    $cum = $row['cumulative'] ?? [];
    $cumCalc = $row['cumulative_calc'] ?? $cum;
    $cumDisplay = $cum['display'] ?? '—';
    $cumCalcDisplay = $cumCalc['display'] ?? '';
    $id = $row['id'] ?? 0;
    $canEdit = $canEdit ?? false;
@endphp
<tr>
    <td class="ps-4">
        <div>{{ $row['label'] ?? '—' }}</div>
        <div class="d-flex flex-wrap gap-1 mt-1">
            @php $st = $row['status'] ?? 'planirano'; @endphp
            <span class="badge bg-{{ $st === 'zavrseno' ? 'success' : ($st === 'u_toku' ? 'primary' : ($st === 'odlozeno' ? 'secondary' : 'light text-dark border')) }}" style="font-size: 0.65rem;">
                {{ $row['status_label'] ?? ($statusOptions[$st] ?? $st) }}
            </span>
            @if(!empty($row['is_dopunska']))
                <span class="badge bg-info text-dark" style="font-size: 0.65rem;">dopunska</span>
            @endif
            @if(empty($row['include_in_summary']))
                <span class="badge bg-secondary" style="font-size: 0.65rem;" title="Ne ulazi u zbirni procenat">van zbira</span>
            @endif
        </div>
    </td>
    <td class="text-center">
        @if($canEdit)
            <input type="text"
                name="percent_overrides[stavke][{{ $id }}][cumulative]"
                class="form-control form-control-sm text-center {{ !empty($cum['manual']) ? 'border-warning' : '' }}"
                value="{{ $cumDisplay !== '—' ? $cumDisplay : '' }}"
                placeholder="{{ $cumCalcDisplay !== '—' ? 'predlog: '.$cumCalcDisplay : '' }}"
                title="Predlog iz dinamike: {{ $cumCalcDisplay }}">
        @else
            <span class="fw-medium">{{ $cumDisplay }}</span>
        @endif
    </td>
    @foreach($buckets as $bucket)
        @php
            $bk = $bucket['key'] ?? '';
            $val = $row['buckets'][$bk] ?? 0;
            $valCalc = $row['buckets_calc'][$bk] ?? 0;
            $isManual = !empty($row['buckets_manual'][$bk]);
            $displayVal = $val > 0 ? rtrim(rtrim(number_format($val, 1, '.', ''), '0'), '.') : '';
            $placeholderCalc = $valCalc > 0 ? rtrim(rtrim(number_format($valCalc, 1, '.', ''), '0'), '.') : '';
        @endphp
        <td class="text-center">
            @if($canEdit)
                <input type="text"
                    name="percent_overrides[stavke][{{ $id }}][buckets][{{ $bk }}]"
                    class="form-control form-control-sm text-center {{ $isManual ? 'border-warning' : '' }}"
                    value="{{ $displayVal }}"
                    placeholder="{{ $placeholderCalc !== '' ? $placeholderCalc : '—' }}"
                    title="Predlog: {{ $placeholderCalc !== '' ? $placeholderCalc.'%' : '—' }}">
            @else
                {{ $val > 0 ? $displayVal.'%' : '—' }}
            @endif
        </td>
    @endforeach
    <td class="text-center text-nowrap small text-muted">
        {{ ($row['plan_od'] ?? '—').' – '.($row['plan_do'] ?? '—') }}
    </td>
    <td class="text-center text-nowrap small text-muted">
        {{ ($row['real_od'] ?? '—').' – '.($row['real_do'] ?? '—') }}
    </td>
</tr>
