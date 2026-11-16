@php
    $cmp = $cmp ?? [];
    $hideCommercialData = !empty($hideCommercialData);
    $rows = is_array($cmp['rows'] ?? null) ? $cmp['rows'] : [];
    if ($hideCommercialData) {
        $rows = array_values(array_filter($rows, function ($row) {
            $kind = (string) ($row['kind'] ?? 'ok');
            if ($kind !== 'cena_diff') {
                return true;
            }

            return !empty($row['opis_changed'])
                || !empty($row['qty_diff'])
                || !empty($row['isporuka_diff']);
        }));
    }
    $counts = is_array($cmp['counts'] ?? null) ? $cmp['counts'] : [];
    $sideA = $cmp['side_a']['name'] ?? 'Predmer';
    $sideB = $cmp['side_b']['name'] ?? 'Drugi dokument';
    $fmt = fn ($n) => $n === null || $n === '' ? '—' : number_format((float) $n, 2, ',', '.');
@endphp
@if(! $latest)
    <p class="text-muted mb-0">Pokreni analizu da se uporede pozicije između izabranih dokumenata.</p>
@elseif(in_array($latest->status, ['queued', 'processing'], true) && $rows === [])
    <p class="text-muted mb-0">Analiza je u toku — sačekaj pa osveži za poređenje pozicija.</p>
@elseif($rows === [])
    <p class="mb-0">{{ $cmp['message'] ?? 'Još nema poređenja. Izaberi bar dva dokumenta sa stavkama (Excel predmer / ponuda) i pokreni analizu.' }}</p>
@else
    <p class="small mb-2">{{ $cmp['message'] }}</p>
    <div class="small text-muted mb-2">
        A: <strong>{{ $sideA }}</strong>
        ({{ (int) ($cmp['side_a']['item_count'] ?? 0) }})
        ↔
        B: <strong>{{ $sideB }}</strong>
        ({{ (int) ($cmp['side_b']['item_count'] ?? 0) }})
        · uparivanje po opisu
    </div>
    <div class="d-flex flex-wrap gap-1 mb-3" id="cmp-filters">
        <button type="button" class="btn btn-sm btn-dark" data-cmp-filter="all">Sve ({{ (int) ($counts['total'] ?? count($rows)) }})</button>
        <button type="button" class="btn btn-sm btn-outline-success" data-cmp-filter="unique_b">Nove ({{ (int) ($counts['unique_b'] ?? 0) }})</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-cmp-filter="unique_a">Samo u predmeru ({{ (int) ($counts['unique_a'] ?? 0) }})</button>
        <button type="button" class="btn btn-sm btn-outline-danger" data-cmp-filter="opis">Izmenjen opis ({{ (int) ($counts['opis_changed'] ?? 0) }})</button>
        @if(!$hideCommercialData)
            <button type="button" class="btn btn-sm btn-outline-warning" data-cmp-filter="cena">Δ cena ({{ (int) ($counts['cena_diff'] ?? 0) }})</button>
        @endif
        <button type="button" class="btn btn-sm btn-outline-info" data-cmp-filter="isporuka">Δ isporuka ({{ (int) ($counts['isporuka_diff'] ?? 0) }})</button>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle" id="cmp-table" style="font-size: 0.85rem;">
            <thead class="table-light">
                <tr>
                    <th>Oznaka</th>
                    <th>POZ / šifra</th>
                    <th>Opis</th>
                    <th class="text-end">Kol. A → B</th>
                    @if(!$hideCommercialData)
                        <th class="text-end">Cena A → B</th>
                    @endif
                    <th>Isporuka</th>
                </tr>
            </thead>
            <tbody>
                @foreach($rows as $row)
                    @php
                        $kind = $row['kind'] ?? 'ok';
                        if ($hideCommercialData && $kind === 'cena_diff') {
                            $kind = !empty($row['opis_changed'])
                                ? 'opis_changed'
                                : (!empty($row['qty_diff']) ? 'qty_diff' : 'isporuka_diff');
                        }
                        $filters = [$kind];
                        if (! empty($row['opis_changed'])) {
                            $filters[] = 'opis';
                        }
                        if (! $hideCommercialData && ! empty($row['cena_diff'])) {
                            $filters[] = 'cena';
                        }
                        if (! empty($row['isporuka_diff'])) {
                            $filters[] = 'isporuka';
                        }
                        $badge = match ($kind) {
                            'unique_b' => 'bg-success',
                            'unique_a' => 'bg-secondary',
                            'opis_changed' => 'bg-danger',
                            'cena_diff' => $hideCommercialData ? 'bg-light text-dark' : 'bg-warning text-dark',
                            'isporuka_diff' => 'bg-info text-dark',
                            'qty_diff' => 'bg-warning text-dark',
                            default => 'bg-light text-dark',
                        };
                        $displayLabel = $hideCommercialData
                            ? match ($kind) {
                                'opis_changed' => 'izmenjen opis',
                                'qty_diff' => 'količina',
                                'isporuka_diff' => 'isporuka',
                                default => $row['label'] ?? $kind,
                            }
                            : ($row['label'] ?? $kind);
                    @endphp
                    <tr class="js-cmp-row" data-cmp-kinds="{{ implode(' ', array_unique($filters)) }}">
                        <td>
                            <span class="badge {{ $badge }}">{{ $displayLabel }}</span>
                            @if($kind === 'unique_b')
                                <div class="small fw-semibold text-success">Jedinstvena</div>
                            @endif
                            @if(! empty($row['opis_changed']) && $kind !== 'opis_changed')
                                <div><span class="badge bg-danger">opis</span></div>
                            @endif
                            @if(!$hideCommercialData && ! empty($row['cena_diff']) && $kind !== 'cena_diff')
                                <div><span class="badge bg-warning text-dark">cena</span></div>
                            @endif
                            @if(! empty($row['isporuka_diff']) && $kind !== 'isporuka_diff')
                                <div><span class="badge bg-info text-dark">isporuka</span></div>
                            @endif
                        </td>
                        <td>
                            {{ ($row['poz'] ?? '') !== '' ? $row['poz'] : '—' }}
                            @if(! empty($row['sifra']) && ($row['sifra'] ?? '') !== ($row['poz'] ?? ''))
                                <div class="small text-muted">{{ $row['sifra'] }}</div>
                            @endif
                        </td>
                        <td>{!! $row['opis_diff_html'] ?? e($row['opis_b'] ?? $row['opis_a'] ?? '—') !!}</td>
                        <td class="text-end {{ ! empty($row['qty_diff']) ? 'text-warning fw-semibold' : '' }}">
                            {{ $fmt($row['kolicina_a'] ?? null) }} → {{ $fmt($row['kolicina_b'] ?? null) }}
                        </td>
                        @if(!$hideCommercialData)
                            <td class="text-end {{ ! empty($row['cena_diff']) ? 'fw-semibold' : '' }}">
                                <span class="{{ ! empty($row['cena_diff']) ? 'text-danger' : '' }}">
                                    {{ $fmt($row['cena_a'] ?? null) }} → {{ $fmt($row['cena_b'] ?? null) }}
                                </span>
                            </td>
                        @endif
                        <td class="{{ ! empty($row['isporuka_diff']) ? 'text-danger' : '' }}">
                            @if(($row['isporuka_a'] ?? '') === '' && ($row['isporuka_b'] ?? '') === '')
                                —
                            @elseif(! empty($row['isporuka_diff']))
                                <div class="small"><del>{{ $row['isporuka_a'] ?: '—' }}</del></div>
                                <div>{{ $row['isporuka_b'] ?: '—' }}</div>
                            @else
                                {{ $row['isporuka_b'] ?: $row['isporuka_a'] }}
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="small text-muted mb-0">
        Izmenjen opis: crveni tekst je nov/izmenjen, precrtano je uklonjeno. Nove pozicije su samo u dokumentu B.
        @if(!$hideCommercialData) Δ cena i @endif Δ isporuka su odvojene od opisa.
    </p>
@endif
