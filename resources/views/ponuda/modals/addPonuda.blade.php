<div class="modal fade" id="createPonudaModal" tabindex="-1" aria-labelledby="createPonudaModalLabel" aria-hidden="true"
     data-project-id="{{ $project->id ?? '' }}">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form action="{{ route('lista-ponuda.store') }}" method="POST" enctype="multipart/form-data" class="modal-content">
            @csrf
            <input type="hidden" name="tender_id" value="{{ $tender->id }}">
            @if(!empty($project))
            <input type="hidden" name="project_id" value="{{ $project->id }}">
            @endif
            <input type="hidden" name="user_id" value="{{ auth()->id() }}">

            <div class="modal-header">
                <h5 class="modal-title" id="createPonudaModalLabel">Dodaj ponudu na listu</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="poslovniPartnerSearchNew" class="form-label">Kooperant <span class="text-danger">*</span></label>
                        <input type="hidden" name="poslovni_partner_id" id="poslovni_partner_id_new" value="" required>
                        <input type="text" name="naziv_ponudjaca" id="poslovniPartnerSearchNew" class="form-control" autocomplete="off" placeholder="Pretraži kooperanta">
                        <div id="selectedPartnerNew" class="mt-2"></div>
                    </div>

                    <div class="col-md-6">
                        <label for="tip_angazovanja_new" class="form-label">Tip angažovanja</label>
                        <select name="tip_angazovanja" id="tip_angazovanja_new" class="form-select js-add-tip">
                            <option value="rad">Rad</option>
                            <option value="materijal">Materijal</option>
                            <option value="radimaterijal">Rad i materijal</option>
                        </select>
                    </div>

                    {{-- Kategorije radova --}}
                    <div class="col-12 js-add-radovi-block">
                        <div class="border rounded p-3 bg-light">
                            <div class="fw-semibold mb-2">Kategorije radova</div>
                            <div class="mb-3 position-relative">
                                <label class="form-label small mb-1">Napredna pretraga kategorija</label>
                                <input type="text" class="form-control form-control-sm js-add-kat-search"
                                       placeholder="Unesite šifru ili naziv (grupa, vrsta, pozicija)..." autocomplete="off">
                                <ul class="list-group position-absolute mt-1 w-100 js-add-kat-results"
                                    style="z-index:1062; max-height:280px; overflow:auto;"></ul>
                                <div class="form-text">Izborom rezultata automatski se dodaju grupa, vrsta i pozicija ispod.</div>
                            </div>
                            <div class="mb-3 position-relative">
                                <label class="form-label small mb-1">Grupa radova</label>
                                <input type="text" class="form-control form-control-sm js-add-grupa-search" placeholder="Pretraži grupu..." autocomplete="off">
                                <ul class="list-group position-absolute mt-1 w-100 js-add-grupa-results" style="z-index:1060; max-height:200px; overflow:auto;"></ul>
                                <div class="mt-2 d-flex flex-wrap gap-2 js-add-selected-grupe"></div>
                                <input type="hidden" name="grupa_radova_id" class="js-add-primary-grupa" value="">
                            </div>
                            <div class="mb-3 position-relative">
                                <label class="form-label small mb-1">Vrsta radova</label>
                                <input type="text" class="form-control form-control-sm js-add-vrsta-search" placeholder="Pretraži vrstu..." autocomplete="off" disabled>
                                <ul class="list-group position-absolute mt-1 w-100 js-add-vrsta-results" style="z-index:1060; max-height:200px; overflow:auto;"></ul>
                                <div class="mt-2 d-flex flex-wrap gap-2 js-add-selected-vrste"></div>
                            </div>
                            <div class="position-relative">
                                <label class="form-label small mb-1">Pozicija radova</label>
                                <input type="text" class="form-control form-control-sm js-add-pozicija-search" placeholder="Pretraži poziciju..." autocomplete="off" disabled>
                                <ul class="list-group position-absolute mt-1 w-100 js-add-pozicija-results" style="z-index:1060; max-height:200px; overflow:auto;"></ul>
                                <div class="mt-2 d-flex flex-wrap gap-2 js-add-selected-pozicije"></div>
                            </div>
                        </div>
                    </div>

                    {{-- Materijali --}}
                    <div class="col-12 js-add-materijali-block d-none">
                        <div class="border rounded p-3 bg-light">
                            <div class="fw-semibold mb-2">Materijal</div>
                            <div class="position-relative">
                                <label class="form-label small mb-1">Materijal (pretraga po nazivu)</label>
                                <input type="text" class="form-control form-control-sm js-add-materijal-search" placeholder="Unesite naziv..." autocomplete="off">
                                <ul class="list-group position-absolute mt-1 w-100 js-add-materijal-results" style="z-index:1060; max-height:200px; overflow:auto;"></ul>
                                <div class="form-text">Enter dodaje slobodan naziv.</div>
                                <div class="mt-2 d-flex flex-wrap gap-2 js-add-selected-materijali"></div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="datum_slanja_ponude_new" class="form-label">Datum slanja upita</label>
                        <input type="date" name="datum_slanja_ponude" id="datum_slanja_ponude_new" class="form-control">
                        <small class="text-muted">Nije obavezno.</small>
                    </div>

                    <div class="col-md-6">
                        <label for="datum_ponude_new" class="form-label">Datum ponude (pristizanje)</label>
                        <input type="date" name="datum_ponude" id="datum_ponude_new" class="form-control">
                        <small class="text-muted">Nije obavezno.</small>
                    </div>

                    <div class="col-md-6">
                        <label for="vrednost_radova_new" class="form-label">Vrednost ponude</label>
                        <input type="text" inputmode="decimal" name="vrednost_radova" id="vrednost_radova_new" class="form-control" placeholder="npr. 1.500.000,00">
                    </div>

                    <div class="col-md-6">
                        <label for="valuta_placanja_new" class="form-label">Valuta</label>
                        <select name="valuta_placanja" id="valuta_placanja_new" class="form-select">
                            <option value="EUR">EUR</option>
                            <option value="RSD">RSD</option>
                            <option value="USD">USD</option>
                        </select>
                    </div>

                    <div class="col-12">
                        <label for="dinamika_placanja_new" class="form-label">Dinamika plaćanja / komentar</label>
                        <textarea name="dinamika_placanja" id="dinamika_placanja_new" class="form-control" rows="2" placeholder="npr. avans 20%, 30 dana…"></textarea>
                    </div>

                    <div class="col-12">
                        <label for="odgovor_tekst_new" class="form-label">Odgovor na mail</label>
                        <textarea name="odgovor_tekst" id="odgovor_tekst_new" class="form-control" rows="4" placeholder="Ako upit nije slat iz aplikacije, ovde unesite tekst odgovora."></textarea>
                        <small class="text-muted">Nije obavezno. Kasnije se može dopuniti na listi.</small>
                    </div>

                    <div class="col-12">
                        <label class="form-label">Dokumenti ponude</label>
                        <input type="file" name="dokumenti_ponude[]" id="dokumenti_ponude_new" class="form-control" multiple
                               accept=".pdf,.doc,.docx,.xls,.xlsx">
                        <small class="text-muted">Možete izabrati više fajlova odjednom (Ctrl + klik).</small>
                        <div id="dokumentiPonudeListNew" class="mt-2 small text-muted"></div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-dark btn-sm" data-bs-dismiss="modal">Zatvori</button>
                <button type="submit" class="btn btn-success btn-sm">Dodaj</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const modal = document.getElementById('createPonudaModal');
    if (!modal) return;

    const materijalSearchUrl = @json(route('ajax.search-materijal'));

    /* ---------- Kooperant autocomplete ---------- */
    const partnerInput = document.getElementById('poslovniPartnerSearchNew');
    const partnerHiddenId = document.getElementById('poslovni_partner_id_new');
    const selectedPartnerContainer = document.getElementById('selectedPartnerNew');
    let tPartner = null;

    function partnerTag(label, onRemove) {
        const el = document.createElement('span');
        el.className = 'badge bg-secondary d-inline-flex align-items-center gap-2';
        el.style.padding = '0.6em 0.75em';
        el.innerHTML = `<span>${label}</span>`;
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn-close btn-close-white btn-sm';
        btn.addEventListener('click', onRemove);
        el.appendChild(btn);
        return el;
    }

    function removeDropdown() {
        const existing = partnerInput.parentElement.querySelector('.autocomplete-dropdown');
        if (existing) existing.remove();
    }

    partnerInput.addEventListener('input', function() {
        const q = this.value.trim();
        clearTimeout(tPartner);
        partnerHiddenId.value = '';
        selectedPartnerContainer.innerHTML = '';
        removeDropdown();
        if (q.length < 2) return;

        tPartner = setTimeout(() => {
            fetch('{{ route("partners.search") }}?q=' + encodeURIComponent(q))
                .then(r => r.json())
                .then(data => {
                    removeDropdown();
                    const dd = document.createElement('div');
                    dd.className = 'autocomplete-dropdown';
                    dd.style.cssText = 'position:absolute;z-index:9999;background:#fff;border:1px solid #ccc;max-height:200px;overflow:auto;width:100%;';
                    if (!data || !data.length) {
                        const empty = document.createElement('div');
                        empty.style.cssText = 'padding:6px 10px;';
                        empty.appendChild(document.createTextNode('Nema rezultata. '));
                        const link = document.createElement('a');
                        link.href = @json(route('partners.create'));
                        link.target = '_blank';
                        link.rel = 'noopener';
                        link.textContent = 'Dodaj poslovnog partnera';
                        empty.appendChild(link);
                        dd.appendChild(empty);
                        partnerInput.parentElement.style.position = 'relative';
                        partnerInput.parentElement.appendChild(dd);
                        return;
                    }
                    data.forEach(p => {
                        const opt = document.createElement('div');
                        opt.className = 'autocomplete-item';
                        opt.style.cssText = 'padding:6px 10px;cursor:pointer;';
                        opt.textContent = p.naziv;
                        opt.addEventListener('click', () => {
                            partnerInput.value = p.naziv;
                            partnerInput.dispatchEvent(new Event('change'));
                            partnerHiddenId.value = String(p.id);
                            removeDropdown();
                            selectedPartnerContainer.innerHTML = '';
                            selectedPartnerContainer.appendChild(partnerTag(p.naziv, () => {
                                partnerInput.value = '';
                                partnerHiddenId.value = '';
                                selectedPartnerContainer.innerHTML = '';
                            }));
                        });
                        opt.addEventListener('mouseenter', function() { this.style.backgroundColor = '#f0f0f0'; });
                        opt.addEventListener('mouseleave', function() { this.style.backgroundColor = ''; });
                        dd.appendChild(opt);
                    });
                    partnerInput.parentElement.style.position = 'relative';
                    partnerInput.parentElement.appendChild(dd);
                });
        }, 250);
    });

    document.addEventListener('click', function(e) {
        if (e.target.closest('#poslovniPartnerSearchNew') || e.target.closest('.autocomplete-dropdown')) return;
        removeDropdown();
    });

    /* ---------- Tip angažovanja: prikaz blokova ---------- */
    function syncTipBlocks() {
        const tip = modal.querySelector('.js-add-tip')?.value || 'rad';
        const radovi = modal.querySelector('.js-add-radovi-block');
        const materijali = modal.querySelector('.js-add-materijali-block');
        if (radovi) radovi.classList.toggle('d-none', !(tip === 'rad' || tip === 'radimaterijal'));
        if (materijali) materijali.classList.toggle('d-none', !(tip === 'materijal' || tip === 'radimaterijal'));
    }
    modal.querySelector('.js-add-tip')?.addEventListener('change', syncTipBlocks);

    /* ---------- Tagovi (grupa / vrsta / pozicija / materijal) ---------- */
    function makeTag(opts) {
        const span = document.createElement('span');
        const isWarning = opts.kind === 'pozicija';
        const isInfo = opts.kind === 'materijal';
        const isSuccess = opts.kind === 'vrsta';
        span.className = 'badge ' + (isInfo ? 'bg-info text-dark' : isWarning ? 'bg-warning text-dark' : isSuccess ? 'bg-success' : 'bg-secondary')
            + ' d-inline-flex align-items-center gap-1 js-add-tag';
        span.dataset.kind = opts.kind;
        if (opts.id) span.dataset.id = opts.id;
        if (opts.naziv) span.dataset.naziv = opts.naziv;
        if (opts.grupaId) span.dataset.grupaId = opts.grupaId;
        if (opts.vrstaId) span.dataset.vrstaId = opts.vrstaId;

        span.appendChild(document.createTextNode(opts.label + ' '));
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = (isWarning || isInfo) ? 'btn-close btn-sm' : 'btn-close btn-close-white btn-sm';
        btn.setAttribute('aria-label', 'Ukloni');
        span.appendChild(btn);

        (opts.hiddens || []).forEach(function (h) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = h.name;
            input.value = h.value;
            span.appendChild(input);
        });
        return span;
    }

    function clearResults(ul) {
        if (ul) ul.innerHTML = '';
    }

    function refreshPrimaryGrupa() {
        const primary = modal.querySelector('.js-add-primary-grupa');
        const first = modal.querySelector('.js-add-selected-grupe input[name="grupe_radova_id[]"]');
        if (primary) primary.value = first ? first.value : '';
        const vrstaSearch = modal.querySelector('.js-add-vrsta-search');
        const pozSearch = modal.querySelector('.js-add-pozicija-search');
        const hasGrupa = !!first;
        const hasVrsta = !!modal.querySelector('.js-add-selected-vrste input[name="vrste_radova_id[]"]');
        if (vrstaSearch) vrstaSearch.disabled = !hasGrupa;
        if (pozSearch) pozSearch.disabled = !hasVrsta;
    }

    modal.addEventListener('click', function (e) {
        const btn = e.target.closest('.js-add-tag .btn-close');
        if (!btn) return;
        const tag = btn.closest('.js-add-tag');
        if (!tag) return;
        const kind = tag.dataset.kind;
        const id = tag.dataset.id;
        tag.remove();
        if (kind === 'grupa' && id) {
            modal.querySelectorAll('.js-add-selected-vrste .js-add-tag').forEach(function (vTag) {
                if (vTag.dataset.grupaId && String(vTag.dataset.grupaId) === String(id)) {
                    vTag.remove();
                }
            });
        }
        if (kind === 'grupa' || kind === 'vrsta') {
            if (!modal.querySelector('.js-add-selected-vrste .js-add-tag')) {
                modal.querySelectorAll('.js-add-selected-pozicije .js-add-tag').forEach(function (p) { p.remove(); });
            }
        }
        refreshPrimaryGrupa();
    });

    /* ---------- Napredna pretraga kategorija (kao na dinamici izvođenja) ---------- */
    function addKatTag(kind, boxSelector, hiddenName, id, label, extraData) {
        const box = modal.querySelector(boxSelector);
        if (!box || !id) return;
        if (box.querySelector('input[name="' + hiddenName + '"][value="' + id + '"]')) return;
        box.appendChild(makeTag(Object.assign({
            kind: kind,
            id: String(id),
            label: label,
            hiddens: [{ name: hiddenName, value: id }],
        }, extraData || {})));
    }

    function applyKategorijaSelection(item) {
        const parts = String(item.label || '').split(' › ').map(s => s.trim());
        if (item.grupa_radova_id) {
            addKatTag('grupa', '.js-add-selected-grupe', 'grupe_radova_id[]',
                item.grupa_radova_id, parts[0] || 'Grupa');
        }
        if (item.vrsta_radova_id) {
            addKatTag('vrsta', '.js-add-selected-vrste', 'vrste_radova_id[]',
                item.vrsta_radova_id, parts[1] || parts[0] || 'Vrsta',
                { grupaId: item.grupa_radova_id ? String(item.grupa_radova_id) : '' });
        }
        if (item.pozicija_radova_id) {
            addKatTag('pozicija', '.js-add-selected-pozicije', 'pozicije_radova_id[]',
                item.pozicija_radova_id, parts[2] || parts[parts.length - 1] || 'Pozicija',
                { vrstaId: item.vrsta_radova_id ? String(item.vrsta_radova_id) : '' });
        }
        refreshPrimaryGrupa();
    }

    let tKat = null;
    const katSearch = modal.querySelector('.js-add-kat-search');
    katSearch?.addEventListener('input', function () {
        const q = this.value.trim();
        const results = modal.querySelector('.js-add-kat-results');
        clearTimeout(tKat);
        clearResults(results);
        if (q.length < 2) return;
        tKat = setTimeout(function () {
            fetch('{{ route('ajax.search-kategorije') }}?q=' + encodeURIComponent(q), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            })
                .then(r => r.ok ? r.json() : [])
                .then(function (data) {
                    clearResults(results);
                    if (!data || !data.length) {
                        results.innerHTML = '<li class="list-group-item text-muted small">Nema rezultata</li>';
                        return;
                    }
                    data.forEach(function (item) {
                        const li = document.createElement('li');
                        li.className = 'list-group-item list-group-item-action py-1';
                        const badge = item.type === 'grupa' ? 'Grupa'
                            : item.type === 'vrsta' ? 'Vrsta'
                            : item.type === 'pozicija' ? 'Pozicija'
                            : 'Podpozicija';
                        li.innerHTML = '<span class="badge bg-light text-dark border me-1">' + badge + '</span>';
                        li.appendChild(document.createTextNode(item.label || ''));
                        li.addEventListener('mousedown', function (e) {
                            e.preventDefault();
                            applyKategorijaSelection(item);
                            katSearch.value = '';
                            clearResults(results);
                        });
                        results.appendChild(li);
                    });
                });
        }, 250);
    });
    katSearch?.addEventListener('blur', function () {
        setTimeout(() => clearResults(modal.querySelector('.js-add-kat-results')), 200);
    });

    /* ---------- Grupa search ---------- */
    let tGrupa = null;
    modal.querySelector('.js-add-grupa-search')?.addEventListener('input', function () {
        const q = this.value.trim();
        const results = modal.querySelector('.js-add-grupa-results');
        clearTimeout(tGrupa);
        clearResults(results);
        if (q.length < 1) return;
        tGrupa = setTimeout(function () {
            fetch('/ajax/search-grupa?q=' + encodeURIComponent(q))
                .then(r => r.json())
                .then(function (data) {
                    clearResults(results);
                    (data || []).forEach(function (g) {
                        const li = document.createElement('li');
                        li.className = 'list-group-item list-group-item-action py-1';
                        li.textContent = (g.sifra ? g.sifra + ' - ' : '') + (g.naziv || '');
                        li.addEventListener('click', function () {
                            const box = modal.querySelector('.js-add-selected-grupe');
                            if (box.querySelector('input[name="grupe_radova_id[]"][value="' + g.id + '"]')) return;
                            box.appendChild(makeTag({
                                kind: 'grupa',
                                id: String(g.id),
                                label: li.textContent,
                                hiddens: [{ name: 'grupe_radova_id[]', value: g.id }],
                            }));
                            modal.querySelector('.js-add-grupa-search').value = '';
                            clearResults(results);
                            refreshPrimaryGrupa();
                        });
                        results.appendChild(li);
                    });
                });
        }, 250);
    });

    /* ---------- Vrsta search ---------- */
    let tVrsta = null;
    modal.querySelector('.js-add-vrsta-search')?.addEventListener('input', function () {
        const q = this.value.trim();
        const results = modal.querySelector('.js-add-vrsta-results');
        clearTimeout(tVrsta);
        clearResults(results);
        const grupaIds = Array.from(modal.querySelectorAll('.js-add-selected-grupe input[name="grupe_radova_id[]"]')).map(i => i.value);
        if (!grupaIds.length || q.length < 1) return;
        tVrsta = setTimeout(function () {
            Promise.all(grupaIds.map(function (gid) {
                return fetch('/ajax/vrste-radova/' + encodeURIComponent(gid) + '?q=' + encodeURIComponent(q))
                    .then(r => r.ok ? r.json() : [])
                    .catch(() => []);
            })).then(function (chunks) {
                clearResults(results);
                const seen = new Set();
                chunks.flat().forEach(function (v) {
                    if (!v || !v.id || seen.has(v.id)) return;
                    seen.add(v.id);
                    const label = (v.sifra ? v.sifra + ' - ' : '') + (v.naziv || '');
                    if (q && !label.toLowerCase().includes(q.toLowerCase())) return;
                    const li = document.createElement('li');
                    li.className = 'list-group-item list-group-item-action py-1';
                    li.textContent = label;
                    li.addEventListener('click', function () {
                        const box = modal.querySelector('.js-add-selected-vrste');
                        if (box.querySelector('input[name="vrste_radova_id[]"][value="' + v.id + '"]')) return;
                        box.appendChild(makeTag({
                            kind: 'vrsta',
                            id: String(v.id),
                            grupaId: v.grupa_radova_id ? String(v.grupa_radova_id) : '',
                            label: label,
                            hiddens: [{ name: 'vrste_radova_id[]', value: v.id }],
                        }));
                        modal.querySelector('.js-add-vrsta-search').value = '';
                        clearResults(results);
                        refreshPrimaryGrupa();
                    });
                    results.appendChild(li);
                });
            });
        }, 250);
    });

    /* ---------- Pozicija search ---------- */
    let tPoz = null;
    modal.querySelector('.js-add-pozicija-search')?.addEventListener('input', function () {
        const q = this.value.trim();
        const results = modal.querySelector('.js-add-pozicija-results');
        clearTimeout(tPoz);
        clearResults(results);
        const vrstaIds = Array.from(modal.querySelectorAll('.js-add-selected-vrste input[name="vrste_radova_id[]"]')).map(i => i.value);
        if (!vrstaIds.length || q.length < 1) return;
        tPoz = setTimeout(function () {
            Promise.all(vrstaIds.map(function (vid) {
                return fetch('/ajax/pozicije-radova/' + encodeURIComponent(vid))
                    .then(r => r.ok ? r.json() : [])
                    .catch(() => []);
            })).then(function (chunks) {
                clearResults(results);
                const seen = new Set();
                chunks.flat().forEach(function (p) {
                    if (!p || !p.id || seen.has(p.id)) return;
                    seen.add(p.id);
                    const label = (p.sifra ? p.sifra + ' - ' : '') + (p.naziv || '');
                    if (q && !label.toLowerCase().includes(q.toLowerCase())) return;
                    const li = document.createElement('li');
                    li.className = 'list-group-item list-group-item-action py-1';
                    li.textContent = label;
                    li.addEventListener('click', function () {
                        const box = modal.querySelector('.js-add-selected-pozicije');
                        if (box.querySelector('input[name="pozicije_radova_id[]"][value="' + p.id + '"]')) return;
                        box.appendChild(makeTag({
                            kind: 'pozicija',
                            id: String(p.id),
                            vrstaId: p.vrsta_radova_id ? String(p.vrsta_radova_id) : '',
                            label: label,
                            hiddens: [{ name: 'pozicije_radova_id[]', value: p.id }],
                        }));
                        modal.querySelector('.js-add-pozicija-search').value = '';
                        clearResults(results);
                    });
                    results.appendChild(li);
                });
            });
        }, 250);
    });

    /* ---------- Materijal search ---------- */
    function addMaterijal(item) {
        const naziv = (item.naziv || '').trim();
        if (!naziv) return;
        const box = modal.querySelector('.js-add-selected-materijali');
        const exists = Array.from(box.querySelectorAll('.js-add-tag')).some(function (t) {
            return (t.dataset.naziv || '').toLowerCase() === naziv.toLowerCase();
        });
        if (exists) return;
        box.appendChild(makeTag({
            kind: 'materijal',
            naziv: naziv,
            label: naziv,
            hiddens: [
                { name: 'materijali_nazivi[]', value: naziv },
                { name: 'materijali_plan_nabavka_id[]', value: item.plan_nabavka_id || '' },
            ],
        }));
    }

    let tMat = null;
    const matSearch = modal.querySelector('.js-add-materijal-search');
    matSearch?.addEventListener('input', function () {
        const q = this.value.trim();
        const results = modal.querySelector('.js-add-materijal-results');
        clearTimeout(tMat);
        clearResults(results);
        if (q.length < 1) return;
        const projectId = modal.dataset.projectId || '';
        tMat = setTimeout(function () {
            const url = materijalSearchUrl + '?q=' + encodeURIComponent(q)
                + (projectId ? '&project_id=' + encodeURIComponent(projectId) : '');
            fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(r => r.json())
                .then(function (data) {
                    clearResults(results);
                    (data || []).forEach(function (item) {
                        const li = document.createElement('li');
                        li.className = 'list-group-item list-group-item-action py-1';
                        li.textContent = item.label || item.naziv;
                        li.addEventListener('click', function () {
                            addMaterijal(item);
                            matSearch.value = '';
                            clearResults(results);
                        });
                        results.appendChild(li);
                    });
                    if (!data?.length) {
                        results.innerHTML = '<li class="list-group-item text-muted small">Nema rezultata — Enter za slobodan unos</li>';
                    }
                });
        }, 250);
    });
    matSearch?.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            const q = this.value.trim();
            if (q) {
                addMaterijal({ naziv: q, plan_nabavka_id: null });
                this.value = '';
                clearResults(modal.querySelector('.js-add-materijal-results'));
            }
        }
    });

    /* ---------- Prikaz izabranih fajlova ---------- */
    const fileInput = document.getElementById('dokumenti_ponude_new');
    const fileList = document.getElementById('dokumentiPonudeListNew');
    fileInput?.addEventListener('change', function () {
        if (!fileList) return;
        const names = Array.from(this.files || []).map(f => f.name);
        fileList.textContent = names.length ? ('Izabrano fajlova: ' + names.length + ' — ' + names.join(', ')) : '';
    });

    /* ---------- Reset pri otvaranju ---------- */
    modal.addEventListener('show.bs.modal', function() {
        const form = modal.querySelector('form');
        if (form) form.reset();
        partnerInput.value = '';
        partnerHiddenId.value = '';
        removeDropdown();
        selectedPartnerContainer.innerHTML = '';
        modal.querySelectorAll('.js-add-tag').forEach(t => t.remove());
        if (fileList) fileList.textContent = '';
        refreshPrimaryGrupa();
        syncTipBlocks();
    });

    refreshPrimaryGrupa();
    syncTipBlocks();
});
</script>
