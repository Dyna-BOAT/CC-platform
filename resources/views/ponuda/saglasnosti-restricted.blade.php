@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid py-4 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="h4 fw-bold mb-1">Saglasnosti na ponude</h2>
            <p class="text-muted mb-0">Pregled evidencije ponuda na projektima kojima imate pristup.</p>
        </div>
        <a href="{{ route('tenders.index') }}" class="btn btn-outline-secondary btn-sm">Lista tendera</a>
    </div>

    <div class="alert alert-info py-2">
        Tuđe ponude su samo evidencija, bez cena i dokumenata. Ponudu koju ste sami poslali i obrađujete vidite u celosti.
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header d-flex justify-content-between align-items-center">
            <strong>Evidentirane ponude</strong>
            <span class="badge bg-secondary">{{ $documents->total() }}</span>
        </div>
        <div class="table-responsive">
            <table class="table table-striped align-middle mb-0">
                <thead class="table-dark">
                    <tr>
                        <th>Projekat</th>
                        <th>Tender</th>
                        <th>Ponuđač</th>
                        <th>Datum evidencije</th>
                        <th>Ponuda</th>
                        <th>Saglasnost</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($documents as $document)
                        @php
                            $project = $document->ponuda?->project ?? $document->tender?->project;
                            $tender = $document->tender;
                            $partner = $document->poslovniPartner ?? $document->ponuda?->poslovniPartner;
                            $hasConsent = !empty($document->saglasnost_google_file_id)
                                || !empty($document->saglasnost_filename);
                        @endphp
                        @php
                            $ownOffer = \App\Support\WorksSiteRoles::seesOwnOfferDetails(auth()->user(), $document->ponuda);
                        @endphp
                        <tr>
                            <td>{{ $project?->name ?? '—' }}</td>
                            <td>{{ $tender?->name ?? '—' }}</td>
                            <td>{{ $partner?->naziv ?? $document->poslovni_partner_name ?? '—' }}</td>
                            <td>{{ optional($document->created_at)->format('d.m.Y') ?? '—' }}</td>
                            <td>
                                @if($ownOffer)
                                    @if($document->ponuda?->vrednost_radova)
                                        <div class="small">{{ number_format((float) $document->ponuda->vrednost_radova, 2, ',', '.') }} {{ $document->ponuda->valuta_placanja }}</div>
                                    @endif
                                    @if($document->google_file_id)
                                        <a href="https://drive.google.com/file/d/{{ $document->google_file_id }}/view" target="_blank" rel="noopener">{{ $document->filename ?: 'Dokument' }}</a>
                                    @else
                                        <span>{{ $document->filename ?: 'Postoji' }}</span>
                                    @endif
                                @else
                                    <span class="badge bg-primary">Postoji</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge {{ $hasConsent ? 'bg-success' : 'bg-secondary' }}">
                                    {{ $hasConsent ? 'Postoji' : 'Nema' }}
                                </span>
                            </td>
                            <td>
                                @if($document->approved)
                                    <span class="badge bg-success">Odobrena</span>
                                @elseif($document->hasOdbijena())
                                    <span class="badge bg-danger">Odbijena</span>
                                @else
                                    <span class="badge bg-warning text-dark">U obradi</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">Nema evidentiranih ponuda.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer">{{ $documents->links() }}</div>
    </div>
</div>
@endsection
