@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="h4 fw-bold mb-1">Pregled predmera</h2>
            <p class="text-muted mb-0">Tender: <strong>{{ $tender->name }}</strong></p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('tender.folder', ['tender' => $tender, 'path' => 'Tenderi/'.$tender->name]) }}" class="btn btn-outline-primary btn-sm">
                Tenderska dokumentacija / komentari
            </a>
            <a href="{{ route('tenders.index') }}" class="btn btn-outline-secondary btn-sm">Nazad na tendere</a>
        </div>
    </div>

    <div class="alert alert-info py-2">
        Dostupan je originalni predmer za pregled i kopiranje ćelija.
        Sadržaj se ne menja. Cene, ponuđači i objavljivanje nisu dostupni.
        Komentare ostavljate u tenderskoj dokumentaciji, uz svaki dokument.
    </div>

    <div class="table-responsive border rounded">
        <table class="table table-striped align-middle mb-0">
            <thead class="table-dark">
                <tr>
                    <th>Analiza</th>
                    <th>Datum</th>
                    <th>Pozicije</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($comparisons as $comparison)
                    <tr>
                        <td>{{ $comparison->title ?: 'Analiza #'.$comparison->id }}</td>
                        <td>{{ optional($comparison->created_at)->format('d.m.Y H:i') ?? '—' }}</td>
                        <td>{{ $comparison->lines_count }}</td>
                        <td>
                            <span class="badge {{ $comparison->status === 'ready' ? 'bg-success' : 'bg-secondary' }}">
                                {{ $comparison->status === 'ready' ? 'Spremna' : 'U obradi' }}
                            </span>
                        </td>
                        <td class="text-end">
                            <a href="{{ route('offer-comparison.show', ['comparison' => $comparison, 'prikaz' => '1']) }}" class="btn btn-sm btn-primary" target="_blank" rel="noopener">
                                Otvori analizu
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4">
                            Još nema pripremljenog predmera za ovaj tender.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $comparisons->links() }}</div>
</div>
@endsection
