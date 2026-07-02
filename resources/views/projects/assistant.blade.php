@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h3 class="mb-1">Asistent projekta — {{ $project->name }}</h3>
            <p class="text-muted small mb-0">
                Rokovi, izvođači, ugovori i finansije (dinamika, plan ugovaranja, ugovor sa investitorom i podizvođačima).
                @if($assistantProvider)
                    Model: <strong>{{ $assistantModel }}</strong> ({{ $assistantProvider }}).
                @endif
            </p>
        </div>
        <a href="{{ route('projects.overview', $project) }}" class="btn btn-outline-secondary btn-sm">← Nazad na projekat</a>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card border-danger mb-3">
                <div class="card-header bg-danger text-white py-2">
                    <strong>Istekli rokovi</strong>
                    <span class="badge bg-light text-danger ms-1">{{ count($context['grupe']['isteklo'] ?? []) }}</span>
                </div>
                <ul class="list-group list-group-flush small" style="max-height: 220px; overflow-y: auto;">
                    @forelse(array_slice($context['grupe']['isteklo'] ?? [], 0, 15) as $rok)
                        <li class="list-group-item">
                            <div class="fw-semibold">{{ $rok['naziv'] }}</div>
                            <div class="text-muted">{{ $rok['datum'] }} · kasni {{ abs((int) $rok['dana_do']) }} d.</div>
                            @if(!empty($rok['kooperant']))
                                <div class="text-muted">{{ $rok['kooperant'] }}</div>
                            @endif
                        </li>
                    @empty
                        <li class="list-group-item text-muted">Nema isteklih rokova u podacima portala.</li>
                    @endforelse
                </ul>
            </div>

            <div class="card border-warning mb-3">
                <div class="card-header bg-warning py-2">
                    <strong>U narednih 7 dana</strong>
                    <span class="badge bg-dark ms-1">{{ count($context['grupe']['uskoro_7'] ?? []) }}</span>
                </div>
                <ul class="list-group list-group-flush small" style="max-height: 180px; overflow-y: auto;">
                    @forelse(array_slice($context['grupe']['uskoro_7'] ?? [], 0, 10) as $rok)
                        <li class="list-group-item">
                            <div class="fw-semibold">{{ $rok['naziv'] }}</div>
                            <div class="text-muted">{{ $rok['datum'] }} · za {{ (int) $rok['dana_do'] }} d.</div>
                        </li>
                    @empty
                        <li class="list-group-item text-muted">Nema rokova u narednih 7 dana.</li>
                    @endforelse
                </ul>
            </div>

            <div class="card border-info">
                <div class="card-header bg-info text-white py-2">
                    <strong>U narednih 30 dana</strong>
                    <span class="badge bg-light text-info ms-1">{{ count($context['grupe']['uskoro_30'] ?? []) }}</span>
                </div>
                <ul class="list-group list-group-flush small" style="max-height: 180px; overflow-y: auto;">
                    @forelse(array_slice($context['grupe']['uskoro_30'] ?? [], 0, 10) as $rok)
                        <li class="list-group-item">
                            <div class="fw-semibold">{{ $rok['naziv'] }}</div>
                            <div class="text-muted">{{ $rok['datum'] }}</div>
                        </li>
                    @empty
                        <li class="list-group-item text-muted">Nema dodatnih rokova u narednih 30 dana.</li>
                    @endforelse
                </ul>
            </div>

            @php
                $ugovPregled = $context['ugovaranje_pregled'] ?? [];
                $ugovStavke = $ugovPregled['stavke'] ?? [];
            @endphp
            <div class="card border-success mt-3">
                <div class="card-header bg-success text-white py-2">
                    <strong>Ugovaranje / kooperanti</strong>
                    <span class="badge bg-light text-success ms-1">{{ count($ugovStavke) }}</span>
                </div>
                <ul class="list-group list-group-flush small" style="max-height: 220px; overflow-y: auto;">
                    @forelse(array_slice($ugovStavke, 0, 12) as $stavka)
                        <li class="list-group-item">
                            <div class="fw-semibold">
                                {{ $stavka['sifra'] ?? '—' }}
                                @if(!empty($stavka['kooperant']))
                                    <span class="text-success">· {{ $stavka['kooperant'] }}</span>
                                @endif
                            </div>
                            <div class="text-muted">{{ Str::limit($stavka['opis'] ?? '', 80) }}</div>
                            <div class="text-muted">{{ $stavka['status_efektivan'] ?? '' }}</div>
                        </li>
                    @empty
                        <li class="list-group-item text-muted">Nema stavki sa dodeljenim kooperantom u podacima portala.</li>
                    @endforelse
                </ul>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header bg-light">
                    <strong>Chat — asistent projekta</strong>
                </div>
                <div class="card-body d-flex flex-column" style="min-height: 520px;">
                    <div id="assistant-messages" class="flex-grow-1 border rounded p-3 mb-3 bg-white overflow-auto" style="min-height: 320px;">
                        <div class="text-muted small">
                            Postavite pitanje o rokovima, kooperantima, ugovorima ili finansijama projekta. Odgovori se generišu na osnovu podataka iz portala.
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-2 mb-2">
                        @foreach([
                            'Šta je ugovoreno sa kooperantima?',
                            'Ko je izvođač na dinamici za bušenje sipova?',
                            'Koliko je ugovoreno u EUR i RSD?',
                            'Koji rokovi ističu ove nedelje?',
                        ] as $suggestion)
                            <button type="button" class="btn btn-sm btn-outline-secondary assistant-suggestion">{{ $suggestion }}</button>
                        @endforeach
                    </div>

                    <form id="assistant-form" class="d-flex gap-2">
                        @csrf
                        <input type="text" id="assistant-question" class="form-control" placeholder="Pitanje o rokovima..." maxlength="2000" autocomplete="off">
                        <button type="submit" class="btn btn-primary text-nowrap" id="assistant-submit">Pošalji</button>
                    </form>
                    <div id="assistant-error" class="text-danger small mt-2 d-none"></div>
                    <div id="assistant-loading" class="text-muted small mt-2 d-none">Generišem odgovor… (može potrajati 15–30 s)</div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const form = document.getElementById('assistant-form');
    const input = document.getElementById('assistant-question');
    const messages = document.getElementById('assistant-messages');
    const loading = document.getElementById('assistant-loading');
    const errorEl = document.getElementById('assistant-error');
    const submitBtn = document.getElementById('assistant-submit');
    const chatUrl = @json(route('projects.assistant.chat', $project));
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

    function appendMessage(role, text) {
        const wrap = document.createElement('div');
        wrap.className = 'mb-3';
        const label = role === 'user' ? 'Vi' : 'Asistent';
        const cls = role === 'user' ? 'text-primary' : 'text-dark';
        wrap.innerHTML = '<div class="fw-semibold small ' + cls + '">' + label + '</div><div style="white-space: pre-wrap;">' + escapeHtml(text) + '</div>';
        messages.appendChild(wrap);
        messages.scrollTop = messages.scrollHeight;
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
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
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({ question: q }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                const detail = data.detail ? (' (' + data.detail + ')') : '';
                throw new Error((data.error || data.message || 'Greška pri slanju upita.') + detail);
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

    form?.addEventListener('submit', function (e) {
        e.preventDefault();
        sendQuestion(input.value);
    });

    document.querySelectorAll('.assistant-suggestion').forEach(function (btn) {
        btn.addEventListener('click', function () {
            sendQuestion(btn.textContent.trim());
        });
    });
})();
</script>
@endpush
@endsection
