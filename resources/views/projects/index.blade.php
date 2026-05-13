@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4">
<h4 class="mb-4">Lista projekata</h4>
    <!-- Filter projekata po statusu -->
    <div class="mb-4 d-flex gap-2 align-items-center">
        <form method="GET" action="{{ route('projects.index') }}">
            <label for="statusFilter" class="me-2">Filtriraj projekte po statusu:</label>
            <select name="status" id="statusFilter" class="form-select d-inline-block w-auto">
                <option value="">Svi</option>
                <option value="aktivan" {{ request('status')=='aktivan' ? 'selected' : '' }}>Aktivan</option>
                <option value="zavrsen" {{ request('status')=='zavrsen' ? 'selected' : '' }}>Zavrsen</option>
            </select>
            <button type="submit" class="btn btn-warning btn-outline-dark btn-sm ms-2">Filtriraj</button>
        </form>

        @if(auth()->user()->hasAnyRole(['admin','superadmin', 'Direktor', 'Izvršni direktor', 'Tehnicki direktor', 'Operativni', 'Rukovodilac projektnog biroa']))
        <!-- <button class="btn btn-success ms-auto small" data-bs-toggle="modal" data-bs-target="#createProjectModal">
            + Novi projekat
        </button> -->
        @endif
    </div>

    <!-- Tabela projekata -->
    <table class="table table-bordered table-striped align-middle">
        <thead class="table-light">
            <tr>
                <th><small>Naziv projekta</small></th>
                {{-- <th><small>Investitor</small></th> --}}
                <th><small>Status</small></th>
                <th><small>Akcije</small></th>
            </tr>
        </thead>
        <tbody>
            @forelse($projects as $project)

            <tr>
                <td>
                    <a href="{{ route('projects.overview', $project) }}" class="text-decoration-none fw-bold">
                        {{ $project->name }}
                    </a>
                    @if($project->google_refresh_token)
                    <span class="text-success">Autorizovan ✅</span>
                    @else
                    <span class="text-danger">Nije autorizovan ❌</span>
                    @endif
                    </p>
                    <!-- Dugme za autorizaciju - samo za admin -->
                    @if(auth()->user()->hasRole(['superadmin', 'admin']))
                    <a href="{{ route('google.project.authorize', $project) }}" class="btn btn-outline-dark btn-sm">
                        @if($project->google_refresh_token)
                        Ponovo autorizuj
                        @else
                        Autorizuj Google Drive
                        @endif
                    </a>
                    @endif
                </td>
                <td>{{ ucfirst($project->status) ?? 'Nepoznat' }}</td>
                <td class="d-flex flex-wrap gap-2">
                    @if(auth()->user()->hasAnyRole(['admin','superadmin', 'Izvršni direktor', 'Zamenik direktora',
                    'Direktor', 'Project Manager', 'Pravnik']))
                    <a href="{{ route('ugovor-investitor.lista', $project->id) }}" class="btn btn-outline-dark btn-sm">
                        <small>Ugovor (investitor)</small></a>
                    @endif
                    <!-- Plan ugovaranja - za Admin, Direktor, Izvršni, Operativni, Rukovodioci i Koordinatori -->
                    @if(auth()->user()->hasAnyRole([
                    'admin', 'superadmin', 'Direktor', 'Izvršni direktor', 'Operativni direktor',
                    'Koordinator projekta', 'Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG',
                    'Menadžer gradilišne dokumentacije', 'Menadzer gradilisne dokumentacije', 'Pravnik', 
                    'Rukovodilac službe tehničke pripreme', 'Rukovodilac sektora za MEP', 'Referent tehnicke pripreme']))
                    <a href="{{ route('plan-ugovaranja-projekta', $project) }}" 
                    class="btn btn-outline-dark btn-sm">
                        <small>Plan (pod)ugovaranja</small></a>
                    <a href="{{ route('plan-ugovaranja.gantt-view', $project) }}" class="btn btn-outline-dark btn-sm">
                        <small>Gantt diagram</small>
                    </a>
                    @endif
                    @if(auth()->user()->hasAnyRole(['admin','superadmin', 'Izvršni direktor',
                    'Direktor', 'Koordinator projekta', 'Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG', 'Referent tehnicke pripreme', 'Plan i analiza', 'Menadžer gradilišne dokumentacije']))
                    <a href="{{ route('plan-nabavka.project.show', $project) }}" class="btn btn-outline-dark btn-sm">
                        <small>Plan nabavke</small>
                    </a>
                    @endif

                    <!-- Dinamika izvođenja -->
                    @if(auth()->user()->hasAnyRole([
                    'admin', 'superadmin', 'Direktor', 'Izvršni direktor', 'Operativni direktor',
                    'Koordinator projekta', 'Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG',
                    'Rukovodilac pravne službe',
                    'Rukovodilac službe tehničke pripreme', 'Rukovodilac sektora za MEP', 'Plan i analiza',  'Referent tehnicke pripreme',
                    'Menadžer gradilišne dokumentacije', 'Menadzer gradilisne dokumentacije'
                    ]))
                    <a href="{{ route('dinamika.manage', $project) }}" class="btn btn-outline-dark btn-sm">
                        <small>📊 Dinamika izvođenja</small>
                    </a>
                    @endif
                    <!-- Matrica komunikacije i Finansije -->
                    <a href="{{ route('projects.communication-plan', $project->id) }}" class="btn btn-outline-dark btn-sm"><small>Matrica komunikacije</small></a>
                    <!-- Dokumentacija -->
                    <a href="{{ route('projects.show', $project) }}" class="btn btn-outline-dark btn-sm"><small>Dokumentacija</small></a>
                    {{-- Import dinamike (Excel) direktno sa liste projekata --}}
                    @if(auth()->user()->hasAnyRole(['admin', 'superadmin', 'Koordinator projekta', 'Project Manager', 'Menadžer gradilišne dokumentacije']))
                        <button
                            type="button"
                            class="btn btn-outline-dark btn-sm js-open-dinamika-import"
                            data-project-id="{{ $project->id }}"
                            data-project-name="{{ e($project->name) }}"
                            data-bs-toggle="modal"
                            data-bs-target="#dinamikaImportModal"
                        >
                            <small>📥 Import dinamike</small>
                        </button>
                    @endif
                    {{-- IFC modeli (upload + verzije) --}}
                    @php
                        $u = auth()->user();
                        $isAdmin = $u && $u->hasAnyRole(['admin', 'superadmin']);
                        $isKoordinator = $u && $u->hasAnyRole(['Koordinator projekta']);
                        $isGradilisteAG = $u && $u->hasAnyRole([
                            'Rukovodilac radova na gradilištu AG',
                            'Rukovodilac radova na gradilistu AG',
                        ]);
                        $onMatrix = $u && (bool) ($project->communicationPlan ?? collect())->first(function ($cp) use ($u) {
                            return ((int) ($cp->user_id ?? 0) === (int) $u->id) || ((string) ($cp->email ?? '') === (string) $u->email);
                        });
                    @endphp
                    @if($isAdmin || $isKoordinator || $isGradilisteAG || $onMatrix)
                        <a href="{{ route('model.ifc-models.index', $project->id) }}" class="btn btn-outline-dark btn-sm">
                            <small>🏗️ IFC model</small>
                        </a>
                    @endif
                    @if($project->tender_id)
                    <a href="{{ route('projects.sendUpitPonuda', $project->id) }}" class="btn btn-outline-dark btn-sm">
                        <small>Slanje upita za ponudu</small>
                    </a>
                    <a href="{{ route('lista-upita-ponuda', $project->tender_id) }}" class="btn btn-outline-dark btn-sm">
                        <small>📋 Lista upita za ponudu</small>
                    </a>
                    @endif
                    @if(auth()->user()->hasAnyRole([
                    'admin', 'superadmin', 'Direktor', 'Izvršni direktor', 'Operativni direktor',
                    'Koordinator projekta',
                    'Rukovodilac službe tehničke pripreme', 'Rukovodilac sluzbe tehnicke pripreme',
                    'Plan i analiza']))
                    <a href="{{ route('ponude-investitoru.index', $project->id) }}" class="btn btn-warning btn-outline-dark btn-sm">
                        <small>📤 Ponude investitoru (dopunski radovi)</small>
                    </a>
                    @endif
                    @if(auth()->user()->hasAnyRole([
                    'admin', 'superadmin', 'Direktor', 'Izvršni direktor', 'Operativni direktor',
                    'Koordinator projekta', 'Rukovodilac radova na gradilistu AG', 'Rukovodilac radova na gradilištu AG',
                    'Menadžer gradilišne dokumentacije', 'Menadzer gradilisne dokumentacije', 'Pravnik',
                    'Rukovodilac službe tehničke pripreme', 'Rukovodilac sektora za MEP', 'Referent tehnicke pripreme']))
                    <a href="{{ route('plan.odobrena-ponuda.index', $project->id) }}" class="btn btn-outline-dark btn-sm">
                        <small>Ažuriranje ponuda</small>
                    </a>
                    @endif
                    @if(auth()->user()->hasAnyRole([
                    'admin', 'superadmin', 'Direktor', 'Izvršni direktor', 'Operativni direktor',
                    'Koordinator projekta', 'Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG',
                    'Menadžer gradilišne dokumentacije', 'Menadzer gradilisne dokumentacije', 'Pravnik',
                    'Rukovodilac službe tehničke pripreme', 'Rukovodilac sektora za MEP', 'Referent tehnicke pripreme']))
                    <a href="{{ route('plan.podugovaranja.index', $project->id) }}" class="btn btn-outline-dark btn-sm">
                        <small>Ažuriranje podugovaranja</small>
                    </a>
                    @if(auth()->user()->hasAnyRole(['admin','superadmin','Koordinator projekta', 'Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG', 'Menadžer gradilišne dokumentacije', 'Menadzer gradilisne dokumentacije']))
                    <a href="{{ route('plan.podugovaranja.plan', $project->id) }}" class="btn btn-outline-dark btn-sm">
                        <small>Ažuriraj plan podugovaranja (faze)</small>
                    </a>
                    @endif
                    @endif
                    @if(auth()->user()->hasAnyRole(['admin','superadmin', 'Direktor', 'Izvršni direktor', 'Tehnički direktor', 'Direktor razvoja', 'Istraživanje i razvoj']))
                    <a href="{{ route('finances.finansijskiPresek', $project->id) }}" class="btn btn-outline-dark btn-sm"><small>Finansije</small></a>
                    @endif
                    <!-- Ulazne i Izlazne Situacije - za Admin, Direktor, Izvršni, Operativni, Rukovodioci i Koordinatori -->
                    @if(auth()->user()->hasAnyRole([
                    'admin', 'superadmin', 'Direktor', 'Izvršni direktor', 'Operativni direktor',
                    'Koordinator projekta', 'Rukovodilac radova na gradilistu AG',
                    'Rukovodilac službe tehničke pripreme', 'Referent tehnicke pripreme']))
                    <a href="{{ route('lista-faktura-ulazna', $project) }}"
                        class="btn btn-outline-dark btn-sm">
                        <small>📄 Ulazni računi</small>
                    </a>
                    <a href="{{ route('lista-situacija-izlazna', $project) }}"
                        class="btn btn-outline-dark btn-sm">
                        <small>📤 Izlazni računi</small>
                    </a>
                    @endif

                    <!-- Admin dugmići -->
                    @if(auth()->user()->hasAnyRole(['admin','superadmin']))
                    <button class="btn btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#editProjectModal{{ $project->id }}">
                        Izmeni
                    </button>
                    <button class="btn btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#googleSettingsModal{{ $project->id }}">
                        Google Disk
                    </button>
                    <a href="{{ route('projects.access', $project) }}" class="btn btn-outline-dark btn-sm">
                        🔐 Pristup
                    </a>
                    @endif
                </td>
            </tr>

            <!-- Modal za izmenu projekta -->
            <div class="modal fade" id="editProjectModal{{ $project->id }}" tabindex="-1" aria-labelledby="editProjectModalLabel{{ $project->id }}" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="editProjectModalLabel{{ $project->id }}">Izmeni projekat</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                        </div>
                        <form method="POST" action="{{ route('projects.update', $project->id) }}">
                            @csrf
                            @method('PUT')
                            <div class="modal-body">
                                <div class="mb-3">
                                    <label class="form-label">Naziv projekta</label>
                                    <input type="text" name="name" class="form-control" value="{{ $project->name }}" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Status</label>
                                    <input type="text" name="status" class="form-control" value="{{ $project->status }}" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Investitor</label>
                                    <input type="text" name="investitor" class="form-control" value="{{ $project->investitor }}" required>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                                <button type="submit" class="btn btn-primary">Sačuvaj izmene</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Modal za Google podešavanja -->
            <div class="modal fade" id="googleSettingsModal{{ $project->id }}" tabindex="-1" aria-labelledby="googleSettingsModalLabel{{ $project->id }}" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header bg-light">
                            <h5 class="modal-title" id="googleSettingsModalLabel{{ $project->id }}">Google podešavanja – {{ $project->name }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                        </div>
                        <a href="{{ route('google.project.authorize', $project) }}" class="btn btn-warning btn-sm mb-2">
                            🔄 Osveži Refresh Token
                        </a>

                        <form method="POST" action="{{ route('projects.update', $project->id) }}">
                            @csrf
                            @method('PUT')
                            <div class="modal-body">
                                <div class="mb-3">
                                    <label class="form-label">Client ID</label>
                                    <input type="text" name="google_client_id" class="form-control" value="{{ $project->google_client_id }}">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Client Secret</label>
                                    <input type="text" name="google_client_secret" class="form-control" value="{{ $project->google_client_secret }}">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Refresh Token</label>
                                    <input type="text" name="google_refresh_token" class="form-control" value="{{ $project->google_refresh_token }}">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Folder ID</label>
                                    <input type="text" name="google_folder_id" class="form-control" value="{{ $project->google_folder_id }}">
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                                <button type="submit" class="btn btn-primary">Sačuvaj</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            @empty
            <tr>
                <td colspan="4" class="text-center text-muted">Nema projekata.</td>
            </tr>
            @endforelse
        </tbody>
    </table>

    <!-- Pagination -->

</div>

<!-- Modal: Import dinamike (Excel) -->
<div class="modal fade" id="dinamikaImportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Import dinamike izvođenja</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <form method="POST" action="{{ route('dinamika.import') }}" enctype="multipart/form-data" id="dinamikaImportForm">
                @csrf
                <input type="hidden" name="project_id" id="dinamika_import_project_id" value="">
                <div class="modal-body">
                    <div class="alert alert-info py-2 mb-3">
                        Projekat: <strong id="dinamika_import_project_name">—</strong>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Excel fajl</label>
                        <input type="file" name="file" class="form-control" accept=".xlsx,.xls,.csv" required>
                        <div class="form-text">Podržano: .xlsx, .xls, .csv</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                    <button type="submit" class="btn btn-success">Import</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const idInput = document.getElementById('dinamika_import_project_id');
    const nameEl = document.getElementById('dinamika_import_project_name');

    document.querySelectorAll('.js-open-dinamika-import').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const pid = this.getAttribute('data-project-id') || '';
            const pname = this.getAttribute('data-project-name') || '—';
            if (idInput) idInput.value = pid;
            if (nameEl) nameEl.textContent = pname;
        });
    });
});
</script>
@endpush

<!-- Modal za dodavanje novog projekta -->
@if(auth()->user()->hasAnyRole(['admin','superadmin', 'izvrsni', 'Izvršni direktor', 'Direktor', 'Tehnicki direktor', 'Operativni', 'Rukovodilac projektnog biroa']))
<div class="modal fade" id="createProjectModal" tabindex="-1" aria-labelledby="createProjectModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <!-- <h5 class="modal-title" id="createProjectModalLabel">Dodaj novi projekat</h5> -->
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <form method="POST" action="{{ route('projects.store') }}">
                @csrf
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Naziv projekta</label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Investitor</label>
                        <input type="text" name="investitor" class="form-control" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                    <button type="submit" class="btn btn-primary">Sačuvaj projekat</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

@endsection