@php
    $noteText = is_array($note ?? null) ? trim((string) ($note['text'] ?? '')) : '';
    // Pečat ne piše rečenicu na ćeliju. FI ostaje podvučeni bedž koji otvara popup.
    if (preg_match('/^Pečat\s+[\d,.]+\s*%:\s*izlazn/u', $noteText) === 1) {
        $noteText = '';
    }
    $noteBy = is_array($note ?? null) ? trim((string) ($note['name'] ?? '')) : '';
    $noteAt = is_array($note ?? null) ? trim((string) ($note['at'] ?? '')) : '';
    $hasHistory = is_array($note ?? null) && (
        ! empty($note['has_history'])
        || $noteText !== ''
        || (is_array($note['history'] ?? null) && $note['history'] !== [])
    );
    $noteTitle = trim($noteBy.($noteAt !== '' ? ' · '.$noteAt : ''));
    $izmenaCena = null;
    if (($pickBidId ?? null) && $noteText !== '') {
        // Digitron / izraz (=) i običan broj — i za Excel i za ručnu ponudu.
        $izmenaCena = \App\Support\ManualCalcPrice::fromText($noteText)
            ?? \App\Support\LocalizedNumber::parse($noteText);
    }
    $isJcPick = $izmenaCena !== null;
    if ($isJcPick) {
        $noteTitle = '';
    }
    $cellKeyStr = (string) ($cellKey ?? '');
    $isPriceNote = (bool) preg_match('/^(g:\d+|p:cena|b:\d+:jc(?:_rad|_mat)?)$/', $cellKeyStr)
        && ! empty($digitron);
    // JC/cena: note je sama cena (pick). Ostale ćelije: original + izmena.
    $isJmQtyNote = (bool) preg_match('/^(g:\d+|p:(kolicina|jm|opis|sifra|isporuka|kol|status)|b:\d+:(kol|jm|opis|isp|uk|c\d+))$/', $cellKeyStr);
    // Jedan red + Enter čuva (osim opisa — Shift+Enter za novi red).
    $isOpisEdit = (bool) preg_match('/^(p:opis|b:\d+:opis)$/', $cellKeyStr)
        || (! empty($forceMultiline));
    $isSingleLineEdit = ! $isOpisEdit && (
        ! empty($forceSingleLine)
        || (bool) preg_match('/^(g:\d+|p:[a-z]+|b:\d+:(kol|jm|jc(?:_rad|_mat)?|uk|isp|c\d+))$/', $cellKeyStr)
    );
    $valueReplacesCell = ! empty($valueReplacesCell);
    $showDualValues = ! $valueReplacesCell && (
        (! $isJcPick && ! $isPriceNote && ($isJmQtyNote || $noteText !== ''))
        || ! empty($showOriginalAndIzmena)
    );
    $showNoteText = ! $valueReplacesCell
        && empty($suppressNoteText)
        && $noteText !== ''
        && ($isJcPick || $showDualValues || $isPriceNote);
    $fiShown = is_array($note ?? null) ? trim((string) ($note['fi_label'] ?? '')) : '';
    if ($fiShown === '') {
        $fiShown = trim((string) ($fiInline ?? ''));
    }
    if (str_starts_with($cellKeyStr, 'b:')) {
        $fiShown = '';
    }
    if ($fiShown !== '' && $fiShown !== 'nije unesen') {
        $fiShown = str_starts_with($fiShown, 'FI') ? $fiShown : ('FI '.$fiShown.'%');
    }
@endphp
@php
    $typeLabels = ['rad' => 'R', 'materijal' => 'M', 'radimaterijal' => 'RM'];
    $typeTitles = ['rad' => 'Rad', 'materijal' => 'Materijal', 'radimaterijal' => 'Rad i materijal'];
    $activeBidType = $bidType ?? ($defaultBidType ?? 'radimaterijal');
    if (! isset($typeLabels[$activeBidType])) {
        $activeBidType = 'radimaterijal';
    }
@endphp
@if(($cellKey ?? '') !== '')
    @php
        $toolsMatchKey = trim((string) ($matchKey ?? ''));
        $isPredmerCellTools = (bool) preg_match('/^(g:\d+|p:[a-z]+)$/', (string) ($cellKey ?? ''));
        // Količina/JM (p:/b:): nikad FI/JC popup. Za g:N fiEdit ostaje samo na JC.
        $isQtyOrJmCell = (bool) preg_match('/^(p:(kolicina|jm|kol)|b:\d+:(kol|jm))$/', $cellKeyStr);
        $predmerJcFiPopup = $isPredmerCellTools && ! empty($fiEdit) && ! $isQtyOrJmCell;
        $toolsAlwaysVisible = $isPredmerCellTools || $isSingleLineEdit || ! empty($showOriginalAndIzmena);
    @endphp
    <div class="oc-cell-tools js-oc-cell-tools {{ $toolsAlwaysVisible ? 'oc-predmer-tools' : '' }}"
         data-match-key="{{ $toolsMatchKey }}"
         data-cell-key="{{ $cellKey }}"
         @if($predmerJcFiPopup) data-oc-fi-popup="1" @endif>
        @if($canWrite ?? false)
            <button type="button"
                    class="btn btn-link btn-sm p-0 {{ $toolsAlwaysVisible ? 'text-dark' : 'text-secondary' }} js-oc-cell-pencil {{ $predmerJcFiPopup ? 'js-oc-predmer-jc-edit' : '' }}"
                    title="{{ $predmerJcFiPopup ? 'Izmena JC ili FI % (popup)' : 'Izmena ćelije' }}">
                <i class="bi bi-pencil" aria-hidden="true"></i>
            </button>
            {{-- Olovka na JC predmera otvara FI. Digitron je i na toj ćeliji: broj posle = je jedinična predmera. --}}
            @if(! empty($digitron) && ! $isQtyOrJmCell)
                <button type="button" class="btn btn-link btn-sm p-0 text-secondary js-oc-digitron" title="Digitron — formula jedinične cene">
                    <i class="bi bi-calculator"></i>
                </button>
            @endif
            @if(! $isPredmerCellTools && ! empty($fiEdit))
                <button type="button" class="btn btn-link btn-sm p-0 text-warning js-oc-cell-fi-edit" title="Izmena FI % i jedinične (popup)">
                    <i class="bi bi-percent"></i>
                </button>
            @endif
        @endif
        @php
            // Predmer JC/FI: satić uvek vidljiv (istorija FI/JC), inače samo kad ima istoriju ćelije.
            $showHistoryBtn = $hasHistory || $predmerJcFiPopup;
        @endphp
        <button type="button" class="btn btn-link btn-sm p-0 text-secondary js-oc-cell-eye {{ $showHistoryBtn ? '' : 'd-none' }}" title="{{ $predmerJcFiPopup ? 'Istorija izmena FI / JC' : 'Istorija izmena' }}">
            <i class="bi bi-stopwatch"></i>
        </button>
    </div>
    @if(($editBidType ?? false) && isset($pickBidId))
        <span class="badge oc-bid-type-badge js-oc-bid-type-badge text-bg-{{ $activeBidType === 'rad' ? 'warning' : ($activeBidType === 'materijal' ? 'info' : 'secondary') }}"
              data-type="{{ $activeBidType }}"
              role="button"
              tabindex="0"
              title="{{ $typeTitles[$activeBidType] }} — klikni za R / M / RM">{{ $typeLabels[$activeBidType] }}</span>
        @if($canWrite ?? false)
            <div class="oc-cell-type-box mt-1 js-oc-cell-type-picker d-none" aria-label="Vrsta cene: R, M ili RM">
                <div class="btn-group btn-group-sm" role="group">
                    @foreach(['rad' => 'R', 'materijal' => 'M', 'radimaterijal' => 'RM'] as $type => $label)
                        @php
                            $isTypeActive = $activeBidType === $type;
                            $isTypeDefault = ($defaultBidType ?? 'radimaterijal') === $type;
                        @endphp
                        <button type="button"
                                class="btn {{ $isTypeActive ? 'btn-dark' : 'btn-outline-dark' }} {{ $isTypeDefault ? 'fw-semibold' : '' }} js-oc-cell-type"
                                data-type="{{ $type }}"
                                data-label="{{ $label }}"
                                aria-pressed="{{ $isTypeActive ? 'true' : 'false' }}"
                                title="{{ $typeTitles[$type] }}{{ $isTypeDefault ? ' (podrazumevano za ponudu)' : '' }}">
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
            </div>
        @endif
    @endif
    <div class="js-oc-cell-note oc-cell-note {{ $showDualValues ? 'oc-cell-izmena-value' : '' }} {{ $isJcPick ? 'js-oc-izmena-pick' : '' }} {{ ($izmenaActive ?? false) ? 'oc-izmena-picked' : '' }} {{ $showNoteText ? '' : 'd-none' }}"
         @if($isJcPick) data-bid-id="{{ (int) $pickBidId }}" @endif
         @if($noteTitle !== '') title="{{ $noteTitle }}" @endif>@if($showDualValues && $noteText !== '')<span class="oc-cell-izmena-label">Izmena</span>@endif<span class="js-oc-cell-note-text">{{ $noteText }}</span>@if($showNoteText && $fiShown !== '' && $fiShown !== 'nije unesen')<span class="oc-fi-badge js-oc-fi-badge js-oc-fi-edit" role="button" tabindex="0" title="Izmena FI % ili jedinične cene">{{ $fiShown }}</span>@endif</div>
    @if($canWrite ?? false)
        <div class="js-oc-cell-editor d-none">
            @if($isSingleLineEdit)
                <input type="text"
                       class="form-control form-control-sm js-oc-cell-input"
                       maxlength="2000"
                       value="{{ $noteText }}"
                       placeholder="Enter = sačuvaj · Esc = otkaži"
                       autocomplete="off">
            @else
                <textarea class="form-control form-control-sm js-oc-cell-input" rows="2" maxlength="2000" placeholder="Enter = sačuvaj · Shift+Enter novi red · Esc = otkaži">{{ $noteText }}</textarea>
            @endif
        </div>
    @endif
@endif
