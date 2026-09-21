@extends('layouts.app')
@include('layouts.navigation')

@section('content')
@push('head')
<style>
    .offer-approvals-heading{background:linear-gradient(135deg,#fff,#edf3f7);border:1px solid #dbe4ec;border-radius:12px;padding:1.15rem}
    .offer-approvals-filter,.offer-approvals-list{border-radius:12px!important;overflow:hidden}
    .offer-approvals-filter .card-header,.offer-approvals-list .card-header{background:#dbe4ec;color:#263b4d;padding:.9rem 1.1rem}
    .offer-approvals-table{min-width:1480px}
    .offer-approvals-table thead th{background:#f0f4f7;color:#425a6e;font-size:.78rem;text-transform:uppercase;letter-spacing:.025em;white-space:nowrap;padding:.75rem}
    .offer-document-row td{padding:.85rem .7rem;border-color:#e5ebf0;vertical-align:top}
    .offer-document-file{min-width:235px;max-width:310px}
    .offer-review-cell{min-width:260px;max-width:330px}
    .offer-review-cell>div.border-bottom{background:#f6f8fa;border:1px solid #e3e9ee!important;border-radius:7px;padding:.5rem!important}
    .offer-status-cell{min-width:210px}
    .offer-status-controls{background:#f6f8fa;border:1px solid #dbe4ec;border-radius:9px;padding:.7rem}
    .offer-status-controls .form-switch{padding-left:2.8rem}
    .offer-actions-cell{min-width:180px}
    .offer-actions-cell .btn{text-align:left}
    @media(max-width:1599.98px){
        .offer-approvals-list .table-responsive{overflow:visible}
        .offer-approvals-table{min-width:0}
        .offer-approvals-table thead{display:none}
        .offer-approvals-table,.offer-approvals-table tbody{display:block}
        .offer-document-row{display:grid;margin:1rem;border:1px solid #d8e1e8;border-radius:11px;background:#fff;box-shadow:0 3px 12px #18354f12;overflow:hidden}
        .offer-document-row td{display:grid;grid-template-columns:150px minmax(0,1fr);gap:.75rem;min-width:0!important;max-width:none!important;border-bottom:1px solid #e8edf1}
        .offer-document-row td::before{content:attr(data-label);font-size:.76rem;text-transform:uppercase;letter-spacing:.025em;font-weight:700;color:#61788b}
        .offer-document-row td:last-child{border-bottom:0}
        .offer-actions-cell{text-align:left!important}
        .offer-actions-cell>div{display:flex!important;flex-wrap:wrap}
    }
    @media(max-width:575.98px){
        .offer-approvals-heading{padding:.85rem}
        .offer-document-row{margin:.65rem}
        .offer-document-row td{grid-template-columns:1fr;gap:.35rem}
        .offer-actions-cell>div{display:grid!important}
    }
</style>
@endpush
<div class="container-fluid py-4 px-lg-4">
    <div class="offer-approvals-heading d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h2 class="h4 fw-bold mb-1"><i class="bi bi-file-earmark-check me-2"></i>Saglasnosti na ponude</h2>
            <div class="text-muted small">Sve pristigle ponude — pretraga i anotiranje dokumenata</div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('uputstvo.pracenje-ponuda') }}" class="btn btn-outline-info" target="_blank" rel="noopener"><i class="bi bi-question-circle me-1"></i> Uputstvo</a>
            <a href="{{ route('tenders.index') }}" class="btn btn-outline-secondary"><i class="bi bi-folder2-open me-1"></i> Lista tendera</a>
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
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card border-0 shadow-sm mb-4 offer-approvals-filter">
        <div class="card-header border-0 fw-semibold"><i class="bi bi-funnel me-2"></i>Pretraga ponuda</div>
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
                <div class="col-lg-3 col-md-6">
                    <label for="saglasnost_filter_type" class="form-label">Vrsta ponude</label>
                    <select id="saglasnost_filter_type" name="filter_type" class="form-select">
                        <option value="">Sve vrste</option>
                        @foreach(\App\Models\ListaPonuda::tipAngazovanjaOptions() as $value => $label)
                            <option value="{{ $value }}" @selected(request('filter_type') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-3 col-md-6">
                    <label for="saglasnost_filter_status" class="form-label">Status</label>
                    <select id="saglasnost_filter_status" name="filter_status" class="form-select">
                        <option value="">Svi statusi</option>
                        @foreach(\App\Models\PonudaDokument::saglasnostStatusOptions() as $value => $label)
                            <option value="{{ $value }}" @selected(request('filter_status') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-3 col-md-6 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1"><i class="bi bi-search me-1"></i> Filtriraj</button>
                    <a href="{{ route('saglasnosti.ponude.index') }}" class="btn btn-outline-secondary"><i class="bi bi-x-lg me-1"></i> Poništi</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm offer-approvals-list">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span class="fw-semibold"><i class="bi bi-files me-2"></i>Dokumenti ponuda</span>
            <span class="badge rounded-pill bg-secondary">{{ $documents->total() }}</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 offer-approvals-table">
                <thead class="table-light">
                    <tr>
                        <th>Dokument</th>
                        <th>Projekat</th>
                        <th>Tender</th>
                        <th>Poslovni partner</th>
                        <th>Vrsta ponude</th>
                        <th>Obrada (napomene)</th>
                        <th>Revidovanje / Odustajanje</th>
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
                            $canAnnotateDoc = \App\Support\PonudaOdobravanjeAccess::canAnnotateDokument(auth()->user(), $document);
                            $canApproveDoc = \App\Support\PonudaOdobravanjeAccess::canApproveDokument(auth()->user(), $document);
                            $pregledi = $document->relationLoaded('pregledi') ? $document->pregledi : collect();
                            $mojPregled = $pregledi->firstWhere('user_id', auth()->id());
                            $preglediPayload = $pregledi->map(fn ($p) => [
                                'user' => $p->user?->name,
                                'status' => $p->status,
                                'status_label' => $p->statusLabel(),
                                'badge' => $p->statusBadgeClass(),
                                'napomena' => $p->napomena,
                                'at' => $p->updated_at?->format('d.m.Y H:i'),
                            ])->values();
                        @endphp
                        <tr id="ponuda-dokument-{{ $document->id }}" class="offer-document-row">
                            <td data-label="Dokument" class="offer-document-file">
                                <a href="{{ $previewUrl }}" target="_blank" rel="noopener" class="d-flex align-items-start gap-2 fw-semibold text-break text-decoration-none">
                                    <i class="bi {{ $inlinePreview ? 'bi-file-earmark-image' : 'bi-file-earmark-text' }} fs-5"></i>
                                    <span>{{ $document->filename }}</span>
                                </a>
                                <div class="small text-muted">
                                    #{{ $document->id }} · {{ optional($document->created_at)->format('d.m.Y H:i') }}
                                    @if($document->uploader) · uneo/la {{ $document->uploader->name }} @endif
                                </div>
                                @if(($document->siblings_count ?? 1) > 1)
                                    <div class="small text-info mt-1">
                                        {{ $document->siblings_count }} dokumenta iste ponude — saglasnost, napomena i odobrenje važe za ovaj fajl.
                                    </div>
                                @endif
                            </td>
                            <td data-label="Projekat">{{ $project?->name ?? '—' }}</td>
                            <td data-label="Tender">
                                @if($tender)
                                    <a href="{{ route('analiza.ponuda', ['tender' => $tender->id]) }}">
                                        {{ $tender->name ?: 'Tender #'.$tender->id }}
                                    </a>
                                @else
                                    —
                                @endif
                            </td>
                            <td data-label="Poslovni partner">{{ $partner?->naziv ?? $document->poslovni_partner_name ?? '—' }}</td>
                            <td data-label="Vrsta ponude">
                                @if($document->ponuda)
                                    <span class="badge bg-light text-dark border">{{ $document->ponuda->tipAngazovanjaLabel() }}</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td data-label="Obrada" class="offer-review-cell">
                                @forelse($pregledi as $pregled)
                                    <div class="border-bottom pb-1 mb-1">
                                        <div class="d-flex flex-wrap gap-1 align-items-center">
                                            <span class="badge {{ $pregled->statusBadgeClass() }}">{{ $pregled->statusLabel() }}</span>
                                            <strong class="small">{{ $pregled->user?->name ?? '—' }}</strong>
                                        </div>
                                        <div class="small" style="white-space:pre-wrap;">{{ $pregled->napomena }}</div>
                                        <div class="small text-muted">{{ $pregled->updated_at?->format('d.m.Y H:i') }}</div>
                                    </div>
                                @empty
                                    <span class="text-muted small">Nema unosa — sačekaj napomene pre potpisa.</span>
                                @endforelse
                                @if($canAnnotateDoc)
                                    <button type="button"
                                            class="btn btn-sm btn-outline-primary mt-1 btn-pregled-dokumenta"
                                            data-url="{{ route('saglasnosti.ponude.pregled', $document) }}"
                                            data-doc-name="{{ $document->filename }}"
                                            data-my-status="{{ $mojPregled?->status }}"
                                            data-my-napomena="{{ $mojPregled?->napomena }}"
                                            data-pregledi='@json($preglediPayload)'>
                                        {{ $mojPregled ? 'Izmeni svoju napomenu' : 'Unesi napomenu i status' }}
                                    </button>
                                @endif
                            </td>
                            <td data-label="Status" class="offer-status-cell">
                                <div class="offer-status-controls">
                                <div class="form-check form-switch mb-2">
                                    @php
                                        $canToggleThisRevidovanje = ($canToggleRevidovanje ?? false) || $canAnnotateDoc;
                                        $revidCbId = 'revidovanje-'.$document->id;
                                    @endphp
                                    <input class="form-check-input revidovanje-checkbox" type="checkbox"
                                           id="{{ $revidCbId }}"
                                           data-ponuda-id="{{ $document->lista_ponuda_id }}"
                                           data-revidovanje-comment="{{ $document->ponuda?->revidovanje_comment }}"
                                           @checked((bool) $document->ponuda?->revidovanje)
                                           @disabled(! $canToggleThisRevidovanje)>
                                    <label class="form-check-label small {{ $canToggleThisRevidovanje ? '' : 'text-muted' }}" for="{{ $revidCbId }}">
                                        Revidovanje{{ ($document->siblings_count ?? 1) > 1 ? ' (cela ponuda)' : '' }}
                                    </label>
                                    @if($document->ponuda?->revidovanje && filled($document->ponuda?->revidovanje_comment))
                                        <div class="small text-muted mt-1" style="white-space:pre-wrap;">{{ $document->ponuda->revidovanje_comment }}</div>
                                    @endif
                                </div>
                                <div class="form-check form-switch mb-2">
                                    <input type="checkbox"
                                           class="form-check-input odobrena-checkbox"
                                           data-doc-id="{{ $document->id }}"
                                           data-doc-name="{{ $document->filename }}"
                                           data-was-approved="{{ $document->approved ? '1' : '0' }}"
                                           data-odobrio-id="{{ $document->odobrio_user_id ?: '' }}"
                                           @checked((bool) $document->approved)
                                           @disabled(! $canApproveDoc)>
                                    <label class="form-check-label small {{ $canApproveDoc ? '' : 'text-muted' }}">Odobrena</label>
                                </div>
                                <div class="form-check form-switch">
                                    <input type="checkbox"
                                           class="form-check-input btn-odustali"
                                           data-ponuda-id="{{ $document->lista_ponuda_id }}"
                                           data-partner="{{ $partner?->naziv ?? $document->poslovni_partner_name ?? 'Ponuda' }}"
                                           data-odustali="{{ $document->ponuda?->odustali ? '1' : '0' }}"
                                           data-komentar="{{ $document->ponuda?->odustali_komentar }}"
                                           @checked((bool) $document->ponuda?->odustali)
                                           @disabled(! $canMarkOdustali)>
                                    <label class="form-check-label small {{ $document->ponuda?->odustali ? 'fw-semibold text-danger' : '' }}">
                                        Odustali
                                    </label>
                                </div>
                                @if($document->ponuda?->odustali)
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
                                @elseif($document->hasOdbijena())
                                    <span class="badge bg-danger mt-2">Odbijena</span>
                                    @if($document->ponuda?->razlog_odbijanja && ($document->siblings_count ?? 1) <= 1)
                                        <div class="small text-muted mt-1">{{ $document->ponuda->razlog_odbijanja }}</div>
                                    @endif
                                @elseif(($document->siblings_count ?? 1) <= 1 && $document->ponuda?->ponuda_odbijena === 'da')
                                    <span class="badge bg-danger mt-2">Odbijena</span>
                                    @if($document->ponuda?->razlog_odbijanja)
                                        <div class="small text-muted mt-1">{{ $document->ponuda->razlog_odbijanja }}</div>
                                    @endif
                                @elseif($document->approved)
                                    <span class="badge {{ $document->odobrenaBadgeClass() }}"
                                          @if($document->odobrioUser) title="Odobrio: {{ $document->odobrioUser->name }}@if($document->odobreno_at) · {{ $document->odobreno_at->format('d.m.Y H:i') }}@endif"@endif>
                                        Odobrena
                                    </span>
                                @elseif($document->hasSaglasnost())
                                    <div class="mt-2">
                                        <a href="{{ $document->saglasnostPreviewUrl() }}"
                                           target="_blank" rel="noopener"
                                           class="badge bg-info text-dark text-decoration-none">
                                            Saglasnost dodata
                                        </a>
                                        <div class="small mt-1">
                                            <a href="{{ $document->saglasnostOpenUrl() }}" target="_blank" rel="noopener">
                                                {{ $document->saglasnost_filename ?: 'Otvori saglasnost' }}
                                            </a>
                                        </div>
                                    </div>
                                @elseif($document->revizija_google_file_id)
                                    <span class="badge bg-warning text-dark">Za reviziju</span>
                                @else
                                    <span class="badge bg-secondary">Čeka saglasnost</span>
                                @endif
                                </div>
                            </td>
                            <td data-label="Akcije" class="text-end offer-actions-cell">
                                <div class="d-grid gap-2">
                                    @if($document->hasSaglasnost())
                                        <a href="{{ $document->saglasnostOpenUrl() }}"
                                           target="_blank" rel="noopener"
                                           class="btn btn-sm btn-outline-success">
                                            <i class="bi bi-box-arrow-up-right me-1"></i> Otvori saglasnost
                                        </a>
                                    @endif
                                    @if($canAnnotateDoc)
                                    <button type="button"
                                            class="btn btn-sm {{ $document->hasSaglasnost() ? 'btn-outline-primary' : 'btn-primary' }} btn-anotiraj-dokument"
                                            data-doc-id="{{ $document->id }}"
                                            data-doc-filename="{{ $document->filename }}"
                                            data-has-saglasnost="{{ $document->hasSaglasnost() ? '1' : '0' }}"
                                            data-saglasnost-filename="{{ $document->saglasnost_filename }}"
                                            data-saglasnost-edit-url="{{ $document->saglasnostEditUrl() }}"
                                            title="{{ $document->hasSaglasnost() ? 'Nastavi anotaciju; potpis tek na kraju' : 'Anotiraj originalni dokument' }}">
                                        <i class="bi bi-pencil-square me-1"></i> {{ $document->hasSaglasnost() ? 'Anotiraj' : 'Anotiraj dokument' }}
                                    </button>
                                    @endif
                                    @if(($document->siblings_count ?? 1) > 1 && $document->userCanDelete(auth()->user()))
                                    <form method="POST" action="{{ route('ponude.dokumenti.delete', $document) }}"
                                          onsubmit="return confirm(@json('Obrisati dokument „'.$document->filename.'”? Ostali dokumenti ove ponude ostaju.'));">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                            <i class="bi bi-trash me-1"></i> Obriši dokument
                                        </button>
                                    </form>
                                    @endif
                                    @if($document->lista_ponuda_id)
                                    <button type="button"
                                            class="btn btn-sm btn-outline-secondary btn-ponuda-istorija"
                                            data-ponuda-id="{{ $document->lista_ponuda_id }}"
                                            title="Ko je šta evidentirao na ovoj ponudi">
                                        <i class="bi bi-clock-history me-1"></i> Istorija
                                    </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-5">
                                Nema dokumenata za izabrane filtere.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($documents->hasPages())
            <div class="card-footer clearfix">
                {{ $documents->links('pagination.custom') }}
            </div>
        @endif
    </div>
</div>

@include('ponuda.partials.odustali-modal')
@include('ponuda.partials.pregled-dokumenta-modal')
@include('ponuda.partials.anotacija-modal')
@include('ponuda.partials.saglasnosti-status-modals')
@include('ponuda.partials.istorija-aktivnosti-modal')
@endsection
