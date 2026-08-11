@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container" style="max-width: 1100px;">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
        <div>
            <h2 class="fw-bold mb-1">Analiza / poređenje ponuda</h2>
            <p class="text-muted mb-0 small">
                Izaberi tender ili projekat, pa uporedi predmer sa pristiglim Excel ponudama.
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
            <h5 class="fw-semibold mb-3">Novo poređenje — izaberi kontekst</h5>
            <form method="GET" action="{{ route('offer-comparison.create') }}" class="row g-3 align-items-end">
                <div class="col-md-5">
                    <label class="form-label">Tender</label>
                    <select name="tender_id" id="oc-hub-tender" class="form-select">
                        <option value="">— izaberi tender —</option>
                        @foreach($tenders as $t)
                            <option value="{{ $t->id }}" @selected((string)$tenderId === (string)$t->id)>
                                #{{ $t->id }} — {{ $t->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label">ili Projekat</label>
                    <select name="project_id" id="oc-hub-project" class="form-select">
                        <option value="">— izaberi projekat —</option>
                        @foreach($projects as $p)
                            <option value="{{ $p->id }}"
                                    data-tender-id="{{ $p->tender_id }}"
                                    @selected((string)$projectId === (string)$p->id)>
                                {{ $p->zavodni_broj ? $p->zavodni_broj.' · ' : '' }}{{ $p->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">Nastavi</button>
                </div>
            </form>
            <div class="small text-muted mt-2">
                Ako su upiti slani preko platforme, na sledećem koraku možeš učitati Excel dokumente sa liste ponuda po grupi radova — bez kopiranja Drive linkova.
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-between align-items-center mb-2">
        <h5 class="mb-0">Postojeća poređenja</h5>
        @if($tenderId || $projectId)
            <a href="{{ route('offer-comparison.index') }}" class="btn btn-outline-secondary btn-sm">Prikaži sva</a>
        @endif
    </div>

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
                        <th>Kreirao</th>
                        <th>Datum</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($comparisons as $c)
                        <tr>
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
                            <td class="small">{{ $c->user?->name }}</td>
                            <td class="small">{{ optional($c->created_at)->format('d.m.Y H:i') }}</td>
                            <td class="text-end">
                                <a href="{{ route('offer-comparison.show', $c) }}" class="btn btn-outline-primary btn-sm">Otvori</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-muted">Nema poređenja. Izaberi tender/projekat i kreiraj novo.</td>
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
