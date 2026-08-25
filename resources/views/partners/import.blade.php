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
            <a href="{{ route('uputstvo.import-poslovnih-partnera') }}" class="btn btn-outline-info">
                Uputstvo
            </a>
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

    <div class="card p-3 mt-3">
        <h6 class="mb-2">Nove kolone (taksonomija)</h6>
        <ul class="small mb-2">
            <li><code>partner_tip</code> — uloga: <code>investitor</code>, <code>podizvodjac</code>, <code>dobavljac</code>, <code>projektant</code>, <code>ostalo</code></li>
            <li><code>partner_tip_partnera</code> — tip partnera (jedan ili više, odvojeno sa <code>|</code> ili <code>;</code>)</li>
            <li><code>partner_delatnost</code> — delatnost (jedna ili više, odvojeno sa <code>|</code> ili <code>;</code>)</li>
            <li><code>partner_primarna_delatnost</code> — slobodan opis</li>
            <li><code>partner_status</code> — <code>proveriti_bilanse</code>, <code>aktivan</code>, <code>potencijalni_partner</code>, <code>nije_za_saradnju</code></li>
            <li><code>partner_prihod_2025</code> / <code>partner_broj_zaposlenih</code> — uvoze se samo za uloge <strong>Istraživanje i razvoj</strong> i <strong>admin</strong></li>
        </ul>
        <div class="text-muted small mb-0">
            Više tipova/delatnosti ne odvajaj zarezom (nazivi delatnosti sadrže zareze) — koristi <code>|</code>.
            Detalji i lista dozvoljenih vrednosti: <a href="{{ route('uputstvo.import-poslovnih-partnera') }}">uputstvo</a>.
        </div>
    </div>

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
