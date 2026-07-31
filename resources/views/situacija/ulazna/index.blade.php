@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">

    <h3 class="mb-4">
        Lista i unos ulaznih faktura – projekat {{ $project->name }}
        <a href="{{ route('uputstvo.pravljenje-fakture') }}" class="btn btn-sm btn-outline-info ms-2" target="_blank" title="Uputstvo za pravljenje fakture">
            <i class="bi bi-journal-text"></i> Uputstvo
        </a>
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

    @if(empty($filterUgovorRef))
        @include('situacija.ulazna.partials.evidentirani-racuni')
    @endif

    @include('situacija.ulazna.partials.obracun-grid')

    {{-- ================== UNOS SITUACIJE ================== --}}
    <div class="card card-body mb-5">
        <h5 class="mb-3">Nova ulazna faktura</h5>

        @if($errors->has('obracun'))
            <div class="alert alert-danger">{{ $errors->first('obracun') }}</div>
        @endif

        <form method="POST" action="{{ route('faktura-ulazna.store', $project) }}" enctype="multipart/form-data" id="novaUlaznaForm">
            @csrf
            <div class="row g-3">

                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Oznaka projekta</small></label>
                    <input type="text" name="oznaka_projekta" class="form-control" value="{{ $project->zavodni_broj }}" readonly>
                </div>
                <input type="hidden" name="ugovor_podizvodjac_id" id="formUgovorPodizvodjacId" value="{{ $ugovorPodizvodjac?->id ?? '' }}">

                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Tip</small></label>
                    <select name="tip" id="ulaznaTip" class="form-control">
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

                <div class="col-12" id="psitPreviewUlazna" style="display:none;">
                    <div class="card border bg-light">
                        <div class="card-body py-2 px-3">
                            <div class="small fw-semibold mb-2">Podaci iz PSIT (fd_ur)</div>
                            <dl id="psitPreviewListUlazna" class="row g-1 mb-0 small"></dl>
                        </div>
                    </div>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Datum izdavanja</small></label>
                    <input type="date" name="datum_izdavanja" class="form-control" title="Datum izdavanja">
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Datum valute plaćanja</small></label>
                    <input type="date" name="datum" class="form-control" title="Datum valute plaćanja">
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Datum prometa usluge</small></label>
                    <input type="date" name="datum_naplate" class="form-control" title="Datum prometa usluge">
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Valuta plaćanja</small></label>
                    <select name="valuta" id="valutaSelect" class="form-control">
                        <option value="RSD" selected>RSD</option>
                        <option value="EUR">EUR</option>
                        <option value="USD">USD</option>
                    </select>
                    <div class="form-text">Podrazumevano RSD.</div>
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>% izvedenih radova</small></label>
                    <input id="procenatIzvedenih" type="number" step="0.01" name="procenat_izvedenih_radova" class="form-control"
                    value="" placeholder="0.00" title="Kumulativni % za privremenu fakturu" min="0" max="100">
                    <div class="form-text text-muted">Kumulativni % — za privremenu fakturu.</div>
                </div>

                <div class="col-12" id="ulaznaObracunPreviewBox" style="display:none;">
                    <div class="card border-info bg-light">
                        <div class="card-body py-2 px-3">
                            <div class="small fw-semibold mb-2">Pregled obračuna (automatski)</div>
                            <div id="ulaznaObracunPreviewErrors" class="small text-danger mb-2" style="display:none;"></div>
                            <div class="row g-2 small" id="ulaznaObracunPreviewRows"></div>
                            <p id="ulaznaObracunPreviewOpis" class="small text-muted mb-0 mt-2" style="display:none;"></p>
                        </div>
                    </div>
                </div>

                {{-- Kooperant (pretraga po nazivu, popunjava polje za Novu fakturu) --}}
                <div class="col-md-4 position-relative">
                    <label class="form-label mb-1"><small>Kooperant</small></label>
                    <input id="kooperantName" type="text" class="form-control" placeholder="Pretraga kooperanta po nazivu..." autocomplete="off"
                           value="{{ $filterKooperantNaziv ?? '' }}">
                    <input id="kooperantIdForm" type="hidden" name="kooperant_id" value="{{ $filterKooperantId ?? '' }}">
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
                    <label class="form-label mb-1"><small>Vrednost situacije (bruto)</small></label>
                    <input id="ukupnoPoFakturi" type="number" step="0.01" name="vrednost" class="form-control" placeholder="0.00" min="0">
                    <div class="form-text text-muted">Unesite iznos za isplatu (bruto). Procenat je opciono — služi kao predlog ili informativni kumulativ.</div>
                </div>

                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Prilog (PDF/sliku)</small></label>
                    <input type="file" name="file" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
                </div>

                <div class="col-md-12 d-flex flex-wrap gap-2 justify-content-end">
                    <button type="button" id="btnGenerisiUlaznuFakturu" class="btn btn-outline-primary" disabled>Preuzmi Word</button>
                    <button type="submit" class="btn btn-success">Sačuvaj</button>
                </div>
            </div>
        </form>
    </div>

    @if(!empty($filterUgovorRef))
        @include('situacija.ulazna.partials.pregled-isplata', ['pregledIsplata' => $pregledIsplata ?? ['rows' => [], 'bez_ugovora' => []]])
    @elseif(!empty($filterKooperantId))
        <div class="alert alert-info mb-4">
            Izaberite <strong>ugovor ili aneks</strong> u filteru da vidite pregled avansa i situacija za taj ugovor.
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
                <th>Vrednost (bruto)</th>
                <th>Kategorija</th>
                <th>Dokument</th>
                <th>Akcije</th>
            </tr>
        </thead>
        <tbody>
            @forelse($situacije as $s)
            @php
                $obrJson = is_array($s->obracun_json) ? $s->obracun_json : [];
                $imaObracun = in_array(strtolower((string)($s->tip ?? '')), ['avans', 'privremena', 'konacna'], true);
            @endphp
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
                    @php
                        $vrednostBruto = isset($obrJson['bruto']) ? (float) $obrJson['bruto'] : ($s->vrednost !== null ? (float) $s->vrednost : null);
                        $zaIsplatuPrikaz = (float) ($obrJson['za_isplatu'] ?? $obrJson['za_naplatu'] ?? 0);
                    @endphp
                    @if($vrednostBruto !== null)
                        {{ \App\Support\SrAmountFormat::format($vrednostBruto) }}
                        @if($imaObracun && abs($zaIsplatuPrikaz) > 0.0001 && abs($zaIsplatuPrikaz - $vrednostBruto) > 0.01)
                            <div class="small text-muted">za isplatu: {{ \App\Support\SrAmountFormat::format($zaIsplatuPrikaz) }}</div>
                        @endif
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
                <td class="text-nowrap">
                    @if($imaObracun && $s->ugovor_podizvodjac_id)
                    <form method="POST" action="{{ route('faktura-ulazna.generateInvoice', $project) }}" class="d-inline">
                        @csrf
                        <input type="hidden" name="situacija_id" value="{{ $s->id }}">
                        <button type="submit" class="btn btn-sm btn-outline-primary mb-1" title="Preuzmi Word dokument">Word</button>
                    </form>
                    @endif
                    <form method="POST" action="{{ route('faktura-ulazna.destroy', [$project, $s]) }}" class="d-inline" onsubmit="return confirm('Obrisati ovu fakturu?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger">Izbriši</button>
                    </form>
                </td>
            </tr>
            @if($imaObracun && !empty($obrJson['opis']))
            <tr class="table-light">
                <td colspan="13" class="small py-2"><span class="fw-semibold text-muted">Obračun:</span> {{ $obrJson['opis'] }}</td>
            </tr>
            @endif
            @empty
            <tr>
                <td colspan="13" class="text-center text-muted">Nema situacija</td>
            </tr>
            @endforelse
        </tbody>
    </table>

</div>
 @push('scripts')

 <script>
window.__ulaznaUgovorOpcije = @json($ugovorOpcije ?? ['by_partner' => [], 'situacije_by_ref' => [], 'terms_by_ref' => []]);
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
    const obracunPreviewUrl = @json(route('faktura-ulazna.obracun-preview', $project));
    const generateInvoiceUrl = @json(route('faktura-ulazna.generateInvoice', $project));
    const kategorijeUrlTemplate = @json(route('faktura-ulazna.kooperant.kategorije', [$project, '__KOOPERANT__']));
    const obracunTipovi = ['avans', 'privremena', 'konacna'];
    let lastUlaznaObracun = null;
    const fakturaBrojInput = document.getElementById('fakturaBroj');
    const btnPsitLookup = document.getElementById('btnPsitLookup');
    const psitLookupStatus = document.getElementById('psitLookupStatus');
    const psitInvoiceSelect = document.getElementById('psitInvoiceSelect');

    function applyKooperantSelection(id, name, options) {
        options = options || {};
        const ugovorRef = options.ugovorRef || '';

        if (kooperantSearch) kooperantSearch.value = name || '';
        if (kooperantFilterIdInput) kooperantFilterIdInput.value = id || '';
        if (kooperantNameInput) kooperantNameInput.value = name || '';
        if (kooperantIdFormInput) kooperantIdFormInput.value = id || '';
        if (kooperantIdLegacy) kooperantIdLegacy.value = id || '';

        if (id) {
            populateUgovorSelects(id, ugovorRef);
            fetchCategories(id);
        } else {
            populateUgovorSelects('', '');
            [grupaSelect, vrstaSelect, pozicijaSelect].forEach(function (sel) {
                if (sel) sel.innerHTML = '<option value="">-- Izaberi --</option>';
            });
            renderEvidentiraniRacuni('');
        }
    }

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

    function ugovorIdFromRef(ref) {
        if (!ref) return '';
        const byPartner = window.__ulaznaUgovorOpcije?.by_partner || {};
        for (const pid of Object.keys(byPartner)) {
            const found = (byPartner[pid] || []).find(function (o) { return o.ref === ref; });
            if (found) return String(found.ugovor_id || '');
        }
        const m = String(ref).match(/^u:(\d+)$/);
        return m ? m[1] : '';
    }

    function syncFormUgovorPodizvodjacId() {
        const ref = formUgovorRefSelect?.value || '';
        const el = document.getElementById('formUgovorPodizvodjacId');
        if (el) el.value = ugovorIdFromRef(ref);
        scheduleUlaznaObracunPreview();
    }

    function populateUgovorSelects(partnerId, selectedRef) {
        const ref = selectedRef || window.__ulaznaFilterUgovorRef || '';
        fillUgovorSelect(filterUgovorRefSelect, partnerId, ref);
        fillUgovorSelect(formUgovorRefSelect, partnerId, ref);
        syncFormUgovorPodizvodjacId();
        renderEvidentiraniRacuni(ref || filterUgovorRefSelect?.value || formUgovorRefSelect?.value || '');
    }

    function formatSrAmount(amount) {
        const n = Number(amount || 0);
        if (Number.isNaN(n)) return '0,00';
        const fixed = n.toFixed(2);
        const parts = fixed.split('.');
        parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        return parts.join(',');
    }

    function formatMoney(amount, valuta) {
        return formatSrAmount(amount) + ' ' + (valuta || 'RSD');
    }

    function statusBadgeHtml(status) {
        if (status === 'evidentirano') return '<span class="badge bg-success">Evidentirano</span>';
        if (status === 'nije_evidentirano') return '<span class="badge bg-warning text-dark">Nije evidentirano</span>';
        return '<span class="badge bg-secondary">' + (status || '—') + '</span>';
    }

    function renderUgovorUslovi(ref) {
        const panel = document.getElementById('ugovorUsloviPanel');
        const avansEl = document.getElementById('ugovorUsloviAvans');
        const zadrEl = document.getElementById('ugovorUsloviZadrzavanje');
        if (!panel || !avansEl || !zadrEl) return;

        const terms = (window.__ulaznaUgovorOpcije?.terms_by_ref || {})[ref];
        if (!terms) {
            panel.style.display = 'none';
            return;
        }

        panel.style.display = '';

        if (terms.avans_predvidjen) {
            const statusBadge = terms.avans_status === 'evidentirano'
                ? '<span class="badge bg-success">Evidentirano</span>'
                : '<span class="badge bg-warning text-dark">Nije evidentirano</span>';
            const avansTip = terms.avans_tip || 'procenat';
            const avansLeft = avansTip === 'iznos'
                ? 'fiksni iznos'
                : (terms.avans_procenat != null ? (terms.avans_procenat + '%') : '—');
            avansEl.innerHTML =
                '<div class="mb-1"><strong>Predviđen avans:</strong> ' + avansLeft + ' = ' + formatMoney(terms.avans_iznos_ugovor, terms.valuta) + '</div>' +
                '<div class="mb-1 text-muted small">Od ugovorene vrednosti: ' + formatMoney(terms.vrednost_ugovora, terms.valuta) + '</div>' +
                '<div class="mb-1"><strong>Evidentirano u portalu:</strong> ' + formatMoney(terms.avans_evidentirano, terms.valuta) + ' ' + statusBadge + '</div>' +
                (terms.anex_naziv ? '<div class="text-muted">' + (terms.napomena || '') + '</div>' : '');
        } else {
            avansEl.innerHTML = '<span class="text-muted">U ugovoru nije predviđen avans.</span>';
        }

        if (terms.dobro_izvrsenje_posla) {
            zadrEl.innerHTML =
                '<div class="mb-1"><span class="badge bg-info text-dark">Da — ' + terms.zadrzavanje_procenat + '%</span> = ' + formatMoney(terms.zadrzavanje_iznos, terms.valuta) + '</div>' +
                '<div class="text-muted">' + (terms.zadrzavanje_opis || '') + '</div>';
        } else {
            zadrEl.innerHTML = '<span class="text-muted">Nema zadržavanja (garancija za dobro izvršenje nije označena na ugovoru).</span>';
        }
    }

    function renderUgovorSaldo(ref) {
        const panel = document.getElementById('ugovorSaldoPanel');
        if (!panel) return;

        const saldo = (window.__ulaznaUgovorOpcije?.terms_by_ref || {})[ref]?.saldo;
        if (!ref || !saldo || !(Number(saldo.vrednost_ugovora) > 0)) {
            panel.style.display = 'none';
            panel.innerHTML = '';
            return;
        }

        const limitOk = !!saldo.unutar_limita_90;
        const limitBadge = limitOk
            ? '<span class="badge bg-success">Unutar limita ' + (saldo.limit_privremene_procenat || 90) + '%</span>'
            : '<span class="badge bg-danger">Prekoračen limit ' + (saldo.limit_privremene_procenat || 90) + '%</span>';

        panel.className = 'mb-3 border rounded p-2 ' + (limitOk ? 'bg-light' : 'bg-warning bg-opacity-10 border-warning');
        panel.innerHTML =
            '<div class="fw-semibold small mb-2">Saldo ugovora — preostalo za naplatu</div>' +
            '<div class="row g-2 small">' +
                '<div class="col-md-4"><div class="text-muted">Ugovoreno</div><div><strong>' + formatMoney(saldo.vrednost_ugovora, saldo.valuta) + '</strong></div></div>' +
                '<div class="col-md-4"><div class="text-muted">Evidentirano (avans + privremene)</div>' +
                    '<div><strong>' + formatMoney(saldo.iskorisceno_avans_i_privremene, saldo.valuta) + '</strong> ' +
                    '<span class="text-muted">(' + formatSrAmount(saldo.iskorisceno_procenat) + '%)</span></div>' +
                    '<div class="text-muted">avans ' + formatMoney(saldo.avans_evidentirano, saldo.valuta) +
                    ' · privremene ' + formatMoney(saldo.privremene_evidentirano, saldo.valuta) + '</div></div>' +
                '<div class="col-md-4"><div class="text-muted">Preostalo za konačnu situaciju</div>' +
                    '<div class="fs-6"><strong class="text-primary">' + formatMoney(saldo.preostalo_za_konacnu, saldo.valuta) + '</strong></div></div>' +
                '<div class="col-12">' + limitBadge +
                    (limitOk
                        ? ' <span class="text-muted ms-1">Još do limita za privremene: <strong>' + formatMoney(saldo.preostalo_do_limita_90, saldo.valuta) + '</strong></span>'
                        : ' <span class="text-muted ms-1">Maks. avans + privremene: <strong>' + formatMoney(saldo.limit_privremene_iznos, saldo.valuta) + '</strong></span>') +
                '</div>' +
            '</div>' +
            '<div class="form-text mt-1 mb-0">' + (saldo.opis_pravilo || '') + '</div>';
        panel.style.display = 'block';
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

        const partnerId = kooperantFilterIdInput?.value || kooperantIdFormInput?.value || '';
        const opts = (window.__ulaznaUgovorOpcije?.by_partner || {})[String(partnerId)] || [];
        const label = (opts.find(function (o) { return o.ref === ref; }) || {}).label || ref;

        const terms = (window.__ulaznaUgovorOpcije?.terms_by_ref || {})[ref] || {};
        const lista = terms.lista_stavki || [];

        card.style.display = 'block';
        if (subtitle) subtitle.textContent = label;
        renderUgovorSaldo(ref);
        renderUgovorUslovi(ref);

        tbody.innerHTML = '';
        if (!lista.length) {
            emptyBox.style.display = 'block';
            tableWrap.style.display = 'none';
            return;
        }
        emptyBox.style.display = 'none';
        tableWrap.style.display = 'block';
        lista.forEach(function (st) {
            const tr = document.createElement('tr');
            if (st.status === 'nije_evidentirano') tr.classList.add('table-warning');
            const iznos = (st.vrednost !== null && st.vrednost !== undefined && (st.vrednost > 0 || st.status === 'nije_evidentirano'))
                ? (st.vrednost_fmt || formatSrAmount(st.vrednost)) + ' ' + (st.valuta || '')
                  + (st.status === 'nije_evidentirano' ? ' <small class="text-muted">(očekivano)</small>' : '')
                  + (st.procenat ? ' <small class="text-muted">· ' + st.procenat + '%</small>' : '')
                : '<span class="text-muted">—</span>';
            tr.innerHTML =
                '<td>' + (st.rb || '') + '</td>' +
                '<td><span class="badge bg-light text-dark border">' + (st.tip_label || '—') + '</span></td>' +
                '<td>' + (st.bar || '—') + '</td>' +
                '<td>' + (st.naziv || '—') + '</td>' +
                '<td>' + (st.datum || '—') + '</td>' +
                '<td class="text-end text-nowrap">' + iznos + '</td>' +
                '<td>' + statusBadgeHtml(st.status) + '</td>';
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
        const ref = formUgovorRefSelect.value || '';
        if (filterUgovorRefSelect) filterUgovorRefSelect.value = ref;
        renderEvidentiraniRacuni(ref);
    });

    const initPartnerId = (kooperantFilterIdInput?.value || kooperantIdFormInput?.value || '').trim();
    const initPartnerName = (kooperantSearch?.value || kooperantNameInput?.value || '').trim();
    if (initPartnerId) {
        applyKooperantSelection(initPartnerId, initPartnerName, {
            ugovorRef: window.__ulaznaFilterUgovorRef || '',
        });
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
            hidePsitPreview();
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

    function formatVrednostInput(value) {
        const n = parseFloat(String(value).replace(/\s/g, '').replace(',', '.'));
        if (!Number.isFinite(n)) return '';
        return n.toFixed(2).replace('.', ',');
    }

    function setVrednostFromPsit(value) {
        const el = document.getElementById('ukupnoPoFakturi');
        if (!el) return;
        const formatted = formatVrednostInput(value);
        if (formatted === '') return;
        vrednostProgramski = true;
        el.value = formatted.replace(',', '.');
        vrednostRucnoEdit = true;
        el.dispatchEvent(new Event('input', { bubbles: true }));
        vrednostProgramski = false;
    }

    function renderPsitPreview(psitFields) {
        const container = document.getElementById('psitPreviewUlazna');
        const dl = document.getElementById('psitPreviewListUlazna');
        if (!container || !dl) return;

        dl.innerHTML = '';
        const entries = Object.entries(psitFields || {});
        if (!entries.length) {
            container.style.display = 'none';
            return;
        }

        entries.forEach(function ([label, value]) {
            if (value === undefined || value === null || value === '') return;
            const dt = document.createElement('dt');
            dt.className = 'col-sm-4 col-md-3 text-muted';
            dt.textContent = label;
            const dd = document.createElement('dd');
            dd.className = 'col-sm-8 col-md-9 mb-1';
            dd.textContent = String(value);
            dl.appendChild(dt);
            dl.appendChild(dd);
        });

        container.style.display = dl.children.length ? 'block' : 'none';
    }

    function hidePsitPreview() {
        renderPsitPreview({});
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
                hidePsitPreview();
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
            fillField('#valutaSelect', d.valuta || 'RSD');
            fillField('select[name="valuta"]', d.valuta || 'RSD');
            const iznos = d.vrednost ?? d.potrazuje ?? d.duguje ?? d.vrednost_ukupno;
            setVrednostFromPsit(iznos);
            fillField('textarea[name="opis"]', d.opis);
            renderPsitPreview(payload.psit || {});
            if (d.kooperant_id) {
                applyKooperantSelection(String(d.kooperant_id), d.kooperant_naziv || '', {});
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

        fetch(kategorijeUrlTemplate.replace('__KOOPERANT__', encodeURIComponent(kooperantId)))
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
    kooperantSearch?.addEventListener('input', function() {
        const q = this.value.trim();
        if (kooperantFilterIdInput) kooperantFilterIdInput.value = '';
        if (!q) {
            applyKooperantSelection('', '', {});
        }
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
                            applyKooperantSelection(id, name, {});
                            suggestionsBox.style.display = 'none';
                            suggestionsBox.innerHTML = '';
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
            if (!q) {
                applyKooperantSelection('', '', {});
            }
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
                                applyKooperantSelection(id, name, {});
                                kooperantFormSuggestions.style.display = 'none';
                                kooperantFormSuggestions.innerHTML = '';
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

    const ulaznaTipEl = document.getElementById('ulaznaTip');
    const procenatEl = document.getElementById('procenatIzvedenih');
    const ukupnoPoFakturiEl = document.getElementById('ukupnoPoFakturi');
    const obracunBox = document.getElementById('ulaznaObracunPreviewBox');
    const obracunRows = document.getElementById('ulaznaObracunPreviewRows');
    const obracunErrors = document.getElementById('ulaznaObracunPreviewErrors');
    const obracunOpis = document.getElementById('ulaznaObracunPreviewOpis');
    const btnGenerisi = document.getElementById('btnGenerisiUlaznuFakturu');
    let obracunTimer = null;
    let vrednostRucnoEdit = false;
    let vrednostProgramski = false;

    function renderUlaznaObracunPreview(payload) {
        const obr = payload.obracun || {};
        const errors = payload.errors || [];
        const tip = (ulaznaTipEl?.value || '').trim();
        if (!obracunTipovi.includes(tip)) {
            if (obracunBox) obracunBox.style.display = 'none';
            if (btnGenerisi) btnGenerisi.disabled = true;
            lastUlaznaObracun = null;
            return;
        }
        if (obracunBox) obracunBox.style.display = '';
        if (obracunErrors) {
            if (errors.length) {
                obracunErrors.style.display = '';
                obracunErrors.textContent = errors.join(' ');
            } else {
                obracunErrors.style.display = 'none';
                obracunErrors.textContent = '';
            }
        }
        const fields = tip === 'avans'
            ? [
                ['Bruto (avans)', obr.bruto],
                ['Zadržavanje pri isplati', obr.retencija_pocetna ?? obr.retencija],
                ['Za isplatu', obr.za_isplatu ?? obr.za_naplatu],
            ]
            : [
                ['Bruto (vrednost situacije)', obr.bruto],
                ['Oslobođeno zadržavanje', obr.oslobodjena_retencija],
                ['Za isplatu', obr.za_isplatu ?? obr.za_naplatu],
            ];
        if (obracunRows) {
            obracunRows.innerHTML = fields.map(function (p) {
                return '<div class="col-md-3 col-6"><span class="text-muted">' + p[0] + ':</span> <strong>' + formatSrAmount(p[1]) + '</strong></div>';
            }).join('');
        }
        if (obr.bruto != null && ukupnoPoFakturiEl && !vrednostRucnoEdit) {
            vrednostProgramski = true;
            ukupnoPoFakturiEl.value = Number(obr.bruto).toFixed(2);
            ukupnoPoFakturiEl.dispatchEvent(new Event('input', { bubbles: true }));
            vrednostProgramski = false;
        }
        if (obracunOpis) {
            if (obr.opis) {
                obracunOpis.style.display = '';
                obracunOpis.textContent = obr.opis;
            } else {
                obracunOpis.style.display = 'none';
                obracunOpis.textContent = '';
            }
        }
        lastUlaznaObracun = payload.ok ? obr : null;
        if (btnGenerisi) btnGenerisi.disabled = !(payload.ok && lastUlaznaObracun);
    }

    async function fetchUlaznaObracunPreview() {
        const tip = (ulaznaTipEl?.value || '').trim();
        const ugovorId = document.getElementById('formUgovorPodizvodjacId')?.value || '';
        if (!obracunTipovi.includes(tip) || !ugovorId) {
            renderUlaznaObracunPreview({ obracun: {}, errors: [] });
            return;
        }
        const qs = new URLSearchParams({ tip: tip, ugovor_podizvodjac_id: ugovorId });
        const proc = (procenatEl?.value || '').trim();
        if (proc !== '') qs.set('procenat_izvedenih_radova', proc);
        const vred = (ukupnoPoFakturiEl?.value || '').trim();
        if (vred !== '') qs.set('vrednost', vred);
        try {
            const res = await fetch(obracunPreviewUrl + '?' + qs.toString(), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const payload = await res.json().catch(() => ({}));
            renderUlaznaObracunPreview(payload);
        } catch (e) {
            console.error(e);
        }
    }

    function scheduleUlaznaObracunPreview() {
        clearTimeout(obracunTimer);
        obracunTimer = setTimeout(fetchUlaznaObracunPreview, 350);
    }

    ulaznaTipEl?.addEventListener('change', function () {
        vrednostRucnoEdit = false;
        scheduleUlaznaObracunPreview();
    });
    procenatEl?.addEventListener('input', scheduleUlaznaObracunPreview);
    ukupnoPoFakturiEl?.addEventListener('input', function () {
        if (!vrednostProgramski) {
            vrednostRucnoEdit = (ukupnoPoFakturiEl.value || '').trim() !== '';
        }
        scheduleUlaznaObracunPreview();
    });
    formUgovorRefSelect?.addEventListener('change', syncFormUgovorPodizvodjacId);

    btnGenerisi?.addEventListener('click', function () {
        if (!lastUlaznaObracun) return;
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = generateInvoiceUrl;
        const csrf = document.querySelector('#novaUlaznaForm input[name="_token"]')?.value;
        if (!csrf) return;
        const fields = {
            _token: csrf,
            invoice_type: ulaznaTipEl?.value || '',
            ugovor_podizvodjac_id: document.getElementById('formUgovorPodizvodjacId')?.value || '',
            naziv_situacije: document.querySelector('#novaUlaznaForm input[name="naziv"]')?.value || 'Ulazna faktura',
            bar: document.getElementById('fakturaBroj')?.value || '',
            kooperant_naziv: kooperantNameInput?.value || '',
            procenat_izvedenih_radova: procenatEl?.value || '',
            'obracun[bruto]': lastUlaznaObracun.bruto ?? '',
            'obracun[za_isplatu]': lastUlaznaObracun.za_isplatu ?? lastUlaznaObracun.za_naplatu ?? '',
            'obracun[opis]': lastUlaznaObracun.opis ?? '',
        };
        Object.keys(fields).forEach(function (k) {
            const inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = k;
            inp.value = fields[k];
            form.appendChild(inp);
        });
        document.body.appendChild(form);
        form.submit();
        form.remove();
    });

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