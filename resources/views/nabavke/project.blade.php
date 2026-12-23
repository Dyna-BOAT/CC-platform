@extends('layouts.app')
@include('layouts.navigation')
@section('content')
<div class="container-fluid py-4">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3><i class="bi bi-cart3"></i> Plan nabavke materijala</h3>
            <p class="text-muted mb-0">
                Projekat: <strong>{{ $project->name }}</strong>
                @if($project->zavodni_broj)
                    | Zavodni broj: {{ $project->zavodni_broj }}
                @endif
            </p>
        </div>
        <a href="{{ route('projects.overview', $project) }}" class="btn btn-sm btn-outline-secondary">← Projekat</a>
    </div>

    @if(!empty($canImportPlan))
    <div class="card shadow-sm mb-4 border-warning">
        <div class="card-header bg-warning-subtle py-2">
            <strong><i class="bi bi-file-earmark-arrow-up"></i> Uvoz plana nabavke — preporučeni način</strong>
        </div>
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-lg-4">
                    <div class="small text-muted mb-1">1. Preuzmite Excel sa tačnim kolonama</div>
                    <a href="{{ route('plan-nabavka.template.download', $projectId) }}" class="btn btn-outline-success w-100">
                        <i class="bi bi-file-earmark-excel"></i> Preuzmi Excel šablon
                    </a>
                </div>
                <div class="col-lg-8">
                    @if(!empty($draftVersion))
                        <div class="alert alert-warning mb-0">
                            Već postoji DRAFT verzija {{ $draftVersion }}. Potvrdite je pre uvoza nove verzije.
                            <a href="{{ route('plan-nabavka.project.show', ['project' => $project, 'verzija' => $draftVersion]) }}" class="alert-link">Otvori DRAFT</a>
                        </div>
                    @else
                    <form action="{{ route('plan-nabavka.import', $projectId) }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        <label class="form-label small text-muted">2. Popunite šablon, izaberite fajl i uvezite ga kao novu DRAFT verziju</label>
                        <div class="input-group">
                            <input type="file" name="file" accept=".xlsx,.xls,.csv" required class="form-control">
                            <button class="btn btn-warning btn-outline-dark">
                                <i class="bi bi-upload"></i> Uvezi novu verziju
                            </button>
                        </div>
                    </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
    @endif

    @if(!empty($canEditPlan))
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-light py-2">
            <strong><i class="bi bi-pencil-square"></i> Ručni unos</strong>
        </div>
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
            @if(empty($versions))
                <div>
                    <div class="fw-semibold">Plan još nema verziju</div>
                    <div class="small text-muted">Kreirajte prvu DRAFT verziju unosom prve stavke.</div>
                </div>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#firstManualVersionModal">
                    <i class="bi bi-plus-lg"></i> Kreiraj prvu verziju ručno
                </button>
            @elseif(!empty($isDraft))
                <div>
                    <div class="fw-semibold">Verzija {{ $verzija }} je DRAFT</div>
                    <div class="small text-muted">Dodajte stavke u tabeli i potvrdite verziju kada završite.</div>
                </div>
                <button type="button" class="btn btn-outline-primary" onclick="document.getElementById('toggleNewPlanRow')?.click(); document.getElementById('newPlanRow')?.scrollIntoView({behavior:'smooth'});">
                    <i class="bi bi-plus-lg"></i> Dodaj stavku
                </button>
            @elseif(!empty($draftVersion))
                <div>
                    <div class="fw-semibold">Već postoji DRAFT verzija {{ $draftVersion }}</div>
                    <div class="small text-muted">Završite ili potvrdite postojeću DRAFT verziju pre kreiranja sledeće.</div>
                </div>
                <a href="{{ route('plan-nabavka.project.show', ['project' => $project, 'verzija' => $draftVersion]) }}" class="btn btn-outline-warning">
                    Otvori DRAFT v{{ $draftVersion }}
                </a>
            @else
                <div>
                    <div class="fw-semibold">Nova verzija iz postojećeg plana</div>
                    <div class="small text-muted">Verzija {{ $verzija }} biće kopirana u novu DRAFT verziju; original ostaje nepromenjen.</div>
                </div>
                <form method="POST" action="{{ route('plan-nabavka.manual-version', $project) }}" onsubmit="return confirm('Kreirati novu DRAFT verziju kopiranjem verzije {{ $verzija }}?');">
                    @csrf
                    <input type="hidden" name="source_version" value="{{ $verzija }}">
                    <button class="btn btn-outline-primary">
                        <i class="bi bi-files"></i> Kreiraj novu verziju
                    </button>
                </form>
            @endif
        </div>
    </div>
    @endif

    @if(!empty($canImportPlan) && empty($draftVersion) && !empty($dinamikaGenerateContext['versions']))
    <div class="card shadow-sm mb-4 border-primary-subtle">
        <div class="card-header bg-light py-2">
            <strong><i class="bi bi-lightning-charge"></i> Generiši plan nabavke iz dinamike</strong>
            <span class="text-muted small ms-1">— nova DRAFT verzija; potvrđene verzije se ne menjaju</span>
        </div>
        <div class="card-body py-3">
            <form action="{{ route('plan-nabavka.generate-from-dinamika-predmer', $projectId) }}"
                  method="POST"
                  enctype="multipart/form-data"
                  class="js-generate-plan-nabavka-form">
                @csrf
                @include('nabavke.partials.generate-plan-nabavka-form-fields', [
                    'dinamikaGenerateContext' => $dinamikaGenerateContext,
                    'hasTender' => (bool) $project->tender_id,
                    'compact' => false,
                ])
            </form>
        </div>
    </div>
    @endif

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    {{-- Version Management --}}
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-light">
            @if(!empty($versions))
            <div class="row align-items-center">
                <div class="col-md-4">
                    <label class="mb-0"><strong>Verzija plana nabavke:</strong></label>
                    <select class="form-select form-select-sm mt-1" id="verzijaSelectPlan">
                        @foreach(($versions ?? []) as $v)
                            <option value="{{ $v }}" {{ (int)$v === (int)($verzija ?? 1) ? 'selected' : '' }}>
                                Verzija {{ $v }} {{ (int)$v === (int)($latestVersion ?? $v) ? '(Poslednja)' : '' }}
                            </option>
                        @endforeach
                    </select>

                    @if(!empty($versionInfo) && ($versionInfo->import_date || $versionInfo->import_file_name))
                        <div class="mt-2 small text-muted">
                            @if($versionInfo->import_date)
                                <div><i class="bi bi-calendar3"></i> {{ $versionInfo->import_date->format('d.m.Y H:i') }}</div>
                            @endif
                            @if($versionInfo->import_file_name)
                                <div class="d-flex align-items-center gap-1">
                                    <i class="bi bi-file-earmark-excel"></i>
                                    <span>{{ \Illuminate\Support\Str::limit($versionInfo->import_file_name, 50) }}</span>
                                    @if($versionInfo->import_file_google_id)
                                        <a href="https://drive.google.com/file/d/{{ $versionInfo->import_file_google_id }}/view"
                                           target="_blank"
                                           class="btn btn-sm btn-link p-0"
                                           title="Pogledaj fajl na Google Drive">
                                            <i class="bi bi-box-arrow-up-right"></i>
                                        </a>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
                <div class="col-md-8 text-end">
                    @if(!empty($isDraft))
                        <span class="badge bg-warning text-dark">DRAFT</span>
                        @if(!empty($canEditPlan))
                        <form method="POST"
                              action="{{ route('plan-nabavka.confirmVersion', ['project' => $projectId, 'verzija' => $verzija]) }}"
                              class="d-inline-block ms-2"
                              onsubmit="return confirm('Da li ste sigurni da želite da potvrdite verziju {{ $verzija }}? Nakon potvrde, verzija se ne može menjati.');">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-success">
                                <i class="bi bi-check2-circle"></i> Potvrdi verziju
                            </button>
                        </form>
                        @endif
                    @else
                        <span class="badge bg-success">POTVRĐENO</span>
                    @endif
                </div>
            </div>
            @else
                <div class="text-muted"><i class="bi bi-info-circle"></i> Plan nabavke još nema nijednu verziju.</div>
            @endif
        </div>
    </div>

    {{-- Filters --}}
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-light">
            <strong>Filteri</strong>
        </div>
        <div class="card-body">
            <form method="GET" action="{{ route('plan-nabavka.project.show', $projectId) }}" class="row g-2 align-items-end">
                <input type="hidden" name="verzija" value="{{ $verzija }}">

                <div class="col-12">
                    <label class="form-label mb-1" for="filter_pretraga">Pretraga po tekstu</label>
                    <input type="search"
                           class="form-control form-control-sm"
                           name="pretraga"
                           id="filter_pretraga"
                           value="{{ request('pretraga') }}"
                           placeholder="Br. predmera, grupa, pozicija, napomena, opis materijala, naziv dobavljača/podizvođača, PIB ili OIB…"
                           autocomplete="off">
                </div>

                <div class="col-lg-3 col-md-6">
                    <label class="form-label mb-1">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Svi statusi</option>
                        @foreach(($statusOptions ?? []) as $st)
                            <option value="{{ $st }}" {{ request('status') === $st ? 'selected' : '' }}>{{ $st }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-lg-3 col-md-6">
                    <label class="form-label mb-1">Dobavljač / Podizvođač</label>
                    <select name="poslovni_partner_id" class="form-select form-select-sm partner-filter-select">
                        <option value="">Svi partneri</option>
                        @foreach(($partners ?? []) as $p)
                            <option value="{{ $p->id }}" {{ (string) request('poslovni_partner_id') === (string) $p->id ? 'selected' : '' }}>
                                {{ $p->naziv }}@if($p->pib) ({{ \App\Models\PoslovniPartner::poreznaOznaka($p->drzava) }} {{ $p->pib }})@endif @if($p->tip) · {{ ucfirst($p->tip) }} @endif
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-lg-2 col-md-6">
                    <label class="form-label mb-1">Isporuka od</label>
                    <input type="date" class="form-control form-control-sm" name="datum_isporuke_od" value="{{ request('datum_isporuke_od') }}">
                </div>

                <div class="col-lg-2 col-md-6">
                    <label class="form-label mb-1">Isporuka do</label>
                    <input type="date" class="form-control form-control-sm" name="datum_isporuke_do" value="{{ request('datum_isporuke_do') }}">
                </div>

                <div class="col-12 col-lg-auto d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-primary">Primeni</button>
                    <a class="btn btn-sm btn-outline-secondary"
                       href="{{ route('plan-nabavka.project.show', ['project' => $projectId, 'verzija' => $verzija]) }}">
                        Reset
                    </a>
                </div>
            </form>
        </div>
    </div>

    {{-- Plan nabavke table --}}
    <div class="card shadow-sm">
        <div class="card-body">
            @php
                $canModifyCurrent = !empty($canEditPlan) && !empty($isDraft);
            @endphp
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div>
                    @if($canModifyCurrent)
                        <button type="button" id="toggleNewPlanRow" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-plus-lg"></i> Dodaj novu stavku
                        </button>
                    @endif
                </div>
                <div class="text-muted small">
                    @if($canModifyCurrent)
                        DRAFT verzija: sva polja možete menjati i ručno sačuvati.
                    @else
                        Pregled bez izmene. Za izmene kreirajte novu DRAFT verziju.
                    @endif
                </div>
            </div>

            @if($plans->count() > 0)
                @php
                    $canSendUpitFromPlan = !empty($project->tender_id);
                    $sendUpitFromPlanUrl = $canSendUpitFromPlan
                        ? route('projects.sendUpitPonuda', $projectId)
                        : null;
                @endphp
                <div class="d-flex flex-wrap gap-2 align-items-center mb-2 p-2 border rounded bg-light">
                    <span class="small text-muted" id="planNabavkaSelectedCount">0 izabrano</span>
                    @if($canSendUpitFromPlan)
                        <button type="button" class="btn btn-sm btn-success" id="planNabavkaSendUpitBtn"
                                data-url="{{ $sendUpitFromPlanUrl }}"
                                title="Otvori formu upita sa izabranim stavkama (veza plan_nabavka_id)">
                            <i class="bi bi-envelope-plus"></i> Pošalji upit za izabrane
                        </button>
                    @else
                        <span class="small text-muted">Projekat nema tender — upit za ponudu nije dostupan.</span>
                    @endif
                    <a href="{{ route('projects.communication.mail', $projectId) }}" class="btn btn-sm btn-outline-primary"
                       title="Mail komunikacija projekta (nije vezan za čekirane stavke plana)">
                        <i class="bi bi-chat-dots"></i> Mail komunikacija
                    </a>
                </div>

                <form method="POST" action="{{ route('plan_nabavkas.update', $projectId) }}">
                    @csrf
                    <input type="hidden" name="verzija" value="{{ $verzija }}">

                    <div class="table-responsive">
                        <table class="table table-sm table-bordered table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 36px;" class="text-center" title="Izbor za upit">
                                        <i class="bi bi-check2-square"></i>
                                    </th>
                                    <th style="min-width: 110px;">Br. predmera</th>
                                    <th class="col-grupa-radova">Grupa radova</th>
                                    <th style="min-width: 240px;">Pozicija / Materijal</th>
                                    <th style="min-width: 80px;">J.M.</th>
                                    <th style="min-width: 110px;" class="text-end">Količina</th>
                                    <th>Isporuka</th>
                                    <th>Ugovaranje</th>
                                    <th style="min-width: 150px;">Status</th>
                                    <th style="min-width: 200px;">Napomena</th>
                                    <th style="min-width: 220px;">Dobavljač / Podizvođač</th>
                                    <th style="min-width: 140px;">Izmenio</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($plans as $plan)
                                    @php
                                        $kolicinaVal = $plan->proverene_kolicine ?? $plan->kolicina;
                                        $kolicinaFmt = ($kolicinaVal !== null && $kolicinaVal !== '')
                                            ? number_format((float) $kolicinaVal, 2, ',', '.')
                                            : '';
                                        $brPredmera = $plan->pozicija_predmera ?? '';
                                        $pozicijaPrikaz = $plan->pozicija ?: '';
                                        $materijalOpis = $plan->opis_materijala ?? $plan->naziv_materijala;
                                    @endphp
                                    <tr id="nabavka-{{ $plan->id }}" style="scroll-margin-top: 72px;">
                                        <td class="text-center align-middle">
                                            <input type="checkbox"
                                                   class="form-check-input js-plan-upit-check m-0"
                                                   value="{{ $plan->id }}"
                                                   title="Izaberi za upit">
                                        </td>
                                        <td>
                                            <input type="text"
                                                   name="plans[{{ $plan->id }}][pozicija_predmera]"
                                                   value="{{ $brPredmera }}"
                                                   class="form-control form-control-sm"
                                            @disabled(!$canModifyCurrent)
                                                   placeholder="Br. predmera">
                                        </td>
                                        <td class="col-grupa-radova">
                                            <input type="text"
                                                   name="plans[{{ $plan->id }}][grupa_radova]"
                                                   value="{{ $plan->grupa_radova }}"
                                                   class="form-control form-control-sm"
                                                   @disabled(!$canModifyCurrent)
                                                   placeholder="Grupa">
                                        </td>
                                        <td>
                                            <input type="text"
                                                   name="plans[{{ $plan->id }}][pozicija]"
                                                   value="{{ $pozicijaPrikaz }}"
                                                   class="form-control form-control-sm mb-1"
                                                   @disabled(!$canModifyCurrent)
                                                   placeholder="Pozicija / materijal">
                                            <input type="text"
                                                   name="plans[{{ $plan->id }}][opis_materijala]"
                                                   value="{{ $materijalOpis }}"
                                                   class="form-control form-control-sm"
                                                   @disabled(!$canModifyCurrent)
                                                   placeholder="Opis materijala">
                                            @if($plan->dinamikaIzvodjenja)
                                                <div class="small text-muted mt-1" title="Povezano sa stavkom dinamike (v{{ $plan->dinamikaIzvodjenja->verzija_br }})">
                                                    <i class="bi bi-link-45deg"></i>
                                                    Dinamika:
                                                    {{ $plan->dinamikaIzvodjenja->sifra ?: $plan->dinamikaIzvodjenja->label ?: ('#' . $plan->dinamika_izvodjenja_id) }}
                                                </div>
                                            @endif
                                        </td>
                                        <td>
                                            <input type="text"
                                                   name="plans[{{ $plan->id }}][jedinica_mere]"
                                                   value="{{ $plan->jedinica_mere }}"
                                                   class="form-control form-control-sm"
                                                   @disabled(!$canModifyCurrent)
                                                   placeholder="J.M.">
                                        </td>
                                        <td>
                                            <input type="text"
                                                   inputmode="decimal"
                                                   name="plans[{{ $plan->id }}][proverene_kolicine]"
                                                   value="{{ $kolicinaFmt }}"
                                                   class="form-control form-control-sm localized-number text-end"
                                                   @disabled(!$canModifyCurrent)
                                                   placeholder="0,00">
                                        </td>
                                        <td>
                                            <input type="date"
                                                   name="plans[{{ $plan->id }}][datum_isporuke]"
                                                   value="{{ $plan->datum_isporuke ? \Carbon\Carbon::parse($plan->datum_isporuke)->format('Y-m-d') : '' }}"
                                                   @disabled(!$canModifyCurrent)
                                                   class="form-control form-control-sm">
                                        </td>
                                        <td>
                                            <input type="date"
                                                   name="plans[{{ $plan->id }}][datum_ugovaranja]"
                                                   value="{{ $plan->datum_ugovaranja ? \Carbon\Carbon::parse($plan->datum_ugovaranja)->format('Y-m-d') : '' }}"
                                                   @disabled(!$canModifyCurrent)
                                                   class="form-control form-control-sm">
                                        </td>
                                        <td>
                                            <select name="plans[{{ $plan->id }}][status]" class="form-select form-select-sm" @disabled(!$canModifyCurrent)>
                                                <option value="">--</option>
                                                @php
                                                    $statusList = collect(['Planirano','U toku','Poruceno','Isporuceno','Otkazano','Podizvodjac ugovoreno'])
                                                        ->merge($statusOptions ?? [])
                                                        ->filter()
                                                        ->unique()
                                                        ->values();
                                                @endphp
                                                @foreach($statusList as $st)
                                                    <option value="{{ $st }}" {{ $plan->status === $st ? 'selected' : '' }}>{{ $st }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td>
                                            <input type="text"
                                                   name="plans[{{ $plan->id }}][napomena]"
                                                   value="{{ $plan->napomena }}"
                                                   class="form-control form-control-sm"
                                                   @disabled(!$canModifyCurrent)
                                                   placeholder="Napomena…">
                                            @if(($plan->napomenaLogs ?? collect())->count() > 0)
                                                <details class="mt-1 small">
                                                    <summary class="text-muted" style="cursor:pointer;">
                                                        Istorija napomena ({{ $plan->napomenaLogs->count() }})
                                                    </summary>
                                                    <ul class="list-unstyled mb-0 mt-1 border rounded p-1 bg-white" style="max-height:140px;overflow:auto;">
                                                        @foreach($plan->napomenaLogs as $log)
                                                            <li class="mb-1 pb-1 border-bottom">
                                                                <div class="fw-semibold">{{ $log->user?->name ?? 'Sistem' }}</div>
                                                                <div class="text-muted" style="font-size:.7rem;">
                                                                    {{ $log->created_at?->format('d.m.Y H:i') }} · {{ $log->sourceLabel() }}
                                                                </div>
                                                                @if(filled($log->napomena_new))
                                                                    <div style="white-space:pre-wrap;">{{ \Illuminate\Support\Str::limit($log->napomena_new, 240) }}</div>
                                                                @else
                                                                    <div class="text-muted fst-italic">obrisano</div>
                                                                @endif
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                </details>
                                            @endif
                                        </td>
                                        <td>
                                            <select name="plans[{{ $plan->id }}][poslovni_partner_id]" class="form-select form-select-sm poslovni-partner-select" @disabled(!$canModifyCurrent)>
                                                <option value="">-- Odaberi --</option>
                                                @foreach($partners as $partner)
                                                    <option value="{{ $partner->id }}"
                                                            data-naziv="{{ $partner->naziv }}"
                                                            data-pib="{{ $partner->pib }}"
                                                            data-pib-oznaka="{{ \App\Models\PoslovniPartner::poreznaOznaka($partner->drzava) }}"
                                                            data-tip="{{ $partner->tip }}"
                                                            {{ (int) $plan->poslovni_partner_id === (int) $partner->id ? 'selected' : '' }}>
                                                        {{ $partner->naziv }}@if($partner->pib) ({{ \App\Models\PoslovniPartner::poreznaOznaka($partner->drzava) }} {{ $partner->pib }})@endif @if($partner->tip) · {{ ucfirst($partner->tip) }} @endif
                                                    </option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td>
                                            @if($plan->updatedBy)
                                                <div class="fw-semibold small">{{ $plan->updatedBy->name }}</div>
                                                <div class="text-muted small">
                                                    {{ $plan->updated_at ? \Carbon\Carbon::parse($plan->updated_at)->format('d.m.Y H:i') : '' }}
                                                </div>
                                            @else
                                                <span class="text-muted small">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                    <tr class="plan-actions-row">
                                        <td colspan="12" class="py-1 bg-light border-bottom">
                                            <div class="d-flex flex-wrap gap-1 justify-content-end">
                                                <button class="btn btn-sm btn-warning btn-outline-dark" type="button" data-bs-toggle="modal" data-bs-target="#planOtpremnicaModal{{ $plan->id }}" title="Otpremnice za ovu stavku (Drive projekta)">
                                                    <i class="bi bi-truck"></i> Otpremnice
                                                    @if(($plan->otpremnice ?? collect())->count() > 0)
                                                        <span class="badge bg-dark ms-1">{{ $plan->otpremnice->count() }}</span>
                                                    @endif
                                                </button>
                                                <button class="btn btn-sm btn-outline-info" type="button" onclick="openInvoiceModal({{ $plan->id }});" title="Dodaj račun">
                                                    <i class="bi bi-receipt"></i> Račun
                                                </button>
                                                {{-- Privremeno isključeno
                                                <button class="btn btn-sm btn-outline-success"
                                                        type="button"
                                                        title="Odobri stavku"
                                                        onclick="event.preventDefault(); document.getElementById('approve-plan-{{ $plan->id }}').submit();">
                                                    <i class="bi bi-check2-circle"></i> Odobri
                                                </button>
                                                --}}
                                                @if(!empty($canDeletePlan) && !empty($isDraft))
                                                    <button class="btn btn-sm btn-outline-danger"
                                                            type="button"
                                                            onclick="event.preventDefault(); if(confirm('Da li ste sigurni da želite obrisati ovu stavku?')) document.getElementById('delete-plan-{{ $plan->id }}').submit();"
                                                            title="Obriši stavku">
                                                        <i class="bi bi-trash"></i> Obriši
                                                    </button>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach

                                @if($canModifyCurrent)
                                {{-- Novi red (Dodaj) --}}
                                <tr class="table-success d-none" id="newPlanRow">
                                    <td></td>
                                    <td><input type="text" name="new[pozicija_predmera]" class="form-control form-control-sm" placeholder="Br. predmera"></td>
                                    <td class="col-grupa-radova"><input type="text" name="new[grupa_radova]" class="form-control form-control-sm" placeholder="Grupa"></td>
                                    <td>
                                        <input type="text" name="new[pozicija]" class="form-control form-control-sm mb-1" placeholder="Pozicija / materijal">
                                        <input type="text" name="new[opis_materijala]" class="form-control form-control-sm" placeholder="Opis materijala">
                                    </td>
                                    <td><input type="text" name="new[jedinica_mere]" class="form-control form-control-sm" placeholder="kom"></td>
                                    <td><input type="text" inputmode="decimal" name="new[proverene_kolicine]" class="form-control form-control-sm localized-number text-end" placeholder="0,00"></td>
                                    <td><input type="date" name="new[datum_isporuke]" class="form-control form-control-sm"></td>
                                    <td><input type="date" name="new[datum_ugovaranja]" class="form-control form-control-sm"></td>
                                    <td>
                                        <select name="new[status]" class="form-select form-select-sm">
                                            <option value="">--</option>
                                            @foreach(['Planirano','U toku','Poruceno','Isporuceno','Otkazano','Podizvodjac ugovoreno'] as $status)
                                                <option value="{{ $status }}">{{ $status }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td><input type="text" name="new[napomena]" class="form-control form-control-sm" placeholder="Napomena…"></td>
                                    <td>
                                        <select name="new[poslovni_partner_id]" class="form-select form-select-sm poslovni-partner-select">
                                            <option value="">-- Odaberi --</option>
                                            @foreach($partners as $partner)
                                                <option value="{{ $partner->id }}"
                                                        data-naziv="{{ $partner->naziv }}"
                                                        data-pib="{{ $partner->pib }}"
                                                        data-pib-oznaka="{{ \App\Models\PoslovniPartner::poreznaOznaka($partner->drzava) }}"
                                                        data-tip="{{ $partner->tip }}">{{ $partner->naziv }}@if($partner->pib) ({{ \App\Models\PoslovniPartner::poreznaOznaka($partner->drzava) }} {{ $partner->pib }})@endif @if($partner->tip) · {{ ucfirst($partner->tip) }} @endif</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="text-muted small">Sačuvaj dugmetom ispod</td>
                                </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mt-3">
                        @if($canModifyCurrent)
                        <button type="submit" class="btn btn-warning btn-outline-dark">
                            <i class="bi bi-save"></i> Sačuvaj izmene
                        </button>
                        @else
                            <span></span>
                        @endif
                        <div class="text-muted small">
                            Prikazano: {{ $plans->count() }} od {{ $plans->total() }}
                        </div>
                    </div>
                </form>

                {{-- Forme za approve/delete (van glavne forme) --}}
                @foreach($plans as $plan)
                    <form id="approve-plan-{{ $plan->id }}"
                          action="{{ route('plan-nabavka.approve', $plan->id) }}"
                          method="POST"
                          class="d-none">
                        @csrf
                    </form>
                    @if(!empty($canDeletePlan) && !empty($isDraft))
                        <form id="delete-plan-{{ $plan->id }}"
                              action="{{ route('plan-nabavka.destroy', $plan->id) }}"
                              method="POST"
                              class="d-none">
                            @csrf
                            @method('DELETE')
                        </form>
                    @endif
                @endforeach

                @php $canPlanOtpremnice = !empty($canManagePlanOtpremnice); @endphp
                @foreach($plans as $plan)
                    <div class="modal fade" id="planOtpremnicaModal{{ $plan->id }}" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-xl">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">
                                        <i class="bi bi-truck"></i> Otpremnice — stavka #{{ $plan->id }}
                                        @if($plan->pozicija_predmera || $plan->pozicija)
                                            <span class="text-muted small">({{ $plan->pozicija_predmera ?: '' }} {{ $plan->pozicija ?: '' }})</span>
                                        @endif
                                    </h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                                </div>
                                <div class="modal-body">
                                    <p class="small text-muted">
                                        Fajlovi se snimaju na <strong>Google Drive</strong> projekta u folder
                                        <code>4.0 Izvođenje/4.06 Nabavka/4.06.01 Plan nabavke/Otpremnice/stavka-{{ $plan->id }}</code>
                                        (ako je Drive povezan).
                                    </p>
                                    @if(($plan->otpremnice ?? collect())->count() > 0)
                                        <h6 class="mb-2">Sačuvane otpremnice</h6>
                                        <div class="table-responsive mb-3">
                                            <table class="table table-sm table-bordered align-middle">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>Br. otpremnice</th>
                                                        <th>Datum</th>
                                                        <th>Dobavljač</th>
                                                        <th>Fajl</th>
                                                        <th>Napomena</th>
                                                        @if($canPlanOtpremnice)
                                                            <th style="min-width:220px;"></th>
                                                        @endif
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($plan->otpremnice as $otp)
                                                        <tr>
                                                            <td>{{ $otp->broj_otpremnice ?? '—' }}</td>
                                                            <td>{{ optional($otp->datum_otpremnice)->format('d.m.Y') ?? '—' }}</td>
                                                            <td>{{ $otp->dobavljac ?? '—' }}</td>
                                                            <td>
                                                                @if($otp->google_file_id)
                                                                    <a href="https://drive.google.com/file/d/{{ $otp->google_file_id }}/view" target="_blank" rel="noopener">{{ $otp->filename }}</a>
                                                                @else
                                                                    {{ $otp->filename ?? '—' }}
                                                                @endif
                                                            </td>
                                                            <td class="small">{{ $otp->napomena ? \Illuminate\Support\Str::limit($otp->napomena, 80) : '—' }}</td>
                                                            @if($canPlanOtpremnice)
                                                                <td>
                                                                    <div class="d-flex flex-column gap-1">
                                                                        <form method="POST" action="{{ route('plan-nabavka.otpremnica.replace', $otp) }}" enctype="multipart/form-data" class="d-inline">
                                                                            @csrf
                                                                            <div class="input-group input-group-sm">
                                                                                <input type="file" name="fajl" class="form-control form-control-sm" required>
                                                                                <button type="submit" class="btn btn-sm btn-outline-secondary">Zameni fajl</button>
                                                                            </div>
                                                                        </form>
                                                                        <form method="POST" action="{{ route('plan-nabavka.otpremnica.destroy', $otp) }}" onsubmit="return confirm('Obrisati otpremnicu?');" class="d-inline">
                                                                            @csrf
                                                                            @method('DELETE')
                                                                            <button type="submit" class="btn btn-sm btn-outline-danger">Obriši</button>
                                                                        </form>
                                                                    </div>
                                                                </td>
                                                            @endif
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    @else
                                        <p class="text-muted small">Još nema otpremnica za ovu stavku.</p>
                                    @endif

                                    @if($canPlanOtpremnice)
                                        <h6 class="mt-2">Dodaj otpremnicu</h6>
                                        <form method="POST" action="{{ route('plan-nabavka.otpremnica.store', $plan) }}" enctype="multipart/form-data">
                                            @csrf
                                            <div class="row g-2">
                                                <div class="col-md-4">
                                                    <label class="form-label small">Br. otpremnice</label>
                                                    <input type="text" name="broj_otpremnice" class="form-control form-control-sm">
                                                </div>
                                                <div class="col-md-4">
                                                    <label class="form-label small">Datum</label>
                                                    <input type="date" name="datum_otpremnice" class="form-control form-control-sm">
                                                </div>
                                                <div class="col-md-4">
                                                    <label class="form-label small">Dobavljač</label>
                                                    <input type="text" name="dobavljac" class="form-control form-control-sm">
                                                </div>
                                            </div>
                                            <div class="row g-2 mt-1">
                                                <div class="col-md-6">
                                                    <label class="form-label small">Napomena</label>
                                                    <input type="text" name="napomena" class="form-control form-control-sm">
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label small">Fajl <span class="text-danger">*</span></label>
                                                    <input type="file" name="fajl" class="form-control form-control-sm" required>
                                                </div>
                                            </div>
                                            <div class="mt-3 text-end">
                                                <button type="submit" class="btn btn-sm btn-warning btn-outline-dark">Sačuvaj otpremnicu</button>
                                            </div>
                                        </form>
                                    @else
                                        <p class="small text-muted mb-0">Dodavanje, zamena i brisanje otpremnica mogu korisnici sa ulogom nabavke, koordinatora projekta ili menadžera dokumentacije.</p>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach

                <div class="mt-3">
                    {!! $plans->appends(request()->only(['verzija','pretraga','status','poslovni_partner_id','datum_isporuke_od','datum_isporuke_do']))->links('pagination.custom') !!}
                </div>
            @else
                <div class="alert alert-info mb-0">
                    <i class="bi bi-info-circle"></i> Nema stavki plana nabavke za izabrane filtere.
                    @if(empty(request('pretraga') ?? request('status') ?? request('poslovni_partner_id')))
                        Uvezi Excel šablon ili dodaj prvu stavku.
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>

@if(!empty($canEditPlan) && empty($versions))
<div class="modal fade" id="firstManualVersionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="POST" action="{{ route('plan-nabavka.manual-version', $project) }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Prva ručna verzija plana nabavke</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">Unesite prvu stavku. Biće kreirana verzija 1 u DRAFT statusu, a zatim možete dodavati ostale stavke u tabeli.</p>
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Br. predmera</label>
                        <input type="text" name="pozicija_predmera" class="form-control" value="{{ old('pozicija_predmera') }}">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label">Grupa radova</label>
                        <input type="text" name="grupa_radova" class="form-control" value="{{ old('grupa_radova') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Jedinica mere</label>
                        <input type="text" name="jedinica_mere" class="form-control" value="{{ old('jedinica_mere') }}">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label">Pozicija / materijal <span class="text-danger">*</span></label>
                        <input type="text" name="pozicija" class="form-control" value="{{ old('pozicija') }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Količina</label>
                        <input type="text" inputmode="decimal" name="proverene_kolicine" class="form-control localized-number" value="{{ old('proverene_kolicine') }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Opis materijala</label>
                        <input type="text" name="opis_materijala" class="form-control" value="{{ old('opis_materijala') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Datum isporuke</label>
                        <input type="date" name="datum_isporuke" class="form-control" value="{{ old('datum_isporuke') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Datum ugovaranja</label>
                        <input type="date" name="datum_ugovaranja" class="form-control" value="{{ old('datum_ugovaranja') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            @foreach(['Planirano','U toku','Poruceno','Isporuceno','Otkazano','Podizvodjac ugovoreno'] as $status)
                                <option value="{{ $status }}" @selected(old('status', 'Planirano') === $status)>{{ $status }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Napomena</label>
                        <textarea name="napomena" class="form-control" rows="2">{{ old('napomena') }}</textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                <button type="submit" class="btn btn-primary">Kreiraj verziju 1</button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- Invoice modal --}}
<div class="modal fade" id="invoiceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form id="invoiceForm" method="POST" enctype="multipart/form-data" class="modal-content">
            @csrf
            <input type="hidden" name="plan_nabavka_id" id="invoice_plan_id" value="">
            <div class="modal-header">
                <h5 class="modal-title">Dodaj račun za stavku</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <label class="form-label small">Iznos</label>
                    <input type="text" name="vrednost" class="form-control" id="invoice_vrednost">
                </div>
                <div class="mb-2">
                    <label class="form-label small">Datum</label>
                    <input type="date" name="datum_izdavanja" class="form-control">
                </div>
                <div class="mb-2">
                    <label class="form-label small">Fajl (PDF)</label>
                    <input type="file" name="file" accept=".pdf,.jpg,.png,.jpeg" class="form-control">
                </div>
                <div class="mb-2">
                    <label class="form-label small">Napomena</label>
                    <textarea name="napomena" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                <button type="submit" class="btn btn-primary">Sačuvaj račun</button>
            </div>
        </form>
    </div>
</div>

<style>
    .partner-filter-select + .select2-container,
    .poslovni-partner-select + .select2-container {
        width: 100% !important;
    }
    .table td, .table th {
        vertical-align: middle;
    }
    tr[id^="nabavka-"]:target {
        background-color: #fff3cd;
    }
    .table .form-control-sm,
    .table .form-select-sm {
        font-size: 0.85rem;
    }
    /* Grupa radova — fiksirana uska kolona */
    .table th.col-grupa-radova,
    .table td.col-grupa-radova {
        max-width: 100px;
        width: 100px;
        white-space: nowrap;
        overflow: hidden;
    }
    .table td.col-grupa-radova .form-control-sm {
        max-width: 100%;
        font-size: 0.78rem;
        padding-left: 0.3rem;
        padding-right: 0.3rem;
    }
    /* Akcije u uskoj traci ispod podataka stavke */
    .table tr.plan-actions-row > td {
        border-top: 0;
        background-color: #fafafa;
    }
    .table tr.plan-actions-row + tr > td {
        border-top: 2px solid #dee2e6;
    }
    .table tr.plan-actions-row .btn {
        padding-top: 0.1rem;
        padding-bottom: 0.1rem;
        font-size: 0.78rem;
    }
    /* Poslovni partner — labela/tag prikaz */
    .pp-row { display: inline-flex; align-items: center; flex-wrap: wrap; gap: 0.35rem; line-height: 1.1; }
    .pp-name { font-weight: 600; }
    .pp-pib  { color: #6c757d; font-size: 0.78rem; }
    .pp-tag {
        display: inline-block;
        padding: 0.12rem 0.45rem;
        font-size: 0.7rem;
        line-height: 1;
        border-radius: 999px;
        font-weight: 600;
        letter-spacing: 0.02em;
        text-transform: uppercase;
        border: 1px solid transparent;
    }
    .pp-tag-dobavljac   { background:#e7f3ff; color:#0a58ca; border-color:#b6daff; }
    .pp-tag-podizvodjac { background:#fff4e6; color:#b35900; border-color:#ffd9a8; }
    .pp-tag-investitor  { background:#e9f7ef; color:#1f7a4a; border-color:#bfe6cf; }
    .pp-tag-projektant  { background:#f3e8ff; color:#5a2c91; border-color:#dcc7f5; }
    .pp-tag-nadzor      { background:#fde2e1; color:#a52a2a; border-color:#f5b5b1; }
    .pp-tag-default     { background:#f1f3f5; color:#495057; border-color:#dee2e6; }
    /* Select2 visina/font da lepo pakuje chip */
    .table .select2-selection--single { min-height: calc(1.5em + 0.5rem + 2px); padding-top: 0.15rem; padding-bottom: 0.15rem; }
    .table .select2-selection__rendered {
        line-height: 1.2 !important;
        padding-top: 0 !important;
        padding-bottom: 0 !important;
        display: flex !important;
        align-items: center !important;
        gap: 0.35rem;
    }
    /* X za uklanjanje partnera — poravnat sa nazivom (vertikalno centriran u istom redu) */
    .table .select2-selection__clear {
        order: 99;          /* na kraj reda, posle imena i tag-a */
        margin-left: auto;  /* gurni X potpuno desno */
        margin-right: 0.25rem;
        align-self: center;
        line-height: 1;
        font-size: 0.95rem;
        color: #6c757d;
        font-weight: 700;
        cursor: pointer;
        padding: 0 0.25rem;
        border-radius: 999px;
    }
    .table .select2-selection__clear:hover { color: #dc3545; background: rgba(220,53,69,0.1); }
    /* Sklanjamo default float i resetujemo poziciju koju Select2 sam dodaje */
    .table .select2-selection__clear { float: none !important; position: static !important; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrfToken = '{{ csrf_token() }}';
    const projectId = '{{ $projectId }}';

    // Select2 (ako je dostupan) za partner selecte sa lepom labelom
    if (window.jQuery && typeof jQuery().select2 === 'function') {
        function escapeHtml(s) {
            return String(s == null ? '' : s)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }
        function tipBadgeClass(tip) {
            switch ((tip || '').toLowerCase()) {
                case 'dobavljac':  return 'pp-tag pp-tag-dobavljac';
                case 'podizvodjac':return 'pp-tag pp-tag-podizvodjac';
                case 'investitor': return 'pp-tag pp-tag-investitor';
                case 'projektant': return 'pp-tag pp-tag-projektant';
                case 'nadzor':     return 'pp-tag pp-tag-nadzor';
                default:           return 'pp-tag pp-tag-default';
            }
        }
        function partnerChipHtml(option, includeMeta) {
            if (!option || !option.id) return option && option.text ? document.createTextNode(option.text) : '';
            var el  = option.element;
            var naziv = (el && el.dataset.naziv) ? el.dataset.naziv : (option.text || '');
            var pib   = el && el.dataset.pib ? el.dataset.pib : '';
            var pibOznaka = el && el.dataset.pibOznaka ? el.dataset.pibOznaka : 'PIB';
            var tip   = el && el.dataset.tip ? el.dataset.tip : '';

            var $row = jQuery('<span class="pp-row"></span>');
            $row.append(
                '<span class="pp-name">' + escapeHtml(naziv) + '</span>'
            );
            if (tip) {
                $row.append(
                    '<span class="' + tipBadgeClass(tip) + '">' +
                        escapeHtml(tip.charAt(0).toUpperCase() + tip.slice(1)) +
                    '</span>'
                );
            }
            if (includeMeta && pib) {
                $row.append(
                    '<span class="pp-pib">' + escapeHtml(pibOznaka) + ' ' + escapeHtml(pib) + '</span>'
                );
            }
            return $row;
        }

        jQuery('.poslovni-partner-select, .partner-filter-select').select2({
            width: 'resolve',
            placeholder: '-- Odaberi --',
            allowClear: true,
            theme: 'bootstrap-5',
            templateResult: function (option) { return partnerChipHtml(option, true); },
            templateSelection: function (option) { return partnerChipHtml(option, false); },
            escapeMarkup: function (m) { return m; }
        });
    }

    // Lokalizovani brojevi: 1.234,56 (RS/EU) <-> 1234.56 (interno)
    function parseLocalizedToPlain(val) {
        if (val === null || val === undefined) return '';
        val = String(val).trim();
        if (val === '') return '';
        val = val.replace(/\u00A0/g, '').replace(/\s/g, '');
        // Obriši hiljaditeljske tačke, zamenjuj zarez tačkom za internu reprezentaciju
        val = val.replace(/\./g, '').replace(/,/g, '.');
        // Dozvoli samo cifre, tačku i minus
        return val.replace(/[^0-9.\-]/g, '');
    }
    function formatNumberRS(n, decimals) {
        if (!isFinite(n)) return '';
        const sign = n < 0 ? '-' : '';
        const abs = Math.abs(n);
        const parts = abs.toFixed(decimals).split('.'); // npr ["1234","56"]
        // ubaci tačke kao hiljaditeljske separatore
        parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        return sign + (parts[1] ? parts[0] + ',' + parts[1] : parts[0]);
    }
    function formatPlainToLocalized(val, decimals) {
        if (val === null || val === undefined || val === '') return '';
        const plain = parseLocalizedToPlain(val);
        if (plain === '' || plain === '-' || plain === '.' || plain === '-.') return val;
        const n = Number(plain);
        if (isNaN(n)) return val;
        return formatNumberRS(n, typeof decimals === 'number' ? decimals : 2);
    }

    // Inicijalno formatiraj sve postojeće vrednosti
    document.querySelectorAll('.localized-number').forEach(function (el) {
        if (el.value && el.value !== '') {
            el.value = formatPlainToLocalized(el.value, 2);
        }
        // Pri fokusu prikaži "sirovi" oblik (sa tačkom umesto zareza, bez hiljaditeljskih)
        el.addEventListener('focus', () => {
            el.value = parseLocalizedToPlain(el.value).replace('.', ',');
        });
        // Dozvoli korisniku da kuca cifre, tačke, zareze i razmake (jezičke tastature)
        el.addEventListener('input', () => {
            const cleaned = el.value.replace(/[^0-9.,\-\s]/g, '');
            if (cleaned !== el.value) el.value = cleaned;
        });
        // Na blur, finalizuj u "1.234,56"
        el.addEventListener('blur', () => {
            if (el.value.trim() === '') return;
            el.value = formatPlainToLocalized(el.value, 2);
        });
    });
    // Polje šaljemo SERVERU u "1.234,56" formatu — backend (PlanNabavkaController)
    // sam detektuje format i normalizuje, pa ovde NIŠTA ne diramo pre submita.
    // (Ranije smo ovde radili parseLocalizedToPlain pa je server duplo normalizovao i
    //  brisao decimalnu tačku — to je dovodilo do dodatnih nula u količini.)

    // Toggle red za novu stavku
    const toggleBtn = document.getElementById('toggleNewPlanRow');
    const newRow = document.getElementById('newPlanRow');
    if (toggleBtn && newRow) {
        toggleBtn.addEventListener('click', function () {
            newRow.classList.toggle('d-none');
            toggleBtn.innerHTML = newRow.classList.contains('d-none')
                ? '<i class="bi bi-plus-lg"></i> Dodaj novu stavku'
                : '<i class="bi bi-dash-lg"></i> Sakrij novi red';
            if (!newRow.classList.contains('d-none')) {
                const first = newRow.querySelector('input, select');
                if (first) first.focus();
            }
        });
    }

    // Verzija prebacivanje
    const verzijaSel = document.getElementById('verzijaSelectPlan');
    if (verzijaSel) {
        verzijaSel.addEventListener('change', function () {
            const params = new URLSearchParams(window.location.search);
            params.set('verzija', this.value);
            window.location.href = @json(route('plan-nabavka.project.show', $projectId)) + '?' + params.toString();
        });
    }

    // Izbor stavki → Pošalji upit (predpopuna materijala sa plan_nabavka_id)
    (function () {
        const countEl = document.getElementById('planNabavkaSelectedCount');
        const sendBtn = document.getElementById('planNabavkaSendUpitBtn');

        function checks() {
            return Array.from(document.querySelectorAll('.js-plan-upit-check'));
        }

        function updateCount() {
            const n = checks().filter(c => c.checked).length;
            if (countEl) countEl.textContent = n + ' izabrano';
        }

        document.addEventListener('change', function (e) {
            if (e.target && e.target.classList && e.target.classList.contains('js-plan-upit-check')) {
                updateCount();
            }
        });

        if (sendBtn) {
            sendBtn.addEventListener('click', function () {
                const ids = checks().filter(c => c.checked).map(c => c.value);
                if (!ids.length) {
                    alert('Izaberite bar jednu stavku plana nabavke.');
                    return;
                }
                const base = sendBtn.getAttribute('data-url');
                if (!base) return;
                const url = new URL(base, window.location.origin);
                ids.forEach(id => url.searchParams.append('plan_nabavka_ids[]', id));
                window.location.href = url.toString();
            });
        }

        updateCount();
    })();

    // Invoice modal
    const invoiceModalEl = document.getElementById('invoiceModal');
    let invoiceModal;
    if (invoiceModalEl) invoiceModal = new bootstrap.Modal(invoiceModalEl);
    window.openInvoiceModal = function (planId) {
        document.getElementById('invoice_plan_id').value = planId;
        if (invoiceModal) invoiceModal.show();
    };
    const invoiceForm = document.getElementById('invoiceForm');
    if (invoiceForm) {
        invoiceForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const fd = new FormData(invoiceForm);
            fetch("{{ url('/situacija-izlazna') }}/" + projectId, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken },
                body: fd
            }).then(r => {
                if (!r.ok) throw new Error('Greška pri dodavanju računa');
                return r.json().catch(() => null);
            }).then(() => {
                if (invoiceModal) invoiceModal.hide();
                alert('Račun dodat.');
            }).catch(err => {
                console.error(err);
                alert('Greška pri dodavanju računa.');
            });
        });
    }
});
</script>

@include('nabavke.partials.generate-plan-nabavka-modal', ['project' => $project])

@endsection
