<div class="modal fade" id="manualReplyModal" tabindex="-1" aria-labelledby="manualReplyModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="" class="modal-content" id="manualReplyForm">
            @csrf
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="manualReplyModalLabel">Odgovor na mail</h5>
                    <div class="small text-muted" id="manualReplyPartner"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">Upit nije slat mailom iz aplikacije. Tekst odgovora unosi se ručno.</p>
                <textarea name="odgovor_tekst" id="manualReplyText" class="form-control" rows="8" maxlength="20000"></textarea>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-outline-dark btn-sm">Sačuvaj</button>
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Zatvori</button>
            </div>
        </form>
    </div>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const modal = document.getElementById('manualReplyModal');
        const form = document.getElementById('manualReplyForm');
        const text = document.getElementById('manualReplyText');
        const partner = document.getElementById('manualReplyPartner');
        if (!modal || !form || !text || modal.dataset.bound === '1') return;
        modal.dataset.bound = '1';

        modal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            if (!button) return;
            form.action = button.getAttribute('data-url') || '';
            if (partner) partner.textContent = button.getAttribute('data-partner') || '';
            const store = document.getElementById(button.getAttribute('data-store-id') || '');
            text.value = store && store.content ? store.content.textContent : '';
        });
    });
</script>
