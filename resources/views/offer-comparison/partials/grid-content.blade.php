@php
    $bids = $comparison->bids;
    $bidLabels = [];
    foreach ($bids as $bidLabelModel) {
        $bidLabels[(int) $bidLabelModel->id] = $bidLabelModel->displayLabel();
    }
    $rows = $diff['rows'] ?? [];
    $counts = $diff['counts'] ?? [];
    $missingMaterijalCount = (int) ($diff['missing_materijal_count'] ?? ($counts['fali_materijal'] ?? 0));
    $fmt = fn ($n) => $n === null || $n === '' ? '—' : number_format((float) $n, 2, ',', '.');
    $priceFormat = \App\Support\OfferPriceFormat::normalize($priceFormat ?? ($comparison->meta['price_format'] ?? null));
    $fmtPrice = fn ($n) => \App\Support\OfferPriceFormat::format($n, $priceFormat);
    $composed = $composed ?? ['total' => 0, 'selected_count' => 0, 'line_count' => count($rows), 'included_count' => 0];
    $selectUrlTpl = url('/poredjenje-ponuda/'.$comparison->id.'/linija/__LINE__/izbor');
    $bidDiffInfo = [];
    $bidDiffLines = [];
    foreach ($bids as $bid) {
        $bidDiffInfo[(int) $bid->id] = ['missing' => 0, 'added' => 0, 'opis' => 0, 'cena' => 0, 'qty' => 0];
        $bidDiffLines[(int) $bid->id] = ['missing' => [], 'added' => [], 'opis' => [], 'cena' => [], 'qty' => []];
    }
    foreach ($rows as $diffRow) {
        if (! is_array($diffRow)) {
            continue;
        }
        $inPredmer = ! empty($diffRow['in_predmer']);
        $diffLineId = (int) ($diffRow['line_id'] ?? 0);
        $cellsByBid = is_array($diffRow['bids'] ?? null) ? $diffRow['bids'] : [];
        foreach ($bidDiffInfo as $bidId => $_) {
            $cell = $cellsByBid[$bidId] ?? $cellsByBid[(string) $bidId] ?? null;
            if (! is_array($cell)) {
                if ($inPredmer) {
                    $bidDiffInfo[$bidId]['missing']++;
                    if ($diffLineId > 0) {
                        $bidDiffLines[$bidId]['missing'][] = $diffLineId;
                    }
                }
                continue;
            }
            foreach (['missing' => 'missing', 'added' => 'added', 'opis_changed' => 'opis', 'cena_diff' => 'cena', 'qty_diff' => 'qty'] as $field => $kind) {
                if (($kind === 'missing' && $inPredmer && ! empty($cell[$field]))
                    || ($kind !== 'missing' && ! empty($cell[$field]))) {
                    $bidDiffInfo[$bidId][$kind]++;
                    if ($diffLineId > 0) {
                        $bidDiffLines[$bidId][$kind][] = $diffLineId;
                    }
                }
            }
        }
    }
    $formulaForGrid = is_array($comparison->meta['price_formula'] ?? null) ? $comparison->meta['price_formula'] : [];
    $formulaJedinicna = trim((string) ($formulaJedinicna ?? ($formulaForGrid['jedinicna'] ?? '')));
    $formulaKolicina = trim((string) ($formulaKolicina ?? ($formulaForGrid['kolicina'] ?? '')));
    $formulaUkupno = trim((string) ($formulaUkupno ?? ($formulaForGrid['ukupno'] ?? '')));
@endphp

            @php
                $excelGrids = is_array($comparison->meta['excel_grids'] ?? null) ? $comparison->meta['excel_grids'] : [];
                $formulaForGrid = is_array($comparison->meta['price_formula'] ?? null) ? $comparison->meta['price_formula'] : [];
                $formulaOpisLabel = trim((string) ($formulaForGrid['opis'] ?? ''));
                $formulaJcLabel = trim((string) ($formulaJedinicna ?? ($formulaForGrid['jedinicna'] ?? '')));
                $formulaKolLabel = trim((string) ($formulaKolicina ?? ($formulaForGrid['kolicina'] ?? '')));
                $formulaUkLabel = trim((string) ($formulaUkupno ?? ($formulaForGrid['ukupno'] ?? '')));
                if ($formulaUkLabel === 'jedinicna_x_kolicina') {
                    $formulaUkLabel = '';
                }
                $ocHeaderNorm = function ($label): string {
                    if (is_array($label)) {
                        $parts = [];
                        array_walk_recursive($label, function ($item) use (&$parts) {
                            if (is_string($item) || is_numeric($item)) {
                                $text = trim((string) $item);
                                if ($text !== '') {
                                    $parts[] = $text;
                                }
                            }
                        });
                        $label = trim(implode(' ', $parts));
                    }
                    $text = is_string($label) || is_numeric($label) ? trim((string) $label) : '';
                    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

                    return $text === '' ? '' : \Illuminate\Support\Str::slug(mb_strtolower($text), '_');
                };
                $ocIndexByLabel = function (array $headers, string $wanted) use ($ocHeaderNorm): ?int {
                    $wantedNorm = $ocHeaderNorm($wanted);
                    if ($wantedNorm === '') {
                        return null;
                    }
                    foreach ($headers as $index => $header) {
                        if ($ocHeaderNorm($header) === $wantedNorm) {
                            return (int) $index;
                        }
                    }

                    return null;
                };
                $sheetBlocks = [];
                if ($excelGrids !== []) {
                    foreach ($rows as $gridRow) {
                        $gridKey = trim((string) ($gridRow['source_file'] ?? '')).'||'.trim((string) ($gridRow['source_sheet'] ?? ''));
                        if (! isset($sheetBlocks[$gridKey])) {
                            $gridMeta = $excelGrids[$gridKey] ?? null;
                            $savedCols = is_array($comparison->meta['value_columns'][$gridKey] ?? null) ? $comparison->meta['value_columns'][$gridKey] : null;
                            $rawHeaders = is_array($gridMeta['headers'] ?? null) ? $gridMeta['headers'] : [];
                            $flatHeaders = [];
                            foreach ($rawHeaders as $rawHeader) {
                                if (is_array($rawHeader)) {
                                    $parts = [];
                                    array_walk_recursive($rawHeader, function ($item) use (&$parts) {
                                        if (is_string($item) || is_numeric($item)) {
                                            $text = trim((string) $item);
                                            if ($text !== '') {
                                                $parts[] = $text;
                                            }
                                        }
                                    });
                                    $flatHeaders[] = trim(implode(' ', $parts));
                                } else {
                                    $flatHeaders[] = is_string($rawHeader) || is_numeric($rawHeader) ? trim((string) $rawHeader) : '';
                                }
                            }
                            $cenaIndex = is_array($savedCols) && array_key_exists('cena', $savedCols) ? $savedCols['cena'] : ($gridMeta['cena_index'] ?? null);
                            $kolicinaIndex = is_array($savedCols) && array_key_exists('kolicina', $savedCols) ? $savedCols['kolicina'] : null;
                            $ukupnoIndex = is_array($savedCols) && array_key_exists('ukupno', $savedCols) ? $savedCols['ukupno'] : ($gridMeta['ukupno_index'] ?? null);
                            $cenaIndexes = [];
                            if (is_array($savedCols) && isset($savedCols['cena_indexes']) && is_array($savedCols['cena_indexes'])) {
                                $cenaIndexes = array_map('intval', $savedCols['cena_indexes']);
                            }
                            if ($cenaIndex !== null && $cenaIndex !== '') {
                                $cenaIndexes[] = (int) $cenaIndex;
                            }
                            $cenaIndexes = array_values(array_unique($cenaIndexes));
                            $explicitCols = is_array($savedCols['explicit'] ?? null) ? $savedCols['explicit'] : [];
                            $formulaJcIndex = $ocIndexByLabel($flatHeaders, $formulaJcLabel);
                            $formulaKolIndex = $ocIndexByLabel($flatHeaders, $formulaKolLabel);
                            $formulaUkIndex = $ocIndexByLabel($flatHeaders, $formulaUkLabel);
                            if (! in_array('cena', $explicitCols, true) && $formulaJcIndex !== null) {
                                $cenaIndex = $formulaJcIndex;
                            }
                            if (! in_array('kolicina', $explicitCols, true) && $formulaKolIndex !== null) {
                                $kolicinaIndex = $formulaKolIndex;
                            }
                            if (! in_array('ukupno', $explicitCols, true) && $formulaUkIndex !== null) {
                                $ukupnoIndex = $formulaUkIndex;
                            }
                            $jmIndex = is_array($savedCols) && ($savedCols['jm'] ?? null) !== null && ($savedCols['jm'] ?? '') !== ''
                                ? (int) $savedCols['jm']
                                : null;
                            $cenaRadIndex = is_array($savedCols) && ($savedCols['cena_rad'] ?? null) !== null && ($savedCols['cena_rad'] ?? '') !== ''
                                ? (int) $savedCols['cena_rad']
                                : null;
                            $cenaMatIndex = is_array($savedCols) && ($savedCols['cena_materijal'] ?? null) !== null && ($savedCols['cena_materijal'] ?? '') !== ''
                                ? (int) $savedCols['cena_materijal']
                                : null;
                            $ocKindIndex = function (array $headers, string $kind): ?int {
                                foreach ($headers as $hi => $hLabel) {
                                    if (\App\Support\PredmerHeaderColumns::kind(\App\Support\PredmerHeaderColumns::scalarLabel($hLabel)) === $kind) {
                                        return (int) $hi;
                                    }
                                }

                                return null;
                            };
                            if ($jmIndex === null) {
                                $jmIndex = $ocKindIndex($flatHeaders, 'jm');
                            }
                            if ($cenaRadIndex === null) {
                                $cenaRadIndex = $ocKindIndex($flatHeaders, 'cena_rad');
                            }
                            if ($cenaMatIndex === null) {
                                $cenaMatIndex = $ocKindIndex($flatHeaders, 'cena_materijal');
                            }
                            if ($cenaIndex === null || $cenaIndex === '') {
                                $cenaIndex = $ocKindIndex($flatHeaders, 'cena');
                            }
                            // Sačuvana „cena” ne sme biti JM.
                            if ($cenaIndex !== null && $cenaIndex !== '' && $jmIndex !== null && (int) $cenaIndex === (int) $jmIndex) {
                                $cenaIndex = null;
                            }
                            if ($kolicinaIndex === null || $kolicinaIndex === '') {
                                $kolicinaIndex = $ocKindIndex($flatHeaders, 'kolicina');
                            }
                            if ($ukupnoIndex === null || $ukupnoIndex === '') {
                                $ukupnoIndex = $ocKindIndex($flatHeaders, 'ukupno');
                            }
                            $opisIndex = is_array($savedCols) && ($savedCols['opis'] ?? null) !== null && ($savedCols['opis'] ?? '') !== ''
                                ? (int) $savedCols['opis']
                                : null;
                            if ($opisIndex === null && $formulaOpisLabel !== '') {
                                $opisIndex = $ocIndexByLabel($flatHeaders, $formulaOpisLabel);
                            }
                            if ($opisIndex === null) {
                                $opisIndex = $ocKindIndex($flatHeaders, 'opis');
                            }
                            // Ako picker još nije sačuvan i meta nema cena_index — auto-detektuj
                            // kolone cena/ukupno iz headera (isti kriterijum kao checkbox UI).
                            if ($cenaIndexes === [] && ! is_array($savedCols)) {
                                foreach ($flatHeaders as $hi => $hLabel) {
                                    $hKind = \App\Support\PredmerHeaderColumns::kind((string) $hLabel);
                                    if ($hKind === 'cena') {
                                        $cenaIndexes[] = (int) $hi;
                                    }
                                    if ($hKind === 'ukupno' && ($ukupnoIndex === null || $ukupnoIndex === '')) {
                                        $ukupnoIndex = (int) $hi;
                                    }
                                }
                                $cenaIndexes = array_values(array_unique($cenaIndexes));
                                if ($cenaIndexes !== [] && ($cenaIndex === null || $cenaIndex === '')) {
                                    $cenaIndex = $cenaIndexes[0];
                                }
                            }
                            $sheetBlocks[$gridKey] = [
                                'file' => (string) ($gridRow['source_file'] ?? ''),
                                'sheet' => (string) ($gridRow['source_sheet'] ?? ''),
                                'headers' => $flatHeaders,
                                'bid_columns' => \App\Support\PredmerHeaderColumns::fromOpis($flatHeaders),
                                'cena_index' => $cenaIndex,
                                'kolicina_index' => $kolicinaIndex,
                                'ukupno_index' => $ukupnoIndex,
                                'jm_index' => $jmIndex,
                                'opis_index' => $opisIndex,
                                'cena_rad_index' => $cenaRadIndex,
                                'cena_mat_index' => $cenaMatIndex,
                                'cena_indexes' => $cenaIndexes,
                                'header_height_px' => $gridMeta['header_height_px'] ?? null,
                                'rows' => [],
                            ];
                        }
                        $sheetBlocks[$gridKey]['rows'][] = $gridRow;
                    }
                }
                if ($sheetBlocks === []) {
                    $sheetBlocks['__legacy__'] = [
                        'file' => '',
                        'sheet' => '',
                        'headers' => [],
                        'bid_columns' => \App\Support\PredmerHeaderColumns::legacyBidColumns(),
                        'cena_index' => null,
                        'ukupno_index' => null,
                        'cena_indexes' => [],
                        'rows' => $rows,
                    ];
                }
                // Recap sheets only on demand (include_recap) — skipped on first paint for speed.
                if (! empty($includeRecapSheets)) {
                    $activeFiles = [];
                    foreach ($sheetBlocks as $existingBlock) {
                        $blockFile = trim((string) ($existingBlock['file'] ?? ''));
                        if ($blockFile !== '') {
                            $activeFiles[$blockFile] = true;
                        }
                    }
                    if (is_string($sheetFilterSelected ?? null) && $sheetFilterSelected !== '') {
                        $parts = explode("\t", $sheetFilterSelected, 2);
                        if (count($parts) === 2) {
                            $selectedFile = trim(rawurldecode($parts[0]));
                            if ($selectedFile !== '') {
                                $activeFiles = [$selectedFile => true];
                            }
                        }
                    }
                    foreach (\App\Support\ExcelSheetCopy::listedSheets($comparison) as $extraRecap) {
                        $extraFile = (string) ($extraRecap['file'] ?? '');
                        $extraSheet = (string) ($extraRecap['sheet'] ?? '');
                        if ($extraFile === '' && $extraSheet === '') {
                            continue;
                        }
                        if ($activeFiles !== [] && $extraFile !== '' && ! isset($activeFiles[$extraFile])) {
                            continue;
                        }
                        $already = false;
                        foreach ($sheetBlocks as $existingBlock) {
                            if (\App\Support\ExcelSheetCopy::sameSheet(
                                (string) ($existingBlock['file'] ?? ''),
                                (string) ($existingBlock['sheet'] ?? ''),
                                $extraFile,
                                $extraSheet
                            )) {
                                $already = true;
                                break;
                            }
                        }
                        if ($already) {
                            continue;
                        }
                        $sheetBlocks[$extraFile.'||'.$extraSheet] = [
                            'file' => $extraFile,
                            'sheet' => $extraSheet,
                            'headers' => [],
                            'bid_columns' => \App\Support\PredmerHeaderColumns::legacyBidColumns(),
                            'cena_index' => null,
                            'kolicina_index' => null,
                            'ukupno_index' => null,
                            'cena_indexes' => [],
                            'header_height_px' => null,
                            'rows' => [],
                        ];
                    }
                }
                $selectedSheetOpt = null;
                foreach (($sheetFilterOptions ?? []) as $sheetOpt) {
                    if (($sheetOpt['key'] ?? '') !== '' && ($sheetOpt['key'] ?? '') === ($sheetFilterSelected ?? '')) {
                        $selectedSheetOpt = $sheetOpt;
                        break;
                    }
                }
                if (is_array($selectedSheetOpt)) {
                    $selectedFile = trim((string) ($selectedSheetOpt['file'] ?? ''));
                    $selectedSheetName = trim((string) ($selectedSheetOpt['sheet'] ?? ''));
                    $selectedBlockExists = false;
                    foreach ($sheetBlocks as $existingBlock) {
                        if (\App\Support\ExcelSheetCopy::sameSheet(
                            (string) ($existingBlock['file'] ?? ''),
                            (string) ($existingBlock['sheet'] ?? ''),
                            $selectedFile,
                            $selectedSheetName
                        )) {
                            $selectedBlockExists = true;
                            break;
                        }
                    }
                    if (! $selectedBlockExists && ($selectedFile !== '' || $selectedSheetName !== '')) {
                        $legacyRows = $sheetBlocks['__legacy__']['rows'] ?? [];
                        unset($sheetBlocks['__legacy__']);
                        $sheetBlocks[$selectedFile.'||'.$selectedSheetName] = [
                            'file' => $selectedFile,
                            'sheet' => $selectedSheetName,
                            'headers' => [],
                            'bid_columns' => \App\Support\PredmerHeaderColumns::legacyBidColumns(),
                            'cena_index' => null,
                            'kolicina_index' => null,
                            'ukupno_index' => null,
                            'cena_indexes' => [],
                            'header_height_px' => null,
                            'rows' => $legacyRows,
                        ];
                    }
                    if (\App\Support\ExcelSheetCopy::isRecapSheet($comparison, $selectedFile, $selectedSheetName)) {
                        unset($sheetBlocks['__legacy__']);
                    }
                }
                $composedByLine = collect($composed['lines'] ?? [])->keyBy(fn ($line) => (int) ($line['line_id'] ?? 0));
                $ocSheetTabItems = [];
                $ocDefaultSheetTab = '__all__';
                foreach ($sheetBlocks as $tabKey => $tabBlock) {
                    $tabSheet = (string) ($tabBlock['sheet'] ?? '');
                    $tabFile = (string) ($tabBlock['file'] ?? '');
                    $tabIsRecap = \App\Support\ExcelSheetCopy::isRecapSheet($comparison, $tabFile, $tabSheet);
                    $ocSheetTabItems[] = [
                        'key' => (string) $tabKey,
                        'label' => $tabSheet !== '' ? $tabSheet : 'Sheet',
                        'file' => $tabFile,
                        'recap' => $tabIsRecap,
                        'rows' => count($tabBlock['rows'] ?? []),
                    ];
                    if ($ocDefaultSheetTab === '__all__' && ! $tabIsRecap) {
                        $ocDefaultSheetTab = (string) $tabKey;
                    }
                }
                if ($ocDefaultSheetTab === '__all__' && $ocSheetTabItems !== []) {
                    $ocDefaultSheetTab = (string) $ocSheetTabItems[0]['key'];
                }
            @endphp
            @if(count($ocSheetTabItems) > 1)
                <div id="oc-sheet-tabs" data-active="{{ $ocDefaultSheetTab }}" role="tablist" aria-label="Sheetovi predmera">
                    <button type="button" class="btn btn-sm btn-outline-dark" data-oc-sheet-tab="__all__">Svi</button>
                    @foreach($ocSheetTabItems as $tabItem)
                        <button type="button"
                                class="btn btn-sm {{ $tabItem['key'] === $ocDefaultSheetTab ? 'btn-dark' : 'btn-outline-dark' }}"
                                data-oc-sheet-tab="{{ $tabItem['key'] }}"
                                data-oc-sheet-recap="{{ $tabItem['recap'] ? '1' : '0' }}"
                                title="{{ $tabItem['file'] !== '' ? $tabItem['file'].' · ' : '' }}{{ $tabItem['label'] }}">
                            {{ \Illuminate\Support\Str::limit($tabItem['label'], 28) }}
                            @if($tabItem['recap'])
                                <span class="badge text-bg-secondary">Rekap</span>
                            @endif
                        </button>
                    @endforeach
                    <span class="oc-tab-hint">{{ !empty($includeRecapSheets) ? 'Rekapitulacija učitana' : 'Samo aktivni sheet — rekap na dugme' }}</span>
                </div>
            @endif
            <div id="oc-formula-status" class="small" hidden aria-live="polite"></div>
            @foreach($sheetBlocks as $blockKey => $block)
            @php
                $excelHeaders = $block['headers'];
                $useExcelGrid = $excelHeaders !== [];
                $pinIndexes = [];
                if ($useExcelGrid) {
                    $opisPinned = false;
                    foreach ($excelHeaders as $pinHeaderIndex => $pinHeaderLabel) {
                        $pinField = \App\Support\PredmerHeaderColumns::field(\App\Support\PredmerHeaderColumns::scalarLabel($pinHeaderLabel));
                        if ($pinField === 'sifra' || $pinField === 'redni_broj') {
                            $pinIndexes[(int) $pinHeaderIndex] = $pinField === 'sifra' ? 'sifra' : 'redni';
                        } elseif ($pinField === 'opis' && ! $opisPinned) {
                            $pinIndexes[(int) $pinHeaderIndex] = 'opis';
                            $opisPinned = true;
                        }
                    }
                    if (! $opisPinned) {
                        $opisAt = \App\Support\PredmerHeaderColumns::opisIndex($excelHeaders);
                        $pinIndexes[(int) ($opisAt ?? 0)] = 'opis';
                    }
                }
                $bidColumns = $block['bid_columns'] ?? \App\Support\PredmerHeaderColumns::legacyBidColumns();
                $bidColCount = max(1, count($bidColumns));
                $nultaColumns = \App\Support\PredmerHeaderColumns::forBidDisplay($bidColumns, true);
                $blockCenaIndexes = array_map('intval', $block['cena_indexes'] ?? []);
                $blockFormulaCena = ($block['cena_index'] ?? null) !== null && ($block['cena_index'] ?? '') !== '' ? (int) $block['cena_index'] : null;
                $blockFormulaKol = ($block['kolicina_index'] ?? null) !== null && ($block['kolicina_index'] ?? '') !== '' ? (int) $block['kolicina_index'] : null;
                $blockFormulaUk = ($block['ukupno_index'] ?? null) !== null && ($block['ukupno_index'] ?? '') !== '' ? (int) $block['ukupno_index'] : null;
                $blockFormulaJm = ($block['jm_index'] ?? null) !== null && ($block['jm_index'] ?? '') !== '' ? (int) $block['jm_index'] : null;
                $blockFormulaCenaRad = ($block['cena_rad_index'] ?? null) !== null && ($block['cena_rad_index'] ?? '') !== '' ? (int) $block['cena_rad_index'] : null;
                $blockFormulaCenaMat = ($block['cena_mat_index'] ?? null) !== null && ($block['cena_mat_index'] ?? '') !== '' ? (int) $block['cena_mat_index'] : null;
                if ($blockFormulaCena === null) {
                    foreach ($blockCenaIndexes as $fallbackCena) {
                        if ($fallbackCena === $blockFormulaKol || $fallbackCena === $blockFormulaUk || $fallbackCena === $blockFormulaJm) {
                            continue;
                        }
                        $fallbackKind = \App\Support\PredmerHeaderColumns::kind(
                            \App\Support\PredmerHeaderColumns::scalarLabel($excelHeaders[$fallbackCena] ?? '')
                        );
                        if ($fallbackKind === 'jm' || $fallbackKind === 'kolicina' || $fallbackKind === 'ukupno') {
                            continue;
                        }
                        $blockFormulaCena = $fallbackCena;
                        break;
                    }
                }
                if ($blockFormulaCena !== null && $blockFormulaJm !== null && (int) $blockFormulaCena === (int) $blockFormulaJm) {
                    $blockFormulaCena = null;
                }
                $ocGridNumber = function ($raw) {
                    if (is_array($raw)) {
                        $parts = [];
                        array_walk_recursive($raw, function ($item) use (&$parts) {
                            if (is_string($item) || is_numeric($item)) {
                                $text = trim((string) $item);
                                if ($text !== '') {
                                    $parts[] = $text;
                                }
                            }
                        });
                        $raw = trim(implode(' ', $parts));
                    }

                    return \App\Support\LocalizedNumber::parse(is_scalar($raw) ? $raw : null);
                };
            @endphp
            @php
                $sheetIsRecap = \App\Support\ExcelSheetCopy::isRecapSheet($comparison, (string) ($block['file'] ?? ''), (string) ($block['sheet'] ?? ''));
                $excelCopy = $sheetIsRecap
                    ? \App\Support\ExcelSheetCopy::resolve(
                        $comparison,
                        (string) ($block['file'] ?? ''),
                        (string) ($block['sheet'] ?? ''),
                        is_array($block['rows'] ?? null) ? $block['rows'] : []
                    )
                    : \App\Support\ExcelSheetCopy::find(
                        is_array($comparison->meta['excel_sheet_grids'] ?? null) ? $comparison->meta['excel_sheet_grids'] : [],
                        (string) ($block['file'] ?? ''),
                        (string) ($block['sheet'] ?? '')
                    );
                if ($sheetIsRecap && is_array($excelCopy)) {
                    $excelCopy = \App\Support\ExcelSheetCopy::fillDisplayedCrossSheets(
                        $excelCopy,
                        (string) ($block['file'] ?? ''),
                        (string) ($block['sheet'] ?? ''),
                        is_array($comparison->meta['excel_sheet_grids'] ?? null) ? $comparison->meta['excel_sheet_grids'] : [],
                        is_array($comparison->meta['excel_formula_grids'] ?? null) ? $comparison->meta['excel_formula_grids'] : [],
                        is_array($diff['formula_sheet_values'] ?? null) ? $diff['formula_sheet_values'] : []
                    );
                }
                // Page only Excel-copy HTML (heavy). Comparison lines stay full-sheet in controller
                // so excel_row ↔ offer/JM mapping stays correct past the first scroll chunk.
                $pageLimit = (int) ($gridRowsLimit ?? 0);
                $pageOffset = max(0, (int) ($gridRowsOffset ?? 0));
                if ($pageLimit > 0 && is_array($excelCopy) && is_array($excelCopy['rows'] ?? null)) {
                    $excelCopy['rows'] = array_slice(array_values($excelCopy['rows']), $pageOffset, $pageLimit);
                }
                $showExcelCopy = \App\Support\ExcelSheetCopy::hasContent(is_array($excelCopy) ? $excelCopy : []);
                $blockHasNaknadni = false;
                foreach ($block['rows'] as $naknadniProbe) {
                    if (! empty($naknadniProbe['naknadni_radovi'])) {
                        $blockHasNaknadni = true;
                        break;
                    }
                }
                $onlyNaknadniRows = $showExcelCopy && ! $sheetIsRecap && $blockHasNaknadni;
                $showTrackingTable = (! $showExcelCopy && ! $sheetIsRecap) || $onlyNaknadniRows;
                $placedNaknadniIds = [];
            @endphp
            @php
                $ocBlockKey = (string) $blockKey;
                $ocBlockHidden = count($ocSheetTabItems) > 1
                    && $ocDefaultSheetTab !== '__all__'
                    && $ocBlockKey !== $ocDefaultSheetTab
                    && ! $sheetIsRecap;
            @endphp
            <div class="js-oc-sheet-block mb-3{{ $ocBlockHidden ? ' oc-sheet-hidden' : '' }}"
                 data-oc-sheet-key="{{ $ocBlockKey }}"
                 data-sheet="{{ $block['sheet'] }}"
                 data-file="{{ $block['file'] !== '' ? $block['file'] : '__other__' }}"
                 @if($sheetIsRecap) data-oc-keep-sheet="1" @endif>
            @php
                $manualHeaderJson = [];
                $manualRoleByIndex = [];
                foreach ([
                    'opis' => $block['opis_index'] ?? null,
                    'jm' => $block['jm_index'] ?? null,
                    'kolicina' => $block['kolicina_index'] ?? null,
                    'cena' => $block['cena_index'] ?? null,
                    'ukupno' => $block['ukupno_index'] ?? null,
                ] as $manualRole => $manualRoleIndex) {
                    if ($manualRoleIndex === null || $manualRoleIndex === '') {
                        continue;
                    }
                    $manualRoleByIndex[(int) $manualRoleIndex] = $manualRole;
                }
                foreach ($excelHeaders as $manualHeaderIndex => $manualHeaderLabel) {
                    $manualHeaderText = \App\Support\PredmerHeaderColumns::scalarLabel($manualHeaderLabel);
                    $manualHeaderJson[] = [
                        'index' => (int) $manualHeaderIndex,
                        'label' => $manualHeaderText !== '' ? $manualHeaderText : ('Kolona '.((int) $manualHeaderIndex + 1)),
                        'field' => $manualRoleByIndex[(int) $manualHeaderIndex]
                            ?? \App\Support\PredmerHeaderColumns::field($manualHeaderText),
                    ];
                }
            @endphp
            <script type="application/json" class="js-oc-predmer-headers">@json($manualHeaderJson)</script>
            @if($useExcelGrid || $sheetIsRecap)
                <div class="small fw-semibold px-2 py-1 bg-light border border-bottom-0">
                    {{ $block['file'] }}{{ ($block['file'] ?? '') !== '' && ($block['sheet'] ?? '') !== '' ? ' · ' : '' }}{{ $block['sheet'] }}
                    @if($sheetIsRecap)
                        <span class="badge text-bg-secondary ms-1">Rekapitulacija</span>
                    @endif
                </div>
            @endif
            @if($showExcelCopy)
                @php
                    $recapCalc = [];
                    $recapLines = [];
                    $offerByExcel = [];
                    $canWriteOffer = ($canEditObrada ?? false) && ! ($izlaznaLocked ?? false);
                    $naknadniPending = [];
                    foreach ($block['rows'] as $recapRow) {
                        $recapExcelRow = (int) ($recapRow['excel_row'] ?? 0);
                        if ($recapExcelRow < 1) {
                            continue;
                        }
                        $isManualInsert = ! empty($recapRow['naknadni_radovi']);
                        if ($isManualInsert) {
                            $naknadniPending[] = [
                                'excel_row' => $recapExcelRow,
                                'sort' => (int) ($recapRow['sort_order'] ?? 0),
                                'line_id' => (int) ($recapRow['line_id'] ?? 0),
                                'values' => is_array($recapRow['grid_cells'] ?? null) ? array_values($recapRow['grid_cells']) : [],
                                'offer' => null,
                            ];
                        } else {
                            $recapLines[$recapExcelRow] = (int) ($recapRow['line_id'] ?? 0);
                            $recapCalc[$recapExcelRow] = is_array($recapRow['grid_formula_values'] ?? null) ? $recapRow['grid_formula_values'] : [];
                        }
                        if ($sheetIsRecap || empty($showPositionTracking)) {
                            continue;
                        }
                        if (($recapRow['grid_section'] ?? '') === 'recap' || ($recapRow['grid_layout'] ?? '') === 'exception') {
                            continue;
                        }
                        // Neprepoznata pozicija i dalje dobija nultu kalkulaciju i kolone ponuđača,
                        // da se cena može evidentirati. Sheet van obrade ostaje bez izbora.
                        if (! empty($recapRow['van_obrade'])) {
                            continue;
                        }
                        $offerLineId = (int) ($recapRow['line_id'] ?? 0);
                        if ($offerLineId < 1) {
                            continue;
                        }
                        $offerSelectedBid = $recapRow['selected_bid_id'] ?? null;
                        $offerSelectedRad = $recapRow['selected_rad_bid_id'] ?? null;
                        $offerSelectedMat = $recapRow['selected_materijal_bid_id'] ?? null;
                        $offerPickedPredmer = $offerSelectedBid === null && $offerSelectedRad === null && $offerSelectedMat === null;
                        $offerHasSelection = ! $offerPickedPredmer;
                        $offerMatch = (string) ($recapRow['match_key'] ?? '');
                        $offerIzmena = is_array($comparison->meta['jc_izmena_pick'][(string) $offerLineId] ?? null)
                            ? $comparison->meta['jc_izmena_pick'][(string) $offerLineId]
                            : [];
                        $offerComposed = $composedByLine->get($offerLineId);
                        $offerCenaRaw = is_array($offerComposed) && ($offerComposed['cena'] ?? null) !== null && ($offerComposed['cena'] ?? '') !== ''
                            ? (float) $offerComposed['cena']
                            : null;
                        $offerPecatMap = is_array($comparison->meta['pecat_linije'] ?? null) ? $comparison->meta['pecat_linije'] : [];
                        $offerPecat = is_array($offerPecatMap[(string) $offerLineId] ?? null) ? $offerPecatMap[(string) $offerLineId] : null;
                        $offerPecatBid = (int) ($offerPecat['bid_id'] ?? 0);
                        $offerPecatObjedinjeno = ! empty($offerPecat['objedinjeno'])
                            || (($offerPecat['source'] ?? '') === 'predmer_fi_objedinjeno');
                        $offerPecatOn = $offerHasSelection && (
                            $offerPecatObjedinjeno
                            || ($offerPecatBid > 0 && (
                                (int) ($offerSelectedBid ?? 0) === $offerPecatBid
                                || (int) ($offerSelectedRad ?? 0) === $offerPecatBid
                                || (int) ($offerSelectedMat ?? 0) === $offerPecatBid
                            ))
                        );
                        $offerIzborFi = is_array($comparison->meta['izbor_fi'][(string) $offerLineId] ?? null)
                            ? $comparison->meta['izbor_fi'][(string) $offerLineId]
                            : null;
                        if ($offerPecatOn && isset($offerPecat['margin_percent'])) {
                            $offerMargin = (float) $offerPecat['margin_percent'];
                        } elseif ($offerHasSelection && isset($offerIzborFi['margin_percent'])) {
                            $offerMargin = (float) $offerIzborFi['margin_percent'];
                        } elseif ($offerHasSelection && ($marginDefined ?? false)) {
                            $offerMargin = (float) ($marginPercent ?? 0);
                        } else {
                            $offerMargin = null;
                        }
                        $offerFactor = $offerMargin !== null ? (1 + ($offerMargin / 100)) : 1.0;
                        $offerUnit = ($offerHasSelection && $offerCenaRaw !== null && $offerMargin !== null)
                            ? \App\Support\OfferPriceFormat::round($offerCenaRaw * $offerFactor, $priceFormat)
                            : null;
                        if ($offerPecatOn && isset($offerPecat['cena']) && is_numeric($offerPecat['cena'])) {
                            $offerUnit = (float) $offerPecat['cena'];
                        }
                        $offerPencil = is_array($comparison->meta['predmer_jc_izmena'][(string) $offerLineId] ?? null)
                            ? $comparison->meta['predmer_jc_izmena'][(string) $offerLineId]
                            : null;
                        if (is_array($offerPencil) && isset($offerPencil['cena']) && is_numeric($offerPencil['cena'])) {
                            $offerUnit = (float) $offerPencil['cena'];
                        }
                        $offerQty = null;
                        $offerQtyCells = is_array($recapRow['grid_cells'] ?? null) ? $recapRow['grid_cells'] : [];
                        if ($blockFormulaKol !== null && $blockFormulaKol !== '') {
                            $offerQty = $ocGridNumber($offerQtyCells[$blockFormulaKol] ?? $offerQtyCells[(string) $blockFormulaKol] ?? null);
                        }
                        if ($offerQty === null && $recapRow['predmer_kolicina'] !== null && $recapRow['predmer_kolicina'] !== '') {
                            $offerQty = (float) $recapRow['predmer_kolicina'];
                        }
                        $offerNultaFi = \App\Support\NultaKalkulacija::percent($comparison, $offerLineId);
                        $offerNultaCena = ($offerHasSelection && $offerCenaRaw !== null && empty($hidePredmerPrices))
                            ? $offerCenaRaw
                            : null;
                        $offerNultaUkupno = ($offerNultaCena !== null && $offerQty !== null)
                            ? round($offerNultaCena * $offerQty, 4)
                            : null;
                        if (empty($hidePredmerPrices)) {
                            $frozenNulta = \App\Support\NultaKalkulacija::overlay(
                                $comparison,
                                $offerLineId,
                                $offerNultaCena,
                                $offerNultaUkupno,
                                $offerNultaFi,
                                $offerQty
                            );
                            $offerNultaCena = $frozenNulta['cena'];
                            $offerNultaUkupno = $frozenNulta['ukupno'];
                            $offerNultaFi = $frozenNulta['fi_percent'];
                        }
                        $offerRowView = $recapRow;
                        if ($offerQty !== null) {
                            $offerRowView['formula_kolicina'] = $offerQty;
                        }
                        $builtOffer = [
                            'row' => $offerRowView,
                            'line_id' => $offerLineId,
                            'match_key' => $offerMatch,
                            'selected_bid' => $offerSelectedBid ?? '',
                            'selected_rad' => $offerSelectedRad ?? '',
                            'selected_mat' => $offerSelectedMat ?? '',
                            'notes' => is_array(($cellNotes ?? [])[$offerMatch] ?? null) ? $cellNotes[$offerMatch] : [],
                            'izmena' => $offerIzmena,
                            'file' => trim((string) ($recapRow['source_file'] ?? '')),
                            'sheet' => trim((string) ($recapRow['source_sheet'] ?? '')),
                            'cena_fill' => ($offerUnit !== null && empty($hidePredmerPrices)) ? $fmtPrice($offerUnit) : null,
                            'applied_fi' => $offerMargin,
                            'nulta' => [
                                'fi_percent' => $offerNultaFi,
                                'jm' => $recapRow['jm'] ?? null,
                                'kolicina' => $offerQty,
                                'cena' => $offerNultaCena,
                                'ukupno' => $offerNultaUkupno,
                                'isporuka' => $recapRow['predmer_isporuka'] ?? null,
                            ],
                            'cmp_kinds' => implode(' ', array_values(array_unique(array_filter(array_merge(
                                is_array($recapRow['filters'] ?? null) ? $recapRow['filters'] : [trim((string) ($recapRow['kind'] ?? 'ok'))],
                                (! empty($recapRow['fali_materijal']) || ! empty($recapRow['fali_izvodjenje'])) ? ['fali_materijal'] : [],
                                ! empty($recapRow['naknadni_radovi']) ? ['naknadni'] : []
                            ))))),
                        ];
                        if ($isManualInsert) {
                            foreach ($naknadniPending as $pendingIndex => $pendingRow) {
                                if ((int) $pendingRow['line_id'] === $offerLineId && (int) $pendingRow['excel_row'] === $recapExcelRow) {
                                    $naknadniPending[$pendingIndex]['offer'] = $builtOffer;
                                    break;
                                }
                            }
                        } else {
                            $offerByExcel[$recapExcelRow] = $builtOffer;
                        }
                    }
                    $sheetFormulaValues = is_array($diff['formula_sheet_values'] ?? null) ? $diff['formula_sheet_values'] : [];
                    foreach ($sheetFormulaValues as $formulaSheetTitle => $formulaSheetRows) {
                        $formulaSheetMatches = \App\Support\ExcelSheetCopy::sameFormulaSheet((string) ($block['sheet'] ?? ''), (string) $formulaSheetTitle);
                        if (! $formulaSheetMatches || ! is_array($formulaSheetRows)) {
                            continue;
                        }
                        foreach ($formulaSheetRows as $formulaExcelRow => $formulaCols) {
                            if (! is_array($formulaCols)) {
                                continue;
                            }
                            $formulaRowNo = (int) $formulaExcelRow;
                            $existingFormula = is_array($recapCalc[$formulaRowNo] ?? null) ? $recapCalc[$formulaRowNo] : [];
                            foreach ($formulaCols as $formulaIndex => $formulaRaw) {
                                $existingRaw = $existingFormula[$formulaIndex] ?? null;
                                $existingBlank = $existingRaw === null || $existingRaw === '' || (is_numeric($existingRaw) && abs((float) $existingRaw) < 0.0000001);
                                $incomingNumber = is_numeric($formulaRaw) && abs((float) $formulaRaw) >= 0.0000001;
                                if ($existingBlank && ($incomingNumber || $existingRaw === null || $existingRaw === '')) {
                                    $existingFormula[$formulaIndex] = $formulaRaw;
                                }
                            }
                            $recapCalc[$formulaRowNo] = $existingFormula;
                        }
                    }
                    $insertTemplates = [];
                    foreach (is_array($excelCopy['rows'] ?? null) ? $excelCopy['rows'] : [] as $copyRow) {
                        $insertTemplates[(int) ($copyRow['excel_row'] ?? 0)] = is_array($copyRow['cells'] ?? null) ? $copyRow['cells'] : [];
                    }
                    usort($naknadniPending, function (array $a, array $b): int {
                        $sort = $a['sort'] <=> $b['sort'];

                        return $sort !== 0 ? $sort : ($a['line_id'] <=> $b['line_id']);
                    });
                    $insertsByRow = [];
                    foreach ($naknadniPending as $pendingRow) {
                        $pendingExcelRow = (int) $pendingRow['excel_row'];
                        $templateCells = $insertTemplates[$pendingExcelRow] ?? null;
                        if (! is_array($templateCells)) {
                            continue;
                        }
                        $pendingValues = is_array($pendingRow['values']) ? $pendingRow['values'] : [];
                        $builtCells = [];
                        $hasText = false;
                        foreach ($templateCells as $templateCell) {
                            if (! is_array($templateCell)) {
                                continue;
                            }
                            if (! empty($templateCell['skip'])) {
                                $builtCells[] = ['skip' => 1];
                                continue;
                            }
                            $cellIndex = (int) ($templateCell['i'] ?? count($builtCells));
                            $rawValue = $pendingValues[$cellIndex] ?? $pendingValues[(string) $cellIndex] ?? '';
                            $cellText = is_scalar($rawValue) ? trim((string) $rawValue) : '';
                            if ($cellText !== '') {
                                $hasText = true;
                            }
                            $builtCell = [
                                'i' => $cellIndex,
                                't' => $cellText,
                                'formula' => '',
                                'style' => [],
                            ];
                            if ((int) ($templateCell['cs'] ?? 1) > 1) {
                                $builtCell['cs'] = (int) $templateCell['cs'];
                            }
                            $builtCells[] = $builtCell;
                        }
                        if (! $hasText && $pendingValues !== []) {
                            $cursor = 0;
                            foreach ($builtCells as $builtIndex => $builtCell) {
                                if (! empty($builtCell['skip'])) {
                                    continue;
                                }
                                $rawValue = $pendingValues[$cursor] ?? '';
                                $builtCells[$builtIndex]['t'] = is_scalar($rawValue) ? trim((string) $rawValue) : '';
                                $cursor++;
                            }
                        }
                        $insertsByRow[$pendingExcelRow][] = [
                            'line_id' => (int) $pendingRow['line_id'],
                            'cells' => $builtCells,
                            'offer' => is_array($pendingRow['offer'] ?? null) ? $pendingRow['offer'] : null,
                        ];
                        $placedNaknadniIds[(int) $pendingRow['line_id']] = true;
                    }
                    if (is_array($excelCopy['rows'] ?? null)) {
                        foreach ($excelCopy['rows'] as $copyIndex => $copyRow) {
                            $copyExcelRow = (int) ($copyRow['excel_row'] ?? 0);
                            $excelCopy['rows'][$copyIndex]['inserts'] = $insertsByRow[$copyExcelRow] ?? [];
                        }
                    }
                    $unplacedNaknadni = false;
                    foreach ($block['rows'] as $naknadniProbe) {
                        if (empty($naknadniProbe['naknadni_radovi'])) {
                            continue;
                        }
                        if (! isset($placedNaknadniIds[(int) ($naknadniProbe['line_id'] ?? 0)])) {
                            $unplacedNaknadni = true;
                            break;
                        }
                    }
                    $onlyNaknadniRows = $unplacedNaknadni;
                    $showTrackingTable = $unplacedNaknadni;
                @endphp
                @if(! $sheetIsRecap && $canWriteOffer)
                    <div class="small px-2 py-1 border border-bottom-0" style="background:#fff6d8;">
                        Žuti plus ubacuje naknadnu poziciju odmah ispod tog reda. Sačuvan red je sivo-plav, na tom mestu.
                    </div>
                @endif
                @include('offer-comparison.partials.recap-table', [
                    'recapTable' => $excelCopy,
                    'recapCalc' => $recapCalc,
                    'recapLines' => $recapLines,
                    'recapHeading' => '',
                    'offerCols' => ! empty($showPositionTracking) && ! $sheetIsRecap,
                    'offerByExcel' => $offerByExcel,
                    'showNulta' => ! empty($showPositionTracking) && ! $sheetIsRecap,
                    'nultaColumns' => $nultaColumns,
                    'offerCenaIndex' => $sheetIsRecap ? null : $blockFormulaCena,
                    'offerUkupnoIndex' => $sheetIsRecap ? null : $blockFormulaUk,
                    'offerKolIndex' => $sheetIsRecap ? null : $blockFormulaKol,
                    'formulaCellsOnly' => $sheetIsRecap,
                    'canWriteOffer' => $canWriteOffer,
                    'canAdjustSelectedFi' => $canAdjustSelectedFi ?? false,
                    'allowInsert' => ! $sheetIsRecap && $canWriteOffer,
                    'crossSheetLookup' => [
                        'file' => (string) ($block['file'] ?? ''),
                        'sheets' => is_array($comparison->meta['excel_sheet_grids'] ?? null) ? $comparison->meta['excel_sheet_grids'] : [],
                        'formulas' => is_array($comparison->meta['excel_formula_grids'] ?? null) ? $comparison->meta['excel_formula_grids'] : [],
                        'calculated' => is_array($diff['formula_sheet_values'] ?? null) ? $diff['formula_sheet_values'] : [],
                    ],
                ])
            @endif
            @if($sheetIsRecap && ! $showExcelCopy)
                <div class="alert alert-light border m-2 mb-0">
                    Sheet <strong>{{ $block['sheet'] }}</strong> je označen kao rekapitulacija, ali njegova Excel kopija nije sačuvana. Otvorite Tendersku dokumentaciju i kliknite „Primeni sheet-ove i ponovo uporedi“ da se originalni grid učita. Postojeći izbori cena se čuvaju za pozicije koje ostanu uparene.
                </div>
            @endif
            @if($showTrackingTable)
            @if(! empty($onlyNaknadniRows))
                <div class="small fw-semibold px-2 py-1 bg-light border border-bottom-0 mt-3">Naknadne pozicije</div>
            @endif
            <table class="table table-bordered table-sm oc-table mb-0 js-cmp-table @if($loop->first && empty($onlyNaknadniRows)) @endif"
                   @if($loop->first && empty($onlyNaknadniRows)) id="cmp-table" @endif
                   data-select-url="{{ $selectUrlTpl }}">
                <thead class="table-light">
                    <tr>
                        @if($useExcelGrid)
                            @foreach($excelHeaders as $headerIndex => $headerLabel)
                                @php
                                    $headerKindForRole = \App\Support\PredmerHeaderColumns::kind(\App\Support\PredmerHeaderColumns::scalarLabel($headerLabel));
                                    $headerRole = null;
                                    if ($headerKindForRole === 'ukupno' || (
                                        $blockFormulaUk !== null
                                        && (int) $headerIndex === (int) $blockFormulaUk
                                        && ! in_array($headerKindForRole, ['cena', 'cena_rad', 'cena_materijal', 'kolicina', 'jm', 'opis'], true)
                                    )) {
                                        $headerRole = 'Cena ukupno';
                                    } elseif ($headerKindForRole === 'cena_rad' || ($blockFormulaCenaRad !== null && (int) $headerIndex === (int) $blockFormulaCenaRad)) {
                                        $headerRole = 'JC rad';
                                    } elseif ($headerKindForRole === 'cena_materijal' || ($blockFormulaCenaMat !== null && (int) $headerIndex === (int) $blockFormulaCenaMat)) {
                                        $headerRole = 'JC materijal';
                                    } elseif ($headerKindForRole === 'cena' || ($blockFormulaCena !== null && (int) $headerIndex === $blockFormulaCena)) {
                                        $headerRole = 'Jedinična cena';
                                    } elseif ($headerKindForRole === 'kolicina' || ($blockFormulaKol !== null && (int) $headerIndex === (int) $blockFormulaKol)) {
                                        $headerRole = 'Količina';
                                    } elseif ($headerKindForRole === 'jm' || ($blockFormulaJm !== null && (int) $headerIndex === (int) $blockFormulaJm)) {
                                        $headerRole = 'Jedinica mere';
                                    }
                                @endphp
                                @php
                                    $headerText = \App\Support\PredmerHeaderColumns::scalarLabel($headerLabel);
                                    $headerField = \App\Support\PredmerHeaderColumns::field($headerText);
                                    if ($blockFormulaKol !== null && (int) $headerIndex === (int) $blockFormulaKol) {
                                        $headerField = 'kolicina';
                                    } elseif ($blockFormulaCenaRad !== null && (int) $headerIndex === (int) $blockFormulaCenaRad) {
                                        $headerField = 'cena';
                                    } elseif ($blockFormulaCenaMat !== null && (int) $headerIndex === (int) $blockFormulaCenaMat) {
                                        $headerField = 'cena';
                                    } elseif ($blockFormulaCena !== null && (int) $headerIndex === (int) $blockFormulaCena
                                        && $headerKindForRole !== 'ukupno') {
                                        $headerField = 'cena';
                                    } elseif ($blockFormulaUk !== null && (int) $headerIndex === (int) $blockFormulaUk
                                        && ! in_array($headerKindForRole, ['cena', 'cena_rad', 'cena_materijal'], true)) {
                                        $headerField = 'ukupno';
                                    } elseif ($blockFormulaJm !== null && (int) $headerIndex === (int) $blockFormulaJm) {
                                        $headerField = 'jm';
                                    }
                                @endphp
                                @if(! empty($predmerOnly) && in_array($headerField, ['cena', 'ukupno'], true))
                                    @continue
                                @endif
                                @php
                                    $thJcRole = null;
                                    if ($headerKindForRole === 'cena_rad' || ($blockFormulaCenaRad !== null && (int) $headerIndex === (int) $blockFormulaCenaRad)) {
                                        $thJcRole = 'cena_rad';
                                    } elseif ($headerKindForRole === 'cena_materijal' || ($blockFormulaCenaMat !== null && (int) $headerIndex === (int) $blockFormulaCenaMat)) {
                                        $thJcRole = 'cena_materijal';
                                    } elseif ($headerKindForRole === 'cena' || ($blockFormulaCena !== null && (int) $headerIndex === (int) $blockFormulaCena)) {
                                        $thJcRole = 'cena';
                                    }
                                @endphp
                                <th rowspan="2" @if(isset($pinIndexes[(int) $headerIndex])) class="oc-pin oc-pin-{{ $pinIndexes[(int) $headerIndex] }}" data-oc-pin="g-{{ (int) $headerIndex }}" @endif data-oc-predmer-col="{{ (int) $headerIndex }}" data-oc-header="{{ $headerText }}" data-oc-field="{{ $headerField }}" @if($thJcRole) data-oc-jc-role="{{ $thJcRole }}" @endif @if($headerField === 'kolicina' && $blockFormulaKol !== null && (int) $headerIndex === (int) $blockFormulaKol) data-oc-formula="kolicina" @elseif($headerField === 'cena' && $blockFormulaCena !== null && (int) $headerIndex === (int) $blockFormulaCena) data-oc-formula="cena" @elseif($headerField === 'ukupno' && $blockFormulaUk !== null && (int) $headerIndex === (int) $blockFormulaUk) data-oc-formula="ukupno" @endif @if(! empty($block['header_height_px'])) style="height: {{ (int) $block['header_height_px'] }}px;" @endif>
                                    <span class="d-inline-flex align-items-start gap-1">
                                        <span>
                                            {{ is_scalar($headerLabel) ? $headerLabel : '' }}
                                            @if($headerRole)
                                                <span class="badge text-bg-light border fw-normal d-block mt-1">{{ $headerRole }}</span>
                                            @endif
                                        </span>
                                        <button type="button" class="btn btn-link btn-sm p-0 text-secondary js-oc-copy-col" data-oc-col="g-{{ $headerIndex }}" title="Kopiraj celu kolonu za Excel">
                                            <i class="bi bi-clipboard"></i>
                                        </button>
                                    </span>
                                </th>
                            @endforeach
                        @else
                        @foreach(['Oznaka', 'Šifra / rb', 'Opis predmer', 'JM', 'Predmer kol.', 'Predmer jc', 'Predmer uk.', 'Isporuka predmer'] as $legacyIndex => $legacyLabel)
                        @if(! empty($predmerOnly) && in_array($legacyIndex, [5, 6], true))
                            @continue
                        @endif
                        <th @if($legacyIndex === 1) class="oc-pin oc-pin-sifra" data-oc-pin="p-1" @elseif($legacyIndex === 2) class="oc-pin oc-pin-opis" data-oc-pin="p-2" @endif>
                            <span class="d-inline-flex align-items-start gap-1">
                                <span>{{ $legacyLabel }}</span>
                                <button type="button" class="btn btn-link btn-sm p-0 text-secondary js-oc-copy-col" data-oc-col="p-{{ $legacyIndex }}" title="Kopiraj celu kolonu za Excel">
                                    <i class="bi bi-clipboard"></i>
                                </button>
                            </span>
                        </th>
                        @endforeach
                        @endif
                        @if(! empty($showPositionTracking))
                        <th rowspan="2" class="text-center" data-oc-nulta-col="fi">FI</th>
                        <th colspan="{{ max(1, count($nultaColumns)) }}" class="text-center">Nulta kalkulacija</th>
                        @foreach($bids as $bid)
                            @php
                                $bidColumnsForBid = \App\Support\PredmerHeaderColumns::forBidDisplay($bidColumns, $bid->isRucnaKalkulacija());
                                $bidColCountForBid = max(1, count($bidColumnsForBid));
                                $bidTipLabel = $bid->tipAngazovanjaLabel();
                                $bidTipClass = $bid->tipBadgeClass();
                                if ($bidTipLabel === '' && ($bid->isRucnaKalkulacija() || $bid->isManualEntry())) {
                                    $bidTipLabel = 'Rad i materijal';
                                    $bidTipClass = 'text-bg-success';
                                }
                            @endphp
                            <th colspan="{{ $bidColCountForBid }}" class="text-center" data-bid-col="{{ $bid->id }}">
                                <span class="d-inline-flex align-items-center justify-content-center gap-1 flex-wrap">
                                    <span>{{ $bid->displayLabel() }}</span>
                                    @if($bidTipLabel !== '')
                                        <span class="badge {{ $bidTipClass }}" title="Tip angažovanja">{{ $bidTipLabel }}</span>
                                    @endif
                                    @if($bid->isRucnaKalkulacija())
                                        <span class="badge text-bg-dark">Ručna kalkulacija</span>
                                    @elseif($bid->isManualEntry())
                                        <span class="badge text-bg-secondary">Ručni unos</span>
                                    @endif
                                    @include('offer-comparison.partials.bid-diff-icons', ['bid' => $bid])
                                    @if(($canEditObrada ?? false) && ! ($izlaznaLocked ?? false))
                                        <button type="button"
                                                class="btn btn-link btn-sm p-0 text-dark js-oc-stamp"
                                                data-bid-id="{{ $bid->id }}"
                                                data-bid-rucna="{{ $bid->isRucnaKalkulacija() ? '1' : '0' }}"
                                                data-bid-label="{{ $bid->displayLabel() }}"
                                                title="{{ ! empty($stampedBidIds[(int) $bid->id]) ? 'Pečatirano — pregled izbora i procenat izlazne jedinične' : 'Pečat — pregled izbora i procenat izlazne jedinične' }}"
                                                aria-label="{{ ! empty($stampedBidIds[(int) $bid->id]) ? 'Pečat postoji' : 'Pečat, pregled izbora' }}">
                                            <svg class="oc-stamp-svg {{ ! empty($stampedBidIds[(int) $bid->id]) ? 'is-solid' : '' }}" viewBox="0 0 512 512" aria-hidden="true">
                                                <path d="M312 201.8c0-17.4 9.2-33.2 19.9-47C344.5 138.5 352 118.1 352 96c0-53-43-96-96-96s-96 43-96 96c0 22.1 7.5 42.5 20.1 58.8c10.7 13.8 19.9 29.6 19.9 47c0 29.9-24.3 54.2-54.2 54.2H112C50.1 256 0 306.1 0 368c0 20.9 13.4 38.7 32 45.3V464c0 26.5 21.5 48 48 48H432c26.5 0 48-21.5 48-48V413.3c18.6-6.6 32-24.4 32-45.3c0-61.9-50.1-112-112-112H366.2c-29.9 0-54.2-24.3-54.2-54.2zM416 416v32H96V416H416z"/>
                                            </svg>
                                        </button>
                                    @endif
                                </span>
                                <div class="fw-normal text-muted js-oc-bid-worker" data-bid-id="{{ $bid->id }}" style="font-size:0.75rem;">
                                    Obrađuje: {{ $bid->workedByUser?->name ?: '—' }}
                                </div>
                            </th>
                        @endforeach
                        @endif
                    </tr>
                    <tr>
                        @unless($useExcelGrid)
                        <th></th>
                        <th class="oc-pin oc-pin-sifra" data-oc-pin="p-1"></th>
                        <th class="oc-pin oc-pin-opis" data-oc-pin="p-2"></th>
                        <th></th>
                        <th></th>
                        @unless(! empty($predmerOnly))
                        <th></th>
                        <th></th>
                        @endunless
                        <th></th>
                        @endunless
                        @if(! empty($showPositionTracking))
                        @foreach($nultaColumns as $nultaCol)
                            <th data-oc-nulta-col="{{ $nultaCol['kind'] ?? 'other' }}">{{ $nultaCol['label'] }}</th>
                        @endforeach
                        @foreach($bids as $bid)
                            @foreach(\App\Support\PredmerHeaderColumns::forBidDisplay($bidColumns, $bid->isRucnaKalkulacija()) as $bidCol)
                                <th data-bid-col="{{ $bid->id }}" data-bid-kind="{{ $bidCol['kind'] ?? 'other' }}" data-oc-header="{{ $bidCol['label'] ?? '' }}">{{ $bidCol['label'] }}</th>
                            @endforeach
                        @endforeach
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @php $prevPredmerRowForInclude = null; @endphp
                    @foreach($block['rows'] as $row)
                        @if(! empty($onlyNaknadniRows) && (empty($row['naknadni_radovi']) || isset($placedNaknadniIds[(int) ($row['line_id'] ?? 0)])))
                            @continue
                        @endif
                        @if(($row['grid_section'] ?? '') === 'recap')
                            @continue
                        @endif
                        @if(($row['grid_layout'] ?? '') === 'exception')
                            @php $prevPredmerRowForInclude = null; @endphp
                            @php
                                $layoutCells = is_array($row['layout_cells'] ?? null) ? $row['layout_cells'] : [];
                                $exceptionSpan = $useExcelGrid ? count($excelHeaders) : 8;
                                if (! empty($showPositionTracking)) {
                                    $exceptionSpan += 1 + count($nultaColumns);
                                    foreach ($bids as $exceptionBid) {
                                        $exceptionSpan += count(\App\Support\PredmerHeaderColumns::forBidDisplay($bidColumns, $exceptionBid->isRucnaKalkulacija()));
                                    }
                                }
                            @endphp
                            @if($layoutCells !== [])
                                <tr class="oc-xl-exception js-cmp-row"
                                    data-line-id="{{ (int) ($row['line_id'] ?? 0) }}"
                                    data-nije-pozicija="1"
                                    data-van-obrade="1"
                                    data-source-sheet="{{ trim((string) ($row['source_sheet'] ?? '')) }}"
                                    data-predmer-file="{{ trim((string) ($row['source_file'] ?? '')) !== '' ? trim((string) ($row['source_file'] ?? '')) : '__other__' }}">
                                    <td colspan="{{ max(1, $exceptionSpan) }}">
                                        <table class="oc-recap mb-0">
                                            <tr @if(! empty($row['row_height_px'])) style="height: {{ (int) $row['row_height_px'] }}px;" @endif>
                                                @foreach($layoutCells as $layoutCell)
                                                    @if(! empty($layoutCell['skip']))
                                                        @continue
                                                    @endif
                                                    @php
                                                        $layoutText = trim((string) ($layoutCell['t'] ?? ''));
                                                        $layoutFormula = trim((string) ($layoutCell['formula'] ?? ''));
                                                        $layoutIndex = (int) ($layoutCell['i'] ?? 0);
                                                        $layoutCalc = is_array($row['grid_formula_values'] ?? null) ? ($row['grid_formula_values'][$layoutIndex] ?? '') : '';
                                                        $layoutIsSum = preg_match('/\bSUM(?:IF)?\s*\(/i', $layoutFormula) === 1;
                                                        $layoutCalculates = $layoutIsSum || preg_match('/[+\-*\/]/', $layoutFormula) === 1;
                                                        if ($layoutFormula !== '' && is_numeric($layoutCalc) && ! \App\Support\PredmerSifra::isSpacedCode($layoutText) && ($layoutCalculates || ! \App\Support\PredmerSifra::isCellCode($layoutText))) {
                                                            $layoutText = $fmtPrice((float) $layoutCalc);
                                                        }
                                                        $layoutAddr = '';
                                                        $layoutRowNo = (int) ($row['excel_row'] ?? 0);
                                                        if ($layoutRowNo > 0) {
                                                            try {
                                                                $layoutAddr = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($layoutIndex + 1).$layoutRowNo;
                                                            } catch (\Throwable) {
                                                                $layoutAddr = '';
                                                            }
                                                        }
                                                        $layoutTitle = $layoutAddr;
                                                        if ($layoutFormula !== '') {
                                                            $layoutTitle = trim(($layoutAddr !== '' ? $layoutAddr.' — ' : '').$layoutFormula);
                                                        }
                                                    @endphp
                                                    <td data-oc-col="g-{{ $layoutIndex }}"
                                                        @if($layoutTitle !== '') title="{{ $layoutTitle }}" @endif
                                                        @if($layoutAddr !== '') data-oc-addr="{{ $layoutAddr }}" @endif
                                                        @if($layoutIsSum) data-oc-sum="{{ $layoutFormula }}" @endif
                                                        @if((int) ($layoutCell['cs'] ?? 1) > 1) colspan="{{ (int) $layoutCell['cs'] }}" @endif
                                                        @if((int) ($layoutCell['rs'] ?? 1) > 1) rowspan="{{ (int) $layoutCell['rs'] }}" @endif>
                                                        <span class="js-oc-cell-value" @if($layoutTitle !== '') title="{{ $layoutTitle }}" @endif>{{ $layoutText }}</span>
                                                        @if($layoutFormula !== '')
                                                            <div class="oc-xl-formula" @if($layoutTitle !== '') title="{{ $layoutTitle }}" @endif>{{ $layoutFormula }}</div>
                                                        @endif
                                                    </td>
                                                @endforeach
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                                @if(empty($showPositionTracking))
                                    @continue
                                @endif
                            @endif
                        @endif
                        @php
                            $kind = $row['kind'] ?? 'ok';
                            $lineId = (int) ($row['line_id'] ?? 0);
                            $selectedBid = $row['selected_bid_id'] ?? null;
                            $selectedRad = $row['selected_rad_bid_id'] ?? null;
                            $selectedMat = $row['selected_materijal_bid_id'] ?? null;
                            $selectedBidIds = is_array($row['selected_bid_ids'] ?? null) ? $row['selected_bid_ids'] : array_values(array_filter([(int) ($selectedBid ?? 0)]));
                            $selectedRadIds = is_array($row['selected_rad_bid_ids'] ?? null) ? $row['selected_rad_bid_ids'] : array_values(array_filter([(int) ($selectedRad ?? 0)]));
                            $selectedMatIds = is_array($row['selected_materijal_bid_ids'] ?? null) ? $row['selected_materijal_bid_ids'] : array_values(array_filter([(int) ($selectedMat ?? 0)]));
                            $hasAnySelection = $selectedBidIds !== [] || $selectedRadIds !== [] || $selectedMatIds !== [];
                            $predmerPicked = ! $hasAnySelection;
                            $faliMaterijal = ! empty($row['fali_materijal']);
                            $faliIzvodjenje = ! empty($row['fali_izvodjenje']);
                            $faliKolicina = ! empty($row['fali_kolicina']);
                            $faliPokrice = $faliMaterijal || $faliIzvodjenje || $faliKolicina;
                            $faliBadgeText = match (true) {
                                $faliKolicina && $faliIzvodjenje => 'Samo materijal — fali izvođenje + količina',
                                $faliKolicina && $faliMaterijal => 'Samo rad — fali materijal + količina',
                                $faliKolicina => 'Količina ponude ne pokriva predmer',
                                $faliIzvodjenje => 'Samo materijal — fali izvođenje',
                                default => 'Samo rad — fali materijal',
                            };
                            $naknadniRadovi = ! empty($row['naknadni_radovi']);
                            $sourceFile = trim((string) ($row['source_file'] ?? ''));
                            $sourceSheet = trim((string) ($row['source_sheet'] ?? ''));
                            $opisFileTip = $sourceFile !== ''
                                ? ('Fajl: '.$sourceFile.($sourceSheet !== '' ? ' · Sheet: '.$sourceSheet : ''))
                                : ($sourceSheet !== '' ? 'Sheet: '.$sourceSheet : '');
                            $matchKey = (string) ($row['match_key'] ?? '');
                            $izmenaPicks = is_array($comparison->meta['jc_izmena_pick'][(string) $lineId] ?? null)
                                ? $comparison->meta['jc_izmena_pick'][(string) $lineId]
                                : [];
                            $rowNotes = is_array(($cellNotes ?? [])[$matchKey] ?? null) ? $cellNotes[$matchKey] : [];
                            $canWriteCell = (($canEditObrada ?? false) || ! empty($predmerOnly)) && ! ($izlaznaLocked ?? false);
                            $composedRow = $composedByLine->get($lineId);
                            $pecatLinije = is_array($comparison->meta['pecat_linije'] ?? null) ? $comparison->meta['pecat_linije'] : [];
                            $pecatLinija = is_array($pecatLinije[(string) $lineId] ?? null) ? $pecatLinije[(string) $lineId] : null;
                            $pecatBidId = (int) ($pecatLinija['bid_id'] ?? 0);
                            $pecatObjedinjeno = ! empty($pecatLinija['objedinjeno'])
                                || (($pecatLinija['source'] ?? '') === 'predmer_fi_objedinjeno');
                            $pecatNaIzboru = $hasAnySelection && (
                                $pecatObjedinjeno
                                || ($pecatBidId > 0 && (
                                    (int) ($selectedBid ?? 0) === $pecatBidId
                                    || (int) ($selectedRad ?? 0) === $pecatBidId
                                    || (int) ($selectedMat ?? 0) === $pecatBidId
                                    || in_array($pecatBidId, $selectedBidIds, true)
                                    || in_array($pecatBidId, $selectedRadIds, true)
                                    || in_array($pecatBidId, $selectedMatIds, true)
                                ))
                            );
                            $izborFi = is_array($comparison->meta['izbor_fi'][(string) $lineId] ?? null)
                                ? $comparison->meta['izbor_fi'][(string) $lineId]
                                : null;
                            $hasOfferSelection = ! $predmerPicked;
                            if ($pecatNaIzboru && isset($pecatLinija['margin_percent'])) {
                                $appliedFi = (float) $pecatLinija['margin_percent'];
                            } elseif ($hasOfferSelection && isset($izborFi['margin_percent'])) {
                                $appliedFi = (float) $izborFi['margin_percent'];
                            } elseif ($hasOfferSelection && ($marginDefined ?? false)) {
                                // Default FI = TEP 0.
                                $appliedFi = (float) ($marginPercent ?? 0);
                            } else {
                                $appliedFi = null;
                            }
                            $lineMargin = $appliedFi ?? 0.0;
                            $marginFactor = $appliedFi !== null ? (1 + ($lineMargin / 100)) : 1.0;
                            $fiForBadge = $appliedFi;
                            if ($fiForBadge === null && $hasOfferSelection) {
                                $fiForBadge = (float) ($marginPercent ?? 0);
                            }
                            $fiBadgeLabel = null;
                            if ($fiForBadge !== null) {
                                $fiBadgeLabel = abs($fiForBadge - round($fiForBadge)) < 0.0001
                                    ? (string) (int) round($fiForBadge)
                                    : rtrim(rtrim(number_format($fiForBadge, 2, ',', ''), '0'), ',');
                            }
                            $composedCenaRaw = is_array($composedRow) && ($composedRow['cena'] ?? null) !== null && ($composedRow['cena'] ?? '') !== ''
                                ? (float) $composedRow['cena']
                                : null;
                            $writeSelectedToPredmer = false;
                            $showFiOnPredmer = false;
                            $canOpenFiForm = ! empty($canAdjustSelectedFi) && $hasOfferSelection && empty($hidePredmerPrices);
                            $formulaQty = null;
                            $formulaQtyCells = is_array($row['grid_cells'] ?? null) ? $row['grid_cells'] : [];
                            if ($blockFormulaKol !== null && $blockFormulaKol !== '') {
                                $formulaQty = $ocGridNumber($formulaQtyCells[$blockFormulaKol] ?? $formulaQtyCells[(string) $blockFormulaKol] ?? null);
                            }
                            if ($formulaQty === null) {
                                foreach ($excelHeaders as $qtyHeaderIndex => $qtyHeaderLabel) {
                                    if (\App\Support\PredmerHeaderColumns::kind(\App\Support\PredmerHeaderColumns::scalarLabel($qtyHeaderLabel)) !== 'kolicina') {
                                        continue;
                                    }
                                    $parsedQty = $ocGridNumber($formulaQtyCells[$qtyHeaderIndex] ?? $formulaQtyCells[(string) $qtyHeaderIndex] ?? null);
                                    if ($parsedQty !== null) {
                                        $formulaQty = $parsedQty;
                                        break;
                                    }
                                }
                            }
                            if ($formulaQty === null && is_array($composedRow) && ($composedRow['kolicina'] ?? null) !== null && $composedRow['kolicina'] !== '') {
                                $formulaQty = (float) $composedRow['kolicina'];
                            }
                            if ($formulaQty === null && $row['predmer_kolicina'] !== null && $row['predmer_kolicina'] !== '') {
                                $formulaQty = (float) $row['predmer_kolicina'];
                            }
                            $fiSplitMargins = \App\Support\PredmerFiSplit::differingMargins(
                                is_array($comparison->meta) ? $comparison->meta : [],
                                (int) $lineId,
                                (int) ($selectedRad ?? 0),
                                (int) ($selectedMat ?? 0),
                                ($marginDefined ?? false) ? (float) ($marginPercent ?? 0) : null
                            );
                            $fiSplitClient = null;
                            $marginedUnit = ($writeSelectedToPredmer && $composedCenaRaw !== null)
                                ? \App\Support\OfferPriceFormat::round($composedCenaRaw * $marginFactor, $priceFormat)
                                : null;
                            $marginedTotal = ($marginedUnit !== null && $formulaQty !== null)
                                ? round($formulaQty * $marginedUnit, 4)
                                : null;
                            if ($fiSplitMargins !== null) {
                                $jcAmounts = is_array($comparison->meta['jc_izmena_amount'][(string) $lineId] ?? null)
                                    ? $comparison->meta['jc_izmena_amount'][(string) $lineId]
                                    : [];
                                $rawBidUnit = function (int $bidId, string $slot) use ($row, $jcAmounts, $izmenaPicks): ?float {
                                    if ((int) ($izmenaPicks[$slot] ?? 0) === $bidId && isset($jcAmounts[$slot]) && is_numeric($jcAmounts[$slot])) {
                                        return (float) $jcAmounts[$slot];
                                    }
                                    $cell = $row['bids'][$bidId]['cena'] ?? ($row['bids'][(string) $bidId]['cena'] ?? null);

                                    return is_numeric($cell) ? (float) $cell : null;
                                };
                                $splitPack = function (string $key, int $bidId, float $fi) use ($bidLabels, $rawBidUnit, $priceFormat): array {
                                    $unit = $rawBidUnit($bidId, $key === 'rad' ? 'rad' : 'materijal');
                                    $out = $unit !== null
                                        ? \App\Support\OfferPriceFormat::round($unit * (1 + ($fi / 100)), $priceFormat)
                                        : null;

                                    return [
                                        'bid_id' => $bidId,
                                        'label' => $bidLabels[$bidId] ?? ('Ponuda '.$bidId),
                                        'unit' => $unit,
                                        'fi' => $fi,
                                        'out' => $out,
                                    ];
                                };
                                $fiSplitClient = [
                                    'rad' => $splitPack('rad', (int) $selectedRad, (float) $fiSplitMargins['rad']),
                                    'mat' => $splitPack('mat', (int) $selectedMat, (float) $fiSplitMargins['materijal']),
                                ];
                                $radOut = $fiSplitClient['rad']['out'];
                                $matOut = $fiSplitClient['mat']['out'];
                                if ($radOut !== null || $matOut !== null) {
                                    $marginedUnit = (float) ($radOut ?? 0) + (float) ($matOut ?? 0);
                                    $marginedTotal = $formulaQty !== null ? round($formulaQty * $marginedUnit, 4) : null;
                                    $offerUnitRaw = (float) ($fiSplitClient['rad']['unit'] ?? 0) + (float) ($fiSplitClient['mat']['unit'] ?? 0);
                                }
                            }
                            $pecatHasUnit = $pecatNaIzboru
                                && isset($pecatLinija['cena'])
                                && is_numeric($pecatLinija['cena']);
                            if ($fiSplitClient === null && $pecatHasUnit) {
                                // Pečat već nosi JC × (1+FI/100) — prikaži to, ne računaj ponovo preko nulte.
                                $marginedUnit = (float) $pecatLinija['cena'];
                                $marginedTotal = isset($pecatLinija['ukupno']) && is_numeric($pecatLinija['ukupno'])
                                    ? (float) $pecatLinija['ukupno']
                                    : $marginedTotal;
                                $writeSelectedToPredmer = true;
                                $showFiOnPredmer = $appliedFi !== null;
                                if (isset($pecatLinija['unit']) && is_numeric($pecatLinija['unit'])) {
                                    $offerUnitRaw = (float) $pecatLinija['unit'];
                                }
                            }
                            $predmerJcIzmena = is_array($comparison->meta['predmer_jc_izmena'][(string) $lineId] ?? null)
                                ? $comparison->meta['predmer_jc_izmena'][(string) $lineId]
                                : null;
                            if (! isset($offerUnitRaw)) {
                                $offerUnitRaw = null;
                            }
                            if ($fiSplitClient === null && $offerUnitRaw === null) {
                                $offerUnitRaw = ($hasOfferSelection && $composedCenaRaw !== null && empty($hidePredmerPrices))
                                    ? $composedCenaRaw
                                    : null;
                            }
                            $hasPredmerJcIzmena = $fiSplitClient === null
                                && is_array($predmerJcIzmena)
                                && isset($predmerJcIzmena['cena'])
                                && is_numeric($predmerJcIzmena['cena']);
                            if ($hasPredmerJcIzmena) {
                                $marginedUnit = (float) $predmerJcIzmena['cena'];
                                $marginedTotal = isset($predmerJcIzmena['ukupno']) && is_numeric($predmerJcIzmena['ukupno'])
                                    ? (float) $predmerJcIzmena['ukupno']
                                    : (($formulaQty !== null) ? round($formulaQty * $marginedUnit, 4) : null);
                                if (isset($predmerJcIzmena['unit']) && is_numeric($predmerJcIzmena['unit'])) {
                                    $offerUnitRaw = (float) $predmerJcIzmena['unit'];
                                }
                                $writeSelectedToPredmer = true;
                                $showFiOnPredmer = isset($predmerJcIzmena['margin_percent']) || $appliedFi !== null;
                            }
                            // Izbor bez pečata/izmene: FI iz nulte / TEP 0 na sirovu JC.
                            if ($hasOfferSelection && $composedCenaRaw !== null && empty($hidePredmerPrices)
                                && ! $pecatHasUnit && ! $hasPredmerJcIzmena && $fiSplitClient === null) {
                                $nultaPercentNow = \App\Support\NultaKalkulacija::percent($comparison, (int) $lineId);
                                $marginedUnit = \App\Support\OfferPriceFormat::round(
                                    \App\Support\NultaKalkulacija::withFi($composedCenaRaw, $nultaPercentNow),
                                    $priceFormat
                                );
                                $marginedTotal = ($marginedUnit !== null && $formulaQty !== null)
                                    ? round($formulaQty * (float) $marginedUnit, 4)
                                    : null;
                                $writeSelectedToPredmer = true;
                                $showFiOnPredmer = $nultaPercentNow !== null || $appliedFi !== null;
                                $offerUnitRaw = $composedCenaRaw;
                            } elseif ($hasOfferSelection && empty($hidePredmerPrices) && ($pecatHasUnit || $hasPredmerJcIzmena || $fiSplitClient !== null)) {
                                $writeSelectedToPredmer = true;
                                if ($appliedFi !== null) {
                                    $showFiOnPredmer = true;
                                }
                                if ($offerUnitRaw === null && $composedCenaRaw !== null) {
                                    $offerUnitRaw = $composedCenaRaw;
                                }
                            }
                            $composedCena = $marginedUnit !== null ? $fmtPrice($marginedUnit) : null;
                            $composedUkupno = $marginedTotal !== null ? $fmtPrice($marginedTotal) : null;
                            $rowUkupnoMarza = '';
                            if (empty($row['van_obrade']) && empty($row['nije_pozicija']) && $marginedTotal !== null) {
                                $rowUkupnoMarza = (string) $marginedTotal;
                            }
                            $predmerFiBadgeHtml = '';
                            $directPredmerPrice = is_array($predmerJcIzmena)
                                && ($predmerJcIzmena['source'] ?? '') === 'objedinjeno';
                            $directWithoutFi = $directPredmerPrice && ! isset($predmerJcIzmena['margin_percent']);
                            $directFiPercent = null;
                            if ($directPredmerPrice && empty($hidePredmerPrices)) {
                                if (isset($predmerJcIzmena['margin_percent']) && is_numeric($predmerJcIzmena['margin_percent'])) {
                                    $directFiPercent = (float) $predmerJcIzmena['margin_percent'];
                                } elseif (! empty($marginDefined)) {
                                    $directFiPercent = (float) ($marginPercent ?? 0);
                                }
                            }
                            $directMarginLabel = null;
                            if ($directFiPercent !== null) {
                                $directMarginLabel = abs($directFiPercent - round($directFiPercent)) < 0.0001
                                    ? (string) (int) round($directFiPercent)
                                    : rtrim(rtrim(number_format($directFiPercent, 2, ',', ''), '0'), ',');
                                $fiForBadge = $directFiPercent;
                                $directClick = ! empty($canAdjustSelectedFi) ? ' role="button" tabindex="0"' : '';
                                $directClass = 'oc-fi-badge js-oc-fi-badge'.(! empty($canAdjustSelectedFi) ? ' js-oc-fi-edit' : '');
                                $directTitle = ! empty($canAdjustSelectedFi) ? 'Izmena FI % ili jedinične cene' : 'FI iz TEP 0';
                                $predmerFiBadgeHtml = '<span class="'.$directClass.'"'.$directClick.' title="'.e($directTitle).'">FI '.e($directMarginLabel).'%</span>';
                            } elseif ($showFiOnPredmer && ! $directWithoutFi) {
                                $fiClick = ! empty($canOpenFiForm) ? ' role="button" tabindex="0"' : '';
                                $fiClass = 'oc-fi-badge js-oc-fi-badge'.(! empty($canOpenFiForm) ? ' js-oc-fi-edit' : '');
                                if (is_array($fiSplitClient)) {
                                    $fiPct = function ($n): string {
                                        $n = (float) $n;

                                        return abs($n - round($n)) < 0.0001
                                            ? (string) (int) round($n)
                                            : rtrim(rtrim(number_format($n, 2, ',', ''), '0'), ',');
                                    };
                                    $radFi = $fiPct(is_array($fiSplitClient['rad'] ?? null) ? ($fiSplitClient['rad']['fi'] ?? 0) : 0);
                                    $matFi = $fiPct(is_array($fiSplitClient['mat'] ?? null) ? ($fiSplitClient['mat']['fi'] ?? 0) : 0);
                                    $predmerFiBadgeHtml = '<button type="button" class="oc-fi-badge js-oc-fi-badge oc-fi-split js-oc-fi-combo" title="Klik za obračun izabranih cena">'
                                        .'Rad '.e($radFi).'% + Mat '.e($matFi).'%</button>';
                                } else {
                                    $fiTitle = ! empty($canOpenFiForm) ? 'Izmena FI % ili jedinične cene' : 'FI dodat pri izboru / pečatu';
                                    $predmerFiBadgeHtml = '<span class="'.$fiClass.'"'.$fiClick.' title="'.e($fiTitle).'">FI '.e((string) $fiBadgeLabel).'%</span>';
                                }
                            }
                            $rowOpisPlain = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($row['opis_html'] ?? $row['opis'] ?? ''))) ?? '');
                            if ($rowOpisPlain === '' && is_array($row['grid_cells'] ?? null)) {
                                foreach ($row['grid_cells'] as $gcProbe) {
                                    $gcText = trim(preg_replace('/\s+/u', ' ', is_scalar($gcProbe) ? (string) $gcProbe : '') ?? '');
                                    if ($gcText !== '' && \App\Models\OfferComparisonLine::opisIsMeasurementClause($gcText)) {
                                        $rowOpisPlain = $gcText;
                                        break;
                                    }
                                }
                            }
                            $isObracunRow = \App\Models\OfferComparisonLine::opisIsMeasurementClause($rowOpisPlain);
                            $prevIsNijePozicija = is_array($prevPredmerRowForInclude)
                                && ! empty($prevPredmerRowForInclude['nije_pozicija'])
                                && empty($prevPredmerRowForInclude['van_obrade'])
                                && ! empty($prevPredmerRowForInclude['in_predmer']);
                            $prevCanTakeJm = is_array($prevPredmerRowForInclude)
                                && empty($prevPredmerRowForInclude['van_obrade'])
                                && ! empty($prevPredmerRowForInclude['in_predmer']);
                            // 1) Red bez sačuvanog JM/kol. 2) Red „Obračun…” ispod pozicije (tu su JM/količina u Excelu).
                            $showIncludeObrada = ($canEditObrada ?? false) && ! ($izlaznaLocked ?? false) && empty($row['van_obrade']) && ! empty($row['in_predmer']) && (
                                ! empty($row['nije_pozicija'])
                                || ($isObracunRow && ($prevIsNijePozicija || $prevCanTakeJm))
                            );
                            $includeTargetLineId = ($isObracunRow && $prevCanTakeJm)
                                ? (int) ($prevPredmerRowForInclude['line_id'] ?? $lineId)
                                : $lineId;
                            $includeObradaLabel = ($isObracunRow && $prevCanTakeJm)
                                ? 'Uključi poziciju iznad'
                                : 'Uključi u obradu';
                            // Uvek levo (pin šifra/redni ili kolona 0) — inače dugme u Opisu nestane u uskoj Excel visini reda.
                            $includeObradaAt = null;
                            if ($showIncludeObrada && $useExcelGrid) {
                                foreach ($excelHeaders as $incIdx => $incLabel) {
                                    $incPin = $pinIndexes[(int) $incIdx] ?? null;
                                    if ($incPin === 'sifra' || $incPin === 'redni') {
                                        $includeObradaAt = (int) $incIdx;
                                        break;
                                    }
                                }
                                if ($includeObradaAt === null) {
                                    foreach ($excelHeaders as $incIdx => $incLabel) {
                                        $incKind = \App\Support\PredmerHeaderColumns::kind(
                                            \App\Support\PredmerHeaderColumns::scalarLabel($incLabel)
                                        );
                                        if ($incKind === 'sifra' || $incKind === 'redni_broj') {
                                            $includeObradaAt = (int) $incIdx;
                                            break;
                                        }
                                    }
                                }
                                if ($includeObradaAt === null) {
                                    $includeObradaAt = 0;
                                }
                            }
                        @endphp
                        <tr class="js-cmp-row {{ $hasAnySelection ? 'oc-row-selected-price' : '' }} {{ $faliPokrice ? 'oc-fali-materijal' : '' }} {{ $naknadniRadovi ? 'oc-naknadni-row' : '' }} {{ $showIncludeObrada ? 'oc-needs-include' : '' }}"
                            data-oc-sifra="{{ trim((string) (($row['sifra'] ?? '') !== '' && ($row['sifra'] ?? null) !== null ? $row['sifra'] : ($row['redni_broj'] ?? ''))) }}"
                            data-oc-opis="{{ \Illuminate\Support\Str::limit(trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) ($row['opis_html'] ?? '')))), 140) }}"
                            data-oc-kolicina="{{ $formulaQty !== null ? $formulaQty : '' }}"
                            @if(! empty($row['row_height_px'])) style="{{ $showIncludeObrada ? 'min-height' : 'height' }}: {{ max((int) $row['row_height_px'], $showIncludeObrada ? 72 : 0) }}px;" @endif
                            data-cmp-kinds="{{ implode(' ', array_merge($row['filters'] ?? [$kind], $faliPokrice ? ['fali_materijal'] : [], $naknadniRadovi ? ['naknadni'] : [])) }}"
                            data-line-id="{{ $lineId }}"
                            data-predmer-file="{{ $sourceFile !== '' ? $sourceFile : '__other__' }}"
                            data-source-sheet="{{ $sourceSheet }}"
                            data-selected-bid="{{ $selectedBid ?? '' }}"
                            data-selected-rad="{{ $selectedRad ?? '' }}"
                            data-selected-mat="{{ $selectedMat ?? '' }}"
                            data-selected-bids="{{ implode(',', array_map('intval', $selectedBidIds)) }}"
                            data-selected-rads="{{ implode(',', array_map('intval', $selectedRadIds)) }}"
                            data-selected-mats="{{ implode(',', array_map('intval', $selectedMatIds)) }}"
                            data-qty-short-bids="{{ implode(',', array_map('intval', is_array($row['qty_short_bid_ids'] ?? null) ? $row['qty_short_bid_ids'] : [])) }}"
                            data-fali-materijal="{{ $faliPokrice ? '1' : '0' }}"
                            data-van-obrade="{{ ! empty($row['van_obrade']) ? '1' : '0' }}"
                            data-nije-pozicija="{{ ! empty($row['nije_pozicija']) ? '1' : '0' }}"
                            data-in-predmer="{{ ! empty($row['in_predmer']) ? '1' : '0' }}"
                            data-izmena-puna="{{ (int) ($izmenaPicks['puna'] ?? 0) ?: '' }}"
                            data-izmena-rad="{{ (int) ($izmenaPicks['rad'] ?? 0) ?: '' }}"
                            data-izmena-materijal="{{ (int) ($izmenaPicks['materijal'] ?? 0) ?: '' }}"
                            data-applied-fi="{{ ($nultaRowFi = \App\Support\NultaKalkulacija::percent($comparison, (int) $lineId)) !== null ? $nultaRowFi : '' }}"
                            data-direct-fi="{{ ($directPredmerPrice ?? false) && ($directFiPercent ?? null) !== null ? $directFiPercent : '' }}"
                            @if(is_array($fiSplitClient ?? null)) data-fi-split="@json($fiSplitClient)" @endif
                            data-nulta-cena="{{ ($hasOfferSelection && $composedCenaRaw !== null && empty($hidePredmerPrices)) ? $composedCenaRaw : '' }}"
                            data-offer-unit="{{ $offerUnitRaw !== null ? $offerUnitRaw : '' }}"
                            data-composed-cena="{{ ((($writeSelectedToPredmer ?? false) || ($directMarginLabel ?? null) !== null) && $marginedUnit !== null && empty($hidePredmerPrices)) ? $marginedUnit : '' }}"
                            data-composed-ukupno="{{ ($writeSelectedToPredmer && $marginedTotal !== null && empty($hidePredmerPrices)) ? $marginedTotal : '' }}"
                            data-ukupno-marza="{{ !empty($hidePredmerPrices) ? '' : $rowUkupnoMarza }}">
                            @if($useExcelGrid)
                                @foreach($excelHeaders as $cellIndex => $headerLabel)
                                    @php
                                        $gridCellRaw = $row['grid_cells'][$cellIndex] ?? '';
                                        if (is_array($gridCellRaw)) {
                                            $parts = [];
                                            array_walk_recursive($gridCellRaw, function ($item) use (&$parts) {
                                                if (is_string($item) || is_numeric($item)) {
                                                    $text = trim((string) $item);
                                                    if ($text !== '') {
                                                        $parts[] = $text;
                                                    }
                                                }
                                            });
                                            $gridCell = trim(implode(' ', $parts));
                                        } elseif (is_string($gridCellRaw) || is_numeric($gridCellRaw)) {
                                            $gridCell = trim((string) $gridCellRaw);
                                        } else {
                                            $gridCell = '';
                                        }
                                        $formulaRaw = is_array($row['grid_formulas'] ?? null) ? ($row['grid_formulas'][$cellIndex] ?? '') : '';
                                        $formulaText = is_string($formulaRaw) && str_starts_with(ltrim($formulaRaw), '=') ? ltrim($formulaRaw) : '';
                                        $headerKind = \App\Support\PredmerHeaderColumns::kind(\App\Support\PredmerHeaderColumns::scalarLabel($headerLabel));
                                        $isUkupnoCell = $headerKind === 'ukupno'
                                            || ($blockFormulaUk !== null && (int) $cellIndex === (int) $blockFormulaUk
                                                && ! in_array($headerKind, ['kolicina', 'cena', 'cena_rad', 'cena_materijal', 'opis', 'jm'], true));
                                        $isKolicinaCell = $headerKind === 'kolicina'
                                            || ($blockFormulaKol !== null && (int) $cellIndex === (int) $blockFormulaKol);
                                        $isJmCell = $headerKind === 'jm'
                                            || ($blockFormulaJm !== null && (int) $cellIndex === (int) $blockFormulaJm);
                                        $isCenaCell = ! $isUkupnoCell && ! $isKolicinaCell && ! $isJmCell && (
                                            in_array($headerKind, ['cena', 'cena_rad', 'cena_materijal'], true)
                                            || ($blockFormulaCena !== null && (int) $cellIndex === (int) $blockFormulaCena && $headerKind !== 'ukupno')
                                            || ($blockFormulaCenaRad !== null && (int) $cellIndex === (int) $blockFormulaCenaRad && $headerKind !== 'ukupno')
                                            || ($blockFormulaCenaMat !== null && (int) $cellIndex === (int) $blockFormulaCenaMat && $headerKind !== 'ukupno')
                                        );
                                        $isPriceCell = $isCenaCell || $isUkupnoCell;
                                        $blankPriceColumn = ! empty($predmerOnly) && $isPriceCell;
                                        $jcRole = null;
                                        if ($isCenaCell) {
                                            if ($headerKind === 'cena_rad' || ($blockFormulaCenaRad !== null && (int) $cellIndex === (int) $blockFormulaCenaRad)) {
                                                $jcRole = 'cena_rad';
                                            } elseif ($headerKind === 'cena_materijal' || ($blockFormulaCenaMat !== null && (int) $cellIndex === (int) $blockFormulaCenaMat)) {
                                                $jcRole = 'cena_materijal';
                                            } else {
                                                $jcRole = 'cena';
                                            }
                                        }
                                        // Razdvoji rad/materijal od objedinjene JC — JS inače pregazi sve „cena” ćelije.
                                        $predmerKind = $jcRole ?: ($isCenaCell ? 'cena' : ($isUkupnoCell ? 'ukupno' : ($isKolicinaCell ? 'kolicina' : ($isJmCell ? 'jm' : null))));
                                        $originalPrice = $gridCell !== '' ? $gridCell : '—';
                                        $displayPrice = $originalPrice;
                                        // Izbor/pečat: sve JC kolone (rad / materijal / objedinjeno), ne samo ukupno.
                                        $splitRadOut = is_array($fiSplitClient ?? null) && isset($fiSplitClient['rad']['out']) && is_numeric($fiSplitClient['rad']['out'])
                                            ? (float) $fiSplitClient['rad']['out']
                                            : null;
                                        $splitMatOut = is_array($fiSplitClient ?? null) && isset($fiSplitClient['mat']['out']) && is_numeric($fiSplitClient['mat']['out'])
                                            ? (float) $fiSplitClient['mat']['out']
                                            : null;
                                        // Pečat: izlazne JC rad/mat sa koeficijentom.
                                        if ($splitRadOut === null && is_array($pecatLinija ?? null) && isset($pecatLinija['cena_rad']) && is_numeric($pecatLinija['cena_rad'])) {
                                            $splitRadOut = (float) $pecatLinija['cena_rad'];
                                        }
                                        if ($splitMatOut === null && is_array($pecatLinija ?? null) && isset($pecatLinija['cena_materijal']) && is_numeric($pecatLinija['cena_materijal'])) {
                                            $splitMatOut = (float) $pecatLinija['cena_materijal'];
                                        }
                                        // Isti FI na R+M: differingMargins je null — ipak izračunaj delove za prikaz kolona.
                                        if ($splitRadOut === null && $splitMatOut === null
                                            && (int) ($selectedRad ?? 0) > 0 && (int) ($selectedMat ?? 0) > 0
                                            && $writeSelectedToPredmer) {
                                            $sameFiMargins = \App\Support\PredmerFiSplit::margins(
                                                is_array($comparison->meta) ? $comparison->meta : [],
                                                (int) $lineId,
                                                (int) $selectedRad,
                                                (int) $selectedMat,
                                                ($marginDefined ?? false) ? (float) ($marginPercent ?? 0) : null
                                            );
                                            if (is_array($sameFiMargins)) {
                                                $jcAmountsSame = is_array($comparison->meta['jc_izmena_amount'][(string) $lineId] ?? null)
                                                    ? $comparison->meta['jc_izmena_amount'][(string) $lineId]
                                                    : [];
                                                $rawSame = function (int $bidId, string $slotKey) use ($row, $jcAmountsSame, $izmenaPicks): ?float {
                                                    if ((int) ($izmenaPicks[$slotKey] ?? 0) === $bidId && isset($jcAmountsSame[$slotKey]) && is_numeric($jcAmountsSame[$slotKey])) {
                                                        return (float) $jcAmountsSame[$slotKey];
                                                    }
                                                    $cell = $row['bids'][$bidId]['cena'] ?? ($row['bids'][(string) $bidId]['cena'] ?? null);

                                                    return is_numeric($cell) ? (float) $cell : null;
                                                };
                                                $radUnitSame = $rawSame((int) $selectedRad, 'rad');
                                                $matUnitSame = $rawSame((int) $selectedMat, 'materijal');
                                                $fiR = (float) $sameFiMargins['rad'];
                                                $fiM = (float) $sameFiMargins['materijal'];
                                                $splitRadOut = $radUnitSame !== null
                                                    ? \App\Support\OfferPriceFormat::round($radUnitSame * (1 + ($fiR / 100)), $priceFormat)
                                                    : null;
                                                $splitMatOut = $matUnitSame !== null
                                                    ? \App\Support\OfferPriceFormat::round($matUnitSame * (1 + ($fiM / 100)), $priceFormat)
                                                    : null;
                                            }
                                        }
                                        $jcDisplay = null;
                                        $writeThisJc = false;
                                        if ($writeSelectedToPredmer && $isCenaCell) {
                                            if ($jcRole === 'cena_rad' && $splitRadOut !== null) {
                                                $writeThisJc = true;
                                                $jcDisplay = $fmtPrice($splitRadOut);
                                            } elseif ($jcRole === 'cena_materijal' && $splitMatOut !== null) {
                                                $writeThisJc = true;
                                                $jcDisplay = $fmtPrice($splitMatOut);
                                            } elseif ($jcRole === 'cena_rad' && (int) ($selectedRad ?? 0) > 0 && (int) ($selectedMat ?? 0) <= 0 && $composedCena !== null) {
                                                $writeThisJc = true;
                                                $jcDisplay = $composedCena;
                                            } elseif ($jcRole === 'cena_materijal' && (int) ($selectedMat ?? 0) > 0 && (int) ($selectedRad ?? 0) <= 0 && $composedCena !== null) {
                                                $writeThisJc = true;
                                                $jcDisplay = $composedCena;
                                            } elseif ($jcRole === 'cena' && $splitRadOut !== null && $splitMatOut !== null) {
                                                $writeThisJc = true;
                                                $jcDisplay = $fmtPrice((float) $splitRadOut + (float) $splitMatOut);
                                            } elseif ($jcRole === 'cena' && $composedCena !== null) {
                                                $writeThisJc = true;
                                                $jcDisplay = $composedCena;
                                            }
                                        }
                                        if (! empty($blankPriceColumn)) {
                                            $originalPrice = '';
                                            $displayPrice = '';
                                            $gridCell = '';
                                            $formulaText = '';
                                        } elseif (! empty($hidePredmerPrices) && $isPriceCell) {
                                            $originalPrice = '—';
                                            $displayPrice = '—';
                                        } elseif ($writeThisJc && $jcDisplay !== null) {
                                            $displayPrice = $jcDisplay;
                                        } elseif ($writeSelectedToPredmer && $predmerKind === 'ukupno' && $composedUkupno !== null) {
                                            $displayPrice = $composedUkupno;
                                        }
                                        // Objedinjena JC izmena ide samo u kolonu „rada i materijala” (jcRole=cena),
                                        // ne prepisuje kolonu „materijala” / „rada” — inače se ne vidi uneta vrednost tamo.
                                        if (empty($hidePredmerPrices) && is_array($predmerJcIzmena ?? null) && isset($predmerJcIzmena['cena']) && is_numeric($predmerJcIzmena['cena'])) {
                                            if ($jcRole === 'cena') {
                                                $displayPrice = $fmtPrice((float) $predmerJcIzmena['cena']);
                                            } elseif ($predmerKind === 'ukupno' && isset($predmerJcIzmena['ukupno']) && is_numeric($predmerJcIzmena['ukupno'])) {
                                                $displayPrice = $fmtPrice((float) $predmerJcIzmena['ukupno']);
                                            }
                                        }
                                        $recapFormulaRaw = is_array($row['grid_formula_values'] ?? null) ? ($row['grid_formula_values'][$cellIndex] ?? '') : '';
                                        $recapFormulaNumber = is_numeric($recapFormulaRaw) ? (float) $recapFormulaRaw : null;
                                        $headerField = \App\Support\PredmerHeaderColumns::field(\App\Support\PredmerHeaderColumns::scalarLabel($headerLabel));
                                        $formulaCalculates = $formulaText !== '' && (
                                            preg_match('/\bSUM(?:IF)?\s*\(/i', $formulaText) === 1
                                            || preg_match('/[+\-*\/]/', $formulaText) === 1
                                        );
                                        $keepImportedFormat = ! $formulaCalculates && (
                                            in_array($headerField, ['sifra', 'opis', 'jm', 'isporuka'], true)
                                            || (! $isPriceCell && ! $isKolicinaCell && \App\Support\PredmerSifra::isCellCode($gridCell))
                                        );
                                        $cellNoteForDual = $rowNotes['g:'.$cellIndex] ?? null;
                                        $cellNoteTextDual = is_array($cellNoteForDual) ? trim((string) ($cellNoteForDual['text'] ?? '')) : '';
                                        if (preg_match('/^Pečat\s+[\d,.]+\s*%:\s*izlazn/u', $cellNoteTextDual) === 1) {
                                            $cellNoteTextDual = '';
                                        }
                                        // Ručni upis JC rad/materijal (light meta) — uvek ima prednost nad formulom/pečatom.
                                        $partIzmenaMap = is_array($comparison->meta['predmer_part_izmena'][(string) $lineId] ?? null)
                                            ? $comparison->meta['predmer_part_izmena'][(string) $lineId]
                                            : [];
                                        $partIzmena = ($jcRole && is_array($partIzmenaMap[$jcRole] ?? null))
                                            ? $partIzmenaMap[$jcRole]
                                            : null;
                                        if (empty($hidePredmerPrices) && is_array($partIzmena)) {
                                            $partText = trim((string) ($partIzmena['text'] ?? ''));
                                            if ($partText === '' && isset($partIzmena['cena']) && is_numeric($partIzmena['cena'])) {
                                                $partText = $fmtPrice((float) $partIzmena['cena']);
                                            }
                                            if ($partText !== '') {
                                                $displayPrice = $partText;
                                                if ($cellNoteTextDual === '') {
                                                    $cellNoteTextDual = $partText;
                                                }
                                            }
                                        }
                                        $isSplitJcCol = ($jcRole === 'cena_materijal' || $jcRole === 'cena_rad');
                                        $splitPrimaryPrice = null;
                                        if ($isSplitJcCol) {
                                            if ($cellNoteTextDual !== '') {
                                                $splitPrimaryPrice = $cellNoteTextDual;
                                            } elseif ($writeThisJc && $jcDisplay !== null) {
                                                $splitPrimaryPrice = $jcDisplay;
                                            } elseif ($displayPrice !== '' && $displayPrice !== '—') {
                                                $splitPrimaryPrice = $displayPrice;
                                            }
                                        }
                                        $keepSelectedPrice = ($writeThisJc ?? false)
                                            || ($isSplitJcCol && $splitPrimaryPrice !== null)
                                            || ($writeSelectedToPredmer && $isUkupnoCell && $composedUkupno !== null);
                                        $excelAddr = '';
                                        $excelRowNo = (int) ($row['excel_row'] ?? 0);
                                        if ($useExcelGrid && $excelRowNo > 0) {
                                            try {
                                                $excelAddr = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(((int) $cellIndex) + 1).$excelRowNo;
                                            } catch (\Throwable) {
                                                $excelAddr = '';
                                            }
                                        }
                                        $formulaTitle = $excelAddr;
                                        if ($formulaText !== '') {
                                            $formulaTitle = trim(($excelAddr !== '' ? $excelAddr.' — ' : '').$formulaText);
                                        }
                                        $formulaIsSum = preg_match('/\bSUM(?:IF)?\s*\(/i', $formulaText) === 1;
                                        if (! \App\Support\PredmerSifra::isSpacedCode($gridCell) && ! $keepImportedFormat && ! $keepSelectedPrice && $recapFormulaNumber !== null && empty($hidePredmerPrices) && ($formulaText !== '' || $isUkupnoCell)) {
                                            $linkedPrice = $fmtPrice($recapFormulaNumber);
                                            $displayPrice = $linkedPrice;
                                            $gridCell = $linkedPrice;
                                        }
                                        // Šifra: upisana vrednost je ono što se vidi. Original ostaje sitno, kao „Bilo”.
                                        $isSifraCell = $headerField === 'sifra' || (
                                            (int) $cellIndex === 0
                                            && trim((string) $headerLabel) !== ''
                                            && $headerField !== 'redni_broj'
                                            && ! $isPriceCell && ! $isKolicinaCell && ! $isJmCell
                                            && ! in_array($headerKind, ['opis', 'isporuka'], true)
                                        );
                                        $dualPriceOrOther = $cellNoteTextDual !== '' && ! $isSifraCell;
                                        $showDualPredmer = ! $isSifraCell && ($isKolicinaCell || $isJmCell || $isCenaCell || (! $isPriceCell));
                                        $cenaIzmenaVisible = $isCenaCell && $cellNoteTextDual !== '' && $showDualPredmer;
                                        $fiInline = '';
                                        $noteAmount = $cellNoteTextDual !== '' ? \App\Support\LocalizedNumber::parse($cellNoteTextDual) : null;
                                        $noteMatchesDirect = false;
                                        if ($noteAmount !== null && is_array($predmerJcIzmena ?? null)) {
                                            foreach (['cena', 'unit'] as $directKey) {
                                                if (isset($predmerJcIzmena[$directKey]) && is_numeric($predmerJcIzmena[$directKey])
                                                    && abs($noteAmount - (float) $predmerJcIzmena[$directKey]) < 0.05) {
                                                    $noteMatchesDirect = true;
                                                }
                                            }
                                        }
                                        $directFiCell = $isCenaCell || $noteMatchesDirect;
                                        if ($cellNoteTextDual !== '' && empty($hidePredmerPrices) && $directFiCell) {
                                            $inlinePct = null;
                                            if (is_array($predmerJcIzmena ?? null) && isset($predmerJcIzmena['margin_percent']) && is_numeric($predmerJcIzmena['margin_percent'])) {
                                                $inlinePct = (float) $predmerJcIzmena['margin_percent'];
                                            } elseif (! empty($marginDefined)) {
                                                $inlinePct = (float) ($marginPercent ?? 0);
                                            }
                                            if ($inlinePct !== null) {
                                                $fiInline = abs($inlinePct - round($inlinePct)) < 0.0001
                                                    ? (string) (int) round($inlinePct)
                                                    : rtrim(rtrim(number_format($inlinePct, 2, ',', ''), '0'), ',');
                                            } else {
                                                $fiInline = 'nije unesen';
                                            }
                                        }
                                        $cenaFiHtml = ($isCenaCell && empty($hidePredmerPrices)) ? ($predmerFiBadgeHtml ?? '') : '';
                                        if ($cenaFiHtml === '' && $cenaIzmenaVisible && empty($hidePredmerPrices)) {
                                            $noteFiKnown = ! empty($marginDefined);
                                            $noteFi = $noteFiKnown ? (float) ($marginPercent ?? 0) : null;
                                            $noteFiLabel = $noteFi === null
                                                ? 'nije unesen'
                                                : (abs($noteFi - round($noteFi)) < 0.0001
                                                    ? (string) (int) round($noteFi)
                                                    : rtrim(rtrim(number_format($noteFi, 2, ',', ''), '0'), ','));
                                            $noteFiClick = ($noteFiKnown && ! empty($canAdjustSelectedFi)) ? ' role="button" tabindex="0"' : '';
                                            $noteFiClass = 'oc-fi-badge js-oc-fi-badge'.(($noteFiKnown && ! empty($canAdjustSelectedFi)) ? ' js-oc-fi-edit' : '');
                                            $noteFiTitle = ! $noteFiKnown ? 'FI nije unesen' : (! empty($canAdjustSelectedFi) ? 'Izmena FI % ili jedinične cene' : 'FI iz TEP 0');
                                            $noteFiText = $noteFiKnown ? ('FI '.$noteFiLabel.'%') : 'nije unesen';
                                            $cenaFiHtml = '<span class="'.$noteFiClass.'"'.$noteFiClick.' title="'.e($noteFiTitle).'">'.e($noteFiText).'</span>';
                                        }
                                    @endphp
                                    @if(! empty($blankPriceColumn))
                                        @continue
                                    @endif
                                    @php
                                        // Osveži primarni broj posle eventualnog formula paint-a.
                                        if (! empty($isSplitJcCol)) {
                                            if ($cellNoteTextDual !== '') {
                                                $splitPrimaryPrice = $cellNoteTextDual;
                                            } elseif ($writeThisJc && $jcDisplay !== null) {
                                                $splitPrimaryPrice = $jcDisplay;
                                            } elseif ($displayPrice !== '' && $displayPrice !== '—') {
                                                $splitPrimaryPrice = $displayPrice;
                                            }
                                        }
                                        $splitShowOriginal = ! empty($isSplitJcCol)
                                            && $splitPrimaryPrice !== null
                                            && $originalPrice !== ''
                                            && $originalPrice !== '—'
                                            && $originalPrice !== $splitPrimaryPrice;
                                        // Ne koristi oc-cell-has-izmena na rad/mat — precrtava primarni broj.
                                        $tdHasIzmena = $dualPriceOrOther && $showDualPredmer
                                            && empty($isSplitJcCol)
                                            && ! (($jcRole === 'cena' || $jcRole === null) && $isCenaCell && ! empty($directPredmerPrice));
                                    @endphp
                                    <td class="{{ isset($pinIndexes[(int) $cellIndex]) ? 'oc-pin oc-pin-'.$pinIndexes[(int) $cellIndex] : '' }} {{ $isPriceCell ? 'js-oc-pick oc-pick-predmer '.($predmerPicked ? 'oc-picked-predmer' : '') : '' }} {{ $tdHasIzmena ? 'oc-cell-has-izmena' : '' }}"
                                        data-oc-col="g-{{ $cellIndex }}"
                                        @if($jcRole) data-oc-jc-role="{{ $jcRole }}" @endif
                                        @if($formulaTitle !== '') title="{{ $formulaTitle }}" @endif
                                        @if($excelAddr !== '') data-oc-addr="{{ $excelAddr }}" @endif
                                        @if($formulaIsSum) data-oc-sum="{{ $formulaText }}" @endif
                                        @if(isset($pinIndexes[(int) $cellIndex])) data-oc-pin="g-{{ (int) $cellIndex }}" @endif
                                        @if($isSifraCell) data-oc-field="sifra" @endif
                                        @if($isPriceCell) data-bid-id="" @endif>
                                        @include('offer-comparison.partials.cell-note', [
                                            'matchKey' => $matchKey !== '' ? $matchKey : ('line:'.$lineId),
                                            'cellKey' => 'g:'.$cellIndex,
                                            'note' => $rowNotes['g:'.$cellIndex] ?? null,
                                            'canWrite' => $canWriteCell,
                                            // FI popup samo na objedinjenoj JC; rad/materijal = inline upis.
                                            'fiEdit' => ! empty($canAdjustSelectedFi) && (
                                                (($jcRole === null || $jcRole === 'cena') && ($isCenaCell || $noteMatchesDirect || $fiInline !== ''))
                                            ),
                                            'fiClickable' => ! empty($canAdjustSelectedFi),
                                            'digitron' => $isCenaCell,
                                            'fiInline' => ($jcRole === 'cena_rad' || $jcRole === 'cena_materijal') ? '' : $fiInline,
                                            'fiBadgeHtml' => ($jcRole === 'cena_rad' || $jcRole === 'cena_materijal') ? '' : ($cenaIzmenaVisible ? $cenaFiHtml : ''),
                                            // Rad/mat: broj je u value span-u; bez dual precrtavanja i bez duplog note teksta.
                                            'showOriginalAndIzmena' => $showDualPredmer && ! $isSplitJcCol,
                                            'suppressNoteText' => $isSplitJcCol,
                                            'valueReplacesCell' => $isSifraCell,
                                            'forceSingleLine' => ($isKolicinaCell || $isJmCell || $isCenaCell || $isSifraCell),
                                        ])
                                        @foreach(($row['grid_images'][(string) $cellIndex] ?? $row['grid_images'][$cellIndex] ?? []) as $gridImage)
                                            <div>
                                                <img src="{{ route('offer-comparison.grid-image', [$comparison, $gridImage['file']]) }}"
                                                     alt=""
                                                     class="js-oc-grid-image"
                                                     title="Klikni za uvećanje"
                                                     style="max-width:100%;height:auto;max-height:{{ max(24, (int) ($gridImage['height'] ?? 24)) }}px;">
                                            </div>
                                        @endforeach
                                        @if((int) $cellIndex === 0)
                                            <div class="js-oc-fali-badge {{ $faliPokrice ? 'mb-1' : 'd-none' }}">
                                                <span class="badge text-bg-warning js-oc-fali-badge-text">{{ $faliBadgeText }}</span>
                                            </div>
                                            @if($naknadniRadovi)
                                                <div class="mb-1"><span class="badge text-bg-dark">Naknadna pozicija</span></div>
                                            @endif
                                            @if(($canEditObrada ?? false) && ! ($izlaznaLocked ?? false))
                                                <button type="button" class="oc-insert-below js-oc-insert-after" data-line-id="{{ $lineId }}" title="Ubaci naknadnu poziciju odmah ispod ovog reda" aria-label="Ubaci naknadnu poziciju ispod">+</button>
                                            @endif
                                        @endif
                                        {{--
                                        @if($showIncludeObrada && $includeObradaAt !== null && (int) $cellIndex === (int) $includeObradaAt)
                                            <div class="oc-include-obrada-wrap">
                                                <span class="badge text-bg-warning js-oc-nije-pozicija-badge">Nije u obradi</span>
                                                <button type="button"
                                                        class="oc-include-obrada js-oc-include-obrada"
                                                        data-line-id="{{ $includeTargetLineId }}"
                                                        data-source-line-id="{{ $lineId }}"
                                                        title="{{ $isObracunRow && $prevCanTakeJm
                                                            ? 'JM/količina su na ovom redu — uključuje poziciju iznad'
                                                            : 'Upiši JM i količinu iz Excela u obradu' }}">
                                                    {{ $includeObradaLabel }}
                                                </button>
                                            </div>
                                        @endif
                                        --}}
                                        @if($isSifraCell)
                                            <span class="js-oc-cell-value fw-semibold"
                                                  data-oc-original="{{ $gridCell }}"
                                                  @if($formulaTitle !== '') title="{{ $formulaTitle }}" @endif>{{ $cellNoteTextDual !== '' ? $cellNoteTextDual : ($gridCell !== '' ? $gridCell : '—') }}</span>
                                            @if($cellNoteTextDual !== '' && $cellNoteTextDual !== $gridCell)
                                                <div class="text-muted small js-oc-sifra-bilo">Bilo: {{ $gridCell !== '' ? $gridCell : '—' }}</div>
                                            @endif
                                        @elseif($isPriceCell)
                                            @unless(! empty($blankPriceColumn))
                                                @if(! empty($splitShowOriginal))
                                                    <span class="oc-cell-original-label" style="display:block">Original</span>
                                                    <span class="text-muted small text-decoration-line-through d-block">{{ $originalPrice }}</span>
                                                @elseif(empty($isSplitJcCol))
                                                    <span class="oc-cell-original-label">Original</span>
                                                @endif
                                            @endunless
                                            <span class="js-oc-cell-value js-oc-pick-value fw-semibold"
                                                  data-oc-predmer-kind="{{ $predmerKind }}"
                                                  @if($jcRole) data-oc-jc-role="{{ $jcRole }}" @endif
                                                  data-oc-original="{{ $originalPrice }}"
                                                  @if($formulaTitle !== '' && empty($blankPriceColumn)) title="{{ $formulaTitle }}" @endif>{{ ! empty($blankPriceColumn) ? '' : (
                                                      ! empty($isSplitJcCol) && $splitPrimaryPrice !== null
                                                          ? $splitPrimaryPrice
                                                          : ($isCenaCell && $cellNoteTextDual !== '' ? $originalPrice : $displayPrice)
                                                  ) }}</span>@if($predmerKind === 'cena' && empty($blankPriceColumn) && empty($cenaIzmenaVisible)){!! $cenaFiHtml !!}@endif
                                        @else
                                            <span class="oc-cell-original-label">Original</span>
                                            <span class="js-oc-cell-value"
                                                  @if($formulaTitle !== '') title="{{ $formulaTitle }}" @endif
                                                  @if($predmerKind) data-oc-predmer-kind="{{ $predmerKind }}" @endif
                                                  data-oc-original="{{ $gridCell !== '' ? $gridCell : '' }}">{{ $gridCell !== '' ? $gridCell : '' }}</span>@if($gridCell === '')<span class="text-muted" @if($formulaTitle !== '') title="{{ $formulaTitle }}" @endif>—</span>@endif
                                        @endif
                                        @if($formulaText !== '' && (empty($hidePredmerPrices) || ! $isPriceCell))
                                            <div class="oc-xl-formula" title="{{ $formulaTitle !== '' ? $formulaTitle : 'Formula iz Excela' }}">{{ $formulaText }}</div>
                                        @endif
                                    </td>
                                @endforeach
                            @else
                            @php
                                $pSifraOrig = trim((string) ($row['sifra'] ?: ''));
                                $pOpisOrig = trim(strip_tags((string) ($row['opis_html'] ?? $row['opis'] ?? '')));
                                $pJmOrig = trim((string) ($row['jm'] ?? ''));
                                $pKolOrig = ($row['predmer_kolicina'] === null || $row['predmer_kolicina'] === '')
                                    ? ''
                                    : $fmt($row['predmer_kolicina']);
                                $pSifraNote = is_array($rowNotes['p:sifra'] ?? null) ? trim((string) ($rowNotes['p:sifra']['text'] ?? '')) : '';
                                $pOpisNote = is_array($rowNotes['p:opis'] ?? null) ? trim((string) ($rowNotes['p:opis']['text'] ?? '')) : '';
                                $pJmNote = is_array($rowNotes['p:jm'] ?? null) ? trim((string) ($rowNotes['p:jm']['text'] ?? '')) : '';
                                $pKolNote = is_array($rowNotes['p:kol'] ?? null) ? trim((string) ($rowNotes['p:kol']['text'] ?? '')) : '';
                                $pIspNote = is_array($rowNotes['p:isporuka'] ?? null) ? trim((string) ($rowNotes['p:isporuka']['text'] ?? '')) : '';
                            @endphp
                            @php $pMatch = $matchKey !== '' ? $matchKey : ('line:'.$lineId); @endphp
                            <td data-oc-col="p-0">
                                @include('offer-comparison.partials.cell-note', ['matchKey' => $pMatch, 'cellKey' => 'p:status', 'note' => $rowNotes['p:status'] ?? null, 'canWrite' => $canWriteCell, 'showOriginalAndIzmena' => true])
                                <span class="js-oc-cell-value d-none" data-oc-original=""></span>
                                <div class="js-oc-fali-badge {{ $faliPokrice ? '' : 'd-none' }}">
                                    <span class="badge text-bg-warning js-oc-fali-badge-text">{{ $faliBadgeText }}</span>
                                </div>
                                @if($naknadniRadovi)
                                    <div><span class="badge text-bg-dark" title="Ručno dodata pozicija">Naknadna pozicija</span></div>
                                @endif
                                {{--
                                @if($showIncludeObrada)
                                    <div class="oc-include-obrada-wrap">
                                        <span class="badge text-bg-warning js-oc-nije-pozicija-badge">Nije u obradi</span>
                                        <button type="button"
                                                class="oc-include-obrada js-oc-include-obrada"
                                                data-line-id="{{ $includeTargetLineId }}"
                                                data-source-line-id="{{ $lineId }}"
                                                title="{{ $isObracunRow && $prevCanTakeJm
                                                    ? 'JM/količina su na ovom redu — uključuje poziciju iznad'
                                                    : 'Upiši JM i količinu iz Excela u obradu' }}">
                                            {{ $includeObradaLabel }}
                                        </button>
                                    </div>
                                @endif
                                --}}
                                @if($canWriteCell)
                                    <button type="button" class="oc-insert-below js-oc-insert-after" data-line-id="{{ $lineId }}" title="Ubaci naknadnu poziciju odmah ispod ovog reda" aria-label="Ubaci naknadnu poziciju ispod">+</button>
                                @endif
                            </td>
                            <td class="oc-pin oc-pin-sifra" data-oc-col="p-1" data-oc-pin="p-1" data-oc-field="sifra">
                                @include('offer-comparison.partials.cell-note', ['matchKey' => $pMatch, 'cellKey' => 'p:sifra', 'note' => $rowNotes['p:sifra'] ?? null, 'canWrite' => $canWriteCell, 'showOriginalAndIzmena' => false, 'valueReplacesCell' => true])
                                <span class="js-oc-cell-value fw-semibold" data-oc-original="{{ $pSifraOrig !== '' ? $pSifraOrig : '—' }}">{{ $pSifraNote !== '' ? $pSifraNote : ($pSifraOrig !== '' ? $pSifraOrig : '—') }}</span>
                                @if($pSifraNote !== '' && $pSifraNote !== $pSifraOrig)
                                    <div class="text-muted small js-oc-sifra-bilo">Bilo: {{ $pSifraOrig !== '' ? $pSifraOrig : '—' }}</div>
                                @endif
                                @if(! empty($row['redni_broj']))
                                    <div class="text-muted">rb {{ $row['redni_broj'] }}</div>
                                @endif
                            </td>
                            <td class="oc-pin oc-pin-opis {{ $pOpisNote !== '' ? 'oc-cell-has-izmena' : '' }}" style="min-width:180px;max-width:320px;" data-oc-col="p-2" data-oc-pin="p-2"
                                @if($opisFileTip !== '') title="{{ $opisFileTip }}" @endif>
                                @include('offer-comparison.partials.cell-note', ['matchKey' => $pMatch, 'cellKey' => 'p:opis', 'note' => $rowNotes['p:opis'] ?? null, 'canWrite' => $canWriteCell, 'showOriginalAndIzmena' => true])
                                <span class="oc-cell-original-label">Original</span>
                                <span class="js-oc-cell-value" data-oc-original="{{ $pOpisOrig }}">{!! $row['opis_html'] !!}</span>
                            </td>
                            <td class="{{ $pJmNote !== '' ? 'oc-cell-has-izmena' : '' }}" data-oc-col="p-3">
                                @include('offer-comparison.partials.cell-note', ['matchKey' => $pMatch, 'cellKey' => 'p:jm', 'note' => $rowNotes['p:jm'] ?? null, 'canWrite' => $canWriteCell, 'showOriginalAndIzmena' => true])
                                <span class="oc-cell-original-label">Original</span>
                                <span class="js-oc-cell-value" data-oc-original="{{ $pJmOrig !== '' ? $pJmOrig : '—' }}">{{ $pJmOrig !== '' ? $pJmOrig : '—' }}</span>
                            </td>
                            <td class="{{ $pKolNote !== '' ? 'oc-cell-has-izmena' : '' }}" data-oc-col="p-4">
                                @include('offer-comparison.partials.cell-note', ['matchKey' => $pMatch, 'cellKey' => 'p:kol', 'note' => $rowNotes['p:kol'] ?? null, 'canWrite' => $canWriteCell, 'showOriginalAndIzmena' => true])
                                <span class="oc-cell-original-label">Original</span>
                                <span class="js-oc-cell-value" data-oc-original="{{ $pKolOrig !== '' ? $pKolOrig : '—' }}">{{ $pKolOrig !== '' ? $pKolOrig : '—' }}</span>
                            </td>
                            @php
                                $origCena = $row['predmer_cena'] === null || $row['predmer_cena'] === '' ? '—' : $fmtPrice($row['predmer_cena']);
                                $calcPredmerUkupno = ($row['predmer_kolicina'] !== null && $row['predmer_kolicina'] !== '' && $row['predmer_cena'] !== null && $row['predmer_cena'] !== '')
                                    ? round((float) $row['predmer_kolicina'] * (float) $row['predmer_cena'], 4)
                                    : null;
                                $origUkupno = $calcPredmerUkupno !== null
                                    ? $fmtPrice($calcPredmerUkupno)
                                    : ($row['predmer_ukupno'] === null || $row['predmer_ukupno'] === '' ? '—' : $fmtPrice($row['predmer_ukupno']));
                                $pCenaNote = is_array($rowNotes['p:cena'] ?? null) ? trim((string) ($rowNotes['p:cena']['text'] ?? '')) : '';
                                if (preg_match('/^Pečat\s+[\d,.]+\s*%:\s*izlazn/u', $pCenaNote) === 1) {
                                    $pCenaNote = '';
                                }
                                $dispCena = ($writeSelectedToPredmer && $composedCena !== null) ? $composedCena : $origCena;
                                $dispUkupno = ($writeSelectedToPredmer && $composedUkupno !== null) ? $composedUkupno : $origUkupno;
                                if (is_array($predmerJcIzmena ?? null) && isset($predmerJcIzmena['cena']) && is_numeric($predmerJcIzmena['cena'])) {
                                    $dispCena = $fmtPrice((float) $predmerJcIzmena['cena']);
                                    if (isset($predmerJcIzmena['ukupno']) && is_numeric($predmerJcIzmena['ukupno'])) {
                                        $dispUkupno = $fmtPrice((float) $predmerJcIzmena['ukupno']);
                                    }
                                }
                                // Ako postoji izmena JC: prikaži original + izmenu (ne zamenjuj original).
                                if ($pCenaNote !== '') {
                                    $dispCena = $origCena;
                                }
                                if (! empty($predmerOnly)) {
                                    $origCena = '';
                                    $origUkupno = '';
                                    $dispCena = '';
                                    $dispUkupno = '';
                                } elseif (! empty($hidePredmerPrices)) {
                                    $origCena = '—';
                                    $origUkupno = '—';
                                    $dispCena = '—';
                                    $dispUkupno = '—';
                                }
                            @endphp
                            @if(empty($predmerOnly))
                            <td class="js-oc-pick oc-pick-predmer {{ $predmerPicked ? 'oc-picked-predmer' : '' }} {{ ($pCenaNote !== '' && empty($directPredmerPrice)) ? 'oc-cell-has-izmena' : '' }}"
                                data-oc-col="p-5"
                                data-bid-id="">
                                @php
                                    $pCenaIzmenaVisible = $pCenaNote !== '';
                                    $pFiInline = '';
                                    if ($pCenaNote !== '' && empty($hidePredmerPrices)) {
                                        if (is_array($predmerJcIzmena ?? null) && isset($predmerJcIzmena['margin_percent']) && is_numeric($predmerJcIzmena['margin_percent'])) {
                                            $pPct = (float) $predmerJcIzmena['margin_percent'];
                                            $pFiInline = abs($pPct - round($pPct)) < 0.0001
                                                ? (string) (int) round($pPct)
                                                : rtrim(rtrim(number_format($pPct, 2, ',', ''), '0'), ',');
                                        } elseif (! empty($marginDefined)) {
                                            $pPct = (float) ($marginPercent ?? 0);
                                            $pFiInline = abs($pPct - round($pPct)) < 0.0001
                                                ? (string) (int) round($pPct)
                                                : rtrim(rtrim(number_format($pPct, 2, ',', ''), '0'), ',');
                                        } else {
                                            $pFiInline = 'nije unesen';
                                        }
                                    }
                                    $pCenaFiHtml = $predmerFiBadgeHtml ?? '';
                                    if ($pCenaFiHtml === '' && $pCenaIzmenaVisible && empty($hidePredmerPrices)) {
                                        $noteFiKnown = ! empty($marginDefined);
                                        $noteFi = $noteFiKnown ? (float) ($marginPercent ?? 0) : null;
                                        $noteFiLabel = $noteFi === null
                                            ? 'nije unesen'
                                            : (abs($noteFi - round($noteFi)) < 0.0001
                                                ? (string) (int) round($noteFi)
                                                : rtrim(rtrim(number_format($noteFi, 2, ',', ''), '0'), ','));
                                        $noteFiClick = ($noteFiKnown && ! empty($canAdjustSelectedFi)) ? ' role="button" tabindex="0"' : '';
                                        $noteFiClass = 'oc-fi-badge js-oc-fi-badge'.(($noteFiKnown && ! empty($canAdjustSelectedFi)) ? ' js-oc-fi-edit' : '');
                                        $noteFiTitle = ! $noteFiKnown ? 'FI nije unesen' : (! empty($canAdjustSelectedFi) ? 'Izmena FI % ili jedinične cene' : 'FI iz TEP 0');
                                        $noteFiText = $noteFiKnown ? ('FI '.$noteFiLabel.'%') : 'nije unesen';
                                        $pCenaFiHtml = '<span class="'.$noteFiClass.'"'.$noteFiClick.' title="'.e($noteFiTitle).'">'.e($noteFiText).'</span>';
                                    }
                                @endphp
                                @include('offer-comparison.partials.cell-note', [
                                    'matchKey' => $pMatch,
                                    'cellKey' => 'p:cena',
                                    'note' => $rowNotes['p:cena'] ?? null,
                                    'canWrite' => $canWriteCell,
                                    'fiEdit' => ! empty($canAdjustSelectedFi),
                                    'fiClickable' => ! empty($canAdjustSelectedFi),
                                    'digitron' => true,
                                    'fiInline' => $pFiInline,
                                    'fiBadgeHtml' => $pCenaIzmenaVisible ? $pCenaFiHtml : '',
                                    'showOriginalAndIzmena' => true,
                                    'valueReplacesCell' => false,
                                    'forceSingleLine' => true,
                                ])
                                <span class="oc-cell-original-label">Original</span>
                                <span class="js-oc-cell-value js-oc-pick-value"
                                      data-oc-predmer-kind="cena"
                                      data-oc-original="{{ $origCena }}">{{ $dispCena }}</span>@if(empty($pCenaIzmenaVisible)){!! $pCenaFiHtml !!}@endif
                            </td>
                            <td class="js-oc-pick oc-pick-predmer {{ $predmerPicked ? 'oc-picked-predmer' : '' }}"
                                data-oc-col="p-6"
                                data-bid-id="">
                                @include('offer-comparison.partials.cell-note', ['matchKey' => $pMatch, 'cellKey' => 'p:ukupno', 'note' => $rowNotes['p:ukupno'] ?? null, 'canWrite' => $canWriteCell])
                                <span class="js-oc-cell-value js-oc-pick-value"
                                      data-oc-predmer-kind="ukupno"
                                      data-oc-original="{{ $origUkupno }}">{{ $dispUkupno }}</span>
                            </td>
                            @endif
                            @php
                                $pIspOrig = trim((string) ($row['predmer_isporuka'] ?? ''));
                            @endphp
                            <td class="{{ $pIspNote !== '' ? 'oc-cell-has-izmena' : '' }}" data-oc-col="p-7">
                                @include('offer-comparison.partials.cell-note', ['matchKey' => $pMatch, 'cellKey' => 'p:isporuka', 'note' => $rowNotes['p:isporuka'] ?? null, 'canWrite' => $canWriteCell, 'showOriginalAndIzmena' => true])
                                <span class="oc-cell-original-label">Original</span>
                                <span class="js-oc-cell-value" data-oc-original="{{ $pIspOrig !== '' ? $pIspOrig : '—' }}">{{ $pIspOrig !== '' ? $pIspOrig : '—' }}</span>
                            </td>
                            @endif
                            @if(! empty($showPositionTracking))
                                @php
                                    $nultaPercent = \App\Support\NultaKalkulacija::percent($comparison, (int) $lineId);
                                    $nultaRaw = ($hasOfferSelection && $composedCenaRaw !== null && empty($hidePredmerPrices)) ? $composedCenaRaw : null;
                                    $nultaUkupno = ($nultaRaw !== null && $formulaQty !== null) ? round($nultaRaw * $formulaQty, 4) : null;
                                    if (empty($hidePredmerPrices)) {
                                        $frozenNultaRow = \App\Support\NultaKalkulacija::overlay(
                                            $comparison,
                                            (int) $lineId,
                                            $nultaRaw,
                                            $nultaUkupno,
                                            $nultaPercent,
                                            $formulaQty
                                        );
                                        $nultaRaw = $frozenNultaRow['cena'];
                                        $nultaUkupno = $frozenNultaRow['ukupno'];
                                        $nultaPercent = $frozenNultaRow['fi_percent'];
                                    }
                                    $nultaFiText = $nultaPercent === null
                                        ? 'nije unesen'
                                        : ('FI '.(abs($nultaPercent - round($nultaPercent)) < 0.0001
                                            ? (string) (int) round($nultaPercent)
                                            : rtrim(rtrim(number_format($nultaPercent, 2, ',', ''), '0'), ',')).'%');
                                @endphp
                                <td data-oc-nulta="fi" class="text-nowrap">
                                    @if($nultaPercent === null)
                                        <span class="text-muted @if(! empty($canAdjustSelectedFi)) js-oc-fi-edit @endif" @if(! empty($canAdjustSelectedFi)) role="button" tabindex="0" title="Unesi FI % na nultu jediničnu" @endif>nije unesen</span>
                                    @else
                                        <span class="oc-fi-badge js-oc-fi-badge @if(! empty($canAdjustSelectedFi)) js-oc-fi-edit @endif"
                                              @if(! empty($canAdjustSelectedFi)) role="button" tabindex="0" @endif
                                              title="FI na nultu jediničnu">{{ $nultaFiText }}</span>
                                    @endif
                                </td>
                                @foreach($nultaColumns as $nultaCol)
                                    @php $nultaKind = $nultaCol['kind'] ?? 'other'; @endphp
                                    <td data-oc-nulta="{{ $nultaKind }}" @if($nultaKind === 'cena') class="js-oc-nulta-jc" @endif>
                                        @if($nultaKind === 'cena')
                                            <span class="js-oc-nulta-value">{{ $nultaRaw !== null ? $fmtPrice($nultaRaw) : '—' }}</span>
                                        @elseif($nultaKind === 'ukupno')
                                            <span class="js-oc-nulta-ukupno">{{ $nultaUkupno !== null ? $fmtPrice($nultaUkupno) : '—' }}</span>
                                        @elseif($nultaKind === 'kolicina')
                                            {{ $formulaQty !== null ? $fmt($formulaQty) : '—' }}
                                        @elseif($nultaKind === 'jm')
                                            {{ $row['jm'] ?? '—' }}
                                        @else
                                            —
                                        @endif
                                    </td>
                                @endforeach
                            @endif
                            @include('offer-comparison.partials.bid-cells', ['appliedFi' => $appliedFi, 'fiBadgeLabel' => $fiBadgeLabel])
                        </tr>
                        @php
                            $prevPredmerRowForInclude = (empty($row['van_obrade']) && ! empty($row['in_predmer']))
                                ? $row
                                : null;
                        @endphp
                    @endforeach
                </tbody>
            </table>
            @php
                $recapKey = ($block['file'] ?? '').'||'.($block['sheet'] ?? '');
                $recapTables = is_array($comparison->meta['excel_recap_tables'] ?? null) ? $comparison->meta['excel_recap_tables'] : [];
                $recapTable = is_array($recapTables[$recapKey] ?? null) ? $recapTables[$recapKey] : null;
                if (is_array($recapTable)) {
                    $recapTable = \App\Support\ExcelSheetCopy::fillDisplayedCrossSheets(
                        $recapTable,
                        (string) ($block['file'] ?? ''),
                        (string) ($block['sheet'] ?? ''),
                        is_array($comparison->meta['excel_sheet_grids'] ?? null) ? $comparison->meta['excel_sheet_grids'] : [],
                        is_array($comparison->meta['excel_formula_grids'] ?? null) ? $comparison->meta['excel_formula_grids'] : [],
                        is_array($diff['formula_sheet_values'] ?? null) ? $diff['formula_sheet_values'] : []
                    );
                }
                $recapCalc = [];
                $recapLines = [];
                foreach ($block['rows'] as $recapRow) {
                    if (($recapRow['grid_section'] ?? '') !== 'recap') {
                        continue;
                    }
                    $recapExcelRow = (int) ($recapRow['excel_row'] ?? 0);
                    if ($recapExcelRow < 1) {
                        continue;
                    }
                    $recapLines[$recapExcelRow] = (int) ($recapRow['line_id'] ?? 0);
                    $recapCalc[$recapExcelRow] = is_array($recapRow['grid_formula_values'] ?? null) ? $recapRow['grid_formula_values'] : [];
                }
                $fallbackFormulaValues = is_array($diff['formula_sheet_values'] ?? null) ? $diff['formula_sheet_values'] : [];
                foreach ($fallbackFormulaValues as $fallbackFormulaSheet => $fallbackFormulaRows) {
                    $fallbackMatches = \App\Support\ExcelSheetCopy::sameFormulaSheet((string) ($block['sheet'] ?? ''), (string) $fallbackFormulaSheet);
                    if (! $fallbackMatches || ! is_array($fallbackFormulaRows)) {
                        continue;
                    }
                    foreach ($fallbackFormulaRows as $fallbackExcelRow => $fallbackCols) {
                        if (! is_array($fallbackCols)) {
                            continue;
                        }
                        $fallbackRowNo = (int) $fallbackExcelRow;
                        $fallbackExisting = is_array($recapCalc[$fallbackRowNo] ?? null) ? $recapCalc[$fallbackRowNo] : [];
                        foreach ($fallbackCols as $fallbackIndex => $fallbackRaw) {
                            $fallbackCurrent = $fallbackExisting[$fallbackIndex] ?? null;
                            $fallbackBlank = $fallbackCurrent === null || $fallbackCurrent === '' || (is_numeric($fallbackCurrent) && abs((float) $fallbackCurrent) < 0.0000001);
                            $fallbackIncoming = is_numeric($fallbackRaw) && abs((float) $fallbackRaw) >= 0.0000001;
                            if ($fallbackBlank && ($fallbackIncoming || $fallbackCurrent === null || $fallbackCurrent === '')) {
                                $fallbackExisting[$fallbackIndex] = $fallbackRaw;
                            }
                        }
                        $recapCalc[$fallbackRowNo] = $fallbackExisting;
                    }
                }
            @endphp
            @if(empty($showExcelCopy))
            @include('offer-comparison.partials.recap-table', [
                'recapTable' => $recapTable,
                'recapCalc' => $recapCalc,
                'recapLines' => $recapLines,
                'formulaCellsOnly' => true,
                'crossSheetLookup' => [
                    'file' => (string) ($block['file'] ?? ''),
                    'sheets' => is_array($comparison->meta['excel_sheet_grids'] ?? null) ? $comparison->meta['excel_sheet_grids'] : [],
                    'formulas' => is_array($comparison->meta['excel_formula_grids'] ?? null) ? $comparison->meta['excel_formula_grids'] : [],
                    'calculated' => is_array($diff['formula_sheet_values'] ?? null) ? $diff['formula_sheet_values'] : [],
                ],
            ])
            @endif
            @endif
            </div>
            @endforeach
<script type="application/json" class="oc-bid-diff-lines-fragment">@json($bidDiffLines)</script>
