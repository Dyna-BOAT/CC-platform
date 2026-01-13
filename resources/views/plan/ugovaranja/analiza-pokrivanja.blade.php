@extends('layouts.app')
@include('layouts.navigation')
@section('content')

<div style="margin-left: 50px; margin-right:30px !important;" class="row">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>📊 Analiza pokrivanja ugovora - {{ $project->name }}</h2>
            <a href="{{ route('plan-ugovaranja-projekta', $project) }}" class="btn btn-secondary">
                ← Nazad na plan
            </a>
        </div>

        <!-- Osnovne informacije o ugovoru -->
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0">📋 Informacije o ugovoru sa investitorom</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-3">
                        <strong>Investitor:</strong><br>
                        {{ $ugovor->poslovniPartner->naziv ?? 'N/A' }}
                    </div>
                    <div class="col-md-3">
                        <strong>Vrednost ugovora:</strong><br>
                        {{ number_format($ugovor->vrednost_ugovora ?? 0, 2, ',', '.') }} RSD
                    </div>
                    <div class="col-md-3">
                        <strong>Početak radova:</strong><br>
                        {{ $ugovor->pocetak ? \Carbon\Carbon::parse($ugovor->pocetak)->format('d.m.Y') : 'N/A' }}
                    </div>
                    <div class="col-md-3">
                        <strong>Rok završetka:</strong><br>
                        {{ $ugovor->kraj ? \Carbon\Carbon::parse($ugovor->kraj)->format('d.m.Y') : 'N/A' }}
                    </div>
                </div>
                <div class="row mt-3">
                    <div class="col-md-12">
                        <strong>Broj ugovorenih grupa radova:</strong> 
                        <span class="badge badge-primary">{{ count($analiza) }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Analiza po grupama -->
        <div class="card mb-4">
            <div class="card-header bg-success text-white">
                <h5 class="mb-0">📈 Pokrivanje ugovorenih grupa radova</h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered mb-0">
                        <thead class="table-light">
                            <tr>
                                <th rowspan="2" style="vertical-align: middle;">Grupa radova</th>
                                <th rowspan="2" style="vertical-align: middle;">Ugovorena vrsta</th>
                                <th colspan="2" class="text-center bg-info text-white">Plan podugovaranja</th>
                                <th colspan="2" class="text-center bg-warning">Dinamika izvođenja</th>
                                <th rowspan="2" style="vertical-align: middle;">Status</th>
                            </tr>
                            <tr>
                                <th class="bg-info text-white">Stavke</th>
                                <th class="bg-info text-white">Vrednost (RSD)</th>
                                <th class="bg-warning">Pozicije</th>
                                <th class="bg-warning">Vrednost (RSD)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($analiza as $item)
                                @php
                                    $grupaPokrivenost = $item['broj_plan'] > 0 ? 'plan' : 'nema';
                                    $dinamikaPokrivenost = $item['broj_dinamika'] > 0 ? 'ima' : 'nema';
                                    
                                    $statusClass = 'danger';
                                    $statusText = '✗ Nije pokriveno';
                                    
                                    if ($dinamikaPokrivenost === 'ima') {
                                        $statusClass = 'success';
                                        $statusText = '✓ Potpuno pokriveno';
                                    } elseif ($grupaPokrivenost === 'plan') {
                                        $statusClass = 'warning';
                                        $statusText = '⚠ Samo u planu';
                                    }
                                @endphp
                                <tr>
                                    <td>
                                        <strong>{{ $item['grupa']->naziv }}</strong>
                                        <br><small class="text-muted">Šifra: {{ $item['grupa']->sifra }}</small>
                                    </td>
                                    <td>
                                        @if($item['ugovorena_vrsta_id'])
                                            @php
                                                $vrsta = \App\Models\Kategorije\VrstaRadova::find($item['ugovorena_vrsta_id']);
                                            @endphp
                                            {{ $vrsta->naziv ?? 'N/A' }}
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if($item['broj_plan'] > 0)
                                            <span class="badge badge-info">{{ $item['broj_plan'] }}</span>
                                            <button type="button" class="btn btn-sm btn-link" data-bs-toggle="modal" data-bs-target="#planModal{{ $loop->index }}">
                                                Detalji
                                            </button>
                                        @else
                                            <span class="text-muted">0</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        @if($item['vrednost_plan'] > 0)
                                            {{ number_format($item['vrednost_plan'], 2, ',', '.') }}
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if($item['broj_dinamika'] > 0)
                                            <span class="badge badge-warning">{{ $item['broj_dinamika'] }}</span>
                                            <button type="button" class="btn btn-sm btn-link" data-bs-toggle="modal" data-bs-target="#dinamikaModal{{ $loop->index }}">
                                                Detalji
                                            </button>
                                        @else
                                            <span class="text-muted">0</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        @if($item['vrednost_dinamika'] > 0)
                                            {{ number_format($item['vrednost_dinamika'], 2, ',', '.') }}
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <span class="badge badge-{{ $statusClass }}">{{ $statusText }}</span>
                                    </td>
                                </tr>

                                <!-- Modal za plan stavke -->
                                @if($item['broj_plan'] > 0)
                                    <div class="modal fade" id="planModal{{ $loop->index }}" tabindex="-1">
                                        <div class="modal-dialog modal-lg">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Plan podugovaranja - {{ $item['grupa']->naziv }}</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <table class="table table-sm">
                                                        <thead>
                                                            <tr>
                                                                <th>Vrsta radova</th>
                                                                <th>Pozicija radova</th>
                                                                <th>Kooperant</th>
                                                                <th>Vrednost</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @foreach($item['plan_stavke'] as $stavka)
                                                                <tr>
                                                                    <td>{{ $stavka->vrstaRadova->naziv ?? 'N/A' }}</td>
                                                                    <td>{{ $stavka->pozicijaRadova->naziv ?? 'N/A' }}</td>
                                                                    <td>{{ $stavka->kooperant ?? '-' }}</td>
                                                                    <td>{{ number_format($stavka->vrednost_radova ?? 0, 2, ',', '.') }}</td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                @endif

                                <!-- Modal za dinamiku -->
                                @if($item['broj_dinamika'] > 0)
                                    <div class="modal fade" id="dinamikaModal{{ $loop->index }}" tabindex="-1">
                                        <div class="modal-dialog modal-lg">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Dinamika izvođenja - {{ $item['grupa']->naziv }}</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <table class="table table-sm">
                                                        <thead>
                                                            <tr>
                                                                <th>Vrsta radova</th>
                                                                <th>Pozicija radova</th>
                                                                <th>Opis</th>
                                                                <th>Vrednost</th>
                                                                <th>Verzija</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @foreach($item['dinamika_stavke'] as $stavka)
                                                                <tr>
                                                                    <td>{{ $stavka->vrstaRadova->naziv ?? 'N/A' }}</td>
                                                                    <td>{{ $stavka->pozicijaRadova->naziv ?? 'N/A' }}</td>
                                                                    <td><small>{{ $stavka->opis_radova ?? '-' }}</small></td>
                                                                    <td>{{ number_format($stavka->vrednost_radova ?? 0, 2, ',', '.') }}</td>
                                                                    <td><span class="badge badge-secondary">V{{ $stavka->verzija_br }}</span></td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Stavke van ugovora -->
        @if($planBezUgovora->count() > 0 || $dinamikaBezUgovora->count() > 0)
            <div class="card mb-4">
                <div class="card-header bg-danger text-white">
                    <h5 class="mb-0">⚠️ Stavke koje nisu u ugovoru sa investitorom</h5>
                </div>
                <div class="card-body">
                    @if($planBezUgovora->count() > 0)
                        <h6>Plan podugovaranja ({{ $planBezUgovora->count() }} stavki):</h6>
                        <table class="table table-sm mb-4">
                            <thead>
                                <tr>
                                    <th>Grupa</th>
                                    <th>Vrsta</th>
                                    <th>Pozicija</th>
                                    <th>Kooperant</th>
                                    <th>Vrednost</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($planBezUgovora as $stavka)
                                    <tr>
                                        <td>{{ $stavka->grupaRadova->naziv ?? 'N/A' }}</td>
                                        <td>{{ $stavka->vrstaRadova->naziv ?? 'N/A' }}</td>
                                        <td>{{ $stavka->pozicijaRadova->naziv ?? 'N/A' }}</td>
                                        <td>{{ $stavka->kooperant ?? '-' }}</td>
                                        <td>{{ number_format($stavka->vrednost_radova ?? 0, 2, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif

                    @if($dinamikaBezUgovora->count() > 0)
                        <h6>Dinamika izvođenja ({{ $dinamikaBezUgovora->count() }} pozicija):</h6>
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Grupa</th>
                                    <th>Vrsta</th>
                                    <th>Pozicija</th>
                                    <th>Opis</th>
                                    <th>Vrednost</th>
                                    <th>Verzija</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($dinamikaBezUgovora as $stavka)
                                    <tr>
                                        <td>{{ $stavka->grupaRadova->naziv ?? 'N/A' }}</td>
                                        <td>{{ $stavka->vrstaRadova->naziv ?? 'N/A' }}</td>
                                        <td>{{ $stavka->pozicijaRadova->naziv ?? 'N/A' }}</td>
                                        <td><small>{{ $stavka->opis_radova ?? '-' }}</small></td>
                                        <td>{{ number_format($stavka->vrednost_radova ?? 0, 2, ',', '.') }}</td>
                                        <td><span class="badge badge-secondary">V{{ $stavka->verzija_br }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            </div>
        @endif

        <!-- Rezime -->
        <div class="card">
            <div class="card-header bg-dark text-white">
                <h5 class="mb-0">📊 Rezime analize</h5>
            </div>
            <div class="card-body">
                @php
                    $ukupnoPlan = collect($analiza)->sum('vrednost_plan');
                    $ukupnoDinamika = collect($analiza)->sum('vrednost_dinamika');
                    $ukupnoBezUgovora = $planBezUgovora->sum('vrednost_radova') + $dinamikaBezUgovora->sum('vrednost_radova');
                    
                    $pokriveno = collect($analiza)->filter(fn($i) => $i['broj_dinamika'] > 0)->count();
                    $samoPlan = collect($analiza)->filter(fn($i) => $i['broj_plan'] > 0 && $i['broj_dinamika'] == 0)->count();
                    $nepokriveno = collect($analiza)->filter(fn($i) => $i['broj_plan'] == 0 && $i['broj_dinamika'] == 0)->count();
                @endphp
                <div class="row">
                    <div class="col-md-3">
                        <div class="text-center p-3 border rounded">
                            <h3 class="text-success">{{ $pokriveno }}</h3>
                            <small>Potpuno pokrivenih grupa</small>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-center p-3 border rounded">
                            <h3 class="text-warning">{{ $samoPlan }}</h3>
                            <small>Samo u planu</small>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-center p-3 border rounded">
                            <h3 class="text-danger">{{ $nepokriveno }}</h3>
                            <small>Nepokrivenih grupa</small>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-center p-3 border rounded">
                            <h3 class="text-danger">{{ $planBezUgovora->count() + $dinamikaBezUgovora->count() }}</h3>
                            <small>Stavki van ugovora</small>
                        </div>
                    </div>
                </div>
                <div class="row mt-4">
                    <div class="col-md-4">
                        <strong>Ukupna vrednost (Plan):</strong><br>
                        {{ number_format($ukupnoPlan, 2, ',', '.') }} RSD
                    </div>
                    <div class="col-md-4">
                        <strong>Ukupna vrednost (Dinamika):</strong><br>
                        {{ number_format($ukupnoDinamika, 2, ',', '.') }} RSD
                    </div>
                    <div class="col-md-4">
                        <strong>Vrednost van ugovora:</strong><br>
                        <span class="text-danger">{{ number_format($ukupnoBezUgovora, 2, ',', '.') }} RSD</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@endsection
