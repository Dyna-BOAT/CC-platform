@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h2 class="h4 fw-bold mb-1">Istorija aktivnosti ponude</h2>
            <div class="text-muted">
                {{ $payload['ponuda']['partner'] ?? ('Ponuda #'.$ponuda->id) }}
                @if(!empty($payload['ponuda']['project']))
                    · {{ $payload['ponuda']['project'] }}
                @endif
                @if(!empty($payload['ponuda']['tender']))
                    · {{ $payload['ponuda']['tender'] }}
                @endif
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if($ponuda->tender_id)
                <a href="{{ route('analiza.ponuda', ['tender' => $ponuda->tender_id]) }}" class="btn btn-outline-secondary btn-sm">Analiza tendera</a>
            @endif
            <a href="{{ route('saglasnosti.ponude.index') }}" class="btn btn-outline-secondary btn-sm">Saglasnosti</a>
        </div>
    </div>

    @if(!empty($payload['legacy_fallback']))
        <div class="alert alert-info">
            Detaljna istorija se vodi od sada. Ispod su postojeći podaci sa ponude (ko je uneo status i kada).
        </div>
    @endif

    @forelse(($payload['entries'] ?? []) as $entry)
        <div class="card shadow-sm mb-2">
            <div class="card-body py-3">
                <div class="d-flex justify-content-between flex-wrap gap-2">
                    <span class="badge {{ $entry['badge'] ?? 'bg-secondary' }}">{{ $entry['action_label'] ?? $entry['action'] }}</span>
                    <span class="small text-muted">{{ $entry['at'] ?? '' }}</span>
                </div>
                <div class="mt-2 fw-semibold">{{ $entry['user'] ?? 'Sistem' }}</div>
                @if(!empty($entry['dokument']))
                    <div class="small text-muted">Dokument: {{ $entry['dokument'] }}</div>
                @endif
                @foreach(($entry['details'] ?? []) as $detail)
                    <div class="small text-muted">{{ $detail }}</div>
                @endforeach
                @if(!empty($entry['comment']))
                    <div class="small mt-2" style="white-space:pre-wrap;"><strong>Komentar:</strong> {{ $entry['comment'] }}</div>
                @endif
            </div>
        </div>
    @empty
        <div class="alert alert-light border">Još nema zabeleženih aktivnosti za ovu ponudu.</div>
    @endforelse
</div>
@endsection
