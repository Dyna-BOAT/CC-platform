@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3><i class="bi bi-calendar-check"></i> Dinamika izvođenja - Projekti</h3>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="card shadow-sm">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Izaberite projekat za upravljanje dinamikom</h5>
        </div>
        <div class="card-body">
            @if($projects->count() > 0)
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead class="table-light">
                            <tr>
                                <th>Naziv projekta</th>
                                <th>Zavodni broj</th>
                                <th>Tender</th>
                                <th>Lokacija</th>
                                <th>Status</th>
                                <th class="text-center">Akcije</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($projects as $project)
                                <tr>
                                    <td><strong>{{ $project->name }}</strong></td>
                                    <td>{{ $project->zavodni_broj ?? '-' }}</td>
                                    <td>{{ $project->tender->name ?? '-' }}</td>
                                    <td>{{ $project->grad ?? '-' }}, {{ $project->drzava ?? '-' }}</td>
                                    <td>
                                        <span class="badge bg-{{ $project->status === 'aktivan' ? 'success' : 'secondary' }}">
                                            {{ ucfirst($project->status ?? 'nepoznat') }}
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <a href="{{ route('dinamika.manage', $project->id) }}" 
                                           class="btn btn-sm btn-primary">
                                            <i class="bi bi-gear"></i> Upravljaj dinamikom
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="alert alert-info">
                    <i class="bi bi-info-circle"></i> Nema dostupnih projekata.
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
