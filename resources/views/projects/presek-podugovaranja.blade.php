@extends('layouts.app')
@include('layouts.navigation')

@section('content')
@php
    $totals = $pregled['totals'] ?? [];
    $grupe = $pregled['grupe'] ?? [];
    $sheets = $pregled['sheets'] ?? [];
    $chartGrupe = array_slice($grupe, 0, 12);
    $chartSheets = array_slice($sheets, 0, 12);
@endphp
<div class="container-fluid py-4" style="max-width: 1180px;">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">Presek plana podugovaranja</h1>
            <p class="text-muted small mb-0">
                {{ $project->name }}
                @if(!empty($pregled['draft']))
                    · predmer sa kategorijama, draft #{{ $pregled['draft']['id'] }}
                @endif
            </p>
        </div>
        <a href="{{ route('projects.overview', $project) }}" class="btn btn-outline-secondary btn-sm">← Projekat</a>
    </div>

    <div class="row g-2 mb-3">
        @foreach([
            ['Poslati upiti', $totals['upiti'] ?? 0],
            ['Pristigli dokumenti', $totals['pristigle'] ?? 0],
            ['Pozicije predmera', $totals['pozicije'] ?? 0],
            ['Prepoznato na planu', $totals['prepoznato'] ?? 0],
            ['Ugovoreno', $totals['ugovoreno'] ?? 0],
        ] as [$label, $value])
            <div class="col-6 col-md">
                <div class="border rounded p-2 h-100">
                    <div class="small text-muted">{{ $label }}</div>
                    <div class="h5 mb-0">{{ $value }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <p class="small text-muted">
        Upit je lista ponuda kojoj je mejl poslat. Pristigla ponuda je dokument okačen na tu listu.
        Pozicija predmera se prepoznaje po šifri ili rednom broju, kao u tenderskom predmeru, pa po opisu.
        Ugovorena je kad plan podugovaranja ima ugovor ili datum potpisivanja.
    </p>

    @if($grupe === [] && $sheets === [])
        <div class="alert alert-light border">Još nema obrađenog predmera sa kategorijama ni upita za ovaj projekat.</div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <h2 class="h6">Po grupi radova</h2>
                    <canvas id="presekGrupaChart" height="220"></canvas>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <h2 class="h6">Po sheetu predmera</h2>
                    <canvas id="presekSheetChart" height="220"></canvas>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white"><strong>Grupe radova</strong></div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead>
                    <tr>
                        <th>Grupa</th>
                        <th class="text-end">Upiti</th>
                        <th class="text-end">Pristigli dokumenti</th>
                        <th class="text-end">Pozicije</th>
                        <th class="text-end">Prepoznato</th>
                        <th class="text-end">Ugovoreno</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($grupe as $row)
                        <tr>
                            <td>{{ $row['label'] }}</td>
                            <td class="text-end">{{ $row['upiti'] }}</td>
                            <td class="text-end">{{ $row['pristigle'] }}</td>
                            <td class="text-end">{{ $row['pozicije'] }}</td>
                            <td class="text-end">{{ $row['prepoznato'] }}</td>
                            <td class="text-end">{{ $row['ugovoreno'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-muted">Nema grupa.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white"><strong>Sheetovi predmera</strong></div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead>
                    <tr>
                        <th>Sheet</th>
                        <th>Grupa</th>
                        <th class="text-end">Upiti grupe</th>
                        <th class="text-end">Pristigli dokumenti</th>
                        <th class="text-end">Pozicije</th>
                        <th class="text-end">Prepoznato</th>
                        <th class="text-end">Ugovoreno</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($sheets as $row)
                        <tr>
                            <td>{{ $row['sheet'] }}</td>
                            <td>{{ $row['grupa'] }}</td>
                            <td class="text-end">{{ $row['upiti'] }}</td>
                            <td class="text-end">{{ $row['pristigle'] }}</td>
                            <td class="text-end">{{ $row['pozicije'] }}</td>
                            <td class="text-end">{{ $row['prepoznato'] }}</td>
                            <td class="text-end">{{ $row['ugovoreno'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-muted">Nema sheetova sa kategorijama.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
    const grupe = @json($chartGrupe);
    const sheets = @json($chartSheets);
    const teal = '#0f6f82';
    const orange = '#c47b4a';
    const green = '#1f6b4a';

    const grupaEl = document.getElementById('presekGrupaChart');
    if (grupaEl && grupe.length) {
        new Chart(grupaEl, {
            type: 'bar',
            data: {
                labels: grupe.map(function (row) { return row.label; }),
                datasets: [
                    { label: 'Poslati upiti', data: grupe.map(function (row) { return row.upiti; }), backgroundColor: teal },
                    { label: 'Pristigli dokumenti', data: grupe.map(function (row) { return row.pristigle; }), backgroundColor: orange }
                ]
            },
            options: { responsive: true, scales: { x: { ticks: { maxRotation: 40, minRotation: 0 } }, y: { beginAtZero: true } } }
        });
    }

    const sheetEl = document.getElementById('presekSheetChart');
    if (sheetEl && sheets.length) {
        new Chart(sheetEl, {
            type: 'bar',
            data: {
                labels: sheets.map(function (row) { return row.sheet; }),
                datasets: [
                    { label: 'Pozicije', data: sheets.map(function (row) { return row.pozicije; }), backgroundColor: teal },
                    { label: 'Prepoznato', data: sheets.map(function (row) { return row.prepoznato; }), backgroundColor: orange },
                    { label: 'Ugovoreno', data: sheets.map(function (row) { return row.ugovoreno; }), backgroundColor: green }
                ]
            },
            options: { responsive: true, scales: { x: { ticks: { maxRotation: 40, minRotation: 0 } }, y: { beginAtZero: true } } }
        });
    }
})();
</script>
@endpush
