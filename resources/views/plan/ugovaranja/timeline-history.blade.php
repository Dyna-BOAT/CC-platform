@extends('layouts.app')
@include('layouts.navigation')
@section('content')

<div style="margin-left: 50px; margin-right:30px !important;" class="row">
    <div class="col-12">
        <h2 class="mb-4">Timeline izmena - {{ $plan->grupaRadova->naziv ?? 'N/A' }}</h2>
        
        <!-- Info o planu -->
        <div class="alert alert-info mb-4">
            <div class="row">
                <div class="col-md-4">
                    <strong>Grupa radova:</strong> {{ $plan->grupaRadova->naziv ?? 'N/A' }}
                </div>
                <div class="col-md-4">
                    <strong>Vrsta radova:</strong> {{ $plan->vrstaRadova->naziv ?? 'N/A' }}
                </div>
                <div class="col-md-4">
                    <strong>Pozicija radova:</strong> {{ $plan->pozicijaRadova->naziv ?? 'N/A' }}
                </div>
            </div>
        </div>

        @php
            // Prikupljamo sve verzije sa datumima
            $dateTimeline = [];
            $allVersions = $history->sortBy('verzija_br');
            
            foreach ($allVersions as $change) {
                $fields = $change->getChangedFields();
                $pocetakIR = null;
                $krajIR = null;
                
                // Uzmi datume iz novih vrednosti
                if (isset($fields['pocetak_ir'])) {
                    $pocetakIR = $fields['pocetak_ir']['new'];
                } elseif ($change->data_after && isset(json_decode($change->data_after, true)['pocetak_ir'])) {
                    $pocetakIR = json_decode($change->data_after, true)['pocetak_ir'];
                }
                
                if (isset($fields['kraj_ir'])) {
                    $krajIR = $fields['kraj_ir']['new'];
                } elseif ($change->data_after && isset(json_decode($change->data_after, true)['kraj_ir'])) {
                    $krajIR = json_decode($change->data_after, true)['kraj_ir'];
                }
                
                if ($pocetakIR || $krajIR) {
                    $dateTimeline[] = [
                        'verzija' => $change->verzija_br,
                        'created_at' => $change->created_at,
                        'pocetak_ir' => $pocetakIR,
                        'kraj_ir' => $krajIR,
                        'user' => $change->user->name ?? 'N/A'
                    ];
                }
            }
        @endphp

        @php
            // Summary: first and latest timeline entries
            $summary = (object)[];
            $summary->count = count($dateTimeline);
            $summary->first = count($dateTimeline) ? $dateTimeline[0] : null;
            $summary->last = count($dateTimeline) ? end($dateTimeline) : null;

            // compute shifts between first and last
            $shiftStart = null; $shiftEnd = null; $shiftDuration = null;
            if ($summary->first && $summary->last) {
                $fStart = $summary->first['pocetak_ir'] ? \Carbon\Carbon::parse($summary->first['pocetak_ir']) : null;
                $fEnd = $summary->first['kraj_ir'] ? \Carbon\Carbon::parse($summary->first['kraj_ir']) : null;
                $lStart = $summary->last['pocetak_ir'] ? \Carbon\Carbon::parse($summary->last['pocetak_ir']) : null;
                $lEnd = $summary->last['kraj_ir'] ? \Carbon\Carbon::parse($summary->last['kraj_ir']) : null;

                if ($fStart && $lStart) $shiftStart = $fStart->diffInDays($lStart, false); // positive = moved later
                if ($fEnd && $lEnd) $shiftEnd = $fEnd->diffInDays($lEnd, false);

                if ($fStart && $fEnd && $lStart && $lEnd) {
                    $fDur = $fEnd->diffInDays($fStart);
                    $lDur = $lEnd->diffInDays($lStart);
                    $shiftDuration = $lDur - $fDur;
                }
            }

            // Compare stored plan dates with current timeline (last)
            $planStart = $plan->pocetak_ir ? \Carbon\Carbon::parse($plan->pocetak_ir) : null;
            $planEnd = $plan->kraj_ir ? \Carbon\Carbon::parse($plan->kraj_ir) : null;
            $timelineStart = $summary->last && $summary->last['pocetak_ir'] ? \Carbon\Carbon::parse($summary->last['pocetak_ir']) : null;
            $timelineEnd = $summary->last && $summary->last['kraj_ir'] ? \Carbon\Carbon::parse($summary->last['kraj_ir']) : null;
            $planShiftStart = ($planStart && $timelineStart) ? $planStart->diffInDays($timelineStart, false) : null;
            $planShiftEnd = ($planEnd && $timelineEnd) ? $planEnd->diffInDays($timelineEnd, false) : null;
        @endphp

        <!-- Summary statistics -->
        <div class="card mb-3">
            <div class="card-body">
                <h6 class="mb-3">📈 Statistika promena i odstupanja</h6>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Aktivnost</th>
                                <th>Broj verzija</th>
                                <th>Prva verzija</th>
                                <th>Trenutna verzija</th>
                                <th>Pomeranje (start/end)</th>
                                <th>Odstupanje od plana (start/end)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>{{ $plan->grupaRadova->naziv ?? 'N/A' }}</td>
                                <td class="text-center">{{ $summary->count }}</td>
                                <td>
                                    @if($summary->first && $summary->first['pocetak_ir'] && $summary->first['kraj_ir'])
                                        {{ \Carbon\Carbon::parse($summary->first['pocetak_ir'])->format('d.m.Y') }} - {{ \Carbon\Carbon::parse($summary->first['kraj_ir'])->format('d.m.Y') }}
                                    @else - @endif
                                </td>
                                <td>
                                    @if($summary->last && $summary->last['pocetak_ir'] && $summary->last['kraj_ir'])
                                        {{ \Carbon\Carbon::parse($summary->last['pocetak_ir'])->format('d.m.Y') }} - {{ \Carbon\Carbon::parse($summary->last['kraj_ir'])->format('d.m.Y') }}
                                    @else - @endif
                                </td>
                                <td>
                                    @if($shiftStart !== null || $shiftEnd !== null)
                                        <div>
                                            @if($shiftStart === null) - @else
                                                @if($shiftStart < 0)
                                                    <span class="text-success">Start: ranije {{ abs($shiftStart) }}d</span>
                                                @elseif($shiftStart > 0)
                                                    <span class="text-danger">Start: kasnije {{ $shiftStart }}d</span>
                                                @else
                                                    Start: -
                                                @endif
                                            @endif
                                        </div>
                                        <div>
                                            @if($shiftEnd === null) - @else
                                                @if($shiftEnd < 0)
                                                    <span class="text-success">End: ranije {{ abs($shiftEnd) }}d</span>
                                                @elseif($shiftEnd > 0)
                                                    <span class="text-danger">End: kasnije {{ $shiftEnd }}d</span>
                                                @else
                                                    End: -
                                                @endif
                                            @endif
                                        </div>
                                    @else - @endif
                                </td>
                                <td>
                                    @if($planShiftStart === null && $planShiftEnd === null)
                                        -
                                    @else
                                        <div>
                                            @if($planShiftStart === null) - @else
                                                @if($planShiftStart < 0)
                                                    <span class="text-success">Plan start ranije {{ abs($planShiftStart) }}d</span>
                                                @elseif($planShiftStart > 0)
                                                    <span class="text-danger">Plan start kasnije {{ $planShiftStart }}d</span>
                                                @else
                                                    Plan start: -
                                                @endif
                                            @endif
                                        </div>
                                        <div>
                                            @if($planShiftEnd === null) - @else
                                                @if($planShiftEnd < 0)
                                                    <span class="text-success">Plan end ranije {{ abs($planShiftEnd) }}d</span>
                                                @elseif($planShiftEnd > 0)
                                                    <span class="text-danger">Plan end kasnije {{ $planShiftEnd }}d</span>
                                                @else
                                                    Plan end: -
                                                @endif
                                            @endif
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        @if(count($dateTimeline) > 0)
            <!-- Timeline datuma po verzijama -->
            <div class="card mb-4">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">📊 Timeline promena datuma po verzijama dinamike</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered">
                            <thead class="table-light">
                                <tr>
                                    <th>Verzija</th>
                                    <th>Datum izmene</th>
                                    <th>Korisnik</th>
                                    <th>Početak IR</th>
                                    <th>Kraj IR</th>
                                    <th>Trajanje (dana)</th>
                                    <th>Razlika sa prethodnom</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($dateTimeline as $index => $item)
                                    @php
                                        $pocetakDate = $item['pocetak_ir'] ? \Carbon\Carbon::parse($item['pocetak_ir']) : null;
                                        $krajDate = $item['kraj_ir'] ? \Carbon\Carbon::parse($item['kraj_ir']) : null;
                                        $trajanje = ($pocetakDate && $krajDate) ? $krajDate->diffInDays($pocetakDate) : null;
                                        
                                        // Razlika sa prethodnom verzijom
                                        $diffPocetak = null;
                                        $diffKraj = null;
                                        $diffTrajanje = null;
                                        
                                        if ($index > 0) {
                                            $prevItem = $dateTimeline[$index - 1];
                                            $prevPocetakDate = $prevItem['pocetak_ir'] ? \Carbon\Carbon::parse($prevItem['pocetak_ir']) : null;
                                            $prevKrajDate = $prevItem['kraj_ir'] ? \Carbon\Carbon::parse($prevItem['kraj_ir']) : null;
                                            $prevTrajanje = ($prevPocetakDate && $prevKrajDate) ? $prevKrajDate->diffInDays($prevPocetakDate) : null;
                                            
                                            if ($pocetakDate && $prevPocetakDate) {
                                                // compute signed difference as (previous -> current): positive = moved later, negative = moved earlier
                                                $diffPocetak = $prevPocetakDate->diffInDays($pocetakDate, false);
                                            }
                                            if ($krajDate && $prevKrajDate) {
                                                $diffKraj = $prevKrajDate->diffInDays($krajDate, false);
                                            }
                                            if ($trajanje !== null && $prevTrajanje !== null) {
                                                $diffTrajanje = $trajanje - $prevTrajanje;
                                            }
                                        }
                                    @endphp
                                    <tr>
                                        <td class="text-center">
                                            <span class="badge badge-primary">V{{ $item['verzija'] }}</span>
                                        </td>
                                        <td>{{ $item['created_at']->format('d.m.Y H:i') }}</td>
                                        <td>{{ $item['user'] }}</td>
                                        <td>
                                            @if($item['pocetak_ir'])
                                                <strong>{{ $pocetakDate->format('d.m.Y') }}</strong>
                                                @if($diffPocetak !== null)
                                                    <br>
                                                    @if($diffPocetak < 0)
                                                        <small class="text-success">Pomeren ranije za {{ abs($diffPocetak) }} dana</small>
                                                    @elseif($diffPocetak > 0)
                                                        <small class="text-danger">Pomeren kasnije za {{ $diffPocetak }} dana</small>
                                                    @else
                                                        <small class="text-muted">Bez promene</small>
                                                    @endif
                                                @endif
                                            @else
                                                <span class="text-muted">-</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if($item['kraj_ir'])
                                                <strong>{{ $krajDate->format('d.m.Y') }}</strong>
                                                @if($diffKraj !== null)
                                                    <br>
                                                    @if($diffKraj < 0)
                                                        <small class="text-success">Pomeren ranije za {{ abs($diffKraj) }} dana</small>
                                                    @elseif($diffKraj > 0)
                                                        <small class="text-danger">Pomeren kasnije za {{ $diffKraj }} dana</small>
                                                    @else
                                                        <small class="text-muted">Bez promene</small>
                                                    @endif
                                                @endif
                                            @else
                                                <span class="text-muted">-</span>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            @if($trajanje !== null)
                                                <span class="badge badge-info">{{ $trajanje }} dana</span>
                                            @else
                                                <span class="text-muted">-</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if($diffTrajanje !== null)
                                                @if($diffTrajanje < 0)
                                                    <span class="badge badge-success">Skraćeno za {{ abs($diffTrajanje) }} dana</span>
                                                @elseif($diffTrajanje > 0)
                                                    <span class="badge badge-danger">Produženo za {{ $diffTrajanje }} dana</span>
                                                @else
                                                    <span class="badge badge-secondary">Bez promene</span>
                                                @endif
                                            @else
                                                <span class="text-muted">-</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Grafički prikaz timeline-a -->
                    <div class="mt-4">
                        <h6>Vizualni timeline</h6>
                        <div class="timeline-visual" style="position: relative; height: 60px; background: #f0f0f0; border-radius: 5px; overflow: hidden;">
                            @php
                                $minDate = null;
                                $maxDate = null;
                                
                                foreach ($dateTimeline as $item) {
                                    if ($item['pocetak_ir']) {
                                        $d = \Carbon\Carbon::parse($item['pocetak_ir']);
                                        if (!$minDate || $d < $minDate) $minDate = $d;
                                    }
                                    if ($item['kraj_ir']) {
                                        $d = \Carbon\Carbon::parse($item['kraj_ir']);
                                        if (!$maxDate || $d > $maxDate) $maxDate = $d;
                                    }
                                }
                                
                                $totalDays = $minDate && $maxDate ? $maxDate->diffInDays($minDate) + 1 : 1;
                            @endphp
                            
                            @foreach($dateTimeline as $index => $item)
                                @php
                                    $pocetakDate = $item['pocetak_ir'] ? \Carbon\Carbon::parse($item['pocetak_ir']) : null;
                                    $krajDate = $item['kraj_ir'] ? \Carbon\Carbon::parse($item['kraj_ir']) : null;
                                    
                                    if ($pocetakDate && $krajDate && $minDate) {
                                        $leftPercent = ($pocetakDate->diffInDays($minDate) / $totalDays) * 100;
                                        $widthPercent = ($krajDate->diffInDays($pocetakDate) / $totalDays) * 100;
                                        $colors = ['#007bff', '#28a745', '#ffc107', '#dc3545', '#6f42c1', '#20c997'];
                                        $color = $colors[$index % count($colors)];
                                    }
                                @endphp
                                
                                @if(isset($leftPercent) && isset($widthPercent))
                                    <div style="position: absolute; left: {{ $leftPercent }}%; width: {{ $widthPercent }}%; height: 100%; background: {{ $color }}; opacity: 0.7; border: 2px solid {{ $color }};"
                                         title="V{{ $item['verzija'] }}: {{ $pocetakDate->format('d.m.Y') }} - {{ $krajDate->format('d.m.Y') }}">
                                        <small style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); color: white; font-weight: bold; font-size: 10px;">
                                            V{{ $item['verzija'] }}
                                        </small>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                        <div class="d-flex justify-content-between mt-2">
                            <small class="text-muted">{{ $minDate ? $minDate->format('d.m.Y') : '' }}</small>
                            <small class="text-muted">{{ $maxDate ? $maxDate->format('d.m.Y') : '' }}</small>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        @if($history->isEmpty())
            <div class="alert alert-warning">
                Nema zapisane istorije izmena za ovaj plan ugovaranja.
            </div>
        @else
            <!-- Timeline -->
            <div class="timeline">
                @foreach($history as $change)
                    <div class="timeline-item mb-4 p-3 border rounded" style="border-left: 4px solid #007bff !important;">
                        <div class="row">
                            <div class="col-md-3">
                                <h6 class="mb-2">
                                    <span class="badge badge-primary">Verzija {{ $change->verzija_br }}</span>
                                </h6>
                                <small class="text-muted d-block">
                                    📅 {{ $change->created_at->format('d.m.Y H:i:s') }}
                                </small>
                                @if($change->user)
                                    <small class="text-muted d-block">
                                        👤 {{ $change->user->name ?? 'Nepoznat korisnik' }}
                                    </small>
                                @endif
                                <small class="text-muted d-block mt-2">
                                    {{ $change->change_type === 'import' ? '📥 Import' : '✏️ Ručna izmena' }}
                                </small>
                            </div>
                            <div class="col-md-9">
                                @php
                                    $changedFields = $change->getChangedFields();
                                @endphp
                                
                                @if(count($changedFields) > 0)
                                    <table class="table table-sm table-borderless">
                                        <thead>
                                            <tr class="border-bottom">
                                                <th>Polje</th>
                                                <th style="width: 35%;">Stara vrednost</th>
                                                <th style="width: 35%;">Nova vrednost</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($changedFields as $fieldName => $fieldChange)
                                                <tr>
                                                    <td>
                                                        <strong>{{ __("plan.fields.$fieldName") ?? ucfirst(str_replace('_', ' ', $fieldName)) }}</strong>
                                                    </td>
                                                    <td>
                                                        @if($fieldChange['old'] === null)
                                                            <span class="text-muted">-</span>
                                                        @else
                                                            <code class="bg-light p-2 d-block text-truncate">{{ $fieldChange['old'] }}</code>
                                                        @endif
                                                    </td>
                                                    <td>
                                                        @if($fieldChange['new'] === null)
                                                            <span class="text-muted">-</span>
                                                        @else
                                                            <code class="bg-light p-2 d-block text-truncate" style="background-color: #e8f5e9 !important;">{{ $fieldChange['new'] }}</code>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                @else
                                    <p class="text-muted mb-0">Nema promenjena polja za ovu verziju.</p>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <!-- Sažetak izmena -->
            <div class="mt-5 pt-4 border-top">
                <h4>Sažetak izmena</h4>
                @php
                    $allChanges = [];
                    foreach($history as $change) {
                        foreach($change->getChangedFields() as $field => $data) {
                            if(!isset($allChanges[$field])) {
                                $allChanges[$field] = [
                                    'count' => 0,
                                    'first' => $data['old'],
                                    'last' => $data['new']
                                ];
                            }
                            $allChanges[$field]['count']++;
                            $allChanges[$field]['last'] = $data['new'];
                        }
                    }
                @endphp
                
                <table class="table">
                    <thead>
                        <tr>
                            <th>Polje</th>
                            <th>Broj izmena</th>
                            <th>Početna vrednost</th>
                            <th>Trenutna vrednost</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($allChanges as $fieldName => $data)
                            <tr>
                                <td><strong>{{ __("plan.fields.$fieldName") ?? ucfirst(str_replace('_', ' ', $fieldName)) }}</strong></td>
                                <td><span class="badge badge-info">{{ $data['count'] }}</span></td>
                                <td><code>{{ $data['first'] }}</code></td>
                                <td><code style="background-color: #e8f5e9;">{{ $data['last'] }}</code></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <!-- Dugme nazad -->
        <div class="mt-4">
            <a href="{{ route('plan-ugovaranja-projekta', $plan->project_id) }}" class="btn btn-secondary">
                ← Nazad na plan ugovaranja
            </a>
        </div>
    </div>
</div>

<style>
    .timeline {
        position: relative;
    }

    .timeline-item {
        background-color: #f9f9f9;
        transition: all 0.3s ease;
    }

    .timeline-item:hover {
        background-color: #f0f7ff;
        box-shadow: 0 2px 8px rgba(0, 123, 255, 0.15);
    }

    code {
        font-size: 0.85rem;
        word-break: break-word;
        white-space: normal;
    }
</style>

@endsection
