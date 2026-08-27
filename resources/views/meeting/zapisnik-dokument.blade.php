@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4" style="max-width: 640px;">
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold mb-1">Zapisnik sastanka</h2>
            <p class="text-muted mb-0">
                {{ $zapisnik->title ?: ('Zapisnik #'.$zapisnik->id) }}
                @if($zapisnik->project)
                    · {{ $zapisnik->project->name }}
                @endif
                @if($zapisnik->meeting_date)
                    · {{ $zapisnik->meeting_date->format('d.m.Y') }}
                @endif
            </p>
        </div>
        <a href="{{ route('meeting.zapisnik.index', ['project_id' => $zapisnik->project_id]) }}"
           class="btn btn-outline-secondary btn-sm">← Lista</a>
    </div>

    <div class="card">
        <div class="card-body">
            <p class="mb-3">Dokument zapisnika:</p>

            @if($zapisnik->drive_web_view_link)
                <a href="{{ $zapisnik->drive_web_view_link }}"
                   class="btn btn-dark"
                   target="_blank"
                   rel="noopener">
                    Otvori dokument
                </a>
            @endif

            <a href="{{ route('meeting.zapisnik.export', $zapisnik) }}"
               class="btn {{ $zapisnik->drive_web_view_link ? 'btn-outline-dark' : 'btn-dark' }}">
                Preuzmi Word
            </a>

            @if($canEdit)
                <a href="{{ route('meeting.zapisnik.show', $zapisnik) }}" class="btn btn-outline-secondary">
                    Otvori zapisnik
                </a>
            @endif

            @unless($zapisnik->isReadyForSend() || $zapisnik->drive_web_view_link || $zapisnik->ready_docx_path || $zapisnik->manual_docx_path)
                <p class="text-muted small mt-3 mb-0">Dokument još nije označen spremnim.</p>
            @endunless
        </div>
    </div>
</div>
@endsection
