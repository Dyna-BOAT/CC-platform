@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4" style="max-width: 920px;">
    <div class="d-flex justify-content-between align-items-start mb-3">
        <div>
            <h2 class="fw-bold mb-1">Asistent projekta</h2>
            <p class="text-muted mb-0">{{ $project->name }}</p>
            <p class="small text-muted mt-1">
                Pitaj šta god — ugovori, avans, dinamika, tender, rizici.
                Odgovor može trajati do nekoliko minuta (Ollama).
            </p>
        </div>
        <a href="{{ route('projects.overview', $project) }}" class="btn btn-outline-secondary btn-sm">← Overview</a>
    </div>

    <div class="row g-2 mb-3">
        <div class="col-auto">
            <span class="badge {{ $qdrantOk ? 'bg-success' : 'bg-danger' }}">
                Qdrant {{ $qdrantOk ? 'Online' : 'Offline' }}
            </span>
        </div>
        <div class="col-auto">
            <span class="badge bg-primary">Indeksiranih dokumenata: {{ $indexedCount }}</span>
        </div>
        <div class="col-auto">
            <span class="badge bg-warning text-dark">Otvoreni rizici: {{ $openRisks ?? 0 }}</span>
        </div>
    </div>

    <div class="btn-group btn-group-sm mb-3 flex-wrap" role="group">
        <button type="button" class="btn btn-outline-danger" id="btn-risk-analyze">Analiziraj rizike</button>
        <button type="button" class="btn btn-outline-warning" id="btn-risk-delay">Predvidi kašnjenja</button>
        <button type="button" class="btn btn-outline-secondary" id="btn-risk-weekly">Nedeljni risk izveštaj</button>
        <button type="button" class="btn btn-outline-primary" id="btn-avans">Avansni plan</button>
    </div>

    @if($indexedCount < 1)
        <div class="alert alert-warning">
            Nema indeksiranih dokumenata za ovaj projekat.
            Na serveru: <code>php artisan ai:index-documents --seed-from-mysql --sync --project={{ $project->id }}</code>
        </div>
    @endif

    <div id="chat-window" class="border rounded p-3 mb-3 bg-white" style="min-height: 360px; max-height: 55vh; overflow-y: auto;">
        <div class="text-muted small" id="chat-empty">Piši bilo koje pitanje o projektu…</div>
    </div>

    <form id="chat-form" class="d-flex gap-2">
        @csrf
        <input type="hidden" id="chat-agent" value="auto">
        <input type="text" id="chat-input" class="form-control" placeholder="Piši pitanje…" autocomplete="off" required maxlength="12000">
        <button type="submit" class="btn btn-primary" id="chat-send">Pošalji</button>
    </form>

    <details class="mt-3">
        <summary class="small text-muted">Poslednji izvori / rizici</summary>
        <pre id="chat-sources" class="small bg-light border rounded p-2 mt-2" style="white-space: pre-wrap; max-height: 200px; overflow:auto;"></pre>
    </details>
</div>

@push('scripts')
<script>
(function () {
    const form = document.getElementById('chat-form');
    const input = document.getElementById('chat-input');
    const win = document.getElementById('chat-window');
    const empty = document.getElementById('chat-empty');
    const sourcesEl = document.getElementById('chat-sources');
    const sendBtn = document.getElementById('chat-send');
    const agentInput = document.getElementById('chat-agent');
    const tokenInput = form.querySelector('input[name="_token"]');
    const chatUrl = @json(route('projects.assistant.chat', $project));
    const chatHistory = [];

    function pushHistory(role, content, agent) {
        chatHistory.push({
            role,
            content: String(content || '').slice(0, 12000),
            agent: agent || null,
        });
        while (chatHistory.length > 12) {
            chatHistory.shift();
        }
    }

    function cookieValue(name) {
        const m = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/([.$?*|{}()[\]\\/+^])/g, '\\$1') + '=([^;]*)'));
        return m ? decodeURIComponent(m[1]) : null;
    }

    function csrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.content
            || tokenInput?.value
            || '';
    }

    function append(role, text) {
        if (empty) empty.remove();
        const div = document.createElement('div');
        div.className = 'mb-3';
        div.innerHTML = '<div class="small text-muted mb-1">' + (role === 'user' ? 'Ti' : 'Asistent') + '</div>'
            + '<div class="p-2 rounded ' + (role === 'user' ? 'bg-light' : 'bg-primary bg-opacity-10') + '" style="white-space:pre-wrap;"></div>';
        div.querySelector('div:last-child').textContent = text;
        win.appendChild(div);
        win.scrollTop = win.scrollHeight;
        return div.querySelector('div:last-child');
    }

    function ask(message, agent) {
        input.value = message;
        agentInput.value = agent || 'auto';
        form.requestSubmit();
    }
    document.getElementById('btn-risk-analyze')?.addEventListener('click', () => ask('Analiziraj rizike projekta', 'risk'));
    document.getElementById('btn-risk-delay')?.addEventListener('click', () => ask('Predvidi kašnjenja na projektu', 'risk'));
    document.getElementById('btn-risk-weekly')?.addEventListener('click', () => ask('Napravi nedeljni risk izveštaj', 'risk'));
    document.getElementById('btn-avans')?.addEventListener('click', () => ask('Predloži avansni plan za podizvođače', 'auto'));

    async function parseJsonSafe(res) {
        if (res.status === 419) {
            throw new Error('419 (sesija/CSRF istekla). Osveži stranicu (F5) pa pokušaj ponovo.');
        }
        const text = await res.text();
        try {
            return JSON.parse(text);
        } catch (e) {
            throw new Error(
                'Server nije vratio JSON (status ' + res.status + '). '
                + 'Ako je 504 — nginx timeout. '
                + text.slice(0, 140).replace(/\s+/g, ' ')
            );
        }
    }

    async function postChat(message, agent, signal) {
        const token = csrfToken();
        const xsrf = cookieValue('XSRF-TOKEN');
        const headers = {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        };
        if (token) headers['X-CSRF-TOKEN'] = token;
        if (xsrf) headers['X-XSRF-TOKEN'] = xsrf;

        return fetch(chatUrl, {
            method: 'POST',
            headers,
            credentials: 'same-origin',
            body: JSON.stringify({
                message,
                agent: agent || 'auto',
                history: chatHistory.slice(-10),
                _token: token,
            }),
            signal,
        });
    }

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        const message = (input.value || '').trim();
        if (!message) return;
        append('user', message);
        input.value = '';
        sendBtn.disabled = true;
        sendBtn.textContent = '…';
        const waitingEl = append('assistant', 'Mislim… (Ollama, sačekaj)');
        const assistantRow = waitingEl.parentElement;
        let ticks = 0;
        const tick = setInterval(() => {
            ticks += 1;
            waitingEl.textContent = 'Mislim… ' + ticks + 's';
        }, 1000);

        const controller = new AbortController();
        let userStopped = false;
        let stopBtn = null;
        const kill = setTimeout(() => controller.abort(), 580000);
        const stopTimer = setTimeout(() => {
            if (controller.signal.aborted || !assistantRow) return;
            stopBtn = document.createElement('button');
            stopBtn.type = 'button';
            stopBtn.className = 'btn btn-sm btn-outline-danger mt-2';
            stopBtn.textContent = 'Stop';
            stopBtn.addEventListener('click', () => {
                userStopped = true;
                stopBtn.disabled = true;
                stopBtn.textContent = 'Zaustavljam…';
                controller.abort();
            });
            assistantRow.appendChild(stopBtn);
        }, 180000);

        try {
            let res = await postChat(message, agentInput.value || 'auto', controller.signal);
            // Jedan retry posle 419 — često pomaže posle dugo otvorene kartice
            if (res.status === 419) {
                await fetch(window.location.href, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                const meta = document.querySelector('meta[name="csrf-token"]');
                // hard reload hint if still stale
                if (!csrfToken()) {
                    throw new Error('419 (sesija/CSRF istekla). Osveži stranicu (F5) pa pokušaj ponovo.');
                }
                res = await postChat(message, agentInput.value || 'auto', controller.signal);
            }
            agentInput.value = 'auto';
            if (res.status === 419) {
                throw new Error('419 (sesija/CSRF istekla). Osveži stranicu (F5) pa pokušaj ponovo.');
            }
            const data = await parseJsonSafe(res);
            if (!data.ok) {
                waitingEl.textContent = 'Greška: ' + (data.error || res.status);
                return;
            }
            const prefix = data.agent ? '[' + data.agent + '] ' : '';
            waitingEl.textContent = prefix + (data.answer || '(prazan odgovor)');
            pushHistory('user', message);
            pushHistory('assistant', data.answer || '', data.agent || null);
            sourcesEl.textContent = JSON.stringify({
                sources: data.sources || [],
                risks: data.risks || [],
            }, null, 2);
        } catch (err) {
            let msg;
            if (err.name === 'AbortError') {
                msg = userStopped
                    ? 'Zaustavljeno — prekinuto slanje zahteva. Ollama na serveru može još uvek raditi u pozadini.'
                    : 'Timeout u browseru (~10 min). Proveri Ollamu / OLLAMA_BASE_URL.';
            } else if (err.message === 'Failed to fetch') {
                msg = 'Failed to fetch — mreža prekinuta (VPN/nginx/Ollama). Osveži stranicu ili probaj kraće pitanje / CLI.';
            } else {
                msg = err.message;
            }
            waitingEl.textContent = userStopped ? msg : ('Greška: ' + msg);
        } finally {
            clearInterval(tick);
            clearTimeout(kill);
            clearTimeout(stopTimer);
            stopBtn?.remove();
            sendBtn.disabled = false;
            sendBtn.textContent = 'Pošalji';
            input.focus();
        }
    });
})();
</script>
@endpush
@endsection
