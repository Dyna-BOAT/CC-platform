@extends('layouts.app')
@include('layouts.navigation')
@section('content')
<div class="p-5">
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    <div class="mb-3">
        <a href="{{ route('finances.bilans-uspeha') }}" class="btn btn-sm btn-outline-primary">Bilans uspeha (stavke / mapiranje)</a>
    </div>
    <div class="accordion p-0 bg-transparent" id="accordionProjects">
        @foreach($projectsCollection as $project)
        <div class="accordion-item border-bottom mb-4 border-gray-300">
            <h2 class="accordion-header" id="headingOne">
                <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#collapse{{ $project->poject_id }}" aria-expanded="true" aria-controls="collapseOne" style=" background-color:beige">
                    {{ $project->naziv_projekta }}
                </button>
            </h2>
            <div id="collapse{{ $project->poject_id }}" class="accordion-collapse collapse show" aria-labelledby="headingOne" data-bs-parent="#accordionProjects">
                <div class="accordion-body p-0 bg-transparent" style="background: none;">
                    <div class="container mt-3">
                        <div class="row">
                            <div class="col-md-6">
                                <table class="table table-bordered bg-light">
                                    <tbody>
                                        <tr>
                                            <th scope="row">Ukupno</th>
                                            <td></td>
                                        </tr>
                                        <tr>
                                            <th scope="row">Potražuje</th>
                                            <td>{{ $project->ukupno_potrazuje }}</td>
                                        </tr>
                                        <tr>
                                            <th scope="row">Duguje</th>
                                            <td>{{ $project->ukupno_duguje }}</td>
                                        </tr>
                                        <tr>
                                            <th scope="row">Razlika</th>
                                            <td>{{ $project->ukupno_potrazuje - $project->ukupno_duguje }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <div class="col-md-6">
                                <table class="table table-bordered bg-light">
                                    <tbody>
                                        <tr>
                                            <th scope="row" class="col-md-6">Ukupno planirano</th>
                                            <td class="col-md-6"></td>
                                        </tr>
                                        <tr>
                                            <th scope="row" class="col-md-6">Planirano ulozeno + troškovi preduzeća</th>
                                            <td class="col-md-6"></td>
                                        </tr>
                                        <tr>
                                            <th scope="row" class="col-md-6">Planirano utrošeno</th>
                                            <td class="col-md-6"></td>
                                        </tr>
                                        <tr>
                                            <th scope="row" class="col-md-6">Razlika</th>
                                            <td class="col-md-6"></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="text-center">
                        <a href="{{ route('finances.finansijskiPresek', $project->poject_id) }}" class="btn btn-sm btn-outline-dark"
                            style="padding: 5px; margin:10px;"
                            onmouseover="this.style.backgroundColor='#053374ff'"
                            onmouseout="this.style.backgroundColor='white'">Pogledaj po poslovnom partneru</a>
                    </div>
                </div>
            </div>

        </div>
        @endforeach
    </div>
</div>
@endsection