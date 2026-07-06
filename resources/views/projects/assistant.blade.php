@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h3 class="mb-1">Asistent projekta — {{ $project->name }}</h3>
            <p class="text-muted small mb-0">
                Podaci iz dinamike, ugovora, komunikacije i izveštaja (keš sesije: {{ $context['generisano'] ?? '' }}).
                @if($assistantProvider)
                    Model: <strong>{{ $assistantModel }}</strong> ({{ $assistantProvider }}).
                @endif
            </p>
            <p class="text-muted small mb-0">Asistent koristi podatke celog projekta radi potpunog odgovora.</p>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" id="assistant-refresh">Osveži podatke</button>
            <a href="{{ route('projects.overview', $project) }}" class="btn btn-outline-secondary btn-sm">← Nazad</a>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12">
            <div class="card border-primary">
                <div class="card-header bg-primary text-white py-2 d-flex justify-content-between align-items-center">
                    <strong>Briefing projekta</strong>
                    <span class="small opacity-75">{{ $context['generisano'] ?? '' }}</span>
                </div>
                <div class="card-body small" style="white-space: pre-wrap; max-height: 220px; overflow-y: auto;">{{ $briefText ?? '' }}</div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            @foreach(['isteklo' => ['danger', 'Istekli rokovi'], 'uskoro_7' => ['warning', 'U narednih 7 dana'], 'uskoro_30' => ['info', 'U narednih 30 dana']] as $key => [$color, $title])
                <div class="card border-{{ $color }} mb-3">
                    <div class="card-header bg-{{ $color }} {{ $color === 'warning' ? '' : 'text-white' }} py-2">
                        <strong>{{ $title }}</strong>
                        <span class="badge {{ $color === 'warning' ? 'bg-dark' : 'bg-light text-'.$color }} ms-1">{{ count($context['grupe'][$key] ?? []) }}</span>
                    </div>
                    <ul class="list-group list-group-flush small" style="max-height: 180px; overflow-y: auto;">
                        @forelse(array_slice($context['grupe'][$key] ?? [], 0, 10) as $rok)
                            <li class="list-group-item">
                                <div class="fw-semibold">{{ $rok['naziv'] }}</div>
                                <div class="text-muted">{{ $rok['datum'] }}</div>
                            </li>
                        @empty
                            <li class="list-group-item text-muted">Nema stavki.</li>
                        @endforelse
                    </ul>
                </div>
            @endforeach
        </div>

        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header bg-light d-flex justify-content-between">
                    <strong>Chat asistent</strong>
                    <span class="small text-muted" id="assistant-session-label">Sesija aktivna</span>
                </div>
                <div class="card-body d-flex flex-column" style="min-height: 520px;">
                    <div id="assistant-messages" class="flex-grow-1 border rounded p-3 mb-3 bg-white overflow-auto" style="min-height: 320px;">
                        <div class="text-muted small">Postavite pitanje o rokovima, ugovaranju, radovima, komunikaciji ili izveštajima.</div>
                    </div>

                    <div class="d-flex flex-wrap gap-2 mb-2">
                        @foreach([
                            'Kako stoji projekat?',
                            'Koji kooperanti su najpovoljniji za betonske radove?',
                            'Koji su problemi na projektu?',
                            'Imamo li dinamiku?',
                        ] as $suggestion)
                            <button type="button" class="btn btn-sm btn-outline-secondary assistant-suggestion">{{ $suggestion }}</button>
                        @endforeach
                    </div>

                    <form id="assistant-form" class="d-flex gap-2">
                        @csrf
                        <input type="text" id="assistant-question" class="form-control" placeholder="Pitanje..." maxlength="2000" autocomplete="off">
                        <button type="submit" class="btn btn-primary text-nowrap" id="assistant-submit">Pošalji</button>
                    </form>
                    <div id="assistant-error" class="text-danger small mt-2 d-none"></div>
                    <div id="assistant-loading" class="text-muted small mt-2 d-none">Generišem odgovor…</div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    let contextToken = @json($contextToken);
    const chatUrl = @json(route('projects.assistant.chat', $project));
    const refreshUrl = @json(route('projects.assistant.refresh', $project));
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const messages = document.getElementById('assistant-messages');
    const loading = document.getElementById('assistant-loading');
    const errorEl = document.getElementById('assistant-error');
    const submitBtn = document.getElementById('assistant-submit');
    const input = document.getElementById('assistant-question');

    function escapeHtml(str) {
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function appendMessage(role, text) {
        const wrap = document.createElement('div');
        wrap.className = 'mb-3';
        wrap.innerHTML = '<div class="fw-semibold small ' + (role === 'user' ? 'text-primary' : 'text-dark') + '">' + (role === 'user' ? 'Vi' : 'Asistent') + '</div><div style="white-space: pre-wrap;">' + escapeHtml(text) + '</div>';
        messages.appendChild(wrap);
        messages.scrollTop = messages.scrollHeight;
    }

    function extractApiError(data, res) {
        if (!data || typeof data !== 'object') {
            return 'Greška pri slanju upita (HTTP ' + res.status + ').';
        }
        if (data.error) return String(data.error);
        if (data.message) return String(data.message);
        if (data.errors && typeof data.errors === 'object') {
            const first = Object.values(data.errors).flat()[0];
            if (first) return String(first);
        }
        if (data.detail) return String(data.detail);
        return 'Greška pri slanju upita (HTTP ' + res.status + ').';
    }

    async function sendQuestion(question) {
        const q = (question || '').trim();
        if (!q) return;
        errorEl.classList.add('d-none');
        appendMessage('user', q);
        input.value = '';
        loading.classList.remove('d-none');
        submitBtn.disabled = true;
        try {
            const res = await fetch(chatUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ question: q, context_token: contextToken }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                let msg = extractApiError(data, res);
                if (data.detail) msg += ' (' + data.detail + ')';
                if (res.status === 419) msg += ' Osvežite stranicu i pokušajte ponovo.';
                if (res.status === 503 && !data.error && !data.message) {
                    msg = 'Asistent nije dostupan — proverite da li Ollama radi i da je OLLAMA_BASE_URL dostupan iz Docker kontejnera.';
                }
                throw new Error(msg);
            }
            appendMessage('assistant', data.answer || '—');
        } catch (e) {
            errorEl.textContent = e.message || 'Greška.';
            errorEl.classList.remove('d-none');
        } finally {
            loading.classList.add('d-none');
            submitBtn.disabled = false;
            input.focus();
        }
    }

    document.getElementById('assistant-form')?.addEventListener('submit', function (e) {
        e.preventDefault();
        sendQuestion(input.value);
    });

    document.querySelectorAll('.assistant-suggestion').forEach(function (btn) {
        btn.addEventListener('click', function () { sendQuestion(btn.textContent.trim()); });
    });

    document.getElementById('assistant-refresh')?.addEventListener('click', async function () {
        try {
            const res = await fetch(refreshUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' } });
            const data = await res.json();
            if (res.ok && data.context_token) {
                contextToken = data.context_token;
                appendMessage('assistant', 'Podaci osveženi (' + (data.generisano || '') + ').');
            }
        } catch (e) { /* ignore */ }
    });
})();
</script>
@endpush
@endsection
