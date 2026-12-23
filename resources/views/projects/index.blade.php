@extends('layouts.app')
@include('layouts.navigation')

@section('content')
@push('head')
<style>
    #projectsStatusTabs{gap:.5rem;border:0;background:#e8eef3;padding:.35rem;border-radius:.75rem}
    #projectsStatusTabs .nav-link{border:0;border-radius:.55rem;color:#334b60;font-weight:600;padding:.55rem 1rem}
    #projectsStatusTabs .nav-link.active{background:#263b4d;color:#fff;box-shadow:0 2px 8px #263b4d33}
    #projectsStatusTabs .nav-link.active .badge{background:#fff!important;color:#263b4d!important}
    .project-action-bar{display:flex;align-items:center;flex-wrap:wrap;gap:.45rem}
    .project-action-bar>.btn,.project-action-bar>.dropdown>.btn{min-height:34px}
    .project-action-bar .dropdown-item{display:flex;align-items:center;gap:.55rem;padding:.55rem .85rem}
    .project-action-bar .dropdown-item .bi{width:1.1rem;color:#526b80}
    @media(min-width:992px){.project-action-bar{flex-wrap:nowrap}}
    @media(max-width:767.98px){
        #projectsStatusTabs{width:100%}
        #projectsStatusTabs .nav-item{flex:1}
        #projectsStatusTabs .nav-link{width:100%}
    }
</style>
@endpush
@php
    $rolesTehDir = \App\Support\TechnicalDirectorRoles::NAMES;
    $rolesTopExec = array_merge(['admin', 'superadmin', 'Direktor', 'Izvršni direktor', 'Izvrsni direktor', 'Operativni direktor', 'Operativni'], $rolesTehDir);
    $canCreateProject = auth()->user()?->hasAnyRole([
        'admin', 'superadmin', 'Direktor', 'direktor',
        'Izvršni direktor', 'Izvrsni direktor',
        'Tehnicki direktor', 'Tehnički direktor',
        'Operativni',
        'Rukovodilac projektnog biroa',
        'Rukovodilac sektora projektovanja',
        'Rukovodilac službe tehnicke pripreme',
    ]);
@endphp
<div class="{{ ($uiMenuTemplateCode ?? 'level_2') === 'level_2' ? 'container-fluid ui-level2-list-page' : 'container' }} mt-4">
<h4 class="mb-4">Lista projekata</h4>
    <div class="mb-3 d-flex flex-wrap gap-2 align-items-center justify-content-between">
        <ul class="nav nav-tabs" id="projectsStatusTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button
                    class="nav-link {{ ($activeTab ?? 'aktivni') === 'aktivni' ? 'active' : '' }}"
                    id="tab-aktivni-btn"
                    data-bs-toggle="tab"
                    data-bs-target="#tab-aktivni"
                    type="button"
                    role="tab"
                    aria-controls="tab-aktivni"
                    aria-selected="{{ ($activeTab ?? 'aktivni') === 'aktivni' ? 'true' : 'false' }}"
                >
                    <i class="bi bi-play-circle me-1"></i> Aktivni
                    <span class="badge text-bg-secondary ms-1">{{ $activeProjects->count() }}</span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button
                    class="nav-link {{ ($activeTab ?? 'aktivni') === 'zavrseni' ? 'active' : '' }}"
                    id="tab-zavrseni-btn"
                    data-bs-toggle="tab"
                    data-bs-target="#tab-zavrseni"
                    type="button"
                    role="tab"
                    aria-controls="tab-zavrseni"
                    aria-selected="{{ ($activeTab ?? 'aktivni') === 'zavrseni' ? 'true' : 'false' }}"
                >
                    <i class="bi bi-check-circle me-1"></i> Završeni
                    <span class="badge text-bg-secondary ms-1">{{ $completedProjects->count() }}</span>
                </button>
            </li>
        </ul>

        <div class="d-flex flex-wrap gap-2">
            @if($canCreateProject)
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createProjectModal">
                <i class="bi bi-plus-lg me-1"></i> Novi projekat
            </button>
            @endif
            @if(auth()->user()?->hasAnyRole(['Pravnik', 'admin', 'superadmin', 'Direktor', 'Izvršni direktor', 'Izvrsni direktor']))
            <a
                href="{{ route('projects.azuriranje-ugovaranja.export-all', ['status' => 'aktivan']) }}"
                class="btn btn-success btn-sm"
            >
                Export ugovaranja za aktivne projekte
            </a>
            @endif
        </div>
    </div>

    <div class="tab-content" id="projectsStatusTabsContent">
        <div
            class="tab-pane fade {{ ($activeTab ?? 'aktivni') === 'aktivni' ? 'show active' : '' }}"
            id="tab-aktivni"
            role="tabpanel"
            aria-labelledby="tab-aktivni-btn"
            tabindex="0"
        >
            @include('projects.partials.project-list-table', [
                'projects' => $activeProjects,
                'rolesTopExec' => $rolesTopExec,
                'emptyMessage' => 'Nema projekata sa statusom Aktivan.',
            ])
        </div>
        <div
            class="tab-pane fade {{ ($activeTab ?? 'aktivni') === 'zavrseni' ? 'show active' : '' }}"
            id="tab-zavrseni"
            role="tabpanel"
            aria-labelledby="tab-zavrseni-btn"
            tabindex="0"
        >
            @include('projects.partials.project-list-table', [
                'projects' => $completedProjects,
                'rolesTopExec' => $rolesTopExec,
                'emptyMessage' => 'Nema projekata sa statusom Zavrsen.',
            ])
        </div>
    </div>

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

    // Zapamti aktivni tab u URL-u (?tab=aktivni|zavrseni)
    const tabButtons = document.querySelectorAll('#projectsStatusTabs button[data-bs-toggle="tab"]');
    tabButtons.forEach(function (btn) {
        btn.addEventListener('shown.bs.tab', function () {
            const target = (btn.getAttribute('data-bs-target') || '').replace('#tab-', '');
            if (!target) return;
            const url = new URL(window.location.href);
            url.searchParams.set('tab', target);
            window.history.replaceState({}, '', url);
        });
    });
});
</script>
@endpush

@if($canCreateProject)
<div class="modal fade" id="createProjectModal" tabindex="-1" aria-labelledby="createProjectModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="createProjectModalLabel">Novi projekat</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <form method="POST" action="{{ route('projects.store') }}">
                @csrf
                <input type="hidden" name="bez_tendera" value="1">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label" for="novi_zavodni_broj">Zavodni broj</label>
                            <input type="text" name="zavodni_broj" id="novi_zavodni_broj" class="form-control" value="{{ old('bez_tendera') ? old('zavodni_broj') : '' }}" required>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label" for="novi_naziv">Naziv</label>
                            <input type="text" name="naziv" id="novi_naziv" class="form-control" value="{{ old('bez_tendera') ? old('naziv') : '' }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="novi_investitor">Investitor</label>
                            <input type="text" name="investitor" id="novi_investitor" class="form-control" value="{{ old('bez_tendera') ? old('investitor') : '' }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="novi_projektant">Projektant</label>
                            <input type="text" name="projektant" id="novi_projektant" class="form-control" value="{{ old('bez_tendera') ? old('projektant') : '' }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="novi_drzava">Država</label>
                            <input type="text" name="drzava" id="novi_drzava" class="form-control" value="{{ old('bez_tendera') ? old('drzava') : '' }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="novi_grad">Grad</label>
                            <input type="text" name="grad" id="novi_grad" class="form-control" value="{{ old('bez_tendera') ? old('grad') : '' }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="novi_adresa">Adresa</label>
                            <input type="text" name="adresa" id="novi_adresa" class="form-control" value="{{ old('bez_tendera') ? old('adresa') : '' }}">
                        </div>
                    </div>
                    <p class="form-text mb-0 mt-3">Ime na listi biće zavodni broj i naziv. Projekat nema tender. Status je aktivan.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                    <button type="submit" class="btn btn-primary">Sačuvaj projekat</button>
                </div>
            </form>
        </div>
    </div>
</div>
@if(isset($errors) && $errors->any() && old('bez_tendera'))
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('createProjectModal');
    if (modal && window.bootstrap) {
        window.bootstrap.Modal.getOrCreateInstance(modal).show();
    }
});
</script>
@endif
@endif

@endsection