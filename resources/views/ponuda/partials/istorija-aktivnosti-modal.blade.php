{{-- Istorija aktivnosti obrade ponude: modal + JS --}}
<div class="modal fade" id="ponudaIstorijaModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Istorija aktivnosti</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <div id="ponudaIstorijaMeta" class="small text-muted mb-3"></div>
                <div id="ponudaIstorijaList"></div>
            </div>
            <div class="modal-footer">
                <a href="#" id="ponudaIstorijaPageLink" class="btn btn-outline-secondary btn-sm me-auto">Otvori na stranici</a>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    if (window.__ponudaIstorijaInit) return;
    window.__ponudaIstorijaInit = true;

    function escapeHtml(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function renderEntries(entries) {
        if (!entries.length) {
            return '<p class="text-muted mb-0">Još nema zabeleženih aktivnosti za ovu ponudu.</p>';
        }
        return entries.map(function (entry) {
            var comment = entry.comment
                ? '<div class="small mt-2" style="white-space:pre-wrap;"><strong>Komentar:</strong> ' + escapeHtml(entry.comment) + '</div>'
                : '';
            var dokument = entry.dokument
                ? '<div class="small text-muted mt-1">Dokument: ' + escapeHtml(entry.dokument) + '</div>'
                : '';
            var details = Array.isArray(entry.details) && entry.details.length
                ? '<div class="small text-muted mt-1">' + entry.details.map(escapeHtml).join('<br>') + '</div>'
                : '';
            return '<div class="border rounded p-2 mb-2">'
                + '<div class="d-flex justify-content-between flex-wrap gap-1">'
                + '<span class="badge ' + escapeHtml(entry.badge || 'bg-secondary') + '">' + escapeHtml(entry.action_label || entry.action || '') + '</span>'
                + '<span class="small text-muted">' + escapeHtml(entry.at || '') + '</span>'
                + '</div>'
                + '<div class="small mt-1"><strong>' + escapeHtml(entry.user || 'Sistem') + '</strong></div>'
                + dokument + details + comment
                + '</div>';
        }).join('');
    }

    function openIstorija(ponudaId) {
        var modalEl = document.getElementById('ponudaIstorijaModal');
        var meta = document.getElementById('ponudaIstorijaMeta');
        var list = document.getElementById('ponudaIstorijaList');
        var pageLink = document.getElementById('ponudaIstorijaPageLink');
        if (!modalEl || !list) return;

        if (window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
        meta.textContent = 'Učitavam…';
        list.innerHTML = '<div class="text-muted">Učitavam istoriju…</div>';

        var url = @json(url('/saglasnosti-na-ponude')) + '/' + encodeURIComponent(ponudaId) + '/istorija';
        fetch(url, {
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        }).then(function (r) {
            return r.json().then(function (j) { return { ok: r.ok, json: j }; });
        }).then(function (out) {
            if (!out.ok || !out.json || !out.json.ok) {
                list.innerHTML = '<div class="alert alert-warning mb-0">Nije moguće učitati istoriju.</div>';
                meta.textContent = '';
                return;
            }
            var p = out.json.ponuda || {};
            meta.innerHTML = '<strong>' + escapeHtml(p.partner || ('Ponuda #' + ponudaId)) + '</strong>'
                + (p.project ? ' · ' + escapeHtml(p.project) : '')
                + (p.tender ? ' · ' + escapeHtml(p.tender) : '');
            if (pageLink) {
                pageLink.href = out.json.page_url || url;
                pageLink.classList.remove('d-none');
            }
            var banner = out.json.legacy_fallback
                ? '<div class="alert alert-info small py-2">Detaljna istorija se vodi od sada. Ispod su postojeći podaci sa ponude (ko je uneo status i kada).</div>'
                : '';
            list.innerHTML = banner + renderEntries(Array.isArray(out.json.entries) ? out.json.entries : []);
        }).catch(function () {
            meta.textContent = '';
            list.innerHTML = '<div class="alert alert-danger mb-0">Greška pri učitavanju istorije.</div>';
        });
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.btn-ponuda-istorija');
        if (!btn) return;
        e.preventDefault();
        var id = btn.getAttribute('data-ponuda-id');
        if (id) openIstorija(id);
    });
})();
</script>
