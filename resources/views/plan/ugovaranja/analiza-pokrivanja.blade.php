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
                            <strong>Broj ugovorenih grupa:</strong> {{ count($analiza) }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Glavni prikaz: Pokrivanje ugovorenih grupa radova -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="fas fa-check-circle"></i> Pokrivanje ugovorenih grupa radova</h5>
                    <small>Dinamika izvođenja stavki po ugovorenim grupama</small>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover table-bordered mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th style="width: 30%;">Ugovorena grupa radova</th>
                                    <th style="width: 20%;">Ugovorena vrsta radova</th>
                                    <th style="width: 15%; text-align: center;">Broj pozicija</th>
                                    <th style="width: 20%; text-align: right;">Ukupna vrednost</th>
                                    <th style="width: 15%; text-align: center;">Akcije</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php
                                    $projectLabel = $project->name ?? $project->naziv ?? '';
                                    $hasUgovorene = !empty($analiza) && count($analiza) > 0;
                                    $hasFallback = !empty($fallbackAnaliza) && count($fallbackAnaliza) > 0;
                                    $rows = $hasUgovorene ? $analiza : ($hasFallback ? $fallbackAnaliza : []);
                                @endphp

                                @if(!$hasUgovorene && $hasFallback)
                                    <tr class="table-warning">
                                        <td colspan="5" style="padding: 12px;">
                                            <strong>Napomena:</strong> Na ugovoru investitora nisu unete ugovorene grupe radova, pa je ispod prikazana dinamika izvođenja grupisana po grupama.
                                        </td>
                                    </tr>
                                @endif

                                @if(empty($rows))
                                    <tr>
                                        <td colspan="5" class="text-muted" style="padding: 16px;">
                                            Nema podataka za prikaz. Proverite da li su:
                                            <ul class="mb-0">
                                                <li>unete ugovorene grupe radova na ugovoru investitora, i/ili</li>
                                                <li>importovane stavke dinamike izvođenja za projekat <strong>{{ $projectLabel ?: ('#' . ($project->id ?? '')) }}</strong>.</li>
                                            </ul>
                                        </td>
                                    </tr>
                                @endif

                                @foreach($rows as $index => $item)
                                    <!-- Roditeljski red: Ugovorena grupa -->
                                    <tr class="table-primary" style="font-weight: 600;">
                                        <td colspan="5" style="background-color: #4a90e2; color: white; padding: 12px;">
                                            <i class="fas fa-folder-open"></i> 
                                            {{ $item['grupa']->naziv }}
                                            @if($item['napomena'])
                                                <small class="ml-2" style="opacity: 0.9;">({{ $item['napomena'] }})</small>
                                            @endif
                                        </td>
                                    </tr>
                                    <tr class="table-info">
                                        <td style="padding-left: 30px;">
                                            <em>Ugovorena vrsta:</em>
                                        </td>
                                        <td>
                                            @php
                                                $vrsta = $item['ugovorena_vrsta_id'] ? \App\Models\Kategorije\VrstaRadova::find($item['ugovorena_vrsta_id']) : null;
                                            @endphp
                                            <strong>{{ $vrsta ? $vrsta->naziv : '—' }}</strong>
                                        </td>
                                        <td style="text-align: center;">
                                            <span class="badge badge-primary badge-pill">{{ $item['broj_dinamika'] }}</span>
                                        </td>
                                        <td style="text-align: right;">
                                            <strong>{{ number_format($item['vrednost_dinamika'], 2, ',', '.') }} RSD</strong>
                                        </td>
                                        <td style="text-align: center;">
                                            @if($item['broj_dinamika'] > 0)
                                                <button type="button" class="btn btn-sm btn-outline-primary" 
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#dinamikaModal{{ $index }}">
                                                    <i class="fas fa-list"></i> Detalji ({{ $item['broj_dinamika'] }})
                                                </button>
                                            @else
                                                <span class="badge badge-warning">Nema stavki</span>
                                            @endif
                                        </td>
                                    </tr>

                                    <!-- Ugnežđeni redovi: Dinamika stavke -->
                                    @foreach($item['dinamika_stavke'] as $dinamika)
                                        <tr class="table-light" style="border-left: 4px solid #4a90e2;">
                                            <td style="padding-left: 50px; font-size: 0.9em;">
                                                {{ $dinamika->pozicijaRadova->naziv ?? 'N/A' }}
                                            </td>
                                            <td style="font-size: 0.9em;">
                                                {{ $dinamika->vrstaRadova->naziv ?? 'N/A' }}
                                            </td>
                                            <td style="text-align: center; font-size: 0.9em;">
                                                {{ $dinamika->jedinica_mere ?? '-' }}
                                            </td>
                                            <td style="text-align: right; font-size: 0.9em;">
                                                {{ number_format($dinamika->vrednost_radova, 2, ',', '.') }} RSD
                                            </td>
                                            <td style="text-align: center; font-size: 0.9em;">
                                                <span class="badge badge-success">Verzija {{ $dinamika->verzija_br ?? 1 }}</span>
                                            </td>
                                        </tr>
                                    @endforeach

                                    @if($item['broj_dinamika'] == 0)
                                        <tr class="table-warning" style="border-left: 4px solid #ff9800;">
                                            <td colspan="5" style="padding-left: 50px; font-style: italic;">
                                                <i class="fas fa-exclamation-triangle"></i> 
                                                Nema stavki u dinamici izvođenja za ovu ugovorenu grupu radova
                                            </td>
                                        </tr>
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Stavke koje nisu u ugovoru -->
    @if($dinamikaBezUgovora->count() > 0)
        <div class="row mb-4">
            <div class="col-12">
                <div class="card shadow-sm border-danger">
                    <div class="card-header bg-danger text-white">
                        <h5 class="mb-0">
                            <i class="fas fa-exclamation-triangle"></i> 
                            Stavke koje nisu u ugovoru
                        </h5>
                        <small>Dinamika izvođenja stavki koje ne odgovaraju nijednoj ugovorenoj grupi</small>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered mb-0">
                                <thead class="thead-light">
                                    <tr>
                                        <th>Grupa radova</th>
                                        <th>Vrsta radova</th>
                                        <th>Pozicija radova</th>
                                        <th style="text-align: right;">Vrednost</th>
                                        <th>Verzija</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($dinamikaBezUgovora as $dinamika)
                                        <tr>
                                            <td>{{ $dinamika->grupaRadova->naziv ?? 'N/A' }}</td>
                                            <td>{{ $dinamika->vrstaRadova->naziv ?? 'N/A' }}</td>
                                            <td>{{ $dinamika->pozicijaRadova->naziv ?? 'N/A' }}</td>
                                            <td style="text-align: right;">
                                                {{ number_format($dinamika->vrednost_radova, 2, ',', '.') }} RSD
                                            </td>
                                            <td>
                                                <span class="badge badge-secondary">v{{ $dinamika->verzija_br ?? 1 }}</span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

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
