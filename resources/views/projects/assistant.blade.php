@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4" style="max-width: 920px;">
    <div class="d-flex justify-content-between align-items-start mb-3">
        <div>
            <h2 class="fw-bold mb-1">Asistent projekta</h2>
            <p class="text-muted mb-0">{{ $project->name }}</p>
            <p class="small text-muted mt-1">
                <strong>Risk Agent</strong> (prvi agent): „Analiziraj rizike“, „Predvidi kašnjenja“, „Nedeljni risk izveštaj“.
                Ostalo: avansni plan, ugovori, tender — Ollama + Qdrant/MySQL.
                <span class="d-block text-warning-emphasis">Obrada ide preko queue-a (1–3 min) — ne prekidaj stranicu.</span>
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

    <div class="btn-group btn-group-sm mb-3" role="group">
        <button type="button" class="btn btn-outline-danger" id="btn-risk-analyze">Analiziraj rizike</button>
        <button type="button" class="btn btn-outline-warning" id="btn-risk-delay">Predvidi kašnjenja</button>
        <button type="button" class="btn btn-outline-secondary" id="btn-risk-weekly">Nedeljni risk izveštaj</button>
    </div>

    @if($indexedCount < 1)
        <div class="alert alert-warning">
            Nema indeksiranih dokumenata za ovaj projekat.
            Na serveru: <code>php artisan ai:index-documents --seed-from-mysql --sync --project={{ $project->id }}</code>
        </div>
    @endif

    <div id="chat-window" class="border rounded p-3 mb-3 bg-white" style="min-height: 360px; max-height: 55vh; overflow-y: auto;">
        <div class="text-muted small" id="chat-empty">Primeri: „Analiziraj rizike“, „Predvidi kašnjenja“, „Predloži avansni plan“.</div>
    </div>

    <form id="chat-form" class="d-flex gap-2">
        @csrf
        <input type="hidden" id="chat-agent" value="auto">
        <input type="text" id="chat-input" class="form-control" placeholder="Piši pitanje…" autocomplete="off" required>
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
    const chatUrl = @json(route('projects.assistant.chat', $project));
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content
        || document.querySelector('input[name="_token"]')?.value;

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

    async function parseJsonSafe(res) {
        const text = await res.text();
        try {
            return JSON.parse(text);
        } catch (e) {
            throw new Error(
                'Server nije vratio JSON (status ' + res.status + '). '
                + 'Često nginx timeout — sada koristimo queue. Odgovor: '
                + text.slice(0, 120).replace(/\s+/g, ' ')
            );
        }
    }

    async function pollStatus(statusUrl, waitingEl) {
        const maxAttempts = 90; // ~3 min @ 2s
        for (let i = 0; i < maxAttempts; i++) {
            await new Promise(r => setTimeout(r, 2000));
            const res = await fetch(statusUrl, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = await parseJsonSafe(res);
            const st = data.status || '';
            if (waitingEl) {
                waitingEl.textContent = 'Čekam Ollama… (' + st + ', ' + ((i + 1) * 2) + 's)';
            }
            if (st === 'done') return data;
            if (st === 'failed' || st === 'missing') {
                throw new Error(data.error || 'AI obrada nije uspela');
            }
        }
        throw new Error('Timeout čekanja odgovora (queue). Proveri: docker compose logs queue');
    }

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        const message = (input.value || '').trim();
        if (!message) return;
        append('user', message);
        input.value = '';
        sendBtn.disabled = true;
        sendBtn.textContent = '…';
        const waitingEl = append('assistant', 'Pokrećem obradu (queue)…');

        try {
            const res = await fetch(chatUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ message, agent: agentInput.value || 'auto' }),
            });
            agentInput.value = 'auto';
            const start = await parseJsonSafe(res);
            if (!start.ok) {
                waitingEl.textContent = 'Greška: ' + (start.error || res.status);
                return;
            }

            let data = start;
            if (start.async && start.status_url) {
                waitingEl.textContent = 'Čekam Ollama… (queued)';
                data = await pollStatus(start.status_url, waitingEl);
            }

            const prefix = data.agent ? '[' + data.agent + '] ' : '';
            waitingEl.textContent = prefix + (data.answer || '(prazan odgovor)');
            sourcesEl.textContent = JSON.stringify({
                sources: data.sources || [],
                risks: data.risks || [],
            }, null, 2);
        } catch (err) {
            waitingEl.textContent = 'Greška: ' + err.message;
        } finally {
            sendBtn.disabled = false;
            sendBtn.textContent = 'Pošalji';
            input.focus();
        }
    });
})();
</script>
@endpush
@endsection
