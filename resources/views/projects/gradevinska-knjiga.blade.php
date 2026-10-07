@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4" style="max-width: 900px;">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">Građevinska knjiga</h1>
            <p class="text-muted mb-0">{{ $project->name }} · redosled i poređenje po datumu sa slike</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('projects.foto-izvestaj', $project) }}" class="btn btn-outline-dark btn-sm">Foto za izveštaj</a>
            <a href="{{ route('projects.fotodokumentacija', $project) }}" class="btn btn-outline-secondary btn-sm">Fotodokumentacija</a>
        </div>
    </div>

    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if(($canManageSiteVision ?? false) && ! ($visionEnabled ?? false))
        <div class="alert alert-warning small mb-3">
            Vision AI trenutno nije uključen na ovom okruženju.
            U server <code>.env</code> dodaj <code>SITE_VISION_ENABLED=true</code> i
            <code>SITE_VISION_BASE_URL=…</code>, pa pokreni
            <code>php artisan config:clear</code>.
            Sačuvani unosi ispod ostaju vidljivi.
        </div>
    @endif

    @if($entries->isEmpty())
        <div class="alert alert-light border">
            Još nema AI unosa. Idi na <a href="{{ route('projects.foto-izvestaj', $project) }}">Foto za izveštaj</a>,
            označi priloge i klikni <strong>AI obradi</strong> (sliku po sliku).
        </div>
    @else
        <div class="vstack gap-3">
            @foreach($entries as $entry)
                <article class="card border-0 shadow-sm">
                    <div class="card-body">
                        <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                            <div>
                                <span class="badge text-bg-dark">#{{ $loop->iteration }}</span>
                                @if($entry->taken_at)
                                    <strong class="ms-1">{{ $entry->taken_at->format('d.m.Y H:i') }}</strong>
                                @else
                                    <span class="small text-muted ms-1">bez datuma snimka</span>
                                @endif
                                @if($entry->week_start)
                                    <span class="small text-muted ms-1">· nedelja {{ $entry->week_start->format('d.m.Y') }}</span>
                                @endif
                            </div>
                            <a href="{{ route('projects.foto-izvestaj.image', [$project, $entry]) }}" target="_blank" rel="noopener" class="small">Slika</a>
                        </div>
                        <div class="row g-3 align-items-start">
                            <div class="col-md-3">
                                <a href="{{ route('projects.foto-izvestaj.image', [$project, $entry]) }}" target="_blank" rel="noopener">
                                    <img src="{{ route('projects.foto-izvestaj.image', [$project, $entry]) }}"
                                         alt=""
                                         class="img-fluid rounded"
                                         style="max-height:140px;width:100%;object-fit:cover;">
                                </a>
                            </div>
                            <div class="col-md-9">
                                <h2 class="h6 mb-1">Unos za dnevnik</h2>
                                <p class="mb-2">{{ $entry->ai_diary_entry }}</p>
                                <h3 class="h6 text-muted mb-1">Elementi i napredak (vs prethodni snimak)</h3>
                                <p class="small text-muted mb-0" style="white-space:pre-line;">{{ $entry->ai_description }}</p>
                                @if($entry->qdrant_point_id)
                                    <div class="small text-success mt-2">Qdrant: indeksirano</div>
                                @elseif($entry->ai_error)
                                    <div class="small text-warning mt-2">{{ $entry->ai_error }}</div>
                                @endif
                            </div>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</div>
@endsection
