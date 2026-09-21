@php
    $cov = $izvodjenjeNabavkaCoverage ?? [];
    $hasCov = (bool) ($cov['has_data'] ?? false);
    $isAdminCov = (bool) ($coverageIsAdmin ?? false);
    $showPublicGap = (bool) ($cov['public_visible'] ?? false);
    $covId = $coverageChartId ?? 'gantt-izvodjenje-nabavka';
    $tipLabels = [
        'radimaterijal' => 'Rad i materijal',
        'rad' => 'Samo rad',
        'materijal' => 'Samo materijal',
    ];
    $tipHints = [
        'radimaterijal' => 'Ugovoreno sa podizvođačem za izvođenje i materijal. Na planu nabavke obično nije potrebna posebna nabavka.',
        'rad' => 'Izvođenje je ugovoreno. Materijal ide na plan nabavke — vidi da li je tamo ugovoren sa dobavljačem / podizvođačem.',
        'materijal' => 'Ugovorena je samo nabavka materijala. Izvođenje (rad) još nije ugovoreno sa podizvođačem.',
        'nema' => 'Nema ugovorene ponude ni veze na plan ugovaranja. Proveri izvođenje i plan nabavke.',
    ];
    if (! empty($cov['counts_po_tipu']['nema']) || ! empty($cov['nema_tipa']) || ! empty($cov['po_tipu']['nema'])) {
        $tipLabels['nema'] = 'Bez tipa ponude';
    }
@endphp
@if($showPublicGap)
<div class="p-3 rounded border border-warning border-opacity-50 bg-warning bg-opacity-10 mb-3">
    <div class="fw-semibold mb-1">Nedostaje veza predmer → dinamika / plan nabavke</div>
    <div class="small text-muted mb-2">
        Ovo vidi ceo tim jer lanac još nije povezan. Detaljna analiza ugovaranja ostaje adminu.
    </div>
    <div class="row g-2">
        <div class="col-md-4">
            <div class="p-2 rounded border bg-white h-100">
                <div class="small text-muted">Predmer</div>
                @if(! empty($cov['predmer_ucitan']))
                    <div class="fw-semibold">Učitan</div>
                @else
                    <div class="fw-semibold text-danger">Nije učitan</div>
                @endif
                <div class="small text-muted">{{ (int) ($cov['counts']['bez_predmera'] ?? 0) }} stavki dinamike bez veze sa predmerom</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="p-2 rounded border bg-white h-100">
                <div class="small text-muted">Dinamika izvođenja</div>
                <div class="fw-semibold">v{{ (int) ($cov['verzija_br'] ?? 0) ?: '—' }} · {{ (int) ($cov['counts']['dinamika'] ?? 0) }} stavki</div>
                @if(isset($project))
                    <a class="small" href="{{ route('dinamika.manage', ['project' => $project]) }}">Otvori dinamiku</a>
                @endif
            </div>
        </div>
        <div class="col-md-4">
            <div class="p-2 rounded border bg-white h-100">
                <div class="small text-muted">Plan nabavke</div>
                @if((int) ($cov['nabavka_verzija'] ?? 0) > 0)
                    <div class="fw-semibold">v{{ (int) $cov['nabavka_verzija'] }}</div>
                @else
                    <div class="fw-semibold text-danger">Nije kreiran</div>
                @endif
                <div class="small text-muted">{{ (int) ($cov['counts']['bez_nabavke'] ?? 0) }} stavki dinamike nije na planu nabavke</div>
                @if(! empty($cov['nabavka_url']))
                    <a class="small" href="{{ $cov['nabavka_url'] }}">Otvori plan nabavke</a>
                @endif
            </div>
        </div>
    </div>
    @if(! empty($cov['bez_predmera']))
        <details class="mt-2">
            <summary class="small fw-semibold" style="cursor:pointer;">Stavke dinamike bez veze sa predmerom ({{ (int) ($cov['counts']['bez_predmera'] ?? 0) }})</summary>
            @include('plan.ugovaranja.partials.izvodjenje-nabavka-rows-table', ['rows' => $cov['bez_predmera'], 'showNabavka' => true])
        </details>
    @endif
    @if(! empty($cov['bez_nabavke']))
        <details class="mt-2">
            <summary class="small fw-semibold" style="cursor:pointer;">Stavke dinamike koje nisu na planu nabavke ({{ (int) ($cov['counts']['bez_nabavke'] ?? 0) }})</summary>
            @include('plan.ugovaranja.partials.izvodjenje-nabavka-rows-table', ['rows' => $cov['bez_nabavke'], 'showNabavka' => true])
        </details>
    @endif
</div>
@endif
@if($isAdminCov && $hasCov)
<div class="p-3 rounded border border-dark border-opacity-10 mb-3 js-izvodjenje-nabavka" data-cov-id="{{ $covId }}">
    <div class="fw-semibold mb-1">
        Stavke dinamike — ugovaranje izvođenja i nabavke
        <span class="badge bg-secondary">Admin</span>
    </div>
    <div class="small text-muted mb-3">
        Dinamika v{{ (int) ($cov['verzija_br'] ?? 0) }}
        · {{ (int) ($cov['counts']['dinamika'] ?? 0) }} stavki.
        Prikaz je po stavkama dinamike; veza sa predmerom (ako postoji) stoji u opisu.
        Prvo: šta <strong>nije ugovoreno za izvođenje</strong> (nema ugovor za rad / rad+materijal).
        Pozicije koje su direktni troškovi možeš označiti na listi — ne ulaze u neugovoreno.
        Zatim: isti redovi po tipu ugovorene ponude i veza na plan nabavke.
    </div>

    <div class="row g-2 mb-3">
        <div class="col-6 col-md-3">
            <div class="p-2 rounded border border-danger border-opacity-25 h-100">
                <div class="small text-muted">Nije ugovoreno za izvođenje</div>
                <div class="fw-bold text-danger">{{ (int) ($cov['counts']['izvodjenje_ne'] ?? 0) }} stavki</div>
                <div class="small text-muted">{{ number_format((float) ($cov['counts']['izvodjenje_qty_ne'] ?? 0), 2, ',', '.') }} količine · {{ number_format((float) ($cov['izvodjenje_pct_ne'] ?? 0), 1, ',', '.') }}%</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="p-2 rounded border border-success border-opacity-25 h-100">
                <div class="small text-muted">Ugovoreno za izvođenje</div>
                <div class="fw-bold text-success">{{ (int) ($cov['counts']['izvodjenje_da'] ?? 0) }} stavki</div>
                <div class="small text-muted">{{ number_format((float) ($cov['counts']['izvodjenje_qty_da'] ?? 0), 2, ',', '.') }} količine</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="p-2 rounded border h-100">
                <div class="small text-muted">Direktni troškovi</div>
                <div class="fw-bold">{{ (int) ($cov['counts']['akvizacioni'] ?? 0) }} stavki</div>
                <div class="small text-muted">{{ number_format((float) ($cov['counts']['akvizacioni_qty'] ?? 0), 2, ',', '.') }} količine</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="p-2 rounded border h-100">
                <div class="small text-muted">Plan nabavke</div>
                <div class="fw-bold">v{{ (int) ($cov['nabavka_verzija'] ?? 0) ?: '—' }}</div>
                @if(! empty($cov['nabavka_url']))
                    <a class="small" href="{{ $cov['nabavka_url'] }}">Otvori plan nabavke</a>
                @endif
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="p-2 rounded border h-100">
                <div class="small text-muted">Udeo neugovorenog (količina)</div>
                <div class="fw-bold text-danger">{{ number_format((float) ($cov['izvodjenje_pct_ne_qty'] ?? 0), 1, ',', '.') }}%</div>
            </div>
        </div>
    </div>

    <div class="fw-semibold small mb-1">1) Nije ugovoreno za izvođenje — po grupi radova</div>
    <div style="position:relative; height: {{ max(180, min(360, 40 + (count($cov['izvodjenje_chart']['labels'] ?? []) * 26))) }}px;">
        <canvas id="{{ $covId }}-chart"></canvas>
    </div>

    @if(request()->has('coverage_lista') && session('success'))
        <div class="alert alert-success py-2 small">{{ session('success') }}</div>
    @endif
    @if(request()->has('coverage_lista') && session('error'))
        <div class="alert alert-danger py-2 small">{{ session('error') }}</div>
    @endif

    @if(! empty($cov['nije_izvodjenje']))
        <details class="mt-2" id="coverage-nije-izvodjenje" {{ request('coverage_lista') === 'nije' ? 'open' : '' }}>
            <summary class="small fw-semibold" style="cursor:pointer;">Lista pozicija bez ugovora za izvođenje ({{ (int) ($cov['counts']['izvodjenje_ne'] ?? 0) }})</summary>
            <p class="small text-muted mb-1 mt-2">Označi pozicije koje su direktni troškovi — ne trebaju ugovor sa podizvođačem za izvođenje.</p>
            @include('plan.ugovaranja.partials.izvodjenje-nabavka-rows-table', [
                'rows' => $cov['nije_izvodjenje'],
                'showNabavka' => true,
                'showAkvizacioniAction' => true,
                'akvizacioniOn' => false,
                'akvizacioniProject' => $project ?? null,
            ])
        </details>
    @endif

    @if(! empty($cov['akvizacioni']))
        <details class="mt-2" id="coverage-akvizacioni" {{ request('coverage_lista') === 'akvizacioni' ? 'open' : '' }}>
            <summary class="small fw-semibold" style="cursor:pointer;">Direktni troškovi ({{ (int) ($cov['counts']['akvizacioni'] ?? 0) }})</summary>
            @include('plan.ugovaranja.partials.izvodjenje-nabavka-rows-table', [
                'rows' => $cov['akvizacioni'],
                'showNabavka' => true,
                'showAkvizacioniAction' => true,
                'akvizacioniOn' => true,
                'akvizacioniProject' => $project ?? null,
            ])
        </details>
    @endif

    <div class="fw-semibold small mt-4 mb-2">2) Po tipu ugovorene ponude — veza na plan nabavke</div>
    <ul class="nav nav-tabs nav-tabs-sm mb-2" role="tablist">
        @foreach($tipLabels as $tipKey => $tipLabel)
            @php $n = (int) ($cov['counts_po_tipu'][$tipKey] ?? count($cov['po_tipu'][$tipKey] ?? [])); @endphp
            <li class="nav-item" role="presentation">
                <button class="nav-link {{ $loop->first ? 'active' : '' }} py-1 px-2"
                        type="button"
                        data-bs-toggle="tab"
                        data-bs-target="#{{ $covId }}-{{ $tipKey }}"
                        role="tab">
                    {{ $tipLabel }}
                    <span class="badge bg-light text-dark">{{ $n }}</span>
                </button>
            </li>
        @endforeach
    </ul>
    <div class="tab-content">
        @foreach($tipLabels as $tipKey => $tipLabel)
            <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }}" id="{{ $covId }}-{{ $tipKey }}" role="tabpanel">
                <p class="small text-muted mb-2">{{ $tipHints[$tipKey] }}</p>
                @if(! empty($cov['po_tipu'][$tipKey]))
                    @include('plan.ugovaranja.partials.izvodjenje-nabavka-rows-table', ['rows' => $cov['po_tipu'][$tipKey], 'showNabavka' => true])
                @else
                    <p class="small text-muted mb-0">Nema pozicija sa ovim tipom ugovorene ponude.</p>
                @endif
            </div>
        @endforeach
    </div>
</div>
<script>
(function () {
    const root = document.currentScript && document.currentScript.previousElementSibling;
    if (!root) return;
    const series = @json($cov['izvodjenje_chart'] ?? ['labels' => [], 'qty' => [], 'count' => []]);
    function ensureChartJs(done) {
        if (typeof Chart !== 'undefined') { done(); return; }
        const existing = document.querySelector('script[src*="chart.js"]');
        if (existing) { existing.addEventListener('load', done); return; }
        const s = document.createElement('script');
        s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js';
        s.onload = done;
        document.head.appendChild(s);
    }
    function fmt(n) {
        return new Intl.NumberFormat('sr-RS', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(Number(n || 0));
    }
    ensureChartJs(function () {
        const canvas = root.querySelector('canvas');
        if (!canvas || typeof Chart === 'undefined') return;
        new Chart(canvas, {
            type: 'bar',
            data: {
                labels: series.labels || [],
                datasets: [{
                    label: 'Količina nije ugovorena za izvođenje',
                    data: series.qty || [],
                    backgroundColor: '#dc3545',
                    borderWidth: 0,
                }],
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    x: {
                        title: { display: true, text: 'Količina (predmer)' },
                        ticks: { callback: function (v) { return fmt(v); } },
                    },
                },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            afterLabel: function (ctx) {
                                const n = (series.count || [])[ctx.dataIndex] || 0;
                                return n + ' stavki';
                            },
                        },
                    },
                },
            },
        });
    });
})();
</script>
@endif
