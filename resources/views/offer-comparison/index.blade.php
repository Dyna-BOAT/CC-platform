@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container" style="max-width: 1100px;">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
        <div>
            <h2 class="fw-bold mb-1">Poređenje ponuda (predmer)</h2>
            <p class="text-muted mb-0 small">
                Excel predmer vs Excel ponude — match po šifri/rb.
                @if($tender)
                    · Tender: {{ $tender->name }}
                @endif
                @if($project)
                    · Projekat: {{ $project->name }}
                @endif
            </p>
        </div>
        <div class="d-flex gap-2">
            @if($tender)
                <a href="{{ route('analiza.ponuda', $tender->id) }}" class="btn btn-outline-secondary btn-sm">← Analiza ponuda</a>
            @endif
            <a href="{{ route('offer-comparison.create', array_filter(['tender_id' => $tenderId, 'project_id' => $projectId])) }}"
               class="btn btn-primary btn-sm">Novo poređenje</a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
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
                            <td colspan="8" class="text-muted">Nema poređenja. Kreiraj novo.</td>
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
@endsection
