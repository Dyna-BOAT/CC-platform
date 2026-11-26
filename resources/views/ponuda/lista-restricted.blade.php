@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h3 class="mb-1">{{ $pageTitle ?? 'Lista upita i ponuda' }}</h3>
            <p class="text-muted mb-0">
                Tender: <strong>{{ $tender->name }}</strong>
                @if($project) · Projekat: <strong>{{ $project->name }}</strong> @endif
            </p>
        </div>
        <div class="d-flex gap-2">
            @if($showApprovalsLink ?? true)
                <a href="{{ route('analiza.ponuda', ['tender' => $tender->id]) }}" class="btn btn-outline-dark btn-sm">
                    Status i odobrenja ponuda
                </a>
            @endif
            <a href="{{ route('tenders.index') }}" class="btn btn-outline-secondary btn-sm">Nazad na tendere</a>
        </div>
    </div>

    <div class="alert alert-info py-2">
        Tuđe ponude su samo evidencija, bez cena i dokumenata. Ponudu koju ste sami poslali i obrađujete vidite u celosti.
    </div>

    <div class="table-responsive border rounded">
        <table class="table table-striped align-middle mb-0">
            <thead class="table-dark">
                <tr>
                    <th>Ponuđač</th>
                    <th>Datum evidencije</th>
                    <th>Vrsta / kategorija</th>
                    <th>Ponuda</th>
                    <th>Saglasnost</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($ponude as $ponuda)
                    @php
                        $documents = $ponuda->documents ?? collect();
                        $hasApproval = $documents->contains(fn ($document) => (bool) $document->approved);
                        $hasConsent = $documents->contains(
                            fn ($document) => !empty($document->saglasnost_google_file_id)
                                || !empty($document->saglasnost_filename)
                        );
                    @endphp
                    @php
                        $ownOffer = \App\Support\WorksSiteRoles::seesOwnOfferDetails(auth()->user(), $ponuda);
                    @endphp
                    <tr>
                        <td>{{ $ponuda->poslovniPartner?->naziv ?? $ponuda->naziv_ponudjaca ?? '—' }}</td>
                        <td>{{ optional($ponuda->created_at)->format('d.m.Y') ?? '—' }}</td>
                        <td>
                            <span class="badge bg-light text-dark border">{{ $ponuda->tipAngazovanjaLabel() }}</span>
                            @foreach($ponuda->grupeRadova ?? [] as $grupa)
                                <span class="badge bg-secondary">{{ $grupa->sifra }} {{ $grupa->naziv }}</span>
                            @endforeach
                        </td>
                        <td>
                            @if($ownOffer && $ponuda->vrednost_radova)
                                <div class="small">{{ number_format((float) $ponuda->vrednost_radova, 2, ',', '.') }} {{ $ponuda->valuta_placanja }}</div>
                            @endif
                            @if($documents->isNotEmpty())
                                @if($ownOffer)
                                    @foreach($documents as $document)
                                        @if($document->google_file_id)
                                            <a href="https://drive.google.com/file/d/{{ $document->google_file_id }}/view" target="_blank" rel="noopener">{{ $document->filename }}</a><br>
                                        @else
                                            <span>{{ $document->filename }}</span><br>
                                        @endif
                                    @endforeach
                                @else
                                <span class="badge bg-primary">Postoji</span>
                                <span class="small text-muted">{{ $documents->count() }} dokument(a)</span>
                                @endif
                            @else
                                <span class="badge bg-secondary">Nije evidentirana</span>
                            @endif
                        </td>
                        <td>
                            <span class="badge {{ $hasConsent ? 'bg-success' : 'bg-secondary' }}">
                                {{ $hasConsent ? 'Postoji' : 'Nema' }}
                            </span>
                        </td>
                        <td>
                            @if($hasApproval)
                                <span class="badge bg-success">Odobrena</span>
                            @elseif($ponuda->ponuda_odbijena === 'da')
                                <span class="badge bg-danger">Odbijena</span>
                            @else
                                <span class="badge bg-warning text-dark">U obradi</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">Nema evidentiranih ponuda.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $ponude->links('pagination.custom') }}</div>
</div>
@endsection
