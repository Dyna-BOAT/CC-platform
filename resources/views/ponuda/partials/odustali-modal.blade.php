@if($canMarkOdustali)
<div class="modal fade" id="odustaliModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" id="odustaliForm" class="modal-content">
            @csrf
            <div class="modal-header">
                <div>
                    <h5 class="modal-title">Evidencija odustajanja</h5>
                    <div class="small text-muted" id="odustaliPartner">—</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="odustali" value="0">
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="odustali" value="1"
                           id="odustaliCheckbox">
                    <label class="form-check-label fw-semibold" for="odustaliCheckbox">
                        Ponudilac je odustao
                    </label>
                </div>
                <label for="odustaliKomentar" class="form-label">Kratak komentar</label>
                <textarea name="odustali_komentar" id="odustaliKomentar" class="form-control"
                          rows="3" maxlength="255"
                          placeholder="Npr. nema kapaciteta u traženom roku"></textarea>
                <div class="form-text">Komentar je obavezan kada je ponuda označena kao „Odustali”.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Otkaži</button>
                <button type="submit" class="btn btn-primary">Sačuvaj</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var modalElement = document.getElementById('odustaliModal');
    var form = document.getElementById('odustaliForm');
    var checkbox = document.getElementById('odustaliCheckbox');
    var comment = document.getElementById('odustaliKomentar');
    var partner = document.getElementById('odustaliPartner');
    if (!modalElement || !form || !window.bootstrap) return;

    var modal = new bootstrap.Modal(modalElement);
    document.querySelectorAll('.btn-odustali').forEach(function (button) {
        button.addEventListener('click', function (event) {
            if (this.matches('input[type="checkbox"]')) {
                event.preventDefault();
            }
            var ponudaId = this.getAttribute('data-ponuda-id');
            form.action = @json(url('/saglasnosti-na-ponude')) + '/' + ponudaId + '/odustali';
            checkbox.checked = this.getAttribute('data-odustali') === '1';
            comment.value = this.getAttribute('data-komentar') || '';
            comment.required = checkbox.checked;
            partner.textContent = this.getAttribute('data-partner') || 'Ponuda';
            modal.show();
        });
    });

    checkbox.addEventListener('change', function () {
        comment.required = checkbox.checked;
        if (!checkbox.checked) comment.value = '';
    });
});
</script>
@endpush
@endif
