@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3><i class="bi bi-file-earmark-plus"></i> Aneksi ugovora - {{ $project->name }}</h3>
            <p class="text-muted mb-0">
                Investitor: <strong>{{ $ugovor->poslovniPartner->naziv ?? 'N/A' }}</strong>
            </p>
        </div>
        <div>
            <a href="{{ route('ugovor-investitor.lista', $project->id) }}" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Nazad na listu ugovora
            </a>
            <a href="{{ route('anex-ugovor-investitor.create', $project->id) }}" 
               class="btn btn-primary">
                <i class="bi bi-plus-circle"></i> Dodaj novi aneks
            </a>
        </div>
    </div>

    {{-- Osnovne informacije o ugovoru --}}
    <div class="card mb-4">
        <div class="card-header bg-light">
            <h5 class="mb-0"><i class="bi bi-file-text"></i> Osnovni ugovor</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-3">
                    <small class="text-muted">Vrednost ugovora</small>
                    <p class="mb-0"><strong>{{ number_format($ugovor->vrednost_ugovora ?? 0, 2, ',', '.') }} {{ $ugovor->valuta ?? 'RSD' }}</strong></p>
                </div>
                <div class="col-md-3">
                    <small class="text-muted">Period</small>
                    <p class="mb-0">{{ $ugovor->pocetak?->format('d.m.Y') ?? 'N/A' }} - {{ $ugovor->kraj?->format('d.m.Y') ?? 'N/A' }}</p>
                </div>
                <div class="col-md-3">
                    <small class="text-muted">Uslovi plaćanja</small>
                    <p class="mb-0">{{ $ugovor->valuta_placanja ?? 'N/A' }}</p>
                </div>
                @if($ugovor->dana_od_datuma_prometa !== null)
                <div class="col-md-3">
                    <small class="text-muted">Rok plaćanja (za datum prometa)</small>
                    <p class="mb-0"><strong>{{ $ugovor->dana_od_datuma_prometa }} dana</strong></p>
                </div>
                @endif
                <div class="col-md-3">
                    <small class="text-muted">Dokument</small>
                    <p class="mb-0">
                        @if($ugovor->ugovor_dokument_google_file_id)
                            <a href="https://drive.google.com/file/d/{{ $ugovor->ugovor_dokument_google_file_id }}/view" 
                               target="_blank" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-file-pdf"></i> Pregled
                            </a>
                        @else
                            <span class="text-muted">Nije uploadovan</span>
                        @endif
                    </p>
                </div>
            </div>
            @if($ugovor->predmet_ugovora)
            <hr>
            <div>
                <small class="text-muted">Predmet ugovora</small>
                <p class="mb-0">{{ $ugovor->predmet_ugovora }}</p>
            </div>
            @endif
        </div>
    </div>

    {{-- Lista aneksa --}}
    @if($ugovor->anexi->count() > 0)
        <h4 class="mb-3"><i class="bi bi-files"></i> Lista aneksa ({{ $ugovor->anexi->count() }})</h4>
        
        <div class="row g-3">
            @foreach($ugovor->anexi as $index => $anex)
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h6 class="mb-0">
                            <span class="badge bg-primary">Aneks {{ $index + 1 }}</span>
                            {{ $anex->created_at->format('d.m.Y') }}
                        </h6>
                        <div class="btn-group btn-group-sm">
                            <a href="{{ route('anex-ugovor-investitor.edit', [$project->id, $anex->id]) }}" 
                               class="btn btn-outline-secondary">
                                <i class="bi bi-pencil"></i> Izmeni
                            </a>
                            <button type="button" class="btn btn-outline-danger" 
                                    onclick="if(confirm('Da li ste sigurni da želite da obrišete ovaj aneks?')) { alert('Funkcionalnost brisanja aneksa još nije implementirana'); }"> 
                                <i class="bi bi-trash"></i>
                            </button>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <div class="row">
                                <div class="col-6">
                                    <small class="text-muted">Vrednost</small>
                                    <p class="mb-0"><strong>{{ number_format($anex->vrednost_ugovora ?? 0, 2, ',', '.') }} {{ $anex->valuta_placanja ?? 'RSD' }}</strong></p>
                                </div>
                                <div class="col-6">
                                    <small class="text-muted">Period</small>
                                    <p class="mb-0">
                                        {{ $anex->pocetak?->format('d.m.Y') ?? 'N/A' }} - 
                                        {{ $anex->kraj?->format('d.m.Y') ?? 'N/A' }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        @if($anex->predmet_ugovora)
                        <div class="mb-3">
                            <small class="text-muted">Predmet aneksa</small>
                            <p class="mb-0">{{ Str::limit($anex->predmet_ugovora, 100) }}</p>
                        </div>
                        @endif

                        @if($anex->uslovi_placanja)
                        <div class="mb-3">
                            <small class="text-muted">Uslovi plaćanja</small>
                            <p class="mb-0">{{ Str::limit($anex->uslovi_placanja, 80) }}</p>
                        </div>
                        @endif

                        @if($anex->ugovor_dokument_id)
                        <div class="mt-3">
                            <a href="https://drive.google.com/file/d/{{ $anex->ugovor_dokument_id }}/view" 
                               target="_blank" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-file-pdf"></i> Pogledaj dokument
                            </a>
                        </div>
                        @endif
                    </div>
                </div>
            </div>
            @endforeach
        </div>
    @else
        <div class="alert alert-info">
            <i class="bi bi-info-circle"></i> Još nema aneksa za ovaj ugovor.
            <a href="{{ route('anex-ugovor-investitor.create', $project->id) }}" class="alert-link">
                Dodajte prvi aneks
            </a>
        </div>
    @endif
</div>
@endsection
