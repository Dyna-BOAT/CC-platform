@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<style>
    .communication-mail-page,
    .communication-mail-page input,
    .communication-mail-page select,
    .communication-mail-page textarea,
    .communication-mail-page button {
        font-family: "Segoe UI", Tahoma, Arial, "Helvetica Neue", Helvetica, sans-serif;
    }

    .communication-mail-editor {
        font-family: "Segoe UI", Tahoma, Arial, "Helvetica Neue", Helvetica, sans-serif;
        font-size: 14px;
        line-height: 1.5;
    }

    .communication-mail-page .ck-editor__editable_inline,
    .communication-mail-page .ck.ck-content {
        font-family: "Segoe UI", Tahoma, Arial, "Helvetica Neue", Helvetica, sans-serif;
        font-size: 14px;
        line-height: 1.5;
        color: #212529;
        min-height: 180px;
    }

    .js-matrix-recipient-box.is-matrix-search-ui {
        white-space: normal;
        cursor: pointer;
        user-select: text;
    }

    .js-matrix-recipient-box.is-matrix-search-ui.is-matrix-selected {
        outline: 2px solid #0b5ed7;
        outline-offset: 1px;
    }

    .communication-mail-page .comm-mail-section {
        background: #e7eef5;
        border: 1px solid #cfdbe8;
        border-radius: 0.6rem;
    }

    .communication-mail-page .comm-mail-section:not(.card) {
        padding: 0;
    }

    .communication-mail-page .comm-mail-section .border.rounded,
    .communication-mail-page .comm-mail-section .bg-light {
        background-color: #fff;
    }

    .communication-mail-page .comm-section-toggle {
        display: flex;
        width: 100%;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        border: 0;
        background: transparent;
        padding: 0.75rem 1.1rem;
        text-align: left;
        font-weight: 600;
        color: #1f2d3d;
    }

    .communication-mail-page .comm-section-toggle:hover {
        background: rgba(255, 255, 255, 0.35);
    }

    .communication-mail-page .comm-section-toggle .comm-section-chevron {
        transition: transform 0.15s ease;
        color: #6c7a89;
        flex: 0 0 auto;
    }

    .communication-mail-page .comm-section-toggle[aria-expanded="false"] .comm-section-chevron {
        transform: rotate(-90deg);
    }

    .communication-mail-page .comm-section-body {
        padding: 0 1.1rem 1rem;
    }

    .communication-mail-page .comm-section-body.collapse:not(.show) {
        display: none;
    }

    .communication-mail-page.container-fluid {
        max-width: none;
        padding-left: 0.75rem;
        padding-right: 0.75rem;
    }

    .communication-mail-page .comm-sent-panel {
        border: 1px solid #d7e0ea;
        border-radius: 0.65rem;
        overflow: hidden;
        background: #fff;
    }

    .communication-mail-page .comm-sent-panel > .card-header {
        border-bottom: 1px solid #d7e0ea;
        background: #f4f7fb;
        padding: 0.7rem 0.9rem;
    }

    .communication-mail-page .comm-sent-panel .card-body {
        padding: 0.75rem 0.6rem 0.9rem;
    }

    .communication-mail-page .comm-sent-tabs {
        gap: 0.35rem;
        border-bottom: 0;
        flex-wrap: wrap;
    }

    .communication-mail-page .comm-sent-tabs .nav-link {
        border: 1px solid #d5dee8;
        border-radius: 999px;
        padding: 0.28rem 0.75rem;
        color: #445366;
        background: #fff;
        font-size: 0.84rem;
        line-height: 1.2;
    }

    .communication-mail-page .comm-sent-tabs .nav-link:hover {
        background: #eef3f8;
        border-color: #c5d2e0;
    }

    .communication-mail-page .comm-sent-tabs .nav-link.active {
        color: #0b3a67;
        background: #dceaf8;
        border-color: #9fbfdd;
        font-weight: 600;
    }

    .communication-mail-page .comm-sent-tabs .nav-link.comm-attach-tab-match {
        color: #1b5e34;
        background: #dff3e6;
        border-color: #8ec99d;
    }

    .communication-mail-page .comm-sent-tabs .nav-link.comm-attach-tab-match.active {
        color: #14532d;
        background: #cdeed6;
        border-color: #6fb887;
        font-weight: 700;
    }

    .communication-mail-page .comm-sent-tabs .nav-link .badge {
        font-weight: 600;
        font-size: 0.72rem;
    }

    .communication-mail-page .comm-sent-tabs .nav-link.comm-attach-tab-match .badge {
        background: #b7e3c4 !important;
        color: #14532d !important;
        border-color: #8ec99d !important;
    }

    .communication-mail-page .comm-sent-table {
        font-size: 0.84rem;
        margin-bottom: 0;
        border-color: #e2e8f0;
    }

    .communication-mail-page .comm-sent-table thead th {
        position: sticky;
        top: 0;
        z-index: 2;
        background: #f1f5f9;
        border-bottom-width: 1px;
        white-space: nowrap;
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.02em;
        color: #475569;
        padding: 0.55rem 0.55rem;
        vertical-align: middle;
    }

    .communication-mail-page .comm-sent-table tbody td {
        padding: 0.55rem 0.55rem;
        vertical-align: top;
        border-color: #edf1f5;
    }

    .communication-mail-page .comm-sent-table tbody tr:hover {
        background: #f8fafc;
    }

    .communication-mail-page .comm-sent-table .comm-col-date {
        width: 5.5rem;
        white-space: nowrap;
        color: #334155;
        font-variant-numeric: tabular-nums;
    }

    .communication-mail-page .comm-sent-table .comm-col-person {
        min-width: 9rem;
        max-width: 12rem;
    }

    .communication-mail-page .comm-sent-table .comm-col-subject {
        min-width: 12rem;
        max-width: 18rem;
        font-weight: 600;
        color: #0f172a;
    }

    .communication-mail-page .comm-sent-table .comm-col-body {
        min-width: 12rem;
        max-width: 20rem;
    }

    .communication-mail-page .comm-sent-table .comm-body-preview {
        color: #475569;
        display: -webkit-box;
        -webkit-line-clamp: 3;
        -webkit-box-orient: vertical;
        overflow: hidden;
        white-space: normal;
        line-height: 1.4;
    }

    .communication-mail-page .comm-sent-table .comm-col-status,
    .communication-mail-page .comm-sent-table .comm-col-reminder {
        min-width: 7.5rem;
        max-width: 9rem;
    }

    .communication-mail-page .comm-sent-table .comm-col-actions {
        min-width: 7rem;
        white-space: nowrap;
    }

    .communication-mail-page .comm-sent-table .comm-col-comments {
        min-width: 11rem;
        max-width: 15rem;
    }

    .communication-mail-page .comm-sent-table .comm-col-files {
        min-width: 9rem;
        max-width: 13rem;
    }

    .communication-mail-page .comm-sent-scroll {
        max-height: min(70vh, 820px);
        overflow: auto;
        border: 1px solid #e5ebf2;
        border-radius: 0.45rem;
    }

    .communication-mail-page .js-comm-comment {
        background: #f8fafc;
        border-color: #e2e8f0 !important;
        padding: 0.45rem 0.55rem !important;
        margin-bottom: 0.4rem !important;
    }

    .communication-mail-page .comm-sent-table tbody tr.comm-attach-match > td,
    .communication-mail-page .comm-sent-table tbody tr.comm-subject-match > td {
        background-color: #eaf7ee !important;
    }

    .communication-mail-page .comm-sent-table tbody tr.comm-attach-match:hover > td,
    .communication-mail-page .comm-sent-table tbody tr.comm-subject-match:hover > td {
        background-color: #dff3e5 !important;
    }

    .communication-mail-page .comm-sent-table tbody tr.comm-attach-match .comm-col-files {
        box-shadow: inset 3px 0 0 #86c99a;
    }

    .communication-mail-page .comm-sent-table tbody tr.comm-subject-match .comm-col-subject {
        box-shadow: inset 3px 0 0 #86c99a;
    }

    .communication-mail-page .comm-attach-hit,
    .communication-mail-page .comm-subject-hit {
        background: #cdeed6 !important;
        border-radius: 0.2rem;
        padding: 0 0.15rem;
    }
</style>
<div class="container-fluid mt-3 mb-4 communication-mail-page">
    <div class="d-flex justify-content-between align-items-center mb-3 gap-2 flex-wrap">
        <div>
            <h3 class="mb-0">Komunikacija — {{ $project->name }}</h3>
            <div class="text-muted small">
                Slanje e-mailova osobama iz matrice komunikacije + evidencija (RFI/RFC/MS/MTS/TRM).
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('uputstvo.komunikacija-mail') }}" class="btn btn-outline-info btn-sm" target="_blank" rel="noopener">Uputstvo</a>
            <a href="{{ route('projects.communication-plan', $project) }}" class="btn btn-outline-secondary btn-sm">Matrica</a>
            <a href="{{ route('projects.overview', $project) }}" class="btn btn-outline-secondary btn-sm">← Nazad</a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('warning'))
        <div class="alert alert-warning">{{ session('warning') }}</div>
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

    @if(!empty($mailPrefillFromDinamika))
        <div class="alert alert-info py-2">
            Predmet i tekst poruke su pred popunjeni na osnovu {{ ($dinamikaVezaForMail ?? collect())->count() > 1 ? 'izabranih stavki' : 'stavke' }} dinamike izvođenja. Možete ih slobodno izmeniti pre slanja.
            Veza sa stavkama dinamike u evidenciji je <strong>opciona</strong> — poruku možete poslati i bez nje.
        </div>
    @endif

    @if(\App\Support\CommunicationMatrixAccess::canAddContact(auth()->user(), $project))
        @include('projects.communication.partials.partner-contact-picker', [
            'pickerId' => 'mail-partner-contact',
            'searchUrl' => route('projects.communication-plan.partners', $project),
            'storeUrl' => route('projects.communication-plan.partner-contact', $project),
        ])
    @endif

    <div class="card mb-4">
        <div class="card-header bg-light d-flex align-items-center justify-content-between gap-2">
            <button class="btn btn-link btn-sm text-decoration-none p-0 text-start text-dark flex-grow-1 fw-semibold"
                    type="button"
                    data-bs-toggle="collapse"
                    data-bs-target="#js-nova-poruka-collapse"
                    aria-expanded="true"
                    aria-controls="js-nova-poruka-collapse">
                Nova poruka
                <i class="bi bi-chevron-down ms-1 small text-muted"></i>
            </button>
        </div>
        <div class="collapse show" id="js-nova-poruka-collapse">
        <div class="card-body border-top">
            <form method="POST" action="{{ route('projects.communication.mail.send', $project) }}" enctype="multipart/form-data" id="comm-mail-form">
                @csrf

                <div class="alert alert-light border mb-3 py-2">
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="await_approval" value="1"
                               id="js-await-approval" @checked(old('await_approval'))>
                        <label class="form-check-label fw-semibold" for="js-await-approval">
                            Čekaj odobrenje pre slanja
                        </label>
                    </div>
                    <div class="small text-muted mt-1 mb-0">
                        Ako je čekirano, poruka se upisuje u označenu listu kao <strong>draft</strong> (bez Gmail slanja).
                        Posle odobrenja šalje se dugmetom „Odobri i pošalji” u listi ispod.
                    </div>
                </div>

                <ul class="nav nav-tabs mb-3" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="comm-tab-poruka" data-bs-toggle="tab" data-bs-target="#commPanePoruka" type="button" role="tab">Poruka</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="comm-tab-excel" data-bs-toggle="tab" data-bs-target="#commPaneExcel" type="button" role="tab">Excel tabela</button>
                    </li>
                </ul>
                <div class="tab-content">
                <div class="tab-pane fade show active" id="commPanePoruka" role="tabpanel">

                @if(!empty($dopunskaPonudaMode))
                    <div class="alert alert-warning border-warning d-flex align-items-start gap-2 mb-3">
                        <i class="bi bi-stars fs-4"></i>
                        <div class="flex-grow-1">
                            <div class="fw-semibold">Slanje ponude investitoru — Dopunski radovi</div>
                            <div class="small text-muted">
                                Niže možeš da označiš jednu ili više stavki dinamike izvođenja (sa flag-om „Dopunska ponuda"). Sve označene stavke biće vezane za ovaj email i evidentirane kao ponuda investitoru.
                            </div>
                        </div>
                    </div>
                    <input type="hidden" name="dopunska_ponuda" value="1">

                    <div class="card border-warning mb-3">
                        <div class="card-header bg-warning-subtle py-2">
                            <strong>Dopunske stavke dinamike za vezivanje uz ponudu</strong>
                            <span class="text-muted small">— označi (može više)</span>
                        </div>
                        <div class="card-body p-2">
                            @php
                                $preselected = collect($preselectedDinamikaIds ?? [])->map(fn($v) => (int) $v)->all();
                                $oldDinamikaIds = collect((array) old('dinamika_ids', $preselected))->map(fn($v) => (int) $v)->all();
                            @endphp
                            @if(($dopunskaPonudaStavke ?? collect())->isEmpty())
                                <div class="text-muted small p-3">
                                    Na ovom projektu trenutno nema stavki dinamike sa oznakom „Dopunska ponuda".
                                    Najpre ih označi kroz <a href="{{ route('dinamika.manage', ['project' => $project->id, 'verzija' => 1]) }}">Dinamiku izvođenja</a>.
                                </div>
                            @else
                                <div style="max-height: 260px; overflow:auto;">
                                    <table class="table table-sm table-bordered align-middle mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width:36px;">
                                                    <input type="checkbox" id="js-dinamika-all" class="form-check-input">
                                                </th>
                                                <th style="width:80px;">#</th>
                                                <th>Kategorije / Opis</th>
                                                <th style="width:90px;">Verzija</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($dopunskaPonudaStavke as $din)
                                                @php
                                                    $isChecked = in_array((int) $din->id, $oldDinamikaIds, true);
                                                    $kat = trim(implode(' / ', array_filter([
                                                        $din->grupaRadova ? ($din->grupaRadova->sifra . ' ' . $din->grupaRadova->naziv) : null,
                                                        $din->vrstaRadova ? ($din->vrstaRadova->sifra . ' ' . $din->vrstaRadova->naziv) : null,
                                                        $din->pozicijaRadova ? ($din->pozicijaRadova->sifra . ' ' . \Illuminate\Support\Str::limit($din->pozicijaRadova->naziv, 60)) : null,
                                                    ])));
                                                @endphp
                                                <tr>
                                                    <td>
                                                        <input type="checkbox" class="form-check-input js-dinamika-row"
                                                               name="dinamika_ids[]"
                                                               value="{{ $din->id }}"
                                                               {{ $isChecked ? 'checked' : '' }}>
                                                    </td>
                                                    <td class="small text-muted">#{{ $din->id }}</td>
                                                    <td class="small">
                                                        <div class="mb-1">@include('dinamika.panel.partials.dopunska-ponuda-badge', ['stavka' => $din, 'compact' => true])</div>
                                                        @if($kat !== '')
                                                            <div class="fw-semibold">{{ $kat }}</div>
                                                        @endif
                                                        @if(trim((string) $din->opis_radova) !== '')
                                                            <div class="text-muted">{{ \Illuminate\Support\Str::limit($din->opis_radova, 180) }}</div>
                                                        @endif
                                                        @if($kat === '' && trim((string) $din->opis_radova) === '')
                                                            <span class="text-muted">—</span>
                                                        @endif
                                                    </td>
                                                    <td class="small">v{{ (int) $din->verzija_br }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </div>
                    </div>
                @endif

                <div class="row g-3">
                    <div class="col-12">
                        <div class="comm-mail-section">
                        <button type="button" class="comm-section-toggle" data-bs-toggle="collapse"
                                data-bs-target="#comm-sec-primaoci" aria-expanded="false" aria-controls="comm-sec-primaoci">
                            <span>Primaoci (iz matrice komunikacije)</span>
                            <i class="bi bi-chevron-down comm-section-chevron" aria-hidden="true"></i>
                        </button>
                        <div class="collapse comm-section-body" id="comm-sec-primaoci">
                        <div class="small text-muted mb-2">Označite <strong>To</strong> pored osobe u matrici — žuti tagovi iznad moraju imati bar jednog primaoca pod „To” (ne samo CC).</div>
                        <div class="mb-2">
                            <label class="form-label small text-muted mb-1" for="js-matrix-recipient-filter">Pretraga (ime, uloga na projektu, uloga saradnika, firma, e-mail)</label>
                            <input type="search"
                                   class="form-control form-control-sm"
                                   id="js-matrix-recipient-filter"
                                   placeholder="Filtriraj listu…"
                                   autocomplete="off">
                            <div class="small text-muted mt-1">Kada je pretraga upisana, primaoci se prikazuju kao žuti okviri; isključite <strong>Uključi u slanje</strong> da osoba ne uđe u poruku (To/CC se onemogućavaju).</div>
                        </div>
                        <div class="mb-2">
                            <div class="small fw-bold mb-1">Izabrani primaoci:</div>
                            <div class="d-flex flex-wrap gap-2 align-items-center">
                                <div class="d-flex flex-wrap gap-2 align-items-center">
                                    <span class="small text-muted me-1">To</span>
                                    <div id="js-selected-to" class="d-flex flex-wrap gap-2"></div>
                                </div>
                                <div class="d-flex flex-wrap gap-2 align-items-center">
                                    <span class="small text-muted me-1">CC</span>
                                    <div id="js-selected-cc" class="d-flex flex-wrap gap-2"></div>
                                </div>
                            </div>
                        </div>
                        <div class="border rounded p-2" style="max-height: 240px; overflow:auto;">
                            @php
                                $mailOldToIds = collect((array) old('to_recipients', []))->map(fn ($v) => (int) $v)->filter(fn ($v) => $v > 0)->all();
                                $mailOldCcIds = collect((array) old('cc_recipients', []))->map(fn ($v) => (int) $v)->filter(fn ($v) => $v > 0)->all();
                            @endphp
                            <div class="row g-2" id="js-matrix-recipient-list">
                                @foreach(($matrixPeople ?? []) as $p)
                                    @php
                                        $matrixSearchBlob = \Illuminate\Support\Str::lower(implode(' ', array_filter([
                                            (string) ($p->name ?? ''),
                                            (string) ($p->position ?? ''),
                                            (string) ($p->contributor_role ?? ''),
                                            (string) ($p->company_name ?? ''),
                                            (string) ($p->email ?? ''),
                                        ])));
                                    @endphp
                                    <div class="col-12 col-md-6 js-matrix-recipient"
                                         data-search="{{ e($matrixSearchBlob) }}"
                                         data-person-name="{{ e((string) ($p->name ?? '')) }}"
                                         data-person-email="{{ e((string) ($p->email ?? '')) }}">
                                        <div class="js-matrix-recipient-box border rounded p-2 h-100">
                                            <div class="form-check mb-2 js-matrix-include-row d-none">
                                                <input type="checkbox" class="form-check-input js-matrix-include" id="matrix_include_{{ $p->id }}" checked autocomplete="off">
                                                <label class="form-check-label small fw-semibold" for="matrix_include_{{ $p->id }}">Uključi u slanje</label>
                                            </div>
                                            <div class="d-flex gap-2 align-items-start js-matrix-recipient-body">
                                                <div class="d-flex flex-column gap-1">
                                                    <label class="form-check mb-0 small">
                                                        <input class="form-check-input js-to" type="checkbox" name="to_recipients[]" value="{{ $p->id }}" @checked(in_array((int) $p->id, $mailOldToIds, true))>
                                                        <span class="form-check-label">To</span>
                                                    </label>
                                                    <label class="form-check mb-0 small">
                                                        <input class="form-check-input js-cc" type="checkbox" name="cc_recipients[]" value="{{ $p->id }}" @checked(in_array((int) $p->id, $mailOldCcIds, true))>
                                                        <span class="form-check-label">CC</span>
                                                    </label>
                                                </div>
                                                <div class="flex-grow-1 min-w-0">
                                                    <div class="fw-semibold">{{ $p->name ?? '—' }}</div>
                                                    <div class="small text-muted">{{ $p->position ?? '—' }} • {{ $p->email ?? 'bez email-a' }}</div>
                                                    <div class="small text-muted">{{ $p->company_name ?? '' }} • {{ $p->contributor_role ?? '' }}</div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <div id="js-matrix-recipient-empty" class="text-muted small py-2 d-none">Nema primaoca koji odgovaraju pretrazi.</div>
                        </div>
                        <div class="small text-muted mt-1">Napomena: ako osoba nema email, neće dobiti poruku.</div>
                        </div>
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="comm-mail-section">
                        <button type="button" class="comm-section-toggle" data-bs-toggle="collapse"
                                data-bs-target="#comm-sec-predmet" aria-expanded="false" aria-controls="comm-sec-predmet">
                            <span>Predmet, evidencija i status</span>
                            <i class="bi bi-chevron-down comm-section-chevron" aria-hidden="true"></i>
                        </button>
                        <div class="collapse comm-section-body" id="comm-sec-predmet">
                        <div class="row g-3">
                    <div class="col-12 col-lg-6">
                        <label class="form-label fw-semibold">Predmet</label>
                        <input type="text" class="form-control" name="subject" value="{{ old('subject', $mailPrefillSubject ?? ('Komunikacija — ' . $project->name)) }}" required>
                    </div>

                    <div class="col-12 col-lg-6">
                        <label class="form-label fw-semibold">Evidencija (lista)</label>
                        <div class="d-flex flex-wrap gap-3">
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="log_rfi" value="1" @checked(old('log_rfi'))>
                                <span class="form-check-label">RFI</span>
                            </label>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="log_rfc" value="1" @checked(old('log_rfc'))>
                                <span class="form-check-label">RFC</span>
                            </label>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="log_ms" value="1" id="log_ms" @checked(old('log_ms'))>
                                <span class="form-check-label">MS</span>
                            </label>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="log_mts" value="1" @checked(old('log_mts'))>
                                <span class="form-check-label">MTS</span>
                            </label>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="log_trm" value="1" @checked(old('log_trm'))>
                                <span class="form-check-label">TRM</span>
                            </label>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="log_obavestenja" value="1" @checked(old('log_obavestenja'))>
                                <span class="form-check-label">Obaveštenja</span>
                            </label>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="log_dopisi" value="1" @checked(old('log_dopisi'))>
                                <span class="form-check-label">Dopisi</span>
                            </label>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="log_td" value="1" @checked(old('log_td'))>
                                <span class="form-check-label">TD</span>
                            </label>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="log_dopunske_ponude" value="1" @checked(old('log_dopunske_ponude', !empty($dopunskaPonudaMode)))>
                                <span class="form-check-label">Dopunske ponude</span>
                            </label>
                        </div>
                        <div class="small text-muted mt-1">Ako ništa ne čekiraš, poruka se upisuje u RFI. U modu „Dopunska ponuda" automatski se evidentira i u „Dopunske ponude".</div>
                    </div>

                    <div class="col-12 col-lg-6 d-none" id="msGroupWrap">
                        <label class="form-label fw-semibold">MS — grupa radova</label>
                        <select class="form-select" name="ms_group" id="ms_group">
                            <option value="">Izaberi…</option>
                            @foreach(['AG' => 'AG radovi', 'TS' => 'TS instalacije', 'EE' => 'EE instalacije', 'TT' => 'TT instalacije', 'VIK' => 'VIK instalacije'] as $k => $lbl)
                                <option value="{{ $k }}" @selected(old('ms_group') === $k)>{{ $lbl }}</option>
                            @endforeach
                        </select>
                        <div class="small text-muted mt-1">Potrebno za “Status nabavke materijala” u izveštaju.</div>
                    </div>

                    <div class="col-12 col-lg-3">
                        <label class="form-label fw-semibold">Status</label>
                        <select class="form-select" name="status" id="js-comm-mail-status">
                            <option value="poslato" @selected(old('status', 'poslato') === 'poslato')>Poslato</option>
                            <option value="u_toku" @selected(old('status') === 'u_toku')>U toku</option>
                            <option value="potvrdjeno" @selected(old('status') === 'potvrdjeno')>Potvrđeno</option>
                            <option value="draft" @selected(old('status') === 'draft')>Draft (čeka odobrenje)</option>
                        </select>
                        <div class="small text-muted mt-1">Uz „Čekaj odobrenje” status se automatski postavlja na draft.</div>
                    </div>

                    <div class="col-12 col-lg-3">
                        <label class="form-label fw-semibold">Podsetnik (datum)</label>
                        <input type="date" class="form-control" name="reminder_at" value="{{ old('reminder_at') }}">
                        <div class="small text-muted mt-1">
                            Na izabrani datum (ujutru) dobijate notifikaciju u portalu ako status nije „Potvrđeno".
                        </div>
                    </div>
                        </div>
                        </div>
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="comm-mail-section">
                        <button type="button" class="comm-section-toggle" data-bs-toggle="collapse"
                                data-bs-target="#comm-sec-tekst" aria-expanded="false" aria-controls="comm-sec-tekst">
                            <span>Tekst poruke</span>
                            <i class="bi bi-chevron-down comm-section-chevron" aria-hidden="true"></i>
                        </button>
                        <div class="collapse comm-section-body" id="comm-sec-tekst">
                        <textarea id="communication_mail_body" name="body" class="form-control communication-mail-editor" rows="6">{{ old('body', $mailPrefillBody ?? '') }}</textarea>
                        <div class="form-text text-muted">
                            Formatiranje teksta (podebljano, liste, linkovi) — isti editor kao pri slanju upita za ponudu.
                        </div>
                        </div>
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="comm-mail-section">
                        <button type="button" class="comm-section-toggle" data-bs-toggle="collapse"
                                data-bs-target="#comm-sec-prilozi" aria-expanded="false" aria-controls="comm-sec-prilozi">
                            <span>Prilozi</span>
                            <i class="bi bi-chevron-down comm-section-chevron" aria-hidden="true"></i>
                        </button>
                        <div class="collapse comm-section-body" id="comm-sec-prilozi">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <button type="button" class="btn btn-outline-primary btn-sm" id="btnOpenDrivePick" data-bs-toggle="modal" data-bs-target="#drivePickModal">
                                Dodaj sa Drive
                            </button>
                            <span class="small text-muted" id="driveSourceHint">Označite fajlove pa kliknite „Dodaj u poruku” — linkovi idu u tekst pre potpisa.</span>
                        </div>
                        <div id="driveSelectedPreview" class="small mb-2 d-none"></div>
                        <input type="file" class="form-control" name="attachments[]" id="comm-mail-attachments" multiple>
                        <div id="excelAttachNote" class="small text-success mt-2 d-none"></div>
                        <div class="mt-3 p-3 border rounded bg-light">
                            <label class="form-label fw-semibold mb-1">Folder na Drive-u za čuvanje lokalnih priloga</label>
                            <input type="hidden" name="attachment_drive_path" id="attachmentDrivePath" value="{{ old('attachment_drive_path', '') }}">
                            <div class="input-group input-group-sm">
                                <input type="text" class="form-control" id="attachmentDrivePathDisplay" readonly
                                       value="{{ old('attachment_drive_path', '') }}"
                                       placeholder="Podrazumevano: po listi evidencije (2.0 Komunikacija / …)">
                                <button type="button" class="btn btn-outline-dark" data-bs-toggle="modal" data-bs-target="#driveSaveFolderModal">
                                    Izaberi folder
                                </button>
                                <button type="button" class="btn btn-outline-secondary" id="btnClearSaveFolder" title="Vrati podrazumevanu putanju">
                                    Podrazumevano
                                </button>
                            </div>
                            <div class="small text-muted mt-1">
                                Maks <strong>20 MB</strong> po fajlu (ukupno do 20 MB). Lokalni prilozi se arhiviraju na Drive u folder koji izaberete.
                                Ako ne izaberete folder, koristi se struktura komunikacije po listi evidencije.
                            </div>
                        </div>
                        </div>
                        </div>
                    </div>

                    @if(empty($dopunskaPonudaMode) && ($dinamikaVezaForMail ?? collect())->isNotEmpty())
                        @php
                            $oldVezaIds = collect((array) old('dinamika_ids', []))
                                ->map(fn ($v) => (int) $v)
                                ->filter(fn ($v) => $v > 0)
                                ->all();
                            $vezaCollapseOpen = !empty($oldVezaIds);
                        @endphp
                        <div class="col-12">
                            <div class="card comm-mail-section border-secondary mb-0">
                                <div class="card-header bg-light py-2 d-flex align-items-center justify-content-between gap-2">
                                    <button class="btn btn-link btn-sm text-decoration-none p-0 text-start" type="button"
                                            data-bs-toggle="collapse" data-bs-target="#js-dinamika-veza-collapse"
                                            aria-expanded="{{ $vezaCollapseOpen ? 'true' : 'false' }}">
                                        <strong>Veza sa stavkama dinamike izvođenja</strong>
                                        <span class="text-muted fw-normal">(opciono)</span>
                                    </button>
                                    <span class="text-muted small">evidencija u meta polju</span>
                                </div>
                                <div class="collapse {{ $vezaCollapseOpen ? 'show' : '' }}" id="js-dinamika-veza-collapse">
                                    <div class="card-body p-2 border-top">
                                        <div class="small text-muted mb-2">
                                            Nije obavezno. Ako ništa ne označite, poruka se šalje bez veze sa dinamikom.
                                            Stavke dinamike <strong>nisu</strong> email primaoci — za slanje koristite <strong>To</strong> u matrici iznad.
                                        </div>
                                        <div style="max-height: 260px; overflow:auto;">
                                            <table class="table table-sm table-bordered align-middle mb-0">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th style="width:36px;">
                                                            <input type="checkbox" id="js-dinamika-veza-all" class="form-check-input" title="Označi / skini sve">
                                                        </th>
                                                        <th style="width:80px;">#</th>
                                                        <th>Kategorije / Opis</th>
                                                        <th style="width:90px;">Verzija</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($dinamikaVezaForMail as $din)
                                                        @php
                                                            $isV = in_array((int) $din->id, $oldVezaIds, true);
                                                            $kat = trim(implode(' / ', array_filter([
                                                                $din->grupaRadova ? ($din->grupaRadova->sifra . ' ' . $din->grupaRadova->naziv) : null,
                                                                $din->vrstaRadova ? ($din->vrstaRadova->sifra . ' ' . $din->vrstaRadova->naziv) : null,
                                                                $din->pozicijaRadova ? ($din->pozicijaRadova->sifra . ' ' . \Illuminate\Support\Str::limit($din->pozicijaRadova->naziv, 60)) : null,
                                                            ])));
                                                        @endphp
                                                        <tr>
                                                            <td>
                                                                <input type="checkbox" class="form-check-input js-dinamika-veza-row"
                                                                       name="dinamika_ids[]"
                                                                       value="{{ $din->id }}"
                                                                       {{ $isV ? 'checked' : '' }}>
                                                            </td>
                                                            <td class="small text-muted">#{{ $din->id }}</td>
                                                            <td class="small">
                                                                <div class="mb-1">@include('dinamika.panel.partials.dopunska-ponuda-badge', ['stavka' => $din, 'compact' => true])</div>
                                                                @if($kat !== '')
                                                                    <div class="fw-semibold">{{ $kat }}</div>
                                                                @endif
                                                                @if(trim((string) $din->opis_radova) !== '')
                                                                    <div class="text-muted">{{ \Illuminate\Support\Str::limit($din->opis_radova, 180) }}</div>
                                                                @endif
                                                                @if($kat === '' && trim((string) $din->opis_radova) === '')
                                                                    <span class="text-muted">—</span>
                                                                @endif
                                                            </td>
                                                            <td class="small">v{{ (int) $din->verzija_br }}</td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endif

                    <div class="col-12 text-end">
                        <button type="submit" class="btn btn-primary" id="js-comm-mail-send">Pošalji</button>
                    </div>
                </div>
                </div>

                <div class="tab-pane fade" id="commPaneExcel" role="tabpanel">
                    <div class="comm-mail-section">
                        <button type="button" class="comm-section-toggle" data-bs-toggle="collapse"
                                data-bs-target="#comm-sec-excel" aria-expanded="false" aria-controls="comm-sec-excel">
                            <span>Excel tabela za prilog</span>
                            <i class="bi bi-chevron-down comm-section-chevron" aria-hidden="true"></i>
                        </button>
                        <div class="collapse comm-section-body" id="comm-sec-excel">
                        <div class="small text-muted mb-3">
                            Popunite tabelu za RFC, MS, MTS ili drugi mail. Kad je označeno <strong>RFC</strong> ili <strong>MS</strong>, svaki red ima status <strong>A</strong> ili <strong>B</strong> i filter po tom statusu.
                            <strong>Sačuvaj i priloži uz mail</strong> čuva .xlsx na Drive, upisuje podatke u bazu kao <strong>upit sa ugnježđenim redovima</strong>, i ubacuje link u tekst poruke.
                        </div>
                        <div class="row g-2 align-items-end mb-3">
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold mb-1" for="excel-filename">Naziv fajla</label>
                                <input type="text" class="form-control form-control-sm" id="excel-filename" value="tabela" maxlength="80">
                            </div>
                            <div class="col-12 col-md-3 d-none" id="excel-status-filter-wrap">
                                <label class="form-label fw-semibold mb-1" for="excel-status-filter">Filter statusa</label>
                                <select class="form-select form-select-sm" id="excel-status-filter">
                                    <option value="">Svi</option>
                                    <option value="A">A</option>
                                    <option value="B">B</option>
                                </select>
                            </div>
                            <div class="col-12 col-md-3 d-flex flex-wrap gap-2">
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="excel-add-row">Dodaj red</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="excel-add-col">Dodaj kolonu</button>
                                <button type="button" class="btn btn-primary btn-sm" id="excel-save-attach">Sačuvaj i priloži uz mail</button>
                            </div>
                        </div>
                        <div class="table-responsive border rounded bg-white">
                            <table class="table table-sm table-bordered align-middle mb-0" id="excel-grid">
                                <thead class="table-light">
                                    <tr id="excel-head-row">
                                        <th style="width:88px;" id="excel-status-head" class="d-none">Status</th>
                                        <th><input class="form-control form-control-sm excel-head" value="R.br"></th>
                                        <th><input class="form-control form-control-sm excel-head" value="Opis"></th>
                                        <th><input class="form-control form-control-sm excel-head" value="Količina"></th>
                                        <th><input class="form-control form-control-sm excel-head" value="Jed. mere"></th>
                                        <th><input class="form-control form-control-sm excel-head" value="Napomena"></th>
                                    </tr>
                                </thead>
                                <tbody id="excel-body"></tbody>
                            </table>
                        </div>
                        <div id="excel-save-status" class="small mt-2"></div>

                        <hr class="my-3">
                        <div class="fw-semibold mb-1">Sačuvani upiti (ugnježđene liste)</div>
                        <div class="small text-muted mb-2">Svaki upit čuva zaglavlja i redove. Filter radi po izabranoj koloni i kriterijumu.</div>
                        <div id="excel-upiti-list">
                            @forelse(($excelUpiti ?? collect()) as $upit)
                                @php
                                    $headers = array_values((array) ($upit->headers ?? []));
                                @endphp
                                <div class="border rounded mb-2 bg-white js-excel-upit"
                                     data-upit-id="{{ $upit->id }}"
                                     data-headers='@json($headers)'
                                     data-with-status="{{ $upit->with_status ? 1 : 0 }}">
                                    <button type="button"
                                            class="btn btn-link text-decoration-none text-start w-100 px-3 py-2 js-excel-upit-toggle"
                                            data-bs-toggle="collapse"
                                            data-bs-target="#excel-upit-{{ $upit->id }}"
                                            aria-expanded="false">
                                        <div class="d-flex justify-content-between gap-2 align-items-center">
                                            <div>
                                                <strong>{{ $upit->title }}</strong>
                                                <span class="small text-muted ms-1">
                                                    {{ strtoupper((string) ($upit->list_key ?? '')) }}
                                                    · {{ $upit->rows->count() }} redova
                                                    · {{ optional($upit->created_at)->format('d.m.Y H:i') }}
                                                    @if($upit->user?->name)
                                                        · {{ $upit->user->name }}
                                                    @endif
                                                </span>
                                            </div>
                                            <i class="bi bi-chevron-down"></i>
                                        </div>
                                    </button>
                                    <div class="collapse border-top" id="excel-upit-{{ $upit->id }}">
                                        <div class="p-2">
                                            <div class="row g-2 align-items-end mb-2">
                                                <div class="col-12 col-md-3">
                                                    <label class="form-label small mb-1">Kolona</label>
                                                    <select class="form-select form-select-sm js-excel-filter-column">
                                                        <option value="">— sve kolone —</option>
                                                        @foreach($headers as $hi => $h)
                                                            <option value="{{ $hi }}">{{ $h !== '' ? $h : ('Kolona '.($hi + 1)) }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="col-12 col-md-2">
                                                    <label class="form-label small mb-1">Način</label>
                                                    <select class="form-select form-select-sm js-excel-filter-mode">
                                                        <option value="contains">Sadrži</option>
                                                        <option value="equals">Jednako</option>
                                                    </select>
                                                </div>
                                                <div class="col-12 col-md-3">
                                                    <label class="form-label small mb-1">Kriterijum</label>
                                                    <input type="search" class="form-control form-control-sm js-excel-filter-q" placeholder="tekst…" maxlength="200">
                                                </div>
                                                @if($upit->with_status)
                                                    <div class="col-12 col-md-2">
                                                        <label class="form-label small mb-1">Status</label>
                                                        <select class="form-select form-select-sm js-excel-filter-status">
                                                            <option value="">A+B</option>
                                                            <option value="A">A</option>
                                                            <option value="B">B</option>
                                                        </select>
                                                    </div>
                                                @endif
                                                <div class="col-12 col-md-2 d-flex gap-1">
                                                    <button type="button" class="btn btn-primary btn-sm flex-grow-1 js-excel-filter-apply">Filtriraj</button>
                                                    <button type="button" class="btn btn-outline-secondary btn-sm js-excel-filter-reset" title="Poništi">✕</button>
                                                </div>
                                            </div>
                                            <div class="small text-muted mb-1 js-excel-filter-hint">Prikaz svih {{ $upit->rows->count() }} redova.</div>
                                            <div class="table-responsive" style="max-height:280px; overflow:auto;">
                                                <table class="table table-sm table-bordered mb-0">
                                                    <thead class="table-light">
                                                        <tr>
                                                            @if($upit->with_status)<th>Status</th>@endif
                                                            @foreach($headers as $h)
                                                                <th>{{ $h !== '' ? $h : '—' }}</th>
                                                            @endforeach
                                                        </tr>
                                                    </thead>
                                                    <tbody class="js-excel-upit-rows">
                                                        @foreach($upit->rows as $row)
                                                            <tr>
                                                                @if($upit->with_status)
                                                                    <td>{{ in_array((string) $row->status, ['A', 'B'], true) ? $row->status : '—' }}</td>
                                                                @endif
                                                                @foreach($headers as $hi => $h)
                                                                    <td>{{ $row->cells[$hi] ?? '' }}</td>
                                                                @endforeach
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                            @if($upit->drive_url)
                                                <div class="small mt-2">
                                                    Drive: <a href="{{ $upit->drive_url }}" target="_blank" rel="noopener">otvori fajl</a>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @empty
                                <div class="small text-muted js-excel-upiti-empty">Još nema sačuvanih upita. Sačuvaj tabelu da se pojavi ovde.</div>
                            @endforelse
                        </div>
                        </div>
                    </div>
                </div>
                </div>
            </form>
        </div>
        </div>
    </div>

    @php
        $manualEntryOpen = (session('success') && str_contains((string) session('success'), 'Ručno sačuvano'))
            || old('subject') !== null;
    @endphp
    <div class="card mb-4 border-secondary">
        <div class="card-header bg-light d-flex align-items-center justify-content-between gap-2">
            <button class="btn btn-link btn-sm text-decoration-none p-0 text-start text-dark flex-grow-1"
                    type="button"
                    data-bs-toggle="collapse"
                    data-bs-target="#js-manual-evidencija-collapse"
                    aria-expanded="{{ $manualEntryOpen ? 'true' : 'false' }}"
                    aria-controls="js-manual-evidencija-collapse">
                <strong>Ručni unos u evidenciju</strong>
                <span class="text-muted fw-normal small ms-1">— bez slanja emaila (npr. telefon, sastanak, spoljni mail)</span>
                <i class="bi bi-chevron-down ms-1 small text-muted"></i>
            </button>
        </div>
        <div id="js-manual-evidencija-collapse" class="collapse {{ $manualEntryOpen ? 'show' : '' }}">
            <div class="card-body border-top">
                <form method="POST" action="{{ route('projects.communication.mail.manual', $project) }}" id="comm-mail-manual-form">
                    @csrf
                    <div class="row g-3">
                        <div class="col-12 col-lg-6">
                            <label class="form-label fw-semibold">Predmet</label>
                            <input type="text" class="form-control" name="subject" required maxlength="255"
                                   value="{{ old('subject', 'Ručni unos — '.$project->name) }}">
                        </div>
                        <div class="col-12 col-lg-3">
                            <label class="form-label fw-semibold">Status</label>
                            <select class="form-select" name="status">
                                <option value="poslato" selected>Poslato</option>
                                <option value="u_toku">U toku</option>
                                <option value="potvrdjeno">Potvrđeno</option>
                                <option value="draft">Draft (čeka odobrenje)</option>
                            </select>
                        </div>
                        <div class="col-12 col-lg-3">
                            <label class="form-label fw-semibold">Podsetnik</label>
                            <input type="date" class="form-control" name="reminder_at">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Evidencija (lista)</label>
                            <div class="d-flex flex-wrap gap-3">
                                <label class="form-check"><input class="form-check-input" type="checkbox" name="log_rfi" value="1" checked><span class="form-check-label">RFI</span></label>
                                <label class="form-check"><input class="form-check-input" type="checkbox" name="log_rfc" value="1"><span class="form-check-label">RFC</span></label>
                                <label class="form-check"><input class="form-check-input" type="checkbox" name="log_ms" value="1" id="manual_log_ms"><span class="form-check-label">MS</span></label>
                                <label class="form-check"><input class="form-check-input" type="checkbox" name="log_mts" value="1"><span class="form-check-label">MTS</span></label>
                                <label class="form-check"><input class="form-check-input" type="checkbox" name="log_trm" value="1"><span class="form-check-label">TRM</span></label>
                                <label class="form-check"><input class="form-check-input" type="checkbox" name="log_obavestenja" value="1"><span class="form-check-label">Obaveštenja</span></label>
                                <label class="form-check"><input class="form-check-input" type="checkbox" name="log_dopisi" value="1"><span class="form-check-label">Dopisi</span></label>
                                <label class="form-check"><input class="form-check-input" type="checkbox" name="log_td" value="1"><span class="form-check-label">TD</span></label>
                                <label class="form-check"><input class="form-check-input" type="checkbox" name="log_dopunske_ponude" value="1"><span class="form-check-label">Dopunske ponude</span></label>
                            </div>
                        </div>
                        <div class="col-12 col-lg-6 d-none" id="manualMsGroupWrap">
                            <label class="form-label fw-semibold">MS — grupa radova</label>
                            <select class="form-select" name="ms_group">
                                <option value="">Izaberi…</option>
                                @foreach(['AG' => 'AG radovi', 'TS' => 'TS instalacije', 'EE' => 'EE instalacije', 'TT' => 'TT instalacije', 'VIK' => 'VIK instalacije'] as $k => $lbl)
                                    <option value="{{ $k }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Tekst / napomena</label>
                            <textarea class="form-control" name="body" rows="4" maxlength="50000"
                                      placeholder="Šta je dogovoreno / poslato van sistema…"></textarea>
                        </div>
                        <div class="col-12 text-end">
                            <button type="submit" class="btn btn-outline-dark">Sačuvaj u evidenciju</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @php
        $tabs = [
            ['key' => 'rfi', 'label' => 'RFI', 'rows' => $rfi ?? collect()],
            ['key' => 'rfc', 'label' => 'RFC', 'rows' => $rfc ?? collect()],
            ['key' => 'ms',  'label' => 'MS',  'rows' => $ms ?? collect()],
            ['key' => 'mts', 'label' => 'MTS', 'rows' => $mts ?? collect()],
            ['key' => 'trm', 'label' => 'TRM', 'rows' => $trm ?? collect()],
            ['key' => 'obavestenja', 'label' => 'Obaveštenja', 'rows' => $obavestenja ?? collect()],
            ['key' => 'dopisi', 'label' => 'Dopisi', 'rows' => $dopisi ?? collect()],
            ['key' => 'td', 'label' => 'TD', 'rows' => $td ?? collect()],
            ['key' => 'dopunske_ponude', 'label' => 'Dopunske ponude', 'rows' => $dopunskePonude ?? collect()],
        ];
    @endphp

    @php
        $activeCommList = strtolower(trim((string) request('lista', '')));
        $allowedCommLists = ['rfi', 'rfc', 'ms', 'mts', 'trm', 'obavestenja', 'dopisi', 'td', 'dopunske_ponude'];
        if (! in_array($activeCommList, $allowedCommLists, true)) {
            $activeCommList = (string) (($tabs[0]['key'] ?? 'rfi'));
        }
    @endphp
    <div class="card comm-sent-panel" id="liste-poslato">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <button class="btn btn-link btn-sm text-decoration-none p-0 text-start text-dark flex-grow-1"
                    type="button"
                    data-bs-toggle="collapse"
                    data-bs-target="#js-liste-poslato-collapse"
                    aria-expanded="false"
                    aria-controls="js-liste-poslato-collapse">
                <strong>Liste (poslato)</strong>
                <span class="text-muted fw-normal small ms-1">— pregled evidencije po tipu komunikacije</span>
                <i class="bi bi-chevron-down ms-1 small text-muted"></i>
            </button>
        </div>
        <div class="collapse" id="js-liste-poslato-collapse">
        <div class="card-body border-top">
            <div class="row g-2 align-items-end mb-3 px-1">
                <div class="col-12 col-lg-5">
                    <label class="form-label small mb-1" for="q_predmet">Pretraga po predmetu</label>
                    <div class="input-group input-group-sm">
                        <input type="search" class="form-control" id="q_predmet"
                               value=""
                               placeholder="npr. RFI, obaveštenje, dinamika… (bez osvežavanja)"
                               maxlength="120"
                               autocomplete="off">
                        <button type="button" class="btn btn-outline-secondary" id="q_predmet_clear" title="Poništi pretragu predmeta">✕</button>
                    </div>
                    <div class="small text-muted mt-1 d-none" id="q_predmet_hint"></div>
                </div>
                <div class="col-12 col-lg-5">
                    <label class="form-label small mb-1" for="q_prilog">Pretraga po prilozima</label>
                    <div class="input-group input-group-sm">
                        <input type="search" class="form-control" id="q_prilog"
                               value=""
                               placeholder="npr. naziv fajla, PDF… (bez osvežavanja)"
                               maxlength="120"
                               autocomplete="off">
                        <button type="button" class="btn btn-outline-secondary" id="q_prilog_clear" title="Poništi pretragu priloga">✕</button>
                    </div>
                    <div class="small text-muted mt-1 d-none" id="q_prilog_hint"></div>
                </div>
            </div>
            <ul class="nav nav-pills comm-sent-tabs mb-3 px-1" role="tablist">
                @foreach($tabs as $t)
                    <li class="nav-item" role="presentation">
                        <button class="nav-link @if($activeCommList === $t['key']) active @endif"
                                id="comm-list-tab-{{ $t['key'] }}"
                                data-bs-toggle="tab"
                                data-bs-target="#tab-{{ $t['key'] }}"
                                type="button" role="tab"
                                data-list-key="{{ $t['key'] }}">
                            {{ $t['label'] }}
                            <span class="badge text-bg-light text-secondary border ms-1">{{ count($t['rows']) }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>
            <div class="tab-content">
                @foreach($tabs as $t)
                    <div class="tab-pane fade @if($activeCommList === $t['key']) show active @endif" id="tab-{{ $t['key'] }}" role="tabpanel">
                        <div class="comm-sent-scroll">
                            <table class="table table-sm align-middle comm-sent-table">
                                <thead>
                                    <tr>
                                        <th class="comm-col-date">Datum</th>
                                        <th class="comm-col-subject">Predmet</th>
                                        <th class="comm-col-person">Kome</th>
                                        <th class="comm-col-person">Poslao</th>
                                        <th class="comm-col-status">Status</th>
                                        <th class="comm-col-reminder">Podsetnik</th>
                                        <th class="comm-col-actions">Odgovori</th>
                                        <th class="comm-col-body">Tekst</th>
                                        <th class="comm-col-comments">Komentari</th>
                                        <th class="comm-col-files">Prilozi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($t['rows'] as $row)
                                        @php
                                            $attachNames = ($row->attachments ?? collect())
                                                ->map(fn ($a) => (string) ($a->original_name ?? ''))
                                                ->filter()
                                                ->values()
                                                ->all();
                                        @endphp
                                        <tr class="js-comm-sent-row"
                                            data-subject="{{ e(mb_strtolower((string) ($row->subject ?? ''))) }}"
                                            data-attach-names="{{ e(mb_strtolower(implode("\n", $attachNames))) }}">
                                            <td class="comm-col-date">{{ optional($row->created_at)->format('d.m.Y') }}</td>
                                            <td class="comm-col-subject">
                                                <div class="js-comm-subject-label" title="{{ $row->subject }}">{{ \Illuminate\Support\Str::limit((string) $row->subject, 90) }}</div>
                                            </td>
                                            <td class="comm-col-person">
                                                <div>{{ $row->to_name ?? '—' }}</div>
                                                @if(!empty($row->to_position))
                                                    <div class="small text-muted">{{ $row->to_position }}</div>
                                                @endif
                                                <div class="small text-muted">{{ $row->to_email }}</div>
                                                @if(!empty($row->meta['manual_entry']))
                                                    <span class="badge text-bg-secondary mt-1">Ručni unos</span>
                                                @endif
                                            </td>
                                            <td class="comm-col-person">
                                                @php
                                                    $senderName = trim((string) ($row->sender?->name ?? ''));
                                                    $senderEmail = trim((string) ($row->sender?->email ?? ''));
                                                @endphp
                                                @if($senderName !== '' || $senderEmail !== '')
                                                    <div>{{ $senderName !== '' ? $senderName : '—' }}</div>
                                                    @if($senderEmail !== '')
                                                        <div class="small text-muted">{{ $senderEmail }}</div>
                                                    @endif
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                            <td class="comm-col-status">
                                                @php
                                                    $statusVal = $row->status ?? 'poslato';
                                                    $isDraftRow = $statusVal === 'draft' || ! empty($row->meta['await_approval']);
                                                @endphp
                                                <select class="form-select form-select-sm js-comm-status"
                                                        data-list="{{ $t['key'] }}"
                                                        data-id="{{ $row->id }}"
                                                        data-prev="{{ $statusVal }}">
                                                    <option value="draft" @selected($statusVal === 'draft')>Draft</option>
                                                    <option value="poslato" @selected($statusVal === 'poslato')>Poslato</option>
                                                    <option value="u_toku" @selected($statusVal === 'u_toku')>U toku</option>
                                                    <option value="potvrdjeno" @selected($statusVal === 'potvrdjeno')>Potvrđeno</option>
                                                </select>
                                                @if($isDraftRow)
                                                    <form method="POST"
                                                          action="{{ route('projects.communication.mail.approve', ['project' => $project, 'list' => $t['key'], 'mail' => $row->id]) }}"
                                                          class="mt-1 mb-0"
                                                          onsubmit="return confirm('Odobriti draft i poslati email na {{ e($row->to_email) }}?');">
                                                        @csrf
                                                        <button type="submit" class="btn btn-success btn-sm w-100">Odobri i pošalji</button>
                                                    </form>
                                                    <div class="small text-warning mt-1">Čeka odobrenje</div>
                                                @endif
                                            </td>
                                            <td class="comm-col-reminder">
                                                @php
                                                    $reminderDate = $row->reminder_at;
                                                    if (!$reminderDate && !empty($row->meta['reminder_at'])) {
                                                        try {
                                                            $reminderDate = \Carbon\Carbon::parse($row->meta['reminder_at']);
                                                        } catch (\Throwable $e) {
                                                            $reminderDate = null;
                                                        }
                                                    }
                                                    $remVal = $reminderDate ? $reminderDate->format('Y-m-d') : '';
                                                    $statusForRem = $row->status ?? 'poslato';
                                                    $reminderPending = $remVal !== '' && $statusForRem !== 'potvrdjeno' && empty($row->reminder_sent_at);
                                                @endphp
                                                @if($remVal !== '')
                                                    <div class="small fw-semibold mb-1 js-comm-reminder-label">{{ $reminderDate->format('d.m.Y') }}</div>
                                                @else
                                                    <div class="small text-muted mb-1 js-comm-reminder-label">—</div>
                                                @endif
                                                <input type="date"
                                                       class="form-control form-control-sm js-comm-reminder"
                                                       data-list="{{ $t['key'] }}"
                                                       data-id="{{ $row->id }}"
                                                       data-prev="{{ $remVal }}"
                                                       value="{{ $remVal }}"
                                                       title="Datum podsetnika">
                                                @if($reminderPending)
                                                    <div class="small text-warning mt-1">Čeka podsetnik</div>
                                                @elseif(!empty($row->reminder_sent_at))
                                                    <div class="small text-muted mt-1">Notif. {{ $row->reminder_sent_at->format('d.m.Y') }}</div>
                                                @endif
                                            </td>
                                            <td class="comm-col-actions">
                                                @php
                                                    $canSeeCommReplies = auth()->check()
                                                        && filled($row->subject)
                                                        && (
                                                            (int) ($row->sent_by ?? 0) === (int) auth()->id()
                                                            || auth()->user()->hasAnyRole(['admin', 'superadmin'])
                                                        );
                                                    $replyListLabel = match ($t['key']) {
                                                        'rfi' => 'RFI',
                                                        'rfc' => 'RFC',
                                                        'ms' => 'MS',
                                                        'mts' => 'MTS',
                                                        'trm' => 'TRM',
                                                        'obavestenja' => 'Obavestenja',
                                                        'dopisi' => 'Dopisi',
                                                        'td' => 'TD',
                                                        'dopunske_ponude' => 'Dopunske ponude',
                                                        default => strtoupper((string) $t['key']),
                                                    };
                                                    $replyFolderKey = $replyListLabel.'-'.str_pad((string) $row->id, 4, '0', STR_PAD_LEFT);
                                                @endphp
                                                @if($canSeeCommReplies)
                                                    <button type="button"
                                                            class="btn btn-outline-primary btn-sm js-gmail-replies"
                                                            data-url="{{ route('projects.communication.mail.gmail-replies', ['project' => $project, 'list' => $t['key'], 'mail' => $row->id]) }}"
                                                            data-attachment-url="{{ route('projects.communication.mail.gmail-reply-attachment', ['project' => $project, 'list' => $t['key'], 'mail' => $row->id]) }}"
                                                            data-import-url="{{ route('projects.communication.mail.gmail-reply-attachments.import', ['project' => $project, 'list' => $t['key'], 'mail' => $row->id]) }}"
                                                            data-storage-destination="Drive projekta: folder {{ $replyListLabel }} / {{ $replyFolderKey }} / ODGOVOR"
                                                            data-suggestion-title="Prilog iz odgovora može da se sačuva uz ovu poruku."
                                                            data-select-label="Dodaj kao prilog odgovora"
                                                            data-import-label="Dodaj označene priloge"
                                                            data-partner="{{ $row->to_name ?: $row->to_email }}"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#gmailRepliesModal">
                                                        Odgovori
                                                    </button>
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                            <td class="comm-col-body">
                                                <div class="small communication-mail-editor comm-body-preview"
                                                     title="{{ \Illuminate\Support\Str::limit(strip_tags($row->body), 400) }}">
                                                    {{ \Illuminate\Support\Str::limit(strip_tags($row->body), 180) }}
                                                </div>
                                            </td>
                                            <td class="comm-col-comments js-comm-comments-cell"
                                                data-list="{{ $t['key'] }}"
                                                data-id="{{ $row->id }}">
                                                @php
                                                    $authUser = auth()->user();
                                                    $canManageAnyComment = $authUser && (
                                                        $authUser->hasAnyRole([
                                                            'admin', 'superadmin', 'Direktor', 'direktor',
                                                            'izvrsni direktor', 'tehnicki direktor',
                                                            'Tehnički direktor', 'Tehnicki direktor', 'Tehnički Direktor', 'tehnicki',
                                                        ])
                                                    );
                                                @endphp
                                                <div class="js-comm-comments-list">
                                                    @forelse(($row->comments ?? collect()) as $c)
                                                        @php
                                                            $canEditThis = $authUser && (
                                                                (int) ($c->user_id ?? 0) === (int) $authUser->id
                                                                || $canManageAnyComment
                                                            );
                                                        @endphp
                                                        <div class="border rounded small js-comm-comment"
                                                             data-id="{{ $c->id }}">
                                                            <div class="js-comm-comment-body" style="white-space: pre-wrap;">{{ $c->body }}</div>
                                                            <div class="mt-1 text-muted">
                                                                <span class="fw-semibold js-comm-comment-sig">{{ $c->displaySignature() }}</span>
                                                                <span class="ms-1">· {{ optional($c->updated_at ?? $c->created_at)->format('d.m.Y') }}</span>
                                                            </div>
                                                            @if($canEditThis)
                                                                <button type="button"
                                                                        class="btn btn-link btn-sm p-0 mt-1 js-comm-comment-edit">
                                                                    Izmeni
                                                                </button>
                                                            @endif
                                                        </div>
                                                    @empty
                                                        <div class="text-muted small js-comm-comments-empty">Nema komentara.</div>
                                                    @endforelse
                                                </div>
                                                <button type="button"
                                                        class="btn btn-outline-primary btn-sm mt-1 js-comm-comment-add"
                                                        data-list="{{ $t['key'] }}"
                                                        data-id="{{ $row->id }}"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#commCommentModal">
                                                    + Komentar
                                                </button>
                                            </td>
                                            <td class="comm-col-files">
                                                @if(($row->attachments ?? collect())->count() > 0)
                                                    <ul class="mb-0 ps-3 small">
                                                        @foreach($row->attachments as $a)
                                                            <li class="mb-1 js-comm-attach-item"
                                                                data-attach-name="{{ e(mb_strtolower((string) ($a->original_name ?? ''))) }}">
                                                                @php
                                                                    $docType = $a->doc_type ?? null;
                                                                    $docBadge = match ($docType) {
                                                                        'odgovor' => ['label' => 'Odgovor', 'class' => 'text-bg-success'],
                                                                        'izvestaj' => ['label' => 'Izveštaj', 'class' => 'text-bg-info'],
                                                                        default => ['label' => 'Pitanje', 'class' => 'text-bg-secondary'],
                                                                    };
                                                                @endphp
                                                                <span class="badge {{ $docBadge['class'] }} me-1">{{ $docBadge['label'] }}</span>
                                                                <span class="js-comm-attach-label">
                                                                    @if($a->url)
                                                                        <a href="{{ $a->url }}" target="_blank">{{ \Illuminate\Support\Str::limit($a->original_name, 28) }}</a>
                                                                    @else
                                                                        {{ \Illuminate\Support\Str::limit($a->original_name, 28) }}
                                                                    @endif
                                                                </span>
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                @else
                                                    <span class="text-muted small">—</span>
                                                @endif

                                                <div class="mt-2">
                                                    <button type="button"
                                                            class="btn btn-outline-secondary btn-sm js-open-typed-attach"
                                                            data-list="{{ $t['key'] }}"
                                                            data-id="{{ $row->id }}"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#typedAttachModal">
                                                        + Prilog
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="10" class="text-muted text-center py-4">Nema poruka u ovoj listi.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
        </div>
    </div>
</div>
@include('ponuda.partials.gmail-replies-modal')
@endsection

@push('scripts')
<script>
(function () {
    const body = document.getElementById('excel-body');
    const headRow = document.getElementById('excel-head-row');
    const saveBtn = document.getElementById('excel-save-attach');
    if (!body || !headRow || !saveBtn) return;

    const maxRows = 80;
    const maxCols = 12;

    function colCount() {
        return headRow.querySelectorAll('.excel-head').length;
    }

    function mailForm() {
        return document.getElementById('comm-mail-form');
    }

    function mailListCheckbox(name) {
        const form = mailForm();
        if (!form) return document.querySelector('input[name="' + name + '"]');
        return form.querySelector('input[name="' + name + '"]');
    }

    function statusValue(tr) {
        const sel = tr.querySelector('.excel-status');
        if (!sel) return 'A';
        // Prefer explicit value; fall back to option label (guards against value=0/1 quirks).
        let raw = String(sel.value || '').trim().toUpperCase();
        if (raw !== 'A' && raw !== 'B') {
            const opt = sel.options[sel.selectedIndex];
            raw = String(opt ? (opt.textContent || opt.label || '') : '').trim().toUpperCase();
        }
        return raw === 'B' ? 'B' : 'A';
    }

    function rfcOrMsChecked() {
        const rfc = mailListCheckbox('log_rfc');
        const ms = mailListCheckbox('log_ms');
        return !!((rfc && rfc.checked) || (ms && ms.checked));
    }

    function applyStatusFilter() {
        const on = rfcOrMsChecked();
        const filter = on ? ((document.getElementById('excel-status-filter') || {}).value || '') : '';
        Array.prototype.forEach.call(body.rows, function (tr) {
            tr.classList.toggle('d-none', filter !== '' && statusValue(tr) !== filter);
        });
    }

    function syncStatusMode() {
        const on = rfcOrMsChecked();
        const wrap = document.getElementById('excel-status-filter-wrap');
        const head = document.getElementById('excel-status-head');
        if (wrap) wrap.classList.toggle('d-none', !on);
        if (head) head.classList.toggle('d-none', !on);
        Array.prototype.forEach.call(body.querySelectorAll('.excel-status-cell'), function (td) {
            td.classList.toggle('d-none', !on);
        });
        if (!on) {
            const filter = document.getElementById('excel-status-filter');
            if (filter) filter.value = '';
        }
        applyStatusFilter();
    }

    function addRow() {
        if (body.rows.length >= maxRows) return;
        const tr = document.createElement('tr');
        const statusTd = document.createElement('td');
        statusTd.className = 'excel-status-cell' + (rfcOrMsChecked() ? '' : ' d-none');
        const sel = document.createElement('select');
        sel.className = 'form-select form-select-sm excel-status';
        sel.setAttribute('data-excel-row-status', '1');
        // No name= — must not collide with form field name="status" (poslato/u_toku).
        ['A', 'B'].forEach(function (value) {
            const option = document.createElement('option');
            option.setAttribute('value', value);
            option.value = value;
            option.textContent = value;
            sel.appendChild(option);
        });
        const filter = (document.getElementById('excel-status-filter') || {}).value || '';
        sel.value = filter === 'B' ? 'B' : 'A';
        sel.addEventListener('change', applyStatusFilter);
        statusTd.appendChild(sel);
        tr.appendChild(statusTd);
        for (let i = 0; i < colCount(); i++) {
            const td = document.createElement('td');
            const input = document.createElement('input');
            input.type = 'text';
            input.className = 'form-control form-control-sm excel-cell';
            td.appendChild(input);
            tr.appendChild(td);
        }
        body.appendChild(tr);
        applyStatusFilter();
    }

    for (let n = 0; n < 8; n++) addRow();
    document.getElementById('excel-status-filter').addEventListener('change', applyStatusFilter);
    ['log_rfc', 'log_ms'].forEach(function (name) {
        const box = mailListCheckbox(name);
        if (box) box.addEventListener('change', syncStatusMode);
    });
    syncStatusMode();

    document.getElementById('excel-add-row').addEventListener('click', addRow);
    document.getElementById('excel-add-col').addEventListener('click', function () {
        if (colCount() >= maxCols) return;
        const th = document.createElement('th');
        const input = document.createElement('input');
        input.type = 'text';
        input.className = 'form-control form-control-sm excel-head';
        input.value = 'Kolona ' + (colCount() + 1);
        th.appendChild(input);
        headRow.appendChild(th);
        Array.prototype.forEach.call(body.rows, function (tr) {
            const td = document.createElement('td');
            const cell = document.createElement('input');
            cell.type = 'text';
            cell.className = 'form-control form-control-sm excel-cell';
            td.appendChild(cell);
            tr.appendChild(td);
        });
    });

    saveBtn.addEventListener('click', async function () {
        const status = document.getElementById('excel-save-status');
        const headers = Array.prototype.map.call(headRow.querySelectorAll('.excel-head'), function (el) { return el.value; });
        const withStatusOn = rfcOrMsChecked();
        const packed = [];
        const statuses = [];
        Array.prototype.forEach.call(body.rows, function (tr) {
            const cells = Array.prototype.map.call(tr.querySelectorAll('.excel-cell'), function (el) {
                return String(el.value || '');
            });
            if (cells.join('').trim() === '') return;
            const st = statusValue(tr);
            statuses.push(st);
            packed.push(withStatusOn ? { status: st, cells: cells } : { cells: cells });
        });
        if (packed.length === 0) {
            status.className = 'small mt-2 text-danger';
            status.textContent = 'Unesite bar jedan red u tabelu.';
            return;
        }
        status.className = 'small mt-2 text-muted';
        status.textContent = 'Čuvam tabelu…';
        saveBtn.disabled = true;
        try {
            const res = await fetch(@json(route('projects.communication.mail.excel', $project)), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    filename: document.getElementById('excel-filename').value,
                    headers: headers,
                    rows: packed,
                    statuses: withStatusOn ? statuses : [],
                    with_status: withStatusOn ? 1 : 0,
                    list: (function () {
                        const order = ['rfc', 'ms', 'mts', 'rfi', 'trm', 'obavestenja', 'dopisi', 'td', 'dopunske_ponude'];
                        for (let i = 0; i < order.length; i++) {
                            const box = mailListCheckbox('log_' + order[i]);
                            if (box && box.checked) return order[i];
                        }
                        return withStatusOn ? 'rfc' : '';
                    })(),
                    attachment_drive_path: (document.getElementById('attachmentDrivePath') || {}).value || ''
                })
            });
            const data = await res.json().catch(function () { return {}; });
            if (!res.ok || !data.url || !data.id) {
                status.className = 'small mt-2 text-danger';
                status.textContent = data.message || 'Tabela nije sačuvana.';
                return;
            }
            const name = data.name || 'tabela.xlsx';
            const url = data.url;
            const form = document.getElementById('comm-mail-form');
            if (form) {
                let hidden = form.querySelector('input[data-excel-drive="1"]');
                if (!hidden) {
                    hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = 'drive_doc_ids[]';
                    hidden.setAttribute('data-excel-drive', '1');
                    form.appendChild(hidden);
                }
                hidden.value = data.id;
            }
            const safeName = String(name).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            const safeUrl = String(url).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
            const block = '<p><strong>Prilog:</strong> <a href="' + safeUrl + '" target="_blank" rel="noopener">' + safeName + '</a></p>';
            const editor = window.communicationMailEditor;
            if (editor && typeof editor.getData === 'function' && typeof editor.setData === 'function') {
                const current = String(editor.getData() || '').replace(/<p>\s*<strong>\s*Prilog:\s*<\/strong>[\s\S]*?<\/p>/gi, '').trim();
                editor.setData((current ? current + '\n' : '') + block);
            } else {
                const ta = document.getElementById('communication_mail_body');
                if (ta) {
                    const current = String(ta.value || '').replace(/<p>\s*<strong>\s*Prilog:\s*<\/strong>[\s\S]*?<\/p>/gi, '').trim();
                    ta.value = (current ? current + '\n' : '') + block;
                }
            }
            const note = document.getElementById('excelAttachNote');
            note.classList.remove('d-none');
            note.innerHTML = 'Prilog u poruci: <a href="' + safeUrl + '" target="_blank" rel="noopener">' + safeName + '</a>';
            status.className = 'small mt-2 text-success';
            let statusNote = '';
            if (withStatusOn && statuses.length) {
                const nA = statuses.filter(function (s) { return s === 'A'; }).length;
                const nB = statuses.filter(function (s) { return s === 'B'; }).length;
                statusNote = ' Status: ' + nA + '×A, ' + nB + '×B.';
            }
            status.innerHTML = 'Sačuvano u bazu i na Drive.' + statusNote + ' Link: <a href="' + safeUrl + '" target="_blank" rel="noopener">' + safeName + '</a>';
            if (data.upit) {
                prependExcelUpit(data.upit);
            }
            const porukaTab = document.getElementById('comm-tab-poruka');
            if (porukaTab && window.bootstrap && window.bootstrap.Tab) {
                window.bootstrap.Tab.getOrCreateInstance(porukaTab).show();
            }
        } catch (e) {
            status.className = 'small mt-2 text-danger';
            status.textContent = 'Tabela nije sačuvana.';
        } finally {
            saveBtn.disabled = false;
        }
    });

    const filterUrlTpl = @json(url('/projects/'.$project->id.'/komunikacija/excel-upit/__ID__/filter'));
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    function escapeHtml(s) {
        return String(s ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function renderUpitRows(tbody, headers, withStatus, rows) {
        if (!tbody) return;
        tbody.innerHTML = rows.map(function (row) {
            let html = '<tr>';
            const st = String(row.status || '').toUpperCase();
            if (withStatus) html += '<td>' + escapeHtml((st === 'A' || st === 'B') ? st : '—') + '</td>';
            headers.forEach(function (_h, i) {
                html += '<td>' + escapeHtml((row.cells || [])[i] ?? '') + '</td>';
            });
            html += '</tr>';
            return html;
        }).join('');
        if (!rows.length) {
            const cols = headers.length + (withStatus ? 1 : 0);
            tbody.innerHTML = '<tr><td colspan="' + cols + '" class="text-muted text-center">Nema redova za kriterijum.</td></tr>';
        }
    }

    async function applyExcelUpitFilter(box) {
        const id = box.getAttribute('data-upit-id');
        const headers = JSON.parse(box.getAttribute('data-headers') || '[]');
        const withStatus = box.getAttribute('data-with-status') === '1';
        const column = box.querySelector('.js-excel-filter-column')?.value ?? '';
        const mode = box.querySelector('.js-excel-filter-mode')?.value || 'contains';
        const q = box.querySelector('.js-excel-filter-q')?.value || '';
        const status = box.querySelector('.js-excel-filter-status')?.value || '';
        const hint = box.querySelector('.js-excel-filter-hint');
        const tbody = box.querySelector('.js-excel-upit-rows');
        const url = new URL(filterUrlTpl.replace('__ID__', encodeURIComponent(id)), window.location.origin);
        if (column !== '') url.searchParams.set('column', column);
        if (q !== '') url.searchParams.set('q', q);
        if (mode) url.searchParams.set('mode', mode);
        if (status) url.searchParams.set('status', status);
        if (hint) hint.textContent = 'Filtriram…';
        try {
            const res = await fetch(url.toString(), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf }
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.ok) {
                if (hint) hint.textContent = data.message || 'Filter nije uspeo.';
                return;
            }
            renderUpitRows(tbody, data.headers || headers, !!(data.with_status ?? withStatus), data.rows || []);
            if (hint) {
                hint.textContent = 'Prikaz ' + (data.matched || 0) + ' od ' + (data.total || 0) + ' redova.';
            }
        } catch (e) {
            if (hint) hint.textContent = 'Filter nije uspeo.';
        }
    }

    function bindExcelUpitBox(box) {
        box.querySelector('.js-excel-filter-apply')?.addEventListener('click', function () {
            applyExcelUpitFilter(box);
        });
        box.querySelector('.js-excel-filter-reset')?.addEventListener('click', function () {
            const col = box.querySelector('.js-excel-filter-column');
            const mode = box.querySelector('.js-excel-filter-mode');
            const q = box.querySelector('.js-excel-filter-q');
            const st = box.querySelector('.js-excel-filter-status');
            if (col) col.value = '';
            if (mode) mode.value = 'contains';
            if (q) q.value = '';
            if (st) st.value = '';
            applyExcelUpitFilter(box);
        });
        box.querySelector('.js-excel-filter-q')?.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                applyExcelUpitFilter(box);
            }
        });
    }

    document.querySelectorAll('.js-excel-upit').forEach(bindExcelUpitBox);

    function prependExcelUpit(upit) {
        const list = document.getElementById('excel-upiti-list');
        if (!list || !upit || !upit.id) return;
        list.querySelector('.js-excel-upiti-empty')?.remove();
        const headers = upit.headers || [];
        const withStatus = !!upit.with_status;
        const rows = upit.rows || [];
        const wrap = document.createElement('div');
        wrap.className = 'border rounded mb-2 bg-white js-excel-upit';
        wrap.setAttribute('data-upit-id', String(upit.id));
        wrap.setAttribute('data-headers', JSON.stringify(headers));
        wrap.setAttribute('data-with-status', withStatus ? '1' : '0');
        let headHtml = '';
        if (withStatus) headHtml += '<th>Status</th>';
        headers.forEach(function (h) { headHtml += '<th>' + escapeHtml(h || '—') + '</th>'; });
        let colOpts = '<option value="">— sve kolone —</option>';
        headers.forEach(function (h, i) {
            colOpts += '<option value="' + i + '">' + escapeHtml(h || ('Kolona ' + (i + 1))) + '</option>';
        });
        let bodyHtml = '';
        rows.forEach(function (row) {
            bodyHtml += '<tr>';
            const st0 = String(row.status || '').toUpperCase();
            if (withStatus) bodyHtml += '<td>' + escapeHtml((st0 === 'A' || st0 === 'B') ? st0 : '—') + '</td>';
            headers.forEach(function (_h, i) {
                bodyHtml += '<td>' + escapeHtml((row.cells || [])[i] ?? '') + '</td>';
            });
            bodyHtml += '</tr>';
        });
        wrap.innerHTML = `
            <button type="button" class="btn btn-link text-decoration-none text-start w-100 px-3 py-2 js-excel-upit-toggle"
                    data-bs-toggle="collapse" data-bs-target="#excel-upit-${upit.id}" aria-expanded="true">
                <div class="d-flex justify-content-between gap-2 align-items-center">
                    <div>
                        <strong>${escapeHtml(upit.title || 'Upit')}</strong>
                        <span class="small text-muted ms-1">
                            ${escapeHtml(String(upit.list_key || '').toUpperCase())}
                            · ${rows.length} redova
                            · ${escapeHtml(upit.created_at || '')}
                            ${upit.user_name ? ' · ' + escapeHtml(upit.user_name) : ''}
                        </span>
                    </div>
                    <i class="bi bi-chevron-down"></i>
                </div>
            </button>
            <div class="collapse show border-top" id="excel-upit-${upit.id}">
                <div class="p-2">
                    <div class="row g-2 align-items-end mb-2">
                        <div class="col-12 col-md-3">
                            <label class="form-label small mb-1">Kolona</label>
                            <select class="form-select form-select-sm js-excel-filter-column">${colOpts}</select>
                        </div>
                        <div class="col-12 col-md-2">
                            <label class="form-label small mb-1">Način</label>
                            <select class="form-select form-select-sm js-excel-filter-mode">
                                <option value="contains">Sadrži</option>
                                <option value="equals">Jednako</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-3">
                            <label class="form-label small mb-1">Kriterijum</label>
                            <input type="search" class="form-control form-control-sm js-excel-filter-q" placeholder="tekst…" maxlength="200">
                        </div>
                        ${withStatus ? `<div class="col-12 col-md-2">
                            <label class="form-label small mb-1">Status</label>
                            <select class="form-select form-select-sm js-excel-filter-status">
                                <option value="">A+B</option>
                                <option value="A">A</option>
                                <option value="B">B</option>
                            </select>
                        </div>` : ''}
                        <div class="col-12 col-md-2 d-flex gap-1">
                            <button type="button" class="btn btn-primary btn-sm flex-grow-1 js-excel-filter-apply">Filtriraj</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm js-excel-filter-reset" title="Poništi">✕</button>
                        </div>
                    </div>
                    <div class="small text-muted mb-1 js-excel-filter-hint">Prikaz svih ${rows.length} redova.</div>
                    <div class="table-responsive" style="max-height:280px; overflow:auto;">
                        <table class="table table-sm table-bordered mb-0">
                            <thead class="table-light"><tr>${headHtml}</tr></thead>
                            <tbody class="js-excel-upit-rows">${bodyHtml}</tbody>
                        </table>
                    </div>
                    ${upit.drive_url ? `<div class="small mt-2">Drive: <a href="${escapeHtml(upit.drive_url)}" target="_blank" rel="noopener">otvori fajl</a></div>` : ''}
                </div>
            </div>`;
        list.insertBefore(wrap, list.firstChild);
        bindExcelUpitBox(wrap);
    }
})();
</script>
@endpush

@push('scripts')
<script>
    (function () {
        const cb = document.getElementById('log_ms');
        const wrap = document.getElementById('msGroupWrap');
        const sel = document.getElementById('ms_group');
        if (!cb || !wrap || !sel) return;

        function sync() {
            const on = !!cb.checked;
            wrap.classList.toggle('d-none', !on);
            if (!on) sel.value = '';
        }

        cb.addEventListener('change', sync);
        sync();
    })();
</script>
@endpush

<!-- Drive pick modal -->
<div class="modal fade" id="drivePickModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Dodaj dokument sa Drive</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 align-items-end">
                    <div class="col-12 col-md-6 col-xl">
                        <label class="form-label small mb-1">Folder (prvi nivo)</label>
                        <select class="form-select form-select-sm" id="driveBase">
                            <option value="">Učitavam...</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-6 col-xl">
                        <label class="form-label small mb-1">Podfolder (drugi nivo)</label>
                        <select class="form-select form-select-sm" id="driveSub" disabled>
                            <option value="">Prvo izaberi folder</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-6 col-xl">
                        <label class="form-label small mb-1">Podfolder (treći nivo)</label>
                        <select class="form-select form-select-sm" id="driveSubSub" disabled>
                            <option value="">Prvo izaberi podfolder</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-6 col-xl">
                        <label class="form-label small mb-1">Podfolder (četvrti nivo)</label>
                        <select class="form-select form-select-sm" id="driveSubSubSub" disabled>
                            <option value="">Prvo izaberi 3. nivo</option>
                        </select>
                    </div>
                    <div class="col-12 col-xl-auto">
                        <button class="btn btn-outline-primary btn-sm w-100" type="button" id="btnDriveLoad">Osveži</button>
                    </div>
                </div>

                <hr>
                <div class="small text-muted mb-2" id="driveCurrentPath">Dokumenta iz selektovanog foldera</div>
                <div id="driveFiles" class="border rounded p-2" style="max-height: 300px; overflow:auto;">
                    <div class="text-muted small">Izaberi folder / podfolder da vidiš fajlove.</div>
                </div>
                <div id="drivePendingPreview" class="small mt-2 text-muted">Nijedan fajl nije označen.</div>
                <div class="small text-muted mt-1">Označite fajlove, zatim potvrdite dugmetom „Dodaj u poruku” da se linkovi ubace u tekst maila (pre potpisa).</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Zatvori</button>
                <button type="button" class="btn btn-primary btn-sm" id="btnDriveAddToMessage" disabled>Dodaj u poruku</button>
            </div>
        </div>
    </div>
</div>

<!-- Izbor foldera gde se čuvaju lokalni prilozi -->
<div class="modal fade" id="driveSaveFolderModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Folder za čuvanje priloga</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">
                    Izaberite folder na Drive dokumentaciji projekta. Lokalni prilozi sa forme biće uploadovani u taj folder.
                </p>
                <div class="row g-2 align-items-end">
                    <div class="col-12 col-md-6 col-xl">
                        <label class="form-label small mb-1">Folder (prvi nivo)</label>
                        <select class="form-select form-select-sm" id="saveDriveBase">
                            <option value="">Učitavam...</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-6 col-xl">
                        <label class="form-label small mb-1">Podfolder (drugi nivo)</label>
                        <select class="form-select form-select-sm" id="saveDriveSub" disabled>
                            <option value="">Prvo izaberi folder</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-6 col-xl">
                        <label class="form-label small mb-1">Podfolder (treći nivo)</label>
                        <select class="form-select form-select-sm" id="saveDriveSubSub" disabled>
                            <option value="">Prvo izaberi podfolder</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-6 col-xl">
                        <label class="form-label small mb-1">Podfolder (četvrti nivo)</label>
                        <select class="form-select form-select-sm" id="saveDriveSubSubSub" disabled>
                            <option value="">Prvo izaberi 3. nivo</option>
                        </select>
                    </div>
                    <div class="col-12 col-xl-auto">
                        <button class="btn btn-outline-primary btn-sm w-100" type="button" id="btnSaveDriveRefresh">Osveži</button>
                    </div>
                </div>
                <hr>
                <div class="small mb-1"><strong>Izabrana putanja:</strong></div>
                <div class="border rounded p-2 bg-light small" id="saveDriveCurrentPath">—</div>
                <div class="small text-muted mt-2" id="saveDriveDirsHint">Podfolderi u ovom nivou učitavaju se u padajuće liste iznad.</div>
                <div class="border rounded p-2 mt-3 bg-white">
                    <div class="small fw-semibold mb-2">Kreiraj novi folder</div>
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-md-8">
                            <label class="form-label small mb-1" for="saveDriveNewFolderName">Naziv (u izabranoj putanji)</label>
                            <input type="text" class="form-control form-control-sm" id="saveDriveNewFolderName"
                                   placeholder="npr. 2026-08 Prilozi" maxlength="180">
                        </div>
                        <div class="col-12 col-md-4">
                            <button type="button" class="btn btn-outline-success btn-sm w-100" id="btnSaveDriveCreateFolder">
                                Kreiraj folder
                            </button>
                        </div>
                    </div>
                    <div class="small text-muted mt-1" id="saveDriveCreateHint">
                        Folder se pravi unutar trenutno izabrane putanje (gore). Nasleđuje pristup roditelja — nije potreban upis u config.
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Otkaži</button>
                <button type="button" class="btn btn-primary btn-sm" id="btnConfirmSaveFolder" disabled>Koristi ovaj folder</button>
            </div>
        </div>
    </div>
</div>

<!-- Komentar (matrica / direktor) -->
<div class="modal fade" id="commCommentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="commCommentModalTitle">Dodaj komentar</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="commCommentList" value="">
                <input type="hidden" id="commCommentMsgId" value="">
                <input type="hidden" id="commCommentId" value="">
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="commCommentBody">Komentar</label>
                    <textarea class="form-control" id="commCommentBody" rows="4" maxlength="5000" required></textarea>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold" for="commCommentSignature">Potpis</label>
                    <input type="text" class="form-control" id="commCommentSignature"
                           value="{{ auth()->user()->name ?? '' }}" maxlength="255" required>
                    <div class="small text-muted mt-1">Potpis se prikazuje uz komentar.</div>
                </div>
                <div class="small text-danger d-none" id="commCommentError"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Otkaži</button>
                <button type="button" class="btn btn-primary btn-sm" id="commCommentSaveBtn">Sačuvaj</button>
            </div>
        </div>
    </div>
</div>

<!-- Typed attachment modal (Odgovor / Izvestaj) -->
<div class="modal fade" id="typedAttachModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('projects.communication.mail.attachment', $project) }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="list" id="typedAttachList">
                <input type="hidden" name="id" id="typedAttachMsgId">
                <input type="hidden" name="attachment_drive_path" id="typedAttachDrivePath" value="">

                <div class="modal-header">
                    <h5 class="modal-title">Dodaj prilog (odgovor / izveštaj)</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Tip dokumenta</label>
                        <select class="form-select" name="doc_type" required>
                            <option value="odgovor">Odgovor</option>
                            <option value="izvestaj">Izveštaj</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Folder na Drive-u</label>
                        <div class="input-group input-group-sm">
                            <input type="text" class="form-control" id="typedAttachDrivePathDisplay" readonly
                                   placeholder="Podrazumevano: po listi + tip dokumenta">
                            <button type="button" class="btn btn-outline-dark" id="btnTypedPickFolder">Izaberi folder</button>
                        </div>
                        <div class="small text-muted mt-1">Ako ne izaberete, koristi se postojeća putanja liste (ODGOVOR / IZVESTAJ).</div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Fajl</label>
                        <input type="file" class="form-control" name="file" required>
                        <div class="small text-muted mt-1">Fajl se čuva na Drive i link se dodaje u priloge.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Otkaži</button>
                    <button type="submit" class="btn btn-primary btn-sm">Sačuvaj</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script src="https://cdn.ckeditor.com/ckeditor5/39.0.1/classic/ckeditor.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function(){
    const commMailForm = document.querySelector('form[action="{{ route('projects.communication.mail.send', $project) }}"]');
    const commBodyEl = document.getElementById('communication_mail_body');

    if (commBodyEl && typeof ClassicEditor !== 'undefined') {
        ClassicEditor
            .create(commBodyEl, {
                toolbar: [
                    'bold', 'italic', 'underline', 'strikethrough', '|',
                    'link', 'bulletedList', 'numberedList', '|',
                    'undo', 'redo'
                ],
                removePlugins: ['Table', 'TableToolbar'],
            })
            .then(function (editor) {
                window.communicationMailEditor = editor;
                try {
                    const root = editor.editing.view.document.getRoot();
                    editor.editing.view.change(function (writer) {
                        writer.setStyle('font-family', '"Segoe UI", Tahoma, Arial, "Helvetica Neue", Helvetica, sans-serif', root);
                        writer.setStyle('font-size', '14px', root);
                        writer.setStyle('line-height', '1.5', root);
                        writer.setStyle('color', '#212529', root);
                    });
                } catch (e) { /* fallback na CSS */ }
            })
            .catch(function (error) {
                console.error('CKEditor init failed:', error);
            });
    }

    function syncRecipientFieldsForSubmit() {
        if (!commMailForm) return { to: 0, cc: 0 };
        commMailForm.querySelectorAll('input[data-recipient-sync]').forEach(function (el) {
            el.remove();
        });
        let toCount = 0;
        let ccCount = 0;
        document.querySelectorAll('.js-to:checked').forEach(function (inp) {
            const h = document.createElement('input');
            h.type = 'hidden';
            h.name = 'to_recipients[]';
            h.value = inp.value;
            h.dataset.recipientSync = 'to';
            commMailForm.appendChild(h);
            toCount++;
        });
        document.querySelectorAll('.js-cc:checked').forEach(function (inp) {
            const h = document.createElement('input');
            h.type = 'hidden';
            h.name = 'cc_recipients[]';
            h.value = inp.value;
            h.dataset.recipientSync = 'cc';
            commMailForm.appendChild(h);
            ccCount++;
        });
        // Checkbox disabled se ne šalje — šaljemo samo hidden polja.
        document.querySelectorAll('.js-to, .js-cc').forEach(function (inp) {
            inp.removeAttribute('name');
        });
        return { to: toCount, cc: ccCount };
    }

    commMailForm?.addEventListener('submit', function (e) {
        // CKEditor skriva textarea — sync pre validacije / slanja (bez HTML5 required na body).
        if (window.communicationMailEditor) {
            const html = (window.communicationMailEditor.getData() || '').trim();
            if (!html) {
                e.preventDefault();
                alert('Unesite tekst poruke.');
                return;
            }
            if (typeof window.communicationMailEditor.updateSourceElement === 'function') {
                window.communicationMailEditor.updateSourceElement();
            } else if (commBodyEl) {
                commBodyEl.value = html;
            }
        } else if (commBodyEl && !(commBodyEl.value || '').trim()) {
            e.preventDefault();
            alert('Unesite tekst poruke.');
            return;
        }

        if (!document.querySelector('.js-to:checked')) {
            const ccOnly = document.querySelector('.js-cc:checked');
            if (ccOnly) {
                const toMatch = document.querySelector('.js-to[value="' + ccOnly.value + '"]');
                if (toMatch) {
                    ccOnly.checked = false;
                    toMatch.checked = true;
                }
            }
        }

        const recipientCounts = syncRecipientFieldsForSubmit();

        if (recipientCounts.to === 0) {
            e.preventDefault();
            alert('Izaberite bar jednog primaoca (To) iz matrice komunikacije. CC sam po sebi nije dovoljan.');
        }
    });

    const selectedToEl = document.getElementById('js-selected-to');
    const selectedCcEl = document.getElementById('js-selected-cc');

    function tagHtml(name, email) {
        const nm = (name || '').trim();
        const em = (email || '').trim();
        if (nm && em) return `${nm} | ${em}`;
        return nm || em || '—';
    }

    function findWrapByPersonId(id) {
        const inp = document.querySelector('.js-to[value="' + id + '"], .js-cc[value="' + id + '"]');
        return inp ? inp.closest('.js-matrix-recipient') : null;
    }

    function renderSelectedTags() {
        if (!selectedToEl || !selectedCcEl) return;

        selectedToEl.innerHTML = '';
        selectedCcEl.innerHTML = '';

        document.querySelectorAll('.js-to:checked').forEach(inp => {
            const id = inp.value;
            const wrap = findWrapByPersonId(id);
            const name = wrap ? (wrap.getAttribute('data-person-name') || '') : '';
            const email = wrap ? (wrap.getAttribute('data-person-email') || '') : '';

            const tag = document.createElement('span');
            tag.className = 'btn bg-warning btn-outline-dark d-flex align-items-center gap-1';
            tag.style.padding = '0.35em 0.6em';
            tag.style.fontSize = '0.85em';
            tag.innerHTML = `<span>${tagHtml(name, email)}</span><button type="button" class="btn-close btn-close-white btn-sm ms-1" style="font-size:0.6em;"></button>`;
            tag.querySelector('button').addEventListener('click', () => {
                inp.checked = false;
                inp.dispatchEvent(new Event('change', { bubbles: true }));
            });
            selectedToEl.appendChild(tag);
        });

        document.querySelectorAll('.js-cc:checked').forEach(inp => {
            const id = inp.value;
            const wrap = findWrapByPersonId(id);
            const name = wrap ? (wrap.getAttribute('data-person-name') || '') : '';
            const email = wrap ? (wrap.getAttribute('data-person-email') || '') : '';

            const tag = document.createElement('span');
            tag.className = 'btn bg-warning btn-outline-dark d-flex align-items-center gap-1';
            tag.style.padding = '0.35em 0.6em';
            tag.style.fontSize = '0.85em';
            tag.innerHTML = `<span>${tagHtml(name, email)}</span><button type="button" class="btn-close btn-close-white btn-sm ms-1" style="font-size:0.6em;"></button>`;
            tag.querySelector('button').addEventListener('click', () => {
                inp.checked = false;
                inp.dispatchEvent(new Event('change', { bubbles: true }));
            });
            selectedCcEl.appendChild(tag);
        });
    }

    // Prevent selecting same person as To and CC
    document.querySelectorAll('.js-to').forEach(el => {
        el.addEventListener('change', function(){
            if (this.checked) {
                const id = this.value;
                const cc = document.querySelector('.js-cc[value="' + id + '"]');
                if (cc) cc.checked = false;
            }
            renderSelectedTags();
        });
    });
    document.querySelectorAll('.js-cc').forEach(el => {
        el.addEventListener('change', function(){
            if (this.checked) {
                const id = this.value;
                const to = document.querySelector('.js-to[value="' + id + '"]');
                if (to) to.checked = false;
            }
            renderSelectedTags();
        });
    });

    const matrixFilter = document.getElementById('js-matrix-recipient-filter');
    const matrixEmpty = document.getElementById('js-matrix-recipient-empty');
    const matrixSearchBoxClasses = ['btn', 'btn-warning', 'btn-outline-dark', 'w-100', 'text-start', 'shadow-sm', 'is-matrix-search-ui'];

    function setMatrixRowToCcEnabled(wrap, enabled) {
        const to = wrap.querySelector('.js-to');
        const cc = wrap.querySelector('.js-cc');
        [to, cc].forEach(inp => {
            if (!inp) return;
            if (inp.checked) {
                inp.disabled = false;
                return;
            }
            inp.disabled = !enabled;
        });
    }

    function syncMatrixSelectedLook(wrap) {
        const box = wrap?.querySelector('.js-matrix-recipient-box');
        if (!box) return;
        const selected = !!(wrap.querySelector('.js-to:checked, .js-cc:checked'));
        box.classList.toggle('is-matrix-selected', selected);
    }

    function applyMatrixRecipientFilter() {
        if (!matrixFilter) return;
        const q = (matrixFilter.value || '').trim().toLowerCase();
        let visible = 0;

        document.querySelectorAll('.js-matrix-recipient').forEach(function (wrap) {
            const hay = (wrap.getAttribute('data-search') || '').toLowerCase();
            const match = !q || hay.indexOf(q) !== -1;
            const box = wrap.querySelector('.js-matrix-recipient-box');
            const includeRow = wrap.querySelector('.js-matrix-include-row');
            const includeCb = wrap.querySelector('.js-matrix-include');

            wrap.classList.toggle('d-none', !match);
            if (match) visible++;

            if (!q) {
                if (includeRow) includeRow.classList.add('d-none');
                if (includeCb) includeCb.checked = true;
                if (box) {
                    matrixSearchBoxClasses.forEach(c => box.classList.remove(c));
                }
                setMatrixRowToCcEnabled(wrap, true);
            } else {
                if (match) {
                    if (includeRow) includeRow.classList.remove('d-none');
                    if (box) {
                        matrixSearchBoxClasses.forEach(c => box.classList.add(c));
                    }
                    const allowSend = !!(includeCb && includeCb.checked);
                    setMatrixRowToCcEnabled(wrap, allowSend);
                    if (!allowSend) {
                        const to = wrap.querySelector('.js-to');
                        const cc = wrap.querySelector('.js-cc');
                        if (to) to.checked = false;
                        if (cc) cc.checked = false;
                    }
                } else {
                    if (includeRow) includeRow.classList.add('d-none');
                    if (box) {
                        matrixSearchBoxClasses.forEach(c => box.classList.remove(c));
                    }
                    setMatrixRowToCcEnabled(wrap, false);
                }
            }
            syncMatrixSelectedLook(wrap);
        });

        if (matrixEmpty) {
            matrixEmpty.classList.toggle('d-none', visible > 0 || !q);
        }
    }

    if (matrixFilter) {
        matrixFilter.addEventListener('input', applyMatrixRecipientFilter);
    }

    document.querySelectorAll('.js-matrix-include').forEach(function (cb) {
        cb.addEventListener('change', function () {
            if (this.checked) {
                const wrap = this.closest('.js-matrix-recipient');
                const to = wrap?.querySelector('.js-to');
                const cc = wrap?.querySelector('.js-cc');
                if (to && !(to.checked || (cc && cc.checked))) {
                    to.checked = true;
                    to.disabled = false;
                    to.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }
            applyMatrixRecipientFilter();
            renderSelectedTags();
        });
    });

    // Klik na žutu karticu (pretraga matrice) = selekcija To
    document.querySelectorAll('.js-matrix-recipient-box').forEach(function (box) {
        box.addEventListener('click', function (e) {
            if (!box.classList.contains('is-matrix-search-ui')) return;
            if (e.target.closest('input, label, button, a')) return;

            const wrap = box.closest('.js-matrix-recipient');
            if (!wrap) return;
            const includeCb = wrap.querySelector('.js-matrix-include');
            const to = wrap.querySelector('.js-to');
            const cc = wrap.querySelector('.js-cc');
            if (!to) return;

            if (includeCb && !includeCb.checked) {
                includeCb.checked = true;
            }
            to.disabled = false;
            if (cc) cc.disabled = false;

            // Toggle: ako je već To, skini; inače stavi To (i skini CC)
            if (to.checked) {
                to.checked = false;
            } else {
                if (cc) cc.checked = false;
                to.checked = true;
            }
            to.dispatchEvent(new Event('change', { bubbles: true }));
            if (cc) cc.dispatchEvent(new Event('change', { bubbles: true }));
            syncMatrixSelectedLook(wrap);
        });
    });

    document.querySelectorAll('.js-to, .js-cc').forEach(function (inp) {
        inp.addEventListener('change', function () {
            const wrap = this.closest('.js-matrix-recipient');
            if (wrap) syncMatrixSelectedLook(wrap);
        });
    });

    renderSelectedTags();
    document.querySelectorAll('.js-matrix-recipient').forEach(syncMatrixSelectedLook);

    const btnLoad = document.getElementById('btnDriveLoad');
    const btnOpenDrivePick = document.getElementById('btnOpenDrivePick');
    const driveFiles = document.getElementById('driveFiles');
    const baseEl = document.getElementById('driveBase');
    const subEl = document.getElementById('driveSub');
    const subSubEl = document.getElementById('driveSubSub');
    const subSubSubEl = document.getElementById('driveSubSubSub');
    const driveCurrentPath = document.getElementById('driveCurrentPath');
    const driveSourceHint = document.getElementById('driveSourceHint');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    let loadedBaseFolders = [];

    // Debug marker: if you still see "Učitavam..." then script didn't run.
    if (baseEl) {
        baseEl.innerHTML = '<option value="">JS init…</option>';
    }

    function updateDriveContextUi() {
        // Ignoring list checkboxes: always show Drive root folders.
        if (driveSourceHint) {
            driveSourceHint.textContent = 'Označite fajlove pa kliknite „Dodaj u poruku” — linkovi idu u tekst pre potpisa.';
        }
    }

    // hidden wrapper inside the form
    const form = document.querySelector('form[action="{{ route('projects.communication.mail.send', $project) }}"]');
    const hiddenWrapId = 'driveHiddenWrapper';
    let hiddenWrap = document.getElementById(hiddenWrapId);
    if (!hiddenWrap && form) {
        hiddenWrap = document.createElement('div');
        hiddenWrap.id = hiddenWrapId;
        form.appendChild(hiddenWrap);
    }

    /** @type {Map<string, {id:string, name:string, url:string}>} */
    const selectedDriveDocs = new Map();
    const drivePendingPreview = document.getElementById('drivePendingPreview');
    const driveSelectedPreview = document.getElementById('driveSelectedPreview');
    const btnDriveAddToMessage = document.getElementById('btnDriveAddToMessage');
    const DRIVE_DOCS_HEADING = 'Dokumentacija (Drive):';

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function syncHiddenDriveIds() {
        if (!hiddenWrap) return;
        hiddenWrap.innerHTML = '';
        selectedDriveDocs.forEach(doc => {
            const inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = 'drive_doc_ids[]';
            inp.value = doc.id;
            hiddenWrap.appendChild(inp);
        });
    }

    function updateDriveSelectionUi() {
        const count = selectedDriveDocs.size;
        if (btnDriveAddToMessage) {
            btnDriveAddToMessage.disabled = count === 0;
            btnDriveAddToMessage.textContent = count > 0
                ? `Dodaj u poruku (${count})`
                : 'Dodaj u poruku';
        }
        if (drivePendingPreview) {
            if (count === 0) {
                drivePendingPreview.textContent = 'Nijedan fajl nije označen.';
                drivePendingPreview.className = 'small mt-2 text-muted';
            } else {
                const names = Array.from(selectedDriveDocs.values()).map(d => escapeHtml(d.name));
                drivePendingPreview.innerHTML = `<strong>Označeno (${count}):</strong> ${names.join(', ')}`;
                drivePendingPreview.className = 'small mt-2';
            }
        }
        if (driveSelectedPreview) {
            if (count === 0) {
                driveSelectedPreview.classList.add('d-none');
                driveSelectedPreview.innerHTML = '';
            } else {
                const items = Array.from(selectedDriveDocs.values()).map(d => {
                    const href = d.url ? `href="${escapeHtml(d.url)}" target="_blank" rel="noopener"` : '';
                    return `<li><a ${href}>${escapeHtml(d.name)}</a></li>`;
                }).join('');
                driveSelectedPreview.classList.remove('d-none');
                driveSelectedPreview.innerHTML = `<div class="text-muted mb-1">Drive linkovi u poruci:</div><ul class="mb-0 ps-3">${items}</ul>`;
            }
        }
        syncHiddenDriveIds();
    }

    function buildDriveDocsHtml() {
        const docs = Array.from(selectedDriveDocs.values());
        if (!docs.length) return '';
        const items = docs.map(d => {
            const name = escapeHtml(d.name || 'Dokument');
            const url = escapeHtml(d.url || '');
            if (!url) return `<li>${name}</li>`;
            return `<li><a href="${url}" target="_blank" rel="noopener">${name}</a></li>`;
        }).join('');
        return `<p><strong>${DRIVE_DOCS_HEADING}</strong></p><ul>${items}</ul>`;
    }

    function stripExistingDriveDocsBlock(html) {
        // Ukloni prethodni blok dokumentacije (heading + ul) da se ne duplira.
        return String(html || '').replace(
            /<p>\s*<strong>\s*Dokumentacija\s*\(Drive\):\s*<\/strong>\s*<\/p>\s*<ul>[\s\S]*?<\/ul>/gi,
            ''
        ).trim();
    }

    function insertDriveLinksIntoEditor() {
        const htmlBlock = buildDriveDocsHtml();
        if (!htmlBlock) return false;

        const editor = window.communicationMailEditor;
        if (editor && typeof editor.getData === 'function' && typeof editor.setData === 'function') {
            const current = stripExistingDriveDocsBlock(editor.getData() || '');
            editor.setData((current ? current + '\n' : '') + htmlBlock);
            return true;
        }

        if (commBodyEl) {
            const current = stripExistingDriveDocsBlock(commBodyEl.value || '');
            commBodyEl.value = (current ? current + '\n' : '') + htmlBlock;
            return true;
        }

        return false;
    }

    function onDriveCheckboxChange(cb) {
        const id = (cb.dataset.driveId || '').trim();
        if (!id) return;
        if (cb.checked) {
            selectedDriveDocs.set(id, {
                id,
                name: cb.dataset.driveName || ('Dokument ' + id),
                url: cb.dataset.driveUrl || ('https://drive.google.com/file/d/' + id + '/view'),
            });
        } else {
            selectedDriveDocs.delete(id);
        }
        updateDriveSelectionUi();
    }

    function buildDrivePath(base, sub = '', subSub = '', subSubSub = '') {
        return [base, sub, subSub, subSubSub]
            .map(part => (part || '').trim().replace(/^\/+|\/+$/g, ''))
            .filter(Boolean)
            .join('/');
    }

    function resetDriveSubSubSelect(message = 'Prvo izaberi podfolder') {
        if (!subSubEl) return;
        subSubEl.innerHTML = `<option value="">${message}</option>`;
        subSubEl.disabled = true;
        subSubEl.value = '';
        resetDriveFourthSelect();
    }

    function resetDriveFourthSelect(message = 'Prvo izaberi 3. nivo') {
        if (!subSubSubEl) return;
        subSubSubEl.innerHTML = `<option value="">${message}</option>`;
        subSubSubEl.disabled = true;
        subSubSubEl.value = '';
    }

    async function loadDrivePath(base, sub = '', subSub = '', subSubSub = '') {
        const path = buildDrivePath(base, sub, subSub, subSubSub);

        const url = `{{ url('/projects/' . $project->id . '/komunikacija/drive-list') }}?path=${encodeURIComponent(path)}`;
        const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf }});
        const data = await res.json();
        if (!res.ok) {
            throw new Error(data?.message || 'Greška pri učitavanju sa Drive-a.');
        }
        return {
            dirs: data.dirs || [],
            files: data.files || [],
            path,
        };
    }

    async function loadBaseFoldersFromProjectRoot() {
        if (!baseEl) return;
        try {
            const data = await loadDrivePath('', '');
            const dirs = (data.dirs || []).map(d => (d.name || '').trim()).filter(Boolean);
            loadedBaseFolders = dirs;

            if (loadedBaseFolders.length === 0) return;

            baseEl.innerHTML = loadedBaseFolders.map(name => {
                const safe = name.replace(/</g,'&lt;').replace(/>/g,'&gt;');
                return `<option value="${safe}">${safe}</option>`;
            }).join('');
        } catch (e) {
            const msg = (e && e.message) ? e.message : 'Greška pri učitavanju foldera sa Drive-a.';
            baseEl.innerHTML = `<option value="">${msg}</option>`;
            driveFiles.innerHTML = `<div class="text-danger small">${msg}</div>`;
        }
    }

    async function loadSecondLevel() {
        const base = (baseEl?.value || '').trim();
        if (!base) return;
        resetDriveSubSubSelect();
        if (subEl) {
            subEl.innerHTML = '<option value="">Učitavam...</option>';
            subEl.disabled = true;
        }
        driveFiles.innerHTML = '<div class="text-muted small">Učitavam fajlove...</div>';
        try {
            const data = await loadDrivePath(base, '');
            const files = data.files || [];
            const folderNames = (data.dirs || []).map(d => (d.name || '').trim()).filter(Boolean);
            if (subEl) {
                subEl.innerHTML = [
                    `<option value="">(Root) ${base}</option>`,
                    ...folderNames.map(n => {
                        const safe = n.replace(/</g,'&lt;').replace(/>/g,'&gt;');
                        return `<option value="${safe}">${safe}</option>`;
                    })
                ].join('');
                subEl.disabled = false;
                subEl.value = '';
            }

            renderDriveFiles(base, '', '', '', files);
        } catch (e) {
            if (subEl) {
                subEl.innerHTML = `<option value="">${(e && e.message) ? e.message : 'Greška pri učitavanju'}</option>`;
                subEl.disabled = true;
            }
            resetDriveSubSubSelect('Greška pri učitavanju');
            driveFiles.innerHTML = `<div class="text-danger small">${(e && e.message) ? e.message : 'Greška pri učitavanju.'}</div>`;
        }
    }

    async function loadThirdLevel() {
        const base = (baseEl?.value || '').trim();
        if (!base) return;
        const sub = (subEl?.value || '').trim();
        resetDriveSubSubSelect('Učitavam...');
        driveFiles.innerHTML = '<div class="text-muted small">Učitavam fajlove...</div>';
        try {
            const data = await loadDrivePath(base, sub, '');
            const files = data.files || [];
            const folderNames = (data.dirs || []).map(d => (d.name || '').trim()).filter(Boolean);
            const subLabel = sub || base;

            if (subSubEl) {
                subSubEl.innerHTML = [
                    `<option value="">(Root) ${subLabel}</option>`,
                    ...folderNames.map(n => {
                        const safe = n.replace(/</g,'&lt;').replace(/>/g,'&gt;');
                        return `<option value="${safe}">${safe}</option>`;
                    })
                ].join('');
                subSubEl.disabled = false;
                subSubEl.value = '';
            }

            renderDriveFiles(base, sub, '', '', files);
        } catch (e) {
            resetDriveSubSubSelect((e && e.message) ? e.message : 'Greška pri učitavanju');
            driveFiles.innerHTML = `<div class="text-danger small">${(e && e.message) ? e.message : 'Greška pri učitavanju fajlova.'}</div>`;
        }
    }

    async function loadFourthLevel() {
        const base = (baseEl?.value || '').trim();
        if (!base) return;
        const sub = (subEl?.value || '').trim();
        const subSub = (subSubEl?.value || '').trim();
        resetDriveFourthSelect('Učitavam...');
        driveFiles.innerHTML = '<div class="text-muted small">Učitavam fajlove...</div>';
        try {
            const data = await loadDrivePath(base, sub, subSub, '');
            const files = data.files || [];
            const folderNames = (data.dirs || []).map(d => (d.name || '').trim()).filter(Boolean);
            const label = subSub || sub || base;

            if (subSubSubEl) {
                subSubSubEl.innerHTML = [
                    `<option value="">(Root) ${label}</option>`,
                    ...folderNames.map(n => {
                        const safe = n.replace(/</g,'&lt;').replace(/>/g,'&gt;');
                        return `<option value="${safe}">${safe}</option>`;
                    })
                ].join('');
                subSubSubEl.disabled = false;
                subSubSubEl.value = '';
            }

            renderDriveFiles(base, sub, subSub, '', files);
        } catch (e) {
            resetDriveFourthSelect((e && e.message) ? e.message : 'Greška pri učitavanju');
            driveFiles.innerHTML = `<div class="text-danger small">${(e && e.message) ? e.message : 'Greška pri učitavanju fajlova.'}</div>`;
        }
    }

    function renderDriveFiles(base, sub, subSub, subSubSub, files) {
        const currentPath = buildDrivePath(base, sub, subSub, subSubSub);
        if (driveCurrentPath) {
            driveCurrentPath.textContent = `Dokumenta: ${currentPath}`;
        }

        const fileHtml = (files || []).map(f => {
            if (!(f && f.id)) return '';
            const safeName = (f.name || '').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g, '&quot;');
            const safeUrl = (f.url || ('https://drive.google.com/file/d/' + f.id + '/view')).replace(/"/g, '&quot;');
            const checked = selectedDriveDocs.has(String(f.id)) ? ' checked' : '';
            return `
                <label class="d-flex gap-2 align-items-start mb-1 small">
                    <input type="checkbox" data-drive-id="${f.id}" data-drive-name="${safeName}" data-drive-url="${safeUrl}"${checked}>
                    <span>📄 ${safeName}</span>
                </label>
            `;
        }).filter(Boolean).join('');

        if (!fileHtml) {
            driveFiles.innerHTML = '<div class="text-muted small">Nema fajlova u selektovanom folderu.</div>';
            return;
        }

        driveFiles.innerHTML = fileHtml;

        driveFiles.querySelectorAll('input[type="checkbox"][data-drive-id]').forEach(cb => {
            cb.addEventListener('change', function () {
                onDriveCheckboxChange(this);
            });
        });
        updateDriveSelectionUi();
    }

    btnLoad?.addEventListener('click', async function () {
        const base = (baseEl?.value || '').trim();
        if (!base) {
            await loadBaseFoldersFromProjectRoot();
            return;
        }
        if (subSubSubEl?.value) {
            await loadFourthLevel();
            subSubSubEl.dispatchEvent(new Event('change'));
            return;
        }
        if (subSubEl?.value || subEl?.value) {
            await loadThirdLevel();
            if (subSubEl?.value) {
                await loadFourthLevel();
                if (subSubSubEl?.value) {
                    subSubSubEl.dispatchEvent(new Event('change'));
                }
            }
            return;
        }
        await loadSecondLevel();
    });
    baseEl?.addEventListener('change', loadSecondLevel);
    subEl?.addEventListener('change', loadThirdLevel);
    subSubEl?.addEventListener('change', loadFourthLevel);
    subSubSubEl?.addEventListener('change', async function () {
        const base = (baseEl?.value || '').trim();
        if (!base) return;
        const sub = (subEl?.value || '').trim();
        const subSub = (subSubEl?.value || '').trim();
        const subSubSub = (this.value || '').trim();
        driveFiles.innerHTML = '<div class="text-muted small">Učitavam fajlove...</div>';
        try {
            const data = await loadDrivePath(base, sub, subSub, subSubSub);
            renderDriveFiles(base, sub, subSub, subSubSub, data.files || []);
        } catch (e) {
            driveFiles.innerHTML = `<div class="text-danger small">${(e && e.message) ? e.message : 'Greška pri učitavanju fajlova.'}</div>`;
        }
    });

    btnOpenDrivePick?.addEventListener('click', function(){
        if (driveCurrentPath) driveCurrentPath.textContent = 'Dokumenta iz selektovanog foldera';
        if (subEl) {
            subEl.innerHTML = '<option value="">Učitavam...</option>';
            subEl.disabled = true;
        }
        resetDriveSubSubSelect();
        driveFiles.innerHTML = '<div class="text-muted small">Izaberi folder / podfolder da vidiš fajlove.</div>';
        updateDriveContextUi();
        updateDriveSelectionUi();
        if (baseEl && baseEl.value) {
            loadSecondLevel();
        }
    });

    btnDriveAddToMessage?.addEventListener('click', function () {
        if (selectedDriveDocs.size === 0) return;
        const ok = insertDriveLinksIntoEditor();
        syncHiddenDriveIds();
        updateDriveSelectionUi();
        if (!ok) {
            alert('Linkovi su sačuvani za slanje, ali editor nije dostupan — videće se u mailu pri slanju.');
        }
        const modalEl = document.getElementById('drivePickModal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            const inst = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
            inst.hide();
        }
    });

    loadBaseFoldersFromProjectRoot().finally(() => {
        updateDriveContextUi();
        updateDriveSelectionUi();
        // Auto select first folder and load its subfolders/files
        if (baseEl && !baseEl.value && baseEl.options.length > 0) {
            baseEl.value = baseEl.options[0].value;
        }
        if (baseEl && baseEl.value) {
            loadSecondLevel();
        }
    });

    // --- Folder picker: gde se čuvaju lokalni prilozi ---
    const saveBaseEl = document.getElementById('saveDriveBase');
    const saveSubEl = document.getElementById('saveDriveSub');
    const saveSubSubEl = document.getElementById('saveDriveSubSub');
    const saveSubSubSubEl = document.getElementById('saveDriveSubSubSub');
    const savePathEl = document.getElementById('saveDriveCurrentPath');
    const btnConfirmSaveFolder = document.getElementById('btnConfirmSaveFolder');
    const btnSaveDriveRefresh = document.getElementById('btnSaveDriveRefresh');
    const attachmentDrivePath = document.getElementById('attachmentDrivePath');
    const attachmentDrivePathDisplay = document.getElementById('attachmentDrivePathDisplay');
    const typedAttachDrivePath = document.getElementById('typedAttachDrivePath');
    const typedAttachDrivePathDisplay = document.getElementById('typedAttachDrivePathDisplay');
    let saveFolderTarget = 'form'; // 'form' | 'typed'

    let saveFolderOverride = null;

    function currentSaveFolderPath() {
        if (saveFolderOverride) return saveFolderOverride;
        return buildDrivePath(
            saveBaseEl?.value || '',
            saveSubEl?.value || '',
            saveSubSubEl?.value || '',
            saveSubSubSubEl?.value || ''
        );
    }

    function updateSaveFolderUi() {
        const path = currentSaveFolderPath();
        if (savePathEl) savePathEl.textContent = path || '— (izaberite bar prvi nivo)';
        if (btnConfirmSaveFolder) btnConfirmSaveFolder.disabled = !path;
        const hint = document.getElementById('saveDriveCreateHint');
        if (hint) {
            hint.textContent = path
                ? ('Novi folder ide u: ' + path)
                : 'Prvo izaberi bar prvi nivo foldera, pa unesi naziv novog.';
        }
    }

    async function initSaveFolderBases() {
        if (!saveBaseEl) return;
        try {
            const data = await loadDrivePath('', '');
            const dirs = (data.dirs || []).map(d => (d.name || '').trim()).filter(Boolean);
            if (!dirs.length) {
                saveBaseEl.innerHTML = '<option value="">Nema foldera</option>';
                return;
            }
            saveBaseEl.innerHTML = dirs.map(name => {
                const safe = name.replace(/</g,'&lt;').replace(/>/g,'&gt;');
                return `<option value="${safe}">${safe}</option>`;
            }).join('');
            await loadSaveSecondLevel();
        } catch (e) {
            saveBaseEl.innerHTML = `<option value="">${(e && e.message) ? e.message : 'Greška'}</option>`;
        }
        updateSaveFolderUi();
    }

    async function loadSaveSecondLevel() {
        if (!saveSubEl || !saveBaseEl?.value) return;
        saveSubEl.innerHTML = '<option value="">Učitavam...</option>';
        saveSubEl.disabled = true;
        if (saveSubSubEl) {
            saveSubSubEl.innerHTML = '<option value="">Prvo izaberi podfolder</option>';
            saveSubSubEl.disabled = true;
            saveSubSubEl.value = '';
        }
        if (saveSubSubSubEl) {
            saveSubSubSubEl.innerHTML = '<option value="">Prvo izaberi 3. nivo</option>';
            saveSubSubSubEl.disabled = true;
            saveSubSubSubEl.value = '';
        }
        try {
            const data = await loadDrivePath(saveBaseEl.value, '');
            const folderNames = (data.dirs || []).map(d => (d.name || '').trim()).filter(Boolean);
            saveSubEl.innerHTML = [
                '<option value="">(ovaj nivo — bez podfoldera)</option>',
                ...folderNames.map(n => {
                    const safe = n.replace(/</g,'&lt;').replace(/>/g,'&gt;');
                    return `<option value="${safe}">${safe}</option>`;
                }),
            ].join('');
            saveSubEl.disabled = false;
        } catch (e) {
            saveSubEl.innerHTML = `<option value="">${(e && e.message) ? e.message : 'Greška'}</option>`;
        }
        updateSaveFolderUi();
    }

    async function loadSaveThirdLevel() {
        if (!saveSubSubEl || !saveBaseEl?.value) return;
        if (!saveSubEl?.value) {
            saveSubSubEl.innerHTML = '<option value="">Prvo izaberi podfolder</option>';
            saveSubSubEl.disabled = true;
            if (saveSubSubSubEl) {
                saveSubSubSubEl.innerHTML = '<option value="">Prvo izaberi 3. nivo</option>';
                saveSubSubSubEl.disabled = true;
                saveSubSubSubEl.value = '';
            }
            updateSaveFolderUi();
            return;
        }
        saveSubSubEl.innerHTML = '<option value="">Učitavam...</option>';
        saveSubSubEl.disabled = true;
        if (saveSubSubSubEl) {
            saveSubSubSubEl.innerHTML = '<option value="">Prvo izaberi 3. nivo</option>';
            saveSubSubSubEl.disabled = true;
            saveSubSubSubEl.value = '';
        }
        try {
            const data = await loadDrivePath(saveBaseEl.value, saveSubEl.value, '');
            const folderNames = (data.dirs || []).map(d => (d.name || '').trim()).filter(Boolean);
            saveSubSubEl.innerHTML = [
                '<option value="">(ovaj nivo — bez podfoldera)</option>',
                ...folderNames.map(n => {
                    const safe = n.replace(/</g,'&lt;').replace(/>/g,'&gt;');
                    return `<option value="${safe}">${safe}</option>`;
                }),
            ].join('');
            saveSubSubEl.disabled = false;
        } catch (e) {
            saveSubSubEl.innerHTML = `<option value="">${(e && e.message) ? e.message : 'Greška'}</option>`;
        }
        updateSaveFolderUi();
    }

    async function loadSaveFourthLevel() {
        if (!saveSubSubSubEl || !saveBaseEl?.value) return;
        if (!saveSubSubEl?.value) {
            saveSubSubSubEl.innerHTML = '<option value="">Prvo izaberi 3. nivo</option>';
            saveSubSubSubEl.disabled = true;
            updateSaveFolderUi();
            return;
        }
        saveSubSubSubEl.innerHTML = '<option value="">Učitavam...</option>';
        saveSubSubSubEl.disabled = true;
        try {
            const data = await loadDrivePath(saveBaseEl.value, saveSubEl?.value || '', saveSubSubEl.value, '');
            const folderNames = (data.dirs || []).map(d => (d.name || '').trim()).filter(Boolean);
            saveSubSubSubEl.innerHTML = [
                '<option value="">(ovaj nivo — bez podfoldera)</option>',
                ...folderNames.map(n => {
                    const safe = n.replace(/</g,'&lt;').replace(/>/g,'&gt;');
                    return `<option value="${safe}">${safe}</option>`;
                }),
            ].join('');
            saveSubSubSubEl.disabled = false;
        } catch (e) {
            saveSubSubSubEl.innerHTML = `<option value="">${(e && e.message) ? e.message : 'Greška'}</option>`;
        }
        updateSaveFolderUi();
    }

    function applySelectedSaveFolder(path) {
        if (saveFolderTarget === 'typed') {
            if (typedAttachDrivePath) typedAttachDrivePath.value = path;
            if (typedAttachDrivePathDisplay) typedAttachDrivePathDisplay.value = path;
        } else {
            if (attachmentDrivePath) attachmentDrivePath.value = path;
            if (attachmentDrivePathDisplay) attachmentDrivePathDisplay.value = path;
        }
    }

    saveBaseEl?.addEventListener('change', () => { saveFolderOverride = null; loadSaveSecondLevel(); });
    saveSubEl?.addEventListener('change', () => { saveFolderOverride = null; loadSaveThirdLevel(); });
    saveSubSubEl?.addEventListener('change', () => { saveFolderOverride = null; loadSaveFourthLevel(); });
    saveSubSubSubEl?.addEventListener('change', () => { saveFolderOverride = null; updateSaveFolderUi(); });
    btnSaveDriveRefresh?.addEventListener('click', () => {
        saveFolderOverride = null;
        if (saveBaseEl?.value) loadSaveSecondLevel();
        else initSaveFolderBases();
    });

    document.getElementById('btnSaveDriveCreateFolder')?.addEventListener('click', async function () {
        const parent = currentSaveFolderPath();
        const nameInput = document.getElementById('saveDriveNewFolderName');
        const name = (nameInput?.value || '').trim();
        const hint = document.getElementById('saveDriveCreateHint');
        const btn = this;
        if (!parent) {
            if (hint) hint.textContent = 'Prvo izaberi putanju (bar prvi nivo).';
            return;
        }
        if (!name) {
            if (hint) hint.textContent = 'Unesi naziv novog foldera.';
            nameInput?.focus();
            return;
        }
        btn.disabled = true;
        const prevText = btn.textContent;
        btn.textContent = 'Kreiram…';
        try {
            const res = await fetch(`{{ url('/projects/' . $project->id . '/komunikacija/drive-create-folder') }}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrf,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ parent_path: parent, folder_name: name }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.ok) {
                throw new Error(data.message || 'Kreiranje nije uspelo.');
            }
            const fullPath = data.path || (parent + '/' + name);
            saveFolderOverride = fullPath;
            if (nameInput) nameInput.value = '';
            if (hint) {
                hint.textContent = (data.already_exists ? 'Folder već postoji — selektovan: ' : 'Kreiran (nasleđuje pristup roditelja): ') + fullPath;
            }
            const parts = fullPath.split('/').filter(Boolean);
            if (parts.length === 2 && saveBaseEl) {
                saveBaseEl.value = parts[0];
                await loadSaveSecondLevel();
                if (saveSubEl) {
                    saveFolderOverride = null;
                    saveSubEl.value = parts[1];
                    await loadSaveThirdLevel();
                }
            } else if (parts.length === 3 && saveBaseEl && saveSubEl) {
                saveBaseEl.value = parts[0];
                await loadSaveSecondLevel();
                saveSubEl.value = parts[1];
                await loadSaveThirdLevel();
                if (saveSubSubEl) {
                    saveFolderOverride = null;
                    saveSubSubEl.value = parts[2];
                    await loadSaveFourthLevel();
                }
            } else if (parts.length === 4 && saveBaseEl && saveSubEl && saveSubSubEl) {
                saveBaseEl.value = parts[0];
                await loadSaveSecondLevel();
                saveSubEl.value = parts[1];
                await loadSaveThirdLevel();
                saveSubSubEl.value = parts[2];
                await loadSaveFourthLevel();
                if (saveSubSubSubEl) {
                    saveFolderOverride = null;
                    saveSubSubSubEl.value = parts[3];
                }
            } else if (parts.length > 4) {
                saveFolderOverride = fullPath;
            } else if (parts.length === 1) {
                await initSaveFolderBases();
                if (saveBaseEl) {
                    saveFolderOverride = null;
                    saveBaseEl.value = parts[0];
                    await loadSaveSecondLevel();
                }
            }
            updateSaveFolderUi();
        } catch (e) {
            if (hint) hint.textContent = (e && e.message) ? e.message : 'Greška pri kreiranju.';
        } finally {
            btn.disabled = false;
            btn.textContent = prevText;
        }
    });

    document.getElementById('driveSaveFolderModal')?.addEventListener('show.bs.modal', function () {
        saveFolderOverride = null;
        initSaveFolderBases();
    });

    btnConfirmSaveFolder?.addEventListener('click', function () {
        const path = currentSaveFolderPath();
        if (!path) return;
        applySelectedSaveFolder(path);
        const modalEl = document.getElementById('driveSaveFolderModal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            (bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl)).hide();
        }
    });

    document.getElementById('btnClearSaveFolder')?.addEventListener('click', function () {
        if (attachmentDrivePath) attachmentDrivePath.value = '';
        if (attachmentDrivePathDisplay) attachmentDrivePathDisplay.value = '';
    });

    document.getElementById('btnTypedPickFolder')?.addEventListener('click', function () {
        saveFolderTarget = 'typed';
        const modalEl = document.getElementById('driveSaveFolderModal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            (bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl)).show();
        }
    });

    document.querySelector('[data-bs-target="#driveSaveFolderModal"]')?.addEventListener('click', function () {
        saveFolderTarget = 'form';
    });

    // Ručni unos u evidenciju — MS grupa
    (function () {
        const msCb = document.getElementById('manual_log_ms');
        const msWrap = document.getElementById('manualMsGroupWrap');
        function syncMs() {
            if (msWrap) msWrap.classList.toggle('d-none', !(msCb && msCb.checked));
        }
        msCb?.addEventListener('change', syncMs);
        syncMs();
    })();

    // Status change (Poslato / U toku / Potvrdjeno)
    document.querySelectorAll('.js-comm-status').forEach(sel => {
        sel.addEventListener('change', async function(){
            const list = this.dataset.list || '';
            const id = this.dataset.id || '';
            const prev = this.dataset.prev || 'poslato';
            const status = this.value || 'poslato';

            try {
                const res = await fetch(`{{ url('/projects/' . $project->id . '/komunikacija/status') }}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrf,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ list, id, status }),
                });

                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.ok) {
                    this.value = prev;
                    return;
                }

                this.dataset.prev = data.status || status;
            } catch (e) {
                this.value = prev;
            }
        });
    });

    // Reminder date change
    document.querySelectorAll('.js-comm-reminder').forEach(inp => {
        inp.addEventListener('change', async function(){
            const list = this.dataset.list || '';
            const id = this.dataset.id || '';
            const prev = this.dataset.prev || '';
            const reminder_at = this.value || '';

            try {
                const res = await fetch(`{{ url('/projects/' . $project->id . '/komunikacija/reminder') }}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrf,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ list, id, reminder_at }),
                });

                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.ok) {
                    this.value = prev;
                    return;
                }

                this.dataset.prev = data.reminder_at || '';
                this.value = data.reminder_at || '';

                const label = this.closest('td')?.querySelector('.js-comm-reminder-label');
                if (label) {
                    if (data.reminder_at) {
                        const parts = data.reminder_at.split('-');
                        label.textContent = parts.length === 3
                            ? `${parts[2]}.${parts[1]}.${parts[0]}`
                            : data.reminder_at;
                        label.classList.remove('text-muted');
                        label.classList.add('fw-semibold');
                    } else {
                        label.textContent = '—';
                        label.classList.add('text-muted');
                        label.classList.remove('fw-semibold');
                    }
                }
            } catch (e) {
                this.value = prev;
            }
        });
    });

    // Pretraga po predmetu / prilozima — lokalno, bez osvežavanja; zeleno isticanje pogodaka
    (function () {
        const subjectInput = document.getElementById('q_predmet');
        const subjectClear = document.getElementById('q_predmet_clear');
        const subjectHint = document.getElementById('q_predmet_hint');
        const attachInput = document.getElementById('q_prilog');
        const attachClear = document.getElementById('q_prilog_clear');
        const attachHint = document.getElementById('q_prilog_hint');
        if (!subjectInput && !attachInput) return;

        let timer = null;

        function normalize(s) {
            return String(s || '')
                .toLowerCase()
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .trim();
        }

        function setHint(el, text) {
            if (!el) return;
            if (!text) {
                el.classList.add('d-none');
                el.textContent = '';
                return;
            }
            el.classList.remove('d-none');
            el.textContent = text;
        }

        function applySentSearch() {
            const subjectRaw = normalize(subjectInput?.value || '');
            const attachRaw = normalize(attachInput?.value || '');
            const rows = document.querySelectorAll('.js-comm-sent-row');
            let subjectHits = 0;
            let attachHits = 0;
            const hitsByPane = {};
            const subjectPanes = {};
            const attachPanes = {};

            rows.forEach(row => {
                const subject = normalize(row.getAttribute('data-subject') || '');
                const names = normalize(row.getAttribute('data-attach-names') || '');
                const subjectMatched = subjectRaw !== '' && subject.includes(subjectRaw);
                const attachMatched = attachRaw !== '' && names.includes(attachRaw);

                row.classList.toggle('comm-subject-match', subjectMatched);
                row.classList.toggle('comm-attach-match', attachMatched);

                const subjectLabel = row.querySelector('.js-comm-subject-label');
                if (subjectLabel) {
                    subjectLabel.classList.toggle('comm-subject-hit', subjectMatched);
                }

                row.querySelectorAll('.js-comm-attach-item').forEach(item => {
                    const itemName = normalize(item.getAttribute('data-attach-name') || '');
                    const label = item.querySelector('.js-comm-attach-label');
                    if (!label) return;
                    label.classList.toggle('comm-attach-hit', attachRaw !== '' && itemName.includes(attachRaw));
                });

                const pane = row.closest('.tab-pane');
                const paneId = pane?.id || '';
                if (subjectMatched) {
                    subjectHits += 1;
                    if (paneId) subjectPanes[paneId] = true;
                }
                if (attachMatched) {
                    attachHits += 1;
                    if (paneId) attachPanes[paneId] = true;
                }
                if ((subjectMatched || attachMatched) && paneId) {
                    hitsByPane[paneId] = (hitsByPane[paneId] || 0) + 1;
                }
            });

            const anyQuery = subjectRaw !== '' || attachRaw !== '';
            let firstMatchLink = null;
            document.querySelectorAll('.comm-sent-tabs .nav-link').forEach(link => {
                const target = (link.getAttribute('data-bs-target') || '').replace(/^#/, '');
                const count = target ? (hitsByPane[target] || 0) : 0;
                const isMatch = anyQuery && count > 0;
                link.classList.toggle('comm-attach-tab-match', isMatch);

                let hitBadge = link.querySelector('.js-attach-hit-badge');
                if (isMatch) {
                    if (!hitBadge) {
                        hitBadge = document.createElement('span');
                        hitBadge.className = 'badge border ms-1 js-attach-hit-badge';
                        link.appendChild(hitBadge);
                    }
                    hitBadge.textContent = String(count);
                    if (!firstMatchLink) firstMatchLink = link;
                } else if (hitBadge) {
                    hitBadge.remove();
                }
            });

            if (firstMatchLink && typeof bootstrap !== 'undefined' && bootstrap.Tab) {
                const activeSentPane = document.querySelector('.comm-sent-panel .tab-pane.active.show');
                const activePaneHasHit = !!(activeSentPane && activeSentPane.querySelector(
                    '.js-comm-sent-row.comm-subject-match, .js-comm-sent-row.comm-attach-match'
                ));
                if (!activePaneHasHit) {
                    bootstrap.Tab.getOrCreateInstance(firstMatchLink).show();
                }
            }

            const firstMatchRow = document.querySelector(
                '.comm-sent-panel .tab-pane.active.show .js-comm-sent-row.comm-subject-match, .comm-sent-panel .tab-pane.active.show .js-comm-sent-row.comm-attach-match'
            ) || document.querySelector('.js-comm-sent-row.comm-subject-match, .js-comm-sent-row.comm-attach-match');
            if (firstMatchRow) {
                firstMatchRow.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            }

            const subjectTabs = Object.keys(subjectPanes).length;
            const attachTabs = Object.keys(attachPanes).length;

            if (subjectRaw === '') {
                setHint(subjectHint, '');
            } else if (subjectHits > 0) {
                setHint(
                    subjectHint,
                    `Pronađeno ${subjectHits} poruka na ${subjectTabs} list${subjectTabs === 1 ? 'i' : 'ama'} — klikni zeleni tab da vidiš pogodke za "${(subjectInput.value || '').trim()}".`
                );
            } else {
                setHint(subjectHint, `Nema predmeta koji sadrži "${(subjectInput.value || '').trim()}".`);
            }

            if (attachRaw === '') {
                setHint(attachHint, '');
            } else if (attachHits > 0) {
                setHint(
                    attachHint,
                    `Pronađeno ${attachHits} poruka na ${attachTabs} list${attachTabs === 1 ? 'i' : 'ama'} — klikni zeleni tab da vidiš pogodke za "${(attachInput.value || '').trim()}".`
                );
            } else {
                setHint(attachHint, `Nema priloga koji sadrži "${(attachInput.value || '').trim()}".`);
            }
        }

        function scheduleSearch() {
            clearTimeout(timer);
            timer = setTimeout(applySentSearch, 120);
        }

        function bindSearchInput(input, clearBtn) {
            if (!input) return;
            input.addEventListener('input', scheduleSearch);
            input.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {
                    input.value = '';
                    applySentSearch();
                }
            });
            clearBtn?.addEventListener('click', function () {
                input.value = '';
                applySentSearch();
                input.focus();
            });
        }

        bindSearchInput(subjectInput, subjectClear);
        bindSearchInput(attachInput, attachClear);
    })();

    // Typed attachment modal values
    const typedListEl = document.getElementById('typedAttachList');
    const typedIdEl = document.getElementById('typedAttachMsgId');
    document.querySelectorAll('.js-open-typed-attach').forEach(btn => {
        btn.addEventListener('click', function(){
            if (typedListEl) typedListEl.value = this.dataset.list || '';
            if (typedIdEl) typedIdEl.value = this.dataset.id || '';
        });
    });

    // Komentari (matrica / direktor) — dodavanje i izmena sa potpisom
    (function () {
        const modalEl = document.getElementById('commCommentModal');
        if (!modalEl) return;

        const titleEl = document.getElementById('commCommentModalTitle');
        const listEl = document.getElementById('commCommentList');
        const msgIdEl = document.getElementById('commCommentMsgId');
        const commentIdEl = document.getElementById('commCommentId');
        const bodyEl = document.getElementById('commCommentBody');
        const sigEl = document.getElementById('commCommentSignature');
        const errEl = document.getElementById('commCommentError');
        const saveBtn = document.getElementById('commCommentSaveBtn');
        const defaultSignature = @json(auth()->user()->name ?? '');
        const storeUrl = @json(route('projects.communication.mail.comment.store', $project));
        const updateUrlTpl = @json(url('/projects/'.$project->id.'/komunikacija/komentar/__ID__'));

        function showErr(msg) {
            if (!errEl) return;
            errEl.textContent = msg || '';
            errEl.classList.toggle('d-none', !msg);
        }

        function resetForm(mode) {
            showErr('');
            if (titleEl) titleEl.textContent = mode === 'edit' ? 'Izmeni komentar' : 'Dodaj komentar';
            if (bodyEl) bodyEl.value = '';
            if (sigEl) sigEl.value = defaultSignature || '';
            if (commentIdEl) commentIdEl.value = '';
        }

        document.querySelectorAll('.js-comm-comment-add').forEach(btn => {
            btn.addEventListener('click', function () {
                resetForm('add');
                if (listEl) listEl.value = this.dataset.list || '';
                if (msgIdEl) msgIdEl.value = this.dataset.id || '';
            });
        });

        document.querySelectorAll('.js-comm-comments-cell').forEach(cell => {
            cell.addEventListener('click', function (e) {
                const editBtn = e.target.closest('.js-comm-comment-edit');
                if (!editBtn) return;
                const box = editBtn.closest('.js-comm-comment');
                if (!box) return;
                resetForm('edit');
                if (listEl) listEl.value = cell.dataset.list || '';
                if (msgIdEl) msgIdEl.value = cell.dataset.id || '';
                if (commentIdEl) commentIdEl.value = box.dataset.id || '';
                if (bodyEl) bodyEl.value = box.querySelector('.js-comm-comment-body')?.textContent || '';
                if (sigEl) sigEl.value = box.querySelector('.js-comm-comment-sig')?.textContent || defaultSignature || '';
                const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
                modal.show();
            });
        });

        function renderCommentHtml(comment) {
            const canEdit = !!comment.can_edit;
            const editBtn = canEdit
                ? `<button type="button" class="btn btn-link btn-sm p-0 mt-1 js-comm-comment-edit">Izmeni</button>`
                : '';
            const when = comment.updated_at || comment.created_at || '';
            return `
                <div class="border rounded p-2 mb-2 small js-comm-comment" data-id="${comment.id}">
                    <div class="js-comm-comment-body" style="white-space: pre-wrap;"></div>
                    <div class="mt-1 text-muted">
                        <span class="fw-semibold js-comm-comment-sig"></span>
                        <span class="ms-1">· ${when}</span>
                    </div>
                    ${editBtn}
                </div>`;
        }

        function upsertCommentInCell(list, msgId, comment) {
            const cell = document.querySelector(`.js-comm-comments-cell[data-list="${list}"][data-id="${msgId}"]`);
            if (!cell) return;
            const listWrap = cell.querySelector('.js-comm-comments-list');
            if (!listWrap) return;
            const empty = listWrap.querySelector('.js-comm-comments-empty');
            if (empty) empty.remove();

            let box = listWrap.querySelector(`.js-comm-comment[data-id="${comment.id}"]`);
            if (!box) {
                listWrap.insertAdjacentHTML('beforeend', renderCommentHtml(comment));
                box = listWrap.querySelector(`.js-comm-comment[data-id="${comment.id}"]`);
            }
            if (!box) return;
            const bodyNode = box.querySelector('.js-comm-comment-body');
            const sigNode = box.querySelector('.js-comm-comment-sig');
            if (bodyNode) bodyNode.textContent = comment.body || '';
            if (sigNode) sigNode.textContent = comment.signature_name || '';
        }

        saveBtn?.addEventListener('click', async function () {
            const list = listEl?.value || '';
            const id = msgIdEl?.value || '';
            const commentId = commentIdEl?.value || '';
            const body = (bodyEl?.value || '').trim();
            const signature_name = (sigEl?.value || '').trim();

            if (!body) {
                showErr('Unesite komentar.');
                return;
            }
            if (!signature_name) {
                showErr('Unesite potpis.');
                return;
            }

            saveBtn.disabled = true;
            showErr('');
            try {
                const isEdit = !!commentId;
                const url = isEdit
                    ? updateUrlTpl.replace('__ID__', encodeURIComponent(commentId))
                    : storeUrl;
                const res = await fetch(url, {
                    method: isEdit ? 'PUT' : 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrf,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify(isEdit
                        ? { body, signature_name }
                        : { list, id, body, signature_name }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.ok) {
                    showErr(data.message || 'Greška pri čuvanju komentara.');
                    return;
                }
                upsertCommentInCell(list, id, data.comment);
                bootstrap.Modal.getOrCreateInstance(modalEl).hide();
            } catch (e) {
                showErr('Greška pri čuvanju komentara.');
            } finally {
                saveBtn.disabled = false;
            }
        });
    })();

    // Dopunska ponuda – „označi sve" za listu dinamike
    const dinAll = document.getElementById('js-dinamika-all');
    const dinRows = document.querySelectorAll('.js-dinamika-row');
    if (dinAll && dinRows.length) {
        const refreshAll = () => {
            const allChecked = Array.from(dinRows).every(cb => cb.checked);
            dinAll.checked = allChecked;
        };
        dinAll.addEventListener('change', function () {
            dinRows.forEach(cb => { cb.checked = dinAll.checked; });
        });
        dinRows.forEach(cb => cb.addEventListener('change', refreshAll));
        refreshAll();
    }

    const dinVezaAll = document.getElementById('js-dinamika-veza-all');
    const dinVezaRows = document.querySelectorAll('.js-dinamika-veza-row');
    if (dinVezaAll && dinVezaRows.length) {
        const refreshVezaAll = () => {
            dinVezaAll.checked = Array.from(dinVezaRows).every(cb => cb.checked);
        };
        dinVezaAll.addEventListener('change', function () {
            dinVezaRows.forEach(cb => { cb.checked = dinVezaAll.checked; });
        });
        dinVezaRows.forEach(cb => cb.addEventListener('change', refreshVezaAll));
        refreshVezaAll();
    }

    const awaitApproval = document.getElementById('js-await-approval');
    const sendBtn = document.getElementById('js-comm-mail-send');
    const statusSel = document.getElementById('js-comm-mail-status');
    function syncAwaitApprovalUi() {
        if (!awaitApproval || !sendBtn) return;
        const on = !!awaitApproval.checked;
        sendBtn.textContent = on ? 'Sačuvaj draft (čeka odobrenje)' : 'Pošalji';
        sendBtn.classList.toggle('btn-warning', on);
        sendBtn.classList.toggle('btn-primary', !on);
        if (statusSel && on) {
            statusSel.value = 'draft';
        }
    }
    if (awaitApproval) {
        awaitApproval.addEventListener('change', syncAwaitApprovalUi);
        syncAwaitApprovalUi();
    }
});
</script>
@endpush

