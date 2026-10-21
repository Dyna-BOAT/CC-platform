@php
    $recapTable = is_array($recapTable ?? null) ? $recapTable : null;
    $recapRows = is_array($recapTable['rows'] ?? null) ? $recapTable['rows'] : [];
    $recapCols = is_array($recapTable['cols'] ?? null) ? $recapTable['cols'] : [];
    $recapCalc = is_array($recapCalc ?? null) ? $recapCalc : [];
    $recapLines = is_array($recapLines ?? null) ? $recapLines : [];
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
            $css[] = 'border:1px solid #7d7d7d';
        }

        return implode(';', $css);
    };
@endphp
@if($recapRows !== [])
    <div class="mt-3">
        <div class="small fw-semibold px-2 py-1 bg-light border border-bottom-0">Rekapitulacija</div>
        <div class="table-responsive border">
            <table class="oc-recap mb-0">
                @if($recapCols !== [])
                    <colgroup>
                        @foreach($recapCols as $colMeta)
                            @php $colWidth = is_array($colMeta) ? (int) ($colMeta['w'] ?? 72) : (int) $colMeta; @endphp
                            <col style="width: {{ $colWidth }}px">
                        @endforeach
                    </colgroup>
                    <thead>
                        <tr>
                            @foreach($recapCols as $colMeta)
                                <th>{{ is_array($colMeta) ? ($colMeta['letter'] ?? '') : '' }}</th>
                            @endforeach
                        </tr>
                    </thead>
                @endif
                <tbody>
                    @foreach($recapRows as $recapRow)
                        @php
                            $excelRow = (int) ($recapRow['excel_row'] ?? 0);
                            $lineId = (int) ($recapLines[$excelRow] ?? 0);
                            $calculated = is_array($recapCalc[$excelRow] ?? null) ? $recapCalc[$excelRow] : [];
                            $cells = is_array($recapRow['cells'] ?? null) ? $recapRow['cells'] : [];
                        @endphp
                        <tr class="{{ $lineId > 0 ? 'js-cmp-row' : '' }}" @if($lineId > 0) data-line-id="{{ $lineId }}" @endif @if(! empty($recapRow['h'])) style="height: {{ (int) $recapRow['h'] }}px;" @endif>
                            @foreach($cells as $cellIndex => $cell)
                                @if(! empty($cell['skip']))
                                    @continue
                                @endif
                                @php
                                    $style = is_array($cell['style'] ?? null) ? $cell['style'] : [];
                                    $formula = is_string($cell['formula'] ?? null) ? $cell['formula'] : '';
                                    $text = is_scalar($cell['t'] ?? null) ? (string) $cell['t'] : '';
                                    $gridIndex = isset($cell['i']) ? (int) $cell['i'] : (int) $cellIndex;
                                    $address = is_string($cell['a'] ?? null) ? $cell['a'] : '';
                                    $calcRaw = $calculated[$gridIndex] ?? '';
                                    $formatCode = is_string($style['nf'] ?? null) ? $style['nf'] : '';
                                    $formulaCalculates = preg_match('/\bSUM(?:IF)?\s*\(/i', $formula) === 1
                                        || preg_match('/[+\-*\/]/', $formula) === 1;
                                    $keepImportedFormat = ! $formulaCalculates && $formatCode === '' && \App\Support\PredmerSifra::isCellCode($text);
                                    if (! $keepImportedFormat && $formula !== '' && is_numeric($calcRaw)) {
                                        $text = $formatCode !== ''
                                            ? \PhpOffice\PhpSpreadsheet\Style\NumberFormat::toFormattedString((float) $calcRaw, $formatCode)
                                            : $fmtPrice((float) $calcRaw);
                                    }
                                @endphp
                                <td data-oc-col="g-{{ $gridIndex }}"
                                    @if($address !== '') data-oc-addr="{{ $address }}" @endif
                                    @if((int) ($cell['rs'] ?? 1) > 1) rowspan="{{ (int) $cell['rs'] }}" @endif
                                    @if((int) ($cell['cs'] ?? 1) > 1) colspan="{{ (int) $cell['cs'] }}" @endif
                                    @if($ocRecapCss($style) !== '') style="{{ $ocRecapCss($style) }}" @endif>
                                    @if($address !== '')
                                        <span class="oc-recap-addr">{{ $address }}</span>
                                    @endif
                                    <span class="js-oc-cell-value">{{ $text }}</span>
                                    @if($formula !== '')
                                        <div class="oc-xl-formula">{{ $formula }}</div>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
