@extends('layouts.app')

@section('content')
<div class="container py-4" style="max-width: 980px;">
    <div class="d-flex justify-content-between align-items-start mb-3 gap-3 flex-wrap">
        <div>
            <h2 class="fw-bold mb-1">Asistent direktora</h2>
            <p class="text-muted mb-0">U <strong>Chrome</strong>: <strong>Počni</strong>, recite naredbu i na kraju recite <strong>pošalji</strong>. Dok čita, recite <strong>stop</strong> za pauzu, pa <strong>nastavi</strong> da nastavi. Čita samo srpski glas.</p>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body text-center py-4">
            <div class="d-flex flex-wrap justify-content-center gap-2">
                <button type="button" id="btn-pocni" class="btn btn-warning btn-lg px-5 py-3 fw-bold">
                    <i class="bi bi-mic-fill me-2"></i>Počni
                </button>
                <button type="button" id="btn-posalji-naredbu" class="btn btn-success btn-lg px-4 py-3 fw-bold d-none">
                    Pošalji
                </button>
                <button type="button" id="btn-stop" class="btn btn-outline-secondary btn-lg px-4 py-3 d-none">
                    Stani
                </button>
                <button type="button" id="btn-ponovi" class="btn btn-outline-dark btn-lg px-4 py-3">
                    Ponovi
                </button>
            </div>
            <p class="small text-muted mt-3 mb-0" id="listen-status">Chrome: Počni, recite naredbu, pa kažite pošalji.</p>
            <p class="small mb-0 mt-1" id="heard-text"></p>
            <div class="d-flex justify-content-center align-items-center gap-2 mt-3">
                <label for="voice-select" class="small text-muted mb-0">Glas</label>
                <select id="voice-select" class="form-select form-select-sm" style="max-width: 280px;"></select>
            </div>
            <p class="small text-muted mt-1 mb-0" id="voice-hint"></p>
        </div>
    </div>

    <div class="alert alert-light border small">
        <strong>Primeri:</strong>
        „Pročitaj mi poslednju pristiglu ponudu za materijal. Pošalji.”
        „Otvori sve ponude. Pošalji.”
        „Pročitaj mi ponude za projekat Gosper. Pošalji.”
        „Odobri. Pošalji.”
        „Odbij komentar previsoka cena. Pošalji.”
        „Preskoči. Pošalji.”
        Dok čita: „Stop.” Pa: „Nastavi.”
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
    const sendVoiceBtn = document.getElementById('btn-posalji-naredbu');
    const statusEl = document.getElementById('listen-status');
    const heardEl = document.getElementById('heard-text');
    const logEl = document.getElementById('chat-log');
    const itemsBox = document.getElementById('items-box');
    const itemsList = document.getElementById('items-list');
    const filterLabel = document.getElementById('filter-label');
    const form = document.getElementById('typed-form');
    const typed = document.getElementById('typed-input');
    const voiceSelect = document.getElementById('voice-select');
    const voiceHint = document.getElementById('voice-hint');
    const askUrl = @json(route('asistent-direktora.ask'));
    const transcribeUrl = @json(route('asistent-direktora.transcribe'));
    const ttsUrl = @json(route('asistent-direktora.tts'));
    const SERVER_VOICE = '__server__';
    const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    const ua = navigator.userAgent || '';
    const isIOS = /iPad|iPhone|iPod/.test(ua)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const isChrome = /Chrome|CriOS|Chromium/i.test(ua);
    const isSafari = /Safari/i.test(ua) && !/Chrome|CriOS|Chromium|FxiOS|EdgiOS|OPR|OPiOS/i.test(ua);
    const needsRecorder = isIOS || !SpeechRecognition;
    const isSafariKit = isIOS || isSafari;
    const useWebSpeech = !!SpeechRecognition && !needsRecorder;
    let recognition = null;
    let mediaRecorder = null;
    let mediaStream = null;
    let audioChunks = [];
    let listening = false;
    let listenAgain = false;
    let stopped = false;
    let sending = false;
    let speechUnlocked = false;
    let speakWatchdog = null;
    let safariHold = false;
    let safariQueued = null;
    let draftFinal = '';
    let lastSubmitted = '';
    let lastSpeak = '';
    let speakChain = Promise.resolve();
    let currentAudio = null;
    let speakingActive = false;
    let speakPaused = false;
    let remainingSpeakChunks = [];
    let speakToken = 0;

    function normalizeCmd(text) {
        return String(text || '').replace(/\s+/g, ' ').trim().replace(/[.!?…]+$/u, '').trim();
    }

    function isStopCommand(text) {
        const t = normalizeCmd(text).toLowerCase();
        if (!t) {
            return false;
        }
        return /^(stop|stani|pauza|pauziraj|prekini)$/u.test(t)
            || /^(stop|stani|pauza|pauziraj|prekini)\s+(čitaj|citanje|čitanje|priču|pricu)$/u.test(t)
            || /(?:^|\s)(stop|stani|pauza|pauziraj)(?:\s+(čitaj|citanje|čitanje))?$/u.test(t);
    }

    function isResumeCommand(text) {
        const t = normalizeCmd(text).toLowerCase();
        if (!t) {
            return false;
        }
        return /^(nastavi|nastaviti|dalje)$/u.test(t)
            || /^(nastavi|nastaviti)\s+(čitaj|citanje|čitanje|priču|pricu)?$/u.test(t);
    }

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

    function allVoices() {
        return window.speechSynthesis ? window.speechSynthesis.getVoices() : [];
    }

    function voiceLang(voice) {
        return String(voice && voice.lang ? voice.lang : '').toLowerCase().replace('_', '-');
    }

    function voiceName(voice) {
        return String(voice && voice.name ? voice.name : '').toLowerCase();
    }

    function isEnglishVoice(voice) {
        const lang = voiceLang(voice);
        const name = voiceName(voice);
        return lang.startsWith('en')
            || name.includes('english')
            || name.includes('united states')
            || name.includes('united kingdom')
            || name.includes('british');
    }

    function isSerbianVoice(voice) {
        const lang = voiceLang(voice);
        const name = voiceName(voice);
        return lang.startsWith('sr')
            || name.includes('serbian')
            || name.includes('srpski')
            || name.includes('српск')
            || name.includes('milena');
    }

    function serbianVoices() {
        return allVoices().filter(isSerbianVoice).filter(function (voice) {
            return !isEnglishVoice(voice);
        });
    }

    function scoreSerbianVoice(voice) {
        let score = 0;
        const name = voiceName(voice);
        const lang = voiceLang(voice);
        if (lang === 'sr-rs') {
            score += 40;
        } else if (lang.startsWith('sr')) {
            score += 30;
        }
        if (name.includes('enhanced') || name.includes('premium') || name.includes('siri')) {
            score += 40;
        }
        if (name.includes('natural') || name.includes('neural') || name.includes('online')) {
            score += 35;
        }
        if (name.includes('anja') || name.includes('milena') || name.includes('sofija') || name.includes('lana')) {
            score += 25;
        }
        if (name.includes('compact')) {
            score -= 15;
        }
        if (name.includes('nicholas') || name.includes('nikola') || name.includes('marko')) {
            score += 12;
        }
        if (name.includes('google')) {
            score += isChrome ? 20 : 8;
        }
        if (voice.localService === false) {
            score += 10;
        }
        return score;
    }

    function preferredSerbianVoice() {
        const saved = localStorage.getItem('directorVoiceName') || '';
        const list = serbianVoices();
        if (saved) {
            const chosen = list.find(function (voice) { return voice.name === saved; });
            if (chosen) {
                return chosen;
            }
        }
        return list.slice().sort(function (a, b) { return scoreSerbianVoice(b) - scoreSerbianVoice(a); })[0] || null;
    }

    function fillVoiceSelect() {
        if (!voiceSelect) {
            return;
        }
        const list = serbianVoices();
        const current = voiceSelect.value || localStorage.getItem('directorVoiceName') || '';
        voiceSelect.innerHTML = '';
        const serverOpt = document.createElement('option');
        serverOpt.value = SERVER_VOICE;
        serverOpt.textContent = 'Srpski čitač';
        voiceSelect.appendChild(serverOpt);
        list.slice().sort(function (a, b) { return scoreSerbianVoice(b) - scoreSerbianVoice(a); }).forEach(function (voice) {
            const opt = document.createElement('option');
            opt.value = voice.name;
            opt.textContent = voice.name + (voice.lang ? ' (' + voice.lang + ')' : '');
            voiceSelect.appendChild(opt);
        });
        const preferred = preferredSerbianVoice();
        if (current === SERVER_VOICE || current === '' || !list.some(function (voice) { return voice.name === current; })) {
            voiceSelect.value = preferred && current !== '' && current !== SERVER_VOICE ? preferred.name : SERVER_VOICE;
        } else {
            voiceSelect.value = current;
        }
        if (!preferred) {
            voiceSelect.value = SERVER_VOICE;
        }
        localStorage.setItem('directorVoiceName', voiceSelect.value);
        if (voiceHint) {
            voiceHint.textContent = voiceSelect.value === SERVER_VOICE
                ? 'Chrome nema ugrađen srpski glas, zato čita srpski čitač sa servera.'
                : 'Čita srpski glas, bez engleskog.';
        }
    }

    function loadVoices() {
        fillVoiceSelect();
        return allVoices();
    }
    if (window.speechSynthesis) {
        window.speechSynthesis.onvoiceschanged = loadVoices;
        loadVoices();
    }
    if (voiceSelect) {
        voiceSelect.addEventListener('change', function () {
            if (voiceSelect.value) {
                localStorage.setItem('directorVoiceName', voiceSelect.value);
            }
        });
    }

    function pickVoice() {
        const selectedName = voiceSelect && voiceSelect.value ? voiceSelect.value : (localStorage.getItem('directorVoiceName') || '');
        if (selectedName === SERVER_VOICE) {
            return null;
        }
        const list = serbianVoices();
        return list.find(function (voice) { return voice.name === selectedName; })
            || preferredSerbianVoice();
    }

    function useServerTts() {
        const selected = (voiceSelect && voiceSelect.value) || localStorage.getItem('directorVoiceName') || SERVER_VOICE;
        return selected === SERVER_VOICE || !pickVoice();
    }

    function stopServerAudio() {
        if (currentAudio) {
            try {
                currentAudio.pause();
                currentAudio.src = '';
            } catch (e) {}
            currentAudio = null;
        }
    }

    function pauseSpeaking() {
        speakPaused = true;
        speakingActive = false;
        stopSpeakWatchdog();
        stopServerAudio();
        try {
            window.speechSynthesis?.cancel();
        } catch (e) {}
        statusEl.textContent = 'Pauza. Recite nastavi da nastavi čitanje, ili drugu naredbu pa pošalji.';
    }

    function clearPausedReading() {
        speakPaused = false;
        remainingSpeakChunks = [];
        speakingActive = false;
    }

    function chunkText(text) {
        const clean = String(text || '').replace(/\s+/g, ' ').trim();
        if (!clean) {
            return [];
        }
        if (isSafariKit && !useServerTts()) {
            return [clean];
        }
        const limit = useServerTts() ? 160 : 180;
        const parts = clean.match(/[^.!?]+[.!?]+|[^.!?]+$/g) || [clean];
        const chunks = [];
        let buf = '';
        parts.forEach(function (part) {
            const piece = part.trim();
            if ((buf + ' ' + piece).trim().length > limit) {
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

    function makeUtterance(text, volume) {
        const utter = new SpeechSynthesisUtterance(text);
        utter.lang = 'sr-RS';
        utter.rate = isSafariKit ? 0.92 : 0.88;
        utter.pitch = 1.02;
        utter.volume = volume == null ? 1 : volume;
        const voice = freshVoice();
        if (voice) {
            utter.voice = voice;
        }
        return utter;
    }

    function unlockSpeech() {
        if (!window.speechSynthesis) {
            return;
        }
        try {
            const warm = makeUtterance(isSafariKit ? 'Slušam.' : ' ', isSafariKit ? 1 : 0);
            window.speechSynthesis.speak(warm);
            if (!isSafariKit) {
                window.speechSynthesis.cancel();
            }
            speechUnlocked = true;
        } catch (e) {}
    }

    function keepSafariSpeechAlive(phrase) {
        if (!isSafariKit || !window.speechSynthesis) {
            return;
        }
        safariHold = true;
        function beat() {
            if (stopped) {
                safariHold = false;
                return;
            }
            if (safariQueued) {
                const job = safariQueued;
                safariQueued = null;
                safariHold = false;
                actuallySpeak(job.text).then(job.resolve);
                return;
            }
            if (!safariHold) {
                return;
            }
            const pause = makeUtterance('…', 0.01);
            pause.onend = beat;
            pause.onerror = beat;
            window.speechSynthesis.speak(pause);
            window.speechSynthesis.resume();
        }
        const first = makeUtterance(phrase || 'Tražim odgovor.');
        first.onend = beat;
        first.onerror = beat;
        window.speechSynthesis.speak(first);
        window.speechSynthesis.resume();
    }

    function stopSpeakWatchdog() {
        if (speakWatchdog) {
            clearInterval(speakWatchdog);
            speakWatchdog = null;
        }
    }

    function startSpeakWatchdog() {
        stopSpeakWatchdog();
        if (!window.speechSynthesis) {
            return;
        }
        speakWatchdog = setInterval(function () {
            try {
                window.speechSynthesis.resume();
            } catch (e) {}
        }, 8000);
    }

    function freshVoice() {
        loadVoices();
        return pickVoice();
    }

    async function playServerChunk(piece, token) {
        const res = await fetch(ttsUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json, audio/mpeg, audio/wav',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ text: piece }),
        });
        if (!res.ok) {
            const data = await res.json().catch(function () { return {}; });
            throw new Error(data.message || 'Srpski čitač nije odgovorio.');
        }
        if (token !== speakToken || stopped || speakPaused) {
            return;
        }
        const blob = await res.blob();
        const url = URL.createObjectURL(blob);
        await new Promise(function (resolve, reject) {
            if (token !== speakToken || stopped || speakPaused) {
                URL.revokeObjectURL(url);
                resolve();
                return;
            }
            const audio = new Audio(url);
            currentAudio = audio;
            let settled = false;
            function done() {
                if (settled) {
                    return;
                }
                settled = true;
                window.clearInterval(watch);
                URL.revokeObjectURL(url);
                if (currentAudio === audio) {
                    currentAudio = null;
                }
                resolve();
            }
            const watch = window.setInterval(function () {
                if (token !== speakToken || stopped || speakPaused) {
                    try {
                        audio.pause();
                        audio.src = '';
                    } catch (e) {}
                    done();
                }
            }, 150);
            audio.onended = done;
            audio.onerror = function () {
                window.clearInterval(watch);
                URL.revokeObjectURL(url);
                reject(new Error('Audio nije mogao da se pusti.'));
            };
            const play = audio.play();
            if (play && play.catch) {
                play.catch(function (err) {
                    window.clearInterval(watch);
                    reject(err);
                });
            }
        });
    }

    function playChunkQueue(chunks, token) {
        return new Promise(function (resolve) {
            let i = 0;
            speakingActive = true;
            speakPaused = false;

            function finish(paused) {
                speakingActive = false;
                if (paused) {
                    remainingSpeakChunks = chunks.slice(i);
                    speakPaused = true;
                } else if (token === speakToken) {
                    remainingSpeakChunks = [];
                    speakPaused = false;
                }
                stopSpeakWatchdog();
                resolve({ paused: !!paused });
            }

            function next() {
                if (token !== speakToken || stopped) {
                    finish(false);
                    return;
                }
                if (speakPaused) {
                    finish(true);
                    return;
                }
                if (i >= chunks.length) {
                    finish(false);
                    return;
                }
                remainingSpeakChunks = chunks.slice(i);
                if (useServerTts()) {
                    playServerChunk(chunks[i], token).then(function () {
                        if (token !== speakToken || stopped) {
                            finish(false);
                            return;
                        }
                        if (speakPaused) {
                            finish(true);
                            return;
                        }
                        i += 1;
                        next();
                    }).catch(function () {
                        finish(false);
                    });
                    return;
                }
                if (!window.speechSynthesis) {
                    finish(false);
                    return;
                }
                const utter = makeUtterance(chunks[i]);
                const piece = chunks[i];
                i += 1;
                remainingSpeakChunks = chunks.slice(i - 1);
                const guard = window.setTimeout(function () {
                    finish(false);
                }, Math.min(120000, Math.max(4000, piece.length * 90)));
                utter.onend = function () {
                    window.clearTimeout(guard);
                    if (token !== speakToken || stopped) {
                        finish(false);
                        return;
                    }
                    if (speakPaused) {
                        finish(true);
                        return;
                    }
                    remainingSpeakChunks = chunks.slice(i);
                    next();
                };
                utter.onerror = function () {
                    window.clearTimeout(guard);
                    next();
                };
                window.speechSynthesis.speak(utter);
                window.speechSynthesis.resume();
            }

            if (useServerTts()) {
                stopServerAudio();
                next();
                return;
            }
            if (!window.speechSynthesis) {
                finish(false);
                return;
            }
            if (!isSafariKit) {
                window.speechSynthesis.cancel();
            }
            window.setTimeout(function () {
                if (token !== speakToken || stopped || speakPaused) {
                    finish(!!speakPaused);
                    return;
                }
                startSpeakWatchdog();
                next();
            }, isSafariKit ? 80 : 40);
        });
    }

    function speak(text, opts) {
        const spoken = String(text || '').trim();
        if (!opts || opts.save !== false) {
            lastSpeak = spoken;
        }
        // Ako je čitanje pauzirano, kratak odgovor ne briše ostatak za „nastavi”
        if (!(opts && opts.keepPause) && !speakPaused) {
            remainingSpeakChunks = [];
        }
        if (isSafariKit && safariHold) {
            return new Promise(function (resolve) {
                safariQueued = { text: spoken, resolve: function () { resolve({ paused: false }); } };
            });
        }
        return actuallySpeak(spoken, opts);
    }

    function actuallySpeak(text, opts) {
        const spoken = String(text || '').trim();
        const token = ++speakToken;
        const keepPause = !!(opts && opts.keepPause);
        const preserved = keepPause ? remainingSpeakChunks.slice() : [];
        speakChain = speakChain.catch(function () {}).then(function () {
            if (!spoken || stopped) {
                return { paused: false };
            }
            const chunks = chunkText(spoken);
            if (!keepPause) {
                remainingSpeakChunks = chunks.slice();
            }
            return playChunkQueue(chunks, token).then(function (result) {
                if (keepPause && preserved.length && !(result && result.paused)) {
                    remainingSpeakChunks = preserved;
                    speakPaused = true;
                }
                return result;
            });
        });
        return speakChain;
    }

    function resumeSpeaking() {
        const chunks = remainingSpeakChunks.slice();
        if (!chunks.length) {
            return Promise.resolve({ paused: false, empty: true });
        }
        stopped = false;
        speakPaused = false;
        const token = ++speakToken;
        statusEl.textContent = 'Nastavljam čitanje… Recite stop za pauzu.';
        speakChain = speakChain.catch(function () {}).then(function () {
            return playChunkQueue(chunks, token);
        });
        return speakChain;
    }

    async function handleLocalPlaybackCommand(message) {
        const cmd = String(message || '').replace(/\s+/g, ' ').trim();
        if (isStopCommand(cmd)) {
            addBubble('user', cmd);
            pauseSpeaking();
            addBubble('assistant', 'Pauza. Recite nastavi da nastavi čitanje.');
            if (!listening && useWebSpeech) {
                startListening({ keepSpeech: true });
            }
            return true;
        }
        if (isResumeCommand(cmd)) {
            addBubble('user', cmd);
            if (!remainingSpeakChunks.length) {
                addBubble('assistant', 'Nema pauziranog čitanja. Recite pročitaj ponudu ili ponovi.');
                statusEl.textContent = 'Nema pauziranog čitanja.';
                if (!listening && useWebSpeech) {
                    startListening({ keepSpeech: true });
                }
                return true;
            }
            addBubble('assistant', 'Nastavljam čitanje.');
            if (useWebSpeech && !listening) {
                startListening({ keepSpeech: true });
            }
            const result = await resumeSpeaking();
            statusEl.textContent = result && result.paused
                ? 'Pauza. Recite nastavi da nastavi čitanje, ili drugu naredbu pa pošalji.'
                : (listenAgain ? 'Gotovo. Recite sledeću naredbu, pa kažite pošalji.' : 'Čeka naredbu.');
            if (listenAgain && !stopped && !speakPaused && useWebSpeech && !listening) {
                startListening({ keepSpeech: true });
            }
            return true;
        }
        return false;
    }

    async function ask(message) {
        if (await handleLocalPlaybackCommand(message)) {
            return { ok: true, intent: 'playback_control' };
        }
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
        listenAgain = ['search_offers', 'list_materijal', 'read_offer', 'review_offers', 'decide_offer', 'awaiting_comment', 'next_offer', 'start_approval', 'ask_offer_price', 'ask_offer_partner', 'ask_offer_category'].indexOf(data.intent) !== -1;
        if (data.intent === 'read_offer' || data.intent === 'review_offers' || data.intent === 'next_offer' || data.intent === 'previous_offer') {
            clearPausedReading();
        }
        statusEl.textContent = 'Čitam odgovor naglas… Recite stop za pauzu.';
        if (useWebSpeech && !listening) {
            startListening({ keepSpeech: true });
        }
        const keepPause = speakPaused && ['ask_offer_price', 'ask_offer_partner', 'ask_offer_category'].indexOf(data.intent) !== -1;
        const spoken = await speak(data.speak || data.answer || '', keepPause ? { keepPause: true } : undefined);
        if (spoken && spoken.paused) {
            statusEl.textContent = 'Pauza. Recite nastavi da nastavi čitanje, ili drugu naredbu pa pošalji.';
            if (useWebSpeech && !listening) {
                startListening({ keepSpeech: true });
            }
            return data;
        }
        if (keepPause && remainingSpeakChunks.length) {
            speakPaused = true;
            statusEl.textContent = 'Pauza. Recite nastavi za ostatak čitanja, ili drugu naredbu pa pošalji.';
            if (useWebSpeech && !listening) {
                startListening({ keepSpeech: true });
            }
            return data;
        }
        statusEl.textContent = listenAgain
            ? 'Gotovo. Recite sledeću naredbu, pa kažite pošalji.'
            : 'Čeka naredbu.';
        if (listenAgain && !stopped && useWebSpeech && !listening) {
            startListening({ keepSpeech: true });
        }
        return data;
    }

    function setListeningUi(on) {
        listening = on;
        pocni.classList.toggle('d-none', on);
        stopBtn.classList.toggle('d-none', !on);
        if (sendVoiceBtn) {
            sendVoiceBtn.classList.toggle('d-none', !on);
        }
    }

    function stopMediaTracks() {
        if (mediaStream) {
            mediaStream.getTracks().forEach(function (track) { track.stop(); });
            mediaStream = null;
        }
        mediaRecorder = null;
        audioChunks = [];
    }

    function pickRecorderMime() {
        if (!window.MediaRecorder || !MediaRecorder.isTypeSupported) {
            return '';
        }
        const types = isIOS
            ? ['audio/mp4', 'audio/aac', 'audio/wav']
            : ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4'];
        return types.find(function (type) { return MediaRecorder.isTypeSupported(type); }) || '';
    }

    function commandFromTranscript(text) {
        const raw = String(text || '').replace(/\s+/g, ' ').trim();
        const split = splitSendCommand(raw);
        return split === null ? raw : split;
    }

    async function transcribeBlob(blob, filename) {
        const body = new FormData();
        body.append('audio', blob, filename);
        const res = await fetch(transcribeUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: body,
        });
        const data = await res.json().catch(function () { return {}; });
        if (!res.ok || !data.text) {
            throw new Error(data.message || 'Nisam uspela da prepišem naredbu.');
        }
        return String(data.text);
    }

    function startIosListening() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || !window.MediaRecorder) {
            statusEl.textContent = 'Mikrofon nije dostupan. Ukucajte naredbu ispod.';
            typed.focus();
            return;
        }
        navigator.mediaDevices.getUserMedia({ audio: true, video: false }).then(function (stream) {
            mediaStream = stream;
            audioChunks = [];
            const mime = pickRecorderMime();
            mediaRecorder = mime ? new MediaRecorder(stream, { mimeType: mime }) : new MediaRecorder(stream);
            mediaRecorder.ondataavailable = function (ev) {
                if (ev.data && ev.data.size) {
                    audioChunks.push(ev.data);
                }
            };
            try {
                mediaRecorder.start(250);
            } catch (e) {
                mediaRecorder.start();
            }
            setListeningUi(true);
            statusEl.textContent = isIOS
                ? 'Slušam. Kad završite, pritisnite Pošalji.'
                : 'Slušam naredbu. Na kraju recite pošalji.';
        }).catch(function () {
            setListeningUi(false);
            statusEl.textContent = 'Dozvolite mikrofon u Chromeu, ili ukucajte naredbu.';
            typed.focus();
        });
    }

    async function sendIosRecording() {
        if (!mediaRecorder || mediaRecorder.state === 'inactive') {
            return;
        }
        sending = true;
        statusEl.textContent = 'Prepisujem naredbu…';
        keepSafariSpeechAlive('Tražim odgovor.');
        const recorder = mediaRecorder;
        const mime = recorder.mimeType || 'audio/mp4';
        const ext = mime.indexOf('webm') !== -1 ? 'webm' : (mime.indexOf('wav') !== -1 ? 'wav' : 'm4a');
        const blob = await new Promise(function (resolve, reject) {
            recorder.onstop = function () {
                resolve(new Blob(audioChunks, { type: mime }));
            };
            recorder.onerror = function () {
                reject(new Error('Snimanje nije uspelo.'));
            };
            try {
                if (recorder.state === 'recording') {
                    recorder.requestData();
                }
            } catch (e) {}
            try {
                recorder.stop();
            } catch (e) {
                reject(e);
            }
        });
        stopMediaTracks();
        setListeningUi(false);
        try {
            const text = commandFromTranscript(await transcribeBlob(blob, 'naredba.' + ext));
            heardEl.textContent = text;
            if (!text) {
                safariHold = false;
                safariQueued = null;
                statusEl.textContent = 'Nisam čula naredbu. Pritisnite Počni ponovo.';
                sending = false;
                return;
            }
            await ask(text);
        } catch (err) {
            safariHold = false;
            safariQueued = null;
            addBubble('assistant', err.message || 'Greška pri slanju.');
            statusEl.textContent = 'Greška. Pritisnite Počni ponovo.';
        } finally {
            sending = false;
        }
    }

    function submitVoiceCommand(text) {
        const command = String(text || '').replace(/\s+/g, ' ').trim();
        if (!command || sending) {
            return;
        }
        if (command === lastSubmitted) {
            return;
        }
        sending = true;
        lastSubmitted = command;
        try { recognition?.stop(); } catch (e) {}
        setListeningUi(false);
        draftFinal = '';
        heardEl.textContent = command;
        ask(command).catch(function (err) {
            addBubble('assistant', err.message || 'Greška pri slanju.');
            statusEl.textContent = 'Greška. Pritisnite Počni ponovo.';
        }).finally(function () {
            sending = false;
            window.setTimeout(function () {
                if (lastSubmitted === command) {
                    lastSubmitted = '';
                }
            }, 1500);
        });
    }

    function startListening(opts) {
        const keepSpeech = !!(opts && opts.keepSpeech);
        const resumeDraft = !!(opts && opts.resumeDraft);
        if (listening) {
            return;
        }
        if (!useWebSpeech) {
            stopped = false;
            sending = false;
            startIosListening();
            return;
        }
        stopped = false;
        sending = false;
        if (!resumeDraft) {
            draftFinal = '';
            heardEl.textContent = '';
            lastSubmitted = '';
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
            if (speakingActive) {
                statusEl.textContent = 'Čitam… Recite stop za pauzu.';
            } else if (speakPaused) {
                statusEl.textContent = 'Pauza. Recite nastavi da nastavi čitanje, ili drugu naredbu pa pošalji.';
            } else {
                statusEl.textContent = draftFinal
                    ? 'Slušam. Recite pošalji kada je naredba gotova.'
                    : 'Slušam naredbu. Na kraju recite pošalji.';
            }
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
            let newFinal = '';
            let interim = '';
            for (let i = ev.resultIndex; i < ev.results.length; i++) {
                const piece = ev.results[i][0].transcript;
                if (ev.results[i].isFinal) {
                    newFinal += piece;
                } else {
                    interim += piece;
                }
            }
            if (newFinal.trim()) {
                draftFinal = (draftFinal + ' ' + newFinal).replace(/\s+/g, ' ').trim();
            }
            const live = (draftFinal + ' ' + interim).replace(/\s+/g, ' ').trim();
            heardEl.textContent = live;

            // Barge-in: stop / nastavi bez „pošalji” dok čita ili je pauza
            if (speakingActive && isStopCommand(live)) {
                draftFinal = '';
                heardEl.textContent = 'stop';
                pauseSpeaking();
                addBubble('user', 'stop');
                addBubble('assistant', 'Pauza. Recite nastavi da nastavi čitanje.');
                return;
            }
            if (speakPaused && !speakingActive && newFinal.trim() && isResumeCommand(newFinal.trim())) {
                draftFinal = '';
                heardEl.textContent = 'nastavi';
                handleLocalPlaybackCommand('nastavi');
                return;
            }
            if (speakPaused && !speakingActive && isStopCommand(live)) {
                draftFinal = '';
                heardEl.textContent = 'stop';
                statusEl.textContent = 'Već je pauza. Recite nastavi ili drugu naredbu pa pošalji.';
                return;
            }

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
            if (newFinal.trim()) {
                statusEl.textContent = speakingActive
                    ? 'Čitam… Recite stop za pauzu, ili naredbu pa pošalji.'
                    : 'Snimam. Recite pošalji kada je naredba gotova.';
            }
        };
        try {
            recognition.start();
        } catch (e) {
            statusEl.textContent = 'Mikrofon nije mogao da krene. Pritisnite Počni ponovo.';
        }
    }

    pocni.addEventListener('click', function () {
        stopped = false;
        safariHold = false;
        safariQueued = null;
        unlockSpeech();
        loadVoices();
        if (isSafariKit) {
            startListening();
            return;
        }
        speak('Slušam. Recite naredbu, pa pošalji.', { save: false }).then(function () {
            startListening({ keepSpeech: true });
        });
    });
    if (sendVoiceBtn) {
        sendVoiceBtn.addEventListener('click', function () {
            if (isSafariKit || !useWebSpeech) {
                sendIosRecording();
                return;
            }
            const text = commandFromTranscript(draftFinal || heardEl.textContent);
            if (!text) {
                statusEl.textContent = 'Nema naredbe. Recite šta treba, pa pošalji.';
                return;
            }
            submitVoiceCommand(text);
        });
    }
    stopBtn.addEventListener('click', function () {
        if (speakingActive || remainingSpeakChunks.length) {
            pauseSpeaking();
            addBubble('assistant', 'Pauza. Recite nastavi da nastavi čitanje.');
            if (useWebSpeech && !listening) {
                startListening({ keepSpeech: true });
            }
            return;
        }
        stopped = true;
        sending = false;
        listenAgain = false;
        draftFinal = '';
        heardEl.textContent = '';
        safariHold = false;
        safariQueued = null;
        clearPausedReading();
        try { recognition?.stop(); } catch (e) {}
        stopMediaTracks();
        stopSpeakWatchdog();
        stopServerAudio();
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
        speakPaused = false;
        safariHold = false;
        safariQueued = null;
        remainingSpeakChunks = chunkText(lastSpeak);
        statusEl.textContent = 'Čitam odgovor naglas… Recite stop za pauzu.';
        if (useWebSpeech && !listening) {
            startListening({ keepSpeech: true });
        }
        resumeSpeaking().then(function (result) {
            statusEl.textContent = result && result.paused
                ? 'Pauza. Recite nastavi da nastavi čitanje, ili drugu naredbu pa pošalji.'
                : 'Gotovo.';
        });
    });
    form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        const text = typed.value.trim();
        if (!text) {
            return;
        }
        typed.value = '';
        keepSafariSpeechAlive('Tražim odgovor.');
        ask(text).catch(function (err) {
            safariHold = false;
            safariQueued = null;
            addBubble('assistant', err.message || 'Greška pri slanju.');
        });
    });

    if (useWebSpeech) {
        statusEl.textContent = 'Chrome: Počni, recite naredbu, pa kažite pošalji.';
    } else if (isIOS) {
        statusEl.textContent = 'Chrome na iPhoneu: Počni, recite naredbu, pa pritisnite Pošalji.';
    } else {
        statusEl.textContent = 'Glas nije dostupan. Ukucajte naredbu.';
    }
})();
</script>
@endpush
@endsection
