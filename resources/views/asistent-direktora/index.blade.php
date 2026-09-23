@extends('layouts.app')

@section('content')
<div class="container py-4" style="max-width: 980px;">
    <div class="d-flex justify-content-between align-items-start mb-3 gap-3 flex-wrap">
        <div>
            <h2 class="fw-bold mb-1">Asistent direktora</h2>
            <p class="text-muted mb-0">Pritisnite <strong>Počni</strong>, recite naredbu i na kraju <strong>pošalji</strong>. Može: <em>pročitaj mi ponude za projekat</em>, pa ime. Posle svake vas pita kako da je označi.</p>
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
            <button type="button" id="btn-ponovi" class="btn btn-outline-dark btn-lg ms-2">
                Ponovi
            </button>
            <p class="small text-muted mt-3 mb-0" id="listen-status">Čeka naredbu. Na kraju recite pošalji.</p>
            <p class="small mb-0 mt-1" id="heard-text"></p>
        </div>
    </div>

    <div class="alert alert-light border small">
        <strong>Primeri:</strong>
        „Pročitaj mi ponude za projekat Gosper. Pošalji.”
        „Odobri. Pošalji.”
        „Odbij komentar previsoka cena. Pošalji.”
        „Preskoči. Pošalji.”
    </div>

    <div id="chat-log" class="border rounded p-3 mb-3 bg-white" style="min-height: 180px; max-height: 42vh; overflow-y: auto;"></div>

    <form id="typed-form" class="d-flex gap-2 mb-3">
        @csrf
        <input type="text" id="typed-input" class="form-control" placeholder="Ili ukucajte naredbu…" maxlength="2000" autocomplete="off">
        <button type="submit" class="btn btn-outline-dark">Pošalji</button>
    </form>

    <div id="items-box" class="d-none">
        <h3 class="h6 mb-1">Lista</h3>
        <p class="small text-muted mb-2" id="filter-label"></p>
        <ol id="items-list" class="small mb-0"></ol>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const pocni = document.getElementById('btn-pocni');
    const stopBtn = document.getElementById('btn-stop');
    const ponoviBtn = document.getElementById('btn-ponovi');
    const statusEl = document.getElementById('listen-status');
    const heardEl = document.getElementById('heard-text');
    const logEl = document.getElementById('chat-log');
    const itemsBox = document.getElementById('items-box');
    const itemsList = document.getElementById('items-list');
    const filterLabel = document.getElementById('filter-label');
    const form = document.getElementById('typed-form');
    const typed = document.getElementById('typed-input');
    const askUrl = @json(route('asistent-direktora.ask'));
    const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    let recognition = null;
    let listening = false;
    let listenAgain = false;
    let stopped = false;
    let sending = false;
    let draftFinal = '';
    let lastSpeak = '';
    let speakChain = Promise.resolve();

    function splitSendCommand(text) {
        const raw = String(text || '').replace(/\s+/g, ' ').trim();
        if (!raw) {
            return null;
        }
        const match = raw.match(/^(.*?)(?:^|\s)(pošalji|posalji|pošaljite|posaljite)(?:\s+naredbu)?[.!?…]*\s*$/iu);
        if (!match) {
            return null;
        }
        return (match[1] || '').trim();
    }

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

    function renderItems(items, label) {
        if (filterLabel) {
            filterLabel.textContent = label ? ('Filter: ' + label) : '';
        }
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

    function loadVoices() {
        return window.speechSynthesis ? window.speechSynthesis.getVoices() : [];
    }
    if (window.speechSynthesis) {
        window.speechSynthesis.onvoiceschanged = loadVoices;
        loadVoices();
    }

    function pickVoice() {
        const voices = loadVoices();
        return voices.find(function (v) { return (v.lang || '').toLowerCase().startsWith('sr'); })
            || voices.find(function (v) { return (v.lang || '').toLowerCase().startsWith('hr'); })
            || voices.find(function (v) { return (v.lang || '').toLowerCase().startsWith('bs'); })
            || voices[0]
            || null;
    }

    function chunkText(text) {
        const clean = String(text || '').replace(/\s+/g, ' ').trim();
        if (!clean) {
            return [];
        }
        const parts = clean.match(/[^.!?]+[.!?]+|[^.!?]+$/g) || [clean];
        const chunks = [];
        let buf = '';
        parts.forEach(function (part) {
            const piece = part.trim();
            if ((buf + ' ' + piece).trim().length > 180) {
                if (buf) {
                    chunks.push(buf.trim());
                }
                buf = piece;
            } else {
                buf = (buf + ' ' + piece).trim();
            }
        });
        if (buf) {
            chunks.push(buf);
        }
        return chunks;
    }

    function speak(text, opts) {
        const spoken = String(text || '').trim();
        if (!opts || opts.save !== false) {
            lastSpeak = spoken;
        }
        speakChain = speakChain.catch(function () {}).then(function () {
            return new Promise(function (resolve) {
                if (!window.speechSynthesis || !spoken || stopped) {
                    resolve();
                    return;
                }
                window.speechSynthesis.cancel();
                window.speechSynthesis.resume();
                const chunks = chunkText(spoken);
                let i = 0;
                function next() {
                    if (stopped || i >= chunks.length) {
                        resolve();
                        return;
                    }
                    const utter = new SpeechSynthesisUtterance(chunks[i]);
                    i += 1;
                    utter.lang = 'sr-RS';
                    utter.rate = 0.95;
                    const voice = pickVoice();
                    if (voice) {
                        utter.voice = voice;
                    }
                    utter.onend = next;
                    utter.onerror = next;
                    window.speechSynthesis.speak(utter);
                    window.speechSynthesis.resume();
                }
                next();
            });
        });
        return speakChain;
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
            await speak(typeof err === 'string' ? err : 'Greška.');
            return data;
        }
        addBubble('assistant', data.answer || '');
        renderItems(data.items || [], data.filter_label || '');
        listenAgain = ['search_offers', 'list_materijal', 'read_offer', 'review_offers', 'decide_offer', 'awaiting_comment', 'next_offer', 'start_approval'].indexOf(data.intent) !== -1;
        statusEl.textContent = 'Čitam odgovor naglas…';
        await speak(data.speak || data.answer || '');
        statusEl.textContent = listenAgain
            ? 'Gotovo. Recite sledeću naredbu, pa kažite pošalji.'
            : 'Čeka naredbu.';
        if (listenAgain && !stopped) {
            startListening({ keepSpeech: true });
        }
        return data;
    }

    function setListeningUi(on) {
        listening = on;
        pocni.classList.toggle('d-none', on);
        stopBtn.classList.toggle('d-none', !on);
    }

    function submitVoiceCommand(text) {
        sending = true;
        try { recognition?.stop(); } catch (e) {}
        setListeningUi(false);
        draftFinal = '';
        heardEl.textContent = text;
        ask(text).catch(function (err) {
            addBubble('assistant', err.message || 'Greška pri slanju.');
            statusEl.textContent = 'Greška. Pritisnite Počni ponovo.';
        }).finally(function () {
            sending = false;
        });
    }

    function startListening(opts) {
        const keepSpeech = !!(opts && opts.keepSpeech);
        const resumeDraft = !!(opts && opts.resumeDraft);
        if (!SpeechRecognition) {
            statusEl.textContent = 'Glas radi u Chrome ili Edge. Ukucajte naredbu ispod.';
            typed.focus();
            return;
        }
        if (listening) {
            return;
        }
        stopped = false;
        sending = false;
        if (!resumeDraft) {
            draftFinal = '';
            heardEl.textContent = '';
        }
        if (!keepSpeech) {
            window.speechSynthesis?.cancel();
        }
        recognition = new SpeechRecognition();
        recognition.lang = 'sr-RS';
        recognition.interimResults = true;
        recognition.continuous = true;
        recognition.maxAlternatives = 1;
        recognition.onstart = function () {
            setListeningUi(true);
            statusEl.textContent = draftFinal
                ? 'Slušam. Recite pošalji kada je naredba gotova.'
                : 'Slušam naredbu. Na kraju recite pošalji.';
        };
        recognition.onerror = function (ev) {
            if (ev.error === 'not-allowed') {
                stopped = true;
                setListeningUi(false);
                statusEl.textContent = 'Mikrofon nije dozvoljen. Dozvolite ga u pregledaču (HTTPS, Chrome ili Edge).';
            } else if (ev.error === 'no-speech' || ev.error === 'aborted') {
                statusEl.textContent = draftFinal
                    ? 'Još slušam. Recite pošalji kada je naredba gotova.'
                    : 'Slušam naredbu. Na kraju recite pošalji.';
            }
        };
        recognition.onend = function () {
            listening = false;
            if (!stopped && !sending) {
                window.setTimeout(function () {
                    if (!stopped && !sending && !listening) {
                        startListening({ keepSpeech: true, resumeDraft: true });
                    }
                }, 150);
                return;
            }
            if (!sending) {
                setListeningUi(false);
            }
        };
        recognition.onresult = function (ev) {
            if (sending || stopped) {
                return;
            }
            let sessionFinal = '';
            let sessionInterim = '';
            for (let i = 0; i < ev.results.length; i++) {
                const piece = ev.results[i][0].transcript;
                if (ev.results[i].isFinal) {
                    sessionFinal += piece;
                } else {
                    sessionInterim += piece;
                }
            }
            const live = (draftFinal + ' ' + sessionFinal + ' ' + sessionInterim).replace(/\s+/g, ' ').trim();
            heardEl.textContent = live;
            const pending = splitSendCommand(live);
            if (pending !== null) {
                if (!pending) {
                    statusEl.textContent = 'Nema naredbe. Recite šta treba, pa pošalji.';
                    draftFinal = '';
                    heardEl.textContent = '';
                    return;
                }
                submitVoiceCommand(pending);
                return;
            }
            if (!sessionFinal.trim()) {
                return;
            }
            draftFinal = (draftFinal + ' ' + sessionFinal).replace(/\s+/g, ' ').trim();
            statusEl.textContent = 'Snimam. Recite pošalji kada je naredba gotova.';
        };
        try {
            recognition.start();
        } catch (e) {
            statusEl.textContent = 'Mikrofon nije mogao da krene. Pritisnite Počni ponovo.';
        }
    }

    pocni.addEventListener('click', function () {
        stopped = false;
        speak('Slušam. Recite naredbu, pa pošalji.', { save: false }).then(function () {
            startListening({ keepSpeech: true });
        });
    });
    stopBtn.addEventListener('click', function () {
        stopped = true;
        sending = false;
        listenAgain = false;
        draftFinal = '';
        heardEl.textContent = '';
        try { recognition?.stop(); } catch (e) {}
        window.speechSynthesis?.cancel();
        setListeningUi(false);
        statusEl.textContent = 'Zaustavljeno.';
    });
    ponoviBtn.addEventListener('click', function () {
        if (!lastSpeak) {
            statusEl.textContent = 'Još nema odgovora za čitanje.';
            return;
        }
        stopped = false;
        statusEl.textContent = 'Čitam odgovor naglas…';
        speak(lastSpeak).then(function () {
            statusEl.textContent = 'Gotovo.';
        });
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
