<script>
window.initRadoviAutocomplete = function () {
    if (!$('#grupaRadovaSearch').length) return;

    let selectedGrupa = null;
    let selectedVrste = [];
    let selectedPozicije = [];

    function notifyUpitKategorijeChanged() {
        $(document).trigger('upit:kategorije-changed');
    }

    const grupaInput = $('#grupaRadovaSearch');
    const grupaResults = $('#grupaRadovaResults');
    const selectedGrupeContainer = $('#selectedGrupe');
    const grupaHiddenWrapper = $('#grupaHiddenWrapper');

    const vrstaInput = $('#vrstaRadovaSearch');
    const vrstaResults = $('#vrstaRadovaResults');
    const selectedVrsteContainer = $('#selectedVrste');
    const vrstaHiddenWrapper = $('#vrstaHiddenWrapper');

    const pozicijaInput = $('#pozicijaRadovaSearch');
    const pozicijaResults = $('#pozicijaRadovaResults');
    const selectedPozicijeContainer = $('#selectedPozicije');
    const pozicijaHiddenWrapper = $('#pozicijaHiddenWrapper');

    // Prefill (resend): seed state iz postojećih tagova
    const prefillGrupaInput = selectedGrupeContainer.find('input[name="grupa_radova_id"]').first();
    if (prefillGrupaInput.length) {
        selectedGrupa = {
            id: prefillGrupaInput.val(),
            naziv: selectedGrupeContainer.find('.btn').first().clone().children().remove().end().text().trim(),
        };
        vrstaInput.prop('disabled', false);
    }
    selectedVrsteContainer.find('input[name="vrste_radova_id[]"]').each(function () {
        const id = $(this).val();
        const naziv = $(this).closest('.btn').clone().children().remove().end().text().trim();
        if (id) selectedVrste.push({ id, naziv });
    });
    if (selectedVrste.length) {
        pozicijaInput.prop('disabled', false);
    }
    selectedPozicijeContainer.find('input[name="pozicije_radova_id[]"]').each(function () {
        const id = $(this).val();
        const naziv = $(this).closest('.btn').clone().children().remove().end().text().trim();
        if (id) selectedPozicije.push({ id, naziv });
    });

    // ===== Grupa radova =====
    grupaInput.on('input', function(){
        let query = $(this).val();
        grupaResults.empty();
        if(query.length < 1) return;

        $.getJSON('/ajax/search-grupa?q=' + query, function(data){
            grupaResults.empty();
            if(!data.length){
                grupaResults.html('<li class="list-group-item">Nema rezultata</li>');
                return;
            }
            data.forEach(g => {
                grupaResults.append(`<li class="list-group-item list-group-item-action" data-id="${g.id}">${g.sifra} - ${g.naziv}</li>`);
            });
        });
    });

    // ===== Grupa radova =====
grupaResults.on('click', 'li', function(){
    let id = $(this).data('id');
    let naziv = $(this).text();

    selectedGrupa = {id, naziv};

    // Kreiraj tag sa hidden inputom
    selectedGrupeContainer.html(`
        <div class="btn btn-sm btn-secondary d-flex justify-content-between align-items-center">
            ${naziv} <button type="button" class="btn-close btn-close-white btn-sm ms-1"></button>
            <input type="hidden" name="grupa_radova_id" value="${id}">
        </div>
    `);

    // Enable vrsta
    vrstaInput.prop('disabled', false).val('');
    vrstaResults.empty();
    selectedVrste = [];
    vrstaHiddenWrapper.empty();

    pozicijaInput.prop('disabled', true).val('');
    pozicijaResults.empty();
    selectedPozicije = [];
    pozicijaHiddenWrapper.empty();

    grupaResults.empty();
    notifyUpitKategorijeChanged();
});

    selectedGrupeContainer.on('click', '.btn-close', function(){
        selectedGrupa = null;
        selectedGrupeContainer.empty();
        grupaHiddenWrapper.empty();

        vrstaInput.prop('disabled', true).val('');
        vrstaResults.empty();
        selectedVrste = [];
        vrstaHiddenWrapper.empty();

        pozicijaInput.prop('disabled', true).val('');
        pozicijaResults.empty();
        selectedPozicije = [];
        pozicijaHiddenWrapper.empty();
        notifyUpitKategorijeChanged();
    });

    // ===== Vrsta radova =====
    vrstaInput.on('input', function(){
        let query = $(this).val();
        vrstaResults.empty();
        if(!selectedGrupa || query.length < 1) return;

        $.getJSON(`/ajax/vrste-radova/${selectedGrupa.id}?q=` + query, function(data){
            vrstaResults.empty();
            if(!data.length){
                vrstaResults.html('<li class="list-group-item">Nema rezultata</li>');
                return;
            }
            data.forEach(v => {
                vrstaResults.append(`<li class="list-group-item list-group-item-action" data-id="${v.id}">${v.sifra} - ${v.naziv}</li>`);
            });
        });
    });

    vrstaResults.on('click', 'li', function(){
        let id = $(this).data('id');
        let naziv = $(this).text();
        if(selectedVrste.find(v => v.id === id)) return;

        selectedVrste.push({id, naziv});

        // Kreiraj tag sa hidden input
        let tag = $(`
            <div class="btn btn-sm btn-secondary d-flex justify-content-between align-items-center">
                ${naziv} <button type="button" class="btn-close btn-close-white btn-sm ms-1"></button>
                <input type="hidden" name="vrste_radova_id[]" value="${id}">
            </div>
        `);
        selectedVrsteContainer.append(tag);

        vrstaInput.val('');
        vrstaResults.empty();

        // Enable pozicija
        pozicijaInput.prop('disabled', false).val('');
        pozicijaResults.empty();
        selectedPozicije = [];
        pozicijaHiddenWrapper.empty();
        notifyUpitKategorijeChanged();
    });

    selectedVrsteContainer.on('click', '.btn-close', function(){
        $(this).parent().remove();
        let input = $(this).siblings('input[type=hidden]').val();
        selectedVrste = selectedVrste.filter(v => v.id != input);
        // Ako nema više vrsta, disable pozicija
        if(selectedVrste.length === 0){
            pozicijaInput.prop('disabled', true).val('');
            pozicijaResults.empty();
            selectedPozicije = [];
            pozicijaHiddenWrapper.empty();
        }
        notifyUpitKategorijeChanged();
    });

    // ===== Pozicija radova =====
    pozicijaInput.on('input', function(){
        let query = $(this).val();
        pozicijaResults.empty();
        if(!selectedVrste.length || query.length < 1) return;

        const requests = selectedVrste.map(v =>
            fetch(`/ajax/pozicije-radova/${encodeURIComponent(v.id)}`)
                .then(r => r.ok ? r.json() : [])
                .catch(() => [])
        );

        Promise.all(requests).then(results => {
            const seen = new Set();
            const all = [];
            results.flat().forEach(p => {
                if (!p || p.id == null || seen.has(p.id)) return;
                seen.add(p.id);
                all.push(p);
            });

            const q = query.toLowerCase();
            const filtered = all.filter(p => {
                const text = `${p.sifra || ''} ${p.naziv || ''}`.toLowerCase();
                return text.includes(q);
            });

            pozicijaResults.empty();
            if(!filtered.length){
                pozicijaResults.html('<li class="list-group-item">Nema rezultata</li>');
                return;
            }
            filtered.forEach(p => {
                pozicijaResults.append(`<li class="list-group-item list-group-item-action" data-id="${p.id}">${p.sifra} - ${p.naziv}</li>`);
            });
        });
    });

    pozicijaResults.on('click', 'li', function(){
        let id = $(this).data('id');
        let naziv = $(this).text();
        if(selectedPozicije.find(p=>p.id===id)) return;

        selectedPozicije.push({id, naziv});

        let tag = $(`
            <div class="btn btn-sm btn-secondary d-flex justify-content-between align-items-center">
                ${naziv} <button type="button" class="btn-close btn-close-white btn-sm ms-1"></button>
                <input type="hidden" name="pozicije_radova_id[]" value="${id}">
            </div>
        `);
        selectedPozicijeContainer.append(tag);

        pozicijaInput.val('');
        pozicijaResults.empty();
        notifyUpitKategorijeChanged();
    });

    selectedPozicijeContainer.on('click', '.btn-close', function(){
        $(this).parent().remove();
        let input = $(this).siblings('input[type=hidden]').val();
        selectedPozicije = selectedPozicije.filter(p=>p.id!=input);
        notifyUpitKategorijeChanged();
    });

    function escHtml(s) {
        return String(s ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;');
    }

    function setGrupaFromSearch(id, naziv) {
        selectedGrupa = { id: String(id), naziv: naziv };
        selectedGrupeContainer.html(`
            <div class="btn btn-sm btn-secondary d-flex justify-content-between align-items-center">
                ${escHtml(naziv)} <button type="button" class="btn-close btn-close-white btn-sm ms-1"></button>
                <input type="hidden" name="grupa_radova_id" value="${escHtml(id)}">
            </div>
        `);
        vrstaInput.prop('disabled', false);
    }

    function addVrstaFromSearch(id, naziv) {
        id = String(id);
        if (selectedVrste.find(v => String(v.id) === id)) return;
        selectedVrste.push({ id, naziv });
        selectedVrsteContainer.append(`
            <div class="btn btn-sm btn-secondary d-flex justify-content-between align-items-center mb-1">
                ${escHtml(naziv)} <button type="button" class="btn-close btn-close-white btn-sm ms-1"></button>
                <input type="hidden" name="vrste_radova_id[]" value="${escHtml(id)}">
            </div>
        `);
        pozicijaInput.prop('disabled', false);
    }

    function addPozicijaFromSearch(id, naziv) {
        id = String(id);
        if (selectedPozicije.find(p => String(p.id) === id)) return;
        selectedPozicije.push({ id, naziv });
        selectedPozicijeContainer.append(`
            <div class="btn btn-sm btn-secondary d-flex justify-content-between align-items-center mb-1">
                ${escHtml(naziv)} <button type="button" class="btn-close btn-close-white btn-sm ms-1"></button>
                <input type="hidden" name="pozicije_radova_id[]" value="${escHtml(id)}">
            </div>
        `);
    }

    function partsFromLabel(label) {
        return String(label || '').split(' › ').map(function (s) { return s.trim(); }).filter(Boolean);
    }

    const katInput = $('#upitKategorijaSearch');
    const katResults = $('#upitKategorijaResults');
    let katTimer = null;
    katInput.on('input', function () {
        const q = $(this).val().trim();
        clearTimeout(katTimer);
        katResults.empty();
        if (q.length < 1) return;
        katTimer = setTimeout(function () {
            $.getJSON(@json(route('ajax.search-kategorije')) + '?q=' + encodeURIComponent(q), function (data) {
                katResults.empty();
                if (!data || !data.length) {
                    katResults.html('<li class="list-group-item text-muted small">Nema rezultata</li>');
                    return;
                }
                data.forEach(function (item) {
                    const typeLabel = item.type
                        ? String(item.type).charAt(0).toUpperCase() + String(item.type).slice(1)
                        : '';
                    const li = $('<li class="list-group-item list-group-item-action py-1" style="cursor:pointer;"></li>');
                    li.append($('<div class="fw-semibold"></div>').text(item.label || ''));
                    if (typeLabel) {
                        li.append($('<div class="small text-muted"></div>').text(typeLabel));
                    }
                    li.on('mousedown', function (e) {
                        e.preventDefault();
                        const parts = partsFromLabel(item.label);
                        if (item.grupa_radova_id) {
                            setGrupaFromSearch(item.grupa_radova_id, parts[0] || 'Grupa');
                        }
                        if (item.vrsta_radova_id) {
                            addVrstaFromSearch(item.vrsta_radova_id, parts[1] || parts[0] || 'Vrsta');
                        }
                        if (item.pozicija_radova_id) {
                            addPozicijaFromSearch(item.pozicija_radova_id, parts[2] || parts[parts.length - 1] || 'Pozicija');
                        }
                        katInput.val(item.label || '');
                        katResults.empty();
                        notifyUpitKategorijeChanged();
                    });
                    katResults.append(li);
                });
            });
        }, 250);
    });
    $(document).on('mousedown', function (e) {
        if (!$(e.target).closest('#upitKategorijaSearch, #upitKategorijaResults').length) {
            katResults.empty();
        }
    });

    if (selectedGrupa || selectedVrste.length || selectedPozicije.length) {
        notifyUpitKategorijeChanged();
    }

};

$(document).ready(function () {
    window.initRadoviAutocomplete();
});
</script>