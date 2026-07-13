<x-app-layout>
    <x-slot name="header">
        <h2 class="fw-semibold h4 mb-0">AI — Qdrant status</h2>
    </x-slot>

    <div class="container py-4">
        <p class="text-muted small mb-4">
            Pregled RAG infrastrukture: da li je Qdrant dostupan, koliko je teksta indeksirano po tipu,
            i da li poslednje obrade (chunk → embedding → Qdrant) prolaze.
        </p>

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

        <div class="card mb-4">
            <div class="card-header">
                Kolekcije
                <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                   title="Svaka kolekcija je tip sadržaja. Vektori = 0 znači da taj tip još nije indeksiran."></i>
            </div>
            <div class="card-body py-2 small text-muted border-bottom">
                <strong>Napomena:</strong> <code>scp_meetings</code> = modul
                <strong>Komunikacija (mail)</strong> (dopisi, RFI, RFC…), ne zapisnici sastanaka.
                <code>scp_contracts</code> = ugovori investitor/podizvođač;
                <code>scp_documents</code> = dinamika, plan ugovaranja, plan nabavke;
                <code>scp_tenders</code> = lista tenders (vrsta projekta, način tenderisanja, način obračuna…);
                <code>scp_site_reports</code> = nedeljni izveštaji.
                Seed: <code>php artisan ai:index-documents --seed-from-mysql --sync</code>
                (opciono <code>--project=ID</code>).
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
    </script>
    @endpush
</x-app-layout>
