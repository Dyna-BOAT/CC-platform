@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
        <div>
            <h5 class="mb-1">Komunikacija — {{ $tender->name }}</h5>
            <p class="text-muted small mb-0">Isti modul kao na projektu. Primaoca za mail dodajete iz kontakta poslovnog partnera.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if($project)
                <a href="{{ route('projects.communication.mail', $project) }}" class="btn btn-primary btn-sm">Otvori slanje maila</a>
                <a href="{{ route('projects.communication-plan', $project) }}" class="btn btn-outline-secondary btn-sm">Matrica projekta</a>
            @endif
            <a href="{{ route('tenders.index') }}" class="btn btn-outline-secondary btn-sm">Lista tendera</a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-warning">{{ session('error') }}</div>
    @endif

    @if(! $project)
        <div class="alert alert-light border small">
            Tender još nije na listi aktivnih projekata. Kontakti se pamte ovde i prelaze na matricu kad tender postane projekat. Slanje i evidencija maila otvaraju se na tom projektu.
        </div>
    @endif

    @include('projects.communication.partials.partner-contact-picker', [
        'pickerId' => 'tender-partner-mail',
        'searchUrl' => route('tenders.communication.partners', $tender),
        'storeUrl' => route('tenders.communication.partner-contact', $tender),
    ])

    <div class="card">
        <div class="card-header bg-light"><strong>Kontakti za mail na ovom tenderu</strong></div>
        <div class="card-body p-0">
            <table class="table mb-0">
                <thead>
                    <tr>
                        <th>Firma</th>
                        <th>Ime</th>
                        <th>Email</th>
                        <th>Telefon</th>
                        <th>Pozicija</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($contacts as $contact)
                        <tr>
                            <td>{{ $contact->company_name }}</td>
                            <td>{{ $contact->name }}</td>
                            <td>{{ $contact->email ?: '—' }}</td>
                            <td>{{ $contact->phone ?: '—' }}</td>
                            <td>{{ $contact->position ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-muted">Još nema kontakta iz poslovnog partnera.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
