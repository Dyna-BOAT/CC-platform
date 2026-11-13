@extends('layouts.app')
@include('layouts.navigation')

@section('content')
@php
    $canManageCommMatrix = \App\Support\CommunicationMatrixAccess::canManage(auth()->user());
    $canAddCommContact = \App\Support\CommunicationMatrixAccess::canAddContact(auth()->user(), $project);
@endphp
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
        <div>
            <h5 class="mb-1">Plan komunikacije</h5>
            <p class="text-muted small mb-0">{{ $project->name ?? '' }}</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('projects.podizvodjac-kontakti', $project) }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-person-lines-fill me-1"></i> Imenik kontakata podizvođača
            </a>
            <a href="{{ route('projects.communication.mail', $project) }}" class="btn btn-outline-primary btn-sm">✉️ Komunikacija (mail)</a>
        </div>
    </div>
    <div class="card mb-4">
        <div class="card-header bg-light">
            <strong>Matrica / plan komunikacije projekta</strong>
        </div>
        <div class="card-body">
            <p class="mb-3">Unesite i održavajte učesnike u <strong>planu komunikacije</strong> — firme, uloge, pozicije i kontakte.</p>

            @if($canAddCommContact)
                @include('projects.communication.partials.partner-contact-picker', [
                    'pickerId' => 'plan-partner-mail',
                    'searchUrl' => route('projects.communication-plan.partners', $project),
                    'storeUrl' => route('projects.communication-plan.partner-contact', $project),
                ])
            @endif

            <div class="mb-3">
                <label class="form-label small text-muted mb-1" for="js-comm-plan-filter">Pretraga (ime, uloga na projektu, uloga saradnika, firma, e-mail)</label>
                <input type="search"
                       class="form-control form-control-sm"
                       id="js-comm-plan-filter"
                       placeholder="Filtriraj listu…"
                       autocomplete="off">
            </div>

            <div class="table-responsive">
            <table class="table" id="js-comm-plan-table">
                <thead>
                    @if($canAddCommContact)
                    <form method="POST" action="{{ route('projects.communication-plan.store', $project->id) }}">
                        @csrf
                        <tr>
                            <th>Firma <input type="text" name="company_name" value="" placehodler="naziv firme" class="form-control" /></th>
                            <th>Uloga
                                @php
                                    $contributorRoleOptions = [
                                        'Investitor',
                                        'Izvodjac',
                                        'Glavni izvođač radova',
                                        'Konsultant',
                                        'Development Manager',
                                        'Projektant',
                                        'Projektant saradnik',
                                        'Nadzor',
                                    ];
                                @endphp
                                <select class="form-select" name="contributor_role">
                                    @foreach($contributorRoleOptions as $opt)
                                        <option value="{{ $opt }}">{{ $opt }}</option>
                                    @endforeach
                                </select>
                            </th>
                            <th>Pozicija na projektu
                                <select class="form-select" name="position">
                                    @foreach($roles as $role)
                                    @if(in_array($role->name, ['admin', 'superadmin']))
                                    @continue
                                    @endif
                                    <option value="{{ $role->name }}">{{ ucfirst($role->name) }}</option>
                                    @endforeach
                                </select>
                            </th>
                            <th>Ime i Prezime <input type="text" name="name" value="" class="form-control" /></th>
                            <th>Email <input type="email" name="email" value="" class="form-control" /> </th>
                            <th>Telefon <input type="text" name="phone" value="" class="form-control" /></th>
                            <input type="text" name="project_id" value="{{ $project->id }}" hidden />
                            <th>Status</th>
                            <th><input type="submit" name="submit" class="btn btn-secondary mt-4 mb-3" value="Sačuvaj"></th>
                        </tr>
                    </form>
                    @else
                    <tr>
                        <th>Firma</th>
                        <th>Uloga</th>
                        <th>Pozicija na projektu</th>
                        <th>Ime i Prezime</th>
                        <th>Email </th>
                        <th>Telefon</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                    @endif
                </thead>
                <tbody>
                    @forelse($communicationPlan as $plan)
                    @php
                        $rowSearch = \Illuminate\Support\Str::lower(implode(' ', array_filter([
                            (string) ($plan->name ?? ''),
                            (string) ($plan->position ?? ''),
                            (string) ($plan->contributor_role ?? ''),
                            (string) ($plan->company_name ?? ''),
                            (string) ($plan->email ?? ''),
                            (string) ($plan->phone ?? ''),
                        ])));
                    @endphp
                    <tr class="js-comm-plan-row" data-search="{{ e($rowSearch) }}">
                        <td>{{ $plan->company_name }}</td>
                        <td>{{ $plan->contributor_role }}</td>
                        <td>{{ $plan->position }}</td>
                        <td>{{ $plan->name }}</td>
                        <td>{{ $plan->email }}</td>
                        <td>{{ $plan->phone }}</td>
                        <td>
                            @if($plan->inactive)
                                <span class="badge text-bg-secondary">Nije više na projektu</span>
                            @else
                                <span class="badge text-bg-success">Aktivan</span>
                            @endif
                        </td>
                        <td>
                            @if($canManageCommMatrix)
                            <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editCommModal-{{ $plan->id }}">Izmeni</button>

                            <form method="POST" action="{{ route('projects.communication-plan.destroy', ['project' => $project->id, 'communication_plan' => $plan->id]) }}" class="comm-delete-form" style="display:inline-block" onsubmit="return confirm('Da li ste sigurni da želite da obrišete unos?');">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger">Obriši</button>
                            </form>
                            @endif
                        </td>
                    </tr>

                    @if($canManageCommMatrix)
                    <div class="modal fade" id="editCommModal-{{ $plan->id }}" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog">
                            <form method="POST" action="{{ route('projects.communication-plan.update', ['project' => $project->id, 'communication_plan' => $plan->id]) }}" class="comm-edit-form">
                                @csrf
                                @method('PUT')
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Izmeni član tima</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        <div class="mb-2">
                                            <label class="form-label">Firma</label>
                                            <input name="company_name" class="form-control" value="{{ $plan->company_name }}">
                                        </div>
                                        <div class="mb-2">
                                            <label class="form-label">Uloga</label>
                                            @php
                                                $editRoleOptions = $contributorRoleOptions ?? [
                                                    'Investitor','Izvodjac','Glavni izvođač radova','Konsultant',
                                                    'Development Manager','Projektant','Projektant saradnik','Nadzor',
                                                ];
                                                $currentRole = (string) ($plan->contributor_role ?? '');
                                                $roleInList = in_array($currentRole, $editRoleOptions, true);
                                            @endphp
                                            <select name="contributor_role" class="form-select">
                                                <option value="">-- Izaberi ulogu --</option>
                                                @foreach($editRoleOptions as $opt)
                                                    <option value="{{ $opt }}" {{ $currentRole === $opt ? 'selected' : '' }}>{{ $opt }}</option>
                                                @endforeach
                                                @if($currentRole !== '' && !$roleInList)
                                                    <option value="{{ $currentRole }}" selected>{{ $currentRole }} (postojeća)</option>
                                                @endif
                                            </select>
                                        </div>
                                        <div class="mb-2">
                                            <label class="form-label">Pozicija</label>
                                            <input name="position" class="form-control" value="{{ $plan->position }}">
                                        </div>
                                        <div class="mb-2">
                                            <label class="form-label">Ime i prezime</label>
                                            <input name="name" class="form-control" value="{{ $plan->name }}">
                                        </div>
                                        <div class="mb-2">
                                            <label class="form-label">Email</label>
                                            <input name="email" class="form-control" value="{{ $plan->email }}">
                                        </div>
                                        <div class="mb-2">
                                            <label class="form-label">Telefon</label>
                                            <input name="phone" class="form-control" value="{{ $plan->phone }}">
                                        </div>
                                        <div class="form-check mt-3">
                                            <input class="form-check-input" type="checkbox" name="inactive" value="1" id="inactive-{{ $plan->id }}" @checked((bool) $plan->inactive)>
                                            <label class="form-check-label" for="inactive-{{ $plan->id }}">
                                                Nije više na projektu
                                            </label>
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                                        <button type="submit" class="btn btn-primary">Sačuvaj</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                    @endif
                    @empty
                    <tr id="js-comm-plan-empty-static">
                        <td colspan="8" class="text-muted">Nema unosa u planu komunikacije.</td>
                    </tr>
                    @endforelse
                    <tr id="js-comm-plan-filter-empty" class="d-none">
                        <td colspan="8" class="text-muted">Nema članova koji odgovaraju pretrazi.</td>
                    </tr>
                </tbody>
            </table>
            </div>
        </div>
    </div>

<script>
document.addEventListener('DOMContentLoaded', function(){
    const csrf = document.querySelector('meta[name="csrf-token"]') ? document.querySelector('meta[name="csrf-token"]').getAttribute('content') : '';

    const filterInput = document.getElementById('js-comm-plan-filter');
    const filterEmpty = document.getElementById('js-comm-plan-filter-empty');

    function applyCommPlanFilter() {
        if (!filterInput) return;
        const q = (filterInput.value || '').trim().toLowerCase();
        let visible = 0;
        document.querySelectorAll('.js-comm-plan-row').forEach(function (row) {
            const hay = (row.getAttribute('data-search') || '').toLowerCase();
            const match = !q || hay.indexOf(q) !== -1;
            row.classList.toggle('d-none', !match);
            if (match) visible++;
        });
        if (filterEmpty) {
            filterEmpty.classList.toggle('d-none', visible > 0 || !q);
        }
    }

    if (filterInput) {
        filterInput.addEventListener('input', applyCommPlanFilter);
    }

    document.querySelectorAll('form.comm-edit-form').forEach(form => {
        form.addEventListener('submit', async function(e){
            e.preventDefault();
            const url = form.action;
            const fd = new FormData(form);
            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: fd
                });
                const data = await res.json();
                if (res.ok && data.success) {
                    const modal = form.closest('.modal');
                    const modalId = modal ? modal.id : null;
                    if (modalId) {
                        const trigger = document.querySelector('[data-bs-target="#' + modalId + '"]');
                        if (trigger) {
                            const tr = trigger.closest('tr');
                            if (tr && data.communicationPlan) {
                                const cp = data.communicationPlan;
                                tr.children[0].textContent = cp.company_name || '';
                                tr.children[1].textContent = cp.contributor_role || '';
                                tr.children[2].textContent = cp.position || '';
                                tr.children[3].textContent = cp.name || '';
                                tr.children[4].textContent = cp.email || '';
                                tr.children[5].textContent = cp.phone || '';
                                const statusCell = tr.children[6];
                                if (statusCell) {
                                    statusCell.innerHTML = cp.inactive
                                        ? '<span class="badge text-bg-secondary">Nije više na projektu</span>'
                                        : '<span class="badge text-bg-success">Aktivan</span>';
                                }
                                tr.setAttribute('data-search', [
                                    cp.name, cp.position, cp.contributor_role,
                                    cp.company_name, cp.email, cp.phone
                                ].filter(Boolean).join(' ').toLowerCase());
                                applyCommPlanFilter();
                            }
                        }
                    }
                    if (modal) {
                        try { bootstrap.Modal.getInstance(modal).hide(); } catch(e) { /* ignore */ }
                    }
                } else {
                    alert((data && data.error) ? data.error : 'Greška pri ažuriranju.');
                }
            } catch (err) {
                console.error(err);
                alert('Greška pri mreži.');
            }
        });
    });

    document.querySelectorAll('form.comm-delete-form').forEach(form => {
        form.addEventListener('submit', async function(e){
            e.preventDefault();
            if (!confirm('Da li ste sigurni da želite da obrišete unos?')) return;
            const url = form.action;
            try {
                const res = await fetch(url, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });
                const data = await res.json();
                if (res.ok && data.success) {
                    const tr = form.closest('tr');
                    if (tr) tr.remove();
                    applyCommPlanFilter();
                } else {
                    alert((data && data.error) ? data.error : 'Greška pri brisanju.');
                }
            } catch (err) {
                console.error(err);
                alert('Greška pri mreži.');
            }
        });
    });
});
</script>

@endsection
