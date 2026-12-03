@php
    $nulta = is_array($nulta ?? null) ? $nulta : [];
    $lineId = (int) ($lineId ?? 0);
    $fiPercent = isset($nulta['fi_percent']) && is_numeric($nulta['fi_percent'])
        ? (float) $nulta['fi_percent']
        : null;
    $fiLabel = $fiPercent === null
        ? 'nije unesen'
        : ('FI '.(abs($fiPercent - round($fiPercent)) < 0.0001
            ? (string) (int) round($fiPercent)
            : rtrim(rtrim(number_format($fiPercent, 2, ',', ''), '0'), ',')).'%');
@endphp
<td data-oc-nulta="fi" class="text-nowrap">
    @if($fiPercent === null)
        <span class="text-muted @if($canAdjustSelectedFi) js-oc-fi-edit @endif"
              @if($canAdjustSelectedFi && $lineId > 0) role="button" tabindex="0" title="Unesi FI % na nultu jediničnu" @endif>{{ $lineId > 0 ? 'nije unesen' : '—' }}</span>
    @else
        <span class="oc-fi-badge js-oc-fi-badge @if($canAdjustSelectedFi && $lineId > 0) js-oc-fi-edit @endif"
              @if($canAdjustSelectedFi && $lineId > 0) role="button" tabindex="0" @endif
              title="FI na nultu jediničnu">{{ $fiLabel }}</span>
    @endif
</td>
@foreach($nultaColumns as $nultaCol)
    @php $kind = $nultaCol['kind'] ?? 'other'; @endphp
    <td data-oc-nulta="{{ $kind }}" @if($kind === 'cena') class="js-oc-nulta-jc" @endif>
        @if($kind === 'jm')
            {{ $nulta['jm'] ?? '—' }}
        @elseif($kind === 'kolicina')
            {{ isset($nulta['kolicina']) && is_numeric($nulta['kolicina']) ? $fmt($nulta['kolicina']) : '—' }}
        @elseif($kind === 'cena')
            <span class="js-oc-nulta-value">{{ isset($nulta['cena']) && is_numeric($nulta['cena']) ? $fmtPrice($nulta['cena']) : '—' }}</span>
        @elseif($kind === 'ukupno')
            <span class="js-oc-nulta-ukupno">{{ isset($nulta['ukupno']) && is_numeric($nulta['ukupno']) ? $fmtPrice($nulta['ukupno']) : '—' }}</span>
        @elseif($kind === 'isporuka')
            {{ trim((string) ($nulta['isporuka'] ?? '')) !== '' ? $nulta['isporuka'] : '—' }}
        @else
            —
        @endif
    </td>
@endforeach
