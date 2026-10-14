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

    @php
        $hints = [
            'upiti' => 'Liste ponuda ovog projekta ili njegovog tendera kojima je mejl poslat (datum slanja ili broj poslatih mejlova). U zbiru se svaka lista računa jednom.',
            'pristigle' => 'Dokumenti ponuda okačeni na te liste (broj fajlova na listi, ne broj lista).',
            'pozicije' => 'Stavke poslednjeg predmer drafta koji već ima kategoriju. Jedna pozicija je jedinstvena šifra ili redni broj na tom sheetu.',
            'prepoznato' => 'Stavka aktuelne verzije dinamike nosi istu šifru ili redni broj i isti sheet predmera.',
            'ugovoreno' => 'Ta stavka dinamike je vezana za plan podugovaranja koji ima ugovor podizvođača ili status ugovoreno.',
            'grupa' => 'Šifarnik grupa radova: šifra i naziv grupe sa stavke predmera ili sa liste ponuda.',
            'sheet' => 'Naziv sheeta iz izvora predmer drafta.',
            'upiti_grupe' => 'Broj poslatih upita grupe radova tog sheeta. Ista lista ulazi u svaku svoju grupu, pa se broj ponavlja na sheetovima te grupe.',
            'chart_grupa' => 'Levi stubac: poslati upiti te grupe. Desni stubac: dokumenti ponuda na tim listama. Lista u više grupa ulazi u svaku.',
            'chart_sheet' => 'Pozicije sheeta iz predmer drafta. Na dinamici su one koje aktuelna dinamika prati. Ugovorene su one čiji je plan vezan i ima ugovor.',
        ];
    @endphp
    <div class="row g-2 mb-3">
        @foreach([
            ['Poslati upiti', $totals['upiti'] ?? 0, $hints['upiti']],
            ['Pristigli dokumenti', $totals['pristigle'] ?? 0, $hints['pristigle']],
            ['Pozicije predmera', $totals['pozicije'] ?? 0, $hints['pozicije']],
            ['Na dinamici', $totals['prepoznato'] ?? 0, $hints['prepoznato']],
            ['Ugovoreno', $totals['ugovoreno'] ?? 0, $hints['ugovoreno']],
        ] as [$label, $value, $hint])
            <div class="col-6 col-md">
                <div class="border rounded p-2 h-100">
                    <div class="small text-muted presek-hint" data-presek-hint="{{ $hint }}">{{ $label }}</div>
                    <div class="h5 mb-0">{{ $value }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <p class="small text-muted">
        Upit je lista ponuda kojoj je mejl poslat. Pristigla ponuda je dokument okačen na tu listu.
        Pozicija predmera je na dinamici kad je aktuelna verzija vodi po šifri ili rednom broju i sheetu.
        Ugovorena je kad je ta stavka vezana za plan koji ima ugovor podizvođača.
    </p>

    @if($grupe === [] && $sheets === [])
        <div class="alert alert-light border">Još nema obrađenog predmera sa kategorijama ni upita za ovaj projekat.</div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <h2 class="h6 presek-hint" data-presek-hint="{{ $hints['chart_grupa'] }}">Po grupi radova</h2>
                    <canvas id="presekGrupaChart" height="220"></canvas>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <h2 class="h6 presek-hint" data-presek-hint="{{ $hints['chart_sheet'] }}">Po sheetu predmera</h2>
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
                        <th class="presek-hint" data-presek-hint="{{ $hints['grupa'] }}">Grupa</th>
                        <th class="text-end presek-hint" data-presek-hint="{{ $hints['upiti'] }}">Upiti</th>
                        <th class="text-end presek-hint" data-presek-hint="{{ $hints['pristigle'] }}">Pristigli dokumenti</th>
                        <th class="text-end presek-hint" data-presek-hint="{{ $hints['pozicije'] }}">Pozicije</th>
                        <th class="text-end presek-hint" data-presek-hint="{{ $hints['prepoznato'] }}">Na dinamici</th>
                        <th class="text-end presek-hint" data-presek-hint="{{ $hints['ugovoreno'] }}">Ugovoreno</th>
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
                        <th class="presek-hint" data-presek-hint="{{ $hints['sheet'] }}">Sheet</th>
                        <th class="presek-hint" data-presek-hint="{{ $hints['grupa'] }}">Grupa</th>
                        <th class="text-end presek-hint" data-presek-hint="{{ $hints['upiti_grupe'] }}">Upiti grupe</th>
                        <th class="text-end presek-hint" data-presek-hint="{{ $hints['pristigle'] }}">Pristigli dokumenti</th>
                        <th class="text-end presek-hint" data-presek-hint="{{ $hints['pozicije'] }}">Pozicije</th>
                        <th class="text-end presek-hint" data-presek-hint="{{ $hints['prepoznato'] }}">Na dinamici</th>
                        <th class="text-end presek-hint" data-presek-hint="{{ $hints['ugovoreno'] }}">Ugovoreno</th>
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
<div id="presek-hover" hidden></div>
<style>
    .presek-hint { text-decoration: underline dotted; cursor: default; }
    #presek-hover {
        position: fixed;
        z-index: 1080;
        max-width: 320px;
        background: #1f2933;
        color: #fff;
        font-size: 12px;
        line-height: 1.4;
        padding: 8px 10px;
        border-radius: 6px;
        pointer-events: none;
    }
</style>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
    const box = document.getElementById('presek-hover');
    function place(event) {
        if (!box || box.hidden) return;
        const pad = 12;
        let x = event.clientX + pad;
        let y = event.clientY + pad;
        const rect = box.getBoundingClientRect();
        if (x + rect.width > window.innerWidth - 8) x = event.clientX - rect.width - pad;
        if (y + rect.height > window.innerHeight - 8) y = event.clientY - rect.height - pad;
        box.style.left = x + 'px';
        box.style.top = y + 'px';
    }
    document.querySelectorAll('[data-presek-hint]').forEach(function (el) {
        el.addEventListener('mouseenter', function (event) {
            box.textContent = el.getAttribute('data-presek-hint') || '';
            box.hidden = false;
            place(event);
        });
        el.addEventListener('mousemove', place);
        el.addEventListener('mouseleave', function () { box.hidden = true; });
    });

    const grupe = @json($chartGrupe);
    const sheets = @json($chartSheets);
    const teal = '#0f6f82';
    const orange = '#c47b4a';
    const green = '#1f6b4a';
    const hints = @json($hints);
    const tip = {
        plugins: {
            tooltip: {
                callbacks: {
                    footer: function (items) {
                        const label = items[0] && items[0].dataset ? items[0].dataset.label : '';
                        if (label === 'Poslati upiti') return hints.upiti;
                        if (label === 'Pristigli dokumenti') return hints.pristigle;
                        if (label === 'Pozicije') return hints.pozicije;
                        if (label === 'Na dinamici') return hints.prepoznato;
                        if (label === 'Ugovoreno') return hints.ugovoreno;
                        return '';
                    }
                }
            }
        }
    };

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
            options: Object.assign({ responsive: true, scales: { x: { ticks: { maxRotation: 40, minRotation: 0 } }, y: { beginAtZero: true } } }, tip)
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
                    { label: 'Na dinamici', data: sheets.map(function (row) { return row.prepoznato; }), backgroundColor: orange },
                    { label: 'Ugovoreno', data: sheets.map(function (row) { return row.ugovoreno; }), backgroundColor: green }
                ]
            },
            options: Object.assign({ responsive: true, scales: { x: { ticks: { maxRotation: 40, minRotation: 0 } }, y: { beginAtZero: true } } }, tip)
        });
    }
})();
</script>
@endpush
