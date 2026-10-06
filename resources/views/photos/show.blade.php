@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4" style="max-width: 1100px;">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">{{ $album->title }}</h1>
            <p class="text-muted mb-0">{{ $album->photos->count() }} slika · {{ auth()->user()->name }}</p>
        </div>
        <a href="{{ route('user-photos.index') }}" class="btn btn-outline-secondary btn-sm">Svi albumi</a>
    </div>

    @if($album->photos->isEmpty())
        <div class="alert alert-light border">Ovaj album nema slika.</div>
    @else
        <div class="row g-3">
            @foreach($album->photos as $photo)
                <div class="col-6 col-md-4 col-lg-3">
                    <a href="{{ route('user-photos.image', [$album, $photo]) }}" target="_blank" rel="noopener" class="card h-100 border-0 shadow-sm text-decoration-none">
                        <img src="{{ route('user-photos.image', [$album, $photo]) }}"
                             alt="{{ $photo->filename }}"
                             class="card-img-top"
                             style="height: 180px; object-fit: cover;">
                        <div class="card-body p-2 small text-dark text-truncate">{{ $photo->filename ?: 'Slika' }}</div>
                    </a>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
