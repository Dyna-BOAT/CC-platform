@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3><i class="bi bi-file-text"></i> Ugovori sa investitorom - {{ $project->name }}</h3>
        <a href="{{ route('ugovor-investitor.create', $project->id) }}" class="btn btn-sm btn-warning btn-outline-dark">
            <i class="bi bi-plus-circle"></i> Novi ugovor
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if($ugovori->isEmpty())
        <div class="alert alert-info">
            <i class="bi bi-info-circle"></i> Još nema ugovora sa investitorom za ovaj projekat.
        </div>
    @else
        <div class="row">
            @foreach($ugovori as $ugovor)
            <div class="col-md-12 mb-3">
                <div class="card shadow-sm">
                    <div class="card-header bg-warning text-dark d-flex justify-content-between align-items-center">
                        <div>
                            <h5 class="mb-0">
                                <i class="bi bi-file-earmark-text"></i> 
                                {{ $ugovor->poslovniPartner->naziv ?? 'N/A' }}
                            </h5>
                            <small>Kreiran: {{ $ugovor->created_at->format('d.m.Y H:i') }}</small>
                        </div>
                        <div class="btn-group">
                            <a href="{{ route('ugovor-investitor.edit', ['projectID' => $project->id, 'ugovorId' => $ugovor->id]) }}" 
                               class="btn btn-sm btn-light">
                                <i class="bi bi-pencil"></i> Izmeni
                            </a>
                            <a href="{{ route('ugovor-investitor.aneksi', ['projectID' => $project->id, 'ugovorId' => $ugovor->id]) }}" 
                               class="btn btn-sm btn-warning">
                                <i class="bi bi-file-plus"></i> Aneksi ({{ $ugovor->anexi->count() }})
                            </a>
                            @if(\App\Support\UgovorInvestitorAccess::canDelete(auth()->user(), $ugovor))
                            <form method="POST" action="{{ route('ugovor-investitor.delete', ['projectID' => $project->id, 'ugovorId' => $ugovor->id]) }}" 
                                  style="display:inline;"
                                  onsubmit="return confirm('Da li ste sigurni da želite da obrišete ovaj ugovor?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-danger">
                                    <i class="bi bi-trash"></i> Obriši
                                </button>
                            </form>
                            @endif
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <p class="mb-1"><strong>Vrednost ugovora:</strong> {{ number_format($ugovor->vrednost_ugovora ?? 0, 2, ',', '.') }} {{ $ugovor->valuta }}</p>
                                @if($ugovor->avans !== null)
                                    <p class="mb-1"><strong>Avans:</strong> {{ $ugovor->avans }}%</p>
                                @endif
                                @if($ugovor->depozit !== null)
                                    <p class="mb-1"><strong>Depozit:</strong> {{ $ugovor->depozit }}%</p>
                                @endif
                                @if($ugovor->dana_od_datuma_prometa !== null)
                                    <p class="mb-1"><strong>Rok plaćanja (za datum prometa):</strong> {{ $ugovor->dana_od_datuma_prometa }} dana</p>
                                @endif
                                <p class="mb-1"><strong>Period:</strong> 
                                    {{ $ugovor->pocetak?->format('d.m.Y') ?? 'N/A' }} - 
                                    {{ $ugovor->kraj?->format('d.m.Y') ?? 'N/A' }}
                                </p>
                                <p class="mb-1"><strong>Uslovi plaćanja:</strong> {{ $ugovor->valuta_placanja ?? 'N/A' }}</p>
                            </div>
                            <div class="col-md-6">
                                <p class="mb-1"><strong>Predmet ugovora:</strong></p>
                                <p class="text-muted">{{ Str::limit($ugovor->predmet_ugovora ?? 'N/A', 150) }}</p>
                                
                                @if($ugovor->ugovor_dokument_google_file_id)
                                    <a href="https://drive.google.com/file/d/{{ $ugovor->ugovor_dokument_google_file_id }}/view" 
                                       target="_blank" class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-file-pdf"></i> Pogledaj dokument
                                    </a>
                                @endif
                            </div>
                        </div>

                        @if($ugovor->anexi->count() > 0)
                        <hr>
                        <h6 class="text-muted mb-3"><i class="bi bi-files"></i> Aneksi:</h6>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead class="table-light">
                                    <tr>
                                        <th>Datum</th>
                                        <th>Vrednost</th>
                                        <th>Period</th>
                                        <th>Predmet</th>
                                        <th>Dokument</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($ugovor->anexi as $anex)
                                    <tr>
                                        <td>{{ $anex->created_at->format('d.m.Y') }}</td>
                                        <td>{{ number_format($anex->vrednost_ugovora ?? 0, 2, ',', '.') }} {{ $anex->valuta_placanja ?? 'RSD' }}</td>
                                        <td>
                                            {{ $anex->pocetak?->format('d.m.Y') ?? '' }} - 
                                            {{ $anex->kraj?->format('d.m.Y') ?? '' }}
                                        </td>
                                        <td>{{ Str::limit($anex->predmet_ugovora ?? '', 50) }}</td>
                                        <td>
                                            @if($anex->ugovor_dokument_id)
                                                <a href="https://drive.google.com/file/d/{{ $anex->ugovor_dokument_id }}/view" 
                                                   target="_blank" class="btn btn-sm btn-outline-secondary">
                                                    <i class="bi bi-file-pdf"></i>
                                                </a>
                                            @endif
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
            @endforeach
        </div>
    @endif
</div>
@endsection
