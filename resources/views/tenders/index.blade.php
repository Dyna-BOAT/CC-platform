@extends('layouts.app')
@include('layouts.navigation')

@section('content')

@if(auth()->user()->hasAnyRole(['admin','superadmin']))
<div class="{{ ($uiMenuTemplateCode ?? 'level_2') === 'level_2' ? 'container-fluid ui-level2-list-page' : 'container' }} pt-3 mb-3">
    <button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#googleSettingsModal">
        <small>Google Disk</small>
    </button>
</div>

{{-- Google Disk Modal --}}
<div class="modal fade" id="googleSettingsModal" tabindex="-1" aria-labelledby="googleSettingsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-light">
                <h5 class="modal-title" id="googleSettingsModalLabel">Google podešavanja – CONFIG</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <form method="POST" action="{{ route('google.tender', 1) }}" class="mb-3">
                    @csrf
                    <button type="submit" class="btn btn-warning btn-sm">🔄 Osveži Refresh Token</button>
                </form>

                @if($config)
                <form method="POST" action="{{ route('tenders.update', $config) }}">
                    @csrf
                    @method('PUT')
                    <div class="mb-3">
                        <label class="form-label">Client ID</label>
                        <input type="text" name="google_client_id" class="form-control" value="{{ $config->google_client_id ?? '' }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Client Secret</label>
                        <input type="text" name="google_client_secret" class="form-control" value="{{ $config->google_client_secret ?? '' }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Refresh Token</label>
                        <input type="text" name="google_refresh_token" class="form-control" value="{{ $config->google_refresh_token ?? '' }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Folder ID</label>
                        <input type="text" name="google_folder_id" class="form-control" value="{{ $config->google_folder_id ?? '' }}">
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                        <button type="submit" class="btn btn-warning btn-outline-dark">Sačuvaj</button>
                    </div>
                </form>
                @else
                <div class="alert alert-info mb-0">
                    Google Disk još nije podešen (nema CONFIG zapis). Za demo Faze 2 to nije potrebno — kreiraj tender dugmetom „Upiši tender“ i preskoči dokumentaciju.
                </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endif

{{-- Dodavanje novog tendera --}}
<div class="modal fade" id="createProjectModal" tabindex="-1" aria-labelledby="createProjectModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-light">
                <h5 class="modal-title">Dodaj novi tender</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="{{ route('tenders.store') }}" id="createTenderForm">
                @csrf
                <div class="modal-body">
                    <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Naziv tendera</label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Investitor</label>
                        <input type="text" name="investitor" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Projektant</label>
                        <input type="text" name="projektant" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Vrsta projekta</label>
                        <input type="text" name="vrsta_projekta" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Prioritet tendera</label>
                        <select name="prioritet_tendera" class="form-select">
                            @foreach(['Nizak', 'Srednji', 'Visok'] as $prioritet)
                            <option value="{{ $prioritet }}">{{ $prioritet }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Tip objekta</label>
                        <input type="text" name="tip_objekta" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Država</label>
                        <input type="text" name="drzava" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Grad</label>
                        <input type="text" name="grad" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Adresa</label>
                        <input type="text" name="adresa" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Način tenderisanja</label>
                        <select name="nacin_tenderisanja" class="form-select">
                            @include('tenders.partials.nacin_tenderisanja_options', ['selectedNacinTenderisanja' => old('nacin_tenderisanja')])
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Način obračuna</label>
                        <select name="nacin_obracuna" class="form-select">
                            @include('tenders.partials.nacin_obracuna_options', ['selectedNacinObracuna' => old('nacin_obracuna')])
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Rok za predavanje</label>
                        <input type="date" name="rok_za_predaju" class="form-control">
                        <small class="form-text text-muted">Do kada se očekuje da dokumentacija bude predata.</small>
                    </div>
                    @include('tenders.partials.sektori-multiselect', [
                        'selectedSektori' => old('sektori', []),
                        'applyCreatorDefaultWhenEmpty' => true,
                    ])
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                    @if(auth()->user()->hasAnyRole([
                        'admin','superadmin',
                        'Direktor','Izvrsni direktor','Tehnicki direktor','Operativni',
                        'Rukovodilac službe tehnicke pripreme','Rukovodilac sluzbe tehnicke pripreme',
                        'Referent tehnicke pripreme','Referent tehničke pripreme',
                        'Rukovodilac službe nabavke','Rukovodilac sluzbe nabavke',
                        'Rukovodilac projektnog biroa','Rukovodilac sektora projektovanja','Rukovodilac sektora za MEP','Rukovodilac sektora MEP','Rukovodilac pravne službe',
                        'Koordinator projekta',
                        'Istraživanje i razvoj'
                    ]))
                    <button type="submit" class="btn btn-warning btn-outline-dark" id="createTenderSubmitBtn">Sačuvaj tender</button>
                    @endif
                </div>
            </form>
            <script>
            (function () {
                const form = document.getElementById('createTenderForm');
                const btn = document.getElementById('createTenderSubmitBtn');
                if (!form || !btn) return;
                form.addEventListener('submit', function () {
                    if (btn.disabled) return;
                    btn.disabled = true;
                    btn.innerText = 'Čuvam…';
                });
            })();
            </script>
        </div>
    </div>
</div>

{{-- Lista tendera --}}
<div class="{{ ($uiMenuTemplateCode ?? 'level_2') === 'level_2' ? 'container-fluid ui-level2-list-page' : 'container' }}">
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
    <div class="tender-list-toolbar mb-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
            <div>
                <h3 class="mb-1"><i class="bi bi-folder2-open me-2"></i>Lista tendera</h3>
                <div class="text-muted small">Pregled, dokumentacija, ponude i upravljanje tenderima</div>
            </div>
            @if(auth()->user()->hasAnyRole([
                'admin','superadmin',
                'Direktor','Izvrsni direktor','Tehnicki direktor','Operativni',
                'Rukovodilac službe tehnicke pripreme','Rukovodilac sluzbe tehnicke pripreme',
                'Referent tehnicke pripreme','Referent tehničke pripreme',
                'Rukovodilac službe nabavke','Rukovodilac sluzbe nabavke',
                'Rukovodilac projektnog biroa','Rukovodilac sektora projektovanja','Rukovodilac sektora za MEP','Rukovodilac sektora MEP','Rukovodilac pravne službe',
                'Istraživanje i razvoj'
            ]) || \App\Support\TenderProcessAccess::canManageProcess(auth()->user()))
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createProjectModal">
                    <i class="bi bi-plus-lg me-1"></i> Upiši tender
                </button>
            @endif
        </div>
        <form method="GET" action="{{ route('tenders.index') }}" class="row g-2 align-items-end mb-0">
            <div class="col-sm-6 col-lg-3">
                <label for="statusFilter" class="form-label small fw-semibold">Status</label>
                <select name="statusFilter" id="statusFilter" class="form-select">
                    <option value="">-- Svi tenderi --</option>
                    @foreach(['Aktivan','Odustali','Dobijen','Odbijen','Otkazan','Zamrznut'] as $status)
                    <option value="{{ $status }}" {{ ($statusFilter ?? '') == $status ? 'selected' : '' }}>{{ $status }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-6 col-lg-3">
                <label for="sortBy" class="form-label small fw-semibold">Sortiraj prema</label>
                <select name="sortBy" id="sortBy" class="form-select">
                    @php
                        $sortBy = $sortBy ?? 'rok_za_predaju';
                        $sortDir = $sortDir ?? 'desc';
                    @endphp
                    <option value="rok_za_predaju" {{ $sortBy === 'rok_za_predaju' ? 'selected' : '' }}>Rok za predaju</option>
                    <option value="prioritet" {{ $sortBy === 'prioritet' ? 'selected' : '' }}>Prioritet</option>
                    <option value="status" {{ $sortBy === 'status' ? 'selected' : '' }}>Status</option>
                    <option value="name" {{ $sortBy === 'name' ? 'selected' : '' }}>Naziv</option>
                </select>
            </div>
            <div class="col-sm-6 col-lg-3">
                <label for="sortDir" class="form-label small fw-semibold">Redosled</label>
                <select name="sortDir" id="sortDir" class="form-select">
                    <option value="desc" {{ $sortDir === 'desc' ? 'selected' : '' }}>Opadajuće</option>
                    <option value="asc" {{ $sortDir === 'asc' ? 'selected' : '' }}>Rastuće</option>
                </select>
            </div>
            <div class="col-sm-6 col-lg-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-grow-1"><i class="bi bi-funnel me-1"></i> Primeni</button>
                @if(request()->hasAny(['statusFilter', 'sortBy', 'sortDir']))
                    <a href="{{ route('tenders.index') }}" class="btn btn-outline-secondary"><i class="bi bi-x-lg"></i></a>
                @endif
            </div>
        </form>
    </div>

    <div class="accordion" id="accordionTender">
        @forelse($tenders as $tender)
        <div class="accordion-item tender-card mb-3">
            <h2 class="accordion-header" id="heading{{ $tender->id }}">
                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse{{ $tender->id }}" aria-expanded="false">
                    <span class="d-flex flex-column align-items-start gap-1 w-100 me-2">
                        <span class="fw-bold fs-6">{{ $tender->name }}</span>
                        <span class="small text-muted">
                            @if($tender->investitor)<i class="bi bi-building me-1"></i>{{ $tender->investitor }}@endif
                            @if($tender->grad)<span class="mx-1">·</span><i class="bi bi-geo-alt me-1"></i>{{ $tender->grad }}@endif
                        </span>
                        @php
                            $prioritet = trim((string) ($tender->prioritet_tendera ?? ''));
                            $prioritetLower = mb_strtolower($prioritet);
                            $prioritetClass = 'bg-secondary';
                            if ($prioritetLower === 'visok') {
                                $prioritetClass = 'bg-danger';
                            } elseif ($prioritetLower === 'srednji') {
                                $prioritetClass = 'bg-warning text-dark';
                            } elseif ($prioritetLower === 'nizak') {
                                $prioritetClass = 'bg-success';
                            }
                            $statusValue = trim((string) ($tender->status ?? ''));
                            $statusClass = 'bg-secondary';
                            if ($statusValue === 'Aktivan') {
                                $statusClass = 'bg-primary';
                            } elseif ($statusValue === 'Zamrznut') {
                                $statusClass = 'bg-dark';
                            } elseif ($statusValue === 'Dobijen') {
                                $statusClass = 'bg-success';
                            } elseif ($statusValue === 'Odbijen') {
                                $statusClass = 'bg-danger';
                            } elseif ($statusValue === 'Otkazan') {
                                $statusClass = 'bg-warning text-dark';
                            } elseif ($statusValue === 'Odustali') {
                                $statusClass = 'bg-secondary';
                            }
                        @endphp
                        <span class="d-flex flex-wrap align-items-center gap-2">
                            @if($prioritet !== '')
                                <span class="badge {{ $prioritetClass }}">{{ $prioritet }}</span>
                            @endif
                            @if($statusValue !== '')
                                <span class="badge {{ $statusClass }}">{{ $statusValue }}</span>
                            @endif
                            @if($tender->rok_za_predaju)
                                <span class="badge bg-light text-dark border">{{ $tender->rok_za_predaju->format('d.m.Y') }}</span>
                            @endif
                        </span>
                    </span>
                </button>
            </h2>
            <div id="collapse{{ $tender->id }}" class="accordion-collapse collapse" aria-labelledby="heading{{ $tender->id }}" data-bs-parent="#accordionTender">
                <div class="accordion-body">
                    <div class="row g-3">
                        <div class="col-lg-7">
                            <div class="tender-detail-panel">
                            <table class="table table-sm mb-0 tender-detail-table">
                                <tr>
                                    <td><strong>Način obračuna:</strong></td>
                                    <td>
                                        @php
                                            $nacinObracunaLabels = [
                                                'jedinica mere' => 'Jedinica mere',
                                                'ključ u ruke' => 'Ključ u ruke',
                                                'kljuć u ruke' => 'Ključ u ruke',
                                                'open book' => 'Open book',
                                            ];
                                        @endphp
                                        {{ $nacinObracunaLabels[$tender->nacin_obracuna] ?? ucfirst((string) $tender->nacin_obracuna) }}
                                    </td>
                                </tr>
                                <tr>
                                    <td><strong>Način tenderisanja:</strong></td>
                                    <td>{{ $tender->nacin_tenderisanja }}</td>
                                </tr>
                                <tr>
                                    <td><strong>Sektori:</strong></td>
                                    <td>{{ $tender->sektoriLabel() }}</td>
                                </tr>
                                <tr>
                                    <td><strong>Investitor:</strong></td>
                                    <td>{{ $tender->investitor }}</td>
                                </tr>
                                <tr>
                                    <td><strong>Projektant:</strong></td>
                                    <td>{{ $tender->projektant }}</td>
                                </tr>
                                <tr>
                                    <td><strong>Rok za predaju:</strong></td>
                                    <td>{{ $tender->rok_za_predaju?->format('d.m.Y') ?? '—' }}</td>
                                </tr>
                                <tr>
                                    <td><strong>Kreirao:</strong></td>
                                    <td>
                                        @if($tender->creator)
                                            {{ $tender->creator->name }}
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                                <tr>
                                    <td><strong>Vrsta projekta:</strong></td>
                                    <td>{{ $tender->vrsta_projekta }}</td>
                                </tr>
                                <tr>
                                    <td><strong>Prioritet tendera:</strong></td>
                                    <td>
                                        @php
                                            $prioritet = trim((string) ($tender->prioritet_tendera ?? ''));
                                            $prioritetLower = mb_strtolower($prioritet);
                                            $prioritetClass = 'bg-secondary';
                                            if ($prioritetLower === 'visok') {
                                                $prioritetClass = 'bg-danger';
                                            } elseif ($prioritetLower === 'srednji') {
                                                $prioritetClass = 'bg-warning text-dark';
                                            } elseif ($prioritetLower === 'nizak') {
                                                $prioritetClass = 'bg-success';
                                            }
                                        @endphp
                                        @if($prioritet !== '')
                                            <span class="badge {{ $prioritetClass }}">{{ $prioritet }}</span>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                                <tr>
                                    <td><strong>Tip objekta:</strong></td>
                                    <td>{{ $tender->tip_objekta }}</td>
                                </tr>
                                <tr>
                                    <td><strong>Država:</strong></td>
                                    <td>{{ $tender->drzava }}</td>
                                </tr>
                                <tr>
                                    <td><strong>Grad:</strong></td>
                                    <td>{{ $tender->grad }}</td>
                                </tr>
                                <tr>
                                    <td><strong>Adresa:</strong></td>
                                    <td>{{ $tender->adresa }}</td>
                                </tr>
                                <tr>
                                    <td><strong>Status:</strong></td>
                                    <td>{{ ucfirst($tender->status) }}</td>
                                </tr>
                            </table>
                            </div>
                        </div>

                        <div class="col-lg-5">
                            <div class="tender-team-panel mb-3">
                                <div class="fw-semibold mb-2"><i class="bi bi-people me-1"></i> Članovi tima</div>
                                <div class="d-flex flex-wrap gap-2">
                                    @forelse($tender->teamMembers as $member)
                                        <span class="tender-team-member" title="{{ $member->email }}">
                                            <i class="bi bi-person-circle"></i> {{ $member->name }}
                                        </span>
                                    @empty
                                        <span class="small text-muted">Tim još nije dodat.</span>
                                    @endforelse
                                </div>
                            </div>

                            <div class="tender-actions">
                                @if(\App\Support\TenderTeamAccess::canReviewIncomingDocumentation(auth()->user(), $tender))
                                    <a href="{{ route('tender.folder', ['tender' => $tender, 'path' => 'Tenderi/'.$tender->name]) }}" class="btn btn-outline-primary">
                                        <i class="bi bi-folder2-open"></i><span>Tenderska dokumentacija</span>
                                    </a>
                                    <a href="{{ route('tenders.analiza-dokumentacije', $tender) }}" class="btn btn-outline-primary">
                                        <i class="bi bi-stars"></i><span>AI analiza dokumentacije</span>
                                    </a>
                                @endif
                                @if(\App\Support\TenderTeamAccess::canManageDocsAndOffersUi(auth()->user(), $tender))
                                    <a href="{{ route('offer-comparison.index', ['tender_id' => $tender->id]) }}" class="btn btn-outline-primary tender-offer-analysis-action">
                                        <i class="bi bi-clipboard2-data"></i><span>Analiza i izrada izlazne ponude</span>
                                    </a>
                                @elseif(\App\Support\TenderTeamAccess::canUseTechnicalOfferAnalysis(auth()->user(), $tender))
                                    <a href="{{ route('offer-comparison.index', ['tender_id' => $tender->id]) }}" class="btn btn-outline-primary tender-offer-analysis-action">
                                        <i class="bi bi-clipboard2-data"></i><span>Analiza i izrada izlazne ponude</span>
                                    </a>
                                @endif
                                @if(\App\Support\TenderTeamAccess::canManageDocsAndOffersUi(auth()->user(), $tender))
                                    <a href="{{ route('tender-ponuda', $tender) }}" class="btn btn-outline-primary">
                                        <i class="bi bi-send-check"></i><span>Izlazne ponude</span>
                                    </a>
                                @endif
                                @if(\App\Support\TenderTeamAccess::userInTenderTeam(auth()->user(), $tender)
                                    && ! \App\Support\TenderTeamAccess::canManageDocsAndOffersUi(auth()->user(), $tender)
                                    && ! \App\Support\TenderTeamAccess::hasDocumentationOnlyAccess(auth()->user(), $tender))
                                    <a href="{{ route('offer-comparison.index', ['tender_id' => $tender->id]) }}" class="btn btn-outline-primary">
                                        <i class="bi bi-clock-history"></i><span>Log pripreme</span>
                                    </a>
                                @endif
                                @if(\App\Support\TenderTeamAccess::canManageUpitiUi(auth()->user(), $tender) || \App\Support\TenderTeamAccess::canManageDocsAndOffersUi(auth()->user(), $tender) || \App\Support\TenderTeamAccess::userInTenderTeam(auth()->user(), $tender) || \App\Support\TenderTeamAccess::canManageTenderUi(auth()->user(), $tender))
                                    <a href="{{ route('tenders.communication', $tender) }}" class="btn btn-outline-success">
                                        <i class="bi bi-envelope"></i><span>Komunikacija</span>
                                    </a>
                                @endif
                                @if(\App\Support\TenderTeamAccess::canManageUpitiUi(auth()->user(), $tender))
                                    <a href="{{ route('sendUpitPage', $tender) }}" class="btn btn-outline-success">
                                        <i class="bi bi-envelope-plus"></i><span>Pošalji upite</span>
                                    </a>
                                @endif
                                @if(\App\Support\TenderTeamAccess::canManageUpitiUi(auth()->user(), $tender)
                                    || \App\Support\TenderTeamAccess::canReviewIncomingDocumentation(auth()->user(), $tender))
                                    <a href="{{ route('lista-upita-ponuda', $tender) }}" class="btn btn-outline-success">
                                        <i class="bi bi-list-check"></i><span>Lista upita i ponuda</span>
                                    </a>
                                @endif
                                @if(\App\Support\TenderTeamAccess::canEditTenderTeam(auth()->user(), $tender))
                                    <button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#addOnPlanCommunicationModal{{ $tender->id }}">
                                        <i class="bi bi-people-fill"></i><span>Tim za dokumentaciju</span>
                                    </button>
                                @endif
                                @if(\App\Support\TenderTeamAccess::canManageTenderUi(auth()->user(), $tender))
                                    <button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editTenderModal{{ $tender->id }}">
                                        <i class="bi bi-pencil-square"></i><span>Izmeni tender</span>
                                    </button>
                                    @if($tender->zavodni_broj == null)
                                        <button class="btn btn-primary tender-project-action" data-bs-toggle="modal" data-bs-target="#addOnProjectListModal{{ $tender->id }}">
                                            <i class="bi bi-building-add"></i><span>Dodaj u aktivne projekte</span>
                                        </button>
                                    @else
                                        <a href="{{ route('projects.index') }}" class="btn btn-secondary tender-project-action">
                                            <i class="bi bi-buildings"></i><span>Pogledaj aktivni projekat</span>
                                        </a>
                                    @endif
                                @endif
                                @if(\App\Support\TenderTeamAccess::canDeleteTenderUi(auth()->user(), $tender))
                                    <form method="POST" action="{{ route('tenders.destroy', $tender) }}" class="tender-delete-action" onsubmit="return confirm('Da li ste sigurni da želite da obrišete tender „{{ $tender->name }}”? Ova radnja se ne može poništiti.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger w-100">
                                            <i class="bi bi-trash"></i><span>Obriši tender</span>
                                        </button>
                                    </form>
                                @endif
                                @if(auth()->user()?->hasRole('superadmin') && $tender->name !== 'CONFIG')
                                    <form method="POST" action="{{ route('tenders.purge', $tender) }}" class="tender-delete-action" onsubmit="return confirm('Obrisati SVE za tender „{{ $tender->name }}”? Skida se tender, folder na Drive-u, lista upita i ponuda sa dokumentima i analiza ponuda. Aktivni projekat ostaje, bez veze ka tenderu. Ovo se ne može poništiti.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger w-100">
                                            <i class="bi bi-trash"></i><span>Obriši sve za tender</span>
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </div>
                    @include('tenders.partials.tep0-form', ['tender' => $tender])
                </div>
            </div>
        </div>

        {{-- Modali za izmenu tendera i tim --}}
        @include('tenders.modals.edit', ['tender' => $tender])
        @include('tenders.modals.team', ['tender' => $tender])
 <!-- Modal za dodavanje na listu Projekata -->
        <div class="modal fade" id="addOnProjectListModal{{ $tender->id }}" tabindex="-1" aria-labelledby="addOnProjectListModal{{ $tender->id }}" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="editProjectModalLabel{{ $tender->id }}">Dodaj tender <b>{{ $tender->name }}</b> na listu aktivnih Projekata</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                    </div>
                    <form method="POST" action="{{ route('projects.store') }}">
                        @csrf
                        <div class="modal-body">
                            <div class="mb-3">
                                <label class="form-label">Upisi zavodni broj</label>
                                <input type="text" name="zavodni_broj" class="form-control" value="" required>
                                <input type="text" name="tender_name" class="form-control" value="{{ $tender->name }}" hidden>
                                <input type="text" name="tender_id" class="form-control" value="{{ $tender->id }}" hidden>
                            </div>
                            <input type="text" name="investitor" class="form-control" value="{{ $tender->investitor }}" hidden>
                            <input type="text" name="projektant" class="form-control" value="{{ $tender->projektant }}" hidden>
                            <input type="text" name="vrsta_projekta" class="form-control" value="{{ $tender->vrsta_projekta }}" hidden>
                            <input type="text" name="prioritet_tendera" class="form-control" value="{{ $tender->prioritet_tendera }}" hidden>
                            <input type="text" name="tip_objekta" class="form-control" value="{{ $tender->tip_objekta }}" hidden>
                            <input type="text" name="drzava" class="form-control" value="{{ $tender->drzava }}" hidden>
                            <input type="text" name="grad" class="form-control" value="{{ $tender->grad }}" hidden>
                            <input type="text" name="adresa" class="form-control" value="{{ $tender->adresa ?? '' }}" hidden>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                            <button type="submit" class="btn btn-primary">Sačuvaj izmene</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        @empty
            <div class="text-center bg-white border rounded-3 py-5 text-muted">
                <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                Nema tendera za izabrane kriterijume.
            </div>
        @endforelse
    </div>
</div>

@push('scripts')
<script>
    document.addEventListener("DOMContentLoaded", function() {
        const timId = new URLSearchParams(window.location.search).get("tim");
        const samoClan = new URLSearchParams(window.location.search).get("clan") === "1";
        if (timId && window.bootstrap) {
            const collapse = document.getElementById("collapse" + timId);
            if (collapse) {
                window.bootstrap.Collapse.getOrCreateInstance(collapse, { toggle: false }).show();
                collapse.scrollIntoView({ block: "start" });
            }
            const teamBtn = document.querySelector('[data-bs-target="#addOnPlanCommunicationModal' + timId + '"]');
            const modalEl = document.getElementById("addOnPlanCommunicationModal" + timId);
            if (!samoClan && teamBtn && modalEl) {
                window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }
        }
        document.querySelectorAll("input.userSearch").forEach(input => {
            const picker = input.closest(".js-tender-team-picker") || input.parentNode;
            const results = picker.querySelector(".js-user-search-results") || (() => {
                const ul = document.createElement("ul");
                ul.className = "list-group position-absolute mt-1 w-100 js-user-search-results";
                picker.appendChild(ul);
                return ul;
            })();
            picker.style.position = "relative";

            let selectedUsersContainer = picker.querySelector(".js-selected-users");
            if (!selectedUsersContainer) {
                selectedUsersContainer = document.createElement("div");
                selectedUsersContainer.className = "mt-2 d-flex flex-wrap gap-2 js-selected-users";
                picker.appendChild(selectedUsersContainer);
            }

            let selectedUsers = [];
            try {
                const existingMembers = input.dataset.existing ? JSON.parse(input.dataset.existing) : [];
                existingMembers.forEach(user => {
                    if (user && user.id) selectedUsers.push(user);
                });
            } catch (e) {
                console.error(e);
            }

            function renderSelectedUsers() {
                selectedUsersContainer.innerHTML = "";
                selectedUsers.forEach(user => {
                    const tag = document.createElement("span");
                    tag.className = "btn bg-warning btn-outline-dark d-flex align-items-center gap-1";
                    tag.style.padding = "0.5em 0.75em";
                    tag.style.fontSize = "0.9em";
                    const label = document.createElement("span");
                    label.textContent = (user.name || "") + (user.email ? " | " + user.email : "");
                    const btn = document.createElement("button");
                    btn.type = "button";
                    btn.className = "btn-close btn-sm ms-1";
                    btn.style.fontSize = "0.6em";
                    btn.setAttribute("aria-label", "Ukloni");
                    btn.addEventListener("click", (e) => {
                        e.preventDefault();
                        e.stopPropagation();
                        selectedUsers = selectedUsers.filter(u => String(u.id) !== String(user.id));
                        renderSelectedUsers();
                    });
                    tag.appendChild(label);
                    tag.appendChild(btn);
                    selectedUsersContainer.appendChild(tag);
                });
                updateHiddenInput();
            }

            function updateHiddenInput() {
                picker.querySelectorAll("input[name='selected_users[]']").forEach(el => el.remove());
                selectedUsers.forEach(u => {
                    const hidden = document.createElement("input");
                    hidden.type = "hidden";
                    hidden.name = "selected_users[]";
                    hidden.value = u.id;
                    picker.appendChild(hidden);
                });
            }

            renderSelectedUsers();

            input.addEventListener("input", function() {
                const query = input.value.trim();
                results.innerHTML = "";
                if (query.length < 2) return;

                fetch(`/users/search?q=${encodeURIComponent(query)}`)
                    .then(res => res.json())
                    .then(data => {
                        results.innerHTML = "";
                        if (!data.length) {
                            results.innerHTML = "<li class='list-group-item'>Nema rezultata</li>";
                            return;
                        }
                        data.forEach(user => {
                            const li = document.createElement("li");
                            li.className = "list-group-item list-group-item-action";
                            li.textContent = `${user.name} (${user.email})`;
                            li.addEventListener("click", () => {
                                if (!selectedUsers.find(u => String(u.id) === String(user.id))) {
                                    selectedUsers.push({
                                        id: user.id,
                                        name: user.name,
                                        email: user.email
                                    });
                                    renderSelectedUsers();
                                }
                                input.value = "";
                                results.innerHTML = "";
                            });
                            results.appendChild(li);
                        });
                    })
                    .catch(err => console.error(err));
            });
        });
    });
</script>
<style>
    .tender-list-toolbar{background:#fff;border:1px solid #dbe4ec;border-radius:12px;padding:1.15rem;box-shadow:0 3px 14px #18354f12}
    .tender-card{border:1px solid #d7e0e8!important;border-radius:12px!important;overflow:hidden}
    .tender-card .accordion-button{padding:1rem 1.15rem;background:#fff}
    .tender-card .accordion-button:not(.collapsed){background:#e5edf3;color:#263b4d}
    .tender-card .accordion-body{background:#f8fafc;padding:1.15rem}
    .tender-detail-panel,.tender-team-panel{background:#fff;border:1px solid #dbe4ec;border-radius:10px;padding:.85rem}
    .tender-detail-table td{padding:.45rem .55rem!important;width:auto!important;border-bottom:1px solid #edf1f4}
    .tender-detail-table tr:last-child td{border-bottom:0}
    .tender-detail-table td:first-child{width:42%;color:#536a7d}
    .tender-team-member{display:inline-flex;align-items:center;gap:.35rem;background:#e5edf3;color:#263b4d;border-radius:999px;padding:.35rem .65rem;font-size:.82rem}
    .tender-actions{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.5rem}
    .tender-actions .btn{display:flex;align-items:center;justify-content:flex-start;gap:.5rem;text-align:left;font-size:.85rem;padding:.55rem .65rem}
    .tender-actions .btn .bi{flex:0 0 1rem}
    .tender-offer-analysis-action,.tender-project-action,.tender-delete-action{grid-column:1/-1}
    @media(max-width:767.98px){
        .tender-list-toolbar{padding:.85rem}
        .tender-card .accordion-body{padding:.75rem}
        .tender-actions{grid-template-columns:1fr}
        .tender-offer-analysis-action,.tender-project-action,.tender-delete-action{grid-column:auto}
    }
</style>
@endpush

@endsection