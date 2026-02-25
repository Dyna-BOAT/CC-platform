@extends('layouts.app')
@include('layouts.navigation')

@section('content')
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
                    @if(auth()->user()->hasAnyRole(['admin','superadmin']))
                    <form method="POST" action="{{ route('projects.communication-plan.store', $project->id) }}">
                        @csrf
                        <tr>
                            <th>Firma <input type="text" name="company_name" value="" placehodler="naziv firme" class="form-control" /></th>
                            <th>Uloga
                                <select class="form-select" name="contributor_role">
                                    <option value="Investitor">Investitor</option>
                                    <option value="Izvodjac">Izvodjac</option>
                                    <option value="Glavni izvođač radova">Glavni izvođač radova</option>
                                    <option value="Konsultant">Konsultant</option>
                                    <option value="Development Manager">Development Manager</option>
                                    <option value="Projektant">Projektant</option>
                                    <option value="Projektant saradnik">Projektant Saradnik</option>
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
                            <th><input type="submit" name="submit" class="btn btn-secondary mt-4 mb-3" value="Sačuvaj"></th>
                        </tr>
                    </form>
                    @else
                    <tr>
                        <th>Pozicija na projektu</th>
                        <th>Ime i Prezime</th>
                        <th>Email </th>
                        <th>Telefon</th>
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
                        {{-- Actions (Edit / Delete) --}}
                        <td>
                            @if(auth()->user()->hasAnyRole(['admin','superadmin']))
                            <!-- Edit button: opens modal -->
                            <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editCommModal-{{ $plan->id }}">Izmeni</button>

                            <!-- Delete form -->
                            <form method="POST" action="{{ route('projects.communication-plan.destroy', ['project' => $project->id, 'communication_plan' => $plan->id]) }}" style="display:inline-block" onsubmit="return confirm('Da li ste sigurni da želite da obrišete unos?');">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger">Obriši</button>
                            </form>
                            @endif
                        </td>
                    </tr>

                    <!-- Edit modal for this row -->
                    @if(auth()->user()->hasAnyRole(['admin','superadmin']))
                    <div class="modal fade" id="editCommModal-{{ $plan->id }}" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog">
                            <form method="POST" action="{{ route('projects.communication-plan.update', ['project' => $project->id, 'communication_plan' => $plan->id]) }}">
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
                                            <input name="contributor_role" class="form-control" value="{{ $plan->contributor_role }}">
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
    @endsection