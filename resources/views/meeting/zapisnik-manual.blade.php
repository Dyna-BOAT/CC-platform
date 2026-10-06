@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4" style="max-width: 860px;">
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold mb-1">{{ $zapisnik->title ?: ('Zapisnik #'.$zapisnik->id) }}</h2>
            <p class="text-muted mb-0">
                Ručno dodat Word
                @if($zapisnik->project)
                    · {{ $zapisnik->project->name }}
                @endif
                @if($zapisnik->meeting_date)
                    · {{ $zapisnik->meeting_date->format('d.m.Y') }}
                @endif
                · <span class="badge {{ $zapisnik->statusBadgeClass() }}">{{ $zapisnik->statusLabel() }}</span>
            </p>
        </div>
        <a href="{{ route('meeting.zapisnik.index', ['project_id' => $zapisnik->project_id]) }}" class="btn btn-outline-secondary btn-sm">← Lista</a>
    </div>

    @if(! ($canEdit ?? false))
        <div class="alert alert-info py-2">
            Samo pregled. Možeš preuzeti Word. Označavanje i mejl radi autor zapisnika.
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            @include('meeting.partials.manual-word-send', ['zapisnik' => $zapisnik, 'canEdit' => $canEdit ?? false, 'size' => 'lg'])
        </div>
    </div>
</div>
@if($canEdit ?? false)
    @include('notifications.partials.send-email-modal')
@endif
@endsection
