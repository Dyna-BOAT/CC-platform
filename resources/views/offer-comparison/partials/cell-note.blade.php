@php
    $noteText = is_array($note ?? null) ? trim((string) ($note['text'] ?? '')) : '';
    $noteBy = is_array($note ?? null) ? trim((string) ($note['name'] ?? '')) : '';
    $noteAt = is_array($note ?? null) ? trim((string) ($note['at'] ?? '')) : '';
    $noteTitle = trim($noteBy.($noteAt !== '' ? ' · '.$noteAt : ''));
@endphp
@if(($matchKey ?? '') !== '' && ($cellKey ?? '') !== '')
    <div class="oc-cell-tools js-oc-cell-tools" data-match-key="{{ $matchKey }}" data-cell-key="{{ $cellKey }}">
        @if($canWrite ?? false)
            <button type="button" class="btn btn-link btn-sm p-0 text-secondary js-oc-cell-pencil" title="Dopisi izmenu">
                <i class="bi bi-pencil"></i>
            </button>
        @endif
        <button type="button" class="btn btn-link btn-sm p-0 text-secondary js-oc-cell-eye {{ $noteText === '' ? 'd-none' : '' }}" title="Prikaži izmenu">
            <i class="bi bi-eye"></i>
        </button>
    </div>
    <div class="js-oc-cell-note oc-cell-note d-none" @if($noteTitle !== '') title="{{ $noteTitle }}" @endif>{{ $noteText }}</div>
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
