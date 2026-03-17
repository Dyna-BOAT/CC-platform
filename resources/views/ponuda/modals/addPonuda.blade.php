
<div class="modal fade" id="createPonudaModal" tabindex="-1" aria-labelledby="createPonudaModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form action="{{ route('lista-ponuda.store') }}" method="POST" class="modal-content">
            @csrf
            <input type="hidden" name="tender_id" value="{{ $tender->id }}">
            <input type="hidden" name="user_id" value="{{ auth()->id() }}">

            <div class="modal-header">
                <h5 class="modal-title" id="createPonudaModalLabel">Novi Upit</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="poslovni_partner_id_new" class="form-label">Poslovni partner</label>
                        <input type="hidden" name="poslovni_partner_id" id="poslovni_partner_id_new" value="" required>
                        <input type="text" id="poslovniPartnerSearchNew" class="form-control" autocomplete="off" placeholder="Pretraži poslovnog partnera">
                        <ul id="partnerResultsNew" class="list-group position-absolute mt-1 w-100" style="z-index: 1056;"></ul>
                        <div id="selectedPartnerNew" class="mt-2"></div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Grupa radova</label>
                        <input type="text" id="grupaRadovaSearchNew" class="form-control" autocomplete="off" placeholder="Pretraži grupu radova">
                        <ul id="grupaRadovaResultsNew" class="list-group position-absolute mt-1 w-100" style="z-index: 1056;"></ul>
                        <div id="selectedGrupeNew" class="mt-2 d-flex flex-wrap gap-2"></div>
                        <div id="grupeHiddenWrapperNew"></div>
                        <div class="form-text">Možeš dodati više grupa. Vrsta/pozicija se pretražuje po “primarnoj” grupi (prvoj dodatoj).</div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Vrsta radova</label>
                        <input type="text" id="vrstaRadovaSearchNew" class="form-control" autocomplete="off" placeholder="Pretraži vrstu radova" disabled>
                        <ul id="vrstaRadovaResultsNew" class="list-group position-absolute mt-1 w-100" style="z-index: 1056;"></ul>
                        <div id="selectedVrsteNew" class="mt-2 d-flex flex-wrap gap-2"></div>
                        <div id="vrsteHiddenWrapperNew"></div>
                        <div class="form-text">Možeš dodati više vrsta radova.</div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Pozicija radova</label>
                        <input type="text" id="pozicijaRadovaSearchNew" class="form-control" autocomplete="off" placeholder="Pretraži poziciju radova" disabled>
                        <ul id="pozicijaRadovaResultsNew" class="list-group position-absolute mt-1 w-100" style="z-index: 1056;"></ul>
                        <div id="selectedPozicijeNew" class="mt-2 d-flex flex-wrap gap-2"></div>
                        <div id="pozicijeHiddenWrapperNew"></div>
                        <div class="form-text">Možeš dodati više pozicija radova.</div>
                    </div>

                    <div class="col-12">
                        <label class="form-label">Tip ponude</label>
                        <div class="d-flex gap-4 flex-wrap">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="materijal" id="materijal_new" value="1">
                                <label class="form-check-label" for="materijal_new">Materijal</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="radimaterijal" id="radimaterijal_new" value="1">
                                <label class="form-check-label" for="radimaterijal_new">Rad i materijal</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="rad" id="rad_new" value="1">
                                <label class="form-check-label" for="rad_new">Rad / usluge</label>
                            </div>
                        </div>
                    </div>

                    <!-- <div class="col-md-6">
                        <label for="valuta_placanja_new" class="form-label">Valuta plaćanja</label>
                        <select name="valuta_placanja" id="valuta_placanja_new" class="form-select">
                            <option value="RSD" selected>RSD</option>
                            <option value="EUR">EUR</option>
                            <option value="USD">USD</option>
                        </select>
                    </div> -->
                    <!-- 
                    <div class="col-md-6">
                        <label for="datum_slanja_ponude_new" class="form-label">Datum slanja ponude</label>
                        <input type="date" name="datum_slanja_ponude" id="datum_slanja_ponude_new" class="form-control">
                    </div> -->

                    <!-- <div class="col-md-6">
                        <label for="vrednost_radova_new" class="form-label">Vrednost radova</label>
                        <input type="number" name="vrednost_radova" id="vrednost_radova_new" class="form-control" step="0.01">
                    </div> -->
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-dark btn-sm" data-bs-dismiss="modal">Zatvori</button>
                <button type="submit" class="btn btn-outline-dark btn-sm">Sačuvaj ponudu</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Autocomplete (Nova stavka) - reuse /ajax endpoints
    const modal = document.getElementById('createPonudaModal');
    if (!modal) return;

    const partnerInput = document.getElementById('poslovniPartnerSearchNew');
    const partnerResults = document.getElementById('partnerResultsNew');
    const partnerHiddenId = document.getElementById('poslovni_partner_id_new');
    const selectedPartnerContainer = document.getElementById('selectedPartnerNew');
    let tPartner = null;

    const grupaInput = document.getElementById('grupaRadovaSearchNew');
    const grupaResults = document.getElementById('grupaRadovaResultsNew');
    const selectedGrupeContainer = document.getElementById('selectedGrupeNew');
    const grupeHiddenWrapper = document.getElementById('grupeHiddenWrapperNew');

    const vrstaInput = document.getElementById('vrstaRadovaSearchNew');
    const vrstaResults = document.getElementById('vrstaRadovaResultsNew');
    const selectedVrsteContainer = document.getElementById('selectedVrsteNew');
    const vrsteHiddenWrapper = document.getElementById('vrsteHiddenWrapperNew');

    const pozInput = document.getElementById('pozicijaRadovaSearchNew');
    const pozResults = document.getElementById('pozicijaRadovaResultsNew');
    const selectedPozContainer = document.getElementById('selectedPozicijeNew');
    const pozHiddenWrapper = document.getElementById('pozicijeHiddenWrapperNew');

    let selectedGrupe = []; // [{id, label}]
    let selectedVrste = []; // [{id, label}]
    let selectedPozicije = []; // [{id, label}]

    let tGrupa = null, tVrsta = null, tPoz = null;

    function primaryGrupaId() {
        return selectedGrupe[0]?.id || null;
    }

    function renderHidden() {
        grupeHiddenWrapper.innerHTML = selectedGrupe.map(g => `<input type="hidden" name="grupe_radova_id[]" value="${g.id}">`).join('');
        vrsteHiddenWrapper.innerHTML = selectedVrste.map(v => `<input type="hidden" name="vrste_radova_id[]" value="${v.id}">`).join('');
        pozHiddenWrapper.innerHTML = selectedPozicije.map(p => `<input type="hidden" name="pozicije_radova_id[]" value="${p.id}">`).join('');
    }

    function tag(label, onRemove) {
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

    function clearVrstePozicije() {
        selectedVrste = [];
        selectedPozicije = [];
        selectedVrsteContainer.innerHTML = '';
        selectedPozContainer.innerHTML = '';
        vrsteHiddenWrapper.innerHTML = '';
        pozHiddenWrapper.innerHTML = '';
        vrstaInput.value = '';
        pozInput.value = '';
        vrstaResults.innerHTML = '';
        pozResults.innerHTML = '';
        pozInput.disabled = true;
    }

    function updateEnableStates() {
        vrstaInput.disabled = !selectedGrupe.length;
        if (!selectedVrste.length) pozInput.disabled = true;
    }

    // ===== Partner (single) =====
    partnerInput.addEventListener('input', function() {
        const q = this.value.trim();
        clearTimeout(tPartner);
        partnerResults.innerHTML = '';
        partnerHiddenId.value = '';
        selectedPartnerContainer.innerHTML = '';
        if (q.length < 2) return;

        tPartner = setTimeout(() => {
            fetch('{{ route("partners.search") }}?q=' + encodeURIComponent(q))
                .then(r => r.json())
                .then(data => {
                    partnerResults.innerHTML = '';
                    if (!data || !data.length) {
                        partnerResults.innerHTML = '<li class="list-group-item">Nema rezultata</li>';
                        return;
                    }
                    data.forEach(p => {
                        const li = document.createElement('li');
                        li.className = 'list-group-item list-group-item-action';
                        li.textContent = p.naziv;
                        li.addEventListener('click', () => {
                            partnerInput.value = p.naziv;
                            partnerHiddenId.value = String(p.id);
                            partnerResults.innerHTML = '';
                            selectedPartnerContainer.innerHTML = '';
                            selectedPartnerContainer.appendChild(tag(p.naziv, () => {
                                partnerInput.value = '';
                                partnerHiddenId.value = '';
                                selectedPartnerContainer.innerHTML = '';
                            }));
                        });
                        partnerResults.appendChild(li);
                    });
                });
        }, 250);
    });

    // ===== Grupa =====
    grupaInput.addEventListener('input', function() {
        const q = this.value.trim();
        clearTimeout(tGrupa);
        grupaResults.innerHTML = '';
        if (q.length < 1) return;
        tGrupa = setTimeout(() => {
            fetch('/ajax/search-grupa?q=' + encodeURIComponent(q))
                .then(r => r.json())
                .then(data => {
                    grupaResults.innerHTML = '';
                    if (!data || !data.length) {
                        grupaResults.innerHTML = '<li class="list-group-item">Nema rezultata</li>';
                        return;
                    }
                    data.forEach(g => {
                        const li = document.createElement('li');
                        li.className = 'list-group-item list-group-item-action';
                        li.textContent = (g.sifra ? (g.sifra + ' - ') : '') + g.naziv;
                        li.addEventListener('click', () => {
                            if (selectedGrupe.find(x => String(x.id) === String(g.id))) return;
                            const wasEmpty = selectedGrupe.length === 0;
                            selectedGrupe.push({ id: String(g.id), label: li.textContent });
                            selectedGrupeContainer.appendChild(tag(li.textContent, () => {
                                selectedGrupe = selectedGrupe.filter(x => x.id !== String(g.id));
                                // if primary group removed (first), clear dependent selections
                                if (wasEmpty || String(primaryGrupaId()) === String(g.id)) {
                                    clearVrstePozicije();
                                }
                                renderHidden();
                                updateEnableStates();
                                li.parentElement?.remove();
                                // remove current tag
                                selectedGrupeContainer.innerHTML = '';
                                selectedGrupe.forEach(x => selectedGrupeContainer.appendChild(tag(x.label, () => {
                                    selectedGrupe = selectedGrupe.filter(y => y.id !== x.id);
                                    clearVrstePozicije();
                                    renderHidden();
                                    updateEnableStates();
                                    selectedGrupeContainer.innerHTML = '';
                                    selectedGrupe.forEach(z => selectedGrupeContainer.appendChild(tag(z.label, () => {})));
                                })));
                            }));

                            grupaInput.value = '';
                            grupaResults.innerHTML = '';
                            if (wasEmpty) {
                                clearVrstePozicije();
                            }
                            renderHidden();
                            updateEnableStates();
                        });
                        grupaResults.appendChild(li);
                    });
                });
        }, 250);
    });

    // ===== Vrsta (po primarnoj grupi) =====
    vrstaInput.addEventListener('input', function() {
        const q = this.value.trim();
        clearTimeout(tVrsta);
        vrstaResults.innerHTML = '';
        if (!selectedGrupe.length || q.length < 1) return;
        tVrsta = setTimeout(() => {
            // fetch vrste for ALL selected groups, merge results
            const reqs = selectedGrupe.map(g =>
                fetch('/ajax/vrste-radova/' + encodeURIComponent(g.id) + '?q=' + encodeURIComponent(q))
                    .then(r => r.json())
                    .catch(() => [])
            );
            Promise.all(reqs).then(groupResults => {
                const map = new Map();
                groupResults.flat().forEach(v => {
                    if (!v || v.id == null) return;
                    map.set(String(v.id), v);
                });
                const data = Array.from(map.values());
                vrstaResults.innerHTML = '';
                if (!data.length) {
                    vrstaResults.innerHTML = '<li class="list-group-item">Nema rezultata</li>';
                    return;
                }
                data.forEach(v => {
                        const li = document.createElement('li');
                        li.className = 'list-group-item list-group-item-action';
                        li.textContent = (v.sifra ? (v.sifra + ' - ') : '') + v.naziv;
                        li.addEventListener('click', () => {
                            if (selectedVrste.find(x => String(x.id) === String(v.id))) return;
                            selectedVrste.push({ id: String(v.id), label: li.textContent });
                            selectedVrsteContainer.appendChild(tag(li.textContent, () => {
                                selectedVrste = selectedVrste.filter(x => x.id !== String(v.id));
                                // if no vrste left, clear pozicije
                                if (!selectedVrste.length) {
                                    selectedPozicije = [];
                                    selectedPozContainer.innerHTML = '';
                                    pozHiddenWrapper.innerHTML = '';
                                    pozInput.disabled = true;
                                }
                                renderHidden();
                                updateEnableStates();
                            }));
                            vrstaInput.value = '';
                            vrstaResults.innerHTML = '';
                            pozInput.disabled = false;
                            renderHidden();
                        });
                        vrstaResults.appendChild(li);
                });
            });
        }, 250);
    });

    // ===== Pozicija (zbir pozicija za SVE selektovane vrste) =====
    pozInput.addEventListener('input', function() {
        const q = this.value.trim();
        clearTimeout(tPoz);
        pozResults.innerHTML = '';
        if (!selectedVrste.length || q.length < 1) return;
        tPoz = setTimeout(() => {
            const reqs = selectedVrste.map(v =>
                fetch('/ajax/pozicije-radova/' + encodeURIComponent(v.id))
                    .then(r => r.json())
                    .catch(() => [])
            );
            Promise.all(reqs).then(vrstaResultsArr => {
                const map = new Map();
                vrstaResultsArr.flat().forEach(p => {
                    if (!p || p.id == null) return;
                    map.set(String(p.id), p);
                });
                // local filter by query (controller doesn't accept q)
                const data = Array.from(map.values()).filter(p => {
                    const txt = ((p.sifra || '') + ' ' + (p.naziv || '')).toLowerCase();
                    return txt.includes(q.toLowerCase());
                });
                pozResults.innerHTML = '';
                if (!data.length) {
                    pozResults.innerHTML = '<li class="list-group-item">Nema rezultata</li>';
                    return;
                }
                data.forEach(p => {
                        const li = document.createElement('li');
                        li.className = 'list-group-item list-group-item-action';
                        li.textContent = (p.sifra ? (p.sifra + ' - ') : '') + p.naziv;
                        li.addEventListener('click', () => {
                            if (selectedPozicije.find(x => String(x.id) === String(p.id))) return;
                            selectedPozicije.push({ id: String(p.id), label: li.textContent });
                            selectedPozContainer.appendChild(tag(li.textContent, () => {
                                selectedPozicije = selectedPozicije.filter(x => x.id !== String(p.id));
                                renderHidden();
                            }));
                            pozInput.value = '';
                            pozResults.innerHTML = '';
                            renderHidden();
                        });
                        pozResults.appendChild(li);
                });
            });
        }, 250);
    });

    // Close dropdowns
    document.addEventListener('click', function(e) {
        if (!e.target.closest('#poslovniPartnerSearchNew')) partnerResults.innerHTML = '';
        if (!e.target.closest('#grupaRadovaSearchNew')) grupaResults.innerHTML = '';
        if (!e.target.closest('#vrstaRadovaSearchNew')) vrstaResults.innerHTML = '';
        if (!e.target.closest('#pozicijaRadovaSearchNew')) pozResults.innerHTML = '';
    });

    // On modal open, reset state
    modal.addEventListener('show.bs.modal', function() {
        partnerInput.value = '';
        partnerHiddenId.value = '';
        partnerResults.innerHTML = '';
        selectedPartnerContainer.innerHTML = '';
        selectedGrupe = [];
        selectedVrste = [];
        selectedPozicije = [];
        selectedGrupeContainer.innerHTML = '';
        selectedVrsteContainer.innerHTML = '';
        selectedPozContainer.innerHTML = '';
        grupeHiddenWrapper.innerHTML = '';
        vrsteHiddenWrapper.innerHTML = '';
        pozHiddenWrapper.innerHTML = '';
        grupaInput.value = '';
        vrstaInput.value = '';
        pozInput.value = '';
        grupaResults.innerHTML = '';
        vrstaResults.innerHTML = '';
        pozResults.innerHTML = '';
        vrstaInput.disabled = true;
        pozInput.disabled = true;
    });
});
</script>