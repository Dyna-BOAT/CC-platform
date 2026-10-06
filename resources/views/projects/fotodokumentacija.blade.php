@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4" style="max-width: 1100px;">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">Fotodokumentacija</h1>
            <p class="text-muted mb-0">{{ $project->name }}</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if($canAdd)
                <a href="{{ route('user-photos.index', ['project_id' => $project->id]) }}" class="btn btn-primary btn-sm">Dodaj slike</a>
            @endif
            <a href="{{ route('projects.overview', $project) }}" class="btn btn-outline-secondary btn-sm">Projekat</a>
        </div>
    </div>

    <p class="small text-muted">Rukovodioci pune slike radova sa svojih albuma. Koordinator projekta i direktori ovde pregledaju fotodokumentaciju. Slike dodaje verifikovan korisnik projekta.</p>

    @unless($tableReady)
        <div class="alert alert-warning">Fotodokumentacija još nije uključena. Na serveru pokrenite migraciju.</div>
    @endunless

    @if($groups->isEmpty())
        <div class="alert alert-light border">Još nema slika na ovom projektu.</div>
    @else
        @foreach($groups as $name => $photos)
            <h2 class="h6 mt-4">{{ $name }}</h2>
            <div class="row g-3">
                @foreach($photos as $photo)
                    <div class="col-6 col-md-4 col-lg-3">
                        <a href="{{ route('projects.foto-izvestaj.image', [$project, $photo]) }}" target="_blank" rel="noopener" class="card h-100 border-0 shadow-sm text-decoration-none text-dark">
                            <img src="{{ route('projects.foto-izvestaj.image', [$project, $photo]) }}"
                                 alt="{{ $photo->filename }}"
                                 class="card-img-top"
                                 style="height: 160px; object-fit: cover;">
                            <div class="card-body p-2 small">
                                <div class="text-truncate">{{ $photo->filename ?: 'Slika' }}</div>
                                @if($hasTakenAt && $photo->taken_at)
                                    <div class="text-muted">{{ $photo->taken_at->format('d.m.Y') }}</div>
                                @endif
                                @if($photo->week_start)
                                    <div class="text-muted">Nedelja {{ $photo->week_start->format('d.m.Y') }}</div>
                                @endif
                            </div>
                        </a>
                    </div>
                @endforeach
            </div>
        @endforeach
    @endif
</div>
@endsection
