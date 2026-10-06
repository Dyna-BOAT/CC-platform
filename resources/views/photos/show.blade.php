@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4" style="max-width: 1100px;">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">{{ $album->title }}</h1>
            <p class="text-muted mb-0">
                {{ $album->photos->count() }} slika
                @if(!empty($project))
                    · prilog projekta {{ $project->name }}, nedelja od {{ \Carbon\Carbon::parse($weekStart)->format('d.m.Y') }}
                @endif
            </p>
        </div>
        <a href="{{ route('user-photos.index', !empty($project) ? ['project_id' => $project->id] : []) }}" class="btn btn-outline-secondary btn-sm">Svi albumi</a>
    </div>

    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if($album->photos->isEmpty())
        <div class="alert alert-light border">Ovaj album nema slika.</div>
    @else
        <div class="row g-3">
            @foreach($album->photos as $photo)
                @php
                    $attached = !empty($project) && $attachedMediaIds->contains($photo->google_media_id);
                @endphp
                <div class="col-6 col-md-4 col-lg-3">
                    <div class="card h-100 border-0 shadow-sm">
                        <a href="{{ route('user-photos.image', [$album, $photo]) }}" target="_blank" rel="noopener">
                            <img src="{{ route('user-photos.image', [$album, $photo]) }}"
                                 alt="{{ $photo->filename }}"
                                 class="card-img-top"
                                 style="height: 180px; object-fit: cover;">
                        </a>
                        <div class="card-body p-2">
                            <div class="small text-truncate mb-2" title="{{ $photo->filename }}">{{ $photo->filename ?: 'Slika' }}</div>
                            @if(!empty($project))
                                @if($attached)
                                    <div class="badge bg-success mb-2">Prilog projekta</div>
                                @endif
                                <form method="POST" action="{{ route('user-photos.prilog', ['album' => $album, 'photo' => $photo, 'project_id' => $project->id]) }}">
                                    @csrf
                                    <button class="btn btn-sm {{ $attached ? 'btn-outline-secondary' : 'btn-dark' }} w-100" type="submit">
                                        {{ $attached ? 'Skini prilog' : 'Prilog projekta' }}
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
