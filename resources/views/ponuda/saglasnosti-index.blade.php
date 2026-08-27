@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid py-4 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="h4 fw-bold mb-1">Saglasnosti na ponude</h2>
            <div class="text-muted small">Sve pristigle ponude — pretraga i anotiranje dokumenata</div>
        </div>
        <a href="{{ route('uputstvo.pracenje-ponuda') }}" class="btn btn-outline-info btn-sm" target="_blank" rel="noopener">Uputstvo</a>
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
                            <td style="min-width:220px;">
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
                            <td>
                                <div class="form-check mb-2">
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
                                        Revidovanje
                                    </label>
                                    @if($document->ponuda?->revidovanje && filled($document->ponuda?->revidovanje_comment))
                                        <div class="small text-muted mt-1" style="white-space:pre-wrap;">{{ $document->ponuda->revidovanje_comment }}</div>
                                    @endif
                                </div>
                                <div class="form-check mb-2">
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
                                <div class="form-check">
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
                                @elseif($document->ponuda?->ponuda_odbijena === 'da')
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
                            </td>
                            <td class="text-end">
                                <div class="d-flex flex-wrap gap-1 justify-content-end">
                                    @if($document->hasSaglasnost())
                                        <a href="{{ $document->saglasnostOpenUrl() }}"
                                           target="_blank" rel="noopener"
                                           class="btn btn-sm btn-outline-success">
                                            Otvori saglasnost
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
                                        {{ $document->hasSaglasnost() ? 'Anotiraj' : 'Anotiraj dokument' }}
                                    </button>
                                    @endif
                                    @if($document->lista_ponuda_id)
                                    <button type="button"
                                            class="btn btn-sm btn-outline-secondary btn-ponuda-istorija"
                                            data-ponuda-id="{{ $document->lista_ponuda_id }}"
                                            title="Ko je šta evidentirao na ovoj ponudi">
                                        Istorija
                                    </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-5">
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
