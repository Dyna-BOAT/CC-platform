@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4">

    {{-- HEADER --}}
    <div class="d-flex justify-content-between align-items-start mb-4">
        <div>
            <h3 class="mb-1">{{ $partner->naziv }}</h3>
            <small class="text-muted">
                {{ $partner->mesto ?? '—' }}
                @if($partner->drzava) • {{ $partner->drzava }} @endif
            </small>

            {{-- ULOGE --}}
            <div class="mt-2">
                @if($partner->isInvestitor())
                    <span class="badge bg-primary me-1">Investitor</span>
                @endif

                @if($partner->isKooperant())
                    <span class="badge bg-success">Kooperant</span>
                @endif
            </div>
        </div>

        <div>
            <a href="{{ route('poslovni-partner.edit', $partner) }}"
               class="btn btn-outline-dark btn-sm">
                Izmeni
            </a>
        </div>
    </div>

    <div class="row g-4">

        {{-- OSNOVNI PODACI --}}
        <div class="col-md-4">
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">
                    Osnovni podaci
                </div>
                <div class="card-body">
                    <p class="mb-2"><strong>Email:</strong><br>
                        {{ $partner->email ?? '—' }}
                    </p>

                    <p class="mb-2"><strong>PIB:</strong><br>
                        {{ $partner->pib ?? '—' }}
                    </p>

                    <p class="mb-0"><strong>Matični broj:</strong><br>
                        {{ $partner->identifikacioni_broj ?? '—' }}
                    </p>
                </div>
            </div>
        </div>

        {{-- INVESTITOR --}}
        <div class="col-md-8">
            @if($partner->isInvestitor())
                <div class="card shadow-sm mb-4">
                    <div class="card-header fw-semibold">
                        Ugovori – Investitor
                    </div>

                    <div class="card-body p-0">
                        <table class="table table-sm mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Projekat</th>
                                    <th>Početak radova</th>
                                    <th>Kraj radova</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($partner->ugovoriInvestitora as $ugovor)
                                    <tr>
                                        <td>
                                            <a href="{{ route('projects.show', $ugovor->project_id) }}">
                                                {{ $ugovor->project->name ?? '—' }}
                                            </a>
                                        </td>
                                        <td>
                                            {{ $ugovor->pocetak_radova?->format('d.m.Y') ?? '—' }}
                                        </td>
                                        <td>
                                            {{ $ugovor->kraj_radova?->format('d.m.Y') ?? '—' }}
                                        </td>
                                        <td>
                                            <span class="badge bg-secondary">
                                                {{ $ugovor->status ?? 'Aktivan' }}
                                            </span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="text-center text-muted py-3">
                                            Nema ugovora.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            {{-- KOOPERANT --}}
            @if($partner->isKooperant())
                <div class="card shadow-sm">
                    <div class="card-header fw-semibold">
                        Angažovanja – Kooperant
                    </div>

                    <div class="card-body p-0">
                        <table class="table table-sm mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Projekat</th>
                                    <th>Plan nabavke</th>
                                    <th>Plan ugovaranja</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($partner->planUgovaranja as $plan)
                                    <tr>
                                        <td>
                                            <a href="{{ route('projects.show', $plan->project_id) }}">
                                                {{ $plan->project->name ?? '—' }}
                                            </a>
                                        </td>
                                        <td>
                                            {{ $plan->planNabavke?->naziv ?? '—' }}
                                        </td>
                                        <td>
                                            {{ $plan->naziv ?? '—' }}
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="text-center text-muted py-3">
                                            Nema angažovanja.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

    </div>
</div>
@endsection
