{{-- Statusi obrade na globalnoj listi saglasnosti: revidovanje + odobrena --}}
<div class="modal fade" id="revidovanjeCommentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="revidovanjeCommentModalTitle">Vraćeno na reviziju — komentar</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2 text-muted small">
                    Komentar je obavezan. Biće sačuvano ko je uneo i datum/vreme.
                </div>
                <textarea id="revidovanjeCommentInput" class="form-control" rows="5" placeholder="Unesi komentar..."></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Odustani</button>
                <button type="button" class="btn btn-primary" id="revidovanjeCommentSave">Sačuvaj</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="odobriPonuduModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Odobrenje ponude</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2 small text-muted" id="odobriPonuduDocLabel">Dokument</p>
                <label for="odobriPonuduUserSelect" class="form-label fw-semibold">Odobrava</label>
                <select id="odobriPonuduUserSelect" class="form-select">
                    <option value="">— Izaberi odobravaoca —</option>
                    @foreach(($approverUsers ?? collect()) as $approver)
                        <option value="{{ $approver->id }}" @selected((int) auth()->id() === (int) $approver->id)>
                            {{ $approver->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal" id="odobriPonuduCancelBtn">Otkaži</button>
                <button type="button" class="btn btn-success" id="odobriPonuduConfirmBtn">Potvrdi odobrenje</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var csrf = document.querySelector('meta[name="csrf-token"]');
    var csrfToken = csrf ? csrf.getAttribute('content') : '';
    var revidBaseUrl = @json(url('analiza-ponuda/revidovanje'));
    var odobriBaseUrl = @json(url('analiza-ponuda/dokument'));

    function jsonHeaders() {
        return {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrfToken
        };
    }

    var revidModalEl = document.getElementById('revidovanjeCommentModal');
    var revidModal = revidModalEl && window.bootstrap ? new bootstrap.Modal(revidModalEl) : null;
    var revidActive = { checkbox: null, ponudaId: null };

    function saveRevidovanje(ponudaId, checked, comment) {
        return fetch(revidBaseUrl + '/' + ponudaId, {
            method: 'POST',
            credentials: 'same-origin',
            headers: jsonHeaders(),
            body: JSON.stringify({ revidovanje: checked, comment: comment || null })
        }).then(function (r) {
            return r.json().then(function (j) { return { ok: r.ok, json: j }; });
        }).then(function (out) {
            if (!out.ok || !out.json || !out.json.success) {
                throw new Error((out.json && out.json.error) ? out.json.error : 'Čuvanje revizije nije uspelo.');
            }
            window.location.reload();
        });
    }

    document.querySelectorAll('.revidovanje-checkbox').forEach(function (cb) {
        if (cb.disabled) return;
        cb.addEventListener('change', function () {
            var ponudaId = this.getAttribute('data-ponuda-id');
            if (!this.checked) {
                saveRevidovanje(ponudaId, false, null).catch(function (e) {
                    cb.checked = true;
                    alert(e.message || 'Nije uspelo.');
                });
                return;
            }
            revidActive.checkbox = this;
            revidActive.ponudaId = ponudaId;
            var ta = document.getElementById('revidovanjeCommentInput');
            if (ta) ta.value = this.getAttribute('data-revidovanje-comment') || '';
            if (revidModal) revidModal.show();
        });
    });

    var revidSaveBtn = document.getElementById('revidovanjeCommentSave');
    if (revidSaveBtn) {
        revidSaveBtn.addEventListener('click', function () {
            var ta = document.getElementById('revidovanjeCommentInput');
            var comment = ta ? String(ta.value || '').trim() : '';
            if (!comment) {
                alert('Komentar je obavezan.');
                return;
            }
            if (!revidActive.ponudaId) return;
            saveRevidovanje(revidActive.ponudaId, true, comment).catch(function (e) {
                if (revidActive.checkbox) revidActive.checkbox.checked = false;
                alert(e.message || 'Nije uspelo.');
            });
        });
    }

    if (revidModalEl) {
        revidModalEl.addEventListener('hidden.bs.modal', function () {
            if (revidActive.checkbox && revidActive.checkbox.checked && !(revidActive.checkbox.getAttribute('data-revidovanje-comment') || '').trim()) {
                revidActive.checkbox.checked = false;
            }
            revidActive = { checkbox: null, ponudaId: null };
        });
    }

    var odobriModalEl = document.getElementById('odobriPonuduModal');
    var odobriModal = odobriModalEl && window.bootstrap ? new bootstrap.Modal(odobriModalEl) : null;
    var odobriActive = { checkbox: null, docId: null };

    function saveOdobrenje(docId, approved, odobrioUserId) {
        return fetch(odobriBaseUrl + '/' + docId + '/odobri', {
            method: 'POST',
            credentials: 'same-origin',
            headers: jsonHeaders(),
            body: JSON.stringify({
                approved: approved,
                odobrio_user_id: odobrioUserId || null
            })
        }).then(function (r) {
            return r.json().then(function (j) { return { ok: r.ok, json: j }; });
        }).then(function (out) {
            if (!out.ok || !out.json || !out.json.success) {
                throw new Error((out.json && out.json.error) ? out.json.error : 'Čuvanje odobrenja nije uspelo.');
            }
            window.location.reload();
        });
    }

    document.querySelectorAll('.odobrena-checkbox').forEach(function (cb) {
        if (cb.disabled) return;
        cb.addEventListener('change', function () {
            var docId = this.getAttribute('data-doc-id');
            var docName = this.getAttribute('data-doc-name') || ('#' + docId);
            if (!this.checked) {
                saveOdobrenje(docId, false, null).catch(function (e) {
                    cb.checked = true;
                    alert(e.message || 'Nije uspelo.');
                });
                return;
            }
            odobriActive.checkbox = this;
            odobriActive.docId = docId;
            var label = document.getElementById('odobriPonuduDocLabel');
            if (label) label.textContent = 'Dokument: ' + docName;
            var sel = document.getElementById('odobriPonuduUserSelect');
            if (sel) {
                var preselect = this.getAttribute('data-odobrio-id') || sel.value || '';
                if (preselect) sel.value = preselect;
            }
            if (odobriModal) odobriModal.show();
        });
    });

    var odobriConfirm = document.getElementById('odobriPonuduConfirmBtn');
    if (odobriConfirm) {
        odobriConfirm.addEventListener('click', function () {
            var sel = document.getElementById('odobriPonuduUserSelect');
            var userId = sel ? String(sel.value || '') : '';
            if (!userId) {
                alert('Izaberi ko treba da odobri ponudu.');
                return;
            }
            if (!odobriActive.docId) return;
            saveOdobrenje(odobriActive.docId, true, userId).catch(function (e) {
                if (odobriActive.checkbox) odobriActive.checkbox.checked = false;
                alert(e.message || 'Nije uspelo.');
            });
        });
    }

    if (odobriModalEl) {
        odobriModalEl.addEventListener('hidden.bs.modal', function () {
            if (odobriActive.checkbox && odobriActive.checkbox.checked && odobriActive.checkbox.getAttribute('data-was-approved') !== '1') {
                odobriActive.checkbox.checked = false;
            }
            odobriActive = { checkbox: null, docId: null };
        });
    }
});
</script>
@endpush
