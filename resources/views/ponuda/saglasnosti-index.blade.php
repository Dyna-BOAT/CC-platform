@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid py-4 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="h4 fw-bold mb-1">Saglasnosti na ponude</h2>
            <div class="text-muted small">Sve pristigle ponude — pretraga i anotiranje dokumenata</div>
        </div>
        <a href="{{ route('tenders.index') }}" class="btn btn-outline-secondary btn-sm">Lista tendera</a>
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
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card shadow-sm mb-4">
        <div class="card-header fw-semibold">Pretraga ponuda</div>
        <div class="card-body">
            <form method="GET" action="{{ route('saglasnosti.ponude.index') }}" class="row g-3 align-items-end">
                <div class="col-lg-3 col-md-6">
                    <label for="saglasnost_project_id" class="form-label">Projekat</label>
                    <select id="saglasnost_project_id" name="project_id" class="form-select">
                        <option value="">Svi projekti</option>
                        @foreach($projects as $project)
                            <option value="{{ $project->id }}" @selected((string) request('project_id') === (string) $project->id)>
                                {{ $project->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-3 col-md-6">
                    <label for="saglasnost_tender_id" class="form-label">Tender</label>
                    <select id="saglasnost_tender_id" name="tender_id" class="form-select">
                        <option value="">Svi tenderi</option>
                        @foreach($tenders as $tender)
                            <option value="{{ $tender->id }}" @selected((string) request('tender_id') === (string) $tender->id)>
                                {{ $tender->name ?: 'Tender #'.$tender->id }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-3 col-md-6">
                    <label for="saglasnost_partner_id" class="form-label">Poslovni partner</label>
                    <select id="saglasnost_partner_id" name="poslovni_partner_id" class="form-select">
                        <option value="">Svi poslovni partneri</option>
                        @foreach($partners as $partner)
                            <option value="{{ $partner->id }}" @selected((string) request('poslovni_partner_id') === (string) $partner->id)>
                                {{ $partner->naziv }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-3 col-md-6 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">Filtriraj</button>
                    <a href="{{ route('saglasnosti.ponude.index') }}" class="btn btn-outline-secondary">Poništi</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span class="fw-semibold">Dokumenti ponuda</span>
            <span class="badge bg-secondary">{{ $documents->total() }}</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Dokument</th>
                        <th>Projekat</th>
                        <th>Tender</th>
                        <th>Poslovni partner</th>
                        <th>Status</th>
                        <th class="text-end">Akcija</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($documents as $document)
                        @php
                            $project = $document->ponuda?->project ?? $document->tender?->project;
                            $tender = $document->tender;
                            $partner = $document->poslovniPartner ?? $document->ponuda?->poslovniPartner;
                            $nameLower = strtolower((string) $document->filename);
                            $inlinePreview = (bool) preg_match('/\.(pdf|png|jpe?g|webp|gif)$/i', $nameLower);
                            $previewUrl = $document->google_file_id
                                ? ($inlinePreview
                                    ? route('analiza.anotacija.preview', $document)
                                    : 'https://drive.google.com/file/d/'.$document->google_file_id.'/view?usp=sharing')
                                : '#';
                        @endphp
                        <tr id="ponuda-dokument-{{ $document->id }}">
                            <td>
                                <a href="{{ $previewUrl }}" target="_blank" rel="noopener" class="fw-semibold text-break">
                                    {{ $document->filename }}
                                </a>
                                <div class="small text-muted">
                                    #{{ $document->id }} · {{ optional($document->created_at)->format('d.m.Y H:i') }}
                                    @if($document->uploader) · uneo/la {{ $document->uploader->name }} @endif
                                </div>
                            </td>
                            <td>{{ $project?->name ?? '—' }}</td>
                            <td>
                                @if($tender)
                                    <a href="{{ route('analiza.ponuda', ['tender' => $tender->id]) }}">
                                        {{ $tender->name ?: 'Tender #'.$tender->id }}
                                    </a>
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ $partner?->naziv ?? $document->poslovni_partner_name ?? '—' }}</td>
                            <td>
                                @if($document->ponuda?->odustali)
                                    <span class="badge bg-dark">Odustali</span>
                                    <div class="small text-muted mt-1">
                                        {{ $document->ponuda->odustali_komentar }}
                                    </div>
                                    @if($document->ponuda->odustaliUser)
                                        <div class="small text-muted">
                                            Uneo/la {{ $document->ponuda->odustaliUser->name }}
                                            @if($document->ponuda->odustali_at)
                                                · {{ $document->ponuda->odustali_at->format('d.m.Y H:i') }}
                                            @endif
                                        </div>
                                    @endif
                                @elseif($document->approved)
                                    <span class="badge bg-success">Odobrena</span>
                                @elseif($document->saglasnost_google_file_id)
                                    <span class="badge bg-info text-dark">Saglasnost dodata</span>
                                @elseif($document->revizija_google_file_id)
                                    <span class="badge bg-warning text-dark">Za reviziju</span>
                                @else
                                    <span class="badge bg-secondary">Čeka saglasnost</span>
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="d-flex flex-wrap gap-1 justify-content-end">
                                    <button type="button"
                                            class="btn btn-sm btn-primary btn-anotiraj-dokument"
                                            data-doc-id="{{ $document->id }}"
                                            data-doc-filename="{{ $document->filename }}">
                                        Anotiraj dokument
                                    </button>
                                    @if($canMarkOdustali)
                                        <button type="button"
                                                class="btn btn-sm {{ $document->ponuda?->odustali ? 'btn-outline-dark' : 'btn-outline-danger' }} btn-odustali"
                                                data-ponuda-id="{{ $document->lista_ponuda_id }}"
                                                data-partner="{{ $partner?->naziv ?? $document->poslovni_partner_name ?? 'Ponuda' }}"
                                                data-odustali="{{ $document->ponuda?->odustali ? '1' : '0' }}"
                                                data-komentar="{{ $document->ponuda?->odustali_komentar }}">
                                            {{ $document->ponuda?->odustali ? 'Izmeni odustajanje' : 'Odustali' }}
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-5">
                                Nema dokumenata za izabrane filtere.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($documents->hasPages())
            <div class="card-footer">
                {{ $documents->links() }}
            </div>
        @endif
    </div>
</div>

@if($canMarkOdustali)
<div class="modal fade" id="odustaliModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" id="odustaliForm" class="modal-content">
            @csrf
            <div class="modal-header">
                <div>
                    <h5 class="modal-title">Evidencija odustajanja</h5>
                    <div class="small text-muted" id="odustaliPartner">—</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="odustali" value="0">
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="odustali" value="1"
                           id="odustaliCheckbox">
                    <label class="form-check-label fw-semibold" for="odustaliCheckbox">
                        Ponudilac je odustao
                    </label>
                </div>
                <label for="odustaliKomentar" class="form-label">Kratak komentar</label>
                <textarea name="odustali_komentar" id="odustaliKomentar" class="form-control"
                          rows="3" maxlength="255"
                          placeholder="Npr. nema kapaciteta u traženom roku"></textarea>
                <div class="form-text">Komentar je obavezan kada je ponuda označena kao „Odustali”.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Otkaži</button>
                <button type="submit" class="btn btn-primary">Sačuvaj</button>
            </div>
        </form>
    </div>
</div>
@endif

@include('ponuda.partials.anotacija-modal')
@endsection

@if($canMarkOdustali)
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var modalElement = document.getElementById('odustaliModal');
    var form = document.getElementById('odustaliForm');
    var checkbox = document.getElementById('odustaliCheckbox');
    var comment = document.getElementById('odustaliKomentar');
    var partner = document.getElementById('odustaliPartner');
    if (!modalElement || !form || !window.bootstrap) return;

    var modal = new bootstrap.Modal(modalElement);
    document.querySelectorAll('.btn-odustali').forEach(function (button) {
        button.addEventListener('click', function () {
            var ponudaId = this.getAttribute('data-ponuda-id');
            form.action = @json(url('/saglasnosti-na-ponude')) + '/' + ponudaId + '/odustali';
            checkbox.checked = this.getAttribute('data-odustali') === '1';
            comment.value = this.getAttribute('data-komentar') || '';
            comment.required = checkbox.checked;
            partner.textContent = this.getAttribute('data-partner') || 'Ponuda';
            modal.show();
        });
    });

    checkbox.addEventListener('change', function () {
        comment.required = checkbox.checked;
        if (!checkbox.checked) comment.value = '';
    });
});
</script>
@endpush
@endif
