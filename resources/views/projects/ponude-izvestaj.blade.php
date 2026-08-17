@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4">
    <h1 class="h4 mb-1">Izveštaji (ponude)</h1>
    <p class="text-muted small mb-4">Projekat: <strong>{{ $project->name }}</strong>
        @if($project->tender_id)
            · Tender ID: {{ $project->tender_id }}
        @endif
    </p>

    @if(!empty($payload['warning']))
        <div class="alert alert-warning">{{ $payload['warning'] }}</div>
    @endif

    @if($project->tender_id)
        <div class="d-flex flex-wrap gap-2 mb-4">
            <a href="{{ route('lista-upita-ponuda', $project->tender_id) }}" class="btn btn-sm btn-outline-dark">Lista upita i ponuda</a>
            <a href="{{ route('analiza.ponuda', ['tender' => $project->tender_id]) }}" class="btn btn-sm btn-outline-dark">Saglasnosti na ponude</a>
        </div>
    @endif

    <div class="table-responsive border rounded">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width:32%">Pokazatelj</th>
                    <th style="width:10%" class="text-end">Vrednost</th>
                    <th>Objašnjenje (MVP)</th>
                </tr>
            </thead>
            <tbody>
                @foreach($payload['metrics'] ?? [] as $row)
                <tr>
                    <td class="fw-medium">{{ $row['label'] ?? '' }}</td>
                    <td class="text-end font-monospace">{{ $row['value'] ?? '—' }}</td>
                    <td class="small text-muted">{{ $row['hint'] ?? '' }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <p class="small text-muted mt-3 mb-0">
        Podaci se keširaju 2 minuta po projektu. Za tačan broj poslatih e-mail upita potrebna je posebna evidencija (faza 2).
    </p>
</div>
@endsection
