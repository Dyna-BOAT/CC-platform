@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h3 class="mb-1"><i class="bi bi-file-earmark-pdf"></i> Planovi objekta (PDF/JPG)</h3>
            <p class="text-muted mb-0">Projekat: <strong>{{ $project->name }}</strong></p>
        </div>
        <a href="{{ route('dinamika.manage', ['project' => $project->id]) }}" class="btn btn-outline-secondary btn-sm">
            Nazad na Dinamiku
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="card shadow-sm mb-4">
        <div class="card-header bg-light"><strong>Dodaj plan</strong></div>
        <div class="card-body">
            <form method="POST" action="{{ route('dinamika.plan-files.upload', ['project' => $project->id]) }}" enctype="multipart/form-data">
                @csrf
                <div class="row g-3 align-items-end">
                    <div class="col-md-8">
                        <label class="form-label">Fajl (PDF/JPG/PNG, max 20MB)</label>
                        <input type="file" name="plan_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png" required>
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-primary w-100">Upload plana</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-light"><strong>Dostupni planovi</strong></div>
        <div class="card-body">
            @if($files->isEmpty())
                <div class="text-muted">Nema dodatih planova.</div>
            @else
                <div class="table-responsive">
                    <table class="table table-sm table-bordered">
                        <thead class="table-light">
                            <tr>
                                <th>Naziv</th>
                                <th>Veličina (KB)</th>
                                <th>Datum</th>
                                <th>Link</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($files as $file)
                                <tr>
                                    <td>{{ $file['name'] }}</td>
                                    <td>{{ number_format($file['size_kb'], 2, ',', '.') }}</td>
                                    <td>{{ $file['updated_at']->format('d.m.Y H:i') }}</td>
                                    <td>
                                        <a href="{{ $file['url'] }}" target="_blank" class="btn btn-sm btn-outline-primary">
                                            Otvori
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

