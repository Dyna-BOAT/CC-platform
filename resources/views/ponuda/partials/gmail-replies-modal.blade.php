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
                        note.textContent = 'Pregled iz Gmail sandučeta korisnika koji je poslao poruku: ' + data.mailbox_owner + '.';
                        body.appendChild(note);
                    }
                    if (!data.replies || data.replies.length === 0) {
                        const empty = document.createElement('div');
                        empty.className = 'alert alert-info mb-0';
                        empty.textContent = 'Nema pronađenih poruka u Gmail inboxu za predmet ove poruke.';
                        body.appendChild(empty);
                        return;
                    }

                    const renderedReplies = replyOrder === 'desc'
                        ? data.replies.slice().reverse()
                        : data.replies.slice();
                    const conversationCount = new Set(
                        renderedReplies.map(function (reply) { return reply.conversation_number || 1; })
                    ).size;
                    let currentConversation = null;
                    const importUrl = button.dataset.importUrl || '';
                    const suggestionTitle = button.dataset.suggestionTitle || 'Predlog: sačuvajte prilog iz ovog odgovora.';
                    const selectLabel = button.dataset.selectLabel || 'Dodaj označeni prilog';
                    const importLabel = button.dataset.importLabel || 'Dodaj označene dokumente';

                    renderedReplies.forEach(function (reply) {
                        const conversationNumber = reply.conversation_number || 1;
                        if (conversationNumber !== currentConversation) {
                            currentConversation = conversationNumber;
                            const conversationHeading = document.createElement('div');
                            conversationHeading.className = 'd-flex justify-content-between align-items-center mb-2 mt-1';
                            const conversationTitle = document.createElement('h6');
                            conversationTitle.className = 'mb-0 text-primary';
                            conversationTitle.textContent = conversationCount > 1
                                ? 'Prepiska ' + conversationNumber
                                : 'Email prepiska';
                            const conversationMeta = document.createElement('span');
                            conversationMeta.className = 'badge bg-primary';
                            conversationMeta.textContent = (reply.reply_count || 1) + ' odgovor(a)';
                            conversationHeading.append(conversationTitle, conversationMeta);
                            body.appendChild(conversationHeading);
                        }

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

                        const canSave = importUrl && !reply.is_outgoing && reply.attachments && reply.attachments.length;
                        if (canSave) {
                            const suggestion = document.createElement('div');
                            suggestion.className = 'alert alert-warning rounded-0 border-start-0 border-end-0 mb-0 py-2';
                            const title = document.createElement('div');
                            title.className = 'fw-semibold';
                            title.textContent = suggestionTitle;
                            suggestion.appendChild(title);

                            const files = document.createElement('div');
                            files.className = 'mt-2';
                            reply.attachments.forEach(function (attachment) {
                                const row = document.createElement('div');
                                row.className = 'd-flex flex-wrap align-items-center gap-2 border rounded bg-light p-2 mb-1';
                                const size = Number(attachment.size || 0);
                                const sizeLabel = size > 0
                                    ? ' · ' + (size >= 1048576
                                        ? (size / 1048576).toFixed(1) + ' MB'
                                        : Math.max(1, Math.round(size / 1024)) + ' KB')
                                    : '';
                                const name = document.createElement('span');
                                name.className = 'small fw-semibold flex-grow-1';
                                name.textContent = (attachment.name || 'Prilog') + sizeLabel;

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
                                openLink.className = 'btn btn-sm btn-outline-primary';
                                openLink.textContent = 'Preuzmi / otvori';

                                const selectWrap = document.createElement('label');
                                selectWrap.className = 'form-check mb-0 small';
                                const select = document.createElement('input');
                                select.type = 'checkbox';
                                select.className = 'form-check-input js-gmail-attachment-select';
                                select.dataset.messageId = reply.id;
                                select.dataset.attachmentId = attachment.id;
                                select.dataset.attachmentName = attachment.name || 'prilog';
                                select.dataset.attachmentMime = attachment.mime || 'application/octet-stream';
                                const selectText = document.createElement('span');
                                selectText.className = 'form-check-label';
                                selectText.textContent = selectLabel;
                                selectWrap.append(select, selectText);
                                row.append(name, openLink, selectWrap);
                                files.appendChild(row);
                            });
                            suggestion.appendChild(files);

                            const destination = document.createElement('div');
                            destination.className = 'small fw-semibold text-primary mt-1';
                            destination.textContent = 'Posle potvrde: ' + (button.dataset.storageDestination || 'Drive folder odgovora');
                            suggestion.appendChild(destination);

                            const actions = document.createElement('div');
                            actions.className = 'd-flex flex-wrap gap-2 mt-2';
                            if (reply.gmail_url) {
                                const gmailLink = document.createElement('a');
                                gmailLink.className = 'btn btn-sm btn-outline-dark';
                                gmailLink.href = reply.gmail_url;
                                gmailLink.target = '_blank';
                                gmailLink.rel = 'noopener';
                                gmailLink.textContent = 'Otvori odgovor u Gmailu';
                                actions.appendChild(gmailLink);
                            }
                            const updateButton = document.createElement('button');
                            updateButton.type = 'button';
                            updateButton.className = 'btn btn-sm btn-warning';
                            updateButton.textContent = importLabel;
                            updateButton.addEventListener('click', async function () {
                                const selected = Array.from(
                                    suggestion.querySelectorAll('.js-gmail-attachment-select:checked')
                                ).map(function (checkbox) {
                                    return {
                                        message_id: checkbox.dataset.messageId,
                                        attachment_id: checkbox.dataset.attachmentId,
                                        name: checkbox.dataset.attachmentName,
                                        mime: checkbox.dataset.attachmentMime
                                    };
                                });
                                if (!selected.length) {
                                    alert('Označite prilog koji želite da dodate.');
                                    return;
                                }
                                updateButton.disabled = true;
                                updateButton.textContent = 'Čuvanje na Drive…';
                                try {
                                    const importResponse = await fetch(importUrl, {
                                        method: 'POST',
                                        headers: {
                                            'Accept': 'application/json',
                                            'Content-Type': 'application/json',
                                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                                            'X-Requested-With': 'XMLHttpRequest'
                                        },
                                        credentials: 'same-origin',
                                        body: JSON.stringify({ attachments: selected })
                                    });
                                    const importData = await importResponse.json();
                                    if (!importResponse.ok) {
                                        throw new Error(importData.message || 'Prilog nije sačuvan.');
                                    }
                                    updateButton.className = 'btn btn-sm btn-success';
                                    updateButton.textContent = importData.message || 'Prilog je sačuvan';
                                    setTimeout(function () { window.location.reload(); }, 1000);
                                } catch (importError) {
                                    updateButton.disabled = false;
                                    updateButton.textContent = importLabel;
                                    alert(importError.message || 'Prilog nije sačuvan.');
                                }
                            });
                            actions.appendChild(updateButton);
                            suggestion.appendChild(actions);
                            card.appendChild(suggestion);
                        } else if (!reply.is_outgoing && reply.attachments && reply.attachments.length) {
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
                    if (reconnect && error.data && error.data.reconnect_url) {
                        reconnect.href = error.data.reconnect_url;
                        reconnect.classList.remove('d-none');
                    }
                }
            });
        });
    });
</script>
