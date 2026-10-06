@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4" style="max-width: 980px;">
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold mb-1">Zapisnik Sastanka #{{ $zapisnik->id }}</h2>
            <p class="text-muted mb-0">
                {{ $zapisnik->project?->name ? 'Projekat: '.$zapisnik->project->name : 'Bez projekta' }}
                · <span class="badge bg-primary">{{ $zapisnik->meetingTypeLabel() }}</span>
                @if($zapisnik->meeting_type === 'kooperanti' && $zapisnik->grupaRadova)
                    · <span class="badge bg-secondary">{{ trim(($zapisnik->grupaRadova->sifra ? $zapisnik->grupaRadova->sifra.' — ' : '').$zapisnik->grupaRadova->naziv) }}</span>
                @endif
                @if($zapisnik->user)
                    · kreirao: {{ $zapisnik->user->name }}
                @endif
                · status <span class="badge {{ $zapisnik->statusBadgeClass() }}">{{ $zapisnik->statusLabel() }}</span>
            </p>
        </div>
        <div class="d-flex gap-2">
            @if($canEdit ?? false)
                @include('notifications.partials.zapisnik-send-email-button', ['zapisnik' => $zapisnik])
            @endif
            <a href="{{ route('meeting.zapisnik.index', ['project_id' => $zapisnik->project_id]) }}" class="btn btn-outline-secondary btn-sm">← Lista</a>
        </div>
    </div>

    @php $canEdit = $canEdit ?? false; @endphp
    @if(! $canEdit)
        <div class="alert alert-info py-2">
            <strong>Samo pregled.</strong> Nisi autor ovog zapisnika — možeš pogledati sadržaj i preuzeti Word, bez izmena.
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    @if($zapisnik->manual_docx_path)
        <div class="card mb-3 border-success">
            <div class="card-header bg-success text-white fw-semibold">Ručno izrađen Word zapisnik</div>
            <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <div class="fw-semibold">{{ $zapisnik->manual_docx_original_name ?: 'Zapisnik_sastanka.docx' }}</div>
                    <div class="small text-muted">
                        Dodat {{ $zapisnik->manual_docx_uploaded_at?->format('d.m.Y H:i') ?: $zapisnik->created_at?->format('d.m.Y H:i') }}
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('meeting.zapisnik.manual-word.download', $zapisnik) }}"
                       class="btn btn-success">Preuzmi Word</a>
                    @if(($canEdit ?? false) && ! $zapisnik->isReadyForSend())
                        <form method="POST" action="{{ route('meeting.zapisnik.ready', $zapisnik) }}" class="d-inline"
                              onsubmit="return confirm('Označiti ovaj Word zapisnik kao gotov? Posle toga može mejl.');">
                            @csrf
                            <input type="hidden" name="confirmed" value="1">
                            <button type="submit" class="btn btn-dark">Označi gotov</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    @endif

    @php
        $whOk = ($whisperHealth['status'] ?? '') === 'OK';
        $panelUrl = rtrim((string) config('whisper.panel_url', config('whisper.base_url')), '/');
        $whisperBase = rtrim((string) config('whisper.base_url'), '/');
        $whQueued = (int) ($whisperHealth['queue_size'] ?? 0);
        $whBusy = $whOk && (!empty($whisperHealth['busy']) || $whQueued > 0);
        $aiBusyGlobal = !empty($aiServiceBusy);
    @endphp
    <div class="mb-3 d-flex flex-wrap gap-2 align-items-center">
        <span class="badge {{ $whOk ? 'bg-success' : 'bg-warning text-dark' }}">
            Whisper {{ $whOk ? 'Online' : 'nije dostupan' }}
        </span>
        @if($whBusy)
            <span class="badge bg-warning text-dark">Whisper zauzet{{ $whQueued > 0 ? ' · u redu: '.$whQueued : '' }}</span>
        @endif
        @if($aiBusyGlobal)
            <span class="badge bg-warning text-dark">AI obrada zauzeta</span>
        @endif
        @if(!empty($zapisnik->whisper_status))
            @php
                $whJob = (string) $zapisnik->whisper_status;
                $whJobClass = match ($whJob) {
                    'done' => 'bg-success',
                    'error', 'cancelled' => 'bg-danger',
                    'queued', 'processing', 'uploading' => 'bg-warning text-dark',
                    default => 'bg-info text-dark',
                };
            @endphp
            <span class="badge {{ $whJobClass }}" id="whisper-badge">Whisper job: {{ $whJob }}</span>
        @endif
        <a href="{{ $panelUrl }}/panel" class="btn btn-sm btn-dark" target="_blank" rel="noopener">
            Otvori Whisper panel
        </a>
    </div>

    @if($whBusy)
        <div class="alert alert-info py-2">
            <strong>Whisper je trenutno zauzet</strong> (obrađuje snimak ili ima red).
            Možeš poslati novi fajl — ući će u red — ili sačekaj i pokušaj kasnije ako želiš brži start.
            @if($whQueued > 0)
                <span class="d-block small mt-1">Trenutno u redu: {{ $whQueued }}.</span>
            @endif
        </div>
    @endif
    @if($aiBusyGlobal && ! in_array((string) $zapisnik->ai_status, ['queued', 'processing'], true))
        <div class="alert alert-warning py-2">
            <strong>AI obrada je zauzeta</strong> drugim zapisnikom.
            Pokušaj ponovo za nekoliko minuta — Ollama na PC-u radi jedan posao odjednom.
        </div>
    @endif

    @if(! $whOk)
        @php
            $whErr = (string) ($whisperHealth['error'] ?? '');
            $whHung = str_contains($whErr, 'timed out') || str_contains($whErr, 'cURL error 28');
        @endphp
        <div class="alert alert-warning">
            <strong>Whisper trenutno nije dostupan.</strong>
            Lista i Word i dalje rade; transkripcija audio-snimka neće raditi dok se servis ne podigne.
            <div class="small mt-2">
                Server zove <code>{{ $whisperBase ?: '(prazan WHISPER_BASE_URL)' }}</code>
                (WSL Whisper preko tunela na Hetzner host port 8000).
            </div>
            @if($whHung)
                <div class="small mt-1">
                    Tunel visí ili Whisper ne odgovara (nije connection refused — zato stranica ranije čeka 30 s).
                </div>
            @elseif($whErr !== '')
                <div class="small mt-1 text-muted">{{ \Illuminate\Support\Str::limit($whErr, 180) }}</div>
            @endif
            <ol class="mb-0 mt-2 small">
                <li>Na WSL (RTX 3050): <code>cd ~/whisper-api && bash restart-whisper.sh</code>
                    ili trajno: <code>bash install-whisper-service.sh</code> (systemd <code>Restart=always</code>)</li>
                <li>Provera: <code>curl -sS --max-time 5 http://127.0.0.1:8000/health</code></li>
                <li>Ako lokalno radi, a Collision ne vidi: ponovo SSH reverse tunel za port 8000 ka Hetzneru.</li>
                <li>Provera sa servera:
                    <code>docker exec php-fpm curl -sS --max-time 5 http://172.19.0.1:8000/health</code></li>
            </ol>
        </div>
    @endif

    @if((string) $zapisnik->whisper_status === 'error')
        <div class="alert alert-danger" id="whisper-job-error">
            <strong>Transkripcija nije uspela.</strong>
            @if(!empty($whisperJobError))
                <div class="mt-2">{{ $whisperJobError }}</div>
            @else
                <div class="small mt-2">
                    Prethodni pokušaj nije ušao u Whisper red (najčešće Chrome WebM). Servis je online — pošalji snimak ponovo.
                </div>
            @endif
            @if($canEdit && $zapisnik->audio_path)
                <form method="POST" action="{{ route('meeting.zapisnik.audio.retry', $zapisnik) }}" class="mt-3 mb-0">
                    @csrf
                    <button class="btn btn-danger">Pošalji ponovo sačuvani snimak</button>
                    @if($zapisnik->audio_original_name)
                        <span class="small text-muted ms-2">{{ $zapisnik->audio_original_name }}</span>
                    @endif
                </form>
            @endif
        </div>
    @endif

    @if($canEdit)
    {{-- Korak 1 --}}
    <div class="card mb-3 border-primary">
        <div class="card-header bg-primary text-white fw-semibold">1. Audio → transkript</div>
        <div class="card-body">
            <div class="border rounded p-3 mb-3 bg-light" id="zapisnik-rec-card">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <strong class="me-1">Snimi na stranici</strong>
                    <span class="badge bg-secondary" id="rec-timer">00:00</span>
                    <span class="small text-muted" id="rec-status">Spremano — snimak se ne čuva online.</span>
                </div>
                @if(($recordMode ?? null) === 'mic')
                    <div class="alert alert-danger py-2 mb-2" id="rec-start-banner">
                        Spremno za snimanje uživo (mikrofon). Kliknite da počnete — browser će zatražiti dozvolu.
                        <button type="button" class="btn btn-danger btn-sm ms-2" id="rec-go-btn">Počni snimanje</button>
                    </div>
                @elseif(($recordMode ?? null) === 'tab')
                    <div class="alert alert-primary py-2 mb-2" id="rec-start-banner">
                        Online sastanak: kliknite, izaberite <strong>Chrome Tab</strong> (Teams/Meet/Zoom)
                        i uključite <strong>Share tab audio</strong>. Preporučene su slušalice.
                        <button type="button" class="btn btn-primary btn-sm mt-2 d-block" id="rec-go-btn">
                            Počni snimanje (mikrofon + tab)
                        </button>
                    </div>
                @endif
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn {{ ($recordMode ?? null) === 'mic' ? 'btn-danger' : 'btn-outline-danger' }}" id="rec-start-btn">● Snimaj mikrofon</button>
                    <button type="button" class="btn {{ ($recordMode ?? null) === 'tab' ? 'btn-primary' : (($recordMode ?? null) === 'mic' ? 'btn-outline-primary' : 'btn-primary') }}" id="rec-tab-start-btn">
                        ● Snimaj mikrofon + drugi tab
                    </button>
                    <button type="button" class="btn btn-outline-dark" id="rec-stop-btn" disabled>■ Zaustavi i preuzmi</button>
                </div>
                <div class="alert alert-info small mt-2 mb-0 py-2">
                    Za Teams/Meet/Zoom u browseru izaberite „Snimaj mikrofon + drugi tab“, zatim u Chrome prozoru
                    izaberite odgovarajući <strong>Chrome Tab</strong> i uključite <strong>Share tab audio</strong>.
                    Preporučene su slušalice da se izbegne eho.
                </div>
                <div class="alert alert-warning small mt-2 mb-0 py-2">
                    <strong>Važno:</strong> snimak se <strong>ne čuva online</strong> (ni na serveru ni na Drive-u).
                    Morate ga <strong>preuzeti</strong> na računar (Downloads) preko dugmeta „Zaustavi i preuzmi“.
                    Ako zatvorite stranicu pre preuzimanja, snimak se gubi.
                    Kad budete spremni, izaberite preuzeti fajl ispod i pošaljite na Whisper.
                </div>
            </div>

            <form method="POST" action="{{ route('meeting.zapisnik.audio', $zapisnik) }}" enctype="multipart/form-data" class="row g-2 align-items-end" id="whisper-upload-form">
                @csrf
                <div class="col-md-8">
                    <label class="form-label">Audio fajl (mp3, wav, m4a, webm…)</label>
                    <input type="file" name="audio" class="form-control" accept="audio/*,video/mp4,.mp3,.wav,.m4a,.ogg,.aac,.webm" required>
                    @if($zapisnik->audio_original_name)
                        <div class="small text-muted mt-1">Poslednji: {{ $zapisnik->audio_original_name }}</div>
                    @endif
                </div>
                <div class="col-md-4">
                    @php $whMineBusy = in_array((string) $zapisnik->whisper_status, ['queued', 'processing', 'uploading'], true); @endphp
                    <button class="btn btn-primary w-100" id="whisper-upload-btn" @disabled($whMineBusy)>
                        @if($whMineBusy)
                            Transkripcija u toku…
                        @elseif($whBusy)
                            Pošalji u red (Whisper zauzet)
                        @else
                            Pošalji na Whisper
                        @endif
                    </button>
                </div>
            </form>

            <div class="mt-3">
                <label class="form-label">Sirovi transkript (Whisper)</label>
                @php
                    $rawShow = trim((string) ($zapisnik->transcript_raw ?? '')) !== ''
                        ? $zapisnik->transcript_raw
                        : $zapisnik->transcript;
                @endphp
                <textarea id="transcript-live" class="form-control" rows="10" readonly
                    placeholder="Posle Whisper-a ovde će biti sirovi tekst sa snimka…">{{ $rawShow }}</textarea>
                <div class="small text-muted mt-1" id="whisper-poll-msg">
                    @if(in_array($zapisnik->whisper_status, ['queued', 'processing', 'uploading'], true))
                        @if($zapisnik->whisper_status === 'queued')
                            U redu — čeka da se prethodni Whisper job završi. Stranica proverava status…
                        @elseif($zapisnik->whisper_status === 'uploading')
                            Slanje na Whisper…
                        @else
                            Transkripcija u toku — stranica proverava status…
                        @endif
                    @else
                        Korak 1 = samo prepoznavanje govora. Sređivanje u zapisnik je korak 2 (Ollama). Sirovi tekst se čuva odvojeno i ne briše se AI obradom.
                    @endif
                </div>
            </div>
        </div>
    </div>
    @endif

    @if($canEdit)
    {{-- Korak 2: AI nad gotovim Whisper transkriptom --}}
    <div class="card mb-3 border-warning">
        <div class="card-header bg-warning fw-semibold">2. AI obrada → profesionalni zapisnik</div>
        <div class="card-body">
            <p class="mb-2">
                Uzima <strong>sirovi Whisper transkript</strong> i izdvaja teme, dogovore, probleme, otvorena pitanja i zadatke
                (isti princip kao ChatGPT uputstvo). <strong>Ne šalje audio ponovo na Whisper.</strong>
            </p>
            @php
                $rawForAi = trim((string) ($zapisnik->transcript_raw ?? ''));
                $hasTranscript = $rawForAi !== '' || trim((string) $zapisnik->transcript) !== '';
                $aiSource = $rawForAi !== '' ? $rawForAi : (string) $zapisnik->transcript;
                $aiBusy = in_array((string) $zapisnik->ai_status, ['queued', 'processing'], true);
            @endphp
            @if($aiBusy)
                <div class="alert alert-warning mb-0" id="ai-poll-box" role="status" aria-live="polite">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <div class="spinner-border spinner-border-sm" aria-hidden="true"></div>
                        <strong>AI obrada zapisnika je u toku…</strong>
                    </div>
                    <div class="progress mb-2" style="height: 8px;">
                        <div class="progress-bar progress-bar-striped progress-bar-animated bg-warning"
                             style="width: 100%"></div>
                    </div>
                    <div id="ai-poll-msg">status: {{ $zapisnik->ai_status }}</div>
                    <div class="small fw-semibold mt-1">Proteklo: <span class="ai-elapsed">00:00</span></div>
                    <div class="small text-muted mt-1">
                        Stranica automatski proverava status. Možeš ostaviti ovaj tab otvoren.
                    </div>
                </div>
            @elseif(($zapisnik->ai_status ?? '') === 'error')
                <div class="alert alert-danger">
                    AI obrada nije uspela: {{ $zapisnik->ai_error ?: 'nepoznata greška' }}
                </div>
            @endif
            @if(! $hasTranscript)
                <div class="alert alert-light border mb-0">
                    Prvo završi korak 1 (audio → Whisper). Kad se pojavi transkript, ovde pokreni AI obradu.
                </div>
            @elseif(! $aiBusy)
                @if(!empty($aiServiceBusy))
                    <div class="alert alert-warning">
                        AI servis je zauzet. Dugme je privremeno onemogućeno — osveži stranicu za nekoliko minuta.
                    </div>
                @endif
                <form method="POST" action="{{ route('meeting.zapisnik.ai-format', $zapisnik) }}" id="ai-format-form">
                    @csrf
                    <input type="hidden" name="transcript" id="ai-transcript-input" value="{{ $aiSource }}">
                    <div class="mb-3" style="max-width: 520px;">
                        <label class="form-label fw-semibold">Tip sastanka (za AI obradu)</label>
                        <select name="meeting_type" id="ai-meeting-type" class="form-select" required @disabled(!empty($aiServiceBusy))>
                            @foreach(\App\Models\MeetingZapisnik::MEETING_TYPES as $key => $label)
                                <option value="{{ $key }}" @selected(old('meeting_type', $zapisnik->meeting_type ?: 'koordinacioni') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">
                            Isto kao u uputstvu: koordinacioni (po projektima), kooperanti, interni, investitori.
                        </div>
                    </div>
                    <div class="mb-3" id="ai-grupa-wrap" style="max-width: 520px;">
                        <label class="form-label fw-semibold">Grupa radova</label>
                        <select name="grupa_radova_id" id="ai-grupa-radova" class="form-select" @disabled(!empty($aiServiceBusy))>
                            <option value="">— izaberi grupu —</option>
                            @foreach(($grupeRadova ?? []) as $g)
                                <option value="{{ $g->id }}" @selected((int) old('grupa_radova_id', $zapisnik->grupa_radova_id) === (int) $g->id)>
                                    {{ trim(($g->sifra ? $g->sifra.' — ' : '').$g->naziv) }}
                                </option>
                            @endforeach
                        </select>
                        <div class="form-text">Prikazuje se samo za sastanak sa kooperantima — AI fokusira izabranu grupu radova.</div>
                    </div>
                    <button type="submit" class="btn btn-warning btn-lg" id="ai-format-submit"
                            @disabled(!empty($aiServiceBusy))>
                        {{ !empty($aiServiceBusy) ? 'AI zauzet — pokušaj kasnije' : 'Pokreni AI obradu (Ollama)' }}
                    </button>
                    <div class="alert alert-warning mt-3 d-none" id="ai-start-indicator"
                         role="status" aria-live="assertive">
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <div class="spinner-border spinner-border-sm" aria-hidden="true"></div>
                            <strong>AI obrada se pokreće — sačekaj…</strong>
                        </div>
                        <div class="progress mb-2" style="height: 8px;">
                            <div class="progress-bar progress-bar-striped progress-bar-animated bg-warning"
                                 style="width: 100%"></div>
                        </div>
                        <div class="small">Proteklo: <span class="ai-elapsed">00:00</span></div>
                    </div>
                    <div class="form-text mt-2">
                        Radi u pozadini. Prvo <code>llama3.1:8b</code> (brzo), pa fallback iz Whisper teksta ako AI ne stigne.
                    </div>
                </form>
            @endif
        </div>
    </div>
    @endif

    {{-- Korak 3 --}}
    <div class="card mb-3">
        <div class="card-header fw-semibold">{{ $canEdit ? '3. Pregled / izmena zapisnika (Word / PDF)' : 'Pregled zapisnika' }}</div>
        <div class="card-body">
            @if($canEdit)
            <p class="small text-muted mb-3">Posle AI obrade proveri i po potrebi ispravi, pa sačuvaj i preuzmi Word.</p>
            <form method="POST" action="{{ route('meeting.zapisnik.format', $zapisnik) }}">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Projekat</label>
                        <select name="project_id" class="form-select">
                            <option value="">—</option>
                            @foreach($projects as $p)
                                <option value="{{ $p->id }}" @selected((int)$zapisnik->project_id === (int)$p->id)>{{ $p->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Naslov</label>
                        <input type="text" name="title" class="form-control" value="{{ old('title', $zapisnik->title) }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Tip sastanka</label>
                        <select name="meeting_type" id="format-meeting-type" class="form-select" required>
                            @foreach(\App\Models\MeetingZapisnik::MEETING_TYPES as $key => $label)
                                <option value="{{ $key }}" @selected(old('meeting_type', $zapisnik->meeting_type ?: 'koordinacioni') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6" id="format-grupa-wrap">
                        <label class="form-label">Grupa radova</label>
                        <select name="grupa_radova_id" id="format-grupa-radova" class="form-select">
                            <option value="">—</option>
                            @foreach(($grupeRadova ?? []) as $g)
                                <option value="{{ $g->id }}" @selected((int) old('grupa_radova_id', $zapisnik->grupa_radova_id) === (int) $g->id)>
                                    {{ trim(($g->sifra ? $g->sifra.' — ' : '').$g->naziv) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Broj sastanka</label>
                        <input type="text" name="meeting_number" class="form-control"
                               value="{{ old('meeting_number', $zapisnik->meeting_number) }}"
                               placeholder="npr. 003/26">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Datum sastanka</label>
                        <input type="date" name="meeting_date" class="form-control"
                               value="{{ old('meeting_date', optional($zapisnik->meeting_date)->format('Y-m-d')) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Datum izrade zapisnika</label>
                        <input type="date" name="record_date" class="form-control"
                               value="{{ old('record_date', optional($zapisnik->record_date)->format('Y-m-d')) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Mesto</label>
                        <input type="text" name="location" class="form-control" value="{{ old('location', $zapisnik->location) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Mesto čuvanja / fajl</label>
                        <input type="text" name="storage_location" class="form-control"
                               value="{{ old('storage_location', $zapisnik->storage_location ?: 'Server') }}">
                    </div>
                    <div class="col-12 coordination-only mb-n2">
                        <div class="fw-semibold">Trajanje koordinacionog sastanka</div>
                        <div class="small text-muted">Unesite vreme početka i vreme završetka.</div>
                    </div>
                    <div class="col-md-2 coordination-only">
                        <label class="form-label">Vreme početka</label>
                        <input type="time" name="start_time" class="form-control"
                               value="{{ old('start_time', $zapisnik->start_time ? substr($zapisnik->start_time, 0, 5) : '') }}">
                    </div>
                    <div class="col-md-2 coordination-only">
                        <label class="form-label">Vreme završetka</label>
                        <input type="time" name="end_time" class="form-control"
                               value="{{ old('end_time', $zapisnik->end_time ? substr($zapisnik->end_time, 0, 5) : '') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Izlazni format</label>
                        <select name="export_format" class="form-select">
                            <option value="docx" @selected(old('export_format', $zapisnik->export_format) === 'docx')>Word (.docx)</option>
                            <option value="pdf" @selected(old('export_format', $zapisnik->export_format) === 'pdf')>PDF (štampa iz pregledača)</option>
                        </select>
                    </div>
                    <div class="col-12" id="participants-picker">
                        <label class="form-label" for="participants-search">Ko je prisustvovao sastanku</label>
                        <div id="participants-chips" class="d-flex flex-wrap gap-2 mb-2"></div>
                        <div class="position-relative">
                            <div class="input-group">
                                <input type="text"
                                       id="participants-search"
                                       class="form-control"
                                       placeholder="Pretraži po emailu korisnika ili upiši mejl…"
                                       autocomplete="off">
                                <button type="button" class="btn btn-outline-dark" id="participants-add-email">
                                    Dodaj email
                                </button>
                            </div>
                            <ul id="participants-results" class="list-group position-absolute w-100 shadow-sm mt-1" style="z-index: 20; max-height: 240px; overflow: auto;"></ul>
                        </div>
                        <textarea name="participants" id="participants-value" class="d-none">{{ old('participants', $zapisnik->participants) }}</textarea>
                        <div class="form-text">
                            Kucajte email — prikazuju se svi korisnici. Ako osobe nema u sistemu, dopišite mejl i kliknite
                            <strong>Dodaj email</strong> (ili Enter).
                        </div>
                    </div>
                    <div class="col-12 coordination-only">
                        <label class="form-label">Ko je odsustvovao sa sastanka</label>
                        <textarea name="absent_participants" class="form-control" rows="2">{{ old('absent_participants', $zapisnik->absent_participants) }}</textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Dnevni red / agenda</label>
                        <textarea name="agenda" class="form-control" rows="3">{{ old('agenda', $zapisnik->agenda) }}</textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Tok sastanka / diskusija (uredan tekst)</label>
                        <textarea name="transcript" id="transcript-edit" class="form-control" rows="18">{{ old('transcript', $zapisnik->transcript) }}</textarea>
                        <div class="form-text">
                            Posle AI: profesionalni zapisnik grupisan po aktivnim projektima (teme, konstatacije, zadaci).
                            Sirovi Whisper ostaje gore u koraku 1 i ne briše se.
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Zaključci</label>
                        <textarea name="conclusions" class="form-control" rows="5">{{ old('conclusions', $zapisnik->conclusions) }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Aktivnosti / zadaci</label>
                        <textarea name="action_items" class="form-control" rows="5">{{ old('action_items', $zapisnik->action_items) }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Zapisnik vodio i izradio</label>
                        <input type="text" name="prepared_by" class="form-control"
                               value="{{ old('prepared_by', $zapisnik->prepared_by ?: $zapisnik->user?->name) }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Zapisnik dostavljen</label>
                        <input type="text" name="distribution_list" class="form-control"
                               value="{{ old('distribution_list', $zapisnik->distribution_list ?: 'Učesnicima sastanka, Uprava kompanije') }}">
                    </div>
                </div>
                <button type="submit" class="btn btn-dark mt-3">Sačuvaj format</button>
            </form>
            @else
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="small text-muted">Datum</div>
                    <div>{{ optional($zapisnik->meeting_date)->format('d.m.Y') ?: '—' }}</div>
                </div>
                <div class="col-md-6">
                    <div class="small text-muted">Mesto</div>
                    <div>{{ $zapisnik->location ?: '—' }}</div>
                </div>
                <div class="col-12">
                    <div class="small text-muted">Učesnici</div>
                    <div class="white-space-pre-wrap">{{ $zapisnik->participants ?: '—' }}</div>
                </div>
                <div class="col-12">
                    <div class="small text-muted">Dnevni red / agenda</div>
                    <pre class="bg-light border rounded p-2 small mb-0" style="white-space: pre-wrap;">{{ $zapisnik->agenda ?: '—' }}</pre>
                </div>
                <div class="col-12">
                    <div class="small text-muted">Tok sastanka</div>
                    <pre class="bg-light border rounded p-2 small mb-0" style="white-space: pre-wrap; max-height: 420px; overflow:auto;">{{ $zapisnik->transcript ?: '—' }}</pre>
                </div>
                <div class="col-md-6">
                    <div class="small text-muted">Zaključci</div>
                    <pre class="bg-light border rounded p-2 small mb-0" style="white-space: pre-wrap;">{{ $zapisnik->conclusions ?: '—' }}</pre>
                </div>
                <div class="col-md-6">
                    <div class="small text-muted">Aktivnosti / zadaci</div>
                    <pre class="bg-light border rounded p-2 small mb-0" style="white-space: pre-wrap;">{{ $zapisnik->action_items ?: '—' }}</pre>
                </div>
            </div>
            @endif
        </div>
    </div>

    {{-- Korak 4 --}}
    <div class="card mb-3">
        <div class="card-header fw-semibold">{{ $canEdit ? '4. Prilozi (slike u Word)' : 'Prilozi' }}</div>
        <div class="card-body">
            @if($canEdit)
            <form method="POST" action="{{ route('meeting.zapisnik.attachments', $zapisnik) }}" enctype="multipart/form-data" class="row g-2 align-items-end">
                @csrf
                <div class="col-md-8">
                    <label class="form-label">Slike (više odjednom)</label>
                    <input type="file" name="images[]" class="form-control" accept="image/*" multiple required>
                </div>
                <div class="col-md-4">
                    <button class="btn btn-outline-primary w-100">Dodaj priloge</button>
                </div>
            </form>
            @endif

            @php $atts = is_array($zapisnik->attachments) ? $zapisnik->attachments : []; @endphp
            @if($atts !== [])
                <ul class="list-group mt-3">
                    @foreach($atts as $i => $att)
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <span>{{ $att['name'] ?? ('Prilog '.($i+1)) }}</span>
                            @if($canEdit)
                            <form method="POST" action="{{ route('meeting.zapisnik.attachments.remove', $zapisnik) }}">
                                @csrf
                                <input type="hidden" name="index" value="{{ $i }}">
                                <button class="btn btn-sm btn-outline-danger">Ukloni</button>
                            </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="text-muted small mb-0 mt-2">Još nema priloga.</p>
            @endif
        </div>
    </div>

    {{-- Korak 5 --}}
    <div class="card mb-3 {{ $zapisnik->isReadyForSend() ? 'border-success' : '' }}">
        <div class="card-header fw-semibold d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span>{{ $canEdit ? '5. Označi da je dokument spreman' : 'Spreman za slanje' }}</span>
            @if($zapisnik->isReadyForSend())
                <span class="badge bg-darkblue">Spreman za slanje</span>
            @endif
        </div>
        <div class="card-body">
            @php
                $driveFolderPath = $driveFolderPath ?? \App\Services\Meeting\ZapisnikReadyForSendService::DRIVE_FOLDER_MOM;
            @endphp
            @if($zapisnik->isReadyForSend())
                <div class="alert alert-success py-2">
                    Označeno {{ $zapisnik->ready_for_send_at?->format('d.m.Y H:i') }}
                    @if($zapisnik->readyForSendBy)
                        · {{ $zapisnik->readyForSendBy->name }}
                    @endif
                    @if($zapisnik->emailWasSent())
                        · obaveštenje poslato {{ $zapisnik->email_sent_at->format('d.m.Y H:i') }}
                    @endif
                </div>
            @else
                <p class="mb-3">
                    Pročitajte i ispravite zapisnik. Kad je tačan, označite ga spremnim —
                    učesnici odmah dobijaju obaveštenje (mejl i zvono u aplikaciji).
                    @if($zapisnik->project_id)
                        Word se čuva na Drive-u projekta u folderu
                        <code>{{ $driveFolderPath }}</code>.
                    @else
                        Nema projekta: Word ostaje u aplikaciji, ili otpremite gotov <code>.docx</code>.
                    @endif
                </p>
            @endif

            @if($zapisnik->drive_web_view_link)
                <p class="small mb-3">
                    Drive:
                    <a href="{{ $zapisnik->drive_web_view_link }}" target="_blank" rel="noopener">
                        {{ $zapisnik->drive_file_name ?: 'Otvori dokument' }}
                    </a>
                    @unless($zapisnik->isReadyForSend())
                        <span class="text-muted">(poslednja sačuvana verzija — posle izmene označite ponovo)</span>
                    @endunless
                </p>
            @endif

            @if($canEdit)
            <form method="POST" action="{{ route('meeting.zapisnik.ready', $zapisnik) }}" enctype="multipart/form-data">
                @csrf
                <div class="mb-3">
                    <label class="form-label">Gotov Word umesto generisanog (opciono)</label>
                    <input type="file" name="ready_docx" class="form-control"
                           accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document">
                    <div class="form-text">
                        Ako ostane prazno, pravi se Word iz sačuvanog formata
                        @if($zapisnik->manual_docx_path)
                            ili se koristi već otpremljeni fajl
                        @endif.
                    </div>
                </div>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="confirmed" value="1" id="ready-confirm" required>
                    <label class="form-check-label" for="ready-confirm">
                        Pročitao/la sam zapisnik, ispravke su unete, i dokument je spreman za slanje.
                        Učesnici će dobiti obaveštenje.
                    </label>
                </div>
                <button type="submit" class="btn {{ $zapisnik->isReadyForSend() ? 'btn-outline-dark' : 'btn-dark' }}">
                    {{ $zapisnik->isReadyForSend() ? 'Sačuvaj ponovo i pošalji obaveštenja' : 'Označi spreman i pošalji obaveštenja' }}
                </button>
            </form>
            @elseif(! $zapisnik->isReadyForSend())
                <p class="text-muted small mb-0">Još nije označen spremnim za slanje.</p>
            @endif
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-5">
        <a href="{{ route('meeting.zapisnik.export', $zapisnik) }}" class="btn btn-success btn-lg">
            @if($zapisnik->export_format === 'pdf')
                Otvori PDF pregled (štampa)
            @else
                Preuzmi Word (.docx)
            @endif
        </a>
        @if($canEdit ?? false)
            @include('notifications.partials.zapisnik-send-email-button', [
                'zapisnik' => $zapisnik,
                'btnClass' => 'btn btn-outline-dark btn-lg',
            ])
        @endif
    </div>
</div>
@if($canEdit ?? false)
    @include('notifications.partials.send-email-modal')
@endif
@endsection

@push('scripts')
<script>
(function () {
    function bindGrupaToggle(typeId, wrapId, selectId) {
        const typeSel = document.getElementById(typeId);
        const wrap = document.getElementById(wrapId);
        const grupa = selectId ? document.getElementById(selectId) : null;
        if (!typeSel || !wrap) return;
        function sync() {
            const show = typeSel.value === 'kooperanti';
            wrap.style.display = show ? '' : 'none';
            if (!show && grupa) grupa.value = '';
        }
        typeSel.addEventListener('change', sync);
        sync();
    }
    bindGrupaToggle('ai-meeting-type', 'ai-grupa-wrap', 'ai-grupa-radova');
    bindGrupaToggle('format-meeting-type', 'format-grupa-wrap', 'format-grupa-radova');

    const formatType = document.getElementById('format-meeting-type');
    const coordinationFields = document.querySelectorAll('.coordination-only');
    function syncCoordinationFields() {
        const show = formatType && formatType.value === 'koordinacioni';
        coordinationFields.forEach((field) => {
            field.style.display = show ? '' : 'none';
        });
    }
    if (formatType) {
        formatType.addEventListener('change', syncCoordinationFields);
        syncCoordinationFields();
    }
})();

(function () {
    const startBtn = document.getElementById('rec-start-btn');
    const tabStartBtn = document.getElementById('rec-tab-start-btn');
    const stopBtn = document.getElementById('rec-stop-btn');
    const timerEl = document.getElementById('rec-timer');
    const statusEl = document.getElementById('rec-status');
    const goBtn = document.getElementById('rec-go-btn');
    const recCard = document.getElementById('zapisnik-rec-card');
    const recordMode = @json($recordMode ?? null);
    if (!startBtn || !stopBtn) return;

    const baseName = @json('sastanak-'.$zapisnik->id.'-'.now()->format('Ymd-His'));
    let mediaStream = null;
    let recorder = null;
    let chunks = [];
    let tickTimer = null;
    let startedAt = 0;
    let mimeType = '';
    let sourceStreams = [];
    let audioContext = null;

    function pickMime() {
        const candidates = [
            'audio/webm;codecs=opus',
            'audio/webm',
            'audio/ogg;codecs=opus',
            'audio/mp4',
        ];
        for (const t of candidates) {
            if (window.MediaRecorder && MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(t)) {
                return t;
            }
        }
        return '';
    }

    function extFor(mime) {
        if (mime.includes('ogg')) return 'ogg';
        if (mime.includes('mp4') || mime.includes('m4a')) return 'm4a';
        return 'webm';
    }

    function formatSec(sec) {
        const m = String(Math.floor(sec / 60)).padStart(2, '0');
        const s = String(sec % 60).padStart(2, '0');
        return m + ':' + s;
    }

    function setStatus(text) {
        if (statusEl) statusEl.textContent = text;
    }

    function downloadBlob(blob) {
        const ext = extFor(blob.type || mimeType || 'audio/webm');
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = baseName + '.' + ext;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 2000);
    }

    function stopSourceStreams() {
        sourceStreams.forEach(stream => stream.getTracks().forEach(track => track.stop()));
        sourceStreams = [];
        if (mediaStream) {
            mediaStream.getTracks().forEach(track => track.stop());
            mediaStream = null;
        }
        if (audioContext) {
            audioContext.close().catch(() => {});
            audioContext = null;
        }
    }

    async function buildMixedStream(streams) {
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtx) {
            throw new Error('Browser ne podržava mešanje zvuka mikrofona i taba.');
        }
        audioContext = new AudioCtx();
        await audioContext.resume();
        const destination = audioContext.createMediaStreamDestination();

        streams.forEach(stream => {
            const audioTracks = stream.getAudioTracks();
            if (!audioTracks.length) return;
            const audioOnlyStream = new MediaStream(audioTracks);
            audioContext.createMediaStreamSource(audioOnlyStream).connect(destination);
        });

        return destination.stream;
    }

    async function startRec(includeTabAudio) {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            setStatus('Browser ne podržava snimanje mikrofona.');
            return;
        }
        if (!window.MediaRecorder) {
            setStatus('MediaRecorder nije dostupan u ovom browseru.');
            return;
        }

        startBtn.disabled = true;
        if (tabStartBtn) tabStartBtn.disabled = true;
        if (goBtn) goBtn.disabled = true;

        try {
            if (includeTabAudio) {
                if (!navigator.mediaDevices.getDisplayMedia) {
                    throw new Error('Browser ne podržava deljenje zvuka taba. Koristite Chrome ili Edge.');
                }

                setStatus('Izaberite Chrome Tab i uključite „Share tab audio“…');
                const tabStream = await navigator.mediaDevices.getDisplayMedia({
                    video: true,
                    audio: true,
                    preferCurrentTab: false,
                    selfBrowserSurface: 'exclude',
                    surfaceSwitching: 'include',
                    systemAudio: 'include',
                });
                sourceStreams.push(tabStream);

                if (!tabStream.getAudioTracks().length) {
                    throw new Error('Zvuk taba nije podeljen. Ponovite i uključite „Share tab audio“.');
                }

                const micStream = await navigator.mediaDevices.getUserMedia({ audio: true });
                sourceStreams.push(micStream);
                mediaStream = await buildMixedStream([tabStream, micStream]);

                const displayTrack = tabStream.getVideoTracks()[0];
                if (displayTrack) {
                    displayTrack.addEventListener('ended', function () {
                        if (recorder && recorder.state !== 'inactive') stopRec();
                    });
                }
            } else {
                const micStream = await navigator.mediaDevices.getUserMedia({ audio: true });
                sourceStreams.push(micStream);
                mediaStream = micStream;
            }
        } catch (e) {
            stopSourceStreams();
            startBtn.disabled = false;
            if (tabStartBtn) tabStartBtn.disabled = false;
            if (goBtn) goBtn.disabled = false;
            setStatus(e && e.message
                ? e.message
                : 'Nema dozvole za mikrofon/tab ili audio izvor nije dostupan.');
            return;
        }

        mimeType = pickMime();
        chunks = [];
        try {
            recorder = mimeType
                ? new MediaRecorder(mediaStream, { mimeType: mimeType })
                : new MediaRecorder(mediaStream);
        } catch (e) {
            setStatus('Ne mogu da pokrenem snimanje.');
            stopSourceStreams();
            startBtn.disabled = false;
            if (tabStartBtn) tabStartBtn.disabled = false;
            if (goBtn) goBtn.disabled = false;
            return;
        }

        recorder.ondataavailable = (ev) => {
            if (ev.data && ev.data.size > 0) chunks.push(ev.data);
        };
        recorder.onstop = () => {
            const type = mimeType || (chunks[0] && chunks[0].type) || 'audio/webm';
            const blob = new Blob(chunks, { type: type });
            chunks = [];
            stopSourceStreams();
            if (blob.size < 1) {
                setStatus('Snimak je prazan — pokušaj ponovo.');
                return;
            }
            downloadBlob(blob);
            setStatus('Preuzeto u Downloads (nije sačuvano online). Izaberi fajl ispod pa pošalji na Whisper kad želiš.');
        };

        recorder.start(1000);
        startedAt = Date.now();
        startBtn.disabled = true;
        if (tabStartBtn) tabStartBtn.disabled = true;
        if (goBtn) goBtn.disabled = true;
        const banner = document.getElementById('rec-start-banner');
        if (banner) banner.remove();
        stopBtn.disabled = false;
        setStatus(includeTabAudio
            ? 'Snimanje mikrofona i zvuka izabranog taba u toku…'
            : 'Snimanje mikrofona u toku…');
        if (tickTimer) clearInterval(tickTimer);
        tickTimer = setInterval(() => {
            const sec = Math.floor((Date.now() - startedAt) / 1000);
            if (timerEl) timerEl.textContent = formatSec(sec);
        }, 250);
    }

    function stopRec() {
        if (tickTimer) {
            clearInterval(tickTimer);
            tickTimer = null;
        }
        startBtn.disabled = false;
        if (tabStartBtn) tabStartBtn.disabled = false;
        if (goBtn) goBtn.disabled = false;
        stopBtn.disabled = true;
        if (recorder && recorder.state !== 'inactive') {
            setStatus('Pripremam preuzimanje…');
            recorder.stop();
        }
        recorder = null;
    }

    startBtn.addEventListener('click', function () { startRec(false); });
    tabStartBtn?.addEventListener('click', function () { startRec(true); });
    stopBtn.addEventListener('click', stopRec);
    goBtn?.addEventListener('click', function () { startRec(recordMode === 'tab'); });

    if (recordMode && recCard) {
        recCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
        try {
            const url = new URL(window.location.href);
            url.searchParams.delete('rec');
            window.history.replaceState({}, '', url);
        } catch (e) {}
    }
})();

(function () {
    const statusUrl = @json(route('meeting.zapisnik.whisper-status', $zapisnik));
    const initial = @json($zapisnik->whisper_status);
    if (['queued', 'processing', 'uploading'].includes(initial)) {
        const badge = document.getElementById('whisper-badge');
        const live = document.getElementById('transcript-live');
        const edit = document.getElementById('transcript-edit');
        const msg = document.getElementById('whisper-poll-msg');

        let tries = 0;
        const timer = setInterval(async () => {
            tries++;
            if (tries > 240) {
                clearInterval(timer);
                if (msg) msg.textContent = 'Timeout — osveži stranicu.';
                return;
            }
            try {
                const res = await fetch(statusUrl, { headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                if (badge && data.status && data.status !== 'poll_error') {
                    badge.textContent = 'Whisper job: ' + data.status;
                    badge.className = 'badge ' + (
                        data.status === 'done' ? 'bg-success'
                        : (data.status === 'error' || data.status === 'cancelled') ? 'bg-danger'
                        : (data.status === 'queued' || data.status === 'processing' || data.status === 'uploading') ? 'bg-warning text-dark'
                        : 'bg-info text-dark'
                    );
                }
                if (data.transcript) {
                    if (live) live.value = data.transcript;
                    if (edit && !edit.dataset.dirty) edit.value = data.transcript;
                    const aiIn = document.getElementById('ai-transcript-input');
                    if (aiIn) aiIn.value = data.transcript;
                }
                if (msg) {
                    if (data.status === 'uploading') {
                        msg.textContent = 'Slanje na Whisper…';
                    } else if (data.status === 'queued') {
                        msg.textContent = 'Whisper je zauzet — tvoj snimak čeka u redu (pozicija: '
                            + (data.queue_position ?? '—') + '). Sačekaj ili osveži kasnije.';
                    } else if (data.status === 'processing') {
                        msg.textContent = 'Whisper obrađuje tvoj snimak…';
                    } else if (data.status === 'done') {
                        msg.textContent = 'Transkript spreman — idi na korak 2 (AI obrada).';
                    } else if (data.status === 'poll_error') {
                        msg.textContent = 'Privremena greška provere statusa (tunel/Whisper). Ponavljam… '
                            + (data.error ? String(data.error).slice(0, 120) : '');
                    } else if (data.status === 'error') {
                        msg.textContent = data.error || 'Greška Whisper. Pošalji snimak ponovo.';
                    }
                }
                if (data.status === 'done') {
                    clearInterval(timer);
                    setTimeout(function () { window.location.reload(); }, 800);
                    return;
                }
                if (data.status === 'poll_error') {
                    return;
                }
                if (['error', 'cancelled'].includes(data.status)) {
                    clearInterval(timer);
                }
            } catch (e) {
                if (msg) msg.textContent = 'Greška provere statusa.';
            }
        }, 4000);

        if (edit) {
            edit.addEventListener('input', () => { edit.dataset.dirty = '1'; });
        }
    }
})();

(function () {
    const form = document.getElementById('whisper-upload-form');
    const btn = document.getElementById('whisper-upload-btn');
    form?.addEventListener('submit', function () {
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Šaljem u red…';
        }
    });
})();

(function () {
    const form = document.getElementById('ai-format-form');
    const button = document.getElementById('ai-format-submit');
    const indicator = document.getElementById('ai-start-indicator');
    const aiInitial = @json($zapisnik->ai_status);
    const storageKey = @json('meeting-ai-start-'.$zapisnik->id);
    let startedAt = null;
    let elapsedTimer = null;

    try {
        startedAt = Number(sessionStorage.getItem(storageKey)) || null;
    } catch (e) {}

    if (['queued', 'processing'].includes(aiInitial) && !startedAt) {
        startedAt = Date.now();
        try { sessionStorage.setItem(storageKey, String(startedAt)); } catch (e) {}
    }
    if (!['queued', 'processing'].includes(aiInitial)) {
        try { sessionStorage.removeItem(storageKey); } catch (e) {}
        startedAt = null;
    }

    function formatElapsed(ms) {
        const total = Math.max(0, Math.floor(ms / 1000));
        const minutes = Math.floor(total / 60);
        const seconds = total % 60;
        return String(minutes).padStart(2, '0') + ':' + String(seconds).padStart(2, '0');
    }

    function renderElapsed() {
        if (!startedAt) return;
        document.querySelectorAll('.ai-elapsed').forEach((el) => {
            el.textContent = formatElapsed(Date.now() - startedAt);
        });
    }

    function startElapsedTimer() {
        renderElapsed();
        if (!elapsedTimer) elapsedTimer = setInterval(renderElapsed, 1000);
    }

    if (startedAt) startElapsedTimer();

    if (form) {
        form.addEventListener('submit', function () {
            const source = document.getElementById('transcript-live');
            const target = document.getElementById('ai-transcript-input');
            if (source && target && source.value.trim()) target.value = source.value;

            startedAt = Date.now();
            try { sessionStorage.setItem(storageKey, String(startedAt)); } catch (e) {}
            if (indicator) indicator.classList.remove('d-none');
            if (button) {
                button.disabled = true;
                button.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Pokrećem AI obradu…';
            }
            startElapsedTimer();
        });
    }
})();

(function () {
    const aiUrl = @json(route('meeting.zapisnik.ai-status', $zapisnik));
    const aiInitial = @json($zapisnik->ai_status);
    const storageKey = @json('meeting-ai-start-'.$zapisnik->id);
    if (!['queued', 'processing'].includes(aiInitial)) return;

    const msg = document.getElementById('ai-poll-msg');
    let tries = 0;
    const timer = setInterval(async () => {
        tries++;
        if (tries > 300) {
            clearInterval(timer);
            if (msg) msg.textContent = 'Timeout — osveži stranicu.';
            return;
        }
        try {
            const res = await fetch(aiUrl, { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            const now = new Date().toLocaleTimeString();
            if (msg) {
                msg.textContent = 'status: ' + (data.status || '?')
                    + ' · model: ' + (data.model || '?')
                    + ' · provera: ' + now
                    + (data.updated_at ? ' · DB: ' + data.updated_at : '');
            }
            if (data.status === 'done') {
                clearInterval(timer);
                try { sessionStorage.removeItem(storageKey); } catch (e) {}
                window.location.reload();
                return;
            }
            if (data.status === 'error') {
                clearInterval(timer);
                try { sessionStorage.removeItem(storageKey); } catch (e) {}
                window.location.reload();
            }
        } catch (e) {
            if (msg) msg.textContent = 'Greška provere AI statusa.';
        }
    }, 5000);
})();

(function () {
    const search = document.getElementById('participants-search');
    const results = document.getElementById('participants-results');
    const chips = document.getElementById('participants-chips');
    const hidden = document.getElementById('participants-value');
    const addBtn = document.getElementById('participants-add-email');
    if (!search || !results || !chips || !hidden) return;

    const searchUrl = @json(route('users.search'));
    let selected = parseList(hidden.value);
    let timer = null;

    function parseList(raw) {
        return String(raw || '')
            .split(/[;\n]+/)
            .map((part) => part.trim())
            .filter(Boolean)
            .map((part) => {
                let m = part.match(/^(.*?)\s*<([^>]+)>\s*$/);
                if (m) {
                    return { label: (m[1].trim() || m[2].trim()), email: m[2].trim().toLowerCase() };
                }
                m = part.match(/^(.*?)\s*\(([^)]+@[^)]+)\)\s*$/);
                if (m) {
                    return { label: m[1].trim() || m[2].trim(), email: m[2].trim().toLowerCase() };
                }
                const email = part.toLowerCase();
                return { label: part, email: email };
            });
    }

    function serialize() {
        return selected.map((item) => {
            if (item.email && item.email.includes('@') && item.label && item.label.toLowerCase() !== item.email) {
                return item.label + ' <' + item.email + '>';
            }
            return item.label || item.email;
        }).join('; ');
    }

    function keyOf(item) {
        return (item.email || item.label || '').toLowerCase();
    }

    function render() {
        chips.innerHTML = '';
        selected.forEach((item, idx) => {
            const tag = document.createElement('span');
            tag.className = 'badge text-bg-light border d-inline-flex align-items-center gap-1';
            tag.style.fontSize = '0.9em';
            tag.style.fontWeight = '500';
            const text = document.createElement('span');
            text.textContent = item.email && item.email.includes('@') && item.label.toLowerCase() !== item.email
                ? (item.label + ' · ' + item.email)
                : (item.label || item.email);
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn-close ms-1';
            btn.style.fontSize = '0.55em';
            btn.setAttribute('aria-label', 'Ukloni');
            btn.addEventListener('click', function () {
                selected.splice(idx, 1);
                hidden.value = serialize();
                render();
            });
            tag.appendChild(text);
            tag.appendChild(btn);
            chips.appendChild(tag);
        });
        hidden.value = serialize();
    }

    function alreadyHas(email) {
        const key = String(email || '').toLowerCase();
        return selected.some((item) => keyOf(item) === key);
    }

    function addUser(user) {
        const email = String(user.email || '').trim().toLowerCase();
        if (!email || alreadyHas(email)) return;
        selected.push({ label: (user.name || email).trim(), email: email });
        hidden.value = serialize();
        render();
        search.value = '';
        results.innerHTML = '';
    }

    function looksLikeEmail(value) {
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value);
    }

    function addTypedEmail() {
        const value = search.value.trim();
        if (!value) return;
        if (!looksLikeEmail(value)) {
            search.classList.add('is-invalid');
            return;
        }
        search.classList.remove('is-invalid');
        if (alreadyHas(value.toLowerCase())) {
            search.value = '';
            results.innerHTML = '';
            return;
        }
        selected.push({ label: value, email: value.toLowerCase() });
        hidden.value = serialize();
        render();
        search.value = '';
        results.innerHTML = '';
    }

    function showResults(users) {
        results.innerHTML = '';
        if (!users.length) {
            const empty = document.createElement('li');
            empty.className = 'list-group-item text-muted small';
            empty.textContent = looksLikeEmail(search.value.trim())
                ? 'Nema korisnika sa tim mejlom — kliknite „Dodaj email”.'
                : 'Nema korisnika. Dopišite pun email i dodajte.';
            results.appendChild(empty);
            return;
        }
        users.forEach((user) => {
            const li = document.createElement('li');
            li.className = 'list-group-item list-group-item-action';
            li.style.cursor = 'pointer';
            li.textContent = (user.name || '') + (user.email ? ' · ' + user.email : '');
            li.addEventListener('click', function () { addUser(user); });
            results.appendChild(li);
        });
    }

    search.addEventListener('input', function () {
        search.classList.remove('is-invalid');
        const query = search.value.trim();
        clearTimeout(timer);
        results.innerHTML = '';
        if (query.length < 1) return;
        timer = setTimeout(function () {
            fetch(searchUrl + '?q=' + encodeURIComponent(query), { headers: { 'Accept': 'application/json' } })
                .then((res) => res.json())
                .then(showResults)
                .catch(function () {
                    results.innerHTML = '<li class="list-group-item text-danger small">Greška pretrage.</li>';
                });
        }, 250);
    });

    search.addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter') {
            ev.preventDefault();
            const first = results.querySelector('.list-group-item-action');
            if (first) {
                first.click();
                return;
            }
            addTypedEmail();
        }
        if (ev.key === 'Escape') {
            results.innerHTML = '';
        }
    });

    addBtn?.addEventListener('click', addTypedEmail);

    document.addEventListener('click', function (ev) {
        if (!ev.target.closest('#participants-picker')) {
            results.innerHTML = '';
        }
    });

    render();
})();
</script>
@endpush
