<div class="modal fade" id="gmailRepliesModal" tabindex="-1" aria-labelledby="gmailRepliesModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="gmailRepliesModalLabel">Odgovori iz Gmail inboxa</h5>
                    <div class="small text-muted" id="gmailRepliesContext"></div>
                </div>
                <div class="d-flex align-items-center gap-2 ms-auto">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="gmailRepliesSort"
                            title="Promeni redosled odgovora">
                        <i class="bi bi-arrow-down"></i> Najstariji prvo
                    </button>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                </div>
            </div>
            <div class="modal-body" id="gmailRepliesBody">
                <div class="text-muted">Učitavanje…</div>
            </div>
            <div class="modal-footer">
                <a href="{{ route('google.user') }}" class="btn btn-outline-primary btn-sm d-none" id="gmailRepliesReconnect">
                    Ponovo poveži Gmail
                </a>
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Zatvori</button>
            </div>
        </div>
    </div>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (window.__gmailRepliesBound) return;
        window.__gmailRepliesBound = true;

        const body = document.getElementById('gmailRepliesBody');
        const context = document.getElementById('gmailRepliesContext');
        const reconnect = document.getElementById('gmailRepliesReconnect');
        const sortButton = document.getElementById('gmailRepliesSort');
        let replyOrder = 'asc';
        let activeRepliesButton = null;

        function updateSortButton() {
            if (!sortButton) return;
            sortButton.innerHTML = replyOrder === 'asc'
                ? '<i class="bi bi-arrow-down"></i> Najstariji prvo'
                : '<i class="bi bi-arrow-up"></i> Najnoviji prvo';
        }

        if (sortButton) {
            sortButton.addEventListener('click', function () {
                replyOrder = replyOrder === 'asc' ? 'desc' : 'asc';
                updateSortButton();
                if (activeRepliesButton) {
                    activeRepliesButton.dispatchEvent(new Event('click'));
                }
            });
        }
        updateSortButton();

        document.querySelectorAll('.js-gmail-replies').forEach(function (button) {
            button.addEventListener('click', async function () {
                if (!body) return;

                activeRepliesButton = this;
                body.innerHTML = '<div class="text-muted">Učitavanje odgovora iz inboxa…</div>';
                if (context) context.textContent = this.dataset.partner || '';
                if (reconnect) reconnect.classList.add('d-none');

                try {
                    const response = await fetch(this.dataset.url, {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        credentials: 'same-origin'
                    });
                    const data = await response.json();
                    if (!response.ok) {
                        throw Object.assign(new Error(data.message || 'Odgovori nisu dostupni.'), { data: data });
                    }

                    body.innerHTML = '';
                    if (data.viewed_as_admin && data.mailbox_owner) {
                        const note = document.createElement('div');
                        note.className = 'alert alert-secondary py-2 small';
                        note.textContent = 'Pregled cele prepiske iz Gmail sandučeta korisnika koji je poslao upit: ' + data.mailbox_owner + '.';
                        body.appendChild(note);
                    }
                    if (!data.replies || data.replies.length === 0) {
                        const empty = document.createElement('div');
                        empty.className = 'alert alert-info mb-0';
                        empty.textContent = 'Nema pronađenih poruka u Gmail inboxu za predmet ovog upita.';
                        body.appendChild(empty);
                        return;
                    }

                    const renderedReplies = replyOrder === 'desc'
                        ? data.replies.slice().reverse()
                        : data.replies.slice();
                    renderedReplies.forEach(function (reply) {
                        const card = document.createElement('article');
                        card.className = 'card mb-3 border-start border-3 border-primary';
                        const header = document.createElement('div');
                        header.className = 'card-header bg-light d-flex justify-content-between align-items-start gap-2';
                        const senderInfo = document.createElement('div');
                        const from = document.createElement('div');
                        from.className = 'fw-semibold';
                        from.textContent = reply.from || 'Nepoznat pošiljalac';
                        const meta = document.createElement('div');
                        meta.className = 'small text-muted';
                        meta.textContent = [reply.date, reply.subject].filter(Boolean).join(' · ');
                        senderInfo.append(from, meta);
                        const replyBadge = document.createElement('span');
                        replyBadge.className = 'badge bg-secondary flex-shrink-0';
                        replyBadge.textContent = reply.is_outgoing
                            ? 'Poslata poruka'
                            : ('Odgovor ' + (reply.reply_number || 1) + '/' + (reply.reply_count || 1));
                        header.append(senderInfo, replyBadge);
                        card.appendChild(header);

                        if (!reply.is_outgoing && reply.attachments && reply.attachments.length) {
                            const files = document.createElement('div');
                            files.className = 'px-3 pt-3 d-flex flex-column gap-1';
                            reply.attachments.forEach(function (attachment) {
                                const openLink = document.createElement('a');
                                const params = new URLSearchParams({
                                    message_id: reply.id,
                                    attachment_id: attachment.id,
                                    attachment_name: attachment.name || 'prilog',
                                    attachment_mime: attachment.mime || 'application/octet-stream'
                                });
                                openLink.href = button.dataset.attachmentUrl + '?' + params.toString();
                                openLink.target = '_blank';
                                openLink.rel = 'noopener';
                                openLink.className = 'small';
                                openLink.textContent = attachment.name || 'Prilog';
                                files.appendChild(openLink);
                            });
                            card.appendChild(files);
                        }

                        const cardBody = document.createElement('pre');
                        cardBody.className = 'card-body mb-0';
                        cardBody.style.whiteSpace = 'pre-wrap';
                        cardBody.style.fontFamily = '"Segoe UI", Tahoma, Arial, sans-serif';
                        cardBody.style.fontSize = '14px';
                        cardBody.textContent = reply.body || '(poruka bez tekstualnog sadržaja)';
                        card.appendChild(cardBody);
                        body.appendChild(card);
                    });
                } catch (error) {
                    body.innerHTML = '';
                    const alert = document.createElement('div');
                    alert.className = 'alert alert-warning mb-0';
                    alert.textContent = error.message || 'Odgovori nisu dostupni.';
                    body.appendChild(alert);
                }
            });
        });
    });
</script>
