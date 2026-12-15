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
    <p class="mb-0 small">Predmer još nije upisan. Označi koja je kolona opis, JM, količina, cena i ukupno. Prazno polje se ne upisuje i ne nagađa se po susednoj koloni.</p>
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
                    @forelse($columnPreview as $sheetIndex => $sheet)
                        @php
                            $file = (string) ($sheet['file'] ?? '');
                            $sheetName = (string) ($sheet['sheet'] ?? '');
                            $headers = is_array($sheet['headers'] ?? null) ? $sheet['headers'] : [];
                            $suggested = is_array($sheet['suggested'] ?? null) ? $sheet['suggested'] : [];
                        @endphp
                        <div class="border rounded p-2 mb-3">
                            <div class="small fw-semibold mb-2">{{ $file !== '' ? $file.' · ' : '' }}{{ $sheetName !== '' ? $sheetName : 'Sheet' }}</div>
                            <input type="hidden" name="sheets[{{ $sheetIndex }}][key]" value="{{ $file }}||{{ $sheetName }}">
                            <div class="d-flex flex-wrap gap-2">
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
                    @empty
                        <p class="small text-muted mb-0">Nema zaglavlja za izbor. Pokreni obradu ponovo.</p>
                    @endforelse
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
    var el = document.getElementById('ocColumnMapModal');
    if (!el || !window.bootstrap || !bootstrap.Modal) return;
    bootstrap.Modal.getOrCreateInstance(el).show();
});
</script>
