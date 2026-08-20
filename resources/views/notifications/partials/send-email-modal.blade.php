@php
    $emailNotifTypes = \App\Support\EmailNotificationTypes::labels();
@endphp
<div class="modal fade" id="emailNotificationModal" tabindex="-1" aria-labelledby="emailNotificationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="POST" action="{{ route('notifications.email.send') }}" class="modal-content" id="email-notification-form">
            @csrf
            <input type="hidden" name="type" id="email-notif-type" value="zapisnik_sastanka">
            <input type="hidden" name="zapisnik_id" id="email-notif-zapisnik-id" value="">
            <div class="modal-header">
                <h5 class="modal-title" id="emailNotificationModalLabel">Pošalji email obaveštenje</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                @if(empty(auth()->user()?->google_refresh_token))
                    <div class="alert alert-warning py-2">
                        Gmail nalog nije povezan. Idite na
                        <a href="{{ route('profile.edit') }}">Profil</a>
                        → <strong>Poveži Gmail nalog</strong>, pa pokušajte ponovo.
                    </div>
                @endif
                <div class="mb-3">
                    <label class="form-label">Tip obaveštenja</label>
                    <select class="form-select" id="email-notif-type-label" disabled>
                        @foreach($emailNotifTypes as $key => $label)
                            <option value="{{ $key }}" @selected($key === 'zapisnik_sastanka')>{{ $label }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Prvi tip: zapisnik sastanka — učesnici dobijaju link za pregled u aplikaciji.</div>
                </div>
                <div class="mb-3" id="email-notif-recipients-wrap">
                    <label class="form-label" for="email-notif-search">Primaoci</label>
                    <div id="email-notif-chips" class="d-flex flex-wrap gap-2 mb-2"></div>
                    <div class="position-relative">
                        <div class="input-group">
                            <input type="text" id="email-notif-search" class="form-control"
                                   placeholder="Pretraži korisnike po emailu ili dopiši mejl…" autocomplete="off">
                            <button type="button" class="btn btn-outline-dark" id="email-notif-add">Dodaj email</button>
                        </div>
                        <ul id="email-notif-results" class="list-group position-absolute w-100 shadow-sm mt-1"
                            style="z-index: 30; max-height: 220px; overflow: auto;"></ul>
                    </div>
                    <div id="email-notif-hidden-recipients"></div>
                    <div class="form-text">Učesnici sa zapisnika su unapred ubačeni. Možete dodati ili ukloniti adrese.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="email-notif-subject">Naslov</label>
                    <input type="text" name="subject" id="email-notif-subject" class="form-control" required maxlength="255">
                </div>
                <div class="mb-0">
                    <label class="form-label" for="email-notif-body">Poruka</label>
                    <textarea name="body" id="email-notif-body" class="form-control" rows="10" required maxlength="20000"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Otkaži</button>
                <button type="submit" class="btn btn-primary" id="email-notif-submit"
                        @disabled(empty(auth()->user()?->google_refresh_token))>
                    Pošalji email
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const modalEl = document.getElementById('emailNotificationModal');
    if (!modalEl) return;

    const typeInput = document.getElementById('email-notif-type');
    const zapisnikIdInput = document.getElementById('email-notif-zapisnik-id');
    const subjectInput = document.getElementById('email-notif-subject');
    const bodyInput = document.getElementById('email-notif-body');
    const search = document.getElementById('email-notif-search');
    const results = document.getElementById('email-notif-results');
    const chips = document.getElementById('email-notif-chips');
    const hiddenWrap = document.getElementById('email-notif-hidden-recipients');
    const addBtn = document.getElementById('email-notif-add');
    const searchUrl = @json(route('users.search'));
    let selected = [];
    let timer = null;

    function looksLikeEmail(value) {
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value);
    }

    function syncHidden() {
        hiddenWrap.innerHTML = '';
        selected.forEach((item) => {
            const inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = 'recipients[]';
            inp.value = item.email;
            hiddenWrap.appendChild(inp);
        });
    }

    function renderChips() {
        chips.innerHTML = '';
        selected.forEach((item, idx) => {
            const tag = document.createElement('span');
            tag.className = 'badge text-bg-light border d-inline-flex align-items-center gap-1';
            tag.style.fontSize = '0.9em';
            tag.style.fontWeight = '500';
            const text = document.createElement('span');
            text.textContent = item.label && item.label.toLowerCase() !== item.email
                ? (item.label + ' · ' + item.email)
                : item.email;
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn-close ms-1';
            btn.style.fontSize = '0.55em';
            btn.addEventListener('click', function () {
                selected.splice(idx, 1);
                renderChips();
            });
            tag.appendChild(text);
            tag.appendChild(btn);
            chips.appendChild(tag);
        });
        syncHidden();
    }

    function alreadyHas(email) {
        const key = String(email || '').toLowerCase();
        return selected.some((item) => item.email === key);
    }

    function addRecipient(email, label) {
        const clean = String(email || '').trim().toLowerCase();
        if (!looksLikeEmail(clean) || alreadyHas(clean)) return;
        selected.push({ email: clean, label: (label || clean).trim() });
        renderChips();
        search.value = '';
        results.innerHTML = '';
        search.classList.remove('is-invalid');
    }

    function addTyped() {
        const value = search.value.trim();
        if (!looksLikeEmail(value)) {
            search.classList.add('is-invalid');
            return;
        }
        addRecipient(value, value);
    }

    search.addEventListener('input', function () {
        search.classList.remove('is-invalid');
        const query = search.value.trim();
        clearTimeout(timer);
        results.innerHTML = '';
        if (query.length < 1) return;
        timer = setTimeout(function () {
            fetch(searchUrl + '?q=' + encodeURIComponent(query), { headers: { Accept: 'application/json' } })
                .then((res) => res.json())
                .then((users) => {
                    results.innerHTML = '';
                    if (!users.length) {
                        const empty = document.createElement('li');
                        empty.className = 'list-group-item text-muted small';
                        empty.textContent = looksLikeEmail(query)
                            ? 'Nema korisnika — kliknite „Dodaj email”.'
                            : 'Nema korisnika. Dopišite pun email.';
                        results.appendChild(empty);
                        return;
                    }
                    users.forEach((user) => {
                        const li = document.createElement('li');
                        li.className = 'list-group-item list-group-item-action';
                        li.style.cursor = 'pointer';
                        li.textContent = (user.name || '') + (user.email ? ' · ' + user.email : '');
                        li.addEventListener('click', function () {
                            addRecipient(user.email, user.name || user.email);
                        });
                        results.appendChild(li);
                    });
                });
        }, 250);
    });

    search.addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter') {
            ev.preventDefault();
            const first = results.querySelector('.list-group-item-action');
            if (first) first.click();
            else addTyped();
        }
    });
    addBtn?.addEventListener('click', addTyped);

    document.addEventListener('click', function (ev) {
        if (!ev.target.closest('#email-notif-recipients-wrap')) {
            results.innerHTML = '';
        }
    });

    document.querySelectorAll('.js-open-email-notification').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const type = btn.getAttribute('data-type') || 'zapisnik_sastanka';
            typeInput.value = type;
            zapisnikIdInput.value = btn.getAttribute('data-zapisnik-id') || '';
            subjectInput.value = btn.getAttribute('data-subject') || '';
            bodyInput.value = (function () {
                const raw = btn.getAttribute('data-body') || '';
                try {
                    const parsed = JSON.parse(raw);
                    return typeof parsed === 'string' ? parsed : raw;
                } catch (e) {
                    return raw;
                }
            })();
            try {
                selected = JSON.parse(btn.getAttribute('data-recipients') || '[]') || [];
            } catch (e) {
                selected = [];
            }
            selected = selected.map((item) => ({
                email: String(item.email || '').toLowerCase(),
                label: item.label || item.email || '',
            })).filter((item) => item.email);
            renderChips();
        });
    });

    document.getElementById('email-notification-form')?.addEventListener('submit', function (ev) {
        if (!selected.length) {
            ev.preventDefault();
            search.classList.add('is-invalid');
            alert('Dodajte bar jednog primaoca.');
        }
    });
})();
</script>
@endpush
