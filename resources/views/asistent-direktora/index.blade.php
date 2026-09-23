@extends('layouts.app')

@section('content')
<div class="container py-4" style="max-width: 980px;">
    <div class="d-flex justify-content-between align-items-start mb-3 gap-3 flex-wrap">
        <div>
            <h2 class="fw-bold mb-1">Asistent direktora</h2>
            <p class="text-muted mb-0">Pritisnite <strong>Počni</strong> i recite naredbu. PDF ponude čita Docling, pa se tekst izgovara naglas.</p>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body text-center py-4">
            <button type="button" id="btn-pocni" class="btn btn-warning btn-lg px-5 py-3 fw-bold">
                <i class="bi bi-mic-fill me-2"></i>Počni
            </button>
            <button type="button" id="btn-stop" class="btn btn-outline-secondary btn-lg ms-2 d-none">
                Stani
            </button>
            <p class="small text-muted mt-3 mb-0" id="listen-status">Čeka naredbu.</p>
            <p class="small mb-0 mt-1" id="heard-text"></p>
        </div>
    </div>

    <div class="alert alert-light border small">
        <strong>Primeri:</strong>
        „Daj mi sve obrađene ponude za materijale od najstarijeg datuma ka najnovijim.”
        zatim
        „Pročitaj mi prvu ponudu.”
    </div>

    <div id="chat-log" class="border rounded p-3 mb-3 bg-white" style="min-height: 180px; max-height: 42vh; overflow-y: auto;"></div>

    <form id="typed-form" class="d-flex gap-2 mb-3">
        @csrf
        <input type="text" id="typed-input" class="form-control" placeholder="Ili ukucajte naredbu…" maxlength="2000" autocomplete="off">
        <button type="submit" class="btn btn-outline-dark">Pošalji</button>
    </form>

    <div id="items-box" class="d-none">
        <h3 class="h6">Lista</h3>
        <ol id="items-list" class="small mb-0"></ol>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const pocni = document.getElementById('btn-pocni');
    const stopBtn = document.getElementById('btn-stop');
    const statusEl = document.getElementById('listen-status');
    const heardEl = document.getElementById('heard-text');
    const logEl = document.getElementById('chat-log');
    const itemsBox = document.getElementById('items-box');
    const itemsList = document.getElementById('items-list');
    const form = document.getElementById('typed-form');
    const typed = document.getElementById('typed-input');
    const askUrl = @json(route('asistent-direktora.ask'));
    const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    let recognition = null;
    let listening = false;
    let listenAgain = false;

    function csrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
            || form.querySelector('input[name="_token"]')?.value
            || '';
    }

    function addBubble(role, text) {
        const wrap = document.createElement('div');
        wrap.className = 'mb-2';
        const who = document.createElement('div');
        who.className = 'small text-muted';
        who.textContent = role === 'user' ? 'Vi' : 'Asistent';
        const body = document.createElement('div');
        body.style.whiteSpace = 'pre-wrap';
        body.textContent = text;
        wrap.appendChild(who);
        wrap.appendChild(body);
        logEl.appendChild(wrap);
        logEl.scrollTop = logEl.scrollHeight;
    }

    function renderItems(items) {
        if (!Array.isArray(items) || items.length === 0) {
            itemsBox.classList.add('d-none');
            itemsList.innerHTML = '';
            return;
        }
        itemsList.innerHTML = '';
        items.forEach(function (item) {
            const li = document.createElement('li');
            li.className = 'mb-1';
            li.textContent = (item.partner || '') + ' — ' + (item.datum || '')
                + (item.vrednost != null ? ' — ' + item.vrednost + ' ' + (item.valuta || '') : '')
                + ' — ' + (item.projekat || '')
                + (item.dokument ? ' — ' + item.dokument : '');
            itemsList.appendChild(li);
        });
        itemsBox.classList.remove('d-none');
    }

    function speak(text) {
        if (!window.speechSynthesis || !text) {
            return;
        }
        window.speechSynthesis.cancel();
        const utter = new SpeechSynthesisUtterance(text);
        utter.lang = 'sr-RS';
        utter.rate = 1;
        const voices = window.speechSynthesis.getVoices();
        const sr = voices.find(function (v) { return (v.lang || '').toLowerCase().startsWith('sr'); });
        if (sr) {
            utter.voice = sr;
        }
        window.speechSynthesis.speak(utter);
    }

    async function ask(message) {
        addBubble('user', message);
        statusEl.textContent = 'Tražim odgovor…';
        const waiting = document.createElement('div');
        waiting.className = 'text-muted small mb-2';
        waiting.textContent = '…';
        logEl.appendChild(waiting);

        const res = await fetch(askUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ message: message }),
        });
        const data = await res.json().catch(function () { return {}; });
        waiting.remove();
        if (!res.ok || data.ok === false && !data.answer) {
            const err = data.message || data.error || data.answer || ('Greška ' + res.status);
            addBubble('assistant', err);
            speak(typeof err === 'string' ? err : 'Greška.');
            return data;
        }
        addBubble('assistant', data.answer || '');
        renderItems(data.items || []);
        speak(data.speak || data.answer || '');
        listenAgain = data.intent === 'list_materijal';
        statusEl.textContent = listenAgain ? 'Možete odmah reći: pročitaj prvu ponudu.' : 'Čeka naredbu.';
        return data;
    }

    function startListening() {
        if (!SpeechRecognition) {
            statusEl.textContent = 'Glas radi u Chrome ili Edge. Ukucajte naredbu ispod.';
            typed.focus();
            return;
        }
        if (listening) {
            return;
        }
        window.speechSynthesis?.cancel();
        recognition = new SpeechRecognition();
        recognition.lang = 'sr-RS';
        recognition.interimResults = true;
        recognition.continuous = false;
        recognition.onstart = function () {
            listening = true;
            pocni.classList.add('d-none');
            stopBtn.classList.remove('d-none');
            statusEl.textContent = 'Slušam…';
            heardEl.textContent = '';
        };
        recognition.onerror = function (ev) {
            listening = false;
            pocni.classList.remove('d-none');
            stopBtn.classList.add('d-none');
            if (ev.error === 'not-allowed') {
                statusEl.textContent = 'Mikrofon nije dozvoljen. Dozvolite ga u pregledaču.';
            } else if (ev.error !== 'aborted' && ev.error !== 'no-speech') {
                statusEl.textContent = 'Glas nije prepoznat. Pokušajte ponovo.';
            } else {
                statusEl.textContent = 'Čeka naredbu.';
            }
        };
        recognition.onend = function () {
            listening = false;
            pocni.classList.remove('d-none');
            stopBtn.classList.add('d-none');
        };
        recognition.onresult = function (ev) {
            let transcript = '';
            for (let i = ev.resultIndex; i < ev.results.length; i++) {
                transcript += ev.results[i][0].transcript;
            }
            heardEl.textContent = transcript;
            if (ev.results[ev.results.length - 1].isFinal) {
                const text = transcript.trim();
                if (text) {
                    ask(text).then(function () {
                        if (listenAgain) {
                            setTimeout(startListening, 600);
                        }
                    }).catch(function (err) {
                        addBubble('assistant', err.message || 'Greška pri slanju.');
                    });
                }
            }
        };
        recognition.start();
    }

    pocni.addEventListener('click', startListening);
    stopBtn.addEventListener('click', function () {
        listenAgain = false;
        recognition?.stop();
        window.speechSynthesis?.cancel();
        statusEl.textContent = 'Zaustavljeno.';
    });
    form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        const text = typed.value.trim();
        if (!text) {
            return;
        }
        typed.value = '';
        ask(text).catch(function (err) {
            addBubble('assistant', err.message || 'Greška pri slanju.');
        });
    });

    if (!SpeechRecognition) {
        statusEl.textContent = 'Glas nije dostupan u ovom pregledaču. Ukucajte naredbu.';
    }
})();
</script>
@endpush
@endsection
