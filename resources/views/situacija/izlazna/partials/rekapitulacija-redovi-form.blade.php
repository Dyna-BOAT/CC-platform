@php
    use App\Support\SituacijaObracunHelper;

    $rekapitulacijaRedovi = old('rows')
        ? collect(old('rows'))->map(fn ($r) => (object) [
            'naziv' => $r['naziv'] ?? '',
            'procenat' => $r['procenat'] ?? null,
        ])
        : ($project->rekapitulacijaRedovi ?? collect());

    if ($rekapitulacijaRedovi->isEmpty()) {
        $rekapitulacijaRedovi = collect([['naziv' => '', 'procenat' => '']]);
    }

    $brutoPreview = 0.0;
    if (! empty($obracunSaldo['columns'])) {
        $lastPriv = collect($obracunSaldo['columns'])->filter(fn ($c) => ($c['tip'] ?? '') === 'privremena')->last();
        $brutoPreview = (float) ($lastPriv['bruto'] ?? 0);
    }
    $valutaRekap = $obracunSaldo['valuta'] ?? ($ugovor?->valutaKod() ?? 'EUR');
@endphp

<div class="card mb-3 border-secondary">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
            <div>
                <h6 class="mb-0">Redovi rekapitulacije (discipline) — po projektu</h6>
                <div class="small text-muted">
                    Ovi redovi se upisuju u Excel sheet <code>rekapitulacija</code> (kolone A, B, F).
                    Iznos u koloni F = bruto tekuće privremene situacije × procenat reda.
                </div>
            </div>
            @if($brutoPreview > 0)
                <span class="badge text-bg-light border">
                    Poslednji bruto: {{ SituacijaObracunHelper::formatIznosValuta($brutoPreview, $valutaRekap) }}
                </span>
            @endif
        </div>

        @if($errors->has('rekapitulacija'))
            <div class="alert alert-danger py-2 small">{{ $errors->first('rekapitulacija') }}</div>
        @endif

        <form method="POST" action="{{ route('situacija-izlazna.rekapitulacija-redovi', $project) }}" id="rekapitulacija-redovi-form">
            @csrf
            @if($ugovor ?? null)
                <input type="hidden" name="ugovor_investitor_id" value="{{ $ugovor->id }}">
            @endif

            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-2 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 3rem;">#</th>
                            <th>Naziv discipline / stavke</th>
                            <th style="width: 8rem;">Procenat (%)</th>
                            <th style="width: 9rem;" class="text-end">Iznos (pregled)</th>
                            <th style="width: 3rem;"></th>
                        </tr>
                    </thead>
                    <tbody id="rekapitulacija-redovi-list">
                        @foreach($rekapitulacijaRedovi as $index => $red)
                        @php
                            $naziv = is_object($red) ? ($red->naziv ?? '') : ($red['naziv'] ?? '');
                            $proc = is_object($red) ? ($red->procenat ?? '') : ($red['procenat'] ?? '');
                        @endphp
                        <tr class="rekapitulacija-red-row">
                            <td class="text-muted rekapitulacija-rimski">{{ $index + 1 }}</td>
                            <td>
                                <input type="text"
                                       name="rows[{{ $index }}][naziv]"
                                       class="form-control form-control-sm rekapitulacija-naziv"
                                       value="{{ $naziv }}"
                                       placeholder="npr. ARHITEKTONSKI RADOVI">
                            </td>
                            <td>
                                <input type="number"
                                       name="rows[{{ $index }}][procenat]"
                                       class="form-control form-control-sm text-end rekapitulacija-procenat"
                                       min="0"
                                       max="100"
                                       step="0.01"
                                       value="{{ $proc !== null && $proc !== '' ? $proc : '' }}"
                                       placeholder="npr. 25">
                            </td>
                            <td class="text-end small text-muted rekapitulacija-iznos-preview">—</td>
                            <td class="text-center">
                                <button type="button" class="btn btn-outline-danger btn-sm py-0 px-1 rekapitulacija-remove" title="Ukloni red">&times;</button>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="table-light">
                            <td colspan="2" class="text-end fw-semibold">Ukupno procenata:</td>
                            <td class="text-end fw-semibold" id="rekapitulacija-procenat-sum">0</td>
                            <td class="text-end fw-semibold" id="rekapitulacija-iznos-sum">—</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="d-flex flex-wrap gap-2 align-items-center">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="rekapitulacija-add-row">
                    + Dodaj red
                </button>
                <button type="submit" class="btn btn-primary btn-sm">Sačuvaj redove</button>
                @if(($ugovorGrupeRadova ?? collect())->isNotEmpty())
                <button type="submit"
                        name="from_ugovor"
                        value="1"
                        class="btn btn-outline-primary btn-sm"
                        onclick="return confirm('Zameniti postojeće redove grupama radova sa ugovora investitora?');">
                    Uvezi iz ugovora (grupe radova)
                </button>
                @endif
            </div>
            <div class="form-text mt-2">
                Ako unesete procenat za sve redove, zbir mora biti 100%.
                Ako procenat ostavite prazan, preostali procenat se ravnomerno deli na te redove.
                Bez sačuvanih redova Excel koristi grupe radova sa ugovora (ravnomerna podela).
            </div>
        </form>
    </div>
</div>

@once
@push('scripts')
<script>
(function () {
    const list = document.getElementById('rekapitulacija-redovi-list');
    const form = document.getElementById('rekapitulacija-redovi-form');
    const addBtn = document.getElementById('rekapitulacija-add-row');
    const brutoPreview = {{ json_encode($brutoPreview) }};
    const rimski = ['I','II','III','IV','V','VI','VII','VIII','IX','X','XI','XII','XIII','XIV','XV'];

    if (!list || !form) return;

    let rowIndex = list.querySelectorAll('.rekapitulacija-red-row').length;

    function formatIznos(n) {
        if (!isFinite(n)) return '—';
        return n.toLocaleString('sr-RS', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
    }

    function reindexRows() {
        list.querySelectorAll('.rekapitulacija-red-row').forEach(function (row, i) {
            const rimCell = row.querySelector('.rekapitulacija-rimski');
            if (rimCell) rimCell.textContent = rimski[i] || String(i + 1);
            row.querySelectorAll('input').forEach(function (input) {
                if (input.name.includes('[naziv]')) input.name = 'rows[' + i + '][naziv]';
                if (input.name.includes('[procenat]')) input.name = 'rows[' + i + '][procenat]';
            });
        });
        rowIndex = list.querySelectorAll('.rekapitulacija-red-row').length;
        updateSums();
    }

    function updateSums() {
        const rows = list.querySelectorAll('.rekapitulacija-red-row');
        let sumProc = 0;
        let hasEmpty = false;
        let sumIznos = 0;

        rows.forEach(function (row) {
            const procInput = row.querySelector('.rekapitulacija-procenat');
            const previewCell = row.querySelector('.rekapitulacija-iznos-preview');
            const raw = (procInput?.value || '').trim();
            let proc = raw === '' ? null : parseFloat(raw.replace(',', '.'));
            if (proc !== null && isFinite(proc)) {
                sumProc += proc;
            } else {
                hasEmpty = true;
            }
        });

        const remaining = Math.max(0, 100 - sumProc);
        const emptyCount = Array.from(rows).filter(function (row) {
            const raw = (row.querySelector('.rekapitulacija-procenat')?.value || '').trim();
            return raw === '';
        }).length;
        const defaultProc = emptyCount > 0 ? remaining / emptyCount : 0;

        rows.forEach(function (row, idx) {
            const procInput = row.querySelector('.rekapitulacija-procenat');
            const previewCell = row.querySelector('.rekapitulacija-iznos-preview');
            const raw = (procInput?.value || '').trim();
            let proc = raw === '' ? defaultProc : parseFloat(raw.replace(',', '.'));
            if (!isFinite(proc)) proc = 0;
            const iznos = brutoPreview > 0 ? (idx === rows.length - 1
                ? brutoPreview - sumIznos
                : brutoPreview * proc / 100) : null;
            if (iznos !== null && idx < rows.length - 1) sumIznos += iznos;
            if (previewCell) {
                previewCell.textContent = iznos !== null ? formatIznos(iznos) : '—';
            }
        });

        const sumEl = document.getElementById('rekapitulacija-procenat-sum');
        const iznosSumEl = document.getElementById('rekapitulacija-iznos-sum');
        if (sumEl) {
            sumEl.textContent = hasEmpty && emptyCount > 0
                ? sumProc.toFixed(2).replace('.', ',') + ' + ravnomerno'
                : sumProc.toFixed(2).replace('.', ',');
            sumEl.classList.toggle('text-danger', !hasEmpty && Math.abs(sumProc - 100) > 0.05);
        }
        if (iznosSumEl) {
            iznosSumEl.textContent = brutoPreview > 0 ? formatIznos(brutoPreview) : '—';
        }
    }

    function bindRow(row) {
        row.querySelectorAll('input').forEach(function (input) {
            input.addEventListener('input', updateSums);
        });
        const removeBtn = row.querySelector('.rekapitulacija-remove');
        if (removeBtn) {
            removeBtn.addEventListener('click', function () {
                const rows = list.querySelectorAll('.rekapitulacija-red-row');
                if (rows.length <= 1) {
                    row.querySelectorAll('input').forEach(function (el) { el.value = ''; });
                    updateSums();
                    return;
                }
                row.remove();
                reindexRows();
            });
        }
    }

    list.querySelectorAll('.rekapitulacija-red-row').forEach(bindRow);

    if (addBtn) {
        addBtn.addEventListener('click', function () {
            const template = list.querySelector('.rekapitulacija-red-row');
            if (!template) return;
            const clone = template.cloneNode(true);
            clone.querySelectorAll('input').forEach(function (el) {
                el.value = '';
                if (el.name.includes('[naziv]')) el.name = 'rows[' + rowIndex + '][naziv]';
                if (el.name.includes('[procenat]')) el.name = 'rows[' + rowIndex + '][procenat]';
            });
            const preview = clone.querySelector('.rekapitulacija-iznos-preview');
            if (preview) preview.textContent = '—';
            list.appendChild(clone);
            rowIndex++;
            bindRow(clone);
            reindexRows();
        });
    }

    reindexRows();
})();
</script>
@endpush
@endonce
