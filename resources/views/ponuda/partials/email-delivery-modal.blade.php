@once
{{-- Modal: status slanja, greške, primaoci i tekst emaila --}}
<div class="modal fade" id="emailDeliveryModal" tabindex="-1" aria-labelledby="emailDeliveryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="emailDeliveryModalLabel">Detalji slanja emaila</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <div class="small text-muted">Partner (stavka liste)</div>
                        <div id="emailDeliveryPartner" class="fw-semibold">—</div>
                    </div>
                    <div class="col-md-4">
                        <div class="small text-muted">Status</div>
                        <div id="emailDeliveryStatus">—</div>
                    </div>
                    <div class="col-md-4">
                        <div class="small text-muted">Poslato (vreme)</div>
                        <div id="emailDeliverySentAt">—</div>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <div class="small text-muted">Poslao upit</div>
                        <div id="emailDeliverySender">—</div>
                    </div>
                    <div class="col-md-6">
                        <div class="small text-muted">Broj uspešno poslatih partnera</div>
                        <div id="emailDeliverySentCount">—</div>
                    </div>
                </div>

                <div id="emailDeliveryErrorWrap" class="alert alert-danger d-none mb-3">
                    <div class="fw-semibold mb-1">Greška</div>
                    <div id="emailDeliveryError" style="white-space: pre-wrap;"></div>
                </div>

                <h6 class="mb-2">Primaoci po partneru</h6>
                <div class="table-responsive mb-3">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Partner</th>
                                <th>Status</th>
                                <th>TO (plan / stvarno)</th>
                                <th>CC</th>
                                <th>Greška</th>
                                <th>Vreme slanja</th>
                            </tr>
                        </thead>
                        <tbody id="emailDeliveryRecipientsBody">
                            <tr>
                                <td colspan="6" class="text-muted">Nema sačuvanih primalaca.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="mb-2">
                    <div class="small text-muted">Predmet</div>
                    <div id="emailDeliverySubject" class="fw-semibold">—</div>
                </div>
                <div class="small text-muted mb-1">Tekst poruke</div>
                <div id="emailDeliveryBody" class="border rounded p-3 bg-light" style="min-height: 80px; max-height: 40vh; overflow:auto; font-family: 'Segoe UI', Tahoma, Arial, sans-serif; font-size: 14px; line-height: 1.5;">
                    <span class="text-muted">Nema sačuvanog teksta.</span>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Zatvori</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('emailDeliveryModal');
    if (!modal || modal.dataset.bound === '1') return;
    modal.dataset.bound = '1';

    function escHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function statusBadgeClass(status) {
        if (status === 'sent') return 'text-bg-success';
        if (status === 'failed') return 'text-bg-danger';
        return 'text-bg-secondary';
    }

    modal.addEventListener('show.bs.modal', function (event) {
        const button = event.relatedTarget;
        if (!button) return;

        const payloadId = button.getAttribute('data-payload-id');
        const bodyId = button.getAttribute('data-body-id');
        const payloadEl = payloadId ? document.getElementById(payloadId) : null;
        const bodyStore = bodyId ? document.getElementById(bodyId) : null;

        let payload = {};
        if (payloadEl) {
            try {
                payload = JSON.parse(payloadEl.textContent || '{}');
            } catch (e) {
                payload = {};
            }
        }

        const partnerEl = document.getElementById('emailDeliveryPartner');
        const statusEl = document.getElementById('emailDeliveryStatus');
        const sentAtEl = document.getElementById('emailDeliverySentAt');
        const senderEl = document.getElementById('emailDeliverySender');
        const sentCountEl = document.getElementById('emailDeliverySentCount');
        const errorWrap = document.getElementById('emailDeliveryErrorWrap');
        const errorEl = document.getElementById('emailDeliveryError');
        const recipientsBody = document.getElementById('emailDeliveryRecipientsBody');
        const subjectEl = document.getElementById('emailDeliverySubject');
        const bodyEl = document.getElementById('emailDeliveryBody');
        const titleEl = document.getElementById('emailDeliveryModalLabel');

        if (titleEl) titleEl.textContent = 'Detalji slanja emaila — ' + (payload.partner_label || '—');
        if (partnerEl) partnerEl.textContent = payload.partner_label || '—';
        if (statusEl) statusEl.textContent = payload.email_status_label || payload.email_status || '—';
        if (sentAtEl) sentAtEl.textContent = payload.email_sent_at || '—';
        if (senderEl) {
            senderEl.textContent = payload.sender
                ? ((payload.sender.name || '—') + (payload.sender.email ? ' (' + payload.sender.email + ')' : ''))
                : '—';
        }
        if (sentCountEl) sentCountEl.textContent = String(payload.emails_sent_count ?? 0);

        if (errorWrap && errorEl) {
            if (payload.email_error) {
                errorWrap.classList.remove('d-none');
                errorEl.textContent = payload.email_error;
            } else {
                errorWrap.classList.add('d-none');
                errorEl.textContent = '';
            }
        }

        if (recipientsBody) {
            const rows = Array.isArray(payload.recipients) ? payload.recipients : [];
            if (rows.length === 0) {
                recipientsBody.innerHTML = '<tr><td colspan="6" class="text-muted">Nema sačuvanih primalaca za ovaj upit.</td></tr>';
            } else {
                recipientsBody.innerHTML = rows.map(function (row) {
                    const plannedTo = row.planned_to || '—';
                    const actualTo = row.actual_to || '';
                    const toCell = actualTo && actualTo !== plannedTo
                        ? escHtml(plannedTo) + ' → <strong>' + escHtml(actualTo) + '</strong>'
                        : escHtml(actualTo || plannedTo);
                    const cc = (row.actual_cc && row.actual_cc.length ? row.actual_cc : row.planned_cc) || [];
                    const ccCell = cc.length ? escHtml(cc.join(', ')) : '—';
                    const sentAt = row.sent_at ? escHtml(String(row.sent_at).replace('T', ' ').slice(0, 16)) : '—';

                    return '<tr>'
                        + '<td>' + escHtml(row.partner_naziv) + '</td>'
                        + '<td><span class="badge ' + statusBadgeClass(row.send_status) + '">' + escHtml(row.send_status_label || '—') + '</span></td>'
                        + '<td class="small">' + toCell + '</td>'
                        + '<td class="small">' + ccCell + '</td>'
                        + '<td class="small text-danger">' + escHtml(row.send_error || '—') + '</td>'
                        + '<td class="small text-nowrap">' + sentAt + '</td>'
                        + '</tr>';
                }).join('');
            }
        }

        if (subjectEl) subjectEl.textContent = payload.email_subject || '—';
        if (bodyEl) {
            const bodyHtml = bodyStore ? bodyStore.innerHTML.trim() : '';
            bodyEl.innerHTML = bodyHtml
                ? bodyHtml
                : '<span class="text-muted">Nema sačuvanog teksta poruke.</span>';
        }
    });
});
</script>
@endpush
@endonce
