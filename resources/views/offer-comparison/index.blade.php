@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container" style="max-width: 1100px;">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
        <div>
            <h2 class="fw-bold mb-1">Analiza / poređenje ponuda</h2>
            <p class="text-muted mb-0 small">
                Tender ili projekat su opcioni. Dokumente (predmer / ponude) moraš dodati ručno — upload ili Drive link —
                ili ih učitati sa liste ako izabereš kontekst.
            </p>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    <div class="card mb-4">
        <div class="card-body">
            <h5 class="fw-semibold mb-3">Novo poređenje</h5>
            <form method="GET" action="{{ route('offer-comparison.create') }}" class="row g-3 align-items-end" id="oc-hub-form">
                <div class="col-md-5">
                    <label class="form-label">Tender <span class="text-muted fw-normal">(opciono)</span></label>
                    <select name="tender_id" id="oc-hub-tender" class="form-select">
                        <option value="">— bez tendera —</option>
                        @foreach($tenders as $t)
                            <option value="{{ $t->id }}" @selected((string)$tenderId === (string)$t->id)>
                                #{{ $t->id }} — {{ $t->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label">Projekat <span class="text-muted fw-normal">(opciono)</span></label>
                    <select name="project_id" id="oc-hub-project" class="form-select">
                        <option value="">— bez projekta —</option>
                        @foreach($projects as $p)
                            <option value="{{ $p->id }}"
                                    data-tender-id="{{ $p->tender_id }}"
                                    @selected((string)$projectId === (string)$p->id)>
                                {{ $p->zavodni_broj ? $p->zavodni_broj.' · ' : '' }}{{ $p->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 d-grid gap-2">
                    <button type="submit" class="btn btn-primary">Nastavi</button>
                </div>
            </form>
            <div class="d-flex flex-wrap gap-2 mt-3">
                <a href="{{ route('offer-comparison.create') }}" class="btn btn-outline-primary btn-sm">
                    Novo poređenje bez tendera / projekta
                </a>
            </div>
            <div class="small text-muted mt-2">
                Bez konteksta: na sledećem koraku ručno okači predmer i ponude (Excel/PDF).
                Sa tenderom/projektom: možeš i učitati dokumente sa liste upita.
            </div>
            @if($project && \App\Support\UserRoleAccess::canPreparePredmer(auth()->user()))
            <div class="card border-primary mt-3 mb-0">
                <div class="card-body py-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <div class="fw-semibold">Priprema predmera za plan izvođenja</div>
                        <div class="small text-muted">Pregled, upload i predlog dinamike za projekat {{ $project->name }}</div>
                    </div>
                    <a href="{{ route('dinamika.predmer-prepare', $project) }}" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-eye"></i> Otvori pripremu predmera
                    </a>
                </div>
            </div>
            @endif
        </div>
    </div>

    <div class="d-flex justify-content-between align-items-center mb-2">
        <h5 class="mb-0">Postojeća poređenja</h5>
        @if($tenderId || $projectId)
            <a href="{{ route('offer-comparison.index') }}" class="btn btn-outline-secondary btn-sm">Prikaži sva</a>
        @endif
    </div>

    @if(($izlaznaInProgressCount ?? 0) > 0)
        <div class="alert alert-warning py-2 small">
            <i class="bi bi-hourglass-split"></i>
            <strong>Izrada izlazne ponude u toku</strong> na
            {{ $izlaznaInProgressCount }} {{ $izlaznaInProgressCount === 1 ? 'analizi' : 'analizama' }}
            (neobjavljen draft ili sheet-ovi označeni kao spremni).
        </div>
    @endif

    @if($tender || $project)
        <p class="small text-muted">
            Filter:
            @if($tender) tender <strong>{{ $tender->name }}</strong> @endif
            @if($project) · projekat <strong>{{ $project->name }}</strong> @endif
        </p>
    @endif

    <div class="card">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Naslov</th>
                        <th>Kontekst</th>
                        <th>Ponude</th>
                        <th>Status</th>
                        <th>Izlazna</th>
                        <th>Kreirao</th>
                        <th>Datum</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($comparisons as $c)
                        <tr class="{{ $c->izlaznaInProgress() ? 'table-warning' : '' }}">
                            <td>{{ $c->id }}</td>
                            <td>{{ $c->title }}</td>
                            <td class="small">
                                @if($c->tender) Tender: {{ $c->tender->name }}<br>@endif
                                @if($c->project) Projekat: {{ $c->project->name }}@endif
                                @if(!$c->tender && !$c->project)—@endif
                            </td>
                            <td>{{ $c->bids->count() }}</td>
                            <td>
                                @php
                                    $badge = match($c->status) {
                                        'ready' => 'success',
                                        'processing' => 'warning',
                                        'failed' => 'danger',
                                        default => 'secondary',
                                    };
                                @endphp
                                <span class="badge text-bg-{{ $badge }}">{{ $c->status }}</span>
                            </td>
                            <td>
                                @if($c->izlaznaPublished())
                                    <span class="badge text-bg-success">Objavljena</span>
                                @elseif($c->izlaznaInProgress())
                                    <span class="badge text-bg-warning text-dark">U toku</span>
                                    @if(($c->open_izlazna_drafts_count ?? 0) > 0)
                                        <div class="small text-muted">draft: {{ $c->open_izlazna_drafts_count }}</div>
                                    @elseif(($c->ready_sheets_count ?? 0) > 0)
                                        <div class="small text-muted">sheet: {{ $c->ready_sheets_count }} spremno</div>
                                    @endif
                                @elseif(($c->izlaznaDrafts ?? collect())->isEmpty())
                                    <span class="text-muted small">—</span>
                                @endif
                                @foreach($c->relationLoaded('izlaznaDrafts') ? $c->izlaznaDrafts : [] as $draft)
                                    <div class="d-flex align-items-center gap-1 mt-1">
                                        <span class="small">v{{ $draft->version_no }}</span>
                                        @if($canCopyComparison[$c->id] ?? false)
                                            <form method="POST" action="{{ route('offer-comparison.izlazna-draft.copy', [$c, $draft]) }}"
                                                  onsubmit="return confirm('Napraviti novi draft kao kopiju v{{ $draft->version_no }}? Izbor cena na gridu prelazi na tu verziju.');">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-dark">Kopiraj</button>
                                            </form>
                                        @endif
                                    </div>
                                @endforeach
                            </td>
                            <td class="small">{{ $c->user?->name }}</td>
                            <td class="small">{{ optional($c->created_at)->format('d.m.Y H:i') }}</td>
                            <td class="text-end">
                                <a href="{{ route('offer-comparison.show', $c) }}" class="btn btn-outline-primary btn-sm">Otvori</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-muted">Nema poređenja. Kreiraj novo — sa ili bez tendera/projekta.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($comparisons->hasPages())
            <div class="card-footer">{{ $comparisons->links() }}</div>
        @endif
    </div>

    <div class="small text-muted mt-3">
        Legenda (u rezultatu): bela = OK · narandžasto = izmenjeno · crveno = obrisano/nema u ponudi · plavo = dodata pozicija
    </div>
</div>

<script>
(function () {
    const tender = document.getElementById('oc-hub-tender');
    const project = document.getElementById('oc-hub-project');
    if (!tender || !project) return;
    tender.addEventListener('change', function () {
        if (tender.value) project.value = '';
    });
    project.addEventListener('change', function () {
        if (project.value) tender.value = '';
    });
})();
</script>
@endsection
