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
@endphp
@if(($matchKey ?? '') !== '' && ($cellKey ?? '') !== '')
    <div class="oc-cell-tools js-oc-cell-tools" data-match-key="{{ $matchKey }}" data-cell-key="{{ $cellKey }}">
        @if($canWrite ?? false)
            <button type="button" class="btn btn-link btn-sm p-0 text-secondary js-oc-cell-pencil" title="Dopisi izmenu">
                <i class="bi bi-pencil"></i>
            </button>
            @if($digitron ?? false)
                <button type="button" class="btn btn-link btn-sm p-0 text-secondary js-oc-digitron" title="Digitron — formula jedinične cene">
                    <i class="bi bi-calculator"></i>
                </button>
            @endif
        @endif
        <button type="button" class="btn btn-link btn-sm p-0 text-secondary js-oc-cell-eye {{ $hasHistory ? '' : 'd-none' }}" title="Istorija izmena">
            <i class="bi bi-stopwatch"></i>
        </button>
    </div>
    <div class="js-oc-cell-note oc-cell-note {{ $isJcPick ? 'js-oc-izmena-pick' : '' }} {{ ($izmenaActive ?? false) ? 'oc-izmena-picked' : '' }} {{ $noteText === '' || ! $isJcPick ? 'd-none' : '' }}"
         @if($isJcPick) data-bid-id="{{ (int) $pickBidId }}" @endif
         @if($noteTitle !== '') title="{{ $noteTitle }}" @endif>{{ $noteText }}</div>
    @if($canWrite ?? false)
        <div class="js-oc-cell-editor d-none">
            <textarea class="form-control form-control-sm js-oc-cell-input" rows="2" maxlength="2000" placeholder="Izmena — čuva se odmah">{{ $noteText }}</textarea>
            <div class="d-flex gap-1 mt-1 align-items-center">
                <button type="button" class="btn btn-sm btn-outline-secondary py-0 js-oc-cell-cancel">Otkaži</button>
                <span class="small text-muted">Čuva se automatski</span>
            </div>
            @if(($editBidType ?? false) && isset($pickBidId))
                <div class="d-flex gap-1 mt-2 align-items-center js-oc-cell-type-picker" aria-label="Vrsta cene za ovu ćeliju">
                    @foreach(['rad' => 'R', 'materijal' => 'M', 'radimaterijal' => 'RM'] as $type => $label)
                        @php
                            $isTypeActive = ($bidType ?? 'radimaterijal') === $type;
                            $isTypeDefault = ($defaultBidType ?? 'radimaterijal') === $type;
                        @endphp
                        <button type="button"
                                class="btn btn-sm py-0 {{ $isTypeActive ? 'btn-secondary' : 'btn-outline-secondary' }} {{ $isTypeDefault ? 'fw-bold' : '' }} js-oc-cell-type"
                                data-type="{{ $type }}"
                                aria-pressed="{{ $isTypeActive ? 'true' : 'false' }}"
                                title="{{ $isTypeDefault ? 'Podrazumevana oznaka ponude' : 'Postavi oznaku za ovu ćeliju' }}">{{ $label }}</button>
                    @endforeach
                </div>
            @endif
        </div>
    @endif
@endif
