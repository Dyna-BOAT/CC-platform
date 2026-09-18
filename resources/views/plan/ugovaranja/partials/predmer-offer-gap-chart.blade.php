@php
    $gap = $predmerOfferGap ?? [];
    $hasGap = (bool) ($gap['has_data'] ?? false);
    $gapId = $gapChartId ?? 'predmer-offer-gap';
@endphp
@if($hasGap)
<div class="p-3 rounded border border-dark border-opacity-10 mb-3 js-predmer-offer-gap" data-gap-id="{{ $gapId }}">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
        <div>
            <div class="fw-semibold">Predmer u dinamici — nije ugovoreno
                <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                   title="Sve pozicije predmera u poslednjoj verziji dinamike. Ugovoreno = ima par u Excelu odobrene ponude (Obrada) ili u GK količinama, po šifri / POZ / opisu. Nije ugovoreno = količina u dinamici bez tog para."></i>
            </div>
            <div class="small text-muted">
                Dinamika v{{ (int) ($gap['verzija_br'] ?? 0) }}
                · {{ (int) ($gap['dinamika_rows'] ?? 0) }} stavki
                · {{ (int) ($gap['offer_rows'] ?? 0) }} stavki odobrene ponude / GK
            </div>
        </div>
        <div class="btn-group btn-group-sm" role="group" aria-label="Grupisanje">
            <button type="button" class="btn btn-outline-secondary active js-gap-group" data-group="grupa">Po grupi radova</button>
            <button type="button" class="btn btn-outline-secondary js-gap-group" data-group="sheet">Po listu predmera</button>
        </div>
    </div>
    <div class="row g-2 mb-3">
        <div class="col-6 col-md-3">
            <div class="p-2 rounded border h-100">
                <div class="small text-muted">Količina u dinamici</div>
                <div class="fw-bold">{{ number_format((float) ($gap['total_qty'] ?? 0), 2, ',', '.') }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="p-2 rounded border border-success border-opacity-25 h-100">
                <div class="small text-muted">Ima par u ponudi</div>
                <div class="fw-bold text-success">{{ number_format((float) ($gap['ugovoreno_qty'] ?? 0), 2, ',', '.') }}</div>
                <div class="small text-muted">{{ (int) ($gap['ugovoreno_count'] ?? 0) }} stavki</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="p-2 rounded border border-danger border-opacity-25 h-100">
                <div class="small text-muted">Nije ugovoreno</div>
                <div class="fw-bold text-danger">{{ number_format((float) ($gap['nije_qty'] ?? 0), 2, ',', '.') }}</div>
                <div class="small text-muted">{{ (int) ($gap['nije_count'] ?? 0) }} stavki</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="p-2 rounded border h-100">
                <div class="small text-muted">Udeo neugovorenog</div>
                <div class="fw-bold text-danger">{{ number_format((float) ($gap['nije_pct_qty'] ?? 0), 1, ',', '.') }}%</div>
                <div class="small text-muted">po količini · {{ number_format((float) ($gap['nije_pct_count'] ?? 0), 1, ',', '.') }}% po stavkama</div>
            </div>
        </div>
    </div>
    <div style="position:relative; height: {{ max(220, min(420, 48 + (count($gap['by_grupa']['labels'] ?? []) * 28))) }}px;">
        <canvas id="{{ $gapId }}-chart"></canvas>
    </div>
    <div class="small text-muted mt-1">Horizontalni zbir: zelena = količina sa parom u odobrenoj ponudi, crvena = količina bez para.</div>

    @if(! empty($gap['nije_rows']))
        <details class="mt-3">
            <summary class="small fw-semibold" style="cursor:pointer;">
                Stavke bez para ({{ (int) ($gap['nije_count'] ?? 0) }})
            </summary>
            <div class="table-responsive mt-2">
                <table class="table table-sm table-bordered align-middle mb-0" style="font-size:0.82rem;">
                    <thead class="table-light">
                        <tr>
                            <th>POZ</th>
                            <th>Šifra</th>
                            <th>Opis</th>
                            <th>JM</th>
                            <th class="text-end">Količina</th>
                            <th>Grupa</th>
                            <th>List</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($gap['nije_rows'] as $row)
                            <tr>
                                <td>{{ $row['poz'] !== '' ? $row['poz'] : '—' }}</td>
                                <td>{{ $row['sifra'] !== '' ? $row['sifra'] : '—' }}</td>
                                <td>{{ \Illuminate\Support\Str::limit($row['opis'] ?: '—', 80) }}</td>
                                <td>{{ $row['jm'] !== '' ? $row['jm'] : '—' }}</td>
                                <td class="text-end">{{ number_format((float) $row['kolicina'], 3, ',', '.') }}</td>
                                <td>{{ $row['grupa'] }}</td>
                                <td>{{ $row['sheet'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif
</div>
<script>
(function () {
    const root = document.currentScript && document.currentScript.previousElementSibling;
    if (!root) return;
    const data = @json([
        'by_grupa' => $gap['by_grupa'] ?? ['labels' => [], 'ugovoreno' => [], 'nije' => []],
        'by_sheet' => $gap['by_sheet'] ?? ['labels' => [], 'ugovoreno' => [], 'nije' => []],
    ]);
    function ensureChartJs(done) {
        if (typeof Chart !== 'undefined') {
            done();
            return;
        }
        const existing = document.querySelector('script[src*="chart.js"]');
        if (existing) {
            existing.addEventListener('load', done);
            return;
        }
        const s = document.createElement('script');
        s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js';
        s.onload = done;
        document.head.appendChild(s);
    }
    function fmt(n) {
        return new Intl.NumberFormat('sr-RS', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(Number(n || 0));
    }
    function boot() {
        const canvas = root.querySelector('canvas');
        if (!canvas || typeof Chart === 'undefined') return;
        let chart = null;
        function draw(group) {
            const series = group === 'sheet' ? data.by_sheet : data.by_grupa;
            const cfg = {
                type: 'bar',
                data: {
                    labels: series.labels || [],
                    datasets: [
                        {
                            label: 'Ima par u odobrenoj ponudi',
                            data: series.ugovoreno || [],
                            backgroundColor: '#198754',
                            borderWidth: 0,
                        },
                        {
                            label: 'Nije ugovoreno',
                            data: series.nije || [],
                            backgroundColor: '#dc3545',
                            borderWidth: 0,
                        },
                    ],
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        x: {
                            stacked: true,
                            title: { display: true, text: 'Količina (predmer)' },
                            ticks: { callback: function (v) { return fmt(v); } },
                        },
                        y: { stacked: true },
                    },
                    plugins: {
                        legend: { position: 'bottom' },
                        tooltip: {
                            callbacks: {
                                label: function (ctx) {
                                    return (ctx.dataset.label || '') + ': ' + fmt(ctx.parsed.x);
                                },
                            },
                        },
                    },
                },
            };
            if (chart) {
                chart.data = cfg.data;
                chart.update();
                return;
            }
            chart = new Chart(canvas, cfg);
        }
        root.querySelectorAll('.js-gap-group').forEach(function (btn) {
            btn.addEventListener('click', function () {
                root.querySelectorAll('.js-gap-group').forEach(function (b) { b.classList.remove('active'); });
                btn.classList.add('active');
                draw(btn.dataset.group || 'grupa');
            });
        });
        draw('grupa');
    }
    ensureChartJs(boot);
})();
</script>
@endif
