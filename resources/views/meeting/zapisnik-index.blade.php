@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4" style="max-width: 960px;">
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold mb-1">eSastanakZapisnik</h2>
            <p class="text-muted mb-0">Audio → transkript (Whisper) → format zapisnika → prilozi → Word/PDF</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('dashboard') }}" class="btn btn-outline-secondary btn-sm">← Dashboard</a>
            <form method="POST" action="{{ route('meeting.zapisnik.create') }}">
                @csrf
                @if($project)
                    <input type="hidden" name="project_id" value="{{ $project->id }}">
                @endif
                <button type="submit" class="btn btn-primary btn-sm">Novi zapisnik</button>
            </form>
        </div>
    </div>

    @php
        $whOk = ($whisperHealth['status'] ?? '') === 'OK';
    @endphp
    <div class="mb-3">
        <span class="badge {{ $whOk ? 'bg-success' : 'bg-warning text-dark' }}">
            Whisper {{ $whOk ? 'Online' : 'Offline / proveri' }}
        </span>
        @if($project)
            <span class="badge bg-primary">Projekat: {{ $project->name }}</span>
        @endif
    </div>

    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('meeting.zapisnik.index') }}" class="row g-2 align-items-end">
                <div class="col-md-8">
                    <label class="form-label">Filtriraj po projektu</label>
                    <select name="project_id" class="form-select">
                        <option value="">Svi</option>
                        @foreach($projects as $p)
                            <option value="{{ $p->id }}" @selected(($project?->id) === $p->id)>{{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <button class="btn btn-outline-dark w-100">Prikaži</button>
                </div>
            </form>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-sm align-middle">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Naslov</th>
                    <th>Projekat</th>
                    <th>Status</th>
                    <th>Datum</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $item)
                    <tr>
                        <td>{{ $item->id }}</td>
                        <td>{{ $item->title ?: '—' }}</td>
                        <td>{{ $item->project?->name ?? '—' }}</td>
                        <td><span class="badge bg-secondary">{{ $item->status }}</span></td>
                        <td>{{ $item->created_at?->format('d.m.Y H:i') }}</td>
                        <td><a href="{{ route('meeting.zapisnik.show', $item) }}" class="btn btn-sm btn-outline-primary">Otvori</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-muted">Nema zapisnika. Klikni „Novi zapisnik“.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
