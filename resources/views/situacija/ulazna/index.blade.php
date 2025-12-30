@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <h2 class="mb-4">Situacija Ulazna</h2>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <form method="POST" action="{{ route('situacija.ulazna.store') }}" enctype="multipart/form-data" class="mb-4">
        @csrf
        <div class="row">
            <div class="col-md-3">
                <input type="text" name="naziv" class="form-control mb-2" placeholder="Naziv" required>
                <input type="text" name="bar" class="form-control mb-2" placeholder="Bar">
            </div>
            <div class="col-md-3">
                <textarea name="opis" class="form-control mb-2" placeholder="Opis"></textarea>
            </div>
            <div class="col-md-3">
                <select name="project_id" class="form-control mb-2" required>
                    <option value="">Izaberi projekat</option>
                    @foreach($projects as $project)
                        <option value="{{ $project->id }}">{{ $project->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <select name="grupa_radova_id" class="form-control mb-2">
                    <option value="">Grupa radova</option>
                    @foreach($planUgovaranja as $plan)
                        @if($plan->grupaRadova)
                            <option value="{{ $plan->grupaRadova->id }}">{{ $plan->grupaRadova->naziv }}</option>
                        @endif
                    @endforeach
                </select>
                <select name="vrsta_radova_id" class="form-control mb-2">
                    <option value="">Vrsta radova</option>
                    @foreach($planUgovaranja as $plan)
                        @if($plan->vrstaRadova)
                            <option value="{{ $plan->vrstaRadova->id }}">{{ $plan->vrstaRadova->naziv }}</option>
                        @endif
                    @endforeach
                </select>
                <select name="pozicija_radova_id" class="form-control mb-2">
                    <option value="">Pozicija radova</option>
                    @foreach($planUgovaranja as $plan)
                        @if($plan->pozicijaRadova)
                            <option value="{{ $plan->pozicijaRadova->id }}">{{ $plan->pozicijaRadova->naziv ?? $plan->pozicijaRadova->opis }}</option>
                        @endif
                    @endforeach
                </select>
            </div>
        </div>
        <div class="row mb-3">
            <div class="col-md-3">
                <input type="file" name="file" class="form-control">
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-warning">Dodaj Situaciju</button>
            </div>
        </div>
    </form>

    <h4>Lista Situacija</h4>
    <table class="table table-bordered">
        <thead>
            <tr>
                <th>ID</th>
                <th>Naziv</th>
                <th>Bar</th>
                <th>Opis</th>
                <th>Projekat</th>
                <th>Grupa</th>
                <th>Vrsta</th>
                <th>Pozicija</th>
                <th>Fajl</th>
            </tr>
        </thead>
        <tbody>
            @foreach($situacije as $s)
                <tr>
                    <td>{{ $s->id }}</td>
                    <td>{{ $s->naziv }}</td>
                    <td>{{ $s->bar }}</td>
                    <td>{{ $s->opis }}</td>
                    <td>{{ $s->project->name ?? '-' }}</td>
                    <td>{{ $s->grupaRadova->naziv ?? '-' }}</td>
                    <td>{{ $s->vrstaRadova->naziv ?? '-' }}</td>
                    <td>{{ $s->pozicijaRadova->naziv ?? $s->pozicijaRadova->opis ?? '-' }}</td>
                    <td>
                        @if($s->file_path)
                            <a href="{{ asset('storage/'.$s->file_path) }}" target="_blank">Pogledaj fajl</a>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
