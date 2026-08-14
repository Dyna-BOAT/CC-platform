<x-app-layout>
    <x-slot name="header">
        <h2 class="fw-semibold h4 mb-0">AI — Qdrant status</h2>
    </x-slot>

    <div class="container py-4">
        <p class="text-muted small mb-4">
            Pregled RAG infrastrukture: da li je Qdrant dostupan, koliko je teksta indeksirano po tipu,
            i da li poslednje obrade (chunk → embedding → Qdrant) prolaze.
        </p>

        <div class="alert alert-primary d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <strong>Baza građevinskih normativa</strong>
                <div class="small">Masovni PDF upload, nastavivi OCR po stranama i indeksiranje u <code>scp_normativi</code>.</div>
            </div>
            <a href="{{ route('ai.normativi.index') }}" class="btn btn-primary btn-sm">Otvori normative</a>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card h-100 border {{ ($health['ok'] ?? false) ? 'border-success' : 'border-danger' }}">
                    <div class="card-body">
                        <div class="text-muted small">
                            Qdrant status
                            <i class="bi bi-info-circle ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                               title="Da li je vektorska baza dostupna aplikaciji (Docker servis qdrant)."></i>
                        </div>
                        <div class="fs-4 fw-semibold {{ ($health['ok'] ?? false) ? 'text-success' : 'text-danger' }}">
                            {{ ($health['ok'] ?? false) ? 'Online' : 'Offline' }}
                        </div>
                        <div class="small text-muted">{{ $qdrantUrl }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="text-muted small">
                            Broj kolekcija
                            <i class="bi bi-info-circle ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                               title="Koliko AI „fioka” (tipova sadržaja) postoji u Qdrant-u. Kreira ih php artisan ai:init."></i>
                        </div>
                        <div class="fs-4 fw-semibold">{{ $collectionCount }}</div>
                        <div class="small text-muted">tipova sadržaja</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="text-muted small">
                            Broj vektora
                            <i class="bi bi-info-circle ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                               title="Ukupan broj chunkova teksta upisanih u Qdrant. 0 = taj tip još nije indeksiran."></i>
                        </div>
                        <div class="fs-4 fw-semibold">{{ number_format($totalVectors, 0, ',', '.') }}</div>
                        <div class="small text-muted">indeksiranih chunkova</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="text-muted small">
                            Storage
                            <i class="bi bi-info-circle ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                               title="Folder na disku servera gde Qdrant trajno čuva vektore (Docker volume)."></i>
                        </div>
                        <div class="fw-semibold"><code>{{ $storagePath }}</code></div>
                        <div class="small text-muted">bind mount volume</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header">
                        Poslednja obrada
                        <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                           title="Poslednji dokument koji je prošao AI pipeline (chunk + Ollama embedding + upis u Qdrant)."></i>
                    </div>
                    <div class="card-body">
                        @if($lastLog)
                            <div><strong>Status:</strong> {{ $lastLog->status }}</div>
                            <div><strong>Document ID:</strong> {{ $lastLog->document_id ?? '—' }}</div>
                            <div><strong>Chunks:</strong> {{ $lastLog->chunks ?? '—' }}</div>
                            <div><strong>Tokens:</strong> {{ $lastLog->tokens ?? '—' }}</div>
                            <div><strong>Duration:</strong> {{ $lastLog->duration !== null ? $lastLog->duration.'s' : '—' }}</div>
                            <div class="small text-muted mt-2">
                                {{ optional($lastLog->finished_at ?? $lastLog->started_at)->format('d.m.Y H:i:s') }}
                            </div>
                            @if($lastLog->error)
                                <div class="text-danger small mt-2">{{ $lastLog->error }}</div>
                            @endif
                        @else
                            <div class="text-muted">Nema obrada još.</div>
                        @endif
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header">
                        Podešavanja
                        <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                           title="Vrednosti sačuvane pri ai:init (provider, prefix kolekcija, dimenzija vektora)."></i>
                    </div>
                    <div class="card-body small">
                        <div>Provider: <code>{{ $settings['provider'] ?? '—' }}</code></div>
                        <div>Prefix: <code>{{ $settings['prefix'] ?? '—' }}</code></div>
                        <div>Dimensions: <code>{{ $settings['dimensions'] ?? '—' }}</code></div>
                        <div>Init at: <code>{{ $settings['init_at'] ?? '—' }}</code></div>
                        <div class="mt-2 text-muted">
                            Komande: <code>php artisan ai:init</code>,
                            <code>php artisan ai:index-documents --sync</code>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="card mb-4">
            <div class="card-header">
                Ubaci u AI bazu (tekst ili PDF prilog)
                <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                   title="Copy-paste ide u ai_documents. Skenirani PDF (bez markiranja teksta) ide kao prilog → OCR → Qdrant normativi. Otvorite/preuzmite prilog na /ai/normativi."></i>
            </div>
            <div class="card-body">
                @if(empty($aiDocumentTypesReady))
                    <div class="alert alert-warning py-2 small">
                        Tabela <code>ai_document_types</code> još nije migrirana. Built-in tipovi rade;
                        za „Novi tip” pokrenite <code>php artisan migrate</code>.
                    </div>
                @endif
                <form method="POST" action="{{ route('ai.documents.store') }}" id="aiDocumentForm"
                      enctype="multipart/form-data">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Naslov</label>
                            <input type="text" name="title" id="ai_title" class="form-control" value="{{ old('title') }}"
                                   placeholder="npr. Zakon… ili ostavite prazno za PDF (uzima se ime fajla)">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Tip dokumenta</label>
                            <select name="document_type" id="ai_document_type" class="form-select" required>
                                @foreach($documentTypes as $type)
                                    <option
                                        value="{{ $type['slug'] }}"
                                        data-requires-project="{{ $type['requires_project'] ? '1' : '0' }}"
                                        data-default-scope="{{ $type['default_scope'] }}"
                                        @selected(old('document_type') === $type['slug'])
                                    >
                                        {{ $type['label'] }}
                                    </option>
                                @endforeach
                                <option value="__new__" @selected(old('document_type') === '__new__')>+ Novi tip…</option>
                            </select>
                        </div>
                        <div class="col-md-6 d-none" id="ai_custom_type_wrap">
                            <label class="form-label">Naziv novog tipa</label>
                            <input type="text" name="custom_type_label" id="ai_custom_type_label" class="form-control"
                                   value="{{ old('custom_type_label') }}" placeholder="npr. Pravilnik BZnR">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Opseg</label>
                            <select name="scope" id="ai_scope" class="form-select" required>
                                <option value="global" @selected(old('scope', 'global') === 'global')>Globalno (svi projekti)</option>
                                <option value="project" @selected(old('scope') === 'project')>Vezano za projekat</option>
                            </select>
                        </div>
                        <div class="col-md-3" id="ai_project_wrap">
                            <label class="form-label">Projekat</label>
                            <select name="project_id" id="ai_project_id" class="form-select">
                                <option value="">— Izaberite projekat —</option>
                                @foreach($projects as $p)
                                    <option value="{{ $p->id }}" @selected((string) old('project_id') === (string) $p->id)>
                                        {{ $p->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">PDF prilog (sken / knjiga normativa)</label>
                            <input type="file" name="pdf" id="ai_pdf" class="form-control" accept="application/pdf,.pdf">
                            <div class="form-text">
                                Ako ne možete da kopirate tekst — dodajte PDF ovde. OCR radi u pozadini;
                                prilog se otvara/preuzima na
                                <a href="{{ route('ai.normativi.index') }}">AI → Normativi</a>.
                                Max {{ (int) config('ai.normativi.max_upload_mb', 120) }} MB.
                            </div>
                        </div>
                        <div class="col-md-4" id="ai_pdf_meta_wrap">
                            <label class="form-label">Izdanje (opciono, za PDF)</label>
                            <input type="text" name="edition" class="form-control" value="{{ old('edition') }}"
                                   placeholder="npr. GN 2020">
                        </div>
                        <div class="col-md-4" id="ai_pdf_year_wrap">
                            <label class="form-label">Godina (opciono)</label>
                            <input type="number" name="publication_year" class="form-control"
                                   value="{{ old('publication_year') }}" min="1800" max="{{ date('Y') + 1 }}">
                        </div>
                        <div class="col-md-4" id="ai_pdf_notes_wrap">
                            <label class="form-label">Napomena (opciono)</label>
                            <input type="text" name="notes" class="form-control" value="{{ old('notes') }}"
                                   placeholder="npr. tom 1, sken">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Tekst (copy-paste) — nije potreban ako ima PDF</label>
                            <textarea name="content" id="ai_content" class="form-control" rows="8"
                                      placeholder="Nalepi tekst zakona, ugovora ili zapisnika… ili ostavi prazno i dodaj PDF prilog iznad">{{ old('content') }}</textarea>
                            <div class="form-text" id="ai_content_hint">
                                Minimum ~20 karaktera ako nema PDF. Sa PDF-om tekst nije obavezan.
                            </div>
                        </div>
                        <div class="col-12 d-flex align-items-center gap-3 flex-wrap">
                            <div class="form-check" id="ai_index_now_wrap">
                                <input class="form-check-input" type="checkbox" value="1" name="index_now" id="ai_index_now" checked>
                                <label class="form-check-label" for="ai_index_now">Indeksiraj odmah (sync) — samo za tekst</label>
                            </div>
                            <button type="submit" class="btn btn-primary">Sačuvaj i pošalji u AI bazu</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span>
                    Kurirani internet izvori
                    <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                       title="Samo HTTPS URL-ovi sa whitelist domena. Bez live pretrage interneta. Limit {{ number_format(config('ai.web_sources.max_bytes', 512000) / 1024, 0) }} KB po stranici."></i>
                </span>
                @if(!empty($webSourcesReady) && $webSources->isNotEmpty())
                    <form method="POST" action="{{ route('ai.web-sources.refresh-all') }}" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-primary">Osveži sve (queue)</button>
                    </form>
                @endif
            </div>
            <div class="card-body">
                @if(empty($webSourcesReady))
                    <div class="alert alert-warning py-2 small mb-3">
                        Tabele za web izvore nisu migrirane. Pokrenite: <code>php artisan migrate</code>
                    </div>
                @else
                    <div class="row g-4">
                        <div class="col-lg-5">
                            <h6 class="fw-semibold">Whitelist domena</h6>
                            <form method="POST" action="{{ route('ai.web-domains.store') }}" class="row g-2 mb-3">
                                @csrf
                                <div class="col-8">
                                    <input type="text" name="domain" class="form-control form-control-sm" required
                                           placeholder="npr. paragraf.rs" value="{{ old('domain') }}">
                                </div>
                                <div class="col-4">
                                    <button type="submit" class="btn btn-sm btn-primary w-100">Dodaj domen</button>
                                </div>
                                <div class="col-12">
                                    <input type="text" name="notes" class="form-control form-control-sm" placeholder="Napomena (opciono)">
                                </div>
                            </form>
                            <ul class="list-group list-group-flush small">
                                @forelse($allowedDomains as $d)
                                    <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                                        <span>
                                            <code>{{ $d->domain }}</code>
                                            @if(!$d->enabled)
                                                <span class="badge bg-secondary">off</span>
                                            @endif
                                        </span>
                                        <form method="POST" action="{{ route('ai.web-domains.destroy', $d) }}"
                                              onsubmit="return confirm('Ukloniti domen {{ $d->domain }}?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger">×</button>
                                        </form>
                                    </li>
                                @empty
                                    <li class="text-muted">Nema domena na whitelist-i.</li>
                                @endforelse
                            </ul>
                        </div>
                        <div class="col-lg-7">
                            <h6 class="fw-semibold">Dodaj URL stranice</h6>
                            <form method="POST" action="{{ route('ai.web-sources.store') }}" class="row g-2 mb-3">
                                @csrf
                                <div class="col-12">
                                    <input type="url" name="url" class="form-control form-control-sm" required
                                           placeholder="https://www.paragraf.rs/..." value="{{ old('url') }}">
                                </div>
                                <div class="col-md-6">
                                    <input type="text" name="title" class="form-control form-control-sm" placeholder="Naslov (opciono)">
                                </div>
                                <div class="col-md-3">
                                    <select name="scope" id="web_scope" class="form-select form-select-sm" required>
                                        <option value="global" @selected(old('scope', 'global') === 'global')>Globalno</option>
                                        <option value="project" @selected(old('scope') === 'project')>Projekat</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <select name="collection_key" class="form-select form-select-sm">
                                        <option value="web">web</option>
                                        <option value="legal">legal</option>
                                    </select>
                                </div>
                                <div class="col-md-6" id="web_project_wrap">
                                    <select name="project_id" id="web_project_id" class="form-select form-select-sm">
                                        <option value="">— Projekat —</option>
                                        @foreach($projects as $p)
                                            <option value="{{ $p->id }}">{{ $p->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12 d-flex align-items-center gap-3 flex-wrap">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="fetch_now" value="1" id="web_fetch_now" checked>
                                        <label class="form-check-label small" for="web_fetch_now">Preuzmi i indeksiraj odmah</label>
                                    </div>
                                    <button type="submit" class="btn btn-sm btn-success">Sačuvaj URL</button>
                                </div>
                            </form>

                            <div class="table-responsive">
                                <table class="table table-sm mb-0">
                                    <thead>
                                        <tr>
                                            <th>URL</th>
                                            <th>Status</th>
                                            <th>Poslednji fetch</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($webSources as $ws)
                                            <tr>
                                                <td class="small">
                                                    <div>{{ $ws->title ?: '—' }}</div>
                                                    <a href="{{ $ws->url }}" target="_blank" rel="noopener" class="text-break">{{ \Illuminate\Support\Str::limit($ws->url, 70) }}</a>
                                                </td>
                                                <td class="small">
                                                    @if($ws->last_error)
                                                        <span class="text-danger" title="{{ $ws->last_error }}">greška</span>
                                                    @elseif($ws->last_fetched_at)
                                                        <span class="text-success">OK</span>
                                                    @else
                                                        <span class="text-muted">čeka</span>
                                                    @endif
                                                </td>
                                                <td class="small">{{ optional($ws->last_fetched_at)->format('d.m.Y H:i') ?: '—' }}</td>
                                                <td class="text-nowrap">
                                                    <form method="POST" action="{{ route('ai.web-sources.refresh', $ws) }}" class="d-inline">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-outline-primary">Osveži</button>
                                                    </form>
                                                    <form method="POST" action="{{ route('ai.web-sources.destroy', $ws) }}" class="d-inline"
                                                          onsubmit="return confirm('Ukloniti ovaj URL iz liste?');">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-sm btn-outline-danger">×</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="4" class="text-muted">Nema dodatih URL-ova.</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                            <div class="form-text mt-2">
                                Cron: <code>php artisan ai:refresh-web-sources --sync</code>.
                                Nova Qdrant kolekcija: <code>php artisan ai:init</code>.
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header">Poslednji ručno uneti dokumenti</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Naslov</th>
                            <th>Tip</th>
                            <th>Projekat</th>
                            <th>Kolekcija</th>
                            <th>Vreme</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recentManualDocs as $doc)
                            <tr>
                                <td>{{ $doc->id }}</td>
                                <td>{{ $doc->title }}</td>
                                <td><code>{{ $doc->document_type }}</code></td>
                                <td>{{ $doc->project_id ? ('#'.$doc->project_id) : 'globalno' }}</td>
                                <td><code>{{ $doc->collection_key }}</code></td>
                                <td>{{ optional($doc->created_at)->format('d.m.Y H:i') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-muted">Još nema ručnih unosa.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header">
                Kolekcije
                <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                   title="Svaka kolekcija je tip sadržaja. Vektori = 0 znači da taj tip još nije indeksiran."></i>
            </div>
            <div class="card-body py-2 small text-muted border-bottom">
                <strong>Napomena:</strong> <code>scp_meetings</code> = modul
                <strong>Komunikacija (mail)</strong> + ručni zapisnici sastanaka.
                <code>scp_contracts</code> = ugovori investitor/podizvođač;
                <code>scp_legal</code> = zakoni / pravna podloga;
                <code>scp_documents</code> = dinamika, plan ugovaranja, plan nabavke;
                <code>scp_tenders</code> = lista tenders;
                <code>scp_site_reports</code> = nedeljni izveštaji;
                <code>scp_web</code> = kurirani internet izvori (whitelist URL).
                Seed: <code>php artisan ai:index-documents --seed-from-mysql --sync</code>
                (opciono <code>--project=ID</code>). Nova kolekcija: <code>php artisan ai:init</code>.
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Naziv</th>
                            <th>Namena</th>
                            <th>Postoji</th>
                            <th class="text-end">Vektori</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($collectionRows as $row)
                            <tr>
                                <td><code>{{ $row['name'] }}</code></td>
                                <td>{{ $row['purpose'] }}</td>
                                <td>{{ $row['exists'] ? 'da' : 'ne' }}</td>
                                <td class="text-end">{{ number_format($row['points'], 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-muted">Nema podataka (Qdrant offline ili nije inicijalizovan).</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header text-danger">
                Greške (poslednjih 10)
                <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                   title="Neuspele obrade (npr. nedostaje Ollama model). Stare greške ostaju u logu i posle uspešnog popravka."></i>
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Document</th>
                            <th>Vreme</th>
                            <th>Error</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recentErrors as $err)
                            <tr>
                                <td>{{ $err->id }}</td>
                                <td>{{ $err->document_id }}</td>
                                <td>{{ optional($err->finished_at)->format('d.m.Y H:i') }}</td>
                                <td class="small text-danger">{{ \Illuminate\Support\Str::limit($err->error, 160) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-muted">Nema grešaka.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
            if (window.bootstrap && bootstrap.Tooltip) {
                new bootstrap.Tooltip(el);
            }
        });

        (function () {
            var typeEl = document.getElementById('ai_document_type');
            var scopeEl = document.getElementById('ai_scope');
            var projectWrap = document.getElementById('ai_project_wrap');
            var projectEl = document.getElementById('ai_project_id');
            var customWrap = document.getElementById('ai_custom_type_wrap');
            var customLabel = document.getElementById('ai_custom_type_label');
            var titleEl = document.getElementById('ai_title');
            var contentEl = document.getElementById('ai_content');
            var pdfEl = document.getElementById('ai_pdf');
            var indexNowWrap = document.getElementById('ai_index_now_wrap');
            if (!typeEl || !scopeEl) return;

            function selectedTypeOption() {
                return typeEl.options[typeEl.selectedIndex];
            }

            function hasPdf() {
                return !!(pdfEl && pdfEl.files && pdfEl.files.length > 0);
            }

            function syncForm() {
                var opt = selectedTypeOption();
                var isNew = typeEl.value === '__new__';
                var requiresProject = opt && opt.getAttribute('data-requires-project') === '1';
                var defaultScope = (opt && opt.getAttribute('data-default-scope')) || 'global';
                var pdfMode = hasPdf();

                if (customWrap) {
                    customWrap.classList.toggle('d-none', !isNew || pdfMode);
                }
                if (customLabel) {
                    customLabel.required = isNew && !pdfMode;
                }

                if (titleEl) {
                    titleEl.required = !pdfMode;
                }
                if (contentEl) {
                    contentEl.required = !pdfMode;
                    contentEl.disabled = pdfMode;
                }
                if (indexNowWrap) {
                    indexNowWrap.style.display = pdfMode ? 'none' : '';
                }

                if (!isNew && requiresProject && !pdfMode) {
                    scopeEl.value = 'project';
                    scopeEl.disabled = true;
                } else {
                    scopeEl.disabled = false;
                    if (!isNew && scopeEl.dataset.userTouched !== '1' && !pdfMode) {
                        scopeEl.value = defaultScope;
                    }
                }

                var isProject = scopeEl.value === 'project' && !pdfMode;
                if (projectWrap) {
                    projectWrap.style.opacity = isProject ? '1' : '0.55';
                }
                if (projectEl) {
                    projectEl.required = isProject;
                    if (!isProject) {
                        projectEl.value = '';
                    }
                }
            }

            typeEl.addEventListener('change', function () {
                scopeEl.dataset.userTouched = '';
                syncForm();
            });
            scopeEl.addEventListener('change', function () {
                scopeEl.dataset.userTouched = '1';
                syncForm();
            });
            if (pdfEl) {
                pdfEl.addEventListener('change', syncForm);
            }
            syncForm();
        })();

        (function () {
            var scopeEl = document.getElementById('web_scope');
            var projectWrap = document.getElementById('web_project_wrap');
            var projectEl = document.getElementById('web_project_id');
            if (!scopeEl) return;
            function syncWebScope() {
                var isProject = scopeEl.value === 'project';
                if (projectWrap) projectWrap.style.display = isProject ? '' : 'none';
                if (projectEl) projectEl.required = isProject;
            }
            scopeEl.addEventListener('change', syncWebScope);
            syncWebScope();
        })();
    </script>
    @endpush
</x-app-layout>
