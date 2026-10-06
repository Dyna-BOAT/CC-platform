@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4" style="max-width: 1100px;">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">Foto za izveštaj</h1>
            <p class="text-muted mb-0">
                {{ $project->name }}
                · nedelja od {{ \Carbon\Carbon::parse($weekStart)->format('d.m.Y') }}
            </p>
        </div>
        <a href="{{ route('projects.nedeljni-izvestaj', ['project' => $project, 'week' => $weekStart]) }}" class="btn btn-outline-secondary btn-sm">Nedeljni izveštaj</a>
    </div>

    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @unless($tableReady)
        <div class="alert alert-warning">Slike još nisu uključene. Na serveru pokrenite migraciju za tabelu report_photo_attachments.</div>
    @endunless

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <p class="mb-2">U Google Photos izaberite album kome imate pristup, pa slike. Ovde ostaju samo izabrane slike.</p>
            <p class="small text-muted mb-3">Svaku sliku možete označiti kao prilog nedeljnog izveštaja. Ako Google traži dozvolu, u profilu ponovo povežite nalog.</p>
            @if(! $googleConnected)
                <a href="{{ route('google.user') }}" class="btn btn-dark">Poveži Google i odobri slike</a>
            @elseif($tableReady)
                <form method="POST" action="{{ route('projects.foto-izvestaj.start', ['project' => $project, 'week' => $weekStart]) }}" class="d-inline">
                    @csrf
                    <button class="btn btn-primary" type="submit">Otvori Google Photos</button>
                </form>
            @endif
            @if($pickerPending)
                <div class="alert alert-info mt-3 mb-0" id="photos-wait">
                    Ako piše Couldn't open Google Photos, u pregledaču je drugi nalog. Zatvorite taj prozor i kliknite link ispod. Stari link ne otvarajte ponovo.
                    <a class="alert-link" href="{{ $pickerUri }}" target="_blank" rel="noopener">Otvori Google Photos</a>
                </div>
            @endif
        </div>
    </div>

    @if($photos->isEmpty())
        <div class="alert alert-light border">Još nema uvezenih slika za ovaj projekat.</div>
    @else
        <div class="row g-3">
            @foreach($photos as $photo)
                @php
                    $onThisWeek = $photo->is_report_attachment && $photo->week_start?->toDateString() === $weekStart;
                @endphp
                <div class="col-6 col-md-4 col-lg-3">
                    <div class="card h-100 border-0 shadow-sm">
                        <a href="{{ route('projects.foto-izvestaj.image', [$project, $photo]) }}" target="_blank" rel="noopener">
                            <img src="{{ route('projects.foto-izvestaj.image', [$project, $photo]) }}"
                                 alt="{{ $photo->filename }}"
                                 class="card-img-top"
                                 style="height: 180px; object-fit: cover;">
                        </a>
                        <div class="card-body p-2">
                            <div class="small text-truncate mb-1" title="{{ $photo->filename }}">{{ $photo->filename ?: 'Slika' }}</div>
                            @if($photo->taken_at)
                                <div class="small text-muted mb-2">{{ $photo->taken_at->format('d.m.Y') }}</div>
                            @endif
                            @if($onThisWeek)
                                <div class="badge bg-success mb-2">Prilog ove nedelje</div>
                            @endif
                            <form method="POST" action="{{ route('projects.foto-izvestaj.prilog', ['project' => $project, 'photo' => $photo, 'week' => $weekStart]) }}">
                                @csrf
                                <button class="btn btn-sm {{ $onThisWeek ? 'btn-outline-secondary' : 'btn-dark' }} w-100" type="submit">
                                    {{ $onThisWeek ? 'Skini sa izveštaja' : 'Prilog izveštaja' }}
                                </button>
                            </form>
                        </div>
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
        window.open(uri, 'googlePhotosPicker');
    }
    const url = @json(route('projects.foto-izvestaj.poll', $project));
    let tries = 0;
    function poll() {
        if (tries++ > 40) return;
        fetch(url, { headers: { 'Accept': 'application/json' } })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data.done) {
                    window.location.reload();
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
