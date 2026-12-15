@php
    $columnPreview = is_array($comparison->meta['column_preview'] ?? null) ? $comparison->meta['column_preview'] : [];
    $columnFields = [
        'opis' => 'Opis',
        'sifra' => 'Šifra',
        'redni_broj' => 'Redni broj',
        'jm' => 'Jedinica mere',
        'kolicina' => 'Količina',
        'cena' => 'Jedinična cena',
        'ukupno' => 'Ukupno',
    ];
@endphp
<div class="alert alert-warning">
    <div class="fw-semibold mb-1">Izaberi kolone pre upisa</div>
    <p class="mb-0 small">Predmer još nije upisan. Označi koja je kolona opis, JM, količina, cena i ukupno. Prazno polje se ne upisuje i ne nagađa se po susednoj koloni. <strong>OPIS</strong> i <strong>PRILOG</strong> biraš ili za ceo dokument, ili za jedan sheet i ne idu u grid. <strong>Rekapitulacija</strong> takođe nema te kolone: sheet ostaje zbog Excel formula, koje se obrađuju kao formule predmera.</p>
</div>
<div class="modal fade" id="ocColumnMapModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-labelledby="ocColumnMapTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <form method="POST" action="{{ route('offer-comparison.confirm-columns', $comparison) }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="ocColumnMapTitle">Kolone predmera</h5>
                </div>
                <div class="modal-body">
                    @php
                        $previewByFile = [];
                        foreach ($columnPreview as $sheetIndex => $sheet) {
                            $fileKey = (string) ($sheet['file'] ?? '');
                            $previewByFile[$fileKey][] = ['index' => $sheetIndex] + (is_array($sheet) ? $sheet : []);
                        }
                    @endphp
                    <div class="accordion" id="ocColumnFiles">
                    @forelse($previewByFile as $file => $fileSheets)
                        @php $colFileId = 'oc-col-file-'.$loop->index; @endphp
                        <div class="accordion-item js-oc-file-block">
                            <h2 class="accordion-header">
                                <button class="accordion-button {{ $loop->first ? '' : 'collapsed' }} py-2" type="button" data-bs-toggle="collapse" data-bs-target="#{{ $colFileId }}" aria-expanded="{{ $loop->first ? 'true' : 'false' }}" aria-controls="{{ $colFileId }}">
                                    <span class="text-break">{{ $file !== '' ? $file : 'Dokument' }}</span>
                                    <span class="badge text-bg-secondary ms-2">{{ count($fileSheets) }}</span>
                                </button>
                            </h2>
                            <div id="{{ $colFileId }}" class="accordion-collapse collapse {{ $loop->first ? 'show' : '' }}" data-bs-parent="#ocColumnFiles">
                            <div class="accordion-body overflow-auto py-2" style="max-height: 360px;">
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                <input type="hidden" name="files[{{ $loop->index }}][name]" value="{{ $file }}">
                                <label class="small mb-0">
                                    Ceo dokument
                                    <select name="files[{{ $loop->index }}][oznaka]" class="form-select form-select-sm mt-1 js-oc-file-oznaka" style="width:auto;">
                                        <option value="">Po sheetu</option>
                                        <option value="opis">OPIS — ceo dokument</option>
                                        <option value="prilog">PRILOG — ceo dokument</option>
                                    </select>
                                </label>
                            </div>
                    @foreach($fileSheets as $sheet)
                        @php
                            $sheetIndex = (int) ($sheet['index'] ?? 0);
                            $sheetName = (string) ($sheet['sheet'] ?? '');
                            $headers = is_array($sheet['headers'] ?? null) ? $sheet['headers'] : [];
                            $suggested = is_array($sheet['suggested'] ?? null) ? $sheet['suggested'] : [];
                        @endphp
                        <div class="border rounded p-2 mb-2 ms-2 js-oc-sheet-block">
                            <div class="small fw-semibold mb-2">{{ $sheetName !== '' ? $sheetName : 'Sheet' }}</div>
                            <input type="hidden" name="sheets[{{ $sheetIndex }}][key]" value="{{ $file }}||{{ $sheetName }}">
                            <label class="small mb-2 d-block">
                                Ovaj sheet
                                <select name="sheets[{{ $sheetIndex }}][oznaka]" class="form-select form-select-sm mt-1 js-oc-sheet-oznaka" style="width:auto;">
                                    <option value="">Predmer / predračun</option>
                                    <option value="rekapitulacija">Rekapitulacija — formule kao predmer</option>
                                    <option value="opis">OPIS — samo ovaj sheet</option>
                                    <option value="prilog">PRILOG — samo ovaj sheet</option>
                                </select>
                            </label>
                            <div class="d-flex flex-wrap gap-2 js-oc-column-fields">
                                @foreach($columnFields as $field => $fieldLabel)
                                    @php $suggestedIndex = $suggested[$field] ?? null; @endphp
                                    <label class="small mb-0">
                                        {{ $fieldLabel }}
                                        <select name="sheets[{{ $sheetIndex }}][{{ $field }}]" class="form-select form-select-sm mt-1" style="min-width:12rem;">
                                            <option value="">— ne upisuj —</option>
                                            @foreach($headers as $header)
                                                <option value="{{ (int) $header['index'] }}" @selected($suggestedIndex !== null && (int) $suggestedIndex === (int) $header['index'])>
                                                    {{ ($header['label'] ?? '') !== '' ? $header['label'] : ('Kolona '.(((int) $header['index']) + 1)) }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                            </div>
                            </div>
                        </div>
                    @empty
                        <p class="small text-muted mb-0">Nema zaglavlja za izbor. Pokreni obradu ponovo.</p>
                    @endforelse
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-dark" @if($columnPreview === []) disabled @endif>Sačuvaj kolone i učitaj predmer</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    function sheetSync(select) {
        var box = select.closest('.js-oc-sheet-block');
        var fields = box ? box.querySelector('.js-oc-column-fields') : null;
        var hide = select.disabled || select.value === 'opis' || select.value === 'prilog' || select.value === 'rekapitulacija';
        if (fields) fields.hidden = hide;
    }
    document.querySelectorAll('.js-oc-file-oznaka').forEach(function (fileSelect) {
        var syncFile = function () {
            var block = fileSelect.closest('.js-oc-file-block');
            var whole = fileSelect.value === 'opis' || fileSelect.value === 'prilog';
            if (!block) return;
            block.querySelectorAll('.js-oc-sheet-oznaka').forEach(function (sheetSelect) {
                sheetSelect.disabled = whole;
                if (whole) sheetSelect.value = '';
                sheetSync(sheetSelect);
            });
        };
        fileSelect.addEventListener('change', syncFile);
        syncFile();
    });
    document.querySelectorAll('.js-oc-sheet-oznaka').forEach(function (select) {
        select.addEventListener('change', function () { sheetSync(select); });
        sheetSync(select);
    });
    var el = document.getElementById('ocColumnMapModal');
    if (!el || !window.bootstrap || !bootstrap.Modal) return;
    bootstrap.Modal.getOrCreateInstance(el).show();
});
</script>
