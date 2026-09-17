@extends('layouts.app')
@include('layouts.navigation')

@section('content')
@php
    $rolesTehDir = \App\Support\TechnicalDirectorRoles::NAMES;
    $rolesTopExec = array_merge(['admin', 'superadmin', 'Direktor', 'Izvršni direktor', 'Izvrsni direktor', 'Operativni direktor', 'Operativni'], $rolesTehDir);
@endphp
<div class="{{ ($uiMenuTemplateCode ?? 'template_1') === 'level_2' ? 'container-fluid ui-level2-list-page' : 'container' }} mt-4">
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
                    Aktivan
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
                    Zavrsen
                    <span class="badge text-bg-secondary ms-1">{{ $completedProjects->count() }}</span>
                </button>
            </li>
        </ul>

        @if(auth()->user()?->hasAnyRole(['Pravnik', 'admin', 'superadmin', 'Direktor', 'Izvršni direktor', 'Izvrsni direktor']))
        <a
            href="{{ route('projects.azuriranje-ugovaranja.export-all', ['status' => 'aktivan']) }}"
            class="btn btn-success btn-sm"
        >
            Export ugovaranja za aktivne projekte
        </a>
        @endif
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

<!-- Modal za dodavanje novog projekta -->
@if(auth()->user()->hasAnyRole(array_merge($rolesTopExec, ['izvrsni', 'Rukovodilac projektnog biroa'])))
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