@php
    $charts = $percentTable['charts'] ?? [];
    $categories = $charts['categories'] ?? [];
    $timeline = $charts['timeline'] ?? [];
    $gauge = $charts['gauge'] ?? null;
    $hasBars = $categories !== [];
    $hasLine = !empty($timeline['labels']);
@endphp

@if($hasBars || $hasLine || $gauge !== null)
<div class="row g-3 mb-4">
    <div class="col-lg-7">
        <div class="card h-100 border-0 shadow-sm">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                    <h2 class="h6 mb-0">Budžet i realizacija po kategorijama</h2>
                    <span class="small text-muted">Iznosi su planirana vrednost radova</span>
                </div>
                <div class="d-flex gap-3 small mb-2">
                    <span><span class="d-inline-block rounded-circle me-1" style="width:.65rem;height:.65rem;background:#0f6f82;"></span>Budžet</span>
                    <span><span class="d-inline-block rounded-circle me-1" style="width:.65rem;height:.65rem;background:#c47b4a;"></span>Realizacija</span>
                </div>
                @if($hasBars)
                    <div style="height: {{ max(220, count($categories) * 52) }}px;">
                        <canvas id="nedeljniBudgetChart"></canvas>
                    </div>
                @else
                    <p class="text-muted small mb-0">Nema grupa radova za ovaj izveštaj.</p>
                @endif
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card h-100 border-0 shadow-sm">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <h2 class="h6 mb-2">Dinamika realizacije</h2>
                        <div class="d-flex flex-column gap-1 small">
                            <span><span class="d-inline-block rounded-circle me-1" style="width:.65rem;height:.65rem;background:#0f6f82;"></span>Planirano (kumulativno)</span>
                            <span><span class="d-inline-block rounded-circle me-1" style="width:.65rem;height:.65rem;background:#c47b4a;"></span>Realizovano (kumulativno)</span>
                        </div>
                    </div>
                    <div style="width:108px;height:108px;position:relative;">
                        <canvas id="nedeljniGaugeChart"></canvas>
                        <div class="position-absolute top-50 start-50 translate-middle text-center" style="line-height:1.1;">
                            <div class="fw-bold" style="font-size:1.05rem;">{{ $gauge !== null ? number_format((float) $gauge, 0, ',', '.') : '—' }}%</div>
                            <div class="text-muted" style="font-size:.65rem;">izvedeno</div>
                        </div>
                    </div>
                </div>
                @if($hasLine)
                    <div style="height: 280px;" class="mt-2">
                        <canvas id="nedeljniDinamikaChart"></canvas>
                    </div>
                @else
                    <p class="text-muted small mt-3 mb-0">Nema datuma dinamike za kumulativnu liniju.</p>
                @endif
            </div>
        </div>
    </div>
</div>
<p class="small text-muted mb-4">{{ $charts['note'] ?? '' }}</p>
<script type="application/json" id="nedeljni-charts-data">@json($charts)</script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
    const raw = document.getElementById('nedeljni-charts-data');
    if (!raw || typeof Chart === 'undefined') return;
    let data = {};
    try { data = JSON.parse(raw.textContent || '{}'); } catch (e) { return; }

    const fmt = function (v) {
        const n = Number(v || 0);
        try {
            return new Intl.NumberFormat('sr-RS', { maximumFractionDigits: 0 }).format(n);
        } catch (e) {
            return String(Math.round(n));
        }
    };

    const barEl = document.getElementById('nedeljniBudgetChart');
    const categories = data.categories || [];
    if (barEl && categories.length) {
        const valueLabels = {
            id: 'nedeljniBarValues',
            afterDatasetsDraw: function (chart) {
                const ctx = chart.ctx;
                chart.data.datasets.forEach(function (dataset, di) {
                    const meta = chart.getDatasetMeta(di);
                    meta.data.forEach(function (bar, i) {
                        const rawValue = dataset.data[i];
                        if (rawValue == null) return;
                        const text = fmt(rawValue);
                        ctx.save();
                        ctx.font = '600 11px sans-serif';
                        ctx.textBaseline = 'middle';
                        ctx.fillStyle = '#4b5563';
                        ctx.textAlign = 'left';
                        ctx.fillText(text, bar.x + 6, bar.y);
                        ctx.restore();
                    });
                });
            }
        };
        new Chart(barEl, {
            type: 'bar',
            data: {
                labels: categories.map(function (row) { return row.label; }),
                datasets: [
                    {
                        label: 'Budžet',
                        data: categories.map(function (row) { return row.budget; }),
                        backgroundColor: '#0f6f82',
                        borderRadius: 4,
                        barPercentage: 0.7,
                        categoryPercentage: 0.7
                    },
                    {
                        label: 'Realizacija',
                        data: categories.map(function (row) { return row.realized; }),
                        backgroundColor: '#c47b4a',
                        borderRadius: 4,
                        barPercentage: 0.7,
                        categoryPercentage: 0.7
                    }
                ]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                layout: { padding: { right: 72 } },
                plugins: { legend: { display: false } },
                scales: {
                    x: {
                        beginAtZero: true,
                        grid: { color: '#eef2f4' },
                        ticks: { callback: function (v) { return fmt(v); } }
                    },
                    y: { grid: { display: false } }
                }
            },
            plugins: [valueLabels]
        });
    }

    const lineEl = document.getElementById('nedeljniDinamikaChart');
    const timeline = data.timeline || {};
    if (lineEl && (timeline.labels || []).length) {
        new Chart(lineEl, {
            type: 'line',
            data: {
                labels: timeline.labels,
                datasets: [
                    {
                        label: 'Planirano (kumulativno)',
                        data: timeline.planned || [],
                        borderColor: '#0f6f82',
                        backgroundColor: 'rgba(15,111,130,0.08)',
                        pointBackgroundColor: '#0f6f82',
                        pointRadius: 4,
                        tension: 0.35,
                        fill: true
                    },
                    {
                        label: 'Realizovano (kumulativno)',
                        data: timeline.realized || [],
                        borderColor: '#c47b4a',
                        backgroundColor: '#c47b4a',
                        pointBackgroundColor: '#c47b4a',
                        pointRadius: 4,
                        tension: 0.35,
                        fill: false,
                        spanGaps: false
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: {
                        min: 0,
                        max: 100,
                        ticks: { callback: function (v) { return v + '%'; } },
                        grid: { color: '#eef2f4' }
                    },
                    x: { grid: { display: false } }
                }
            }
        });
    }

    const gaugeEl = document.getElementById('nedeljniGaugeChart');
    if (gaugeEl) {
        const done = Math.max(0, Math.min(100, Number(data.gauge || 0)));
        new Chart(gaugeEl, {
            type: 'doughnut',
            data: {
                labels: ['Izvedeno', 'Preostalo'],
                datasets: [{
                    data: [done, Math.max(0, 100 - done)],
                    backgroundColor: ['#0f6f82', '#e6ebef'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '72%',
                plugins: { legend: { display: false }, tooltip: { enabled: false } }
            }
        });
    }
})();
</script>
@endif
