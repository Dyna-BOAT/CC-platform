<x-app-layout>
    <x-slot name="header">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <h2 class="fw-semibold h4 mb-0">AI — baza građevinskih normativa</h2>
                <div class="small text-muted mt-1">PDF → OCR po stranama → Qdrant kolekcija <code>scp_normativi</code></div>
            </div>
            <a href="{{ route('ai.dashboard') }}" class="btn btn-outline-secondary btn-sm">AI panel</a>
        </div>
    </x-slot>

    <div class="container-fluid py-4 px-lg-4">
        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="row g-4">
            <div class="col-xl-4">
                <div class="card">
                    <div class="card-header fw-semibold">Dodaj PDF normative</div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('ai.normativi.store') }}" enctype="multipart/form-data">
                            @csrf

                            <label class="form-label">PDF dokumenti</label>
                            <input
                                type="file"
                                name="documents[]"
                                class="form-control"
                                accept="application/pdf,.pdf"
                                multiple
                                required
                            >
                            <div class="form-text">
                                Najviše {{ $maxFiles }} fajlova po unosu i {{ $maxUploadMb }} MB po fajlu.
                                Duplikati se prepoznaju po sadržaju, ne po nazivu.
                            </div>

                            <div class="row g-2 mt-2">
                                <div class="col-md-7">
                                    <label class="form-label">Izdanje</label>
                                    <input type="text" name="edition" value="{{ old('edition') }}" class="form-control"
                                           placeholder="npr. XI izmenjeno izdanje">
                                </div>
                                <div class="col-md-5">
                                    <label class="form-label">Godina</label>
                                    <input type="number" name="publication_year" value="{{ old('publication_year') }}"
                                           class="form-control" min="1800" max="{{ date('Y') + 1 }}">
                                </div>
                            </div>

                            <label class="form-label mt-3">Napomena za zbirku</label>
                            <textarea name="notes" class="form-control" rows="3"
                                      placeholder="Tom, oblast, izdavač ili druga važna informacija">{{ old('notes') }}</textarea>

                            <button class="btn btn-primary w-100 mt-3">Sačuvaj i pokreni OCR</button>
                        </form>
                    </div>
                </div>

                <div class="alert alert-info mt-3 small mb-0">
                    Originalni PDF ostaje kao prilog (otvori / preuzmi). OCR ide u pozadini u paketima od
                    {{ $batchPages }} strana; posle prekida nastavlja od prve nedostajuće. Predlozi kategorija
                    nisu deo ove faze.
                </div>
            </div>

            <div class="col-xl-8">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span class="fw-semibold">Dokumenti u bazi</span>
                        <span class="badge bg-secondary">{{ $documents->total() }}</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Dokument</th>
                                    <th>Status</th>
                                    <th style="min-width:180px;">Napredak</th>
                                    <th>Qdrant</th>
                                    <th>Akcija</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($documents as $document)
                                    @php
                                        $statusLabels = [
                                            'queued' => ['Čeka OCR', 'secondary'],
                                            'ocr_queued' => ['Čeka sledeći paket', 'secondary'],
                                            'ocr_processing' => ['OCR u toku', 'primary'],
                                            'ocr_failed' => ['OCR greška', 'danger'],
                                            'index_queued' => ['Čeka Qdrant', 'info'],
                                            'indexing' => ['Qdrant indeksiranje', 'primary'],
                                            'index_failed' => ['Qdrant greška', 'danger'],
                                            'indexed' => ['Indeksirano', 'success'],
                                        ];
                                        [$statusText, $statusColor] = $statusLabels[$document->status] ?? [$document->status, 'secondary'];
                                        $progress = $document->progressPercent();
                                    @endphp
                                    <tr>
                                        <td>
                                            <div class="fw-semibold">{{ $document->title }}</div>
                                            <div class="small text-muted">
                                                #{{ $document->id }} · {{ number_format($document->file_size / 1048576, 1, ',', '.') }} MB
                                                @if($document->publication_year) · {{ $document->publication_year }} @endif
                                                @if($document->edition) · {{ $document->edition }} @endif
                                            </div>
                                            <div class="small text-muted">{{ $document->original_name }}</div>
                                            <div class="mt-1 d-flex flex-wrap gap-1">
                                                <a href="{{ route('ai.normativi.show', $document) }}"
                                                   class="btn btn-outline-primary btn-sm"
                                                   target="_blank" rel="noopener">
                                                    Otvori PDF
                                                </a>
                                                <a href="{{ route('ai.normativi.download', $document) }}"
                                                   class="btn btn-outline-secondary btn-sm">
                                                    Preuzmi prilog
                                                </a>
                                            </div>
                                            @if($document->error)
                                                <div class="small text-danger mt-1" title="{{ $document->error }}">
                                                    {{ \Illuminate\Support\Str::limit($document->error, 180) }}
                                                </div>
                                            @endif
                                        </td>
                                        <td><span class="badge bg-{{ $statusColor }}">{{ $statusText }}</span></td>
                                        <td>
                                            <div class="progress" style="height:8px;">
                                                <div class="progress-bar" role="progressbar" style="width:{{ $progress }}%"></div>
                                            </div>
                                            <div class="small text-muted mt-1">
                                                {{ $document->pages_processed }}
                                                / {{ $document->page_count ?: '?' }} strana
                                                · {{ number_format($document->chars_extracted, 0, ',', '.') }} znakova
                                            </div>
                                        </td>
                                        <td>
                                            @if($document->status === 'indexed')
                                                <span class="text-success fw-semibold">{{ $document->qdrant_chunks ?? 0 }} chunkova</span>
                                            @elseif($document->ai_document_id)
                                                <span class="text-muted">AI doc #{{ $document->ai_document_id }}</span>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if(!in_array($document->status, ['ocr_processing', 'indexing'], true))
                                                <form method="POST" action="{{ route('ai.normativi.retry', $document) }}">
                                                    @csrf
                                                    <button class="btn btn-outline-secondary btn-sm">
                                                        {{ in_array($document->status, ['ocr_failed', 'index_failed'], true) ? 'Pokušaj ponovo' : 'Ponovi obradu' }}
                                                    </button>
                                                </form>
                                            @else
                                                <span class="small text-muted">Obrada aktivna</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-5">
                                            Još nema PDF normativa.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if($documents->hasPages())
                        <div class="card-footer">{{ $documents->links() }}</div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @if($documents->contains(fn ($document) => in_array($document->status, ['queued', 'ocr_queued', 'ocr_processing', 'index_queued', 'indexing'], true)))
        @push('scripts')
            <script>
                window.setTimeout(function () { window.location.reload(); }, 15000);
            </script>
        @endpush
    @endif
</x-app-layout>
