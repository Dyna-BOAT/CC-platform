<div class="modal fade" id="pregledDokumentaModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form method="POST" id="pregledDokumentaForm" class="modal-content">
            @csrf
            <div class="modal-header">
                <div>
                    <h5 class="modal-title">Napomena i status obrade</h5>
                    <div class="small text-muted" id="pregledDokumentaDoc">—</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">
                    Svako ko obrađuje dokument unosi <strong>svoju</strong> napomenu i status.
                    Vidi se ko je šta uneo. <strong>Potpis se dodaje tek na kraju</strong>.
                </p>
                <div id="pregledDokumentaLista" class="mb-3"></div>
                <label class="form-label fw-semibold">Tvoj status</label>
                <div class="d-flex flex-wrap gap-3 mb-3">
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="status" id="pregledStatusSaglasan" value="saglasan" required>
                        <label class="form-check-label" for="pregledStatusSaglasan">Saglasan</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="status" id="pregledStatusRevizija" value="revizija">
                        <label class="form-check-label" for="pregledStatusRevizija">Za reviziju</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="status" id="pregledStatusOdbijena" value="odbijena">
                        <label class="form-check-label" for="pregledStatusOdbijena">Odbija</label>
                    </div>
                </div>
                <label for="pregledDokumentaNapomena" class="form-label fw-semibold">Napomena</label>
                <textarea name="napomena" id="pregledDokumentaNapomena" class="form-control" rows="4"
                          required maxlength="5000"
                          placeholder="Šta si pregledao/la, šta treba korigovati, zašto si saglasan ili odbijaš…"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Zatvori</button>
                <button type="submit" class="btn btn-primary">Sačuvaj napomenu i status</button>
            </div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var modalEl = document.getElementById('pregledDokumentaModal');
    var form = document.getElementById('pregledDokumentaForm');
    var listaEl = document.getElementById('pregledDokumentaLista');
    var docEl = document.getElementById('pregledDokumentaDoc');
    var napomenaEl = document.getElementById('pregledDokumentaNapomena');
    if (!modalEl || !form || !window.bootstrap) return;
    var modal = new bootstrap.Modal(modalEl);

    function renderLista(items) {
        if (!listaEl) return;
        if (!items || !items.length) {
            listaEl.innerHTML = '<div class="alert alert-light border small mb-0">Još nema unosa. Prvi unosi napomenu i status.</div>';
            return;
        }
        listaEl.innerHTML = items.map(function (p) {
            return '<div class="border rounded p-2 mb-2">'
                + '<div class="d-flex flex-wrap gap-2 align-items-center">'
                + '<span class="badge ' + (p.badge || 'bg-secondary') + '">' + (p.status_label || p.status) + '</span>'
                + '<strong>' + (p.user || '—') + '</strong>'
                + '<span class="small text-muted">' + (p.at || '') + '</span>'
                + '</div>'
                + '<div class="small mt-1" style="white-space:pre-wrap;">' + (p.napomena || '') + '</div>'
                + '</div>';
        }).join('');
    }

    document.querySelectorAll('.btn-pregled-dokumenta').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var url = this.getAttribute('data-url') || '';
            var name = this.getAttribute('data-doc-name') || '';
            var mineStatus = this.getAttribute('data-my-status') || '';
            var mineNote = this.getAttribute('data-my-napomena') || '';
            var items = [];
            try { items = JSON.parse(this.getAttribute('data-pregledi') || '[]'); } catch (e) { items = []; }
            form.action = url;
            if (docEl) docEl.textContent = name;
            if (napomenaEl) napomenaEl.value = mineNote;
            form.querySelectorAll('input[name="status"]').forEach(function (r) {
                r.checked = r.value === mineStatus;
            });
            renderLista(items);
            modal.show();
        });
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var fd = new FormData(form);
        fetch(form.action, {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(function (r) {
            return r.json().then(function (j) { return { ok: r.ok, json: j }; });
        }).then(function (out) {
            if (!out.ok || !out.json || !out.json.success) {
                throw new Error((out.json && (out.json.message || out.json.error)) || 'Čuvanje nije uspelo.');
            }
            window.location.reload();
        }).catch(function (err) {
            alert(err.message || 'Greška.');
        });
    });
});
</script>
