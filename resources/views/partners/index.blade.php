@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h5>Poslovni Partneri</h5>
        <div class="d-flex gap-2">
            <a href="{{ route('partners.import.form') }}" class="btn btn-outline-dark">Import (Excel)</a>
            <a href="{{ route('partners.export-template') }}" class="btn btn-outline-secondary">Template</a>
            <a href="{{ route('partners.create') }}" class="btn btn-primary">Dodaj Novog Partnera</a>
        </div>
    </div>

    <!-- Search and Filter Form -->
    <form method="GET" action="{{ route('partners.index') }}" class="card p-3 mb-4">
        <div class="row g-3">
            <div class="col-md-6">
                <label for="search" class="form-label">Pretraga po nazivu</label>
                <input type="text" 
                       name="search" 
                       id="search" 
                       class="form-control" 
                       placeholder="Unesite naziv partnera..."
                       value="{{ request('search') }}">
            </div>
            <div class="col-md-4">
                <label for="tip" class="form-label">Tip partnera</label>
                <select name="tip" id="tip" class="form-select">
                    <option value="">Svi tipovi</option>
                    <option value="investitor" {{ request('tip') == 'investitor' ? 'selected' : '' }}>Investitor</option>
                    <option value="podizvodjac" {{ request('tip') == 'podizvodjac' ? 'selected' : '' }}>Podizvođač</option>
                    <option value="dobavljac" {{ request('tip') == 'dobavljac' ? 'selected' : '' }}>Dobavljač</option>
                    <option value="projektant" {{ request('tip') == 'projektant' ? 'selected' : '' }}>Projektant</option>
                </select>
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-outline-dark w-100">Pretraži</button>
            </div>
        </div>
        @if(request('search') || request('tip'))
        <div class="mt-2">
            <a href="{{ route('partners.index') }}" class="btn btn-sm btn-secondary">Očisti filtere</a>
        </div>
        @endif
    </form>

    @if($partners->isEmpty())
    <div class="alert alert-info">Nema rezultata za zadatu pretragu.</div>
    @else
    <table class="table table-striped">
        <thead>
            <tr>
                <th>Naziv</th>
                <th>Primarna delatnost</th>
                <th>PIB</th>
                <th>Tip</th>
                <th>Status</th>
                <th>Poslednja promena</th>
                <th>Akcije</th>
            </tr>
        </thead>
        <tbody>
            @foreach($partners as $partner)
            <tr>
                <td>
                    <div class="fw-semibold">{{ $partner->naziv }}</div>
                    @if(!empty($partner->email))
                        <div class="small text-muted">{{ $partner->email }}</div>
                    @endif
                    @if(!empty($partner->website))
                        <div class="small">
                            <a href="{{ \Illuminate\Support\Str::startsWith($partner->website, ['http://','https://']) ? $partner->website : ('https://' . $partner->website) }}"
                               target="_blank" rel="noopener noreferrer">
                                {{ $partner->website }}
                            </a>
                        </div>
                    @endif
                </td>
                <td style="min-width:220px;">
                    <div class="small" style="white-space: pre-wrap;">{{ \Illuminate\Support\Str::limit((string)($partner->primarna_delatnost ?? ''), 250) }}</div>
                </td>
                <td>{{ $partner->pib }}</td>
                <td>{{ ucfirst($partner->tip) }}</td>
                <td style="min-width:190px;">
                    @php
                        $st = (string)($partner->partner_status ?? '');
                        $badge = match ($st) {
                            'proveriti_bilanse' => ['label' => 'Proveriti bilanse', 'class' => 'text-bg-warning'],
                            'aktivan' => ['label' => 'Aktivan', 'class' => 'text-bg-success'],
                            'potencijalni_partner' => ['label' => 'Potencijalni partner', 'class' => 'text-bg-info'],
                            'nije_za_saradnju' => ['label' => 'Nije za saradnju', 'class' => 'text-bg-danger'],
                            default => ['label' => '—', 'class' => 'text-bg-secondary'],
                        };
                    @endphp
                    <span class="badge {{ $badge['class'] }}">{{ $badge['label'] }}</span>
                    @if(!empty($partner->partner_status_komentar))
                        <div class="small text-muted mt-1" style="white-space: pre-wrap;">{{ \Illuminate\Support\Str::limit((string)$partner->partner_status_komentar, 200) }}</div>
                    @endif
                </td>
                <td>{{ $partner->updatedBy ? $partner->updatedBy->name : 'N/A' }} ({{ $partner->updated_at ? $partner->updated_at->format('d.m.Y H:i') : 'N/A' }})</td>
                <td>
                    <a href="{{ route('poslovni-partner.panel', $partner) }}" class="btn btn-sm btn-info">Prikaži</a>
                    <a href="{{ route('partners.edit', $partner) }}" class="btn btn-sm btn-warning">Izmeni</a>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @endif
</div>
@endsection