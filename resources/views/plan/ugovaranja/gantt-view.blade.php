@extends('layouts.app')
@include('layouts.navigation')
@section('content')

<div style="margin-left: 50px; margin-right:30px !important;" class="row">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 style="color: #333;">📊 Linearni prikaz plana ugovaranja - {{ $project->name }}</h2>
            <a href="{{ route('plan-ugovaranja-projekta', $project) }}" class="btn btn-secondary">
                ← Nazad na plan
            </a>
        </div>

        @if($planItems->isEmpty())
            <div class="alert alert-warning">
                Nema podataka za prikaz. Plan ugovaranja nema definisane datume početka i kraja izvođenja radova.
            </div>
        @else
            @php
                $totalDays = $minDate && $maxDate ? $maxDate->diffInDays($minDate) + 1 : 1;
                $colors = ['#007bff', '#28a745', '#ffc107', '#dc3545', '#6f42c1', '#20c997', '#fd7e14', '#e83e8c'];
            @endphp

            <!-- Informacije o projektu -->
            <div class="card mb-4">
                <div class="card-body">
                    <div class="row" style="color: #333;">
                        <div class="col-md-3">
                            <strong>Početak projekta:</strong> {{ $minDate ? $minDate->format('d.m.Y') : 'N/A' }}
                        </div>
                        <div class="col-md-3">
                            <strong>Kraj projekta:</strong> {{ $maxDate ? $maxDate->format('d.m.Y') : 'N/A' }}
                        </div>
                        <div class="col-md-3">
                            <strong>Ukupno trajanje:</strong> {{ $totalDays }} dana
                        </div>
                        <div class="col-md-3">
                            <strong>Broj aktivnosti:</strong> {{ $planItems->count() }}
                        </div>
                    </div>
                    @if($ugovor && $ugovor->pocetak && $ugovor->kraj)
                        <div class="row mt-3 pt-3 border-top" style="color: #333;">
                            <div class="col-md-12">
                                <h6 class="mb-2" style="color: #333;">📋 Ugovoreni datumi (bazna linija):</h6>
                            </div>
                            <div class="col-md-4">
                                <strong>Ugovoreni početak:</strong> <span style="color: #333;">{{ \Carbon\Carbon::parse($ugovor->pocetak)->format('d.m.Y') }}</span>
                            </div>
                            <div class="col-md-4">
                                <strong>Ugovoreni kraj:</strong> <span style="color: #333;">{{ \Carbon\Carbon::parse($ugovor->kraj)->format('d.m.Y') }}</span>
                            </div>
                            <div class="col-md-4">
                                <strong>Ugovoreno trajanje:</strong> {{ \Carbon\Carbon::parse($ugovor->pocetak)->diffInDays(\Carbon\Carbon::parse($ugovor->kraj)) }} dana
                            </div>
                        </div>
                    @else
                        <div class="alert alert-warning mt-3 mb-0">
                            <small>⚠️ Projekat nema definisan ugovor sa investitorom ili ugovoreni datumi nisu postavljeni</small>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Gantt chart -->
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">Gantt dijagram - Vremenska linija radova</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered mb-0">
                            <thead class="table-light sticky-top" style="top: 0; z-index: 10;">
                                <tr>
                                    <th style="width: 250px; position: sticky; left: 0; background: #f8f9fa; z-index: 11;">Aktivnost</th>
                                    <th style="width: 150px;">Kooperant</th>
                                    <th style="width: 120px;">Status</th>
                                    <th style="width: 120px;">Cena (RSD)</th>
                                    <th style="width: 100px;">Početak</th>
                                    <th style="width: 100px;">Kraj</th>
                                    <th style="width: 80px;">Trajanje</th>
                                    <th style="min-width: 800px;">Timeline</th>
                                </tr>
                            </thead>
                            <tbody>
                                @if($ugovor && $ugovor->pocetak && $ugovor->kraj)
                                    @php
                                        $ugovorPocetak = \Carbon\Carbon::parse($ugovor->pocetak);
                                        $ugovorKraj = \Carbon\Carbon::parse($ugovor->kraj);
                                        $ugovorTrajanje = $ugovorKraj->diffInDays($ugovorPocetak);
                                        $ugovorLeftPercent = ($ugovorPocetak->diffInDays($minDate) / $totalDays) * 100;
                                        $ugovorWidthPercent = ($ugovorTrajanje / $totalDays) * 100;
                                    @endphp
                                    <tr style="background-color: #e3f2fd;">
                                        <td colspan="7" style="position: sticky; left: 0; background: #e3f2fd; z-index: 5; color: #333;">
                                            <strong style="color: #333;">📋 UGOVORENA BAZNA LINIJA</strong><br>
                                            <small style="color: #555;">Planirani datumi iz ugovora sa investitorom
                                                @if($ugovor && $ugovor->vrednost_ugovora)
                                                    | <strong>Ukupna vrednost: {{ number_format($ugovor->vrednost_ugovora, 2, ',', '.') }} {{ $ugovor->valuta ?? 'RSD' }}</strong>
                                                @endif
                                            </small>
                                        </td>
                                        <td>
                                            <div style="position: relative; height: 40px; background: #f8f9fa; border-radius: 3px;">
                                                <div style="position: absolute; left: {{ $ugovorLeftPercent }}%; width: {{ $ugovorWidthPercent }}%; height: 30px; background: linear-gradient(135deg, #2196F3 25%, transparent 25%, transparent 50%, #2196F3 50%, #2196F3 75%, transparent 75%, transparent); background-size: 20px 20px; border: 3px solid #2196F3; border-radius: 5px; top: 5px; box-shadow: 0 2px 4px rgba(33, 150, 243, 0.3);"
                                                     title="Ugovoreno: {{ $ugovorPocetak->format('d.m.Y') }} - {{ $ugovorKraj->format('d.m.Y') }} ({{ $ugovorTrajanje }} dana)"
                                                     data-bs-toggle="tooltip">
                                                    <small style="position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%); color: #1976D2; font-weight: bold; font-size: 10px; white-space: nowrap;">
                                                        {{ $ugovorPocetak->format('d.m') }} - {{ $ugovorKraj->format('d.m') }}
                                                    </small>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr style="height: 10px; background: #f0f0f0;">
                                        <td colspan="8" style="padding: 0;"></td>
                                    </tr>
                                @endif
                                
                                @foreach($planItems as $index => $item)
                                    @php
                                        $pocetakDate = \Carbon\Carbon::parse($item->pocetak_ir);
                                        $krajDate = \Carbon\Carbon::parse($item->kraj_ir);
                                        $trajanje = $krajDate->diffInDays($pocetakDate);
                                        
                                        $leftPercent = ($pocetakDate->diffInDays($minDate) / $totalDays) * 100;
                                        $widthPercent = ($trajanje / $totalDays) * 100;
                                        $color = $colors[$index % count($colors)];
                                        
                                        // Koristi dinamika verzije umesto plan history
                                        $hasHistory = $item->dinamika_verzije && $item->dinamika_verzije->count() > 1;
                                        $historyVersions = [];
                                        
                                        if ($hasHistory && $item->dinamika_verzije) {
                                            // Preskoci poslednju verziju (trenutna)
                                            $verzijeCollection = collect($item->dinamika_verzije->values());
                                            $prethodneVerzije = $verzijeCollection->slice(0, -1);
                                            
                                            foreach ($prethodneVerzije as $verzija) {
                                                $histPocetak = \Carbon\Carbon::parse($verzija['pocetak_ir']);
                                                $histKraj = \Carbon\Carbon::parse($verzija['kraj_ir']);
                                                $histTrajanje = $histKraj->diffInDays($histPocetak);
                                                
                                                $histLeftPercent = ($histPocetak->diffInDays($minDate) / $totalDays) * 100;
                                                $histWidthPercent = ($histTrajanje / $totalDays) * 100;
                                                
                                                $historyVersions[] = [
                                                    'verzija' => $verzija['verzija_br'],
                                                    'pocetak' => $histPocetak,
                                                    'kraj' => $histKraj,
                                                    'leftPercent' => $histLeftPercent,
                                                    'widthPercent' => $histWidthPercent,
                                                    'created_at' => $verzija['created_at']
                                                ];
                                            }
                                        }
                                    @endphp
                                    <tr>
                                        <td style="position: sticky; left: 0; background: white; z-index: 5; color: #333;">
                                            <strong style="color: #333;">{{ $item->grupaRadova->naziv ?? 'N/A' }}</strong><br>
                                            <small style="color: #555;">
                                                {{ $item->vrstaRadova->naziv ?? '' }}
                                                @if($item->pozicijaRadova)
                                                    - {{ $item->pozicijaRadova->naziv }}
                                                @endif
                                            </small>
                                            @if(isset($item->procenat_izvedeno) && $item->procenat_izvedeno > 0)
                                                <br>
                                                <span class="mt-1" style="font-size: 11px;">
                                                    <i class="fas fa-check-circle"></i> {{ number_format($item->procenat_izvedeno, 1) }}% izvedeno
                                                </span>
                                            @endif
                                        </td>
                                        <td style="color: #333;">
                                            <small style="color: #555;">{{ $item->kooperant ?? '-' }}</small>
                                        </td>
                                        <td>
                                            @php
                                                $statusConfig = [
                                                    'nije_ugovoreno' => ['label' => 'Nije ugovoreno', 'color' => 'secondary', 'icon' => 'clock'],
                                                    'u_postupku' => ['label' => 'U postupku', 'color' => 'info', 'icon' => 'hourglass-half'],
                                                    'ugovoreno' => ['label' => 'Ugovoreno', 'color' => 'success', 'icon' => 'check-circle'],
                                                    'u_izvrsenju' => ['label' => 'U izvršenju', 'color' => 'primary', 'icon' => 'cog'],
                                                    'zavrseno' => ['label' => 'Završeno', 'color' => 'success', 'icon' => 'check-double'],
                                                    'stornirano' => ['label' => 'Stornirano', 'color' => 'danger', 'icon' => 'times-circle'],
                                                ];
                                                $status = $statusConfig[$item->status] ?? ['label' => $item->status ?? 'N/A', 'color' => 'secondary', 'icon' => 'question'];
                                            @endphp
                                            <span class="badge bg-{{ $status['color'] }}" style="font-size: 10px;">
                                                <i class="fas fa-{{ $status['icon'] }}"></i> {{ $status['label'] }}
                                            </span>
                                        </td>
                                        <td>
                                            @if($item->vrednost_radova)
                                                <strong style="color: #333;">{{ number_format($item->vrednost_radova, 2, ',', '.') }}</strong>
                                            @else
                                                <span class="text-muted">-</span>
                                            @endif
                                        </td>
                                        <td>{{ $pocetakDate->format('d.m.Y') }}</td>
                                        <td>{{ $krajDate->format('d.m.Y') }}</td>
                                        <td class="text-center">
                                            <span class="">{{ $trajanje }}d</span>
                                        </td>
                                        <td>
                                            <div style="position: relative; height: {{ $hasHistory ? 60 : 40 }}px; background: #f8f9fa; border-radius: 3px;">
                                                <!-- Progress bar za izvedene radove (ako postoji) -->
                                                @if(isset($item->procenat_izvedeno) && $item->procenat_izvedeno > 0)
                                                    <div style="position: absolute; left: {{ $leftPercent }}%; width: {{ $widthPercent }}%; height: 8px; background: #e0e0e0; border-radius: 3px; top: {{ $hasHistory ? 22 : 2 }}px;">
                                                        <div style="width: {{ $item->procenat_izvedeno }}%; height: 100%; background: linear-gradient(90deg, #28a745, #20c997); border-radius: 3px; transition: width 0.3s ease;"
                                                             title="Procenat izvedenih radova: {{ number_format($item->procenat_izvedeno, 1) }}%"
                                                             data-bs-toggle="tooltip">
                                                        </div>
                                                    </div>
                                                @endif
                                                
                                                <!-- Trenutna verzija -->
                                                <div style="position: absolute; left: {{ $leftPercent }}%; width: {{ $widthPercent }}%; height: 30px; background: {{ $color }}; border-radius: 3px; border: 2px solid {{ $color }}; top: {{ $hasHistory ? 30 : 5 }}px; cursor: pointer;"
                                                     title="Trenutno: {{ $pocetakDate->format('d.m.Y') }} - {{ $krajDate->format('d.m.Y') }} ({{ $trajanje }} dana)"
                                                     data-bs-toggle="tooltip">
                                                    <small style="position: absolute; left: 5px; top: 5px; color: white; font-weight: bold; font-size: 10px;">
                                                        Trenutno
                                                    </small>
                                                    @if(isset($item->procenat_izvedeno) && $item->procenat_izvedeno > 0)
                                                        <small style="position: absolute; right: 5px; top: 5px; color: white; font-weight: bold; font-size: 10px;">
                                                            {{ number_format($item->procenat_izvedeno, 0) }}%
                                                        </small>
                                                    @endif
                                                </div>
                                                
                                                <!-- Prethodne verzije (ako postoje) -->
                                                @if($hasHistory && count($historyVersions) > 0)
                                                    @foreach($historyVersions as $hv)
                                                        <div style="position: absolute; left: {{ $hv['leftPercent'] }}%; width: {{ $hv['widthPercent'] }}%; height: 20px; background: {{ $color }}; opacity: 0.3; border-radius: 2px; border: 1px dashed {{ $color }}; top: 5px; cursor: help;"
                                                             title="V{{ $hv['verzija'] }}: {{ $hv['pocetak']->format('d.m.Y') }} - {{ $hv['kraj']->format('d.m.Y') }} ({{ $hv['created_at']->format('d.m.Y H:i') }})"
                                                             data-bs-toggle="tooltip">
                                                            <small style="position: absolute; left: 2px; top: 2px; color: #333; font-size: 8px;">V{{ $hv['verzija'] }}</small>
                                                        </div>
                                                    @endforeach
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Vremenska skala -->
                    <div class="p-3 border-top bg-light">
                        <div class="d-flex justify-content-between" style="font-size: 12px;">
                            @php
                                $months = [];
                                $current = $minDate->copy()->startOfMonth();
                                while ($current <= $maxDate) {
                                    $months[] = $current->copy();
                                    $current->addMonth();
                                }
                            @endphp
                            
                            @foreach($months as $month)
                                @php
                                    $monthStart = $month > $minDate ? $month : $minDate;
                                    $monthEnd = $month->copy()->endOfMonth() < $maxDate ? $month->copy()->endOfMonth() : $maxDate;
                                    $monthDays = $monthEnd->diffInDays($monthStart) + 1;
                                    $monthLeftPercent = ($monthStart->diffInDays($minDate) / $totalDays) * 100;
                                    $monthWidthPercent = ($monthDays / $totalDays) * 100;
                                @endphp
                                <div style="width: {{ $monthWidthPercent }}%; text-align: center; border-right: 1px solid #ddd;">
                                    <strong>{{ $month->format('M Y') }}</strong>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <!-- Legenda -->
            <div class="card mt-4">
                <div class="card-body">
                    <h6>Legenda:</h6>
                    <div class="row">
                        <div class="col-md-3">
                            <div class="d-flex align-items-center mb-2">
                                <div style="width: 40px; height: 20px; background: linear-gradient(135deg, #2196F3 25%, transparent 25%, transparent 50%, #2196F3 50%, #2196F3 75%, transparent 75%, transparent); background-size: 10px 10px; border: 2px solid #2196F3; border-radius: 3px; margin-right: 10px;"></div>
                                <span><strong>Ugovorena bazna linija</strong></span>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="d-flex align-items-center mb-2">
                                <div style="width: 30px; height: 20px; background: #007bff; border-radius: 3px; margin-right: 10px;"></div>
                                <span>Trenutna verzija plana</span>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="d-flex align-items-center mb-2">
                                <div style="width: 30px; height: 20px; background: #007bff; opacity: 0.3; border: 1px dashed #007bff; border-radius: 3px; margin-right: 10px;"></div>
                                <span>Prethodne verzije</span>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="d-flex align-items-center mb-2">
                                <div style="width: 30px; height: 8px; background: linear-gradient(90deg, #28a745, #20c997); border-radius: 3px; margin-right: 10px;"></div>
                                <span><strong>% izvedenih radova</strong></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Statistika promena -->
            <div class="card mt-4">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0">Statistika promena datuma i odstupanja od ugovora</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Aktivnost</th>
                                    <th>Broj verzija</th>
                                    <th>Prva verzija</th>
                                    <th>Trenutna verzija</th>
                                    <th>Pomeranje</th>
                                    @if($ugovor && $ugovor->pocetak && $ugovor->kraj)
                                        <th>Odstupanje od ugovora</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($planItems as $item)
                                    @php
                                        // Koristi dinamika verzije
                                        $historyCount = $item->dinamika_verzije ? $item->dinamika_verzije->count() : 1;
                                        $pocetakDate = \Carbon\Carbon::parse($item->pocetak_ir);
                                        $krajDate = \Carbon\Carbon::parse($item->kraj_ir);
                                        
                                        $firstPocetak = $pocetakDate;
                                        $firstKraj = $krajDate;
                                        $diffPocetak = 0;
                                        $diffKraj = 0;
                                        
                                        if ($item->dinamika_verzije && $item->dinamika_verzije->count() > 0) {
                                            // Uzmi prvu verziju iz dinamike
                                            $firstVersion = $item->dinamika_verzije->first();
                                            $firstPocetak = \Carbon\Carbon::parse($firstVersion['pocetak_ir']);
                                            $firstKraj = \Carbon\Carbon::parse($firstVersion['kraj_ir']);
                                            
                                            // Izračunaj razliku između trenutne i prve verzije
                                            $diffPocetak = $pocetakDate->diffInDays($firstPocetak, false);
                                            $diffKraj = $krajDate->diffInDays($firstKraj, false);
                                        }
                                        
                                        // Odstupanje od ugovora
                                        $odstupanjePocetka = null;
                                        $odstupanjeKraja = null;
                                        if ($ugovor && $ugovor->pocetak && $ugovor->kraj) {
                                            $ugovorPocetak = \Carbon\Carbon::parse($ugovor->pocetak);
                                            $ugovorKraj = \Carbon\Carbon::parse($ugovor->kraj);
                                            $odstupanjePocetka = $pocetakDate->diffInDays($ugovorPocetak, false);
                                            $odstupanjeKraja = $krajDate->diffInDays($ugovorKraj, false);
                                        }
                                    @endphp
                                    <tr style="color: #333;">
                                        <td>
                                            <strong style="color: #333;">{{ $item->grupaRadova->naziv ?? 'N/A' }}</strong>
                                        </td>
                                        <td>
                                            <span class="">{{ $historyCount }}</span>
                                        </td>
                                        <td>
                                            <small style="color: #555;">{{ $firstPocetak->format('d.m.Y') }} - {{ $firstKraj->format('d.m.Y') }}</small>
                                        </td>
                                        <td>
                                            <small style="color: #555;">{{ $pocetakDate->format('d.m.Y') }} - {{ $krajDate->format('d.m.Y') }}</small>
                                        </td>
                                        <td>
                                            @if($diffPocetak != 0 || $diffKraj != 0)
                                                <small>
                                                    P: <span >{{ $diffPocetak > 0 ? '+' : '' }}{{ $diffPocetak }}d</span>
                                                    K: <span >{{ $diffKraj > 0 ? '+' : '' }}{{ $diffKraj }}d</span>
                                                </small>
                                            @else
                                                <span style="color: #999;">-</span>
                                            @endif
                                        </td>
                                        @if($ugovor && $ugovor->pocetak && $ugovor->kraj)
                                            <td>
                                                @if($odstupanjePocetka !== null && $odstupanjeKraja !== null)
                                                    <small>
                                                        P: <span >{{ $odstupanjePocetka > 0 ? '+' : '' }}{{ $odstupanjePocetka }}d</span>
                                                        K: <span >{{ $odstupanjeKraja > 0 ? '+' : '' }}{{ $odstupanjeKraja }}d</span>
                                                    </small>
                                                @else
                                                    <span style="color: #999;">-</span>
                                                @endif
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if($ugovor && $ugovor->pocetak && $ugovor->kraj)
                        <div class="mt-3">
                            <small style="color: #555;">
                                <strong style="color: #333;">Napomena:</strong> 
                                <span class="">✓ Do 3 dana</span>
                                <span class="">⚠ 4-7 dana</span>
                                <span class="">✗ Preko 7 dana</span>
                                odstupanja od ugovorenih datuma
                            </small>
                        </div>
                    @endif
                </div>
            </div>
        @endif
    </div>
</div>

<script>
    // Inicijalizuj tooltips
    document.addEventListener('DOMContentLoaded', function() {
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });
    });
</script>

<style>
    .table thead th {
        font-size: 12px;
        padding: 8px;
    }
    
    .table tbody td {
        font-size: 11px;
        padding: 8px;
        vertical-align: middle;
    }
    
    .sticky-top {
        position: sticky;
        top: 0;
        z-index: 10;
    }
    tex
</style>

@endsection
