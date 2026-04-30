@extends('layouts.app')

@section('content')
<div class="container-fluid mt-4">
    <!-- Header -->
    <div class="row mb-3">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center">
                <h2>📋 Analiza pokrivanja ugovorenih grupa radova</h2>
                <a href="{{ route('plan-ugovaranja-projekta', $project) }}" class="btn btn-secondary">
                    ← Nazad na kartični prikaz
                </a>
            </div>
            <p class="text-muted mb-0">Projekat: <strong>{{ $project->name ?? $project->naziv ?? '' }}</strong></p>
        </div>
    </div>

    <!-- Info o ugovoru -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-file-contract"></i> Osnovni podaci o ugovoru</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3">
                            <strong>Investitor:</strong><br>
                            {{ $ugovor->poslovniPartner->naziv ?? 'N/A' }}
                        </div>
                        <div class="col-md-3">
                            <strong>Vrednost ugovora:</strong><br>
                            {{ number_format($ugovor->vrednost_ugovora, 2, ',', '.') }} RSD
                        </div>
                        <div class="col-md-3">
                            <strong>Datum početka:</strong><br>
                            {{ $ugovor->pocetak ? $ugovor->pocetak->format('d.m.Y') : 'N/A' }}
                        </div>
                        <div class="col-md-3">
                            <strong>Datum kraja:</strong><br>
                            {{ $ugovor->kraj ? $ugovor->kraj->format('d.m.Y') : 'N/A' }}
                        </div>
                    </div>
                    <div class="row mt-2">
                        <div class="col-md-12">
                            <strong>Dinamika (v1) stavki:</strong> {{ ($dinamikaV1 ?? collect())->count() }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Glavni prikaz: Dinamika izvođenja (verzija 1) -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="fas fa-list"></i> Dinamika izvođenja — verzija 1</h5>
                    <small>Prikaz početne dinamike (v1), grupisano po grupama radova</small>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover table-bordered mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th style="width: 28%;">Grupa radova</th>
                                    <th style="width: 22%;">Vrsta radova</th>
                                    <th style="width: 28%;">Pozicija / opis</th>
                                    <th style="width: 10%; text-align: center;">J.M.</th>
                                    <th style="width: 12%; text-align: right;">Vrednost</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php
                                    $projectLabel = $project->name ?? $project->naziv ?? '';
                                    $din = $dinamikaV1 ?? collect();
                                    $byGroup = $din->groupBy('grupa_radova_id');
                                @endphp

                                @if($din->isEmpty())
                                    <tr>
                                        <td colspan="5" class="text-muted" style="padding: 16px;">
                                            Nema stavki dinamike u verziji 1 za projekat <strong>{{ $projectLabel ?: ('#' . ($project->id ?? '')) }}</strong>.
                                        </td>
                                    </tr>
                                @endif
                                @foreach($byGroup as $gid => $items)
                                    @php
                                        $first = $items->first();
                                        $grupaName = $first?->grupaRadova?->naziv ?? 'N/A';
                                        $groupSum = $items->sum('vrednost_radova');
                                    @endphp
                                    <tr class="table-primary" style="font-weight: 600;">
                                        <td colspan="5" style="background-color: #4a90e2; color: white; padding: 12px;">
                                            <i class="fas fa-folder-open"></i>
                                            {{ $grupaName }}
                                            <small class="ml-2" style="opacity: 0.9;">
                                                ({{ $items->count() }} stavki, {{ number_format($groupSum, 2, ',', '.') }} RSD)
                                            </small>
                                        </td>
                                    </tr>
                                    @foreach($items as $stavka)
                                        <tr class="table-light" style="border-left: 4px solid #4a90e2;">
                                            <td style="padding-left: 30px; font-size: 0.92em;">
                                                {{ $stavka->grupaRadova->naziv ?? 'N/A' }}
                                            </td>
                                            <td style="font-size: 0.92em;">
                                                {{ $stavka->vrstaRadova->naziv ?? 'N/A' }}
                                            </td>
                                            <td style="font-size: 0.92em;">
                                                <strong>{{ $stavka->pozicijaRadova->naziv ?? 'N/A' }}</strong>
                                                @if(!empty($stavka->opis_radova))
                                                    <div class="text-muted small">{{ $stavka->opis_radova }}</div>
                                                @endif
                                            </td>
                                            <td style="text-align: center; font-size: 0.92em;">
                                                {{ $stavka->jedinica_mere ?? '-' }}
                                            </td>
                                            <td style="text-align: right; font-size: 0.92em;">
                                                {{ number_format((float)($stavka->vrednost_radova ?? 0), 2, ',', '.') }} RSD
                                            </td>
                                        </tr>
                                    @endforeach
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Lista promena po verzijama -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0"><i class="fas fa-history"></i> Lista promena po verzijama</h5>
                    <small>Prikaz stavki označenih kao promenjene po verzijama dinamike (v2...v{{ $maxVerzija ?? 1 }})</small>
                </div>
                <div class="card-body">
                    @if(empty($promenePoVerziji) || count($promenePoVerziji) === 0)
                        <div class="text-muted">Nema detektovanih promena po verzijama.</div>
                    @else
                        @foreach($promenePoVerziji as $verzija => $rows)
                            <div class="mb-3">
                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <span class="badge bg-primary">Verzija {{ $verzija }}</span>
                                    <span class="text-muted small">Promenjenih stavki: <strong>{{ count($rows) }}</strong></span>
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-sm table-bordered align-middle mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width: 90px;">ID</th>
                                                <th>Opis</th>
                                                <th style="width: 220px;">Pozicija</th>
                                                <th>Promene</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($rows as $r)
                                                @php $cur = $r['current']; @endphp
                                                <tr>
                                                    <td class="text-muted">#{{ $cur->id }}</td>
                                                    <td>{{ $cur->opis_radova ?? '—' }}</td>
                                                    <td>{{ $cur->pozicijaRadova->naziv ?? '—' }}</td>
                                                    <td>
                                                        @if(!empty($r['diffs']))
                                                            <ul class="mb-0 ps-3">
                                                                @foreach($r['diffs'] as $d)
                                                                    <li class="small">{{ $d }}</li>
                                                                @endforeach
                                                            </ul>
                                                        @else
                                                            <span class="text-muted small">Nije moguće izračunati (nema `copied_from_id` ili nema razlika po ključnim poljima).</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endforeach
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Rezime analize -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0"><i class="fas fa-chart-bar"></i> Rezime analize</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <!-- Pokrivene grupe -->
                        <div class="col-md-3">
                            <div class="card border-success mb-3">
                                <div class="card-body text-center">
                                    <h3 class="text-success">
                                        {{ collect($analiza)->filter(function($item) { 
                                            return $item['broj_dinamika'] > 0; 
                                        })->count() }}
                                    </h3>
                                    <p class="mb-0"><strong>Pokrivenih grupa</strong></p>
                                    <small class="text-muted">Grupe sa dinamikom</small>
                                </div>
                            </div>
                        </div>

                        <!-- Nepokrivene grupe -->
                        <div class="col-md-3">
                            <div class="card border-warning mb-3">
                                <div class="card-body text-center">
                                    <h3 class="text-warning">
                                        {{ collect($analiza)->filter(function($item) { 
                                            return $item['broj_dinamika'] == 0; 
                                        })->count() }}
                                    </h3>
                                    <p class="mb-0"><strong>Nepokrivenih grupa</strong></p>
                                    <small class="text-muted">Nema dinamike</small>
                                </div>
                            </div>
                        </div>

                        <!-- Stavki van ugovora -->
                        <div class="col-md-3">
                            <div class="card border-danger mb-3">
                                <div class="card-body text-center">
                                    <h3 class="text-danger">{{ $dinamikaBezUgovora->count() }}</h3>
                                    <p class="mb-0"><strong>Stavki van ugovora</strong></p>
                                    <small class="text-muted">Nisu u ugovorenoj grupi</small>
                                </div>
                            </div>
                        </div>

                        <!-- Ukupna vrednost -->
                        <div class="col-md-3">
                            <div class="card border-primary mb-3">
                                <div class="card-body text-center">
                                    <h5 class="text-primary">
                                        {{ number_format(collect($analiza)->sum('vrednost_dinamika'), 0, ',', '.') }}
                                    </h5>
                                    <p class="mb-0"><strong>Ukupna dinamika</strong></p>
                                    <small class="text-muted">RSD (ugovorene grupe)</small>
                                </div>
                            </div>
                        </div>
                    </div>

                    @if($dinamikaBezUgovora->count() > 0)
                        <div class="row mt-2">
                            <div class="col-md-12">
                                <div class="alert alert-warning mb-0">
                                    <strong>Napomena:</strong> 
                                    Ukupna vrednost stavki van ugovora: 
                                    <strong>{{ number_format($dinamikaBezUgovora->sum('vrednost_radova'), 2, ',', '.') }} RSD</strong>
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modali za detalje dinamike -->
@foreach($analiza as $index => $item)
    @if($item['broj_dinamika'] > 0)
        <div class="modal fade" id="dinamikaModal{{ $index }}" tabindex="-1" role="dialog">
            <div class="modal-dialog modal-xl" role="document">
                <div class="modal-content">
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title">
                            Dinamika izvođenja: {{ $item['grupa']->naziv }}
                        </h5>
                        <button type="button" class="close text-white" data-dismiss="modal">
                            <span>&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <table class="table table-sm table-bordered">
                            <thead class="thead-light">
                                <tr>
                                    <th>Vrsta radova</th>
                                    <th>Pozicija radova</th>
                                    <th>Opis</th>
                                    <th>J.M.</th>
                                    <th style="text-align: right;">Količina</th>
                                    <th style="text-align: right;">Jed. cena</th>
                                    <th style="text-align: right;">Vrednost</th>
                                    <th>Verzija</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($item['dinamika_stavke'] as $stavka)
                                    <tr>
                                        <td>{{ $stavka->vrstaRadova->naziv ?? 'N/A' }}</td>
                                        <td>{{ $stavka->pozicijaRadova->naziv ?? 'N/A' }}</td>
                                        <td>{{ $stavka->opis_radova ?? '-' }}</td>
                                        <td>{{ $stavka->jedinica_mere ?? '-' }}</td>
                                        <td style="text-align: right;">
                                            {{ $stavka->kolicina ? number_format($stavka->kolicina, 2, ',', '.') : '-' }}
                                        </td>
                                        <td style="text-align: right;">
                                            {{ $stavka->jedinicna_cena ? number_format($stavka->jedinicna_cena, 2, ',', '.') : '-' }}
                                        </td>
                                        <td style="text-align: right;">
                                            <strong>{{ number_format($stavka->vrednost_radova, 2, ',', '.') }}</strong>
                                        </td>
                                        <td>
                                            <span class="badge badge-success">v{{ $stavka->verzija_br ?? 1 }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="font-weight-bold">
                                <tr class="table-info">
                                    <td colspan="6" style="text-align: right;">UKUPNO:</td>
                                    <td style="text-align: right;">
                                        {{ number_format($item['vrednost_dinamika'], 2, ',', '.') }} RSD
                                    </td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    @endif
@endforeach
@endsection
