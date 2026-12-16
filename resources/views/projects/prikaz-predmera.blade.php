@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="mb-0">Tenderska dokumentacija - Izvođenje</h4>
            <div class="text-muted small">{{ $project->name }}</div>
        </div>
        <a href="{{ route('projects.overview', $project) }}" class="btn btn-outline-secondary btn-sm">← Projekat</a>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <h5 class="card-title" title="Cene neće biti prikazane.">Predmer za izvođenje</h5>
            <p class="small text-muted">Fajlovi koje je koordinator projekta označio kao predmer za izvođenje.</p>
            @if($predmerZaIzvodjenje->isEmpty())
                <p class="mb-0">Još nema predmera označenog za izvođenje.</p>
            @else
                <ul class="list-group">
                    @foreach($predmerZaIzvodjenje as $doc)
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <span>{{ $doc->name }}</span>
                            @if($doc->file_id)
                                <a href="https://drive.google.com/file/d/{{ $doc->file_id }}/view" target="_blank" class="btn btn-sm btn-outline-primary">Otvori</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <h5 class="card-title">Dostupno za izvođenje</h5>
            <p class="small text-muted">Ovo su dokumenta tenderske dokumentacije koja je koordinator projekta označio. Folder finalne ponude nije među njima.</p>
            @if($zaIzvodjenje->isEmpty())
                <p class="mb-0">Još nema označenih dokumenata.</p>
                @if($canDefine)
                    <a href="{{ route('tender.folder', ['tender' => $tender, 'path' => 'Tenderi/'.$tender->name]) }}" class="btn btn-outline-dark btn-sm mt-2">
                        Označi na tenderskoj dokumentaciji
                    </a>
                @endif
            @else
                <ul class="list-group">
                    @foreach($zaIzvodjenje as $doc)
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <span>{{ $doc->name }}</span>
                            @if($doc->file_id)
                                <a href="https://drive.google.com/file/d/{{ $doc->file_id }}/view" target="_blank" class="btn btn-sm btn-outline-primary">Otvori</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if($canDefine)
                    <a href="{{ route('tender.folder', ['tender' => $tender, 'path' => 'Tenderi/'.$tender->name]) }}" class="btn btn-link btn-sm px-0 mt-2">Izmeni oznake</a>
                @endif
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <h5 class="card-title">Odobrena izlazna ponuda</h5>
            @if(!$finalPrefix)
                <p class="mb-0">Izlazna ponuda još nije konačno odobrena, pa folder finalne ponude nije određen.</p>
            @elseif(!empty($hideOutgoingPrices))
                <p class="small text-muted mb-2">Verzija {{ $approvedZip['verzija'] ?? '' }}. U ovom pregledu nema izlaznih cena. Namenjen je sektoru Izvođenje, osim direktora.</p>
                @if(!empty($approvedZip['files']))
                    <ul class="list-group mb-3">
                        @foreach($approvedZip['files'] as $fileName)
                            <li class="list-group-item">{{ $fileName }}</li>
                        @endforeach
                    </ul>
                @endif
                @if(!empty($approvedZip['available']))
                    <a href="{{ route('projects.prikaz-predmera.bez-cena', $project) }}" class="btn btn-sm btn-outline-primary">Preuzmi bez cena</a>
                @else
                    <p class="mb-0">ZIP odobrene ponude trenutno nije sačuvan za pregled bez cena.</p>
                @endif
            @elseif($canSeePrices)
                <p class="small text-muted">Folder se ne menja: {{ $finalPrefix }}</p>
                @if($finalError)
                    <p class="mb-0">{{ $finalError }}</p>
                @elseif($finalFiles === [])
                    <p class="mb-0">U folderu finalne ponude trenutno nema fajlova.</p>
                @else
                    <ul class="list-group">
                        @foreach($finalFiles as $file)
                            @php
                                $zipName = (string) ($approvedZip['name'] ?? '');
                                $isApprovedZip = ! empty($approvedZip['available']) && (
                                    ($zipName !== '' && strcasecmp((string) $file['name'], $zipName) === 0)
                                    || str_ends_with(strtolower((string) $file['name']), '.zip')
                                );
                            @endphp
                            <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                                <span class="text-break">{{ $file['name'] }}</span>
                                <span class="d-flex flex-wrap gap-2">
                                    @if($file['link'])
                                        <a href="{{ $file['link'] }}" target="_blank" class="btn btn-sm btn-outline-primary">Otvori sa cenama</a>
                                    @endif
                                    @if($isApprovedZip)
                                        <a href="{{ route('projects.prikaz-predmera.bez-cena', $project) }}" class="btn btn-sm btn-outline-dark">Otvori bez cena</a>
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            @else
                <p class="mb-0">Predmer sa cenama je u folderu finalne ponude i ostaje tamo. Tokom izvođenja taj predmer sa cenama vide direktori, koordinator projekta, tehnička priprema, admin i superadmin.</p>
            @endif
        </div>
    </div>
</div>
@endsection
