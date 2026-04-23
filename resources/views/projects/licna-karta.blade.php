@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h3 class="mb-0">🪪 Lična karta projekta — {{ $project->name }}</h3>
            <div class="text-muted small">
                Pregled ključnih informacija + sekcije za dopunu (po šablonu).
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('projects.overview', $project) }}" class="btn btn-outline-secondary btn-sm">
                ← Nazad na projekat
            </a>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header bg-light">
            <strong>Osnovni podaci (iz ugovora sa investitorom)</strong>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="text-muted small">Investitor</div>
                    <div class="fw-semibold">{{ $ugovor?->poslovniPartner?->naziv ?? ($project->investitor ?? '—') }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Vrednost ugovora</div>
                    <div class="fw-semibold">
                        @if($ugovor && $ugovor->vrednost_ugovora !== null)
                            {{ number_format((float)$ugovor->vrednost_ugovora, 2, ',', '.') }} {{ $ugovor->valuta ?? 'RSD' }}
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Period</div>
                    <div class="fw-semibold">
                        {{ $ugovor?->pocetak?->format('d.m.Y') ?? '—' }} – {{ $ugovor?->kraj?->format('d.m.Y') ?? '—' }}
                    </div>
                </div>
            </div>
            @if(!$ugovor)
                <div class="alert alert-warning mt-3 mb-0">
                    Projekat nema unet ugovor sa investitorom. Sekcije ispod su i dalje dostupne kao šablon.
                </div>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-header bg-light">
            <strong>Sekcije (za dopunu)</strong>
        </div>
        <div class="card-body p-0">
            <table class="table table-bordered mb-0 align-middle">
                <tbody>
                    <tr class="table-info">
                        <td colspan="2" class="fw-bold">Projektna dokumentacija – Ugovorna</td>
                    </tr>
                    <tr>
                        <td style="width: 35%;" class="fw-semibold text-muted">Stadijum i datumi dobijanja projektne dokumentacije</td>
                        <td class="text-muted">—</td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Status PZI</td>
                        <td class="text-muted">—</td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Razrada projekta – za šta je potrebna</td>
                        <td class="text-muted">—</td>
                    </tr>

                    <tr class="table-info">
                        <td colspan="2" class="fw-bold">Odobrenja projektne dokumentacije i građevinske dozvole</td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Građevinska dozvola</td>
                        <td class="text-muted">—</td>
                    </tr>

                    <tr class="table-info">
                        <td colspan="2" class="fw-bold">TEP 0</td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Osnovni parametri (ponuda)</td>
                        <td class="text-muted">—</td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Očekivani prihod po TEP-u (EUR)</td>
                        <td class="text-muted">—</td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Očekivani trošak (EUR)</td>
                        <td class="text-muted">—</td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Planirani pokazatelji po TEP-u (profit/rizik/ukupno)</td>
                        <td class="text-muted">—</td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Definisani opšti trošak gradilišta (% od ugovorene vrednosti)</td>
                        <td class="text-muted">—</td>
                    </tr>

                    <tr class="table-info">
                        <td colspan="2" class="fw-bold">Korektivne mere</td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Dinamika i rokovi završetka radova</td>
                        <td class="text-muted">—</td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Trenutni i potencijalni rizici i potrebne korektivne mere</td>
                        <td class="text-muted">—</td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Plan realizacija i troškova</td>
                        <td class="text-muted">—</td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Cash-flow</td>
                        <td class="text-muted">—</td>
                    </tr>

                    <tr class="table-info">
                        <td colspan="2" class="fw-bold">Elementi koji mogu uticati na poboljšanje poslovnog rezultata</td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Korekcija tehnologije</td>
                        <td class="text-muted">—</td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Izmena materijalizacije</td>
                        <td class="text-muted">—</td>
                    </tr>

                    <tr class="table-info">
                        <td colspan="2" class="fw-bold">Stanje radova</td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Stanje bezbednosti, zdravlja i okoline na radovima</td>
                        <td class="text-muted">—</td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Kontrola kvaliteta izvođenja radova</td>
                        <td class="text-muted">—</td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted">Dinamika radova: planirano i izvršeno</td>
                        <td class="text-muted">—</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

