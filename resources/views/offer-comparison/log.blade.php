@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h2 class="h4 fw-bold mb-1">Log pripreme</h2>
            <div class="text-muted">
                {{ $comparison->title ?: ('Priprema #'.$comparison->id) }}
                @if($comparison->project?->name)
                    · {{ $comparison->project->name }}
                @endif
                @if($comparison->tender?->name)
                    · {{ $comparison->tender->name }}
                @endif
            </div>
            <div class="small text-muted">Hronološki, od prve zabeležene radnje.</div>
        </div>
        <a href="{{ route('offer-comparison.show', $comparison) }}" class="btn btn-outline-secondary btn-sm">← Priprema</a>
    </div>

    @if(! ($logReady ?? false))
        <div class="alert alert-warning">Log još nije uključen. Pokreni migracije.</div>
    @elseif($entries->isEmpty())
        <div class="alert alert-light border">Još nema zabeleženih radnji na ovoj pripremi.</div>
    @else
        <div class="table-responsive border rounded bg-white">
            <table class="table table-sm mb-0 align-top">
                <thead class="table-light">
                    <tr>
                        <th style="width:9rem;">Vreme</th>
                        <th style="width:12rem;">Ko</th>
                        <th style="width:14rem;">Radnja</th>
                        <th>Gde</th>
                        <th>Tekst</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($entries as $entry)
                        <tr>
                            <td class="text-nowrap small">{{ $entry['at'] ?? '' }}</td>
                            <td class="small">{{ $entry['user'] ?? 'Nepoznato' }}</td>
                            <td class="small">{{ $entry['action_label'] ?? '' }}</td>
                            <td class="small text-muted">{{ $entry['where'] ?? '' }}</td>
                            <td class="small" style="white-space:pre-wrap;">{{ $entry['comment'] ?? '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $entries->links() }}</div>
    @endif
</div>
@endsection
