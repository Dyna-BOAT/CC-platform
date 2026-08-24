<div class="modal fade" id="predmerKategorijeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title">Nastavi obradu — predmer → kategorije</h5>
                    <div class="small text-muted" id="predmerKategorijeDocLabel">Poveži Excel pozicije sa kategorijama radova</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body" id="predmerKategorijeBody">
                <div class="text-muted">Učitavanje…</div>
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var modalEl = document.getElementById('predmerKategorijeModal');
    if (!modalEl || !window.bootstrap) return;
    var modal = new bootstrap.Modal(modalEl);
    var body = document.getElementById('predmerKategorijeBody');
    var label = document.getElementById('predmerKategorijeDocLabel');

    document.querySelectorAll('.btn-nastavi-obradu').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var url = this.getAttribute('data-url') || '';
            var name = this.getAttribute('data-doc-name') || '';
            if (label) label.textContent = name ? ('Dokument: ' + name) : 'Poveži Excel pozicije sa kategorijama radova';
            if (body) body.innerHTML = '<div class="text-muted">Učitavanje…</div>';
            modal.show();
            if (!url) {
                if (body) body.innerHTML = '<div class="alert alert-warning mb-0">Nema projekta za ovaj tender, pa predmer nije moguće otvoriti.</div>';
                return;
            }
            fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) {
                    if (!r.ok) throw new Error('Učitavanje nije uspelo.');
                    return r.text();
                })
                .then(function (html) {
                    if (body) body.innerHTML = html;
                    var scripts = body ? body.querySelectorAll('script') : [];
                    scripts.forEach(function (old) {
                        var s = document.createElement('script');
                        s.textContent = old.textContent;
                        old.replaceWith(s);
                    });
                })
                .catch(function (e) {
                    if (body) body.innerHTML = '<div class="alert alert-danger mb-0">' + (e.message || 'Greška') + '</div>';
                });
        });
    });
});
</script>
