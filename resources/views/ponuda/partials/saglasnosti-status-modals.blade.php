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

<script>
(function () {
    if (window.__saglasnostiStatusModalsInit) return;
    window.__saglasnostiStatusModalsInit = true;

    function ready(fn) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    }

    ready(function () {
        var csrf = document.querySelector('meta[name="csrf-token"]');
        var csrfToken = csrf ? csrf.getAttribute('content') : '';
        var revidBaseUrl = @json(url('analiza-ponuda/revidovanje'));
        var odobriBaseUrl = @json(url('analiza-ponuda/dokument'));

        function parseJsonResponse(r) {
            return r.text().then(function (text) {
                var json = {};
                try { json = text ? JSON.parse(text) : {}; } catch (e) { json = {}; }
                var msg = (json && (json.error || json.message)) ? (json.error || json.message) : '';
                if (!msg && json && json.errors) {
                    var first = Object.values(json.errors)[0];
                    msg = Array.isArray(first) ? first[0] : String(first || '');
                }
                if (!r.ok && !msg) {
                    msg = r.status === 419 ? 'Sesija je istekla. Osveži stranicu.' : ('Greška (' + r.status + ').');
                }
                return { ok: r.ok, json: json, error: msg };
            });
        }

        function postForm(url, fields) {
            var fd = new FormData();
            fd.append('_token', csrfToken);
            Object.keys(fields).forEach(function (key) {
                if (fields[key] !== null && fields[key] !== undefined) {
                    fd.append(key, fields[key]);
                }
            });
            return fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: fd
            }).then(parseJsonResponse);
        }

        var revidModalEl = document.getElementById('revidovanjeCommentModal');
        var revidModal = revidModalEl && window.bootstrap ? new bootstrap.Modal(revidModalEl) : null;
        var revidActive = { checkbox: null, ponudaId: null, saving: false };

        function saveRevidovanje(ponudaId, checked, comment) {
            if (!ponudaId) {
                return Promise.reject(new Error('Nedostaje identifikator ponude.'));
            }
            revidActive.saving = true;
            return postForm(revidBaseUrl + '/' + encodeURIComponent(ponudaId), {
                revidovanje: checked ? '1' : '0',
                comment: comment || ''
            }).then(function (out) {
                if (!out.ok || !out.json || !out.json.success) {
                    throw new Error(out.error || 'Čuvanje revizije nije uspelo.');
                }
                window.location.reload();
            }).finally(function () {
                revidActive.saving = false;
            });
        }

        document.querySelectorAll('.revidovanje-checkbox').forEach(function (cb) {
            if (cb.disabled) return;
            cb.addEventListener('click', function (e) { e.stopPropagation(); });
            cb.addEventListener('change', function () {
                var ponudaId = String(this.getAttribute('data-ponuda-id') || '').trim();
                if (!ponudaId) {
                    this.checked = !this.checked;
                    alert('Nedostaje identifikator ponude.');
                    return;
                }
                if (!this.checked) {
                    saveRevidovanje(ponudaId, false, '').catch(function (e) {
                        cb.checked = true;
                        alert(e.message || 'Nije uspelo.');
                    });
                    return;
                }
                revidActive.checkbox = this;
                revidActive.ponudaId = ponudaId;
                var ta = document.getElementById('revidovanjeCommentInput');
                if (ta) ta.value = this.getAttribute('data-revidovanje-comment') || '';
                if (!revidModal) {
                    alert('Prozor za komentar nije dostupan. Osveži stranicu.');
                    this.checked = false;
                    return;
                }
                revidModal.show();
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
                var cb = revidActive.checkbox;
                saveRevidovanje(revidActive.ponudaId, true, comment).catch(function (e) {
                    if (cb) cb.checked = false;
                    alert(e.message || 'Nije uspelo.');
                });
            });
        }

        if (revidModalEl) {
            revidModalEl.addEventListener('hidden.bs.modal', function () {
                if (revidActive.saving) return;
                if (revidActive.checkbox && revidActive.checkbox.checked && !(revidActive.checkbox.getAttribute('data-revidovanje-comment') || '').trim()) {
                    revidActive.checkbox.checked = false;
                }
                revidActive.checkbox = null;
                revidActive.ponudaId = null;
            });
        }

        var odobriModalEl = document.getElementById('odobriPonuduModal');
        var odobriModal = odobriModalEl && window.bootstrap ? new bootstrap.Modal(odobriModalEl) : null;
        var odobriActive = { checkbox: null, docId: null };

        function saveOdobrenje(docId, approved, odobrioUserId) {
            return postForm(odobriBaseUrl + '/' + encodeURIComponent(docId) + '/odobri', {
                approved: approved ? '1' : '0',
                odobrio_user_id: odobrioUserId || ''
            }).then(function (out) {
                if (!out.ok || !out.json || !out.json.success) {
                    throw new Error(out.error || 'Čuvanje odobrenja nije uspelo.');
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
})();
</script>
