@extends('layouts.app')
@include('layouts.navigation')
@section('content')
<div class="container py-4">
    <h4>Priprema predmera (sortirano, količine, datumi)</h4>
    <p class="text-muted">Projekat: <strong>{{ $project->name }}</strong>
        @if($project->tender) | Tender: {{ $project->tender->name }} @endif
    </p>
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    <form method="POST" action="{{ route('dinamika.predmer-prepare.run', $project) }}" class="mb-4">
        @csrf
        <button type="submit" class="btn btn-primary">Učitaj poslednju Ponuda_N sa Drive-a</button>
        <a href="{{ route('dinamika.manage', $project) }}" class="btn btn-outline-secondary">Nazad</a>
    </form>
    @if(!empty($payload))
        @php $meta = $payload['meta'] ?? []; $rows = $payload['rows'] ?? []; @endphp
        <div class="card mb-3"><div class="card-body small">
            <div>Folder: <code>{{ $meta['folder_path'] ?? '' }}</code></div>
            <div>Verzija ponude: {{ $meta['verzija_br'] ?? '' }} | Redova: {{ count($rows) }}</div>
            @if(!empty($meta['kolicina_stats']))
            <div class="mt-1">
                @foreach($meta['kolicina_stats'] as $l => $c)
                    @if($c)<span class="badge bg-secondary me-1">{{ $l }}: {{ $c }}</span>@endif
                @endforeach
            </div>
            @endif
        </div></div>
        <div class="table-responsive">
            <table class="table table-sm table-striped">
                <thead>
                    <tr>
                        <th>#</th><th>R.br. poz.</th><th>Šifra</th><th>Opis</th><th>JM</th>
                        <th>Kol.pred</th><th>Kol.final</th><th>Status</th>
                        <th>Početak</th><th>Kraj</th><th>pocetak_ir</th><th>kraj_ir</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($rows as $row)
                    <tr @class(['table-warning' => ($row['kolicina_status'] ?? '') === 'needs_ai'])>
                        <td>{{ $row['sort_index'] ?? '' }}</td>
                        <td>{{ $row['redni_broj_pozicije'] ?? $row['pozicija_predmera'] ?? '' }}</td>
                        <td>{{ $row['sifra'] ?? '' }}</td>
                        <td>{{ \Illuminate\Support\Str::limit($row['opis_aktivnosti'] ?? '', 60) }}</td>
                        <td>{{ $row['jedinica_mere'] ?? '' }}</td>
                        <td>{{ $row['kolicina_predmer'] ?? '' }}</td>
                        <td>{{ $row['kolicina_final'] ?? '' }}</td>
                        <td title="{{ $row['kolicina_note'] ?? '' }}">{{ $row['kolicina_status'] ?? '' }}</td>
                        <td>{{ $row['planirani_pocetak'] ?? '' }}</td>
                        <td>{{ $row['planirani_kraj'] ?? '' }}</td>
                        <td>{{ $row['pocetak_ir'] ?? '' }}</td>
                        <td>{{ $row['kraj_ir'] ?? '' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
