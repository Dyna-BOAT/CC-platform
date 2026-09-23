@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5>{{ $ugovor ? 'Izmeni' : 'Novi' }} ugovor - Investitor – projekat: {{ $project->name }}</h5>
        <a href="{{ route('ugovor-investitor.lista', $projectId) }}" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Nazad na listu
        </a>
    </div>

    <form method="POST"
        action="{{ route('ugovor-investitor.update', ['projectID' => $projectId, 'ugovorId' => $ugovor->id ?? null]) }}"
        enctype="multipart/form-data">
        @csrf
        <div class="d-flex justify-content-between align-items-center mb-3 sticky-top bg-white py-2"
            style="z-index: 100; border-bottom: 1px solid #eee;">
            <div class="mt-4">
                <button class="btn btn-sm btn-primary">
                    💾 Sačuvaj
                </button>
            </div>
            <div class="d-flex gap-2">
                @if($ugovor)
                <a href="{{ route('ugovor-investitor.aneksi', ['projectID' => $projectId, 'ugovorId' => $ugovor->id]) }}"
                    class="btn btn-sm btn-outline-warning mb-3">
                    <i class="bi bi-file-plus"></i> Aneksi ({{ $ugovor?->anexi?->count() ?? 0 }})
                </a>
                @endif
            </div>
        </div>

        <div class="row g-4">

            {{-- OSNOVNI PODACI UGOVORA --}}
            <div class="col-md-6">
                <div class="card p-3 border">
                    <h5>Osnovni podaci</h5>

                    <div class="mb-2">
                        <label>Poslovni partner | Investitor</label>
                        <select name="ugovor[poslovni_partner_id]" class="form-select select2">
                            @foreach(\App\Models\PoslovniPartner::all() as $partner)
                            <option value="{{ $partner->id }}"
                                {{ old('ugovor.poslovni_partner_id', $ugovor->poslovni_partner_id ?? null) == $partner->id ? 'selected' : '' }}>
                                {{ $partner->naziv }}
                            </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-2">
                        <label>Ugovorna vrednost</label>
                        <input type="number" step="0.01"
                            name="ugovor[vrednost_ugovora]"
                            value="{{ $ugovor->vrednost_ugovora ?? '' }}"
                            class="form-control">
                    </div>
                    <div class="mb-2">
                        <label>Valuta</label>
                        @php $valutaVrednost = old('ugovor.valuta', $ugovor?->valuta ?? ''); @endphp
                        <select name="ugovor[valuta]" class="form-control" required>
                            <option value="" disabled {{ $valutaVrednost === '' ? 'selected' : '' }}>-- Izaberi --</option>
                            <option value="RSD" {{ $valutaVrednost === 'RSD' ? 'selected' : '' }}>RSD</option>
                            <option value="EUR" {{ $valutaVrednost === 'EUR' ? 'selected' : '' }}>EUR</option>
                            <option value="USD" {{ $valutaVrednost === 'USD' ? 'selected' : '' }}>USD</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label>Predmet ugovora</label>
                        <textarea name="ugovor[predmet_ugovora]"
                            class="form-control">{{ $ugovor->predmet_ugovora ?? '' }}</textarea>
                    </div>

                    <div class="mb-2">
                        <label>Uslovi plaćanja</label>
                        <textarea name="ugovor[uslovi_placanja]"
                            class="form-control">{{ $ugovor->uslovi_placanja ?? '' }}</textarea>
                    </div>

                    <div class="mb-2">
                        <label>Avans (%)</label>
                        @php
                            $avansPredlozi = [5, 10, 15, 20, 25, 30, 45, 75];
                            $avansVrednost = old('ugovor.avans', $ugovor?->avans ?? '');
                        @endphp
                        <input type="number"
                               name="ugovor[avans]"
                               id="ugovor_avans"
                               class="form-control"
                               list="avans-predlozi"
                               min="0"
                               max="100"
                               step="1"
                               placeholder="npr. 25"
                               value="{{ $avansVrednost !== null && $avansVrednost !== '' ? $avansVrednost : '' }}">
                        <datalist id="avans-predlozi">
                            @foreach($avansPredlozi as $proc)
                                <option value="{{ $proc }}">{{ $proc }}%</option>
                            @endforeach
                        </datalist>
                        <div class="form-text">Izaberite predlog iz liste ili unesite procenat ručno (0–100).</div>
                    </div>
                    <div class="mb-2">
                        <label>Depozit (%) — garancija za dobro izvršenje posla</label>
                        @php
                            $depozitPredlozi = [5, 10, 15];
                            $depozitVrednost = old('ugovor.depozit', $ugovor?->depozit ?? ($ugovor?->garancijaProcenat() ?: ''));
                        @endphp
                        <input type="number"
                               name="ugovor[depozit]"
                               id="ugovor_depozit"
                               class="form-control"
                               list="depozit-predlozi"
                               min="0"
                               max="100"
                               step="1"
                               placeholder="npr. 10"
                               value="{{ $depozitVrednost !== null && $depozitVrednost !== '' ? $depozitVrednost : '' }}">
                        <datalist id="depozit-predlozi">
                            @foreach($depozitPredlozi as $proc)
                                <option value="{{ $proc }}">{{ $proc }}%</option>
                            @endforeach
                        </datalist>
                        <div class="form-text">Ovaj procenat se odbija na svakoj privremenoj situaciji (F43). 10% = kao u Structuri.</div>
                    </div>
                    <div class="mb-2">
                        <label>Rok plaćanja (za datum prometa)</label>
                        @php
                            $danaPredlozi = [7, 15, 30, 45, 60, 90];
                            $danaVrednost = old('ugovor.dana_od_datuma_prometa', $ugovor?->dana_od_datuma_prometa ?? '');
                        @endphp
                        <input type="number"
                               name="ugovor[dana_od_datuma_prometa]"
                               id="ugovor_dana_od_datuma_prometa"
                               class="form-control"
                               list="dana-prometa-predlozi"
                               min="0"
                               max="999"
                               step="1"
                               placeholder="npr. 30"
                               value="{{ $danaVrednost !== null && $danaVrednost !== '' ? $danaVrednost : '' }}">
                        <datalist id="dana-prometa-predlozi">
                            @foreach($danaPredlozi as $dana)
                                <option value="{{ $dana }}">{{ $dana }} dana</option>
                            @endforeach
                        </datalist>
                        <div class="form-text">Broj dana za datum prometa do valute plaćanja — predlog ili ručni unos.</div>
                    </div>
                    <div class="mb-2">
                        <label>Početak</label>
                        <input type="date"
                            name="ugovor[pocetak]"
                            value="{{ $ugovor?->pocetak?->format('Y-m-d') ?? '' }}"
                            class="form-control">
                    </div>

                    <div class="mb-2">
                        <label>Kraj</label>
                        <input type="date"
                            name="ugovor[kraj]"
                            value="{{ $ugovor?->kraj?->format('Y-m-d') ?? '' }}"
                            class="form-control">
                    </div>

                    <!-- <div class="mb-2">
                        <label>Valuta plaćanja</label>
                        <input type="text"
                            name="ugovor[valuta_placanja]"
                            value="{{ $ugovor?->valuta_placanja ?? '' }}"
                            class="form-control"
                            placeholder="npr. Avansno, 30 dana, itd.">
                    </div> -->



                    <div class="mb-2">
                        <label>Ugovor (PDF)</label>

                        @if(!empty($ugovor->ugovor_dokument_google_file_id))
                        <div class="mb-1">
                            <a href="https://drive.google.com/file/d/{{ $ugovor?->ugovor_dokument_google_file_id }}/view"
                                target="_blank"
                                class="fw-semibold text-decoration-none">
                                📄 Pogledaj postojeći ugovor
                            </a>
                        </div>
                        @endif

                        <input type="file"
                            name="ugovor[dokument]"
                            class="form-control"
                            accept=".pdf">
                    </div>

                    <hr>
                    <h6>Bezbednost i garancije</h6>

                    <div class="mb-2">
                        <label class="form-label"><small>Sporazum o BZnR</small></label>
                        @php $hasBznr = (bool) ($ugovor->bznr ?? false); @endphp
                        <div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="ugovor[bznr]" id="bznr_yes"
                                       value="1" {{ $hasBznr ? 'checked' : '' }}>
                                <label class="form-check-label" for="bznr_yes">Da</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="ugovor[bznr]" id="bznr_no"
                                       value="0" {{ !$hasBznr ? 'checked' : '' }}>
                                <label class="form-check-label" for="bznr_no">Ne</label>
                            </div>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label"><small>Uputstvo za upravljanje (otpad)</small></label>
                        @php $hasOtpad = (bool) ($ugovor->otpad ?? false); @endphp
                        <div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="ugovor[otpad]" id="otpad_yes"
                                       value="1" {{ $hasOtpad ? 'checked' : '' }}>
                                <label class="form-check-label" for="otpad_yes">Da</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="ugovor[otpad]" id="otpad_no"
                                       value="0" {{ !$hasOtpad ? 'checked' : '' }}>
                                <label class="form-check-label" for="otpad_no">Ne</label>
                            </div>
                        </div>
                    </div>

                    @php
                        $garInstrument = old('ugovor.garancija_instrument', $ugovor?->aktivniInstrumentGarancije() ?? '');
                        $garTip = old('ugovor.garancija_tip', $ugovor?->aktivnaGarancijaTip() ?? '');
                        $garProc = old('ugovor.garancija_procenat', $ugovor?->garancijaProcenat() ?: '');
                    @endphp

                    <div class="mb-2">
                        <label class="form-label"><small>Instrument garancije</small></label>
                        <div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="ugovor[garancija_instrument]"
                                       id="garancija_bank" value="bankarska_garancija" {{ $garInstrument === 'bankarska_garancija' ? 'checked' : '' }}>
                                <label class="form-check-label" for="garancija_bank">Bankarska garancija</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="ugovor[garancija_instrument]"
                                       id="garancija_menica" value="menica" {{ $garInstrument === 'menica' ? 'checked' : '' }}>
                                <label class="form-check-label" for="garancija_menica">Menična</label>
                            </div>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label"><small>Koja garancija</small></label>
                        <select name="ugovor[garancija_tip]" id="garancija_tip" class="form-select">
                            <option value="">— bez garancije —</option>
                            <option value="garancija_avans" {{ $garTip === 'garancija_avans' ? 'selected' : '' }}>Avans</option>
                            <option value="garancija_dobro_izvrsenje_posla" {{ $garTip === 'garancija_dobro_izvrsenje_posla' ? 'selected' : '' }}>Dobro izvršenje posla</option>
                            <option value="garancija_garantni_rok" {{ $garTip === 'garancija_garantni_rok' ? 'selected' : '' }}>Garantni rok</option>
                            <option value="garancija_depozit" {{ $garTip === 'garancija_depozit' ? 'selected' : '' }}>Depozit</option>
                        </select>
                    </div>

                    <div class="mb-2">
                        <label class="form-label"><small>Procenat garancije</small></label>
                        <input type="number"
                               name="ugovor[garancija_procenat]"
                               id="garancija_procenat"
                               class="form-control"
                               min="0"
                               max="100"
                               step="0.01"
                               placeholder="npr. 10"
                               value="{{ $garProc !== null && $garProc !== '' ? $garProc : '' }}">
                        <div class="form-text">Unesite procenat za izabranu garanciju.</div>
                    </div>
                </div>
            </div>

            {{-- GRUPE RADOVA --}}
            <div class="col-md-6">
                <h5>Grupe radova</h5>

                <div id="grupe-radova-list">
                    @foreach($ugovor?->grupeRadova ?? [] as $index => $grupa)
                    <div class="card p-3 mb-3 border grupa-radova-card">
                        <h6>Grupa #{{ $loop->iteration }}</h6>

                        <div class="mb-2">
                            <label>Grupa radova</label>
                            <select name="grupe_radova[{{ $index }}][grupa_radova_id]"
                                class="form-select select2">
                                <option value="">-- izaberi --</option>
                                @foreach($grupe as $g)
                                <option value="{{ $g->id }}"
                                    @selected($g->id == $grupa->id)>
                                    {{ $g->naziv }}
                                </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-2">
                            <label>Vrsta radova (multi-select)</label>
                            <select name="grupe_radova[{{ $index }}][vrste_radova][]"
                                class="form-select select2" multiple>
                                @foreach($vrsta as $v)
                                <option value="{{ $v->id }}"
                                    data-grupa="{{ $v->grupa_radova_id ?? '' }}"
                                    @selected($v->id == $grupa->pivot->vrsta_radova_id)>
                                    {{ $v->naziv }}
                                </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-2">
                            <label>Napomena</label>
                            <textarea name="grupe_radova[{{ $index }}][napomena]"
                                class="form-control">{{ $grupa->pivot->napomena }}</textarea>
                        </div>

                        <button type="button"
                            class="btn btn-sm btn-danger remove-grupa">
                            Obriši
                        </button>
                    </div>
                    @endforeach
                </div>

                <button type="button"
                    id="add-grupa"
                    class="btn btn-sm btn-secondary mt-2">
                    Dodaj grupu
                </button>
            </div>
        </div>

        {{-- ZAVRŠNA REKAPITULACIJA (iz ugovora / PDF) --}}
        @php
            $rekapRows = old('rekapitulacija')
                ? collect(old('rekapitulacija'))
                : collect($ugovor?->rekapitulacijaStavke ?? []);
            if ($rekapRows->isEmpty()) {
                $rekapRows = collect([['naziv' => '', 'iznos' => '', 'procenat' => '']]);
            }
            $rekapValuta = old('ugovor.valuta', $ugovor?->valutaKod() ?? 'RSD');
        @endphp
        <div class="col-12">
            <div class="card p-3 border border-primary border-opacity-25">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                    <div>
                        <h5 class="mb-1">Završna rekapitulacija</h5>
                        <div class="small text-muted">
                            Tabela kao u PDF ugovoru (discipline / stavke). Prikazuje se na Gantt pregledu projekta (popup + tabela).
                            @if(!empty($ugovor?->ugovor_dokument_google_file_id))
                                <a href="https://drive.google.com/file/d/{{ $ugovor->ugovor_dokument_google_file_id }}/view" target="_blank" rel="noopener">Otvori PDF ugovora</a>
                            @endif
                        </div>
                    </div>
                    <div class="d-flex gap-2 flex-wrap">
                        @if(auth()->check() && auth()->user()->hasAnyRole(['admin', 'superadmin']))
                        <button type="button" class="btn btn-sm btn-success" id="rekapExtractPdf"
                                data-url="{{ route('ugovor-investitor.extract-rekapitulacija', ['projectID' => $projectId, 'ugovorId' => $ugovor->id ?? null]) }}"
                                @if(empty($ugovor?->ugovor_dokument_google_file_id)) title="Sačuvajte ugovor sa PDF-om, ili izaberite PDF u polju „Ugovor (PDF)” pa kliknite ponovo" @endif>
                            <i class="bi bi-file-earmark-pdf"></i> Izvuci iz PDF-a
                        </button>
                        @endif
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="rekapImportGrupe">Uvezi iz grupa radova</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="rekapAddRow">Dodaj red</button>
                    </div>
                </div>
                @if(auth()->check() && auth()->user()->hasAnyRole(['admin', 'superadmin']))
                <div class="small text-muted mb-2" id="rekapExtractStatus">
                    Čita tekst iz PDF ugovora (Drive ili novi upload u polju „Ugovor (PDF)”) i popunjava tabelu. Proverite redove pa sačuvajte.
                </div>
                @endif
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0" id="rekapitulacijaTable">
                        <thead class="table-light">
                            <tr>
                                <th style="width:3rem;">#</th>
                                <th>Naziv (disciplina / stavka)</th>
                                <th style="width:10rem;" class="text-end">Iznos ({{ $rekapValuta }})</th>
                                <th style="width:7rem;" class="text-end">%</th>
                                <th style="width:3rem;"></th>
                            </tr>
                        </thead>
                        <tbody id="rekapitulacijaRows">
                            @foreach($rekapRows as $ri => $row)
                                @php
                                    $rn = is_object($row) ? ($row->naziv ?? '') : ($row['naziv'] ?? '');
                                    $riz = is_object($row) ? ($row->iznos ?? '') : ($row['iznos'] ?? '');
                                    $rp = is_object($row) ? ($row->procenat ?? '') : ($row['procenat'] ?? '');
                                @endphp
                                <tr class="rekap-row">
                                    <td class="text-muted rekap-rb">{{ $ri + 1 }}</td>
                                    <td>
                                        <input type="text" name="rekapitulacija[{{ $ri }}][naziv]" class="form-control form-control-sm" value="{{ $rn }}" placeholder="npr. ARHITEKTONSKI RADOVI">
                                    </td>
                                    <td>
                                        <input type="text" name="rekapitulacija[{{ $ri }}][iznos]" class="form-control form-control-sm text-end" value="{{ $riz !== null && $riz !== '' ? $riz : '' }}" placeholder="0,00">
                                    </td>
                                    <td>
                                        <input type="number" step="0.01" min="0" max="100" name="rekapitulacija[{{ $ri }}][procenat]" class="form-control form-control-sm text-end" value="{{ $rp !== null && $rp !== '' ? $rp : '' }}" placeholder="%">
                                    </td>
                                    <td class="text-center">
                                        <button type="button" class="btn btn-outline-danger btn-sm py-0 px-1 rekap-remove" title="Ukloni">&times;</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </form>
</div>
@push('scripts')
<script>
    let grupaIndex = {{ isset($ugovor) ? $ugovor->grupeRadova->count() : 0 }};

    document.getElementById('add-grupa').addEventListener('click', () => {
        const container = document.getElementById('grupe-radova-list');
        const index = grupaIndex++;

        const card = document.createElement('div');
        card.className = 'card p-3 mb-3 border grupa-radova-card';
        card.innerHTML = `
            <h6>Nova grupa</h6>

            <div class="mb-2">
                <label>Grupa radova</label>
                <select name="grupe_radova[new_${index}][grupa_radova_id]" class="form-select select2">
                    <option value="">-- izaberi --</option>
                    @foreach($grupe as $g)
                        <option value="{{ $g->id }}">{{ $g->naziv }}</option>
                    @endforeach
                </select>
            </div>

            <div class="mb-2">
                <label>Vrsta radova (multi-select)</label>
                <select name="grupe_radova[new_${index}][vrste_radova][]" class="form-select select2" multiple>
                    @foreach($vrsta as $v)
                        <option value="{{ $v->id }}" data-grupa="{{ $v->grupa_radova_id ?? '' }}">{{ $v->naziv }}</option>
                    @endforeach
                </select>
            </div>

            <div class="mb-2">
                <label>Napomena</label>
                <textarea name="grupe_radova[new_${index}][napomena]"
                          class="form-control"></textarea>
            </div>

            <button type="button" class="btn btn-sm btn-danger remove-grupa">
                Obriši
            </button>
        `;

        container.appendChild(card);
        // Initialize select2 for new selects
        card.querySelectorAll('.select2').forEach(el => {
            $(el).select2({
                placeholder: el.multiple ? 'Izaberite vrste radova' : 'Izaberite',
                allowClear: true
            });
        });
        // Add filter for vrste
        const grupaSelect = card.querySelector('select[name*="grupa_radova_id"]');
        const vrsteSelect = card.querySelector('select[name*="vrste_radova"]');
        if (grupaSelect && vrsteSelect) {
            grupaSelect.addEventListener('change', function() {
                const selectedGrupa = this.value;
                const options = vrsteSelect.querySelectorAll('option');
                options.forEach(option => {
                    if (selectedGrupa === '' || option.getAttribute('data-grupa') === selectedGrupa) {
                        option.style.display = '';
                    } else {
                        option.style.display = 'none';
                        option.selected = false;
                    }
                });
                $(vrsteSelect).trigger('change.select2');
            });
        }
        card.querySelector('.remove-grupa').onclick = () => card.remove();
    });

    document.querySelectorAll('.remove-grupa').forEach(btn => {
        btn.onclick = () => btn.closest('.grupa-radova-card').remove();
    });

    // Add filter for existing groups
    document.querySelectorAll('.grupa-radova-card').forEach(card => {
        const grupaSelect = card.querySelector('select[name*="grupa_radova_id"]');
        const vrsteSelect = card.querySelector('select[name*="vrste_radova"]');
        if (grupaSelect && vrsteSelect) {
            grupaSelect.addEventListener('change', function() {
                const selectedGrupa = this.value;
                const options = vrsteSelect.querySelectorAll('option');
                options.forEach(option => {
                    if (selectedGrupa === '' || option.getAttribute('data-grupa') === selectedGrupa) {
                        option.style.display = '';
                    } else {
                        option.style.display = 'none';
                        option.selected = false;
                    }
                });
                $(vrsteSelect).trigger('change.select2');
            });
            // Trigger initial filter if grupa is selected
            if (grupaSelect.value) {
                grupaSelect.dispatchEvent(new Event('change'));
            }
        }
    });

    (function () {
        const tbody = document.getElementById('rekapitulacijaRows');
        if (!tbody) return;
        let rekapIndex = tbody.querySelectorAll('.rekap-row').length;

        function renumber() {
            tbody.querySelectorAll('.rekap-row').forEach(function (tr, i) {
                const rb = tr.querySelector('.rekap-rb');
                if (rb) rb.textContent = String(i + 1);
                tr.querySelectorAll('input[name^="rekapitulacija["]').forEach(function (inp) {
                    inp.name = inp.name.replace(/rekapitulacija\[\d+]/, 'rekapitulacija[' + i + ']');
                });
            });
        }

        function formatRekapIznos(v) {
            if (v == null || v === '') return '';
            const n = Number(v);
            if (!Number.isFinite(n)) return String(v);
            return n.toLocaleString('sr-RS', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function addRow(naziv, iznos, procenat) {
            const i = rekapIndex++;
            const tr = document.createElement('tr');
            tr.className = 'rekap-row';
            tr.innerHTML =
                '<td class="text-muted rekap-rb"></td>' +
                '<td><input type="text" name="rekapitulacija[' + i + '][naziv]" class="form-control form-control-sm" value="' + (naziv || '').replace(/"/g, '&quot;') + '" placeholder="npr. ARHITEKTONSKI RADOVI"></td>' +
                '<td><input type="text" name="rekapitulacija[' + i + '][iznos]" class="form-control form-control-sm text-end" value="' + (iznos || '') + '" placeholder="0,00"></td>' +
                '<td><input type="number" step="0.01" min="0" max="100" name="rekapitulacija[' + i + '][procenat]" class="form-control form-control-sm text-end" value="' + (procenat || '') + '" placeholder="%"></td>' +
                '<td class="text-center"><button type="button" class="btn btn-outline-danger btn-sm py-0 px-1 rekap-remove" title="Ukloni">&times;</button></td>';
            tbody.appendChild(tr);
            renumber();
        }

        document.getElementById('rekapAddRow')?.addEventListener('click', function () {
            addRow('', '', '');
        });

        tbody.addEventListener('click', function (e) {
            if (!e.target.classList.contains('rekap-remove')) return;
            const rows = tbody.querySelectorAll('.rekap-row');
            if (rows.length <= 1) {
                const tr = rows[0];
                tr.querySelectorAll('input').forEach(function (inp) { inp.value = ''; });
                return;
            }
            e.target.closest('.rekap-row')?.remove();
            renumber();
        });

        document.getElementById('rekapImportGrupe')?.addEventListener('click', function () {
            const names = [];
            document.querySelectorAll('#grupe-radova-list select[name*="[grupa_radova_id]"]').forEach(function (sel) {
                const opt = sel.options[sel.selectedIndex];
                const name = (opt && opt.value) ? (opt.textContent || '').trim() : '';
                if (name && name !== '-- izaberi --' && !names.includes(name)) {
                    names.push(name);
                }
            });
            if (!names.length) {
                alert('Nema izabranih grupa radova za uvoz.');
                return;
            }
            tbody.innerHTML = '';
            rekapIndex = 0;
            names.forEach(function (n) { addRow(n, '', ''); });
        });

        document.getElementById('rekapExtractPdf')?.addEventListener('click', async function () {
            const btn = this;
            const url = btn.getAttribute('data-url');
            const statusEl = document.getElementById('rekapExtractStatus');
            const csrf = document.querySelector('input[name="_token"]')?.value
                || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
                || '';
            if (!url) return;

            const fd = new FormData();
            const pdfInput = document.querySelector('input[name="ugovor[dokument]"]');
            if (pdfInput && pdfInput.files && pdfInput.files[0]) {
                fd.append('dokument', pdfInput.files[0]);
            }

            btn.disabled = true;
            if (statusEl) statusEl.textContent = 'Čitam PDF i izvlačim rekapitulaciju…';

            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrf,
                        'Accept': 'application/json',
                    },
                    body: fd,
                    credentials: 'same-origin',
                });
                const data = await res.json();
                if (!res.ok || !data.ok) {
                    const src = data.error_source || '';
                    let msg = data.message || ('Greška HTTP ' + res.status);
                    if (src === 'paddleocr' && msg && !msg.startsWith('PaddleOCR:')) {
                        msg = 'PaddleOCR greška: ' + msg;
                    }
                    throw new Error(msg);
                }
                const stavke = Array.isArray(data.stavke) ? data.stavke : [];
                if (!stavke.length) {
                    throw new Error('Nema pronađenih stavki.');
                }
                tbody.innerHTML = '';
                rekapIndex = 0;
                stavke.forEach(function (s) {
                    addRow(
                        s.naziv || '',
                        formatRekapIznos(s.iznos),
                        s.procenat != null && s.procenat !== '' ? String(s.procenat) : ''
                    );
                });
                if (statusEl) {
                    statusEl.textContent = data.message || ('Učitano ' + stavke.length + ' stavki. Proverite i sačuvajte ugovor.');
                    statusEl.classList.remove('text-danger');
                    statusEl.classList.add('text-success');
                }
            } catch (e) {
                if (statusEl) {
                    statusEl.textContent = (e && e.message) ? e.message : 'Izvlačenje nije uspelo.';
                    statusEl.classList.remove('text-success');
                    statusEl.classList.add('text-danger');
                } else {
                    alert((e && e.message) ? e.message : 'Izvlačenje nije uspelo.');
                }
            } finally {
                btn.disabled = false;
            }
        });
    })();
</script>
@endpush

<script>
    $(document).ready(function() {
        $('.select2').select2({
            placeholder: function() {
                return $(this).is('[multiple]') ? 'Izaberite vrste radova' : 'Izaberite';
            },
            allowClear: true
        });
    });
</script>

@endsection