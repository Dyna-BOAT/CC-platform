@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">

    <h3 class="mb-4">
        Lista i unos ulaznih faktura – projekat {{ $project->name }}
    </h3>

    {{-- FLASH poruke --}}
    @if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    {{-- ================== FILTERI ================== --}}
    <form method="GET" class="card card-body mb-4">
        <h6 class="mb-3">Filter faktura</h6>
        <div class="row g-2">
            <div class="col-md-2">
                <select name="grupa" id="filterGrupa" class="form-control">
                    <option value="">Grupa radova</option>
                    @foreach($grupe as $g)
                    <option value="{{ $g->id }}" @selected(request('grupa')==$g->id)>
                        {{ $g->sifra }} - {{ $g->naziv }}
                    </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="vrsta" id="filterVrsta" class="form-control">
                    <option value="">Vrsta radova</option>
                    @foreach($vrste as $v)
                    <option value="{{ $v->id }}" data-grupa="{{ $v->grupa_radova_id }}" @selected(request('vrsta')==$v->id)>
                        {{ $v->sifra }} - {{ $v->naziv }}
                    </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="pozicija" id="filterPozicija" class="form-control">
                    <option value="">Pozicija</option>
                    @foreach($pozicije as $p)
                    <option value="{{ $p->id }}" data-vrsta="{{ $p->vrsta_radova_id }}" @selected(request('pozicija')==$p->id)>
                        {{ $p->sifra }} - {{ $p->naziv }}
                    </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 position-relative">
                <label class="form-label mb-1"><small>Kooperant</small></label>
                <input id="kooperantSearch" type="text" class="form-control" placeholder="Pretraga kooperanta" autocomplete="off"
                       value="{{ $filterKooperantNaziv ?? '' }}">
                <input id="filterKooperantId" type="hidden" name="kooperant_id" value="{{ $filterKooperantId ?? '' }}">
                <div id="kooperantSuggestions" class="list-group position-absolute" style="z-index:99; width:100%; max-height:240px; overflow:auto; display:none"></div>
            </div>
            <div class="col-md-4">
                <label class="form-label mb-1"><small>Ugovor / aneks</small></label>
                <select name="ugovor_ref" id="filterUgovorRef" class="form-control" disabled>
                    <option value="">— Prvo izaberite kooperanta —</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label mb-1"><small>Datum</small></label>
                <input type="date" name="datum" value="{{ request('datum') }}" class="form-control">
            </div>
            <div class="col-md-3 d-flex gap-2 align-items-end">
                <button class="btn btn-primary btn-sm w-100">Filtriraj</button>
                <a href="{{ route('lista-faktura-ulazna', $project) }}" class="btn btn-outline-secondary btn-sm w-100">Očisti filtere</a>
            </div>
        </div>
    </form>

    @include('situacija.ulazna.partials.evidentirani-racuni')

    {{-- ================== UNOS SITUACIJE ================== --}}
    <div class="card card-body mb-5">
        <h5 class="mb-3">Nova ulazna faktura</h5>
        <form method="POST" action="{{ route('faktura-ulazna.store', $project) }}" enctype="multipart/form-data">
            @csrf
            <div class="row g-3">

                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Oznaka projekta</small></label>
                    <input type="text" name="oznaka_projekta" class="form-control" value="{{ $project->zavodni_broj }}" readonly>
                </div>
                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Tip</small></label>
                    <select name="tip" class="form-control">
                        <option value="">(nije definisano)</option>
                        <option value="avans">Avans</option>
                        <option value="privremena">Privremena</option>
                        <option value="konacna">Konačna</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Naziv</small></label>
                    <input type="text" name="naziv" class="form-control" placeholder="Naziv" required>
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Broj</small></label>
                    <div class="input-group input-group-sm">
                        <input type="text" name="bar" id="fakturaBroj" class="form-control" placeholder="Broj računa" autocomplete="off" title="Tačan broj kao u PSIT-u">
                        <button type="button" id="btnPsitLookup" class="btn btn-outline-primary" title="Učitaj iz PSIT (broj + godina + kooperant)">PSIT</button>
                    </div>
                    <select id="psitInvoiceSelect" class="form-select form-select-sm mt-1" style="display:none;">
                        <option value="">— Izaberite postojeću fakturu —</option>
                    </select>
                    <div id="psitLookupStatus" class="form-text">Izaberite kooperanta. Bez broja: PSIT prikaže listu. Sa brojem: pretraga tačnog unosa.</div>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Datum izdavanja</small></label>
                    <input type="date" name="datum_izdavanja" class="form-control" title="Datum izdavanja">
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Valuta plaćanja</small></label>
                    <input type="date" name="datum" class="form-control" title="Valuta plaćanja">
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Datum  prometa usluge</small></label>
                    <input type="date" name="datum_naplate" class="form-control" title="Datum naplate">
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Valuta plaćanja</small></label>
                    <select name="valuta" class="form-control">
                        <option value="RSD">RSD</option>
                        <option value="EUR">EUR</option>
                        <option value="USD">USD</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>% izvedenih radova</small></label>
                    <input id="procenatIzvedenih" type="number" step="0.01" name="procenat_izvedenih_radova" class="form-control" 
                    value=""
                    placeholder="0.00" title="Procenat izvedenih radova" min="0" max="100" readonly>
                </div>

                {{-- Kooperant (pretraga po nazivu, popunjava polje za Novu fakturu) --}}
                <div class="col-md-4 position-relative">
                    <label class="form-label mb-1"><small>Kooperant</small></label>
                    <input id="kooperantName" type="text" class="form-control" placeholder="Pretraga kooperanta po nazivu..." autocomplete="off">
                    <input id="kooperantIdForm" type="hidden" name="kooperant_id">
                    <div id="kooperantFormSuggestions" class="list-group position-absolute" style="z-index:99; width:100%; max-height:240px; overflow:auto; display:none;"></div>
                </div>

                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Ugovor / aneks</small></label>
                    <select name="ugovor_ref" id="formUgovorRef" class="form-control" disabled>
                        <option value="">— Prvo izaberite kooperanta —</option>
                    </select>
                    <div class="form-text">Ugovor i aneksi (dokumenti) za tog kooperanta na projektu.</div>
                </div>

                {{-- Dinamički dropdown za Grupa/Vrsta/Pozicija --}}
                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Grupa radova</small></label>
                    <select name="grupa_radova_id" id="grupaRadovaSelect" class="form-control">
                        <option value="">Grupa radova</option>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Vrsta radova</small></label>
                    <select name="vrsta_radova_id" id="vrstaRadovaSelect" class="form-control">
                        <option value="">Vrsta radova</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Pozicija radova</small></label>
                    <select name="pozicija_radova_id" id="pozicijaRadovaSelect" class="form-control">
                        <option value="">Pozicija radova</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Napomena/Opis</small></label>
                    <textarea name="opis" rows="2" class="form-control" placeholder="Napomena"></textarea>
                </div>

                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Datoteka</small></label>
                    <input type="file" name="file" class="form-control">
                </div>

                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Ukupna vrednost izvedenih radova (RSD)</small></label>
                    <input id="ukupnoPoFakturi" type="number" step="0.01" name="vrednost" class="form-control" placeholder="0.00" min="0">
                </div>

                <div class="col-md-12 text-end">
                    <button class="btn btn-success">Sačuvaj</button>
                </div>
            </div>
        </form>
    </div>

    @if(!empty($filterUgovorRef))
        @include('situacija.ulazna.partials.pregled-isplata', ['pregledIsplata' => $pregledIsplata ?? ['rows' => [], 'bez_ugovora' => []]])
    @elseif(!empty($filterKooperantId))
        <div class="alert alert-info mb-4">
            Izaberite <strong>ugovor ili aneks</strong> u filteru da vidite pregled isplata (avans, privremene, konačna) i listu faktura samo za taj ugovor.
        </div>
    @else
        @include('situacija.ulazna.partials.pregled-isplata', ['pregledIsplata' => $pregledIsplata ?? ['rows' => [], 'bez_ugovora' => []]])
    @endif

    {{-- ================== LISTA SITUACIJA ================== --}}
    <h5 class="mb-3">Lista faktura</h5>
    <table class="table table-sm table-bordered">
        <thead class="table-light">
            <tr>
                <th>Datum</th>
                <th>Tip</th>
                <th>Naziv</th>
                <th>Kooperant</th>
                <th>Ugovor</th>
                <th>% Radova</th>
                <th>Datum naplate</th>
                <th>Valuta</th>
                <th>Vrednost</th>
                <th>Kategorija</th>
                <th>Dokument</th>
            </tr>
        </thead>
        <tbody>
            @forelse($situacije as $s)
            <tr>
                <td>{{ ($s->datum_izdavanja ?? $s->datum)?->format('d.m.Y') ?? 'N/A' }}</td>
                <td>
                    @php
                        $tipLabels = ['avans' => 'Avans', 'privremena' => 'Privremena', 'konacna' => 'Konačna'];
                        $tipKey = strtolower(trim((string) ($s->tip ?? '')));
                    @endphp
                    @if($tipKey && isset($tipLabels[$tipKey]))
                        <span class="badge bg-light text-dark border">{{ $tipLabels[$tipKey] }}</span>
                    @elseif($tipKey)
                        <span class="badge bg-secondary">{{ $s->tip }}</span>
                    @else
                        <span class="text-muted">—</span>
                    @endif
                </td>
                <td>{{ $s->naziv }}</td>
                <td>{{ $s->kooperant?->naziv ?? 'N/A' }}</td>
                <td>
                    @if($s->ugovor_podizvodjac_id)
                        <a href="{{ route('plan.podugovaranja.index', $project->id) }}#edit-ugovor-{{ $s->ugovor_podizvodjac_id }}" class="text-decoration-none">
                            #{{ $s->ugovor_podizvodjac_id }}
                        </a>
                        @if($s->anexUgovorPodizvodjac)
                            <br><small class="text-muted">Aneks #{{ $s->anexUgovorPodizvodjac->id }}</small>
                        @endif
                    @else
                        <span class="text-warning small">nije vezano</span>
                    @endif
                </td>
                <td>{{ $s->procenat_izvedenih_radova ? $s->procenat_izvedenih_radova . '%' : 'N/A' }}</td>
                <td>{{ $s->datum_naplate?->format('d.m.Y') ?? 'N/A' }}</td>
                <td>{{ $s->valuta ?: 'RSD' }}</td>
                <td>
                    @if($s->vrednost !== null)
                        {{ number_format((float)$s->vrednost, 2, ',', '.') }}
                    @else
                        N/A
                    @endif
                </td>
                <td>
                    {{ $s->grupaRadova?->naziv ?? '' }}
                    / {{ $s->vrstaRadova?->naziv ?? '' }}
                    / {{ $s->pozicijaRadova?->opis ?? '' }}
                </td>
                <td>
                    @if($s->file_path)
                    <a href="{{ asset('storage/'.$s->file_path) }}" target="_blank">Dokument</a>
                    @endif
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="12" class="text-center text-muted">Nema situacija</td>
            </tr>
            @endforelse
        </tbody>
    </table>

</div>
 @push('scripts')

 <script>
window.__ulaznaUgovorOpcije = @json($ugovorOpcije ?? ['by_partner' => [], 'situacije_by_ref' => []]);
window.__ulaznaFilterUgovorRef = @json($filterUgovorRef ?? null);

document.addEventListener('DOMContentLoaded', function() {
    const kooperantSearch = document.getElementById('kooperantSearch');
    const kooperantFilterIdInput = document.getElementById('filterKooperantId');
    const kooperantNameInput = document.getElementById('kooperantName');
    const kooperantIdFormInput = document.getElementById('kooperantIdForm');
    const filterUgovorRefSelect = document.getElementById('filterUgovorRef');
    const formUgovorRefSelect = document.getElementById('formUgovorRef');
    const kooperantIdLegacy = document.getElementById('kooperantId');
    const suggestionsBox = document.getElementById('kooperantSuggestions');
    const grupaSelect = document.getElementById('grupaRadovaSelect');
    const vrstaSelect = document.getElementById('vrstaRadovaSelect');
    const pozicijaSelect = document.getElementById('pozicijaRadovaSelect');

    const psitLookupUrl = @json(route('faktura-ulazna.psit-lookup', $project));
    const psitListUrl = @json(route('faktura-ulazna.psit-list', $project));
    const fakturaBrojInput = document.getElementById('fakturaBroj');
    const btnPsitLookup = document.getElementById('btnPsitLookup');
    const psitLookupStatus = document.getElementById('psitLookupStatus');
    const psitInvoiceSelect = document.getElementById('psitInvoiceSelect');

    function fillUgovorSelect(selectEl, partnerId, selectedRef) {
        if (!selectEl) return;
        const byPartner = window.__ulaznaUgovorOpcije?.by_partner || {};
        const opts = byPartner[String(partnerId)] || [];
        selectEl.innerHTML = '';
        const empty = document.createElement('option');
        empty.value = '';
        empty.textContent = partnerId
            ? (opts.length ? '— Izaberite ugovor ili aneks —' : '— Nema ugovora za kooperanta —')
            : '— Prvo izaberite kooperanta —';
        selectEl.appendChild(empty);
        opts.forEach(function (o) {
            const opt = document.createElement('option');
            opt.value = o.ref;
            opt.textContent = o.label;
            selectEl.appendChild(opt);
        });
        selectEl.disabled = !partnerId || opts.length === 0;
        if (selectedRef) {
            selectEl.value = selectedRef;
        }
    }

    function populateUgovorSelects(partnerId, selectedRef) {
        const ref = selectedRef || window.__ulaznaFilterUgovorRef || '';
        fillUgovorSelect(filterUgovorRefSelect, partnerId, ref);
        fillUgovorSelect(formUgovorRefSelect, partnerId, ref);
        renderEvidentiraniRacuni(ref || filterUgovorRefSelect?.value || formUgovorRefSelect?.value || '');
    }

    function renderEvidentiraniRacuni(ref) {
        const card = document.getElementById('evidentiraniRacuniCard');
        const subtitle = document.getElementById('evidentiraniRacuniSubtitle');
        const emptyBox = document.getElementById('evidentiraniRacuniEmpty');
        const tableWrap = document.getElementById('evidentiraniRacuniTableWrap');
        const tbody = document.getElementById('evidentiraniRacuniTbody');
        if (!card || !tbody) return;

        if (!ref) {
            card.style.display = 'none';
            return;
        }

        const byRef = window.__ulaznaUgovorOpcije?.situacije_by_ref || {};
        const items = byRef[ref] || [];
        const partnerId = kooperantFilterIdInput?.value || kooperantIdFormInput?.value || '';
        const opts = (window.__ulaznaUgovorOpcije?.by_partner || {})[String(partnerId)] || [];
        const label = (opts.find(function (o) { return o.ref === ref; }) || {}).label || ref;

        card.style.display = 'block';
        if (subtitle) subtitle.textContent = label;

        tbody.innerHTML = '';
        if (!items.length) {
            emptyBox.style.display = 'block';
            tableWrap.style.display = 'none';
            return;
        }
        emptyBox.style.display = 'none';
        tableWrap.style.display = 'block';
        items.forEach(function (it, idx) {
            const tr = document.createElement('tr');
            tr.innerHTML =
                '<td>' + (idx + 1) + '</td>' +
                '<td>' + (it.tip_label || '—') + '</td>' +
                '<td>' + (it.bar || '—') + '</td>' +
                '<td>' + (it.naziv || '—') + '</td>' +
                '<td>' + (it.datum || '—') + '</td>' +
                '<td class="text-end">' + Number(it.vrednost || 0).toLocaleString('sr-RS', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ' + (it.valuta || 'RSD') + '</td>';
            tbody.appendChild(tr);
        });
    }

    filterUgovorRefSelect?.addEventListener('change', function () {
        const ref = filterUgovorRefSelect.value || '';
        if (formUgovorRefSelect) formUgovorRefSelect.value = ref;
        renderEvidentiraniRacuni(ref);
        if (ref && kooperantFilterIdInput?.value) {
            filterUgovorRefSelect.closest('form')?.submit();
        }
    });

    formUgovorRefSelect?.addEventListener('change', function () {
        renderEvidentiraniRacuni(formUgovorRefSelect.value || '');
    });

    const initPartnerId = (kooperantFilterIdInput?.value || kooperantIdFormInput?.value || '').trim();
    if (initPartnerId) {
        populateUgovorSelects(initPartnerId, window.__ulaznaFilterUgovorRef || '');
    }

    function hidePsitInvoiceSelect() {
        if (!psitInvoiceSelect) return;
        psitInvoiceSelect.style.display = 'none';
        psitInvoiceSelect.innerHTML = '<option value="">— Izaberite postojeću fakturu —</option>';
    }

    function showPsitInvoiceSelect(items) {
        if (!psitInvoiceSelect) return;
        psitInvoiceSelect.innerHTML = '<option value="">— Izaberite postojeću fakturu —</option>';
        (items || []).forEach(function(it) {
            const opt = document.createElement('option');
            opt.value = it.bar || '';
            opt.textContent = it.label || it.bar || '';
            psitInvoiceSelect.appendChild(opt);
        });
        psitInvoiceSelect.style.display = items && items.length ? 'block' : 'none';
    }

    async function fetchPsitInvoiceList() {
        const kooperantId = (kooperantIdFormInput?.value || '').trim();
        if (!kooperantId) {
            setPsitStatus('Prvo izaberite kooperanta.', true);
            hidePsitInvoiceSelect();
            return;
        }
        setPsitStatus('Učitavam listu faktura…', false);
        if (btnPsitLookup) btnPsitLookup.disabled = true;
        try {
            const qs = new URLSearchParams({
                kooperant_id: kooperantId,
                godina: String(new Date().getFullYear()),
            });
            const res = await fetch(`${psitListUrl}?${qs.toString()}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const payload = await res.json().catch(() => ({}));
            if (!res.ok || !payload.ok) {
                setPsitStatus(payload.message || 'Lista faktura nije dostupna.', true);
                hidePsitInvoiceSelect();
                return;
            }
            const items = payload.items || [];
            if (!items.length) {
                setPsitStatus(payload.message || 'Nema postojećih faktura za ovog kooperanta.', true);
                hidePsitInvoiceSelect();
                return;
            }
            showPsitInvoiceSelect(items);
            setPsitStatus('Izaberite fakturu iz liste ili unesite broj ručno.', false);
        } catch (e) {
            console.error(e);
            setPsitStatus('Greška pri učitavanju liste faktura.', true);
            hidePsitInvoiceSelect();
        } finally {
            if (btnPsitLookup) btnPsitLookup.disabled = false;
        }
    }

    psitInvoiceSelect?.addEventListener('change', function() {
        const val = (psitInvoiceSelect.value || '').trim();
        if (!val) return;
        if (fakturaBrojInput) fakturaBrojInput.value = val;
        hidePsitInvoiceSelect();
        loadFromPsit();
    });

    fakturaBrojInput?.addEventListener('input', function() {
        if ((fakturaBrojInput.value || '').trim() !== '') {
            hidePsitInvoiceSelect();
        }
    });

    function setPsitStatus(msg, isError) {
        if (!psitLookupStatus) return;
        psitLookupStatus.textContent = msg || '';
        psitLookupStatus.className = 'form-text ' + (isError ? 'text-danger' : 'text-success');
    }

    function fillField(selector, value) {
        const el = document.querySelector(selector);
        if (!el || value === undefined || value === null || value === '') return;
        el.value = value;
        el.dispatchEvent(new Event('change', { bubbles: true }));
    }

    async function loadFromPsit() {
        const broj = (fakturaBrojInput?.value || '').trim();
        const kooperantId = (kooperantIdFormInput?.value || '').trim();
        if (!kooperantId) {
            setPsitStatus('Prvo izaberite kooperanta, pa PSIT.', true);
            return;
        }
        if (!broj) {
            await fetchPsitInvoiceList();
            return;
        }
        hidePsitInvoiceSelect();
        setPsitStatus('Pretraga u PSIT…', false);
        if (btnPsitLookup) btnPsitLookup.disabled = true;
        const brojUnet = broj;
        try {
            const qs = new URLSearchParams({ bar: broj, kooperant_id: kooperantId });
            const res = await fetch(`${psitLookupUrl}?${qs.toString()}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const payload = await res.json().catch(() => ({}));
            if (!res.ok || !payload.ok) {
                setPsitStatus(payload.message || 'Faktura nije pronađena u PSIT.', true);
                return;
            }
            const d = payload.data || {};
            if (fakturaBrojInput) {
                fakturaBrojInput.value = brojUnet || d.bar || '';
            }
            fillField('input[name="naziv"]', d.naziv);
            fillField('select[name="tip"]', d.tip);
            fillField('input[name="datum_izdavanja"]', d.datum_izdavanja);
            fillField('input[name="datum"]', d.datum);
            fillField('input[name="datum_naplate"]', d.datum_naplate);
            fillField('select[name="valuta"]', d.valuta);
            fillField('#ukupnoPoFakturi', d.vrednost);
            fillField('textarea[name="opis"]', d.opis);
            if (d.kooperant_id && kooperantNameInput && kooperantIdFormInput) {
                kooperantNameInput.value = d.kooperant_naziv || '';
                kooperantIdFormInput.value = d.kooperant_id;
                if (kooperantSearch) kooperantSearch.value = d.kooperant_naziv || '';
                if (kooperantFilterIdInput) kooperantFilterIdInput.value = d.kooperant_id;
                populateUgovorSelects(d.kooperant_id, '');
                fetchCategories(d.kooperant_id);
            } else if (d.kooperant_naziv && kooperantNameInput) {
                kooperantNameInput.value = d.kooperant_naziv;
                setPsitStatus('Podaci učitani. Kooperant nije u šifrarniku — izaberite ručno.', false);
                document.getElementById('ukupnoPoFakturi')?.dispatchEvent(new Event('input', { bubbles: true }));
                return;
            }
            document.getElementById('ukupnoPoFakturi')?.dispatchEvent(new Event('input', { bubbles: true }));
            setPsitStatus('Podaci učitani iz PSIT.', false);
        } catch (e) {
            console.error(e);
            setPsitStatus('Greška pri povezivanju sa PSIT.', true);
        } finally {
            if (btnPsitLookup) btnPsitLookup.disabled = false;
        }
    }

    btnPsitLookup?.addEventListener('click', loadFromPsit);
    fakturaBrojInput?.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            loadFromPsit();
        }
    });

    // Recalculate percentage from ukupnoPoFakturi and selected pozicija dataset.ugovorena
    function recalcProcenat() {
        const ukInput = document.getElementById('ukupnoPoFakturi');
        const procInput = document.getElementById('procenatIzvedenih');
        const pozSel = document.getElementById('pozicijaRadovaSelect');
        if (!ukInput || !procInput || !pozSel) return;

        const uk = parseFloat(ukInput.value) || 0;
        const contractStr = pozSel.selectedOptions[0]?.dataset?.ugovorena;
        const contract = contractStr ? parseFloat(contractStr) : 0;

        if (contract > 0 && uk > 0) {
            const pct = (uk / contract) * 100;
            procInput.value = pct.toFixed(2);
        } else {
            procInput.value = '';
        }
    }

    // Fetch categories for a kooperant and populate selects
    function fetchCategories(kooperantId) {
        // Clear previous options
        [grupaSelect, vrstaSelect, pozicijaSelect].forEach(sel => {
            sel.innerHTML = `<option value="">-- Izaberi --</option>`;
        });

        if (!kooperantId) return;

        fetch(`/situacija-ulazna/{{ $project->id }}/${kooperantId}/kategorije/`)
            .then(res => res.json())
            .then(data => {
                data.grupe.forEach(g => {
                    const opt = document.createElement('option');
                    opt.value = g.id;
                    opt.textContent = g.naziv;
                    grupaSelect.appendChild(opt);
                });
                data.vrste.forEach(v => {
                    const opt = document.createElement('option');
                    opt.value = v.id;
                    opt.textContent = v.naziv;
                    opt.dataset.grupa = v.grupa_radova_id; // za chaining
                    vrstaSelect.appendChild(opt);
                });
                data.pozicije.forEach(p => {
                    const opt = document.createElement('option');
                    opt.value = p.id;
                    opt.textContent = p.naziv;
                    opt.dataset.vrsta = p.vrsta_radova_id; // za chaining
                    if (p.ugovorena_vrednost !== undefined) opt.dataset.ugovorena = p.ugovorena_vrednost;
                    else if (p.ugovorena !== undefined) opt.dataset.ugovorena = p.ugovorena;
                    else if (p.vrednost_ugovora !== undefined) opt.dataset.ugovorena = p.vrednost_ugovora;
                    pozicijaSelect.appendChild(opt);
                });

                // Activate chaining and percent calculation
                chainSelect('grupaRadovaSelect','vrstaRadovaSelect','grupa');
                chainSelect('vrstaRadovaSelect','pozicijaRadovaSelect','vrsta');

                document.getElementById('ukupnoPoFakturi')?.removeEventListener('input', recalcProcenat);
                document.getElementById('ukupnoPoFakturi')?.addEventListener('input', recalcProcenat);
                document.getElementById('pozicijaRadovaSelect')?.removeEventListener('change', recalcProcenat);
                document.getElementById('pozicijaRadovaSelect')?.addEventListener('change', recalcProcenat);
                recalcProcenat();
            }).catch(err => console.error(err));
    }

    // Debounced search for kooperanti (filter)
    let kooperantTimer = null;
    kooperantSearch.addEventListener('input', function() {
        const q = this.value.trim();
        if (kooperantFilterIdInput) kooperantFilterIdInput.value = '';
        if (kooperantTimer) clearTimeout(kooperantTimer);
        if (!q) {
            suggestionsBox.style.display = 'none';
            suggestionsBox.innerHTML = '';
            return;
        }
        kooperantTimer = setTimeout(() => {
            fetch(`/partners/search?q=${encodeURIComponent(q)}`)
                .then(r => r.json())
                .then(list => {
                    suggestionsBox.innerHTML = '';
                    if (!Array.isArray(list) || list.length === 0) {
                        suggestionsBox.style.display = 'none';
                        return;
                    }
                    list.forEach(item => {
                        const el = document.createElement('button');
                        el.type = 'button';
                        el.className = 'list-group-item list-group-item-action';
                        el.textContent = item.naziv || item.name || item.title || '';
                        el.dataset.id = item.id;
                        el.addEventListener('click', () => {
                            const name = el.textContent;
                            const id = el.dataset.id;
                            // set filter inputs
                            kooperantSearch.value = name;
                            if (kooperantFilterIdInput) kooperantFilterIdInput.value = id;
                            // set Nova ulazna faktura form inputs (visible name + hidden id)
                            if (kooperantNameInput) kooperantNameInput.value = name;
                            if (kooperantIdFormInput) kooperantIdFormInput.value = id;
                            // also set legacy element if present for other scripts
                            if (kooperantIdLegacy) kooperantIdLegacy.value = id;
                            populateUgovorSelects(id, '');
                            suggestionsBox.style.display = 'none';
                            suggestionsBox.innerHTML = '';
                            // fetch categories for selected kooperant
                            fetchCategories(id);
                        });
                        suggestionsBox.appendChild(el);
                    });
                    suggestionsBox.style.display = 'block';
                }).catch(err => {
                    console.error(err);
                    suggestionsBox.style.display = 'none';
                });
        }, 250);
    });

    // Hide filter suggestions when clicking outside
    document.addEventListener('click', function(e) {
        if (!document.getElementById('kooperantSearch')?.contains(e.target) && !suggestionsBox.contains(e.target)) {
            suggestionsBox.style.display = 'none';
        }
        const formSuggest = document.getElementById('kooperantFormSuggestions');
        if (formSuggest && !document.getElementById('kooperantName')?.contains(e.target) && !formSuggest.contains(e.target)) {
            formSuggest.style.display = 'none';
        }
    });

    // Pretraga kooperanta direktno u polju "Nova ulazna faktura" -> Kooperant (popuni naziv + id)
    const kooperantFormSuggestions = document.getElementById('kooperantFormSuggestions');
    let kooperantFormTimer = null;
    if (kooperantNameInput && kooperantFormSuggestions) {
        kooperantNameInput.addEventListener('input', function() {
            const q = this.value.trim();
            if (kooperantIdFormInput) kooperantIdFormInput.value = '';
            if (kooperantFormTimer) clearTimeout(kooperantFormTimer);
            if (!q) {
                kooperantFormSuggestions.style.display = 'none';
                kooperantFormSuggestions.innerHTML = '';
                return;
            }
            kooperantFormTimer = setTimeout(() => {
                fetch(`/partners/search?q=${encodeURIComponent(q)}`)
                    .then(r => r.json())
                    .then(list => {
                        kooperantFormSuggestions.innerHTML = '';
                        if (!Array.isArray(list) || list.length === 0) {
                            kooperantFormSuggestions.style.display = 'none';
                            return;
                        }
                        list.forEach(item => {
                            const el = document.createElement('button');
                            el.type = 'button';
                            el.className = 'list-group-item list-group-item-action';
                            el.textContent = item.naziv || item.name || item.title || '';
                            el.dataset.id = item.id;
                            el.addEventListener('click', () => {
                                const name = el.textContent;
                                const id = el.dataset.id;
                                kooperantNameInput.value = name;
                                if (kooperantIdFormInput) kooperantIdFormInput.value = id;
                                if (kooperantFilterIdInput) kooperantFilterIdInput.value = id;
                                if (kooperantSearch) kooperantSearch.value = name;
                                if (kooperantIdLegacy) kooperantIdLegacy.value = id;
                                populateUgovorSelects(id, '');
                                kooperantFormSuggestions.style.display = 'none';
                                kooperantFormSuggestions.innerHTML = '';
                                fetchCategories(id);
                            });
                            kooperantFormSuggestions.appendChild(el);
                        });
                        kooperantFormSuggestions.style.display = 'block';
                    }).catch(err => {
                        console.error(err);
                        kooperantFormSuggestions.style.display = 'none';
                    });
            }, 250);
        });
    }

    // Funkcija za chained dropdown
    function chainSelect(parentId, childId, dataAttr) {
        const parent = document.getElementById(parentId);
        const child = document.getElementById(childId);

        function filter() {
            const val = parent.value;
            Array.from(child.options).forEach(o => {
                if (!o.value) return;
                o.style.display = (!val || o.dataset[dataAttr] == val) ? '' : 'none';
            });
        }

        parent.addEventListener('change', filter);
        filter();
    }
});
</script>

@endpush
@endsection