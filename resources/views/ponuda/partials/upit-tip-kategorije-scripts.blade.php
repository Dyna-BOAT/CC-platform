<script>
window.syncUpitTipKategorijeBlocks = function () {
    const form = document.getElementById('globalUpitSendForm') || document.querySelector('form[action*="posalji-upit"]');
    if (!form) return;

    const materijal = form.querySelector('.upit-tip-materijal');
    const radimaterijal = form.querySelector('.upit-tip-radimaterijal');
    const rad = form.querySelector('.upit-tip-rad');
    const radoviBlock = document.getElementById('upitRadoviBlock');
    const materijaliBlock = document.getElementById('upitMaterijaliBlock');
    const tipError = document.getElementById('upitTipError');

    const showMaterijali = !!(materijal?.checked || radimaterijal?.checked);
    const showRadovi = !!(rad?.checked || radimaterijal?.checked);
    const anyChecked = !!(materijal?.checked || radimaterijal?.checked || rad?.checked);

    if (radoviBlock) {
        radoviBlock.classList.toggle('d-none', !showRadovi);
    }
    if (materijaliBlock) {
        materijaliBlock.classList.toggle('d-none', !showMaterijali);
    }
    if (tipError) {
        tipError.classList.toggle('d-none', anyChecked);
    }

    form.querySelectorAll('.upit-tip-option').forEach(label => {
        const input = label.querySelector('input[type="checkbox"]');
        label.classList.toggle('border-primary', !!input?.checked);
        label.classList.toggle('bg-white', !!input?.checked);
    });
};

window.initUpitMaterijalAutocomplete = function () {
    const input = document.getElementById('materijalSearch');
    const results = document.getElementById('materijalResults');
    const selected = document.getElementById('selectedMaterijali');
    const hidden = document.getElementById('materijaliHiddenWrapper');
    const block = document.getElementById('upitMaterijaliBlock');

    if (!input || !results || !selected || !hidden || !block) return;
    if (input.dataset.autocompleteBound === '1') return;
    input.dataset.autocompleteBound = '1';

    let selectedItems = [];
    let timer = null;

    // Seed iz postojećih (npr. resend prefill)
    hidden.querySelectorAll('input[name="materijali_nazivi[]"]').forEach((el, i) => {
        const naziv = (el.value || '').trim();
        if (!naziv) return;
        const planEl = hidden.querySelectorAll('input[name="materijali_plan_nabavka_id[]"]')[i];
        selectedItems.push({
            naziv,
            plan_nabavka_id: planEl?.value || null,
        });
    });

    function renderHidden() {
        hidden.innerHTML = '';
        selectedItems.forEach(item => {
            const n = document.createElement('input');
            n.type = 'hidden';
            n.name = 'materijali_nazivi[]';
            n.value = item.naziv;
            n.dataset.naziv = item.naziv;
            hidden.appendChild(n);

            const p = document.createElement('input');
            p.type = 'hidden';
            p.name = 'materijali_plan_nabavka_id[]';
            p.value = item.plan_nabavka_id || '';
            p.dataset.naziv = item.naziv;
            hidden.appendChild(p);
        });
    }

    function addMaterijal(item) {
        const naziv = (item.naziv || '').trim();
        if (!naziv) return;
        if (selectedItems.some(s => s.naziv.toLowerCase() === naziv.toLowerCase())) return;

        selectedItems.push({
            naziv,
            plan_nabavka_id: item.plan_nabavka_id || null,
        });

        const tag = document.createElement('span');
        tag.className = 'badge bg-info text-dark d-inline-flex align-items-center gap-1';
        tag.dataset.naziv = naziv;
        tag.innerHTML = naziv + ' <button type="button" class="btn-close btn-close-white btn-sm" aria-label="Ukloni"></button>';
        tag.querySelector('button').addEventListener('click', () => {
            selectedItems = selectedItems.filter(s => s.naziv !== naziv);
            tag.remove();
            renderHidden();
        });
        selected.appendChild(tag);
        renderHidden();
        input.value = '';
        results.innerHTML = '';
    }

    // Sync uklanjanja prefill tagova sa selectedItems
    selected.addEventListener('click', function (e) {
        const btn = e.target.closest('.js-resend-materijal .btn-close');
        if (!btn) return;
        const tag = btn.closest('.js-resend-materijal');
        const naziv = tag?.dataset?.naziv;
        if (naziv) {
            selectedItems = selectedItems.filter(s => s.naziv !== naziv);
            renderHidden();
            tag.remove();
        }
    });

    input.addEventListener('input', function () {
        const q = this.value.trim();
        clearTimeout(timer);
        results.innerHTML = '';
        if (q.length < 1) return;

        const projectId = block.dataset.projectId || '';
        timer = setTimeout(() => {
            const url = @json(route('ajax.search-materijal')) + '?q=' + encodeURIComponent(q)
                + (projectId ? '&project_id=' + encodeURIComponent(projectId) : '');
            fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
                .then(r => r.json())
                .then(data => {
                    results.innerHTML = '';
                    (data || []).forEach(item => {
                        const li = document.createElement('li');
                        li.className = 'list-group-item list-group-item-action';
                        li.textContent = item.label || item.naziv;
                        li.addEventListener('click', () => addMaterijal(item));
                        results.appendChild(li);
                    });
                    if (!data?.length) {
                        results.innerHTML = '<li class="list-group-item text-muted small">Nema rezultata — Enter za slobodan unos</li>';
                    }
                });
        }, 250);
    });

    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            const q = this.value.trim();
            if (q) addMaterijal({ naziv: q, plan_nabavka_id: null });
        }
    });

    document.addEventListener('click', function (e) {
        if (!e.target.closest('#materijalSearch') && !e.target.closest('#materijalResults')) {
            results.innerHTML = '';
        }
    });
};

window.initUpitTipKategorijeToggle = function () {
    const form = document.getElementById('globalUpitSendForm') || document.querySelector('form[action*="posalji-upit"]');
    if (!form || form.dataset.upitTipBound === '1') return;
    form.dataset.upitTipBound = '1';

    const tipInputs = form.querySelectorAll('.upit-tip-materijal, .upit-tip-radimaterijal, .upit-tip-rad');

    tipInputs.forEach(cb => {
        cb.addEventListener('change', function () {
            if (this.checked) {
                tipInputs.forEach(other => {
                    if (other !== this) other.checked = false;
                });
            }
            window.syncUpitTipKategorijeBlocks();
        });
    });

    form.addEventListener('submit', function (e) {
        const anyChecked = Array.from(tipInputs).some(cb => cb.checked);
        const tipError = document.getElementById('upitTipError');
        if (!anyChecked) {
            e.preventDefault();
            if (tipError) tipError.classList.remove('d-none');
            form.querySelector('.upit-tip-checkboxes')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    });

    window.syncUpitTipKategorijeBlocks();
    window.initUpitMaterijalAutocomplete();
};
</script>
