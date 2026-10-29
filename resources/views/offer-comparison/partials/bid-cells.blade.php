                            @if(! empty($showPositionTracking))
                            @foreach($bids as $bid)
                                @php $v = $row['bids'][(int) $bid->id] ?? null; @endphp
                                @if(! $v)
                                    <td class="oc-cell-missing oc-tip" colspan="{{ $bidColCount }}" data-bid-col="{{ $bid->id }}" data-oc-tip="{{ $bid->hoverTitle() }}" title="{{ $bid->hoverTitle() }}">—
                                        @include('offer-comparison.partials.cell-note', ['matchKey' => $matchKey, 'cellKey' => 'b:'.$bid->id.':nema', 'note' => $rowNotes['b:'.$bid->id.':nema'] ?? null, 'canWrite' => $canWriteCell])
                                    </td>
                                @else
                                    @php
                                        $inPredmer = ! empty($row['in_predmer']);
                                        $unmatchedWarn = 'Cena se ne može dodati jer pozicija nije uparena sa predmerom.';
                                        $canPick = empty($v['missing']) && $inPredmer;
                                        $pickedCombined = $canPick && $selectedBid && (int) $selectedBid === (int) $bid->id;
                                        $pickedRad = $canPick && $selectedRad && (int) $selectedRad === (int) $bid->id;
                                        $pickedMat = $canPick && $selectedMat && (int) $selectedMat === (int) $bid->id;
                                        $picked = $pickedCombined || $pickedRad || $pickedMat;
                                        $pickClass = $canPick ? 'js-oc-pick' : '';
                                        $pickedClass = $pickedCombined ? 'oc-picked' : ($pickedRad ? 'oc-picked-rad' : ($pickedMat ? 'oc-picked-mat' : ''));
                                        $bidHover = $bid->hoverTitle();
                                        $pickTitle = ! $inPredmer
                                            ? $unmatchedWarn
                                            : ($canPick
                                                ? ('Dupli klik na vrednost: '.($picked ? 'deselektuj · ' : 'izaberi · ').$bidHover)
                                                : $bidHover);
                                        $unmatchedClass = ! $inPredmer ? 'oc-unmatched-offer' : '';
                                        $rowAppliedFi = $appliedFi ?? null;
                                        $rowFiLabel = $fiBadgeLabel ?? null;
                                        if ($picked && $rowFiLabel === null && $rowAppliedFi !== null) {
                                            $rowFiLabel = abs($rowAppliedFi - round($rowAppliedFi)) < 0.0001
                                                ? (string) (int) round($rowAppliedFi)
                                                : rtrim(rtrim(number_format((float) $rowAppliedFi, 2, ',', ''), '0'), ',');
                                        }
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
                                        $bidJcForTotal = \App\Support\LocalizedNumber::parse(is_array($rowNotes['b:'.$bid->id.':jc'] ?? null) ? ($rowNotes['b:'.$bid->id.':jc']['text'] ?? null) : null);
                                        if ($bidJcForTotal === null && ($v['cena'] ?? null) !== null && ($v['cena'] ?? '') !== '') {
                                            $bidJcForTotal = (float) $v['cena'];
                                        }
                                        $bidUkupnoCalc = ($bidJcForTotal !== null && $bidQtyForTotal !== null && $bidQtyForTotal !== '')
                                            ? round((float) $bidJcForTotal * (float) $bidQtyForTotal, 4)
                                            : null;
                                    @endphp
                                    @foreach($bidColumns as $bidCol)
                                        @php $kind = $bidCol['kind'] ?? 'other'; @endphp
                                        @if($kind === 'opis')
                                            <td class="{{ $v['css'] }} {{ $pickClass }} {{ $pickedClass }} {{ $unmatchedClass }} oc-tip"
                                                @if($canPick) data-bid-id="{{ $bid->id }}" @endif
                                                data-bid-col="{{ $bid->id }}" data-oc-tip="{{ $pickTitle }}"
                                                style="min-width:160px;max-width:280px;">
                                                <span class="{{ $canPick ? 'js-oc-pick-value' : '' }}" title="{{ $pickTitle }}">
                                                    @if($bid->isRucnaKalkulacija())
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
                                            <td class="{{ $v['css'] }} {{ $qtyChanged ? 'fw-semibold' : '' }} {{ $pickClass }} {{ $pickedClass }} {{ $unmatchedClass }} oc-tip"
                                                @if($canPick) data-bid-id="{{ $bid->id }}" @endif
                                                data-bid-col="{{ $bid->id }}" data-bid-kind="kolicina" data-oc-tip="{{ $qtyTip }}"
                                                @if($bidQtyForTotal !== null && $bidQtyForTotal !== '') data-oc-qty="{{ (float) $bidQtyForTotal }}" @endif>
                                                @php
                                                    $kolShow = $v['kolicina'] ?? null;
                                                    if (($kolShow === null || $kolShow === '') && $bid->isRucnaKalkulacija()) {
                                                        $kolShow = $row['formula_kolicina'] ?? $row['predmer_kolicina'] ?? null;
                                                    }
                                                @endphp
                                                <span class="{{ $canPick ? 'js-oc-pick-value' : '' }}" title="{{ $qtyTip }}">{{ $fmt($kolShow) }}</span>
                                                @include('offer-comparison.partials.cell-note', ['matchKey' => $matchKey, 'cellKey' => 'b:'.$bid->id.':kol', 'note' => $rowNotes['b:'.$bid->id.':kol'] ?? null, 'canWrite' => $canWriteCell])
                                            </td>
                                        @elseif($kind === 'cena')
                                            @php
                                                $jcNoteRaw = is_array($rowNotes['b:'.$bid->id.':jc'] ?? null) ? ($rowNotes['b:'.$bid->id.':jc']['text'] ?? null) : null;
                                                $jcNotePrice = $bid->isRucnaKalkulacija()
                                                    ? \App\Support\ManualCalcPrice::fromText(is_scalar($jcNoteRaw) ? (string) $jcNoteRaw : null)
                                                    : \App\Support\LocalizedNumber::parse($jcNoteRaw);
                                                $jcPickable = $inPredmer && ($canPick || $jcNotePrice !== null);
                                                $cenaTip = ! $inPredmer
                                                    ? $unmatchedWarn
                                                    : ($jcNotePrice !== null
                                                        ? 'Dupli klik na izmenu bira tu jediničnu cenu i ovu ponudu. '.$pickTitle
                                                        : $pickTitle);
                                            @endphp
                                            <td class="{{ $v['css'] }} {{ $jcPickable ? 'js-oc-pick' : '' }} {{ $pickedClass }} {{ $unmatchedClass }} oc-tip"
                                                @if($jcPickable) data-bid-id="{{ $bid->id }}" @endif
                                                data-bid-col="{{ $bid->id }}" data-bid-kind="cena" data-oc-tip="{{ $cenaTip }}">
                                                <span class="{{ $canPick ? 'js-oc-pick-value' : '' }} {{ ! empty($v['cena_diff']) ? 'text-danger fw-semibold' : '' }}" title="{{ $cenaTip }}">
                                                    {{ $fmtPrice($v['cena'] ?? null) }}
                                                </span>@if($picked && $rowFiLabel !== null)<span class="oc-fi-badge js-oc-fi-badge" title="FI dodat pri izboru cene">FI {{ $rowFiLabel }}%</span>@endif
                                                @include('offer-comparison.partials.cell-note', [
                                                    'matchKey' => $matchKey,
                                                    'cellKey' => 'b:'.$bid->id.':jc',
                                                    'note' => $rowNotes['b:'.$bid->id.':jc'] ?? null,
                                                    'canWrite' => $canWriteCell,
                                                    'pickBidId' => $inPredmer ? $bid->id : null,
                                                    'rucna' => $bid->isRucnaKalkulacija(),
                                                    'digitron' => $bid->isRucnaKalkulacija(),
                                                    'izmenaActive' => $inPredmer && (
                                                        (int) ($izmenaPicks['puna'] ?? 0) === (int) $bid->id
                                                        || (int) ($izmenaPicks['rad'] ?? 0) === (int) $bid->id
                                                        || (int) ($izmenaPicks['materijal'] ?? 0) === (int) $bid->id
                                                    ),
                                                ])
                                            </td>
                                        @elseif($kind === 'ukupno')
                                            <td class="{{ $v['css'] }} {{ $pickClass }} {{ $pickedClass }} {{ $unmatchedClass }} oc-tip"
                                                @if($canPick) data-bid-id="{{ $bid->id }}" @endif
                                                data-bid-col="{{ $bid->id }}" data-bid-kind="ukupno" data-oc-tip="{{ $pickTitle }}"
                                                @if($bidQtyForTotal !== null && $bidQtyForTotal !== '') data-oc-qty="{{ (float) $bidQtyForTotal }}" @endif>
                                                <span class="js-oc-bid-ukupno {{ $canPick ? 'js-oc-pick-value' : '' }} {{ ! empty($v['cena_diff']) ? 'text-danger fw-semibold' : '' }}" title="{{ $pickTitle }}">
                                                    {{ $fmtPrice($bid->isRucnaKalkulacija() && $bidUkupnoCalc !== null ? $bidUkupnoCalc : ($v['ukupno'] ?? null)) }}
                                                </span>
                                                @include('offer-comparison.partials.cell-note', ['matchKey' => $matchKey, 'cellKey' => 'b:'.$bid->id.':uk', 'note' => $rowNotes['b:'.$bid->id.':uk'] ?? null, 'canWrite' => $canWriteCell])
                                            </td>
                                        @elseif($kind === 'isporuka')
                                            <td class="{{ $v['css'] }} {{ ! empty($v['isporuka_diff']) ? 'text-danger' : '' }} {{ $pickClass }} {{ $pickedClass }} {{ $unmatchedClass }} oc-tip"
                                                @if($canPick) data-bid-id="{{ $bid->id }}" @endif
                                                data-bid-col="{{ $bid->id }}" data-oc-tip="{{ $pickTitle }}">
                                                <span class="{{ $canPick ? 'js-oc-pick-value' : '' }}" title="{{ $pickTitle }}">
                                                    @if($v['missing'])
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
                                            <td class="{{ $v['css'] }} {{ $pickClass }} {{ $pickedClass }} {{ $unmatchedClass }} oc-tip"
                                                @if($canPick) data-bid-id="{{ $bid->id }}" @endif
                                                data-bid-col="{{ $bid->id }}" data-oc-tip="{{ $pickTitle }}">
                                                <span class="{{ $canPick ? 'js-oc-pick-value' : '' }}" title="{{ $pickTitle }}">{{ ($row['jm'] ?? '') !== '' && ($row['jm'] ?? null) !== null ? $row['jm'] : '—' }}</span>
                                                @include('offer-comparison.partials.cell-note', ['matchKey' => $matchKey, 'cellKey' => 'b:'.$bid->id.':jm', 'note' => $rowNotes['b:'.$bid->id.':jm'] ?? null, 'canWrite' => $canWriteCell])
                                            </td>
                                        @else
                                            @php
                                                $otherText = '—';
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
                                            <td class="{{ $v['css'] }} {{ $pickClass }} {{ $pickedClass }} {{ $unmatchedClass }} oc-tip {{ $otherText === '—' ? 'text-muted' : '' }}"
                                                @if($canPick) data-bid-id="{{ $bid->id }}" @endif
                                                data-bid-col="{{ $bid->id }}" data-oc-tip="{{ $pickTitle }}">
                                                <span class="{{ $canPick ? 'js-oc-pick-value' : '' }}" title="{{ $pickTitle }}">{{ $otherText }}</span>
                                                @include('offer-comparison.partials.cell-note', ['matchKey' => $matchKey, 'cellKey' => 'b:'.$bid->id.':c'.$bidCol['index'], 'note' => $rowNotes['b:'.$bid->id.':c'.$bidCol['index']] ?? null, 'canWrite' => $canWriteCell])
                                            </td>
                                        @endif
                                    @endforeach
                                @endif
                            @endforeach
                            @endif
