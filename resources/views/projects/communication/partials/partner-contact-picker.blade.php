@php
    $pickerId = $pickerId ?? 'partner-mail-contact';
@endphp
<div class="border rounded p-3 mb-3" id="{{ $pickerId }}">
    <div class="fw-semibold mb-1">Kontakt za mail iz poslovnog partnera</div>
    <p class="small text-muted mb-2">Pronađite firmu, pa označite kontakt osobu. Na listu primaoca ulazi njen email sa kartice partnera.</p>
    <form method="POST" action="{{ $storeUrl }}" id="{{ $pickerId }}-form">
        @csrf
        <input type="hidden" name="partner_id" value="" data-partner-id>
        <label class="form-label small text-muted" for="{{ $pickerId }}-q">Firma (naziv, PIB ili OIB)</label>
        <div class="input-group input-group-sm mb-2" style="max-width: 420px;">
            <input type="search" class="form-control" id="{{ $pickerId }}-q" placeholder="Ukucajte bar 2 slova" autocomplete="off" data-q>
            <button class="btn btn-outline-secondary" type="button" data-search>Traži</button>
        </div>
        <div class="list-group mb-3" style="max-width: 520px;" data-results></div>
        <div class="d-none" data-contacts>
            <div class="fw-semibold mb-2" data-firm></div>
            <div class="mb-3" data-list></div>
            <button class="btn btn-primary btn-sm" type="submit">Dodaj na listu za mail</button>
        </div>
    </form>
</div>
<script>
(function () {
    const root = document.getElementById(@json($pickerId));
    if (!root) return;
    const searchUrl = @json($searchUrl);
    const q = root.querySelector('[data-q]');
    const results = root.querySelector('[data-results]');
    const contacts = root.querySelector('[data-contacts]');
    const list = root.querySelector('[data-list]');
    const firm = root.querySelector('[data-firm]');
    const partnerId = root.querySelector('[data-partner-id]');

    function escapeHtml(value) {
        return String(value || '').replace(/[&<>"']/g, function (ch) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
        });
    }

    async function search() {
        const term = (q.value || '').trim();
        results.innerHTML = '';
        contacts.classList.add('d-none');
        partnerId.value = '';
        if (term.length < 2) {
            results.innerHTML = '<div class="small text-muted">Unesite bar 2 slova.</div>';
            return;
        }
        const res = await fetch(searchUrl + '?q=' + encodeURIComponent(term), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await res.json();
        const firme = (data && data.firme) || [];
        if (!firme.length) {
            results.innerHTML = '<div class="small text-muted">Nema firme za tu pretragu.</div>';
            return;
        }
        firme.forEach(function (firma) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'list-group-item list-group-item-action';
            const mesto = [firma.mesto, firma.drzava].filter(Boolean).join(', ');
            btn.textContent = firma.naziv
                + (firma.pib ? ' · ' + window.partnerPoreznaOznaka(firma) + ' ' + firma.pib : '')
                + (mesto ? ' · ' + mesto : '');
            btn.addEventListener('click', function () { showContacts(firma); });
            results.appendChild(btn);
        });
    }

    function showContacts(firma) {
        partnerId.value = String(firma.id || '');
        firm.textContent = firma.naziv || '';
        list.innerHTML = '';
        const rows = Array.isArray(firma.kontakti) ? firma.kontakti : [];
        if (!rows.length) {
            list.innerHTML = '<div class="small text-muted">Ovaj partner nema kontakt osobu. Dodajte je na kartici poslovnog partnera.</div>';
        }
        rows.forEach(function (kontakt) {
            const email = String(kontakt.email || '').trim();
            const id = 'pk-' + @json($pickerId) + '-' + kontakt.id;
            const wrap = document.createElement('label');
            wrap.className = 'd-flex gap-2 align-items-start mb-1';
            wrap.innerHTML = '<input type="checkbox" name="kontakt_ids[]" value="' + escapeHtml(kontakt.id) + '" id="' + id + '"'
                + (email && !kontakt.inactive ? '' : ' disabled') + '>'
                + '<span><span class="fw-semibold">' + escapeHtml(kontakt.ime || 'Kontakt') + '</span>'
                + '<span class="d-block small text-muted">' + escapeHtml(email || 'nema email')
                + (kontakt.pozicija ? ' · ' + escapeHtml(kontakt.pozicija) : '')
                + (kontakt.inactive ? ' · neaktivan' : '') + '</span></span>';
            list.appendChild(wrap);
        });
        contacts.classList.remove('d-none');
    }

    root.querySelector('[data-search]').addEventListener('click', function () { search(); });
    q.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            search();
        }
    });
})();
</script>
