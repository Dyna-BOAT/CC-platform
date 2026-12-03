                            @if(! empty($showPositionTracking))
                            @foreach($bids as $bid)
                                @php $v = $row['bids'][(int) $bid->id] ?? null; @endphp
                                @if(! $v)
                                    @php
                                        $missingBidColCount = max(1, count(\App\Support\PredmerHeaderColumns::forBidDisplay($bidColumns, $bid->isRucnaKalkulacija())));
                                    @endphp
                                    <td class="oc-cell-missing oc-tip" colspan="{{ $missingBidColCount }}" data-bid-col="{{ $bid->id }}" data-oc-tip="{{ $bid->hoverTitle() }}" title="{{ $bid->hoverTitle() }}">—
                                        @include('offer-comparison.partials.cell-note', ['matchKey' => $matchKey, 'cellKey' => 'b:'.$bid->id.':nema', 'note' => $rowNotes['b:'.$bid->id.':nema'] ?? null, 'canWrite' => $canWriteCell])
                                    </td>
                                @else
                                    @php
                                        $inPredmer = ! empty($row['in_predmer']);
                                        $unmatchedWarn = 'Cena se ne može dodati jer pozicija nije uparena sa predmerom.';
                                        $canPick = empty($v['missing']) && $inPredmer;
                                        $selectedBidIds = is_array($row['selected_bid_ids'] ?? null)
                                            ? array_map('intval', $row['selected_bid_ids'])
                                            : array_values(array_filter([(int) ($selectedBid ?? 0)]));
                                        $selectedRadIds = is_array($row['selected_rad_bid_ids'] ?? null)
                                            ? array_map('intval', $row['selected_rad_bid_ids'])
                                            : array_values(array_filter([(int) ($selectedRad ?? 0)]));
                                        $selectedMatIds = is_array($row['selected_materijal_bid_ids'] ?? null)
                                            ? array_map('intval', $row['selected_materijal_bid_ids'])
                                            : array_values(array_filter([(int) ($selectedMat ?? 0)]));
                                        $qtyShortBidIds = is_array($row['qty_short_bid_ids'] ?? null)
                                            ? array_map('intval', $row['qty_short_bid_ids'])
                                            : [];
                                        $pickedCombined = $canPick && in_array((int) $bid->id, $selectedBidIds, true);
                                        $pickedRad = $canPick && in_array((int) $bid->id, $selectedRadIds, true);
                                        $pickedMat = $canPick && in_array((int) $bid->id, $selectedMatIds, true);
                                        $picked = $pickedCombined || $pickedRad || $pickedMat;
                                        $pickedClass = $pickedCombined ? 'oc-picked' : ($pickedRad ? 'oc-picked-rad' : ($pickedMat ? 'oc-picked-mat' : ''));
                                        $qtyShort = in_array((int) $bid->id, $qtyShortBidIds, true);
                                        $bidHover = $bid->hoverTitle();
                                        $bidDefaultType = $bid->tipAngazovanja() ?: 'radimaterijal';
                                        $rowBidTypes = is_array(($comparison->meta['bid_cell_types'] ?? [])[$matchKey] ?? null)
                                            ? $comparison->meta['bid_cell_types'][$matchKey]
                                            : [];
                                        $bidCellType = in_array($rowBidTypes[(string) $bid->id] ?? null, ['rad', 'materijal', 'radimaterijal'], true)
                                            ? $rowBidTypes[(string) $bid->id]
                                            : $bidDefaultType;
                                        $pickTitle = ! $inPredmer ? $unmatchedWarn : $bidHover;
                                        $unmatchedClass = ! $inPredmer ? 'oc-unmatched-offer' : '';
                                        $qtyChanged = ! empty($v['qty_diff']);
                                        $qtyTip = ! $inPredmer
                                            ? $unmatchedWarn
                                            : ($qtyChanged
                                                ? ('Izmenjena količina na istoj poziciji. Predmer: '.$fmt($row['predmer_kolicina'] ?? null).' · Ponuda: '.$fmt($v['kolicina'] ?? null).' · '.$pickTitle)
                                                : $pickTitle);
                                        $bidQtyForTotal = ($v['kolicina'] ?? null);
                                        if (($bidQtyForTotal === null || $bidQtyForTotal === '') && $bid->isRucnaKalkulacija() && isset($row['formula_kolicina']) && $row['formula_kolicina'] !== '') {
                                            $bidQtyForTotal = $row['formula_kolicina'];
                                        }
                                        if ($bidQtyForTotal === null || $bidQtyForTotal === '') {
                                            $bidQtyForTotal = $row['predmer_kolicina'] ?? null;
                                        }
                                        $jcNoteForTotal = is_array($rowNotes['b:'.$bid->id.':jc'] ?? null) ? ($rowNotes['b:'.$bid->id.':jc']['text'] ?? null) : null;
                                        $bidJcForTotal = \App\Support\ManualCalcPrice::fromText(is_scalar($jcNoteForTotal) ? (string) $jcNoteForTotal : null);
                                        if ($bidJcForTotal === null) {
                                            $bidJcForTotal = \App\Support\LocalizedNumber::parse($jcNoteForTotal);
                                        }
                                        if ($bidJcForTotal === null && ($v['cena'] ?? null) !== null && ($v['cena'] ?? '') !== '') {
                                            $bidJcForTotal = (float) $v['cena'];
                                        }
                                        $bidUkupnoCalc = ($bidJcForTotal !== null && $bidQtyForTotal !== null && $bidQtyForTotal !== '')
                                            ? round((float) $bidJcForTotal * (float) $bidQtyForTotal, 4)
                                            : null;
                                    @endphp
                                    @foreach(\App\Support\PredmerHeaderColumns::forBidDisplay($bidColumns, $bid->isRucnaKalkulacija()) as $bidCol)
                                        @php
                                            $kind = $bidCol['kind'] ?? 'other';
                                            $offerGridHeaders = is_array($v['excel_headers'] ?? null) ? $v['excel_headers'] : [];
                                            $offerGridCells = is_array($v['excel_cells'] ?? null) ? $v['excel_cells'] : [];
                                            $predmerGridHeaders = is_array($row['grid_headers'] ?? null) ? $row['grid_headers'] : [];
                                            $predmerGridCells = is_array($row['grid_cells'] ?? null) ? $row['grid_cells'] : [];
                                            $predmerGridIndex = (int) ($bidCol['index'] ?? 0);
                                            $cellHeader = $predmerGridHeaders[$predmerGridIndex] ?? ($bidCol['label'] ?? '');
                                            $offerGridIndex = \App\Support\PredmerHeaderColumns::matchingHeaderIndex($offerGridHeaders, $cellHeader);
                                            $hasOfferGridCell = $offerGridIndex !== null
                                                && array_key_exists($offerGridIndex, $offerGridCells);
                                            $hasComparableGridCell = $hasOfferGridCell
                                                && array_key_exists($predmerGridIndex, $predmerGridCells);
                                            $offerGridValue = $offerGridIndex !== null ? ($offerGridCells[$offerGridIndex] ?? null) : null;
                                            $offerGridText = \App\Support\PredmerHeaderColumns::scalarLabel($offerGridValue);
                                            $gridCellDiff = $hasComparableGridCell
                                                && \App\Support\PredmerHeaderColumns::cellValuesDiffer(
                                                    $predmerGridCells[$predmerGridIndex],
                                                    $offerGridValue
                                                );
                                            $gridCellSuffix = match ($kind) {
                                                'opis' => 'opis',
                                                'kolicina' => 'kol',
                                                // Odvojene JC kolone → odvojeni note/digitron; ne mešaju se.
                                                'cena' => 'jc',
                                                'cena_rad' => 'jc_rad',
                                                'cena_materijal' => 'jc_mat',
                                                'ukupno' => 'uk',
                                                'isporuka' => 'isp',
                                                'jm' => 'jm',
                                                default => 'c'.($offerGridIndex ?? ($bidCol['index'] ?? 0)),
                                            };
                                            $gridCellNote = $gridCellSuffix !== null
                                                ? ($rowNotes['b:'.$bid->id.':'.$gridCellSuffix] ?? null)
                                                : null;
                                            $gridCellOverride = is_array($gridCellNote) ? trim((string) ($gridCellNote['text'] ?? '')) : '';
                                            // JM/količina: original ostaje u gridu; izmena je u note.
                                            $showOverrideInValue = $gridCellOverride !== '' && ! in_array($kind, ['kolicina', 'jm'], true);
                                            $gridCellClass = $gridCellDiff ? 'oc-excel-cell-diff' : '';
                                            $gridCellTitle = $gridCellDiff
                                                ? 'Razlikuje se od predmera: '.\App\Support\PredmerHeaderColumns::scalarLabel($cellHeader)
                                                : '';
                                        @endphp
                                        @if($kind === 'opis')
                                            <td class="{{ $v['css'] }} {{ $unmatchedClass }} {{ $gridCellClass }} oc-tip"
                                                data-bid-col="{{ $bid->id }}" data-oc-tip="{{ $bidHover }} {{ $gridCellTitle }}"
                                                @if($gridCellTitle !== '') title="{{ $gridCellTitle }}" @endif
                                                @if($hasOfferGridCell) data-oc-bid-grid-cell="1" @endif
                                                style="min-width:160px;max-width:280px;">
                                                <span class="{{ $hasOfferGridCell ? 'js-oc-bid-grid-value' : '' }}"
                                                      @if($hasOfferGridCell) data-oc-original="{{ $offerGridText }}" @endif
                                                      title="{{ $bidHover }}">
                                                    @if($showOverrideInValue)
                                                        {{ $gridCellOverride }}
                                                    @elseif($bid->isRucnaKalkulacija())
                                                        {!! $row['opis_html'] ?? '—' !!}
                                                    @elseif($v['missing'])
                                                        <span class="small">nema</span>
                                                    @elseif($v['added'])
                                                        {!! $v['opis_html'] !!}
                                                    @elseif($v['opis_changed'])
                                                        {!! $v['opis_html'] !!}
                                                    @else
                                                        <span class="text-muted">isto</span>
                                                    @endif
                                                </span>
                                                @include('offer-comparison.partials.cell-note', ['matchKey' => $matchKey, 'cellKey' => 'b:'.$bid->id.':opis', 'note' => $rowNotes['b:'.$bid->id.':opis'] ?? null, 'canWrite' => $canWriteCell])
                                            </td>
                                        @elseif($kind === 'kolicina')
                                            @php
                                                $kolShow = $v['kolicina'] ?? null;
                                                if (($kolShow === null || $kolShow === '') && $bid->isRucnaKalkulacija()) {
                                                    $kolShow = $row['formula_kolicina'] ?? $row['predmer_kolicina'] ?? null;
                                                }
                                                $kolOriginal = $hasOfferGridCell
                                                    ? ($offerGridText !== '' ? $offerGridText : '—')
                                                    : $fmt($kolShow);
                                                $kolHasIzmena = $gridCellOverride !== '';
                                            @endphp
                                            <td class="{{ $v['css'] }} {{ $qtyChanged ? 'fw-semibold' : '' }} {{ $unmatchedClass }} {{ $gridCellClass }} oc-tip {{ $kolHasIzmena ? 'oc-cell-has-izmena' : '' }}"
                                                data-bid-col="{{ $bid->id }}" data-bid-kind="kolicina" data-oc-tip="{{ $qtyTip }}"
                                                @if($gridCellTitle !== '') title="{{ $gridCellTitle }}" @endif
                                                @if($hasOfferGridCell) data-oc-bid-grid-cell="1" @endif
                                                @if($bidQtyForTotal !== null && $bidQtyForTotal !== '') data-oc-qty="{{ (float) $bidQtyForTotal }}" @endif>
                                                @include('offer-comparison.partials.cell-note', ['matchKey' => $matchKey !== '' ? $matchKey : ('line:'.(int) ($lineId ?? $row['line_id'] ?? 0)), 'cellKey' => 'b:'.$bid->id.':kol', 'note' => $rowNotes['b:'.$bid->id.':kol'] ?? null, 'canWrite' => $canWriteCell, 'showOriginalAndIzmena' => true])
                                                <span class="oc-cell-original-label">Original</span>
                                                <span class="js-oc-bid-grid-value"
                                                      data-oc-original="{{ $kolOriginal }}"
                                                      title="{{ $qtyTip }}">{{ $kolOriginal }}</span>
                                                @if(! empty($qtyShort) && $picked)
                                                    @php
                                                        $predmerKolLabel = $fmt($row['predmer_kolicina'] ?? null);
                                                        $offerKolLabel = $fmt($bidQtyForTotal ?? ($v['kolicina'] ?? null));
                                                    @endphp
                                                    <div class="js-oc-qty-short mt-1">
                                                        <span class="badge text-bg-warning" title="Količina ponude ne pokriva predmer">{{ $offerKolLabel }} / {{ $predmerKolLabel }}</span>
                                                    </div>
                                                @endif
                                            </td>
                                        @elseif(in_array($kind, ['cena', 'cena_rad', 'cena_materijal'], true))
                                            @php
                                                $jcNoteKey = 'b:'.$bid->id.':'.$gridCellSuffix;
                                                $jcNoteRaw = is_array($rowNotes[$jcNoteKey] ?? null) ? ($rowNotes[$jcNoteKey]['text'] ?? null) : null;
                                                // Fallback na stari zajednički jc note samo za glavnu JC kolonu.
                                                if (($jcNoteRaw === null || $jcNoteRaw === '') && $kind === 'cena') {
                                                    $jcNoteRaw = is_array($rowNotes['b:'.$bid->id.':jc'] ?? null) ? ($rowNotes['b:'.$bid->id.':jc']['text'] ?? null) : null;
                                                }
                                                $jcNotePrice = \App\Support\ManualCalcPrice::fromText(is_scalar($jcNoteRaw) ? (string) $jcNoteRaw : null);
                                                if ($jcNotePrice === null) {
                                                    $jcNotePrice = \App\Support\LocalizedNumber::parse($jcNoteRaw);
                                                }
                                                $jcPickable = $inPredmer && ($canPick || $jcNotePrice !== null);
                                                // Slot po kolonama: JC mat → materijal, JC rad → rad, „rada i materijala“ → tip ponude.
                                                $jcColumnType = $kind === 'cena_rad'
                                                    ? 'rad'
                                                    : ($kind === 'cena_materijal' ? 'materijal' : $bidCellType);
                                                $jcPickedClass = $kind === 'cena_rad'
                                                    ? ($pickedRad ? 'oc-picked-rad' : '')
                                                    : ($kind === 'cena_materijal'
                                                        ? ($pickedMat ? 'oc-picked-mat' : '')
                                                        : $pickedClass);
                                                // Vrednost samo te kolone (Excel / izmena) — ne deli se sa drugim JC kolonama iste ponude.
                                                if ($jcNotePrice !== null) {
                                                    $jcShow = $fmtPrice($jcNotePrice);
                                                } elseif ($hasOfferGridCell) {
                                                    $jcShow = $offerGridText !== '' ? $offerGridText : '—';
                                                } elseif ($kind === 'cena') {
                                                    $jcShow = $fmtPrice($v['cena'] ?? null);
                                                } else {
                                                    $jcShow = '—';
                                                }
                                            @endphp
                                            <td class="{{ $v['css'] }} {{ $jcPickable ? 'js-oc-pick' : '' }} {{ $jcPickedClass }} {{ $unmatchedClass }} {{ $gridCellClass }}"
                                                @if($jcPickable) data-bid-id="{{ $bid->id }}" @endif
                                                @if($bid->isRucnaKalkulacija()) data-bid-manual-calculation="1" @endif
                                                data-bid-col="{{ $bid->id }}" data-bid-kind="cena" data-bid-type="{{ $jcColumnType }}"
                                                data-oc-jc-role="{{ $kind }}" data-oc-predmer-col="{{ $predmerGridIndex }}"
                                                @if($gridCellTitle !== '') title="{{ $gridCellTitle }}" @endif>
                                                <span class="js-oc-unit-amount {{ $canPick ? 'js-oc-pick-value' : '' }} {{ ! empty($v['cena_diff']) && $kind === 'cena' ? 'text-danger fw-semibold' : '' }}">
                                                    {{ $jcShow }}
                                                </span>
                                                @if($canWriteCell && $jcPickable)
                                                    @php
                                                        $removeSelectedJc = match ($jcColumnType) {
                                                            'rad' => $pickedRad,
                                                            'materijal' => $pickedMat,
                                                            default => $pickedCombined,
                                                        };
                                                    @endphp
                                                    <button type="button"
                                                            class="btn btn-link btn-sm p-0 text-danger align-baseline ms-1 js-oc-remove-selected-price {{ $removeSelectedJc ? '' : 'd-none' }}"
                                                            title="Ukloni ovu JC iz predmera i vezu sa ponudom"
                                                            aria-label="Ukloni izabranu jediničnu cenu">
                                                        <i class="bi bi-x-circle" aria-hidden="true"></i>
                                                    </button>
                                                @endif
                                                @if($picked && ! empty($fiBadgeLabel) && empty($hidePredmerPrices))
                                                    @php
                                                        $offerFiLabel = $fiBadgeLabel;
                                                        $splitNow = is_array($fiSplitClient ?? null) ? $fiSplitClient : null;
                                                        $offerFiNow = null;
                                                        if ($splitNow && (int) $bid->id === (int) ($splitNow['rad']['bid_id'] ?? 0)) {
                                                            $offerFiNow = $splitNow['rad']['fi'] ?? null;
                                                        } elseif ($splitNow && (int) $bid->id === (int) ($splitNow['mat']['bid_id'] ?? 0)) {
                                                            $offerFiNow = $splitNow['mat']['fi'] ?? null;
                                                        }
                                                        if ($offerFiNow !== null && is_numeric($offerFiNow)) {
                                                            $offerFiLabel = abs((float) $offerFiNow - round((float) $offerFiNow)) < 0.0001
                                                                ? (string) (int) round((float) $offerFiNow)
                                                                : rtrim(rtrim(number_format((float) $offerFiNow, 2, ',', ''), '0'), ',');
                                                        }
                                                        $showOfferFiOnThisJc = $kind === 'cena'
                                                            || ($kind === 'cena_rad' && $pickedRad)
                                                            || ($kind === 'cena_materijal' && $pickedMat);
                                                    @endphp
                                                    @if($showOfferFiOnThisJc)
                                                    <span class="oc-fi-badge js-oc-fi-badge js-oc-offer-fi-badge" title="FI primenjen pri izboru">FI {{ $offerFiLabel }}%</span>
                                                    @endif
                                                @endif
                                                @include('offer-comparison.partials.cell-note', [
                                                    'matchKey' => $matchKey,
                                                    'cellKey' => $jcNoteKey,
                                                    'note' => $rowNotes[$jcNoteKey] ?? null,
                                                    'canWrite' => $canWriteCell,
                                                    'pickBidId' => $inPredmer ? $bid->id : null,
                                                    'editBidType' => $inPredmer,
                                                    'bidType' => $jcColumnType,
                                                    'defaultBidType' => $bidDefaultType,
                                                    'rucna' => $bid->isRucnaKalkulacija(),
                                                    'digitron' => true,
                                                    'izmenaActive' => $inPredmer && (
                                                        (int) ($izmenaPicks['puna'] ?? 0) === (int) $bid->id
                                                        || (int) ($izmenaPicks['rad'] ?? 0) === (int) $bid->id
                                                        || (int) ($izmenaPicks['materijal'] ?? 0) === (int) $bid->id
                                                    ),
                                                ])
                                            </td>
                                        @elseif($kind === 'ukupno')
                                            <td class="{{ $v['css'] }} {{ $unmatchedClass }} {{ $gridCellClass }} oc-tip"
                                                data-bid-col="{{ $bid->id }}" data-bid-kind="ukupno" data-oc-tip="{{ $bidHover }}"
                                                @if($gridCellTitle !== '') title="{{ $gridCellTitle }}" @endif
                                                @if($hasOfferGridCell) data-oc-bid-grid-cell="1" @endif
                                                @if($bidQtyForTotal !== null && $bidQtyForTotal !== '') data-oc-qty="{{ (float) $bidQtyForTotal }}" @endif>
                                                <span class="js-oc-bid-ukupno {{ ! empty($v['cena_diff']) ? 'text-danger fw-semibold' : '' }} {{ $hasOfferGridCell ? 'js-oc-bid-grid-value' : '' }}"
                                                      @if($hasOfferGridCell) data-oc-original="{{ $offerGridText }}" @endif
                                                      title="{{ $bidHover }}">
                                                    {{ $gridCellOverride !== '' ? $gridCellOverride : ($hasOfferGridCell ? ($offerGridText !== '' ? $offerGridText : '—') : $fmtPrice($bid->isRucnaKalkulacija() && $bidUkupnoCalc !== null ? $bidUkupnoCalc : ($v['ukupno'] ?? null))) }}
                                                </span>
                                                @include('offer-comparison.partials.cell-note', [
                                                    'matchKey' => $matchKey,
                                                    'cellKey' => 'b:'.$bid->id.':uk',
                                                    'note' => $rowNotes['b:'.$bid->id.':uk'] ?? null,
                                                    'canWrite' => $canWriteCell,
                                                    'digitron' => true,
                                                ])
                                            </td>
                                        @elseif($kind === 'isporuka')
                                            <td class="{{ $v['css'] }} {{ ! empty($v['isporuka_diff']) ? 'text-danger' : '' }} {{ $unmatchedClass }} {{ $gridCellClass }} oc-tip"
                                                data-bid-col="{{ $bid->id }}" data-oc-tip="{{ $bidHover }} {{ $gridCellTitle }}"
                                                @if($gridCellTitle !== '') title="{{ $gridCellTitle }}" @endif
                                                @if($hasOfferGridCell) data-oc-bid-grid-cell="1" @endif>
                                                <span class="{{ $hasOfferGridCell ? 'js-oc-bid-grid-value' : '' }}"
                                                      @if($hasOfferGridCell) data-oc-original="{{ $offerGridText }}" @endif
                                                      title="{{ $bidHover }}">
                                                    @if($gridCellOverride !== '')
                                                        {{ $gridCellOverride }}
                                                    @elseif($v['missing'])
                                                        —
                                                    @elseif(! empty($v['isporuka_diff']))
                                                        <div class="small"><del>{{ ($row['predmer_isporuka'] ?? '') !== '' ? $row['predmer_isporuka'] : '—' }}</del></div>
                                                        <div>{{ ($v['isporuka'] ?? '') !== '' ? $v['isporuka'] : '—' }}</div>
                                                    @else
                                                        @php
                                                            $ispShow = ($v['isporuka'] ?? '') !== '' ? (string) $v['isporuka'] : '';
                                                            if ($ispShow === '' && $bid->isRucnaKalkulacija() && ($row['predmer_isporuka'] ?? '') !== '') {
                                                                $ispShow = (string) $row['predmer_isporuka'];
                                                            }
                                                        @endphp
                                                        {{ $ispShow !== '' ? $ispShow : '—' }}
                                                    @endif
                                                </span>
                                                @include('offer-comparison.partials.cell-note', ['matchKey' => $matchKey, 'cellKey' => 'b:'.$bid->id.':isp', 'note' => $rowNotes['b:'.$bid->id.':isp'] ?? null, 'canWrite' => $canWriteCell])
                                            </td>
                                        @elseif($kind === 'jm')
                                            @php
                                                $jmOriginal = $hasOfferGridCell
                                                    ? ($offerGridText !== '' ? $offerGridText : '—')
                                                    : ((($row['jm'] ?? '') !== '' && ($row['jm'] ?? null) !== null) ? $row['jm'] : '—');
                                                $jmHasIzmena = $gridCellOverride !== '';
                                            @endphp
                                            <td class="{{ $v['css'] }} {{ $unmatchedClass }} {{ $gridCellClass }} oc-tip {{ $jmHasIzmena ? 'oc-cell-has-izmena' : '' }}"
                                                data-bid-col="{{ $bid->id }}" data-bid-kind="jm" data-oc-tip="{{ $bidHover }} {{ $gridCellTitle }}"
                                                @if($gridCellTitle !== '') title="{{ $gridCellTitle }}" @endif
                                                @if($hasOfferGridCell) data-oc-bid-grid-cell="1" @endif>
                                                @include('offer-comparison.partials.cell-note', ['matchKey' => $matchKey !== '' ? $matchKey : ('line:'.(int) ($lineId ?? $row['line_id'] ?? 0)), 'cellKey' => 'b:'.$bid->id.':jm', 'note' => $rowNotes['b:'.$bid->id.':jm'] ?? null, 'canWrite' => $canWriteCell, 'showOriginalAndIzmena' => true])
                                                <span class="oc-cell-original-label">Original</span>
                                                <span class="js-oc-bid-grid-value"
                                                      data-oc-original="{{ $jmOriginal }}"
                                                      title="{{ $bidHover }}">{{ $jmOriginal }}</span>
                                            </td>
                                        @else
                                            @php
                                                $otherText = $offerGridIndex !== null ? ($offerGridText !== '' ? $offerGridText : '—') : '—';
                                                if ($bid->isRucnaKalkulacija()) {
                                                    $gridCells = $row['grid_cells'] ?? null;
                                                    $gridIndex = $bidCol['index'] ?? null;
                                                    if (is_array($gridCells) && $gridIndex !== null && array_key_exists((int) $gridIndex, $gridCells)) {
                                                        $gridCell = $gridCells[(int) $gridIndex];
                                                        $otherText = is_scalar($gridCell) ? trim((string) $gridCell) : '';
                                                        if ($otherText === '') {
                                                            $otherText = '—';
                                                        }
                                                    }
                                                }
                                            @endphp
                                            <td class="{{ $v['css'] }} {{ $unmatchedClass }} {{ $gridCellClass }} oc-tip {{ $otherText === '—' ? 'text-muted' : '' }}"
                                                data-bid-col="{{ $bid->id }}" data-oc-tip="{{ $bidHover }} {{ $gridCellTitle }}"
                                                @if($gridCellTitle !== '') title="{{ $gridCellTitle }}" @endif
                                                @if($hasOfferGridCell) data-oc-bid-grid-cell="1" @endif>
                                                <span class="{{ $hasOfferGridCell ? 'js-oc-bid-grid-value' : '' }}"
                                                      @if($hasOfferGridCell) data-oc-original="{{ $offerGridText }}" @endif
                                                      title="{{ $bidHover }}">{{ $gridCellOverride !== '' ? $gridCellOverride : $otherText }}</span>
                                                @include('offer-comparison.partials.cell-note', ['matchKey' => $matchKey, 'cellKey' => 'b:'.$bid->id.':'.($gridCellSuffix ?? 'c'.$bidCol['index']), 'note' => $gridCellNote, 'canWrite' => $canWriteCell])
                                            </td>
                                        @endif
                                    @endforeach
                                @endif
                            @endforeach
                            @endif
