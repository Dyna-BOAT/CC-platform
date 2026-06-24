@php
    $ud = $ugovornaDokumentacija ?? [];
    $garancije = old('ud_garancije', $ud['ud_garancije'] ?? []);
    if (! is_array($garancije) || $garancije === []) {
        $garancije = [['tip' => '', 'instrument' => '', 'vrednost' => '', 'datum_od' => '', 'datum_do' => '', 'napomena' => '']];
    }
    $garancijaTipovi = [
        'Avans',
        'Dobro izvršenje posla',
        'Garancija za otklanjanje nedostataka u garantnom roku',
        'Depozit',
    ];
    $garancijaInstrumenti = ['Bankarska garancija', 'Menična'];
@endphp

<tr class="table-info">
    <td colspan="2" class="fw-bold">Ugovorna dokumentacija</td>
</tr>
<tr>
    <td style="width: 35%;" class="fw-semibold text-muted">Ugovor br.</td>
    <td>
        <input type="text"
               name="ud_ugovor_broj"
               class="form-control form-control-sm"
               value="{{ old('ud_ugovor_broj', $ud['ud_ugovor_broj'] ?? '') }}">
    </td>
</tr>
<tr>
    <td class="fw-semibold text-muted">Datum potpisivanja</td>
    <td>
        <input type="date"
               name="ud_datum_potpisivanja"
               class="form-control form-control-sm"
               value="{{ old('ud_datum_potpisivanja', $ud['ud_datum_potpisivanja'] ?? '') }}">
    </td>
</tr>
<tr>
    <td class="fw-semibold text-muted">Predmet ugovora</td>
    <td>
        <textarea name="ud_predmet_ugovora" class="form-control form-control-sm" rows="3">{{ old('ud_predmet_ugovora', $ud['ud_predmet_ugovora'] ?? '') }}</textarea>
    </td>
</tr>
<tr>
    <td class="fw-semibold text-muted">Tip ugovora</td>
    <td>
        <input type="text"
               name="ud_tip_ugovora"
               class="form-control form-control-sm"
               value="{{ old('ud_tip_ugovora', $ud['ud_tip_ugovora'] ?? '') }}">
    </td>
</tr>
<tr>
    <td class="fw-semibold text-muted">Ukupna vrednost ugovora</td>
    <td>
        <textarea name="ud_ukupna_vrednost" class="form-control form-control-sm" rows="2">{{ old('ud_ukupna_vrednost', $ud['ud_ukupna_vrednost'] ?? '') }}</textarea>
    </td>
</tr>
<tr>
    <td class="fw-semibold text-muted">Avans</td>
    <td>
        <textarea name="ud_avans" class="form-control form-control-sm" rows="2">{{ old('ud_avans', $ud['ud_avans'] ?? '') }}</textarea>
    </td>
</tr>
<tr>
    <td class="fw-semibold text-muted">Rok</td>
    <td>
        <textarea name="ud_rok" class="form-control form-control-sm" rows="2">{{ old('ud_rok', $ud['ud_rok'] ?? '') }}</textarea>
    </td>
</tr>
<tr>
    <td class="fw-semibold text-muted">Garantni period</td>
    <td>
        <textarea name="ud_garantni_period" class="form-control form-control-sm" rows="2">{{ old('ud_garantni_period', $ud['ud_garantni_period'] ?? '') }}</textarea>
    </td>
</tr>
<tr>
    <td class="fw-semibold text-muted">Ugovorne kazne</td>
    <td>
        <textarea name="ud_ugovorne_kazne" class="form-control form-control-sm" rows="3">{{ old('ud_ugovorne_kazne', $ud['ud_ugovorne_kazne'] ?? '') }}</textarea>
    </td>
</tr>
<tr>
    <td class="fw-semibold text-muted">Garancija za avans</td>
    <td>
        <textarea name="ud_garancija_za_avans" class="form-control form-control-sm" rows="2">{{ old('ud_garancija_za_avans', $ud['ud_garancija_za_avans'] ?? '') }}</textarea>
    </td>
</tr>
<tr>
    <td class="fw-semibold text-muted align-top">Garancije</td>
    <td class="p-2">
        <div id="ud-garancije-list" class="d-flex flex-column gap-2">
            @foreach($garancije as $index => $garancija)
            <div class="border rounded p-2 bg-light ud-garancija-row">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="small fw-semibold text-muted">Garancija #{{ $loop->iteration }}</span>
                    <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2 ud-garancija-remove" title="Ukloni">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="form-label small mb-0">Tip garancije</label>
                        <input type="text"
                               name="ud_garancije[{{ $index }}][tip]"
                               class="form-control form-control-sm"
                               list="ud-garancija-tipovi"
                               value="{{ $garancija['tip'] ?? '' }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small mb-0">Instrument</label>
                        <input type="text"
                               name="ud_garancije[{{ $index }}][instrument]"
                               class="form-control form-control-sm"
                               list="ud-garancija-instrumenti"
                               value="{{ $garancija['instrument'] ?? '' }}">
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small mb-0">Iznos / procenat</label>
                        <input type="text"
                               name="ud_garancije[{{ $index }}][vrednost]"
                               class="form-control form-control-sm"
                               placeholder="npr. 10% ili iznos u valuti"
                               value="{{ $garancija['vrednost'] ?? '' }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small mb-0">Termin garancije — od</label>
                        <input type="date"
                               name="ud_garancije[{{ $index }}][datum_od]"
                               class="form-control form-control-sm"
                               value="{{ $garancija['datum_od'] ?? '' }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small mb-0">Termin garancije — do</label>
                        <input type="date"
                               name="ud_garancije[{{ $index }}][datum_do]"
                               class="form-control form-control-sm"
                               value="{{ $garancija['datum_do'] ?? '' }}">
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small mb-0">Napomena / status</label>
                        <textarea name="ud_garancije[{{ $index }}][napomena]"
                                  class="form-control form-control-sm"
                                  rows="2">{{ $garancija['napomena'] ?? '' }}</textarea>
                    </div>
                </div>
            </div>
            @endforeach
        </div>
        <datalist id="ud-garancija-tipovi">
            @foreach($garancijaTipovi as $tip)
                <option value="{{ $tip }}"></option>
            @endforeach
        </datalist>
        <datalist id="ud-garancija-instrumenti">
            @foreach($garancijaInstrumenti as $instrument)
                <option value="{{ $instrument }}"></option>
            @endforeach
        </datalist>
        <button type="button" id="ud-garancija-add" class="btn btn-outline-secondary btn-sm mt-2">
            <i class="bi bi-plus-lg"></i> Dodaj garanciju
        </button>
        @if(!$ugovor)
            <div class="form-text mt-1">Podaci se mogu uneti ručno. Ako postoji ugovor sa investitorom, polja se inicijalno popunjavaju pri prvom otvaranju.</div>
        @endif
    </td>
</tr>

@push('scripts')
<script>
(function () {
    const list = document.getElementById('ud-garancije-list');
    const addBtn = document.getElementById('ud-garancija-add');
    if (!list || !addBtn) return;

    let garancijaIndex = list.querySelectorAll('.ud-garancija-row').length;

    function renumberRows() {
        list.querySelectorAll('.ud-garancija-row').forEach(function (row, i) {
            const label = row.querySelector('.fw-semibold.text-muted');
            if (label) label.textContent = 'Garancija #' + (i + 1);
        });
    }

    function bindRemove(row) {
        const btn = row.querySelector('.ud-garancija-remove');
        if (!btn) return;
        btn.addEventListener('click', function () {
            const rows = list.querySelectorAll('.ud-garancija-row');
            if (rows.length <= 1) {
                row.querySelectorAll('input, textarea').forEach(function (el) { el.value = ''; });
                return;
            }
            row.remove();
            renumberRows();
        });
    }

    list.querySelectorAll('.ud-garancija-row').forEach(bindRemove);

    addBtn.addEventListener('click', function () {
        const template = list.querySelector('.ud-garancija-row');
        if (!template) return;
        const clone = template.cloneNode(true);
        clone.querySelectorAll('input, textarea').forEach(function (el) {
            el.value = '';
            if (el.name) {
                el.name = el.name.replace(/ud_garancije\[\d+\]/, 'ud_garancije[' + garancijaIndex + ']');
            }
        });
        garancijaIndex++;
        list.appendChild(clone);
        bindRemove(clone);
        renumberRows();
    });
})();
</script>
@endpush
