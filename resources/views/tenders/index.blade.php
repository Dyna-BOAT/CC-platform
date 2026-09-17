@extends('layouts.app')
@include('layouts.navigation')

@section('content')

@if(auth()->user()->hasAnyRole(['admin','superadmin']))
<div class="{{ ($uiMenuTemplateCode ?? 'template_1') === 'level_2' ? 'container-fluid ui-level2-list-page' : 'container' }} pt-3 mb-3">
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

                <form method="POST" action="{{ route('tenders.update', 1) }}">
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
            <form method="POST" action="{{ route('tenders.store') }}">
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
                        'Referent tehnicke pripreme',
                        'Rukovodilac službe nabavke','Rukovodilac sluzbe nabavke',
                        'Rukovodilac projektnog biroa','Rukovodilac sektora projektovanja','Rukovodilac pravne službe',
                        'Koordinator projekta',
                        'Istraživanje i razvoj'
                    ]))
                    <button type="submit" class="btn btn-warning btn-outline-dark">Sačuvaj tender</button>
                    @endif
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Lista tendera --}}
<div class="{{ ($uiMenuTemplateCode ?? 'template_1') === 'level_2' ? 'container-fluid ui-level2-list-page' : 'container' }}">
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
    <div class="row align-items-center mb-3">
        <div class="col d-flex align-items-center gap-2">
            <h5 class="mb-0">Lista tendera</h5>
            @if(auth()->user()->hasAnyRole([
                'admin','superadmin',
                'Direktor','Izvrsni direktor','Tehnicki direktor','Operativni',
                'Rukovodilac službe tehnicke pripreme','Rukovodilac sluzbe tehnicke pripreme',
                'Referent tehnicke pripreme',
                'Rukovodilac službe nabavke','Rukovodilac sluzbe nabavke',
                'Rukovodilac projektnog biroa','Rukovodilac sektora projektovanja','Rukovodilac pravne službe',
                'Istraživanje i razvoj'
            ]) || \App\Support\TenderProcessAccess::canManageProcess(auth()->user()))
                <button class="btn btn-warning btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#createProjectModal">
                    <small>+ Upiši tender</small>
                </button>
            @endif
        </div>
        <div class="col-auto ms-auto">
            <form method="GET" action="{{ route('tenders.index') }}" class="d-flex flex-wrap align-items-center justify-content-end gap-2 mb-0">
                <label for="statusFilter" class="form-label mb-0">Status:</label>
                <select name="statusFilter" id="statusFilter" class="form-select form-select-sm" style="width: 150px;">
                    <option value="">-- Svi tenderi --</option>
                    @foreach(['Aktivan','Odustali','Dobijen','Odbijen','Otkazan','Zamrznut'] as $status)
                    <option value="{{ $status }}" {{ ($statusFilter ?? '') == $status ? 'selected' : '' }}>{{ $status }}</option>
                    @endforeach
                </select>
                <label for="sortBy" class="form-label mb-0">Sortiraj:</label>
                <select name="sortBy" id="sortBy" class="form-select form-select-sm" style="width: 150px;">
                    @php
                        $sortBy = $sortBy ?? 'rok_za_predaju';
                        $sortDir = $sortDir ?? 'desc';
                    @endphp
                    <option value="rok_za_predaju" {{ $sortBy === 'rok_za_predaju' ? 'selected' : '' }}>Rok za predaju</option>
                    <option value="prioritet" {{ $sortBy === 'prioritet' ? 'selected' : '' }}>Prioritet</option>
                    <option value="status" {{ $sortBy === 'status' ? 'selected' : '' }}>Status</option>
                    <option value="name" {{ $sortBy === 'name' ? 'selected' : '' }}>Naziv</option>
                </select>
                <select name="sortDir" id="sortDir" class="form-select form-select-sm" style="width: 130px;">
                    <option value="desc" {{ $sortDir === 'desc' ? 'selected' : '' }}>Opadajuće</option>
                    <option value="asc" {{ $sortDir === 'asc' ? 'selected' : '' }}>Rastuće</option>
                </select>
                <button type="submit" class="btn btn-warning btn-outline-dark btn-sm"><small>Primeni</small></button>
            </form>
        </div>
    </div>

    <div class="accordion" id="accordionTender">
        @foreach($tenders as $tender)
        <div class="accordion-item mb-3">
            <h2 class="accordion-header" id="heading{{ $tender->id }}">
                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapse{{ $tender->id }}" aria-expanded="false">
                    <span class="d-flex flex-column align-items-start gap-1 w-100 me-2">
                        <span class="fw-semibold">{{ $tender->name }}</span>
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
                        <div class="col-md-6">
                            <table class="table table-bordered table-sm mb-0">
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

                        <div class="col-md-3">
                            <label>Članovi tima:</label>
                            @foreach($tender->teamMembers as $member)
                            <div class="small mb-1">{{ $member->name }} | {{ $member->email }}</div>
                            @endforeach
                        </div>

                        <div class="col-md-3 d-flex flex-column gap-1">
                            @if(\App\Support\TenderTeamAccess::canManageTenderUi(auth()->user(), $tender))
                            <button class="btn btn-light btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#addOnPlanCommunicationModal{{ $tender->id }}">Tim za pripremu dokumentacije</button>
                            <button class="btn btn-light btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#editTenderModal{{ $tender->id }}">Izmeni tender</button>
                            @if($tender->zavodni_broj == null)
                            <button class="btn btn-warning btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#addOnProjectListModal{{ $tender->id }}">Dodaj na listu aktivnih projekata</button>
                            @else
                            <a href="{{ route('projects.index') }}" class="btn btn-secondary btn-sm">Pogledaj na listi aktivnih projekata</a>
                            @endif
                            @endif
                            @if(\App\Support\TenderTeamAccess::canDeleteTenderUi(auth()->user(), $tender))
                            <form method="POST" action="{{ route('tenders.destroy', $tender) }}" class="w-100" onsubmit="return confirm('Da li ste sigurni da želite da obrišete tender „{{ $tender->name }}”? Ova radnja se ne može poništiti.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-outline-danger btn-sm w-100">Obriši tender</button>
                            </form>
                            @endif
                            @if(\App\Support\TenderTeamAccess::canManageDocsAndOffersUi(auth()->user(), $tender))
                            <a href="{{ route('tender.folder', ['tender' => $tender, 'path' => 'Tenderi/'.$tender->name]) }}" class="btn btn-light btn-outline-dark btn-sm">Tenderska dokumentacija</a>
                            <a href="{{ route('tenders.analiza-dokumentacije', $tender) }}"
                               class="btn btn-light btn-outline-primary btn-sm"
                               title="AI / ček-lista: sporno iz dokumentacije, predmer i predračun">
                                Analiza dokumentacije
                            </a>
                            <a href="{{ route('tender-ponuda', $tender) }}"
                            class="btn btn-light btn-outline-dark btn-sm"
                            data-bs-toggle="tooltip"
                            data-bs-placement="top"
                            title="Evidencija izlaznih ponuda">
                                Izlazne ponude
                            </a>
                            @endif
                            @if(\App\Support\TenderTeamAccess::canManageUpitiUi(auth()->user(), $tender))
                            <a href="{{ route('sendUpitPage', $tender) }}" class="btn btn-light btn-outline-dark btn-sm">Pošalji upite</a>
                            <a href="{{ route('lista-upita-ponuda', $tender) }}" class="btn btn-light btn-outline-dark btn-sm">Lista upita i ponuda</a>
                            @endif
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
        @endforeach
    </div>
</div>

@push('scripts')
<script>
    document.addEventListener("DOMContentLoaded", function() {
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
    th,
    td {
        padding: 2px !important;
        width: 150px;
    }
    .col-6 {
        float:left;
    }
</style>
@endpush

@endsection