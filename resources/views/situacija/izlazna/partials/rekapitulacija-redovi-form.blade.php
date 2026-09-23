@php
    use App\Support\SituacijaObracunHelper;

    $rekapitulacijaRedovi = old('rows')
        ? collect(old('rows'))->map(fn ($r) => (object) ['naziv' => $r['naziv'] ?? ''])
        : ($project->rekapitulacijaRedovi ?? collect());

    if ($rekapitulacijaRedovi->isEmpty()) {
        $rekapitulacijaRedovi = collect([['naziv' => '']]);
    }

    $brutoPreview = 0.0;
    if (! empty($obracunSaldo['columns'])) {
        $lastPriv = collect($obracunSaldo['columns'])->filter(fn ($c) => ($c['tip'] ?? '') === 'privremena')->last();
        $brutoPreview = (float) ($lastPriv['bruto'] ?? 0);
    }
    $valutaRekap = $obracunSaldo['valuta'] ?? ($ugovor?->valutaKod() ?? 'EUR');
    $rekapRedoviOtvoreni = $errors->has('rekapitulacija');
@endphp

<div class="accordion mb-3" id="rekapitulacijaRedoviAccordion">
    <div class="accordion-item">
        <h2 class="accordion-header">
            <button class="accordion-button py-2 {{ $rekapRedoviOtvoreni ? '' : 'collapsed' }}" type="button"
                    data-bs-toggle="collapse" data-bs-target="#rekapitulacijaRedoviBody"
                    aria-expanded="{{ $rekapRedoviOtvoreni ? 'true' : 'false' }}">
                Redovi rekapitulacije (discipline)
                @if($brutoPreview > 0)
                    <span class="badge text-bg-light border ms-2 fw-normal">
                        Poslednji bruto: {{ SituacijaObracunHelper::formatIznosValuta($brutoPreview, $valutaRekap) }}
                    </span>
                @endif
            </button>
        </h2>
        <div id="rekapitulacijaRedoviBody" class="accordion-collapse collapse {{ $rekapRedoviOtvoreni ? 'show' : '' }}">
            <div class="accordion-body">
                <p class="small text-muted mb-2">
                    Samo nazivi i redosled disciplina (Excel kolone A i B). Iznose unosite na svakoj privremenoj.
                </p>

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
                            <th style="width: 9rem;" class="text-end">Iznos (pregled)</th>
                            <th style="width: 3rem;"></th>
                        </tr>
                    </thead>
                    <tbody id="rekapitulacija-redovi-list">
                        @foreach($rekapitulacijaRedovi as $index => $red)
                        @php
                            $naziv = is_object($red) ? ($red->naziv ?? '') : ($red['naziv'] ?? '');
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
                            <td class="text-end small text-muted rekapitulacija-iznos-preview">—</td>
                            <td class="text-center">
                                <button type="button" class="btn btn-outline-danger btn-sm py-0 px-1 rekapitulacija-remove" title="Ukloni red">&times;</button>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="table-light">
                            <td colspan="2" class="text-end fw-semibold">Ukupno (pregled):</td>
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
                Bez sačuvanih naziva Excel koristi grupe radova sa ugovora.
            </div>
        </form>
            </div>
        </div>
    </div>
</div>

@once
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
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
            const nazivInput = row.querySelector('.rekapitulacija-naziv');
            if (nazivInput) nazivInput.name = 'rows[' + i + '][naziv]';
        });
        rowIndex = list.querySelectorAll('.rekapitulacija-red-row').length;
        updateSums();
    }

    function updateSums() {
        const rows = list.querySelectorAll('.rekapitulacija-red-row');
        const count = rows.length;
        if (count === 0 || brutoPreview <= 0) {
            rows.forEach(function (row) {
                const previewCell = row.querySelector('.rekapitulacija-iznos-preview');
                if (previewCell) previewCell.textContent = '—';
            });
            const iznosSumEl = document.getElementById('rekapitulacija-iznos-sum');
            if (iznosSumEl) iznosSumEl.textContent = '—';
            return;
        }

        const poRedu = brutoPreview / count;
        let sumIznos = 0;

        rows.forEach(function (row, idx) {
            const previewCell = row.querySelector('.rekapitulacija-iznos-preview');
            const iznos = idx === count - 1 ? brutoPreview - sumIznos : poRedu;
            if (idx < count - 1) sumIznos += iznos;
            if (previewCell) previewCell.textContent = formatIznos(iznos);
        });

        const iznosSumEl = document.getElementById('rekapitulacija-iznos-sum');
        if (iznosSumEl) iznosSumEl.textContent = formatIznos(brutoPreview);
    }

    function bindRow(row) {
        const removeBtn = row.querySelector('.rekapitulacija-remove');
        if (removeBtn) {
            removeBtn.addEventListener('click', function () {
                const rows = list.querySelectorAll('.rekapitulacija-red-row');
                if (rows.length <= 1) {
                    const nazivInput = row.querySelector('.rekapitulacija-naziv');
                    if (nazivInput) nazivInput.value = '';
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
            const nazivInput = clone.querySelector('.rekapitulacija-naziv');
            if (nazivInput) {
                nazivInput.value = '';
                nazivInput.name = 'rows[' + rowIndex + '][naziv]';
            }
            const preview = clone.querySelector('.rekapitulacija-iznos-preview');
            if (preview) preview.textContent = '—';
            list.appendChild(clone);
            rowIndex++;
            bindRow(clone);
            reindexRows();
        });
    }

    reindexRows();
});
</script>
@endpush
@endonce
