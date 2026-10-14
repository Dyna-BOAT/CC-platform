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
        <div class="d-flex flex-wrap gap-2">
            @if(!empty($ownAlbum))
                @if(!empty($googleConnected))
                    <form method="POST" action="{{ route('user-photos.add', !empty($project) ? ['album' => $album, 'project_id' => $project->id] : $album) }}">
                        @csrf
                        <button class="btn btn-primary btn-sm" type="submit">Dodaj slike</button>
                    </form>
                @else
                    <a href="{{ route('google.user') }}" class="btn btn-dark btn-sm">Poveži Google i odobri slike</a>
                @endif
                <form method="POST" action="{{ route('user-photos.destroy', !empty($project) ? ['album' => $album, 'project_id' => $project->id] : $album) }}" onsubmit="return confirm(@json('Obrisati album „'.$album->title.'“ i slike u njemu?'));">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-outline-danger btn-sm" type="submit">Obriši album</button>
                </form>
            @endif
            <a href="{{ route('user-photos.index', !empty($project) ? ['project_id' => $project->id] : []) }}" class="btn btn-outline-secondary btn-sm">Svi albumi</a>
        </div>
    </div>

    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if(!empty($pickerPending))
        <div class="alert alert-info" id="photos-wait">
            Ako piše Couldn't open Google Photos, u pregledaču je drugi nalog. Zatvorite taj prozor i kliknite link ispod. Stari link ne otvarajte ponovo.
            <a class="alert-link" href="{{ $pickerUri }}" target="_blank" rel="noopener">Otvori Google Photos</a>
        </div>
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
                        <a href="{{ route('user-photos.image', array_filter(['album' => $album, 'photo' => $photo, 'project_id' => $project->id ?? null])) }}" target="_blank" rel="noopener">
                            <img src="{{ route('user-photos.image', array_filter(['album' => $album, 'photo' => $photo, 'project_id' => $project->id ?? null])) }}"
                                 alt="{{ $photo->filename }}"
                                 class="card-img-top"
                                 style="height: 180px; object-fit: cover;">
                        </a>
                        <div class="card-body p-2">
                            <div class="small text-truncate mb-1" title="{{ $photo->filename }}">{{ $photo->filename ?: 'Slika' }}</div>
                            @if($photo->taken_at)
                                <div class="small text-muted mb-2">{{ $photo->taken_at->format('d.m.Y') }}</div>
                            @endif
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

@if(!empty($pickerPending))
@push('scripts')
<script>
(function () {
    const uri = @json($pickerUri);
    if (uri) {
        window.open(uri, 'googleUserPhotos');
    }
    const url = @json(route('user-photos.poll'));
    let tries = 0;
    function poll() {
        if (tries++ > 40) return;
        fetch(url, { headers: { 'Accept': 'application/json' } })
            .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
            .then(function (payload) {
                const data = payload.data || {};
                if (data.done && data.url) {
                    window.location.href = data.url;
                    return;
                }
                if (data.error) {
                    const box = document.getElementById('photos-wait');
                    if (box) box.textContent = data.error;
                    return;
                }
                if (data.pending) setTimeout(poll, 4000);
            })
            .catch(function () { setTimeout(poll, 5000); });
    }
    setTimeout(poll, 4000);
})();
</script>
@endpush
@endif
