@php
    $recapTable = is_array($recapTable ?? null) ? $recapTable : null;
    $recapRows = is_array($recapTable['rows'] ?? null) ? $recapTable['rows'] : [];
    $recapCols = is_array($recapTable['cols'] ?? null) ? $recapTable['cols'] : [];
    $recapCalc = is_array($recapCalc ?? null) ? $recapCalc : [];
    $recapLines = is_array($recapLines ?? null) ? $recapLines : [];
    $offerCols = ! empty($offerCols);
    $offerByExcel = is_array($offerByExcel ?? null) ? $offerByExcel : [];
    $nultaColumns = is_array($nultaColumns ?? null) ? array_values($nultaColumns) : [];
    $showNulta = ! empty($showNulta) && $nultaColumns !== [];
    $offerCenaIndex = isset($offerCenaIndex) && $offerCenaIndex !== '' && $offerCenaIndex !== null ? (int) $offerCenaIndex : null;
    $offerUkupnoIndex = isset($offerUkupnoIndex) && $offerUkupnoIndex !== '' && $offerUkupnoIndex !== null ? (int) $offerUkupnoIndex : null;
    $offerKolIndex = isset($offerKolIndex) && $offerKolIndex !== '' && $offerKolIndex !== null ? (int) $offerKolIndex : null;
    $formulaCellsOnly = ! empty($formulaCellsOnly);
    $allowInsert = ! empty($allowInsert);
    $canWriteOffer = ! empty($canWriteOffer);
    $canAdjustSelectedFi = ! empty($canAdjustSelectedFi);
    $offerBids = ($offerCols && isset($bids)) ? $bids : collect();
    $offerBidColumns = ($offerCols && isset($bidColumns) && is_array($bidColumns)) ? $bidColumns : [];
    $offerHead = $offerCols && $offerBids->isNotEmpty() && $offerBidColumns !== [];
    $offerColCount = 0;
    if ($offerHead) {
        foreach ($offerBids as $__offerBidForCount) {
            $offerColCount += count(\App\Support\PredmerHeaderColumns::forBidDisplay(
                $offerBidColumns,
                $__offerBidForCount->isRucnaKalkulacija()
            ));
        }
    }
    $ocRecapCss = function (array $style): string {
        $css = [];
        if (! empty($style['b'])) {
            $css[] = 'font-weight:700';
        }
        if (! empty($style['i'])) {
            $css[] = 'font-style:italic';
        }
        if (isset($style['sz']) && is_numeric($style['sz'])) {
            $css[] = 'font-size:'.(float) $style['sz'].'pt';
        }
        if (! empty($style['fg'])) {
            $css[] = 'color:#'.substr((string) $style['fg'], 0, 6);
        }
        if (! empty($style['bg'])) {
            $css[] = 'background:#'.substr((string) $style['bg'], 0, 6);
        }
        if (! empty($style['h']) && in_array($style['h'], ['left', 'center', 'right', 'justify'], true)) {
            $css[] = 'text-align:'.$style['h'];
        }
        if (! empty($style['v'])) {
            $vertical = $style['v'] === 'center' ? 'middle' : (string) $style['v'];
            if (in_array($vertical, ['top', 'middle', 'bottom'], true)) {
                $css[] = 'vertical-align:'.$vertical;
            }
        }
        if (! empty($style['wrap'])) {
            $css[] = 'white-space:normal';
        }
        if (! empty($style['bd'])) {
            $css[] = 'border:1px solid #000';
        }

        return implode(';', $css);
    };
@endphp
@if($recapRows !== [])
    @php
        $recapWidth = 0;
        foreach ($recapCols as $colMeta) {
            $recapWidth += is_array($colMeta) ? (int) ($colMeta['w'] ?? 72) : (int) $colMeta;
        }
        if ($recapCols !== []) {
            $recapWidth += 44;
        }
        if ($showNulta) {
            $recapWidth += 72 + count($nultaColumns) * 120;
        }
        $recapWidth += $offerColCount * 120;
    @endphp
    <div class="mt-3">
        @if(($recapHeading ?? 'Rekapitulacija') !== '')
            <div class="small fw-semibold px-2 py-1 bg-light border border-bottom-0">{{ $recapHeading ?? 'Rekapitulacija' }}</div>
        @endif
        <div class="border">
            <table class="oc-recap oc-recap-sheet mb-0" @if($recapWidth > 0) style="width: {{ $recapWidth }}px;" @endif>
                @if($recapCols !== [])
                    <colgroup>
                        <col style="width: 44px">
                        @foreach($recapCols as $colMeta)
                            @php $colWidth = is_array($colMeta) ? (int) ($colMeta['w'] ?? 72) : (int) $colMeta; @endphp
                            <col style="width: {{ $colWidth }}px">
                        @endforeach
                        @if($showNulta)
                            <col style="width: 72px">
                            @foreach($nultaColumns as $nultaCol)
                                <col style="width: 120px">
                            @endforeach
                        @endif
                        @if($offerHead)
                            @foreach($offerBids as $offerBid)
                                @foreach(\App\Support\PredmerHeaderColumns::forBidDisplay($offerBidColumns, $offerBid->isRucnaKalkulacija()) as $offerBidCol)
                                    <col style="width: 120px">
                                @endforeach
                            @endforeach
                        @endif
                    </colgroup>
                    <thead>
                        <tr>
                            <th class="oc-xl-rowhead" @if($offerHead || $showNulta) rowspan="2" @endif></th>
                            @foreach($recapCols as $colMeta)
                                <th @if($offerHead || $showNulta) rowspan="2" @endif>{{ is_array($colMeta) ? ($colMeta['letter'] ?? '') : '' }}</th>
                            @endforeach
                            @if($showNulta)
                                <th rowspan="2" class="text-center" data-oc-nulta-col="fi">FI</th>
                                <th colspan="{{ count($nultaColumns) }}" class="text-center">Nulta kalkulacija</th>
                            @endif
                            @if($offerHead)
                                @foreach($offerBids as $offerBid)
                                    @php
                                        $offerBidColumnsForBid = \App\Support\PredmerHeaderColumns::forBidDisplay($offerBidColumns, $offerBid->isRucnaKalkulacija());
                                    @endphp
                                    <th colspan="{{ max(1, count($offerBidColumnsForBid)) }}" class="text-center" data-bid-col="{{ $offerBid->id }}">
                                        <span class="d-inline-flex align-items-center justify-content-center gap-1">
                                            <span>{{ $offerBid->displayLabel() }}</span>
                                            @include('offer-comparison.partials.bid-diff-icons', ['bid' => $offerBid])
                                            @if(($canEditObrada ?? false) && ! ($izlaznaLocked ?? false))
                                                <button type="button"
                                                        class="btn btn-link btn-sm p-0 text-dark js-oc-stamp"
                                                        data-bid-id="{{ $offerBid->id }}"
                                                        data-bid-rucna="{{ $offerBid->isRucnaKalkulacija() ? '1' : '0' }}"
                                                        data-bid-label="{{ $offerBid->displayLabel() }}"
                                                        title="{{ ! empty($stampedBidIds[(int) $offerBid->id]) ? 'Pečatirano — pregled izbora i procenat izlazne jedinične' : 'Pečat — pregled izbora i procenat izlazne jedinične' }}"
                                                        aria-label="{{ ! empty($stampedBidIds[(int) $offerBid->id]) ? 'Pečat postoji' : 'Pečat, pregled izbora' }}">
                                                    <svg class="oc-stamp-svg {{ ! empty($stampedBidIds[(int) $offerBid->id]) ? 'is-solid' : '' }}" viewBox="0 0 512 512" aria-hidden="true">
                                                        <path d="M312 201.8c0-17.4 9.2-33.2 19.9-47C344.5 138.5 352 118.1 352 96c0-53-43-96-96-96s-96 43-96 96c0 22.1 7.5 42.5 20.1 58.8c10.7 13.8 19.9 29.6 19.9 47c0 29.9-24.3 54.2-54.2 54.2H112C50.1 256 0 306.1 0 368c0 20.9 13.4 38.7 32 45.3V464c0 26.5 21.5 48 48 48H432c26.5 0 48-21.5 48-48V413.3c18.6-6.6 32-24.4 32-45.3c0-61.9-50.1-112-112-112H366.2c-29.9 0-54.2-24.3-54.2-54.2zM416 416v32H96V416H416z"/>
                                                    </svg>
                                                </button>
                                            @endif
                                        </span>
                                        @if($offerBid->isRucnaKalkulacija())
                                            <div><span class="badge text-bg-dark">Ručna kalkulacija</span></div>
                                        @endif
                                    </th>
                                @endforeach
                            @endif
                        </tr>
                        @if($offerHead || $showNulta)
                            <tr>
                                @if($showNulta)
                                    @foreach($nultaColumns as $nultaCol)
                                        <th data-oc-nulta-col="{{ $nultaCol['kind'] ?? 'other' }}">{{ $nultaCol['label'] ?? '' }}</th>
                                    @endforeach
                                @endif
                                @if($offerHead)
                                @foreach($offerBids as $offerBid)
                                    @foreach(\App\Support\PredmerHeaderColumns::forBidDisplay($offerBidColumns, $offerBid->isRucnaKalkulacija()) as $offerBidCol)
                                        <th data-bid-col="{{ $offerBid->id }}">{{ $offerBidCol['label'] }}</th>
                                    @endforeach
                                @endforeach
                                @endif
                            </tr>
                        @endif
                    </thead>
                @endif
                <tbody>
                    @foreach($recapRows as $recapRow)
                        @php
                            $excelRow = (int) ($recapRow['excel_row'] ?? 0);
                            $lineId = (int) ($recapLines[$excelRow] ?? 0);
                            $calculated = is_array($recapCalc[$excelRow] ?? null) ? $recapCalc[$excelRow] : [];
                            $cells = is_array($recapRow['cells'] ?? null) ? $recapRow['cells'] : [];
                            $offer = is_array($offerByExcel[$excelRow] ?? null) ? $offerByExcel[$excelRow] : null;
                        @endphp
                        <tr class="{{ $lineId > 0 ? 'js-cmp-row' : '' }}{{ is_array($offer) && (! empty($offer['selected_bid']) || ! empty($offer['selected_rad']) || ! empty($offer['selected_mat'])) ? ' oc-row-selected-price' : '' }}"
                            @if($lineId > 0) data-line-id="{{ $lineId }}" @endif
                            @if(is_array($offer))
                                data-oc-sifra="{{ trim((string) (($offer['row']['sifra'] ?? '') !== '' ? $offer['row']['sifra'] : ($offer['row']['redni_broj'] ?? ''))) }}"
                                data-oc-opis="{{ \Illuminate\Support\Str::limit(trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) ($offer['row']['opis_html'] ?? $offer['row']['opis'] ?? '')))), 140) }}"
                                data-oc-kolicina="{{ ($offer['row']['formula_kolicina'] ?? $offer['row']['predmer_kolicina'] ?? '') !== '' && ($offer['row']['formula_kolicina'] ?? $offer['row']['predmer_kolicina'] ?? null) !== null ? ($offer['row']['formula_kolicina'] ?? $offer['row']['predmer_kolicina']) : '' }}"
                            @endif
                            @if(is_array($offer))
                                data-cmp-kinds="{{ $offer['cmp_kinds'] ?? '' }}"
                                data-in-predmer="{{ ! empty($offer['row']['in_predmer']) ? '1' : '0' }}"
                                data-nije-pozicija="{{ ! empty($offer['row']['nije_pozicija']) ? '1' : '0' }}"
                                data-van-obrade="{{ ! empty($offer['row']['van_obrade']) ? '1' : '0' }}"
                                data-selected-bid="{{ $offer['selected_bid'] ?? '' }}"
                                data-selected-rad="{{ $offer['selected_rad'] ?? '' }}"
                                data-selected-mat="{{ $offer['selected_mat'] ?? '' }}"
                                data-izmena-puna="{{ (int) ($offer['izmena']['puna'] ?? 0) ?: '' }}"
                                data-izmena-rad="{{ (int) ($offer['izmena']['rad'] ?? 0) ?: '' }}"
                                data-izmena-materijal="{{ (int) ($offer['izmena']['materijal'] ?? 0) ?: '' }}"
                                data-applied-fi="{{ $offer['nulta']['fi_percent'] ?? '' }}"
                                data-nulta-cena="{{ $offer['nulta']['cena'] ?? '' }}"
                                data-oc-kolicina="{{ $offer['nulta']['kolicina'] ?? '' }}"
                                data-predmer-file="{{ ($offer['file'] ?? '') !== '' ? $offer['file'] : '__other__' }}"
                                data-source-sheet="{{ $offer['sheet'] ?? '' }}"
                            @endif>
                            <th class="oc-xl-rowhead">
                                @if($allowInsert && $lineId > 0)
                                    <button type="button" class="oc-insert-below js-oc-insert-after" data-line-id="{{ $lineId }}" title="Ubaci naknadnu poziciju odmah ispod ovog reda" aria-label="Ubaci naknadnu poziciju ispod">+</button>
                                @endif
                                {{ $excelRow > 0 ? $excelRow : '' }}
                            </th>
                            @foreach($cells as $cellIndex => $cell)
                                @if(! empty($cell['skip']))
                                    @continue
                                @endif
                                @php
                                    $style = is_array($cell['style'] ?? null) ? $cell['style'] : [];
                                    $formula = is_string($cell['formula'] ?? null) ? ltrim($cell['formula']) : '';
                                    if ($formula === '' && is_string($cell['f'] ?? null)) {
                                        $formula = ltrim($cell['f']);
                                    }
                                    if ($formula !== '' && ! str_starts_with($formula, '=')) {
                                        $formula = '='.$formula;
                                    }
                                    $text = is_scalar($cell['t'] ?? null) ? (string) $cell['t'] : '';
                                    $originalEntered = trim($text);
                                    $gridIndex = isset($cell['i']) ? (int) $cell['i'] : (int) $cellIndex;
                                    $address = is_string($cell['a'] ?? null) ? $cell['a'] : '';
                                    if ($address === '' && $excelRow > 0) {
                                        try {
                                            $address = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($gridIndex + 1).$excelRow;
                                        } catch (\Throwable) {
                                            $address = '';
                                        }
                                    }
                                    $calcRaw = $calculated[$gridIndex] ?? '';
                                    if ($address !== '' && ($calcRaw === '' || $calcRaw === null || (is_numeric($calcRaw) && abs((float) $calcRaw) < 0.0000001))) {
                                        try {
                                            $addressColumn = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString(
                                                preg_replace('/\d+$/', '', $address) ?: 'A'
                                            ) - 1;
                                            $addressCalc = $calculated[$addressColumn] ?? '';
                                            if (is_numeric($addressCalc) && abs((float) $addressCalc) >= 0.0000001) {
                                                $calcRaw = $addressCalc;
                                            }
                                        } catch (\Throwable) {
                                        }
                                    }
                                    $formatCode = is_string($style['nf'] ?? null) ? $style['nf'] : '';
                                    $isTotalColumn = $offerUkupnoIndex !== null && $gridIndex === $offerUkupnoIndex;
                                    $keepImportedFormat = $formula === '' && ! is_numeric($calcRaw) && $formatCode === '' && \App\Support\PredmerSifra::isCellCode($text);
                                    $spacedCode = \App\Support\PredmerSifra::isSpacedCode($text);
                                    $calcIsZero = is_numeric($calcRaw) && abs((float) $calcRaw) < 0.0000001;
                                    $importedParsed = \App\Support\LocalizedNumber::parse($text);
                                    $importedNonZero = $importedParsed !== null && abs($importedParsed) >= 0.0000001 && ! $spacedCode;
                                    $paintFormula = ! $spacedCode && is_numeric($calcRaw) && ! $calcIsZero && ! ($formulaCellsOnly && $calcIsZero && $importedNonZero) && (
                                        $formulaCellsOnly
                                            ? ($formula !== '' || ! $calcIsZero)
                                            : ($formula !== '' || $isTotalColumn || (! $keepImportedFormat && ! \App\Support\PredmerSifra::isCellCode($text)))
                                    );
                                    if ($paintFormula) {
                                        $text = $formatCode !== ''
                                            ? \PhpOffice\PhpSpreadsheet\Style\NumberFormat::toFormattedString((float) $calcRaw, $formatCode)
                                            : $fmtPrice((float) $calcRaw);
                                    }
                                    $textIsZero = trim($text) === '' || preg_match('/^0+(?:[.,]0+)?$/', str_replace(["\xc2\xa0", ' '], '', trim($text))) === 1;
                                    if ($formulaCellsOnly && $textIsZero && str_contains($formula, '!') && is_array($crossSheetLookup ?? null)) {
                                        $linkedAmount = \App\Support\ExcelSheetCopy::amountForFormula(
                                            $formula,
                                            (int) ($gridIndex + 1),
                                            (string) ($crossSheetLookup['file'] ?? ''),
                                            is_array($crossSheetLookup['sheets'] ?? null) ? $crossSheetLookup['sheets'] : [],
                                            is_array($crossSheetLookup['formulas'] ?? null) ? $crossSheetLookup['formulas'] : [],
                                            is_array($crossSheetLookup['calculated'] ?? null) ? $crossSheetLookup['calculated'] : []
                                        );
                                        if ($linkedAmount !== null) {
                                            $text = number_format($linkedAmount, 2, ',', '.');
                                        }
                                    }
                                    $hover = $address;
                                    if ($formula !== '') {
                                        $hover = trim($address.' — '.$formula);
                                    }
                                    $sumMark = preg_match('/\bSUM(?:IF)?\s*\(/i', $formula) === 1 ? $formula : '';
                                    $isUnitPrice = ! $formulaCellsOnly && $formula === '' && ! $isTotalColumn && $offerCenaIndex !== null && $gridIndex === $offerCenaIndex;
                                    $isKolCell = ! $formulaCellsOnly && $offerKolIndex !== null && $gridIndex === $offerKolIndex;
                                    $unitOriginal = $text;
                                    $cellOriginal = $text;
                                    $unitFilled = false;
                                    if ($isUnitPrice && is_array($offer) && is_string($offer['cena_fill'] ?? null) && $offer['cena_fill'] !== '') {
                                        $text = $offer['cena_fill'];
                                        $unitFilled = true;
                                    }
                                    $offerFi = is_array($offer) && isset($offer['applied_fi']) && is_numeric($offer['applied_fi'])
                                        ? (float) $offer['applied_fi']
                                        : null;
                                    $offerFiLabel = null;
                                    if ($unitFilled && $offerFi !== null) {
                                        $offerFiLabel = abs($offerFi - round($offerFi)) < 0.0001
                                            ? (string) (int) round($offerFi)
                                            : rtrim(rtrim(number_format($offerFi, 2, ',', ''), '0'), ',');
                                    }
                                    $hasOriginalValue = $originalEntered !== '' && $formula === '';
                                    $canEditPredmerCell = $canWriteOffer && ! $formulaCellsOnly && $lineId > 0 && (is_array($offer) || $hasOriginalValue);
                                    $predmerMatchKey = is_array($offer) ? trim((string) ($offer['match_key'] ?? '')) : '';
                                    if ($predmerMatchKey === '' && $lineId > 0) {
                                        $predmerMatchKey = 'line:'.$lineId;
                                    }
                                    $predmerNotes = is_array($offer['notes'] ?? null) ? $offer['notes'] : [];
                                    $predmerCellKey = 'g:'.$gridIndex;
                                    $predmerNote = $predmerNotes[$predmerCellKey] ?? null;
                                    $predmerNoteText = is_array($predmerNote) ? trim((string) ($predmerNote['text'] ?? '')) : '';
                                    $predmerHasIzmena = $predmerNoteText !== '';
                                    $predmerKind = $isUnitPrice ? 'cena' : ($isTotalColumn ? 'ukupno' : ($isKolCell ? 'kolicina' : null));
                                    $canOpenFiOnCell = $isUnitPrice && $canAdjustSelectedFi && is_array($offer) && (
                                        ! empty($offer['selected_bid']) || ! empty($offer['selected_rad']) || ! empty($offer['selected_mat'])
                                    );
                                @endphp
                                <td class="{{ $predmerHasIzmena && ! $isUnitPrice && ! $isTotalColumn ? 'oc-cell-has-izmena' : '' }} {{ $isUnitPrice ? 'js-oc-pick oc-pick-predmer' : '' }}"
                                    data-oc-col="g-{{ $gridIndex }}"
                                    @if($hover !== '') title="{{ $hover }}" @endif
                                    @if($address !== '') data-oc-addr="{{ $address }}" @endif
                                    @if($sumMark !== '') data-oc-sum="{{ $sumMark }}" @endif
                                    @if((int) ($cell['rs'] ?? 1) > 1 && empty($recapRow['inserts'])) rowspan="{{ (int) $cell['rs'] }}" @endif
                                    @if((int) ($cell['cs'] ?? 1) > 1) colspan="{{ (int) $cell['cs'] }}" @endif
                                    @if($ocRecapCss($style) !== '') style="{{ $ocRecapCss($style) }}" @endif
                                    @if($isUnitPrice) data-bid-id="" @endif>
                                    @if($canEditPredmerCell)
                                        @include('offer-comparison.partials.cell-note', [
                                            'matchKey' => $predmerMatchKey,
                                            'cellKey' => $predmerCellKey,
                                            'note' => $predmerNote,
                                            'canWrite' => true,
                                            'fiEdit' => $canOpenFiOnCell,
                                            'showOriginalAndIzmena' => (! $isUnitPrice && ! $isTotalColumn),
                                            'forceSingleLine' => $isKolCell,
                                        ])
                                    @endif
                                    @if($predmerHasIzmena && ! $isUnitPrice && ! $isTotalColumn)
                                        <span class="oc-cell-original-label">Original</span>
                                    @endif
                                    <span class="js-oc-cell-value {{ $isUnitPrice ? 'js-oc-pick-value' : '' }}"
                                          data-oc-original="{{ $isUnitPrice ? $unitOriginal : $cellOriginal }}"
                                          @if($predmerKind) data-oc-predmer-kind="{{ $predmerKind }}" @endif
                                          @if($hover !== '') title="{{ $hover }}" @endif>{{ $text }}</span>
                                    @if($formulaCellsOnly && $hover !== '' && ($formula !== '' || preg_match('/^-?\d+(?:[.,]\d+)?$/', str_replace(["\xc2\xa0", ' '], '', trim($text))) === 1))
                                        <div class="oc-xl-formula">{{ $hover }}</div>
                                    @endif
                                </td>
                            @endforeach
                            @if($showNulta)
                                @include('offer-comparison.partials.nulta-cells', [
                                    'nulta' => is_array($offer['nulta'] ?? null) ? $offer['nulta'] : [],
                                    'nultaColumns' => $nultaColumns,
                                    'lineId' => $lineId,
                                    'canAdjustSelectedFi' => $canAdjustSelectedFi,
                                ])
                            @endif
                            @if($offerHead)
                                @if(is_array($offer))
                                    @include('offer-comparison.partials.bid-cells', [
                                        'row' => $offer['row'],
                                        'rowNotes' => $offer['notes'] ?? [],
                                        'matchKey' => $offer['match_key'] ?? '',
                                        'selectedBid' => $offer['selected_bid'] ?? null,
                                        'selectedRad' => $offer['selected_rad'] ?? null,
                                        'selectedMat' => $offer['selected_mat'] ?? null,
                                        'izmenaPicks' => is_array($offer['izmena'] ?? null) ? $offer['izmena'] : [],
                                        'canWriteCell' => $canWriteOffer ?? false,
                                        'appliedFi' => $offer['applied_fi'] ?? null,
                                        'fiBadgeLabel' => $offerFiLabel,
                                    ])
                                @else
                                    <td class="oc-offer-cell" colspan="{{ $offerColCount }}"></td>
                                @endif
                            @endif
                        </tr>
                        @foreach(is_array($recapRow['inserts'] ?? null) ? $recapRow['inserts'] : [] as $insert)
                            @php
                                $insertLineId = (int) ($insert['line_id'] ?? 0);
                                $insertCells = is_array($insert['cells'] ?? null) ? $insert['cells'] : [];
                                $insertOffer = is_array($insert['offer'] ?? null) ? $insert['offer'] : null;
                            @endphp
                            <tr class="js-cmp-row oc-naknadni-inline{{ is_array($insertOffer) && (! empty($insertOffer['selected_bid']) || ! empty($insertOffer['selected_rad']) || ! empty($insertOffer['selected_mat'])) ? ' oc-row-selected-price' : '' }}"
                                @if($insertLineId > 0) data-line-id="{{ $insertLineId }}" @endif
                                data-cmp-kinds="naknadni"
                                @if(is_array($insertOffer))
                                    data-oc-sifra="{{ trim((string) (($insertOffer['row']['sifra'] ?? '') !== '' ? $insertOffer['row']['sifra'] : ($insertOffer['row']['redni_broj'] ?? ''))) }}"
                                    data-oc-opis="{{ \Illuminate\Support\Str::limit(trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) ($insertOffer['row']['opis_html'] ?? $insertOffer['row']['opis'] ?? '')))), 140) }}"
                                    data-oc-kolicina="{{ ($insertOffer['row']['formula_kolicina'] ?? $insertOffer['row']['predmer_kolicina'] ?? '') !== '' && ($insertOffer['row']['formula_kolicina'] ?? $insertOffer['row']['predmer_kolicina'] ?? null) !== null ? ($insertOffer['row']['formula_kolicina'] ?? $insertOffer['row']['predmer_kolicina']) : '' }}"
                                @endif
                                @if(is_array($insertOffer))
                                    data-selected-bid="{{ $insertOffer['selected_bid'] ?? '' }}"
                                    data-selected-rad="{{ $insertOffer['selected_rad'] ?? '' }}"
                                    data-selected-mat="{{ $insertOffer['selected_mat'] ?? '' }}"
                                    data-izmena-puna="{{ (int) ($insertOffer['izmena']['puna'] ?? 0) ?: '' }}"
                                    data-izmena-rad="{{ (int) ($insertOffer['izmena']['rad'] ?? 0) ?: '' }}"
                                    data-izmena-materijal="{{ (int) ($insertOffer['izmena']['materijal'] ?? 0) ?: '' }}"
                                    data-applied-fi="{{ $insertOffer['nulta']['fi_percent'] ?? '' }}"
                                    data-nulta-cena="{{ $insertOffer['nulta']['cena'] ?? '' }}"
                                    data-oc-kolicina="{{ $insertOffer['nulta']['kolicina'] ?? '' }}"
                                    data-predmer-file="{{ ($insertOffer['file'] ?? '') !== '' ? $insertOffer['file'] : '__other__' }}"
                                    data-source-sheet="{{ $insertOffer['sheet'] ?? '' }}"
                                @endif>
                                <th class="oc-xl-rowhead">
                                    @if($allowInsert && $insertLineId > 0)
                                        <button type="button" class="oc-insert-below js-oc-insert-after" data-line-id="{{ $insertLineId }}" title="Ubaci naknadnu poziciju odmah ispod ovog reda" aria-label="Ubaci naknadnu poziciju ispod">+</button>
                                    @endif
                                    <span class="oc-naknadni-mark">N</span>
                                    {{ $excelRow > 0 ? $excelRow : '' }}
                                </th>
                                @foreach($insertCells as $insertCell)
                                    @if(! empty($insertCell['skip']))
                                        @continue
                                    @endif
                                    @php
                                        $insertIndex = (int) ($insertCell['i'] ?? 0);
                                        $insertOriginal = is_scalar($insertCell['t'] ?? null) ? (string) $insertCell['t'] : '';
                                        $insertText = $insertOriginal;
                                        $insertIsUnit = ! $formulaCellsOnly && $offerCenaIndex !== null && $insertIndex === $offerCenaIndex;
                                        $insertIsKol = ! $formulaCellsOnly && $offerKolIndex !== null && $insertIndex === $offerKolIndex;
                                        $insertIsTotal = ! $formulaCellsOnly && $offerUkupnoIndex !== null && $insertIndex === $offerUkupnoIndex;
                                        if ($insertIsUnit && is_array($insertOffer) && is_string($insertOffer['cena_fill'] ?? null) && $insertOffer['cena_fill'] !== '') {
                                            $insertText = $insertOffer['cena_fill'];
                                        }
                                        $insertHasOriginal = trim($insertOriginal) !== '';
                                        $insertCanEdit = $canWriteOffer && ! $formulaCellsOnly && $insertLineId > 0 && (is_array($insertOffer) || $insertHasOriginal);
                                        $insertMatchKey = is_array($insertOffer) ? trim((string) ($insertOffer['match_key'] ?? '')) : '';
                                        if ($insertMatchKey === '' && $insertLineId > 0) {
                                            $insertMatchKey = 'line:'.$insertLineId;
                                        }
                                        $insertNotes = is_array($insertOffer['notes'] ?? null) ? $insertOffer['notes'] : [];
                                        $insertCellKey = 'g:'.$insertIndex;
                                        $insertNote = $insertNotes[$insertCellKey] ?? null;
                                        $insertNoteText = is_array($insertNote) ? trim((string) ($insertNote['text'] ?? '')) : '';
                                        $insertHasIzmena = $insertNoteText !== '';
                                        $insertKind = $insertIsUnit ? 'cena' : ($insertIsTotal ? 'ukupno' : ($insertIsKol ? 'kolicina' : null));
                                        $insertFiEdit = $insertIsUnit && $canAdjustSelectedFi && is_array($insertOffer) && (
                                            ! empty($insertOffer['selected_bid']) || ! empty($insertOffer['selected_rad']) || ! empty($insertOffer['selected_mat'])
                                        );
                                    @endphp
                                    <td class="{{ $insertHasIzmena && ! $insertIsUnit && ! $insertIsTotal ? 'oc-cell-has-izmena' : '' }}"
                                        data-oc-col="g-{{ $insertIndex }}"
                                        @if((int) ($insertCell['cs'] ?? 1) > 1) colspan="{{ (int) $insertCell['cs'] }}" @endif>
                                        @if($insertCanEdit)
                                            @include('offer-comparison.partials.cell-note', [
                                                'matchKey' => $insertMatchKey,
                                                'cellKey' => $insertCellKey,
                                                'note' => $insertNote,
                                                'canWrite' => true,
                                                'fiEdit' => $insertFiEdit,
                                                'showOriginalAndIzmena' => (! $insertIsUnit && ! $insertIsTotal),
                                                'forceSingleLine' => $insertIsKol,
                                            ])
                                        @endif
                                        @if($insertHasIzmena && ! $insertIsUnit && ! $insertIsTotal)
                                            <span class="oc-cell-original-label">Original</span>
                                        @endif
                                        <span class="js-oc-cell-value {{ $insertIsUnit ? 'js-oc-pick-value' : '' }}"
                                              data-oc-original="{{ $insertOriginal }}"
                                              @if($insertKind) data-oc-predmer-kind="{{ $insertKind }}" @endif>{{ $insertText }}</span>
                                    </td>
                                @endforeach
                                @if($showNulta)
                                    @include('offer-comparison.partials.nulta-cells', [
                                              'nulta' => is_array($insertOffer['nulta'] ?? null) ? $insertOffer['nulta'] : [],
                                              'nultaColumns' => $nultaColumns,
                                              'lineId' => $insertLineId,
                                              'canAdjustSelectedFi' => $canAdjustSelectedFi,
                                    ])
                                @endif
                                @if($offerHead)
                                    @if(is_array($insertOffer))
                                        @php
                                            $insertFi = isset($insertOffer['applied_fi']) && is_numeric($insertOffer['applied_fi'])
                                                ? (float) $insertOffer['applied_fi']
                                                : null;
                                            $insertFiLabel = null;
                                            if ($insertFi !== null && (
                                                ! empty($insertOffer['selected_bid'])
                                                || ! empty($insertOffer['selected_rad'])
                                                || ! empty($insertOffer['selected_mat'])
                                            )) {
                                                $insertFiLabel = abs($insertFi - round($insertFi)) < 0.0001
                                                    ? (string) (int) round($insertFi)
                                                    : rtrim(rtrim(number_format($insertFi, 2, ',', ''), '0'), ',');
                                            }
                                        @endphp
                                        @include('offer-comparison.partials.bid-cells', [
                                            'row' => $insertOffer['row'],
                                            'rowNotes' => $insertOffer['notes'] ?? [],
                                            'matchKey' => $insertOffer['match_key'] ?? '',
                                            'selectedBid' => $insertOffer['selected_bid'] ?? null,
                                            'selectedRad' => $insertOffer['selected_rad'] ?? null,
                                            'selectedMat' => $insertOffer['selected_mat'] ?? null,
                                            'izmenaPicks' => is_array($insertOffer['izmena'] ?? null) ? $insertOffer['izmena'] : [],
                                            'canWriteCell' => $canWriteOffer ?? false,
                                            'appliedFi' => $insertOffer['applied_fi'] ?? null,
                                            'fiBadgeLabel' => $insertFiLabel,
                                        ])
                                    @else
                                        <td class="oc-offer-cell" colspan="{{ $offerColCount }}"></td>
                                    @endif
                                @endif
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
