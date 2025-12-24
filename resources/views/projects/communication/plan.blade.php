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
                        <th>Email  </th>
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
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endsection