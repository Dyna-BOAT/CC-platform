@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4" style="max-width: 1100px;">
    <div class="mb-3">
            <h1 class="h4 mb-1">{{ !empty($project) && empty($ownAlbum) ? 'Album rukovodioca AG' : 'Moji albumi' }}</h1>
            @if(!empty($project) && empty($ownAlbum))
                @if(($albumLeads ?? collect())->isNotEmpty())
                    <p class="text-muted mb-0">
                        Projekat {{ $project->name }}.
                        Albumi rukovodilaca radova na gradilištu AG:
                        {{ ($albumLeads ?? collect())->pluck('name')->filter()->implode(', ') }}.
                        Slike ubacuje njihov nalog — ovde je pregled.
                    </p>
                @elseif(!empty($albumOwner))
                    <p class="text-muted mb-0">Projekat {{ $project->name }}. Album je od {{ $albumOwner->name }}, rukovodioca radova na gradilištu. Slike u album ubacuje taj nalog.</p>
                @else
                    <p class="text-muted mb-0">Projekat {{ $project->name }}. U matrici nema rukovodioca radova na gradilištu AG, pa album nije otvoren.</p>
                @endif
            @elseif(!empty($project))
                <p class="text-muted mb-0">Projekat {{ $project->name }}. Ovo je vaš album — dodajte slike sa Google Photos, pa ih označite kao prilog nedeljnog izveštaja.</p>
            @else
                <p class="text-muted mb-0">Albumi sa vašeg Google naloga. Otvorite ih iz projekta da sliku dodate kao prilog.</p>
            @endif
    </div>

    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @unless($tableReady)
        <div class="alert alert-warning">Albumi još nisu uključeni. Na serveru pokrenite migraciju za tabele user_photo_albums i user_photos.</div>
    @endunless

    @if(!empty($ownAlbum))
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <p class="mb-2">Izbor slika ne vidi Shared albums. Na photos.google.com otvorite deljeni album i kliknite <strong>Sačuvaj</strong>, da slike uđu u vašu biblioteku. Zatim ovde otvorite Google Photos i u pretrazi nađite taj naziv. „Prikaži u albumima“ nije dovoljno, slike i dalje nisu u biblioteci.</p>
            @if(! $googleConnected)
                <a href="{{ route('google.user') }}" class="btn btn-dark">Poveži Google i odobri slike</a>
            @elseif($tableReady)
                <form method="POST" action="{{ route('user-photos.start', !empty($project) ? ['project_id' => $project->id] : []) }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-6">
                        <label class="form-label small mb-1" for="album-title">Naziv albuma</label>
                        <input id="album-title" name="title" class="form-control" maxlength="120" required
                               value="{{ old('title', $pendingTitle) }}" placeholder="npr. Gradilište, oktobar">
                    </div>
                    <div class="col-auto">
                        <button class="btn btn-primary" type="submit">Otvori Google Photos</button>
                    </div>
                </form>
            @endif
            @if($pickerPending)
                <div class="alert alert-info mt-3 mb-0" id="photos-wait">
                    Ako piše Couldn't open Google Photos, u pregledaču je drugi nalog. Zatvorite taj prozor i kliknite link ispod: Google će tražiti nalog povezan u profilu. Stari link ne otvarajte ponovo.
                    <a class="alert-link" href="{{ $pickerUri }}" target="_blank" rel="noopener">Otvori Google Photos</a>
                </div>
            @endif
        </div>
    </div>
    @endif

    @if($albums->isEmpty())
        <div class="alert alert-light border">
            @if(!empty($ownAlbum))
                Još nemate albume. {{ $googleConnected ? 'Unesite naziv i otvorite Google Photos da dodate slike.' : 'Prvo povežite Google nalog.' }}
            @else
                Rukovodilac još nema albume. Slike može da doda samo nalog rukovodioca AG (ne ovaj pregled).
            @endif
        </div>
    @else
        <div class="row g-3">
            @foreach($albums as $album)
                <div class="col-6 col-md-4 col-lg-3">
                    <div class="card h-100 border-0 shadow-sm">
                        <a href="{{ route('user-photos.show', !empty($project) ? ['album' => $album, 'project_id' => $project->id] : $album) }}" class="text-decoration-none text-dark">
                            @if($album->cover)
                                <img src="{{ route('user-photos.image', array_filter(['album' => $album, 'photo' => $album->cover, 'project_id' => $project->id ?? null])) }}"
                                     alt="{{ $album->title }}"
                                     class="card-img-top"
                                     style="height: 160px; object-fit: cover;">
                            @else
                                <div class="bg-light d-flex align-items-center justify-content-center" style="height: 160px;">Nema slika</div>
                            @endif
                            <div class="card-body p-2 pb-1">
                                <div class="fw-semibold text-truncate">{{ $album->title }}</div>
                                <div class="small text-muted">
                                    {{ $album->photos_count }} slika
                                    @if(empty($ownAlbum) && !empty($album->user?->name))
                                        · {{ $album->user->name }}
                                    @endif
                                </div>
                            </div>
                        </a>
                        @if(!empty($ownAlbum))
                        <div class="card-body p-2 pt-1">
                            <form method="POST" action="{{ route('user-photos.destroy', !empty($project) ? ['album' => $album, 'project_id' => $project->id] : $album) }}" onsubmit="return confirm(@json('Obrisati album „'.$album->title.'“ i slike u njemu?'));">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger w-100" type="submit">Obriši album</button>
                            </form>
                        </div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection

@if($pickerPending)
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
