@extends('layouts.app')
@include('layouts.navigation')

@section('content')
@php
    $groups = [];
    foreach ($catalog as $row) {
        $label = $row['file'] !== '' ? $row['file'] : 'Bez fajla';
        $groups[$label][] = $row;
    }
@endphp
<div class="container py-3" style="max-width: 980px;">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
        <div>
            <h2 class="fw-bold mb-1">{{ $comparison->title ?: ('Poređenje #'.$comparison->id) }}</h2>
            <p class="text-muted small mb-0">
                @if($comparison->tender)Tender: {{ $comparison->tender->name }}@endif
                @if($comparison->project) · Projekat: {{ $comparison->project->name }}@endif
            </p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('offer-comparison.index', array_filter(['tender_id' => $comparison->tender_id, 'project_id' => $comparison->project_id])) }}" class="btn btn-outline-secondary btn-sm">← Lista</a>
            @if($canViewLog ?? false)
                <a href="{{ route('offer-comparison.log', $comparison) }}" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-clock-history"></i> Log pripreme
                </a>
            @endif
        </div>
    </div>

    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="alert alert-light border">
        Prvo izaberi šta želiš da vidiš. Učitavaju se samo označeni sheetovi i ponude.
    </div>

    @if($catalog === [] && $comparison->bids->isEmpty())
        <div class="alert alert-warning">Priprema još nema redova.</div>
    @else
        <form method="GET" action="{{ route('offer-comparison.show', $comparison) }}">
            <input type="hidden" name="prikaz" value="1">
            <div class="card mb-3">
                <div class="card-body">
                    <h3 class="h6 fw-bold">Dokumenti i sheetovi</h3>
                    @forelse($groups as $fileLabel => $rows)
                        <div class="border rounded p-2 mb-2">
                            <div class="fw-semibold text-break mb-1">{{ $fileLabel }}</div>
                            @foreach($rows as $row)
                                <label class="form-check mb-1">
                                    <input class="form-check-input" type="checkbox" name="sheets[]" value="{{ $row['key'] }}">
                                    <span class="form-check-label">
                                        {{ $row['sheet'] !== '' ? $row['sheet'] : 'Bez sheeta' }}
                                        <span class="text-muted">· {{ $row['rows'] }} redova</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    @empty
                        <div class="text-muted">Nema sheetova.</div>
                    @endforelse
                </div>
            </div>
            <div class="card mb-3">
                <div class="card-body">
                    <h3 class="h6 fw-bold">Ponude</h3>
                    @forelse($comparison->bids as $bid)
                        <label class="form-check mb-1">
                            <input class="form-check-input" type="checkbox" name="bid_ids[]" value="{{ $bid->id }}">
                            <span class="form-check-label">
                                {{ $bid->displayLabel() }}
                                @if($bid->tipAngazovanjaLabel())
                                    <span class="badge {{ $bid->tipBadgeClass() }}">{{ $bid->tipAngazovanjaLabel() }}</span>
                                @endif
                                @if($bid->file_name)
                                    <span class="text-muted">· {{ $bid->file_name }}</span>
                                @endif
                            </span>
                        </label>
                    @empty
                        <div class="text-muted">Nema unetih ponuda. Možeš otvoriti samo predmer.</div>
                    @endforelse
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Prikaži izabrano</button>
        </form>
    @endif
</div>
@endsection
