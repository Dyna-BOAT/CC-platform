@extends('layouts.app')
@include('layouts.navigation')

@section('content')
@php
    $canManageCommMatrix = auth()->user()->hasAnyRole([
        'admin',
        'superadmin',
        'Koordinator projekta',
        'Rukovodilac radova na gradilištu AG',
        'Rukovodilac radova na gradilistu AG',
        'Menadžer gradilišne dokumentacije',
        'Menadzer gradilisne dokumentacije',
        'Rukovodilac službe nabavke',
        'Rukovodilac sluzbe nabavke',
        'Rukovodilac nabavke',
    ]);
@endphp
<div class="container mt-4">
    <h5>Tim za komunikaciju</h5>
    <div class="card mb-4">
        <div class="card-header">
        </div>
        <div class="card-body">
            <p>Ovde možete navesti članove tima odgovorne za komunikaciju, njihove uloge i kontakt informacije.</p>
            <!-- Primer tabele sa članovima tima -->
            <table class="table">
                <thead>
                    @if($canManageCommMatrix)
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
                    </tr>
                    @endif
                </thead>
                <tbody>
                    @foreach($communicationPlan as $plan)
                    <tr>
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
                        {{-- Actions (Edit / Delete) --}}
                        <td>
                            @if($canManageCommMatrix)
                            <!-- Edit button: opens modal -->
                            <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editCommModal-{{ $plan->id }}">Izmeni</button>

                            <!-- Delete form -->
                            <form method="POST" action="{{ route('projects.communication-plan.destroy', ['project' => $project->id, 'communication_plan' => $plan->id]) }}" class="comm-delete-form" style="display:inline-block" onsubmit="return confirm('Da li ste sigurni da želite da obrišete unos?');">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger">Obriši</button>
                            </form>
                            @endif
                        </td>
                    </tr>

                    <!-- Edit modal for this row -->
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
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

                    <script>
                    document.addEventListener('DOMContentLoaded', function(){
                        const csrf = document.querySelector('meta[name="csrf-token"]') ? document.querySelector('meta[name="csrf-token"]').getAttribute('content') : '';

                        // Edit (update) forms via AJAX
                        document.querySelectorAll('form.comm-edit-form').forEach(form => {
                            form.addEventListener('submit', async function(e){
                                e.preventDefault();
                                const url = form.action;
                                const fd = new FormData(form);
                                try {
                                    const res = await fetch(url, {
                                        method: 'POST', // use POST with method spoofing in form
                                        headers: {
                                            'X-CSRF-TOKEN': csrf,
                                            'X-Requested-With': 'XMLHttpRequest'
                                        },
                                        body: fd
                                    });
                                    const data = await res.json();
                                    if (res.ok && data.success) {
                                        // locate trigger button and table row
                                        const modal = form.closest('.modal');
                                        const modalId = modal ? modal.id : null;
                                        if (modalId) {
                                            const trigger = document.querySelector('[data-bs-target="#' + modalId + '"]');
                                            if (trigger) {
                                                const tr = trigger.closest('tr');
                                                if (tr && data.communicationPlan) {
                                                    tr.children[0].textContent = data.communicationPlan.company_name || '';
                                                    tr.children[1].textContent = data.communicationPlan.contributor_role || '';
                                                    tr.children[2].textContent = data.communicationPlan.position || '';
                                                    tr.children[3].textContent = data.communicationPlan.name || '';
                                                    tr.children[4].textContent = data.communicationPlan.email || '';
                                                    tr.children[5].textContent = data.communicationPlan.phone || '';
                                                    const statusCell = tr.children[6];
                                                    if (statusCell) {
                                                        statusCell.innerHTML = (data.communicationPlan.inactive)
                                                            ? '<span class="badge text-bg-secondary">Nije više na projektu</span>'
                                                            : '<span class="badge text-bg-success">Aktivan</span>';
                                                    }
                                                }
                                            }
                                        }
                                        // close modal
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

                        // Delete via AJAX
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