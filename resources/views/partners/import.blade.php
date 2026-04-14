@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4" style="background-color:whitesmoke; padding:20px; border-radius:10px;">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h5 class="mb-1">Import poslovnih partnera (Excel)</h5>
            <div class="text-muted small">
                Preuzmi template, popuni redove i uploaduj fajl. Svaki red može sadržati i kontakt.
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('partners.export-template') }}" class="btn btn-outline-dark">
                Preuzmi template
            </a>
            <a href="{{ route('partners.index') }}" class="btn btn-secondary">
                Nazad
            </a>
        </div>
    </div>

    @if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if($errors->any())
    <div class="alert alert-danger">
        @foreach($errors->all() as $e)
        <div>{{ $e }}</div>
        @endforeach
    </div>
    @endif

    <form method="POST" action="{{ route('partners.import') }}" enctype="multipart/form-data" class="card p-3">
        @csrf
        <div class="mb-3">
            <label class="form-label">Excel fajl (.xlsx)</label>
            <input type="file" name="file" class="form-control" required accept=".xlsx,.xls,.csv">
        </div>
        <button type="submit" class="btn btn-primary">
            Pokreni import
        </button>
    </form>

    @php $importErrors = session('import_errors') ?? []; @endphp
    @if(!empty($importErrors))
    <div class="mt-4">
        <h6>Greške (redovi koji nisu uvezeni)</h6>
        <div class="table-responsive bg-white rounded shadow-sm">
            <table class="table table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width:120px;">Red</th>
                        <th>Greška</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($importErrors as $err)
                    <tr>
                        <td>#{{ $err['row'] ?? '?' }}</td>
                        <td>{{ $err['error'] ?? 'Nepoznata greška' }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif
</div>
@endsection

