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
                                @if($document->approved)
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
                                <button type="button"
                                        class="btn btn-sm btn-primary btn-anotiraj-dokument"
                                        data-doc-id="{{ $document->id }}"
                                        data-doc-filename="{{ $document->filename }}">
                                    Anotiraj dokument
                                </button>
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

@include('ponuda.partials.anotacija-modal')
@endsection
