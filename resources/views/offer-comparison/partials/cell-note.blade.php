@php
    $noteText = is_array($note ?? null) ? trim((string) ($note['text'] ?? '')) : '';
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
        $izmenaCena = ($rucna ?? false)
            ? \App\Support\ManualCalcPrice::fromText($noteText)
            : \App\Support\LocalizedNumber::parse($noteText);
    }
    $isJcPick = $izmenaCena !== null;
    if ($isJcPick) {
        $noteTitle = '';
    }
    $cellKeyStr = (string) ($cellKey ?? '');
    $isPriceNote = (bool) preg_match('/^(g:\d+|p:cena|b:\d+:jc)$/', $cellKeyStr)
        && ! empty($digitron);
    // JC/cena: note je sama cena (pick). Ostale ćelije: original + izmena.
    $isJmQtyNote = (bool) preg_match('/^(g:\d+|p:(kolicina|jm|opis|sifra|isporuka|kol|status)|b:\d+:(kol|jm|opis|isp|uk|c\d+))$/', $cellKeyStr);
    $showDualValues = (! $isJcPick && ! $isPriceNote && ($isJmQtyNote || $noteText !== ''))
        || ! empty($showOriginalAndIzmena);
    $showNoteText = $noteText !== '' && ($isJcPick || $showDualValues || $isPriceNote);
@endphp
@php
    $typeLabels = ['rad' => 'R', 'materijal' => 'M', 'radimaterijal' => 'RM'];
    $typeTitles = ['rad' => 'Rad', 'materijal' => 'Materijal', 'radimaterijal' => 'Rad i materijal'];
    $activeBidType = $bidType ?? ($defaultBidType ?? 'radimaterijal');
    if (! isset($typeLabels[$activeBidType])) {
        $activeBidType = 'radimaterijal';
    }
@endphp
@if(($matchKey ?? '') !== '' && ($cellKey ?? '') !== '')
    @php
        $isPredmerCellTools = (bool) preg_match('/^(g:\d+|p:[a-z]+)$/', (string) ($cellKey ?? ''));
        $predmerJcFiPopup = $isPredmerCellTools && ! empty($fiEdit);
    @endphp
    <div class="oc-cell-tools js-oc-cell-tools {{ $isPredmerCellTools ? 'oc-predmer-tools' : '' }}"
         data-match-key="{{ $matchKey }}"
         data-cell-key="{{ $cellKey }}"
         @if($predmerJcFiPopup) data-oc-fi-popup="1" @endif>
        @if($canWrite ?? false)
            <button type="button"
                    class="btn btn-link btn-sm p-0 {{ $isPredmerCellTools ? 'text-dark' : 'text-secondary' }} js-oc-cell-pencil {{ $predmerJcFiPopup ? 'js-oc-predmer-jc-edit' : '' }}"
                    title="{{ $predmerJcFiPopup ? 'Izmena JC ili FI % (popup)' : 'Izmena ćelije' }}">
                <i class="bi bi-pencil"></i>
            </button>
            {{-- Na predmeru: olovčica (+ satić). Na JC predmera olovčica otvara FI/JC popup. Digitron/% samo na ponudama. --}}
            @if(! $isPredmerCellTools && ($digitron ?? false))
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
        <button type="button" class="btn btn-link btn-sm p-0 text-secondary js-oc-cell-eye {{ $hasHistory ? '' : 'd-none' }}" title="Istorija izmena">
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
         @if($noteTitle !== '') title="{{ $noteTitle }}" @endif>@if($showDualValues && $noteText !== '')<span class="oc-cell-izmena-label">Izmena</span>@endif<span class="js-oc-cell-note-text">{{ $noteText }}</span></div>
    @if($canWrite ?? false)
        <div class="js-oc-cell-editor d-none">
            <textarea class="form-control form-control-sm js-oc-cell-input" rows="2" maxlength="2000" placeholder="Izmena — čuva se odmah">{{ $noteText }}</textarea>
            <div class="d-flex gap-1 mt-1 align-items-center">
                <button type="button" class="btn btn-sm btn-outline-secondary py-0 js-oc-cell-cancel">Otkaži</button>
                <span class="small text-muted">Čuva se automatski</span>
            </div>
        </div>
    @endif
@endif
