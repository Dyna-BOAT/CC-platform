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
            <div class="col-md-2">
               <input id="filterKooperantSearch" type="text" class="form-control" placeholder="Kooperant" value="{{ request('kooperant_name') ?? '' }}" autocomplete="off"> <input id="filterKooperantId" type="hidden" name="kooperant" value="{{ request('kooperant') }}"> <div id="filterKooperantSuggestions" class="list-group position-absolute" style="z-index:99; width:100%; max-height:220px; overflow:auto; display:none"></div> 
               <small id="filterKooperantWarning" class="text-danger d-block mt-1" style="display:none"></small>
            </div>
            <div class="col-md-2">
                <input type="date" name="datum" value="{{ request('datum') }}" class="form-control">
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button class="btn btn-primary btn-sm w-100">Filtriraj</button>
                <a href="{{ route('lista-faktura-ulazna', $project) }}" class="btn btn-outline-secondary btn-sm w-100">Reset</a>
            </div>
        </div>
    </form>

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
                    <label class="form-label mb-1"><small>Tip fakture</small></label>
                    <select name="tip_fakture" id="tipFakture" class="form-control">
                        <option value="faktura">Faktura</option>
                        <option value="situacija">Situacija</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Naziv situacije</small></label>
                    <input type="text" name="naziv" class="form-control" placeholder="Naziv situacije" required>
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Broj</small></label>
                    <input type="text" name="bar" class="form-control" placeholder="Broj fakture">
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

                {{-- Kooperant --}}
                <div class="col-md-4 position-relative">
                    <label class="form-label mb-1"><small>Kooperant</small></label>
                    <input id="kooperantSearch" type="text" class="form-control" placeholder="Pretraga kooperanta" autocomplete="off">
                    <input id="kooperantId" type="hidden" name="kooperant_id">
                    <div id="kooperantSuggestions" class="list-group position-absolute" style="z-index:99; width:100%; max-height:240px; overflow:auto; display:none"></div>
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

    {{-- ================== LISTA SITUACIJA ================== --}}
    <h5 class="mb-3">Lista faktura</h5>
    <table class="table table-sm table-bordered">
        <thead class="table-light">
            <tr>
                <th>Datum</th>
                <th>Naziv</th>
                <th>Kooperant</th>
                <th>% Radova</th>
                <th>Datum naplate</th>
                <th>Valuta</th>
                <th>Kategorija</th>
                <th>Dokument</th>
            </tr>
        </thead>
        <tbody>
            @forelse($situacije as $s)
            <tr>
                <td>{{ $s->datum?->format('d.m.Y') ?? 'N/A' }}</td>
                <td>{{ $s->naziv }}</td>
                <td>{{ $s->kooperant?->naziv ?? 'N/A' }}</td>
                <td>{{ $s->procenat_izvedenih_radova ? $s->procenat_izvedenih_radova . '%' : 'N/A' }}</td>
                <td>{{ $s->datum_naplate?->format('d.m.Y') ?? 'N/A' }}</td>
                <td>{{ $s->valuta ?? 'RSD' }}</td>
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
                <td colspan="5" class="text-center text-muted">Nema situacija</td>
            </tr>
            @endforelse
        </tbody>
    </table>

</div>
 @push('scripts')

 <script>
document.addEventListener('DOMContentLoaded', function() {
    const kooperantSearch = document.getElementById('kooperantSearch');
    const kooperantIdInput = document.getElementById('kooperantId');
    const suggestionsBox = document.getElementById('kooperantSuggestions');
    const grupaSelect = document.getElementById('grupaRadovaSelect');
    const vrstaSelect = document.getElementById('vrstaRadovaSelect');
    const pozicijaSelect = document.getElementById('pozicijaRadovaSelect');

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

    // Debounced search for kooperanti
    let kooperantTimer = null;
    kooperantSearch.addEventListener('input', function() {
        const q = this.value.trim();
        kooperantIdInput.value = '';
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
                            kooperantSearch.value = el.textContent;
                            kooperantIdInput.value = el.dataset.id;
                            suggestionsBox.style.display = 'none';
                            suggestionsBox.innerHTML = '';
                            // fetch categories for selected kooperant
                            fetchCategories(el.dataset.id);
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

    // Hide suggestions when clicking outside
    document.addEventListener('click', function(e) {
        if (!document.getElementById('kooperantSearch')?.contains(e.target) && !suggestionsBox.contains(e.target)) {
            suggestionsBox.style.display = 'none';
        }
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

    // Enhance existing filter kooperant select with a non-destructive autocomplete.
    (function enhanceFilterKooperant() {
        const filterSelect = document.getElementById('filterKooperant');
        if (!filterSelect) return;

        const container = filterSelect.parentElement;
        container.style.position = container.style.position || 'relative';

        // Create search input + hidden id + suggestions + warning
        const search = document.createElement('input');
        search.type = 'text';
        search.id = 'filterKooperantSearch';
        search.className = 'form-control';
        search.placeholder = 'Kooperant';
        search.autocomplete = 'off';

        const hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.id = 'filterKooperantId';
        hidden.name = 'kooperant';

        const suggestions = document.createElement('div');
        suggestions.id = 'filterKooperantSuggestions';
        suggestions.className = 'list-group position-absolute';
        suggestions.style.zIndex = '99';
        suggestions.style.width = '100%';
        suggestions.style.maxHeight = '220px';
        suggestions.style.overflow = 'auto';
        suggestions.style.display = 'none';

        const warn = document.createElement('small');
        warn.id = 'filterKooperantWarning';
        warn.className = 'text-danger d-block mt-1';
        warn.style.display = 'none';

        // Insert after the select so we don't remove existing elements
        filterSelect.insertAdjacentElement('afterend', search);
        search.insertAdjacentElement('afterend', hidden);
        hidden.insertAdjacentElement('afterend', suggestions);
        suggestions.insertAdjacentElement('afterend', warn);

        // Disable original select so it won't be submitted; keep it for fallback
        filterSelect.disabled = true;

        // If the select has an initial value, populate hidden and search
        if (filterSelect.value) {
            hidden.value = filterSelect.value;
            const opt = filterSelect.options[filterSelect.selectedIndex];
            if (opt) search.value = opt.textContent.trim();
            // run initial contract check
            checkFilterContracts(filterSelect.value);
        }

        // find filter submit button in the same form
        const filterForm = filterSelect.closest('form');
        const filterSubmitBtn = filterForm ? (filterForm.querySelector('button[type="submit"]') || filterForm.querySelector('button')) : null;

        // debounced search
        let timer = null;
        search.addEventListener('input', function() {
            const q = this.value.trim();
            hidden.value = '';
            if (timer) clearTimeout(timer);
            if (!q) { suggestions.style.display = 'none'; suggestions.innerHTML = ''; return; }
            timer = setTimeout(() => {
                fetch(`/partners/search?q=${encodeURIComponent(q)}`)
                    .then(r => r.json())
                    .then(list => {
                        suggestions.innerHTML = '';
                        if (!Array.isArray(list) || list.length === 0) { suggestions.style.display = 'none'; return; }
                        list.forEach(item => {
                            const b = document.createElement('button');
                            b.type = 'button';
                            b.className = 'list-group-item list-group-item-action';
                            b.textContent = item.naziv ?? item.name ?? '';
                            b.dataset.id = item.id;
                            b.addEventListener('click', () => {
                                search.value = b.textContent;
                                hidden.value = b.dataset.id;
                                suggestions.style.display = 'none';
                                suggestions.innerHTML = '';
                                // check contracts for this kooperant
                                checkFilterContracts(b.dataset.id);
                            });
                            suggestions.appendChild(b);
                        });
                        suggestions.style.display = 'block';
                    }).catch(err => { console.error(err); suggestions.style.display = 'none'; });
            }, 250);
        });

        // hide suggestions on outside click
        document.addEventListener('click', function(e) {
            if (!search.contains(e.target) && !suggestions.contains(e.target)) {
                suggestions.style.display = 'none';
            }
        });

        // contract check function
        function checkFilterContracts(kooperantId) {
            if (!filterSubmitBtn) return;
            warn.style.display = 'none';
            warn.textContent = '';
            filterSubmitBtn.disabled = false;
            if (!kooperantId) return;
            fetch(`/situacija-ulazna/{{ $project->id }}/${kooperantId}/kategorije/`)
                .then(r => r.json())
                .then(data => {
                    const hasContract = Array.isArray(data.pozicije) && data.pozicije.some(p => {
                        const v = p.ugovorena_vrednost ?? p.ugovorena ?? p.vrednost_ugovora ?? 0;
                        return parseFloat(v) > 0;
                    });
                    if (!hasContract) {
                        warn.textContent = 'Izabrani kooperant nema ugovora sa ugovorenom vrednošću radova.';
                        warn.style.display = 'block';
                        filterSubmitBtn.disabled = true;
                    } else {
                        warn.style.display = 'none';
                        filterSubmitBtn.disabled = false;
                    }
                }).catch(err => {
                    console.error(err);
                    warn.textContent = 'Greška pri proveri ugovora.';
                    warn.style.display = 'block';
                });
        }
    })();
});
</script>

@endpush
@endsection