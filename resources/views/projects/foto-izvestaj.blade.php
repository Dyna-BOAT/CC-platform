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
        <div class="d-flex flex-wrap gap-2">
            @if($canManageSiteVision ?? false)
                <a href="{{ route('projects.gradevinska-knjiga', $project) }}" class="btn btn-outline-dark btn-sm">Građevinska knjiga</a>
            @endif
            <a href="{{ route('projects.nedeljni-izvestaj', ['project' => $project, 'week' => $weekStart]) }}" class="btn btn-outline-secondary btn-sm">Nedeljni izveštaj</a>
        </div>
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
            <p class="mb-2">
                @if(!empty($ownAlbum))
                    U Google Photos izaberite album kome imate pristup, pa slike. Ovde ostaju samo izabrane slike.
                @elseif(($albumLeads ?? collect())->isNotEmpty())
                    Ovo su slike rukovodioca radova na gradilištu AG
                    ({{ ($albumLeads ?? collect())->pluck('name')->filter()->implode(', ') }}).
                    Album puni njihov nalog.
                @elseif(!empty($albumOwner))
                    Ovo su slike rukovodioca radova na gradilištu ({{ $albumOwner->name }}). Album puni taj nalog.
                @else
                    Na projektu u matrici nema rukovodioca radova na gradilištu AG
                    sa povezanim nalogom (user ili isti e-mail). Proverite da li je u planu komunikacije
                    izabrana pozicija „Rukovodilac radova na gradilištu AG” i da li je osoba povezana sa portal nalogom.
                @endif
            </p>
            @if(!empty($ownAlbum))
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
            @endif
        </div>
    </div>

    @if($photos->isEmpty())
        <div class="alert alert-light border">Još nema uvezenih slika za ovaj projekat.</div>
    @else
        @if($canManageSiteVision ?? false)
            @if($visionEnabled ?? false)
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <form method="POST" action="{{ route('projects.foto-izvestaj.ai-batch', ['project' => $project, 'week' => $weekStart]) }}">
                        @csrf
                        <input type="hidden" name="only_attachments" value="1">
                        <button type="submit" class="btn btn-sm btn-primary"
                                onclick="return confirm('AI obrađuje priloge ove nedelje sliku po sliku (lokalni vision model). Nastavi?')">
                            AI: obradi priloge nedelje
                        </button>
                    </form>
                    <span class="small text-muted">Opisi idu redom u Qdrant (<code>site_reports</code>) i u građevinsku knjigu. (samo admin)</span>
                </div>
            @else
                <div class="alert alert-warning py-2 small">AI vision nije uključen. Pokreni lokalni <code>~/site-vision-api</code> (Moondream, bez clouda) i <code>SITE_VISION_ENABLED=true</code>.</div>
            @endif
        @endif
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
                                <div class="small text-muted mb-1">{{ $photo->taken_at->format('d.m.Y') }}</div>
                            @endif
                            @if($onThisWeek)
                                <div class="badge bg-success mb-1">Prilog ove nedelje</div>
                            @endif
                            @if($photo->ai_status === 'done')
                                <div class="badge bg-primary mb-1">AI #{{ $photo->ai_sequence }}</div>
                            @elseif($photo->ai_status === 'failed')
                                <div class="badge bg-danger mb-1" title="{{ $photo->ai_error }}">AI greška</div>
                            @elseif($photo->ai_status === 'processing')
                                <div class="badge bg-warning text-dark mb-1">AI radi…</div>
                            @endif
                            @if($photo->ai_description)
                                <p class="small text-muted mb-2" style="max-height:6em;overflow:hidden;white-space:pre-line;">{{ $photo->ai_description }}</p>
                            @endif
                            <form method="POST" action="{{ route('projects.foto-izvestaj.prilog', ['project' => $project, 'photo' => $photo, 'week' => $weekStart]) }}" class="mb-1">
                                @csrf
                                <button class="btn btn-sm {{ $onThisWeek ? 'btn-outline-secondary' : 'btn-dark' }} w-100" type="submit">
                                    {{ $onThisWeek ? 'Skini sa izveštaja' : 'Prilog izveštaja' }}
                                </button>
                            </form>
                            @if(($canManageSiteVision ?? false) && ($visionEnabled ?? false))
                                <form method="POST" action="{{ route('projects.foto-izvestaj.ai', ['project' => $project, 'photo' => $photo]) }}">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-primary w-100" type="submit">
                                        {{ $photo->ai_status === 'done' ? 'AI ponovo' : 'AI obradi' }}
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
