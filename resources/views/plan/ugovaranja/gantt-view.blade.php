@extends('layouts.app')
@include('layouts.navigation')
@section('content')
<style>
    tr.gantt-plan-highlight > td {
        outline: 2px solid #0d6efd;
        outline-offset: -2px;
        background: #e7f1ff !important;
    }
</style>
<div style="margin-left: 0; margin-right: 0; width: 100%;" class="row gx-0">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <h2 style="color: #333;" class="mb-0">Praćenje ugovaranja — Gantt — {{ $project->name }}</h2>
            <div class="d-flex gap-2 flex-wrap">
                @php
                    $canSeeMoney = auth()->check() && auth()->user()->canSeeFinanceSensitiveValues();
                    $canEnterGk = auth()->check() && auth()->user()->canEnterGkKolicine();
                    $canOpenPartnerModal = $canSeeMoney || $canEnterGk;
                    $canUseApprovedOffer = $canOpenPartnerModal
                        && !\App\Support\TenderTeamAccess::isDocumentationRestrictedUser(auth()->user());
                    $ganttRekapStavke = collect($ugovor?->rekapitulacijaStavke ?? []);
                    $ganttRekapPdfId = $ugovor?->ugovor_dokument_google_file_id ?? null;
                    $ganttRekapValuta = $ugovor?->valutaKod() ?? 'RSD';
                    $ganttHasRekap = $ganttRekapStavke->isNotEmpty();
                @endphp
                @if($canSeeMoney && $ugovor)
                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#ganttRekapitulacijaModal">
                        <i class="bi bi-table"></i> Završna rekapitulacija
                    </button>
                @endif
                <a href="{{ route('uputstvo.pracenje-kolicina-gantt') }}" class="btn btn-outline-info" target="_blank" rel="noopener" title="Uputstvo za praćenje količina iz odobrene ponude">
                    <i class="bi bi-journal-text"></i> Uputstvo
                </a>
                <a href="{{ route('plan-ugovaranja-projekta', $project) }}" class="btn btn-secondary">
                    ← Nazad na plan
                </a>
            </div>
        </div>

        @php
            $canEditUgovor = auth()->check() && auth()->user()->hasAnyRole([
                'admin',
                'superadmin',
                'Pravnik',
                'Rukovodilac pravne službe',
                'Rukovodilac pravne sluzbe',
            ]);
            $hasPlanTimeline = $planItems->isNotEmpty() && $minDate && $maxDate;
            $hasDateRange = $minDate && $maxDate;
            $totalDays = $hasDateRange ? ($minDate->diffInDays($maxDate) + 1) : 1;
            $colors = ['#007bff', '#28a745', '#ffc107', '#dc3545', '#6f42c1', '#20c997', '#fd7e14', '#e83e8c'];
        @endphp
        <script>
            window.__ganttGroupItemsMap = @json($groupItemsMap ?? []);
            window.__ganttMonthlyWeekDetails = @json($hasPlanTimeline ? ($ganttMonthlyWeekDetails ?? []) : []);
            window.__ganttDinamikaManageBase = @json(route('dinamika.manage', ['project' => $project->id]));
            window.__ganttCanSeeMoney = @json($canSeeMoney);
            window.__ganttCanEnterGk = @json($canEnterGk);
            window.__ganttIsplDetailRows = @json($canSeeMoney ? ($ganttIsplDetailRows ?? []) : []);
            window.__ganttIsplKontoGroups = @json($canSeeMoney ? \App\Services\Finance\GanttCashflowPsitService::isplKontoGroupDefinitions() : []);
            window.__ganttFinanceChart = @json($canSeeMoney ? ($ganttFinanceChart ?? []) : []);
            @php
                $ganttSitJs = $ganttSituacijeByUgovorId ?? [];
                if (! $canSeeMoney) {
                    $ganttSitJs = collect($ganttSitJs)->map(function ($pack) {
                        $stavke = collect($pack['stavke'] ?? [])->map(function ($s) {
                            return [
                                'id' => $s['id'] ?? null,
                                'tip' => $s['tip'] ?? '',
                                'naziv' => $s['naziv'] ?? '',
                                'bar' => $s['bar'] ?? '',
                                'datum' => $s['datum'] ?? null,
                                'placeno' => (bool) ($s['placeno'] ?? false),
                            ];
                        })->values()->all();

                        return [
                            'ugovor_id' => $pack['ugovor_id'] ?? null,
                            'broj' => count($stavke),
                            'broj_placenih' => (int) collect($stavke)->where('placeno', true)->count(),
                            'stavke' => $stavke,
                        ];
                    })->all();
                }
            @endphp
            window.__ganttSituacijeByUgovorId = @json(($canSeeMoney || $canEnterGk) ? $ganttSitJs : []);
            window.__ganttGkKolicinaByUgovorId = @json($canOpenPartnerModal ? ($ganttGkKolicinaByUgovorId ?? []) : []);
            window.__ganttGkImportOdobrenaUrl = @json($canUseApprovedOffer ? route('plan-ugovaranja.gantt-gk-kolicina.import-odobrena', $project, false) : '');
            window.__ganttGkPdfBoqExtractUrl = @json(route('plan-ugovaranja.gantt-gk-kolicina.pdf-boq.extract', $project, false));
            window.__ganttGkPdfBoqConfirmUrl = @json(route('plan-ugovaranja.gantt-gk-kolicina.pdf-boq.confirm', $project, false));
            window.__ganttOdobrenaPonudaByUgovorId = @json($canUseApprovedOffer ? ($ganttOdobrenaPonudaByUgovorId ?? []) : []);
            window.__ganttOdobrenaPonudaPageUrl = @json($canUseApprovedOffer ? route('plan.odobrena-ponuda.index', $project, false) : '');
            window.__ganttHideOfferSource = @json(!$canUseApprovedOffer);
            window.__ganttGkDestroyBase = @json(route('plan-ugovaranja.gantt-gk-kolicina.store', $project, false));
            window.__ganttGkMeseci = @json($canOpenPartnerModal ? ($ganttGkMeseci ?? []) : []);
        </script>

        @if(! $hasPlanTimeline)
            <div class="alert alert-warning">
                Nema podataka za Gantt vremensku liniju — plan ugovaranja nema definisane datume početka i kraja izvođenja radova
                (npr. nije popunjen plan podugovaranja po fazama).
                @if($canSeeMoney)
                    <div class="small mt-1 mb-0">Finansijski pregled projekta (PSIT / ugovori) i dalje je dostupan ispod.</div>
                @endif
                @if(!empty($ganttDateRangeIsFallback))
                    <div class="small mt-1 mb-0 text-muted">Mesečni cash flow koristi tekuću kalendarsku godinu jer nema ugovorenih/planiranih datuma.</div>
                @endif
            </div>
        @endif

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
                            <strong>Ukupno trajanje:</strong> {{ $hasDateRange ? $totalDays : '—' }} {{ $hasDateRange ? 'dana' : '' }}
                        </div>
                        <div class="col-md-3">
                            <strong>Broj aktivnosti:</strong> {{ $planItems->count() }}
                        </div>
                    </div>
                    @if($canSeeMoney && $ugovor && $ugovor->pocetak && $ugovor->kraj)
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
                    @elseif($canSeeMoney)
                        <div class="alert alert-warning mt-3 mb-0">
                            <small>⚠️ Projekat nema definisan ugovor sa investitorom ili ugovoreni datumi nisu postavljeni</small>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Gantt chart -->
            @if($hasPlanTimeline)
            <div class="card">
                <div class="card-header bg-primary text-white d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <h5 class="mb-0">Gantt dijagram - Vremenska linija radova</h5>
                    @if($canSeeMoney)
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <label for="ganttEurRateInput" class="small mb-0 text-white-50 text-nowrap">Kurs EUR (RSD)</label>
                        <input type="number" id="ganttEurRateInput" class="form-control form-control-sm js-gantt-eur-rate-input"
                               style="width: 7rem;" step="0.01" min="0.01" value="117.5"
                               title="1 EUR = X RSD. Prazno / 0 → 117,5. Konvertuje RSD iznose u EUR na Gantt-u i cashflow-u.">
                        <span class="badge text-bg-light text-dark js-gantt-eur-rate-badge" id="ganttEurRateBadge">prikaz EUR @ 117,5</span>
                    </div>
                    @endif
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive" style="overflow-x: auto; max-width: 100%;">
                        <table class="table table-bordered mb-0">
                            <thead class="table-light sticky-top" style="top: 0; z-index: 10;">
                                <tr>
                                    <th style="width: 100px; position: sticky; left: 0; background: #f8f9fa; z-index: 11;">Aktivnost</th>
                                    <th style="width: 150px; position: sticky; background: #f8f9fa; z-index: 10;">Kooperant</th>
                                    <th style="width: 120px;">Status</th>
                                    <th style="width: 120px;">Vrednost PU</th>
                                    <th style="width: 110px;">Početak<br><small class="fw-normal text-muted">plan / real</small></th>
                                    <th style="width: 110px;">Kraj<br><small class="fw-normal text-muted">plan / real</small></th>
                                    <th style="width: 80px;">Trajanje</th>
                                    <th style="width: 90px;">Napredak</th>
                                    <th style="min-width: 800px;">Timeline</th>
                                </tr>
                            </thead>
                            <tbody>
                                @if($canSeeMoney && $ugovor && $ugovor->pocetak && $ugovor->kraj)
                                    @php
                                        $ugovorPocetak = \Carbon\Carbon::parse($ugovor->pocetak);
                                        $ugovorKraj = \Carbon\Carbon::parse($ugovor->kraj);
                                        $ugovorTrajanje = $ugovorKraj->diffInDays($ugovorPocetak);
                                        $ugovorLeftPercent = ($minDate->diffInDays($ugovorPocetak, false) / $totalDays) * 100;
                                        $ugovorWidthPercent = ($ugovorTrajanje / $totalDays) * 100;
                                        $leftColspan = 8;
                                        $spacerColspan = 9;
                                    @endphp
                                    <tr style="background-color: #e3f2fd;">
                                        <td colspan="{{ $leftColspan }}" style="position: sticky; left: 0; background: #e3f2fd; z-index: 5; color: #333;">
                                            <strong style="color: #333;">📋 UGOVORENA BAZNA LINIJA</strong><br>
                                            <small style="color: #555;">Planirani datumi iz ugovora sa investitorom
                                                @if($ugovor->vrednost_ugovora)
                                                | <strong>Ukupna vrednost:
                                                    <span class="js-gantt-amt"
                                                          data-amount="{{ (float) $ugovor->vrednost_ugovora }}"
                                                          data-currency="{{ strtoupper(trim((string) ($ugovor->valuta ?? 'RSD'))) }}">
                                                        <span class="js-gantt-amt-val">{{ number_format($ugovor->vrednost_ugovora, 2, ',', '.') }}</span>
                                                        <span class="js-gantt-amt-cur">{{ $ugovor->valuta ?? 'RSD' }}</span>
                                                    </span>
                                                </strong>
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
                                        <td colspan="{{ $spacerColspan }}" style="padding: 0;"></td>
                                    </tr>
                                @endif
                                
                                @php
                                    $ganttPuValue = static function ($it): array {
                                        $ug = $it->poslednjiUgovorPodizvodjac ?? null;
                                        $valuta = strtoupper(trim((string) ($ug->valuta ?? ($it->valuta ?? '')))) ?: 'RSD';
                                        $amount = 0.0;
                                        if ($ug && (float) ($ug->vrednost ?? 0) > 0) {
                                            $amount = (float) $ug->vrednost;
                                        } elseif ($it->vrednost_radova !== null && $it->vrednost_radova !== '' && (float) $it->vrednost_radova > 0) {
                                            $amount = (float) $it->vrednost_radova;
                                            $valuta = strtoupper(trim((string) ($it->valuta ?? $valuta))) ?: 'RSD';
                                        }
                                        return ['amount' => $amount, 'valuta' => $valuta];
                                    };

                                    $ganttGroupedBlocks = [];
                                    $colorIndex = 0;
                                    foreach ($planItems->groupBy(function ($it) {
                                        return $it->grupa_radova_id ? ('g'.$it->grupa_radova_id) : ('solo-'.$it->id);
                                    }) as $groupKey => $itemsInGroup) {
                                        $itemsInGroup = $itemsInGroup->values();
                                        $uniqueKoop = $itemsInGroup
                                            ->map(function ($it) {
                                                $n = trim((string) ($it->kooperant ?? ''));
                                                if ($n === '') {
                                                    $n = trim((string) ($it->poslednjiUgovorPodizvodjac?->partner?->naziv ?? ''));
                                                }
                                                return $n;
                                            })
                                            ->filter()
                                            ->unique()
                                            ->values();

                                        // Harmonika samo kad ima više stavki u istoj grupi radova
                                        if ($itemsInGroup->count() > 1 && $itemsInGroup->first()->grupa_radova_id) {
                                            $sumByValuta = [];
                                            $minPoc = null;
                                            $maxKraj = null;
                                            foreach ($itemsInGroup as $it) {
                                                $pv = $ganttPuValue($it);
                                                if ($pv['amount'] > 0) {
                                                    $sumByValuta[$pv['valuta']] = ($sumByValuta[$pv['valuta']] ?? 0) + $pv['amount'];
                                                }
                                                try {
                                                    $p = \Carbon\Carbon::parse($it->pocetak_ir)->startOfDay();
                                                    $k = \Carbon\Carbon::parse($it->kraj_ir)->startOfDay();
                                                    if (!$minPoc || $p->lt($minPoc)) $minPoc = $p->copy();
                                                    if (!$maxKraj || $k->gt($maxKraj)) $maxKraj = $k->copy();
                                                } catch (\Throwable $e) {}
                                            }
                                            $ganttGroupedBlocks[] = [
                                                'type' => 'group',
                                                'key' => $groupKey,
                                                'grupa_id' => $itemsInGroup->first()->grupa_radova_id,
                                                'naziv' => $itemsInGroup->first()->grupaRadova->naziv ?? 'N/A',
                                                'count' => $itemsInGroup->count(),
                                                'kooperanti_count' => $uniqueKoop->count(),
                                                'kooperanti_names' => $uniqueKoop->all(),
                                                'sum_by_valuta' => $sumByValuta,
                                                'min_pocetak' => $minPoc,
                                                'max_kraj' => $maxKraj,
                                                'expanded' => true,
                                                'items' => $itemsInGroup,
                                            ];
                                        } else {
                                            foreach ($itemsInGroup as $it) {
                                                $ganttGroupedBlocks[] = [
                                                    'type' => 'single',
                                                    'item' => $it,
                                                    'index' => $colorIndex++,
                                                ];
                                            }
                                        }
                                    }
                                @endphp
                                @foreach($ganttGroupedBlocks as $block)
                                    @if(($block['type'] ?? '') === 'group')
                                        @include('plan.ugovaranja.partials.gantt-grupa-parent-row', [
                                            'group' => $block,
                                            'minDate' => $minDate,
                                            'totalDays' => $totalDays,
                                            'canSeeMoney' => $canSeeMoney,
                                            'canEnterGk' => $canEnterGk,
                                            'canOpenPartnerModal' => $canOpenPartnerModal,
                                        ])
                                        @foreach($block['items'] as $childIndex => $item)
                                            @include('plan.ugovaranja.partials.gantt-item-row', [
                                                'item' => $item,
                                                'index' => $colorIndex++,
                                                'minDate' => $minDate,
                                                'totalDays' => $totalDays,
                                                'colors' => $colors,
                                                'project' => $project,
                                                'canSeeMoney' => $canSeeMoney,
                                                'canEnterGk' => $canEnterGk,
                                                'canOpenPartnerModal' => $canOpenPartnerModal,
                                                'accordionChild' => true,
                                                'accordionGroupId' => $block['key'],
                                            ])
                                        @endforeach
                                    @else
                                        @include('plan.ugovaranja.partials.gantt-item-row', [
                                            'item' => $block['item'],
                                            'index' => $block['index'],
                                            'minDate' => $minDate,
                                            'totalDays' => $totalDays,
                                            'colors' => $colors,
                                            'project' => $project,
                                            'canSeeMoney' => $canSeeMoney,
                                            'canEnterGk' => $canEnterGk,
                                            'canOpenPartnerModal' => $canOpenPartnerModal,
                                            'accordionChild' => false,
                                            'accordionGroupId' => null,
                                        ])
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Odstupanje Modal -->
                    <div class="modal fade" id="odstupanjeModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">Odstupanje (Dinamika)</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="mb-2">
                                        <div class="text-muted small">Grupa radova (Gantt red)</div>
                                        <div class="fw-semibold" id="odst_plan_naziv">—</div>
                                    </div>
                                    <div class="mb-2">
                                        <div class="text-muted small">Label je postavljen na PU stavci</div>
                                        <div class="fw-semibold" id="odst_src_plan">—</div>
                                    </div>
                                    <div class="row g-2 mb-3">
                                        <div class="col-md-4">
                                            <div class="text-muted small">Odstupanje početka</div>
                                            <div class="fw-semibold" id="odst_poc">—</div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="text-muted small">Odstupanje kraja</div>
                                            <div class="fw-semibold" id="odst_kraj">—</div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="text-muted small">Verzija dinamike</div>
                                            <div class="fw-semibold" id="odst_ver">—</div>
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <div class="text-muted small">Label</div>
                                        <div class="fw-semibold" id="odst_label">—</div>
                                    </div>
                                    <div class="mb-0">
                                        <div class="text-muted small">Napomena (iz verzije gde je pomeren datum / STOP)</div>
                                        <div class="border rounded p-2 bg-light" style="white-space: pre-wrap;" id="odst_napomena">—</div>
                                    </div>
                                    <div class="mt-3" id="odst_opis_wrap" style="display:none;">
                                        <div class="text-muted small">Izmene — odstupanje na početku</div>
                                        <div class="border rounded p-2 bg-light" id="odst_opis"></div>
                                    </div>
                                    <div class="mt-3" id="odst_visak_wrap" style="display:none;">
                                        <div class="text-muted small">Napomene za izmene — višak količine (&gt;20% odobrene)</div>
                                        <div class="border rounded p-2 bg-light text-danger" style="white-space: pre-wrap;" id="odst_visak"></div>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    @if($canSeeMoney)
                    <!-- Završna rekapitulacija iz ugovora investitora (samo finansije) -->
                    <div class="modal fade" id="ganttRekapitulacijaModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">Završna rekapitulacija — ugovor investitora</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    @if($ugovor)
                                        <div class="small text-muted mb-2">
                                            {{ $ugovor->poslovniPartner?->naziv ?? 'Investitor' }}
                                            · ugovoreno {{ number_format((float) ($ugovor->vrednost_ugovora ?? 0), 2, ',', '.') }} {{ $ganttRekapValuta }}
                                            @if($ganttRekapPdfId)
                                                · <a href="https://drive.google.com/file/d/{{ $ganttRekapPdfId }}/view" target="_blank" rel="noopener">PDF ugovora</a>
                                            @endif
                                        </div>
                                    @endif
                                    @if($ganttHasRekap)
                                        @php $rekapModalSum = (float) $ganttRekapStavke->sum(fn ($r) => (float) ($r->iznos ?? 0)); @endphp
                                        <div class="table-responsive">
                                            <table class="table table-sm table-bordered align-middle mb-0">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th style="width:3rem;">#</th>
                                                        <th>Naziv</th>
                                                        <th class="text-end">Iznos ({{ $ganttRekapValuta }})</th>
                                                        <th class="text-end" style="width:6rem;">%</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($ganttRekapStavke as $idx => $stavka)
                                                        <tr>
                                                            <td class="text-muted">{{ $idx + 1 }}</td>
                                                            <td>{{ $stavka->naziv }}</td>
                                                            <td class="text-end font-monospace">
                                                                @if($stavka->iznos !== null)
                                                                    {{ number_format((float) $stavka->iznos, 2, ',', '.') }}
                                                                @else
                                                                    —
                                                                @endif
                                                            </td>
                                                            <td class="text-end">
                                                                @if($stavka->procenat !== null)
                                                                    {{ number_format((float) $stavka->procenat, 2, ',', '.') }}%
                                                                @else
                                                                    —
                                                                @endif
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                                @if($rekapModalSum > 0)
                                                    <tfoot>
                                                        <tr class="table-light">
                                                            <td colspan="2" class="text-end fw-semibold">Ukupno</td>
                                                            <td class="text-end fw-semibold font-monospace">{{ number_format($rekapModalSum, 2, ',', '.') }}</td>
                                                            <td></td>
                                                        </tr>
                                                    </tfoot>
                                                @endif
                                            </table>
                                        </div>
                                    @else
                                        <div class="alert alert-warning mb-0">
                                            Nema unete završne rekapitulacije na ugovoru investitora.
                                            Unesite je iz PDF ugovora na formi ugovora (sekcija „Završna rekapitulacija”).
                                        </div>
                                    @endif
                                </div>
                                <div class="modal-footer">
                                    @if($canEditUgovor && $ugovor)
                                        <a href="{{ route('ugovor-investitor.edit', ['projectID' => $project->id, 'ugovorId' => $ugovor->id]) }}" class="btn btn-outline-primary">Otvori ugovor</a>
                                    @endif
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    @endif

                    <!-- Ulazne situacije + GK količine za ugovor -->
                    @if($canOpenPartnerModal)
                    <div class="modal fade" id="ganttUgovorSituacijeModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title" id="ganttSitModalTitle">Situacije / građevinska knjiga</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    @if($canSeeMoney)
                                    <div id="ganttSitFinanceSections">
                                    <h6 class="mb-2">Isplaćeno iz PSIT (ovaj projekat)</h6>
                                    <p class="small text-muted mb-2" id="ganttPsitEmptyHint">Nema PSIT knjiženja odliva za ovog kooperanta na analitici projekta.</p>
                                    <div class="table-responsive mb-4">
                                        <table class="table table-sm table-hover align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Datum</th>
                                                    <th>Nalog</th>
                                                    <th>Konto</th>
                                                    <th>Opis</th>
                                                    <th class="text-end">Iznos</th>
                                                    <th class="text-end">RSD</th>
                                                </tr>
                                            </thead>
                                            <tbody id="ganttPsitModalBody">
                                                <tr><td colspan="6" class="text-muted">—</td></tr>
                                            </tbody>
                                            <tfoot>
                                                <tr class="fw-semibold">
                                                    <td colspan="5" class="text-end">Ukupno (RSD)</td>
                                                    <td class="text-end" id="ganttPsitModalTotal">—</td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>

                                    <hr>
                                    @endif
                                    <h6 class="mb-2">Situacije kooperanta</h6>
                                    <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
                                        <div class="btn-group btn-group-sm" role="group" aria-label="Filter situacija">
                                            <button type="button" class="btn btn-outline-secondary active js-gantt-sit-filter" data-filter="all">Sve</button>
                                            <button type="button" class="btn btn-outline-secondary js-gantt-sit-filter" data-filter="paid">Samo plaćene</button>
                                        </div>
                                        @if($canSeeMoney)
                                        <a href="#" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary" id="ganttSitListaLink">Otvori listu ulaznih</a>
                                        @endif
                                    </div>
                                    <div class="table-responsive mb-4">
                                        <table class="table table-sm table-hover align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Broj</th>
                                                    <th>Tip</th>
                                                    @if($canSeeMoney)
                                                    <th>Naziv</th>
                                                    <th>Datum</th>
                                                    <th>Datum plaćanja</th>
                                                    <th class="text-end">Iznos</th>
                                                    @else
                                                    <th>Datum</th>
                                                    @endif
                                                    <th>Isplaćena</th>
                                                </tr>
                                            </thead>
                                            <tbody id="ganttSitModalBody">
                                                <tr><td colspan="{{ $canSeeMoney ? 7 : 4 }}" class="text-muted">—</td></tr>
                                            </tbody>
                                        </table>
                                    </div>

                                    @if($canSeeMoney)
                                    <hr>
                                    </div>
                                    @endif
                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                        <h6 class="mb-0">{{ $canUseApprovedOffer ? 'Predmer iz odobrene ponude' : 'Praćenje količina predmera' }}</h6>
                                        @if($canEnterGk && $canUseApprovedOffer)
                                        <div class="d-flex flex-wrap gap-1">
                                            <button type="button" class="btn btn-sm btn-outline-success" id="ganttGkImportOdobrenaBtn" title="Excel ili PDF odobrene ponude (PDF → Document AI draft)">
                                                Uvezi iz odobrene ponude
                                            </button>
                                            <a href="{{ route('plan.odobrena-ponuda.index', $project) }}" class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" title="Upload / zamena fajla">
                                                Dodaj / zameni ponudu
                                            </a>
                                            <button type="button" class="btn btn-sm btn-outline-primary" id="ganttGkPdfBoqBtn" title="Document AI → tabela pozicija iz PDF-a">
                                                Napravi tabelu pozicija
                                            </button>
                                        </div>
                                        @endif
                                    </div>
                                    <p class="small text-muted mb-2" id="ganttGkEmptyHint">
                                        {{ $canUseApprovedOffer
                                            ? 'Još nema predmera — uvezi iz odobrene ponude (Excel ili PDF). Za PDF se otvara draft tabela za pregled.'
                                            : 'Još nema stavki predmera dostupnih za praćenje.' }}
                                        Klik na red otvara unos realizovanih količina po mesecu (nije vezano za situacije / PSIT).
                                    </p>
                                    <div class="small mb-2" id="ganttGkPonudaBox"></div>
                                    <div class="small mb-2" id="ganttGkImportStatus"></div>
                                    <div id="ganttGkPdfBoqDraftPanel" class="border rounded p-2 mb-2 bg-light" style="display:none;">
                                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                            <strong class="small">Draft tabela iz PDF-a <span id="ganttGkPdfBoqMeta" class="text-muted fw-normal"></span></strong>
                                            <div class="d-flex gap-1">
                                                <button type="button" class="btn btn-sm btn-success" id="ganttGkPdfBoqConfirmBtn">Potvrdi tabelu</button>
                                                <button type="button" class="btn btn-sm btn-outline-secondary" id="ganttGkPdfBoqCancelBtn">Sakrij</button>
                                            </div>
                                        </div>
                                        <div class="table-responsive" style="max-height: 280px; overflow:auto;">
                                            <table class="table table-sm table-bordered mb-0" id="ganttGkPdfBoqTable" style="font-size:0.8rem;">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th style="width:5rem;">Šifra</th>
                                                        <th>Opis</th>
                                                        <th style="width:4rem;">JM</th>
                                                        <th style="width:6rem;" class="text-end">Kol.</th>
                                                        <th style="width:2rem;"></th>
                                                    </tr>
                                                </thead>
                                                <tbody id="ganttGkPdfBoqBody"></tbody>
                                            </table>
                                        </div>
                                    </div>
                                    <form id="ganttGkCsrfForm" class="d-none" aria-hidden="true">@csrf</form>
                                    <input type="hidden" id="ganttGkUgovorId" value="">
                                    <input type="hidden" id="ganttGkPlanId" value="">
                                    <div class="table-responsive mb-2">
                                        <table class="table table-sm table-bordered table-hover align-middle mb-0" id="ganttGkMatrixTable" style="font-size: 0.85rem;">
                                            <thead class="table-light" id="ganttGkModalHead">
                                                <tr>
                                                    <th>Šifra</th>
                                                    <th>Opis</th>
                                                    <th>Jed.</th>
                                                    <th class="text-end">Ugovoreno</th>
                                                    <th class="text-end">Realizovano</th>
                                                    <th class="text-end">Preostalo</th>
                                                    <th></th>
                                                </tr>
                                            </thead>
                                            <tbody id="ganttGkModalBody">
                                                <tr><td colspan="7" class="text-muted">—</td></tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <p class="small text-muted mb-0" id="ganttGkRowHint" style="display:none;">Klikni red pozicije da uneseš realizovane količine po mesecu. Situacije i PSIT su odvojeni, iznad.</p>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="modal fade" id="ganttGkRealizacijaModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title" id="ganttGkRealTitle">Unos realizovanih količina</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="mb-3" id="ganttGkRealMeta"></div>
                                    <p class="small text-muted mb-2">Količine predmera po mesecu. Nije vezano za situacije ni PSIT isplate.</p>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Mesec</th>
                                                    <th class="text-end" style="width: 9rem;">Realizovana količina</th>
                                                </tr>
                                            </thead>
                                            <tbody id="ganttGkRealBody">
                                                <tr><td colspan="2" class="text-muted">—</td></tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <div class="d-flex justify-content-end mt-2" id="ganttGkRealZatvoriWrap"></div>
                                    @if($canEnterGk)
                                    <div class="d-flex flex-wrap align-items-end gap-2 mt-3">
                                        <div>
                                            <label class="form-label small mb-0" for="ganttGkAddMesec">Dodaj mesec</label>
                                            <input type="month" class="form-control form-control-sm" id="ganttGkAddMesec" value="{{ now()->format('Y-m') }}">
                                        </div>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" id="ganttGkAddMesecBtn">Dodaj</button>
                                    </div>
                                    @endif
                                    <p class="small text-muted mt-2 mb-0" id="ganttGkRealHint">Čuva se čim izađeš iz polja ili pritisneš Enter.</p>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    @endif

                    <!-- Cash flow info modal -->
                    <div class="modal fade" id="cashflowInfoModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-md modal-dialog-centered modal-dialog-scrollable">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title" id="cf_modal_title">Detalji</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="border rounded p-2 bg-light" style="white-space: pre-wrap;" id="cf_modal_body">—</div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Ispl: detaljne FIN stavke -->
                    <div class="modal fade" id="isplDetailsModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title" id="isplDetailsTitle">Odliv — FIN stavke ({{ \App\Services\Finance\GanttCashflowPsitService::isplKontaLabel() }})</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="small text-muted mb-2" id="isplDetailsSubtitle">
                                        Konta <code>5300</code> (podizvođači), <code>5310</code> (prevoz), <code>5334</code> (zakupnina opreme), <code>5110</code>/<code>5111</code> (materijal), analitika projekta, iznos u RSD.
                                    </div>
                                    <div class="alert alert-light border small py-2 mb-2" id="isplDetailsFilters">
                                        <strong>Prikaz u ovom modalu:</strong> FIN stavke na kontima {{ \App\Services\Finance\GanttCashflowPsitService::isplKontaLabel() }} za analitiku projekta
                                        <code>{{ $project->name }}</code>, period
                                        {{ $minDate ? $minDate->format('d.m.Y') : '—' }} – {{ $maxDate ? $maxDate->format('d.m.Y') : '—' }}.
                                    </div>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-striped align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Datum</th>
                                                    <th>Partner</th>
                                                    <th>Konto</th>
                                                    <th>Nalog</th>
                                                    <th class="text-end">Duguje</th>
                                                    <th class="text-end">D duguje</th>
                                                    <th>Valuta</th>
                                                    <th class="text-end">Kurs</th>
                                                    <th class="text-end">Iznos RSD</th>
                                                    <th>Analitika</th>
                                                    <th>Opis</th>
                                                </tr>
                                            </thead>
                                            <tbody id="isplDetailsTbody">
                                                <tr><td colspan="11" class="text-muted">—</td></tr>
                                            </tbody>
                                            <tfoot class="table-light">
                                                <tr>
                                                    <th colspan="8" class="text-end">Ukupno (RSD):</th>
                                                    <th class="text-end font-monospace" id="isplDetailsTotal">—</th>
                                                    <th colspan="2"></th>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    @php
                                        $canOpenKontoStavke = auth()->check() && auth()->user()->canSearchFinanceByAccount();
                                        $ganttIsplKontoStavkeUrl = route('finances.kontoStavke', array_filter([
                                            'konta' => \App\Services\Finance\GanttCashflowPsitService::isplKontaCsv(),
                                            'vrsta_analitike' => 'projekat',
                                            'subanalitika' => $project->name,
                                            'datum_od' => $minDate ? $minDate->copy()->startOfMonth()->toDateString() : null,
                                            'datum_do' => $maxDate ? $maxDate->copy()->endOfMonth()->toDateString() : null,
                                            'view' => 'detaljno',
                                        ]));
                                    @endphp
                                    @if($canOpenKontoStavke)
                                        <div class="me-auto small text-muted text-start" id="isplDetailsKontoHint">
                                            Link <strong>Finansije → stavke naloga</strong> otvara isti skup sa filterima:
                                            konto <code>{{ \App\Services\Finance\GanttCashflowPsitService::isplKontaLabel() }}</code>,
                                            vrsta analitike <code>projekat</code>,
                                            subanalitika <code>{{ $project->name }}</code>,
                                            period <span id="isplDetailsKontoPeriod">{{ $minDate ? $minDate->format('d.m.Y') : '—' }} – {{ $maxDate ? $maxDate->format('d.m.Y') : '—' }}</span>.
                                        </div>
                                        <a href="{{ $ganttIsplKontoStavkeUrl }}" class="btn btn-outline-primary btn-sm" target="_blank" rel="noopener" id="isplDetailsKontoLink"
                                           title="Finansije – stavke naloga: konta {{ \App\Services\Finance\GanttCashflowPsitService::isplKontaLabel() }}, analitika projekat, subanalitika {{ $project->name }}">
                                            Otvori u Finansijama (konto stavke) ↗
                                        </a>
                                    @endif
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Grupa: Stavke Modal -->
                    <div class="modal fade" id="grupaStavkeModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">Stavke u grupi</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="mb-2">
                                        <div class="text-muted small">Grupa radova</div>
                                        <div class="fw-semibold" id="grupa_naziv">—</div>
                                    </div>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-striped align-middle mb-0">
                                            <thead>
                                                <tr>
                                                    <th style="width: 90px;">PU ID</th>
                                                    <th>Naziv</th>
                                                    <th style="width: 220px;">Kooperant</th>
                                                    <th style="width: 110px;">Status</th>
                                                </tr>
                                            </thead>
                                            <tbody id="grupa_stavke_tbody">
                                                <tr><td colspan="4" class="text-muted">—</td></tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Mesec: detalji (stavke + nedeljne sume) — privremeno isključeno
                    <div class="modal fade" id="monthDetailsModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title" id="monthDetailsTitle">Detalji meseca</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div id="monthDetailsWeeks" class="mb-3"></div>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Stavka</th>
                                                    <th style="width: 260px;">Kooperant</th>
                                                    <th style="width: 190px;">Plan (od–do)</th>
                                                    <th style="width: 90px;">Valuta</th>
                                                    <th class="text-end" style="width: 160px;">Vrednost</th>
                                                    <th class="text-end" style="width: 160px;">U mesecu</th>
                                                </tr>
                                            </thead>
                                            <tbody id="monthDetailsItems">
                                                <tr><td colspan="6" class="text-muted">—</td></tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    --}}
                </div>
            </div>
            @endif

            <!-- Finansije (samo uloge sa finansijskim pristupom — AG ovo ne vidi) -->
            @if($canSeeMoney)
            <div class="card {{ $hasPlanTimeline ? 'mt-3' : '' }}">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0">Finansijski pregled</h5>
                </div>
                <div class="card-body p-0">
                    <!-- Ukupno pre prikaza po mesecima -->
                    <div class="px-3 py-2 border-top bg-white">
                        <div class="row g-2 align-items-center small">
                            <div class="col-12 col-lg-6">
                                <div class="d-flex flex-wrap align-items-center gap-2 p-2 rounded border border-secondary border-opacity-25 bg-light">
                                    <span class="fw-bold text-dark">Ukupno PU</span>
                                    <span class="text-muted">(ugovori podizvođača, zbir ugovorenih vrednosti)</span>
                                    @if($canSeeMoney)
                                        <span class="ms-auto fw-bold text-end">
                                            @if(!empty($ganttTotalPuByCurrency) && $ganttTotalPuByCurrency->isNotEmpty())
                                                @foreach($ganttTotalPuByCurrency as $currencyTotal)
                                                    <span class="d-block text-nowrap">
                                                        {{ number_format((float) ($currencyTotal['total'] ?? 0), 2, ',', '.') }}
                                                        {{ $currencyTotal['valuta'] ?? 'RSD' }}
                                                    </span>
                                                @endforeach
                                            @else
                                                <span class="text-muted fw-normal">nije uneto — {{ $ganttSummaryValuta ?? 'RSD' }}</span>
                                            @endif
                                        </span>
                                    @else
                                        <span class="ms-auto text-muted">— {{ $ganttSummaryValuta ?? 'RSD' }}</span>
                                    @endif
                                </div>
                            </div>
                            <div class="col-12 col-lg-6">
                                <div class="d-flex flex-wrap align-items-center gap-2 p-2 rounded border border-primary border-opacity-25" style="background: #e7f1ff;">
                                    <span class="fw-bold text-primary">Uračunato ka investitoru</span>
                                    <span class="text-muted">(lista ponuda označena kao <code>uračunato_u_izlaznu_ponudu</code>)</span>
                                    @if($canSeeMoney)
                                        <span class="ms-auto fw-bold text-nowrap text-primary">
                                            @if(($ganttTotalUracunatoInvestitor ?? 0) > 0)
                                                {{ number_format($ganttTotalUracunatoInvestitor, 2, ',', '.') }} {{ $ganttSummaryValuta ?? 'RSD' }}
                                            @else
                                                <span class="text-muted fw-normal">— {{ $ganttSummaryValuta ?? 'RSD' }}</span>
                                            @endif
                                        </span>
                                    @else
                                        <span class="ms-auto text-muted">— {{ $ganttSummaryValuta ?? 'RSD' }}</span>
                                    @endif
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="d-flex flex-wrap align-items-center gap-2 p-2 rounded border border-danger border-opacity-25" style="background: #fff5f5;">
                                    <span class="fw-bold text-danger">Neugovorene stavke dinamike</span>
                                    <span class="text-muted">(poslednja verzija; ugovorene su samo one povezane na plan stavku sa statusom <strong>ugovoreno</strong> i vrednošću)</span>
                                    <span class="ms-auto fw-bold text-danger">
                                        {{ number_format($ganttDinamikaNeugovorenePct ?? 0, 1) }}%
                                    </span>
                                    <span class="text-muted">
                                        ({{ (int) ($ganttDinamikaNeugovoreneStavke ?? 0) }} / {{ (int) ($ganttDinamikaUkupnoStavki ?? 0) }})
                                    </span>
                                </div>
                            </div>
                            <div class="col-12 mt-2">
                                <div class="p-2 rounded border border-dark border-opacity-10" style="background: #fafafa;">
                                    <div class="fw-bold mb-2">Finansijske sekcije — isplate (FIN)</div>
                                    <div class="row g-2">
                                        @php
                                            $ganttIsplGroups = \App\Services\Finance\GanttCashflowPsitService::isplKontoGroupDefinitions();
                                        @endphp
                                        @foreach($ganttIsplGroups as $groupKey => $groupDef)
                                            @php
                                                $groupTotal = (float) ($ganttIsplacenoTotalsByGroup[$groupKey] ?? 0);
                                            @endphp
                                            <div class="col-12 col-xl-4">
                                                <div class="p-2 rounded border border-dark border-opacity-10 bg-white js-ispl-open h-100"
                                                     style="cursor: pointer;"
                                                     data-konto-grupa="{{ $groupKey }}"
                                                     title="Klikni za FIN stavke — konto {{ $groupKey }}">
                                                    <div class="fw-semibold">{{ $groupKey }} — {{ $groupDef['label'] }}</div>
                                                    <div class="small text-muted">
                                                        {{ $groupDef['description'] }}.
                                                        <span class="d-block text-primary">Klikni za detalje.</span>
                                                    </div>
                                                    @if($canSeeMoney)
                                                        <div class="mt-1">
                                                            <span class="fw-bold">
                                                                {{ $groupTotal > 0 ? number_format($groupTotal, 2, ',', '.') : '—' }}
                                                            </span>
                                                            <span class="text-muted">RSD</span>
                                                        </div>
                                                    @else
                                                        <div class="small text-muted">—</div>
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                    <div class="small text-muted mt-2">
                                        Ukupno isplaćeno ({{ \App\Services\Finance\GanttCashflowPsitService::isplKontaLabel() }}):
                                        @if($canSeeMoney)
                                            <strong>{{ ($ganttIsplacenoTotal ?? 0) > 0 ? number_format((float)($ganttIsplacenoTotal ?? 0), 2, ',', '.') : '—' }} RSD</strong>
                                        @else
                                            —
                                        @endif
                                    </div>
                                    <div class="row g-2 mt-2">
                                        <div class="col-12 col-xl-4">
                                            <div class="p-2 rounded border border-success border-opacity-25 bg-white">
                                                @php
                                                    $invNapl = $ganttInvestitorNaplata ?? [];
                                                @endphp
                                                <div class="fw-semibold text-success">
                                                    2) Naplaćeno investitoru
                                                    @if($canSeeMoney)
                                                        @php
                                                            $naplLabelParts = [];
                                                            if (($ganttNaplacenoTotalEur ?? 0) > 0) {
                                                                $naplLabelParts[] = number_format((float) $ganttNaplacenoTotalEur, 2, ',', '.') . ' EUR';
                                                            }
                                                            if (($ganttNaplacenoTotalRsd ?? 0) > 0) {
                                                                $naplLabelParts[] = number_format((float) $ganttNaplacenoTotalRsd, 2, ',', '.') . ' RSD';
                                                            }
                                                        @endphp
                                                        @if(!empty($naplLabelParts))
                                                            <span class="text-dark">: {{ implode(' + ', $naplLabelParts) }}</span>
                                                        @else
                                                            <span class="text-muted fw-normal">: —</span>
                                                        @endif
                                                    @endif
                                                </div>
                                                @if($canSeeMoney && !empty($invNapl['has_ugovor']))
                                                    <div class="mt-2 small">
                                                        <div class="d-flex justify-content-between gap-2">
                                                            <span class="text-muted">Ugovor investitora</span>
                                                            <span class="fw-semibold text-nowrap">{{ number_format((float) ($invNapl['ugovor_base'] ?? 0), 2, ',', '.') }} {{ $invNapl['valuta'] ?? 'RSD' }}</span>
                                                        </div>
                                                        @if(($invNapl['aneksi_count'] ?? 0) > 0)
                                                            <div class="d-flex justify-content-between gap-2">
                                                                <span class="text-muted">+ Aneksi ({{ (int) $invNapl['aneksi_count'] }})</span>
                                                                <span class="fw-semibold text-nowrap">{{ number_format((float) ($invNapl['aneksi_sum'] ?? 0), 2, ',', '.') }} {{ $invNapl['valuta'] ?? 'RSD' }}</span>
                                                            </div>
                                                            @foreach(($invNapl['aneksi'] ?? []) as $anexRow)
                                                                <div class="d-flex justify-content-between gap-2 ps-2 text-muted">
                                                                    <span>Aneks #{{ $anexRow['id'] ?? '—' }}{{ !empty($anexRow['predmet']) ? ' — ' . \Illuminate\Support\Str::limit($anexRow['predmet'], 40) : '' }}</span>
                                                                    <span class="text-nowrap">{{ number_format((float) ($anexRow['vrednost'] ?? 0), 2, ',', '.') }}</span>
                                                                </div>
                                                            @endforeach
                                                        @endif
                                                        <div class="d-flex justify-content-between gap-2 border-top pt-1 mt-1">
                                                            <span class="fw-semibold">Ukupno ugovoreno</span>
                                                            <span class="fw-bold text-nowrap">{{ number_format((float) ($invNapl['ukupno_ugovoreno'] ?? 0), 2, ',', '.') }} {{ $invNapl['valuta'] ?? 'RSD' }}</span>
                                                        </div>
                                                        <div class="d-flex justify-content-between gap-2">
                                                            <span class="text-muted">Naplaćeno (PSIT)</span>
                                                            <span class="fw-semibold text-success text-nowrap">{{ number_format((float) ($invNapl['naplaceno_primarno'] ?? 0), 2, ',', '.') }} {{ $invNapl['valuta'] ?? 'RSD' }}</span>
                                                        </div>
                                                        @php
                                                            $naplRsdRaw = (float) ($invNapl['naplaceno_rsd'] ?? 0);
                                                            $naplEurRaw = (float) ($invNapl['naplaceno_eur'] ?? 0);
                                                            $psitParts = [];
                                                            if ($naplEurRaw > 0) {
                                                                $psitParts[] = number_format($naplEurRaw, 2, ',', '.') . ' EUR';
                                                            }
                                                            if ($naplRsdRaw > 0) {
                                                                $psitParts[] = number_format($naplRsdRaw, 2, ',', '.') . ' RSD';
                                                            }
                                                        @endphp
                                                        @if(count($psitParts) > 0)
                                                            <div class="text-muted ps-2">PSIT: {{ implode(' + ', $psitParts) }}@if(($invNapl['is_eur_contract'] ?? false) && $naplRsdRaw > 0) → EUR po kursu {{ number_format((float) ($invNapl['eur_rate'] ?? 118), 2, ',', '.') }}@elseif(!($invNapl['is_eur_contract'] ?? false) && $naplEurRaw > 0) → RSD po kursu {{ number_format((float) ($invNapl['eur_rate'] ?? 118), 2, ',', '.') }}@endif</div>
                                                        @endif
                                                        <div class="d-flex justify-content-between gap-2 mt-1 p-1 rounded bg-success bg-opacity-10">
                                                            <span class="fw-semibold text-success">Preostalo za naplatu</span>
                                                            <span class="fw-bold text-success text-nowrap">{{ number_format((float) ($invNapl['preostalo_za_naplatu'] ?? 0), 2, ',', '.') }} {{ $invNapl['valuta'] ?? 'RSD' }}</span>
                                                        </div>
                                                        <div class="text-muted">Naplaćeno {{ number_format((float) ($invNapl['naplaceno_pct'] ?? 0), 1, ',', '.') }}% ugovorene sume</div>
                                                    </div>
                                                @endif
                                                <div class="small text-muted mt-1">
                                                    Izvor naplate (KPI): ukupan priliv projekta iz PSIT-a. Cash flow Priliv / Napl badge: PSIT po mesecu. Ugovoreno = <code>vrednost_ugovora</code> + zbir aneksa.
                                                    @if($canSeeMoney && ($ganttNaplacenoTotalRsd ?? 0) <= 0 && ($ganttNaplacenoTotalEur ?? 0) <= 0)
                                                        <span class="text-danger d-block">Nema PSIT priliva za ovaj projekat (konta 2040 / 4300, analitika projekta).</span>
                                                        @if(!empty($ganttPsitNaplacenoContext['analitika_terms']))
                                                            <span class="d-block">Tražena analitika: {{ implode(', ', $ganttPsitNaplacenoContext['analitika_terms']) }}</span>
                                                        @endif
                                                    @endif
                                                </div>
                                                @if(!$canSeeMoney)
                                                    <div class="small text-muted">—</div>
                                                @endif
                                            </div>
                                        </div>
                                        <div class="col-12 col-xl-4">
                                            <div class="p-2 rounded border border-primary border-opacity-25 bg-white">
                                                <div class="fw-semibold text-primary">
                                                    Projektovana vrednost za naplatu
                                                    @if($canSeeMoney && ($ganttProjektovanaNaplataTotal ?? 0) > 0)
                                                        <span class="text-dark">: {{ number_format((float) $ganttProjektovanaNaplataTotal, 2, ',', '.') }} {{ $ganttProjektovanaNaplataValuta ?? 'RSD' }}</span>
                                                    @elseif($canSeeMoney)
                                                        <span class="text-muted fw-normal">: —</span>
                                                    @endif
                                                </div>
                                                <div class="small text-muted">
                                                    Izvor: ugovor investitora (<code>vrednost_ugovora</code> po danima). Nije isto što i Naplaćeno (PSIT).
                                                </div>
                                                @if(!$canSeeMoney)
                                                    <div class="small text-muted">—</div>
                                                @endif
                                            </div>
                                        </div>
                                        <div class="col-12 col-xl-4">
                                            <div class="p-2 rounded border border-dark border-opacity-10 bg-white">
                                                <div class="fw-semibold">3) Troskovi gradilista</div>
                                                <div class="small text-muted">Izvor: racuni sa Naloga iz sekcije Nabavke.</div>
                                                @if($canSeeMoney)
                                                    <div class="mt-1">
                                                        <span class="fw-bold">
                                                            {{ number_format((float)($ganttNaloziTotalRacuni ?? 0), 2, ',', '.') }}
                                                        </span>
                                                        <span class="text-muted">RSD</span>
                                                        <span class="text-muted">({{ (int)($ganttNaloziCount ?? 0) }} naloga)</span>
                                                    </div>
                                                    <div class="small">
                                                        <a href="{{ route('nabavke.nalozi') }}" class="text-decoration-none" target="_blank">Otvori nabavke/nalozi ↗</a>
                                                    </div>
                                                @else
                                                    <div class="small text-muted">—</div>
                                                @endif
                                            </div>
                                        </div>
                                        <div class="col-12 col-xl-4">
                                            <div class="p-2 rounded border border-dark border-opacity-10 bg-white">
                                                <div class="fw-semibold">4) Opsti troskovi</div>
                                                <div class="small text-muted">Izvor: posebna sekcija za opste troskove (rucni unos).</div>
                                                <div class="small text-muted">Status: u pripremi</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12 mt-2">
                                <div class="p-2 rounded border border-dark border-opacity-10 bg-white">
                                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                        <div class="fw-bold">FIN troškovi po poslovnom partneru i kontu</div>
                                        <div class="small text-muted">
                                            Filter: analitika vrste <code>projekat</code>, subanalitika/naziv projekta sa prefiksom. Sortirano po familiji konta.
                                        </div>
                                    </div>
                                    @if(!$canSeeMoney)
                                        <div class="small text-muted">—</div>
                                    @elseif(empty($ganttFinTroskoviRows ?? []))
                                        <div class="small text-muted">Nema FIN stavki za zadatu analitiku projekta u izabranom periodu.</div>
                                    @else
                                        <div class="table-responsive">
                                            <table class="table table-sm table-striped align-middle mb-0">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>Poslovni partner</th>
                                                        <th>Konto</th>
                                                        <th>Naziv konta</th>
                                                        <th>Valuta</th>
                                                        <th class="text-end">Stavki</th>
                                                        <th class="text-end">Duguje</th>
                                                        <th class="text-end">Potražuje</th>
                                                        <th class="text-end">D duguje</th>
                                                        <th class="text-end">D potražuje</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @php
                                                        $lastFinFamilija = null;
                                                    @endphp
                                                    @foreach(($ganttFinTroskoviRows ?? []) as $finRow)
                                                        @php
                                                            $kontoBroj = (string) ($finRow->konto_broj ?? '');
                                                            $familija = preg_match('/^(\d{3})/', $kontoBroj, $famMatch) ? $famMatch[1] : '—';
                                                        @endphp
                                                        @if($familija !== $lastFinFamilija)
                                                            @php $lastFinFamilija = $familija; @endphp
                                                            <tr class="table-secondary">
                                                                <td colspan="9" class="fw-semibold small">
                                                                    Familija konta <span class="font-monospace">{{ $familija }}</span>
                                                                </td>
                                                            </tr>
                                                        @endif
                                                        <tr>
                                                            <td>{{ $finRow->partner_naziv ?? '—' }}</td>
                                                            <td class="text-nowrap">{{ $finRow->konto_broj ?? '—' }}</td>
                                                            <td>{{ $finRow->konto_naziv ?? '—' }}</td>
                                                            <td class="text-nowrap">{{ $finRow->valuta ?? 'RSD' }}</td>
                                                            <td class="text-end font-monospace">{{ (int) ($finRow->stavki ?? 0) }}</td>
                                                            <td class="text-end font-monospace">{{ number_format((float) ($finRow->duguje_rsd ?? 0), 2, ',', '.') }}</td>
                                                            <td class="text-end font-monospace">{{ number_format((float) ($finRow->potrazuje_rsd ?? 0), 2, ',', '.') }}</td>
                                                            <td class="text-end font-monospace">{{ number_format((float) ($finRow->duguje_dev ?? 0), 2, ',', '.') }}</td>
                                                            <td class="text-end font-monospace">{{ number_format((float) ($finRow->potrazuje_dev ?? 0), 2, ',', '.') }}</td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                        <p class="text-muted mb-0 mt-1 px-1" style="font-size: 11px;">
                            Mesečni PU ispod sabira istu osnovu kao stavke: <strong>vrednost_radova</strong> sa plana (raspodela po danima).
                        </p>
                    </div>

                    @php
                        $chart = $ganttFinanceChart ?? [];
                        $chartSummary = $chart['summary'] ?? [];
                        $chartSub = $chart['subcontractor'] ?? [];
                        $chartDin = $chart['dinamika'] ?? [];
                        $chartInv = $chart['investitor'] ?? [];
                        $invNapl = $ganttInvestitorNaplata ?? [];
                    @endphp
                    <div class="p-3 border-top bg-white">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                            <div class="fw-bold">Finansijski pregled projekta
                                <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                                   title="Zbirni finansijski pokazatelji projekta. Prihodna strana (ugovoreno i naplaćeno od investitora) dolazi iz ugovora investitora i PS.IT prometa; odlivna strana (isplate {{ \App\Services\Finance\GanttCashflowPsitService::isplKontaLabel() }} i nabavke) iz PS.IT prometa; pokrivenost dinamike iz plana ugovaranja/dinamike izvođenja."></i>
                            </div>
                            <div class="small text-muted">Prihod od investitora (ugovor + aneksi), odlivi, preostalo za naplatu/isplatu i % neugovorenih stavki.</div>
                        </div>
                        @if($canSeeMoney && !empty($invNapl['has_ugovor']))
                            <div class="row g-2 mb-3">
                                <div class="col-6 col-md-3">
                                    <div class="p-2 rounded border border-primary border-opacity-25 h-100">
                                        <div class="small text-muted">Ugovoreno investitoru
                                            <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                                               title="Ukupna ugovorena vrednost prema investitoru = osnovni ugovor (vrednost_ugovora) + svi aneksi (AnexUgovorInvestitor). Izvor: ugovor investitora na projektu."></i>
                                        </div>
                                        <div class="fw-bold text-primary">{{ number_format((float) ($invNapl['ukupno_ugovoreno'] ?? 0), 0, ',', '.') }} {{ $invNapl['valuta'] ?? 'RSD' }}</div>
                                        <div class="small text-muted">Ugovor {{ number_format((float) ($invNapl['ugovor_base'] ?? 0), 0, ',', '.') }} + aneksi {{ number_format((float) ($invNapl['aneksi_sum'] ?? 0), 0, ',', '.') }}</div>
                                    </div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <div class="p-2 rounded border border-success border-opacity-25 h-100">
                                        <div class="small text-muted">Naplaćeno (PSIT)
                                            <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                                               title="Ukupan priliv od investitora iz PSIT-a, preračunat u valutu ugovora (RSD↔EUR po kursu {{ number_format((float) ($invNapl['eur_rate'] ?? $chart['eur_rate'] ?? 118), 2, ',', '.') }}). Isti izvor kao Prihod (PSIT)."></i>
                                        </div>
                                        <div class="fw-bold text-success">{{ number_format((float) ($invNapl['naplaceno_primarno'] ?? 0), 0, ',', '.') }} {{ $invNapl['valuta'] ?? 'RSD' }}</div>
                                        <div class="small text-muted">{{ number_format((float) ($invNapl['naplaceno_pct'] ?? 0), 1, ',', '.') }}% od ugovorene sume</div>
                                    </div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <div class="p-2 rounded border border-success border-opacity-50 h-100" style="background:#f3fff8;">
                                        <div class="small text-muted">Preostalo za naplatu
                                            <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                                               title="Ugovoreno investitoru (ugovor + aneksi) − Naplaćeno (PSIT). Koliko još treba naplatiti od investitora."></i>
                                        </div>
                                        <div class="fw-bold text-success">{{ number_format((float) ($invNapl['preostalo_za_naplatu'] ?? 0), 0, ',', '.') }} {{ $invNapl['valuta'] ?? 'RSD' }}</div>
                                    </div>
                                </div>
                            </div>

                            <div class="card mb-3 border-primary border-opacity-25" id="ganttRekapitulacijaTableCard">
                                <div class="card-body py-3">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                        <div>
                                            <div class="fw-semibold">Završna rekapitulacija (ugovor investitora)</div>
                                            <div class="small text-muted">Isto kao u PDF ugovoru — discipline / stavke sa iznosima.</div>
                                        </div>
                                        <div class="d-flex gap-2">
                                            @if($ganttRekapPdfId)
                                                <a class="btn btn-sm btn-outline-secondary" href="https://drive.google.com/file/d/{{ $ganttRekapPdfId }}/view" target="_blank" rel="noopener">PDF ugovora</a>
                                            @endif
                                            @if($canEditUgovor && $ugovor)
                                                <a class="btn btn-sm btn-outline-primary" href="{{ route('ugovor-investitor.edit', ['projectID' => $project->id, 'ugovorId' => $ugovor->id]) }}">Izmeni</a>
                                            @endif
                                            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#ganttRekapitulacijaModal">Popup</button>
                                        </div>
                                    </div>
                                    @if($ganttHasRekap)
                                        @php $rekapSumIznos = (float) $ganttRekapStavke->sum(fn ($r) => (float) ($r->iznos ?? 0)); @endphp
                                        <div class="table-responsive">
                                            <table class="table table-sm table-bordered align-middle mb-0">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th style="width:3rem;">#</th>
                                                        <th>Naziv</th>
                                                        <th class="text-end" style="width:10rem;">Iznos ({{ $ganttRekapValuta }})</th>
                                                        <th class="text-end" style="width:6rem;">%</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($ganttRekapStavke as $idx => $stavka)
                                                        <tr>
                                                            <td class="text-muted">{{ $idx + 1 }}</td>
                                                            <td>{{ $stavka->naziv }}</td>
                                                            <td class="text-end font-monospace">
                                                                @if($stavka->iznos !== null)
                                                                    {{ number_format((float) $stavka->iznos, 2, ',', '.') }}
                                                                @else
                                                                    —
                                                                @endif
                                                            </td>
                                                            <td class="text-end">
                                                                @if($stavka->procenat !== null)
                                                                    {{ number_format((float) $stavka->procenat, 2, ',', '.') }}%
                                                                @else
                                                                    —
                                                                @endif
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                                @if($rekapSumIznos > 0)
                                                    <tfoot>
                                                        <tr class="table-light">
                                                            <td colspan="2" class="text-end fw-semibold">Ukupno</td>
                                                            <td class="text-end fw-semibold font-monospace">{{ number_format($rekapSumIznos, 2, ',', '.') }}</td>
                                                            <td></td>
                                                        </tr>
                                                    </tfoot>
                                                @endif
                                            </table>
                                        </div>
                                    @else
                                        <div class="alert alert-light border mb-0 small">
                                            Još nema unete završne rekapitulacije.
                                            @if($canEditUgovor && $ugovor)
                                                Unesite je na
                                                <a href="{{ route('ugovor-investitor.edit', ['projectID' => $project->id, 'ugovorId' => $ugovor->id]) }}">ugovoru investitora</a>
                                                (tabela kao u PDF-u).
                                            @else
                                                Tražite unos od pravne službe na ugovoru investitora.
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endif
                        <div class="row g-3 mb-3">
                            @if($canSeeMoney)
                                <div class="col-6 col-md-3">
                                    <div class="p-2 rounded border border-success border-opacity-25 h-100">
                                        <div class="small text-muted">Prihod (PSIT, RSD ekv.)
                                            <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                                               title="Priliv (naplata od investitora) iz PS.IT prometa, preračunat u RSD ekvivalent (EUR iznosi po kursu {{ number_format((float) ($chart['eur_rate'] ?? 118), 2, ',', '.') }})."></i>
                                        </div>
                                        <div class="fw-bold text-success">{{ number_format((float) ($chartSummary['priliv_rsd_equiv'] ?? 0), 0, ',', '.') }} RSD</div>
                                    </div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <div class="p-2 rounded border border-warning border-opacity-25 h-100">
                                        <div class="small text-muted">Odliv ({{ \App\Services\Finance\GanttCashflowPsitService::isplKontaLabel() }} + nabavke)
                                            <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                                               title="Odliv u RSD = podizvođači (5300) + prevoz (5310) + zakupnina opreme (5334) + materijal (5110/5111) + nabavke gradilišta. Izvor: PS.IT finansijski promet po projektu."></i>
                                        </div>
                                        <div class="fw-bold text-warning">{{ number_format((float) ($chartSummary['odliv_rsd'] ?? 0), 0, ',', '.') }} RSD</div>
                                    </div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <div class="p-2 rounded border border-primary border-opacity-25 h-100">
                                        <div class="small text-muted">Preostalo za isplatu (RSD PU)
                                            <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                                               title="Ugovoreno podizvođačima (RSD ugovori) − Isplaćeno ({{ \App\Services\Finance\GanttCashflowPsitService::isplKontaLabel() }}). Računa se samo za RSD ugovore podizvođača; procenat je isplaćeno u odnosu na RSD ugovorenu vrednost."></i>
                                        </div>
                                        <div class="fw-bold text-primary">{{ number_format((float) ($chartSummary['preostalo_ispl_rsd'] ?? 0), 0, ',', '.') }} RSD</div>
                                        <div class="small text-muted">Isplaćeno {{ number_format((float) ($chartSub['ispl_pct'] ?? 0), 1, ',', '.') }}% od RSD ugovora</div>
                                    </div>
                                </div>
                            @endif
                            <div class="col-6 col-md-3">
                                <div class="p-2 rounded border border-danger border-opacity-25 h-100">
                                    <div class="small text-muted">Neugovoreno (dinamika)
                                        <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                                           title="Udeo stavki iz dinamike izvođenja koje još nisu pokrivene ugovorom sa podizvođačem. Prikaz: broj neugovorenih / ukupan broj stavki dinamike."></i>
                                    </div>
                                    <div class="fw-bold text-danger">{{ number_format((float) ($chartDin['neugovorene_pct'] ?? 0), 1, ',', '.') }}%</div>
                                    <div class="small text-muted">{{ (int) ($chartDin['values'][1] ?? 0) }} / {{ (int) ($chartDin['ukupno'] ?? 0) }} stavki</div>
                                </div>
                            </div>
                        </div>
                        <div class="row g-3">
                            @if($canSeeMoney)
                                @if(!empty($chartInv['has_ugovor']))
                                    <div class="col-12">
                                        <div class="p-2 rounded border border-success border-opacity-25">
                                            <div class="fw-semibold small mb-2">Investitor — ugovoreno vs naplaćeno vs preostalo ({{ $chartInv['valuta'] ?? 'RSD' }})
                                                <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                                                   title="Poređenje ugovorene vrednosti prema investitoru (ugovor + aneksi), stvarno naplaćenog (PS.IT) i preostalog za naplatu. Iznosi u originalnoj valuti ugovora ({{ $chartInv['valuta'] ?? 'RSD' }})."></i>
                                            </div>
                                            <div class="row g-3">
                                                <div class="col-12 col-lg-7">
                                                    <div style="position:relative; height:220px;">
                                                        <canvas id="ganttInvestitorBarChart"></canvas>
                                                    </div>
                                                </div>
                                <div class="col-12 col-lg-5">
                                                    <div style="position:relative; height:220px;">
                                                        <canvas id="ganttInvestitorChart"></canvas>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="row g-2 mt-1">
                                                <div class="col-12 col-md-4">
                                                    <div class="d-flex align-items-center gap-2 p-2 rounded" style="background:#eaf1ff;">
                                                        <span class="d-inline-block rounded" style="width:12px; height:12px; background:#0d6efd;"></span>
                                                        <div>
                                                            <div class="small text-muted">Ugovoreno (ugovor + aneksi)</div>
                                                            <div class="fw-bold text-primary">{{ number_format((float) ($chartInv['ukupno_ugovoreno'] ?? 0), 2, ',', '.') }} {{ $chartInv['valuta'] ?? 'RSD' }}</div>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="col-12 col-md-4">
                                                    <div class="d-flex align-items-center gap-2 p-2 rounded" style="background:#e8f6ee;">
                                                        <span class="d-inline-block rounded" style="width:12px; height:12px; background:#198754;"></span>
                                                        <div>
                                                            <div class="small text-muted">Naplaćeno (PSIT) — {{ number_format((float) ($chartInv['naplaceno_pct'] ?? 0), 1, ',', '.') }}%</div>
                                                            <div class="fw-bold text-success">{{ number_format((float) ($chartInv['values'][0] ?? 0), 2, ',', '.') }} {{ $chartInv['valuta'] ?? 'RSD' }}</div>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="col-12 col-md-4">
                                                    <div class="d-flex align-items-center gap-2 p-2 rounded" style="background:#fdeaec;">
                                                        <span class="d-inline-block rounded" style="width:12px; height:12px; background:#dc3545;"></span>
                                                        <div>
                                                            <div class="small text-muted">Preostalo za naplatu</div>
                                                            <div class="fw-bold text-danger">{{ number_format((float) ($chartInv['values'][1] ?? 0), 2, ',', '.') }} {{ $chartInv['valuta'] ?? 'RSD' }}</div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                @endif
                                <div class="col-12 col-xl-7">
                                    <div class="p-2 rounded border border-dark border-opacity-10 h-100">
                                        <div class="fw-semibold small mb-2">Priliv i odliv
                                            <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                                               title="Uporedni prikaz priliva (naplata od investitora — PS.IT) i odliva ({{ \App\Services\Finance\GanttCashflowPsitService::isplKontaLabel() }} + nabavke gradilišta). Naplata u EUR prikazana u originalnoj valuti; KPI prihoda koristi kurs {{ number_format((float) ($chart['eur_rate'] ?? 118), 2, ',', '.') }}."></i>
                                        </div>
                                        <div style="position:relative; height:280px;">
                                            <canvas id="ganttCashflowChart"></canvas>
                                        </div>
                                        <div class="small text-muted mt-1">
                                            <strong>Priliv</strong> = naplaćeno od investitora (PSIT). <strong>Odliv</strong> = {{ \App\Services\Finance\GanttCashflowPsitService::isplKontaLabel() }} + nabavke gradilišta.
                                            EUR naplata na grafikonu u originalnoj valuti; KPI prihoda koristi kurs {{ number_format((float) ($chart['eur_rate'] ?? 118), 2, ',', '.') }}.
                                            @if(($chartSub['ugovoreno_eur'] ?? 0) > 0)
                                                Ugovoreno PU u EUR: {{ number_format((float) $chartSub['ugovoreno_eur'], 2, ',', '.') }} EUR (preostalo za isplatu računato samo za RSD ugovore).
                                            @endif
                                        </div>
                                    </div>
                                </div>
                                <div class="col-12 col-xl-5">
                                    <div class="p-2 rounded border border-dark border-opacity-10 mb-3">
                                        <div class="fw-semibold small mb-2">Podizvođači — isplaćeno vs preostalo (RSD ugovori)
                                            <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                                               title="Za RSD ugovore sa podizvođačima: isplaćeno ({{ \App\Services\Finance\GanttCashflowPsitService::isplKontaLabel() }}) u odnosu na ugovorenu vrednost i preostalo za isplatu. EUR ugovori se ne uključuju u ovaj izračun."></i>
                                        </div>
                                        <div style="position:relative; height:200px;">
                                            <canvas id="ganttSubcontractorChart"></canvas>
                                        </div>
                                        <div class="small text-muted mt-1">
                                            Ugovoreno PU (RSD): {{ number_format((float) ($chartSub['ugovoreno_rsd'] ?? 0), 2, ',', '.') }} ·
                                            Isplaćeno ({{ \App\Services\Finance\GanttCashflowPsitService::isplKontaLabel() }}): {{ number_format((float) ($chartSub['values'][0] ?? 0), 2, ',', '.') }}
                                        </div>
                                    </div>
                                </div>
                            @endif
                            <div class="col-12 {{ $canSeeMoney ? 'col-xl-5' : '' }}">
                                <div class="p-2 rounded border border-danger border-opacity-25 h-100">
                                    <div class="fw-semibold small mb-2">Pokrivenost dinamike ugovorima
                                        <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                                           title="Koliki deo stavki iz dinamike izvođenja je pokriven ugovorom sa podizvođačem (ugovoreno) naspram onih koje još nisu ugovorene (neugovoreno)."></i>
                                    </div>
                                    <div style="position:relative; height:{{ $canSeeMoney ? '200px' : '280px' }};">
                                        <canvas id="ganttDinamikaChart"></canvas>
                                    </div>
                                    <div class="small text-muted mt-1">
                                        Ugovoreno: {{ number_format((float) ($chartDin['ugovorene_pct'] ?? 0), 1, ',', '.') }}% ·
                                        Neugovoreno: {{ number_format((float) ($chartDin['neugovorene_pct'] ?? 0), 1, ',', '.') }}%
                                    </div>
                                </div>
                            </div>
                        </div>
                        @include('plan.ugovaranja.partials.izvodjenje-nabavka-coverage', [
                            'izvodjenjeNabavkaCoverage' => $izvodjenjeNabavkaCoverage ?? [],
                            'coverageIsAdmin' => auth()->check() && auth()->user()->hasAnyRole(['admin', 'superadmin']),
                        ])
                    </div>

                    @if($canSeeMoney && $hasDateRange)
                    <!-- Cash flow tabela (mesečno): Priliv / Odliv / Neto / Kumulativ -->
                    <div class="p-3 border-top bg-white">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <div class="fw-bold">Cash flow (mesečno)
                                <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                                   title="Priliv = naplaćeno od investitora (PS.IT). Odliv = {{ \App\Services\Finance\GanttCashflowPsitService::isplKontaLabel() }} + nabavke. Neto = Priliv − Odliv. Kumulativ = zbir neto tokova od početka. Prikaz u EUR po unetom kursu (podrazumevano 117,5 RSD)."></i>
                            </div>
                            <div class="small text-muted">Priliv (naplata), odliv po kontu ({{ \App\Services\Finance\GanttCashflowPsitService::isplKontaLabel() }}) — prikaz u <strong>EUR</strong>.</div>
                            <div class="ms-auto d-flex flex-wrap align-items-center gap-2 border rounded px-2 py-1 bg-light">
                                <label for="ganttEurRateInputCashflow" class="small mb-0 fw-semibold text-nowrap">Kurs EUR (RSD)</label>
                                <input type="number" id="ganttEurRateInputCashflow" class="form-control form-control-sm js-gantt-eur-rate-input"
                                       style="width: 7rem;" step="0.01" min="0.01" value="117.5"
                                       title="1 EUR = X RSD. Prazno / 0 → 117,5.">
                                <span class="badge text-bg-primary js-gantt-eur-rate-badge">prikaz EUR @ 117,5</span>
                            </div>
                        </div>
                        @php
                            $cfMonths = [];
                            $cfCursor = $minDate->copy()->startOfMonth();
                            while ($cfCursor <= $maxDate) {
                                $cfMonths[] = $cfCursor->copy();
                                $cfCursor->addMonth();
                            }
                            $cfPrilivTotal = 0.0;
                            $cfOdlivTotal = 0.0;
                            $cfKumulativ = 0.0;
                            $cfAvansTotal = 0.0;
                        @endphp
                        <div class="table-responsive">
                            <table id="ganttCashflowTable" class="table table-bordered table-sm align-middle mb-0" style="font-size: 12px;" data-display-currency="EUR">
                                <thead class="table-light">
                                    <tr>
                                        <th style="min-width: 160px; position: sticky; left: 0; background: #f8f9fa; z-index: 1;">Stavka</th>
                                        @foreach($cfMonths as $cfMonth)
                                            <th class="text-end" style="min-width: 110px;">{{ $cfMonth->format('M Y') }}</th>
                                        @endforeach
                                        <th class="text-end table-secondary" style="min-width: 120px;">Ukupno
                                            <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                                               title="Zbir svih meseci u redu, u EUR po unetom kursu."></i>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr class="js-cf-row" data-cf-role="priliv">
                                        <td class="fw-semibold text-success" style="position: sticky; left: 0; background: #fff; z-index: 1;">Priliv (naplata)
                                            <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                                               title="Šta: novac stvarno naplaćen od investitora u datom mesecu. Kako: zbir potražuje iz PS.IT knjiženja na kontima 2040 (potraživanja) i 4300 (primljeni avansi), preračunat u RSD pa prikazan u EUR po kursu. Odakle: PS.IT finansijski promet."></i>
                                        </td>
                                        @foreach($cfMonths as $cfMonth)
                                            @php
                                                $cfKey = $cfMonth->format('Y-m');
                                                $cfPriliv = (float) ($ganttNaplacenoByMonth[$cfKey] ?? 0);
                                                $cfPrilivTotal += $cfPriliv;
                                            @endphp
                                            <td class="text-end text-success js-cf-amt" data-rsd="{{ $cfPriliv }}">{{ $cfPriliv != 0.0 ? number_format($cfPriliv, 0, ',', '.') : '—' }}</td>
                                        @endforeach
                                        <td class="text-end fw-bold text-success table-secondary js-cf-amt" data-rsd="{{ $cfPrilivTotal }}">{{ number_format($cfPrilivTotal, 0, ',', '.') }}</td>
                                    </tr>
                                    @php
                                        $ganttIsplGroupsCf = \App\Services\Finance\GanttCashflowPsitService::isplKontoGroupDefinitions();
                                        $cfFmtRsd = static function (float $v): string {
                                            return $v != 0.0 ? number_format($v, 0, ',', '.') : '—';
                                        };
                                        $cfOdlivBreakdownBody = static function (?string $monthKey = null) use ($ganttIsplGroupsCf, $ganttIsplacenoByMonthByGroup, $cfFmtRsd): string {
                                            $lines = [];
                                            $total = 0.0;
                                            foreach ($ganttIsplGroupsCf as $groupKey => $groupDef) {
                                                if ($monthKey !== null) {
                                                    $val = (float) (($ganttIsplacenoByMonthByGroup[$groupKey][$monthKey] ?? 0) ?: 0);
                                                } else {
                                                    $val = (float) array_sum($ganttIsplacenoByMonthByGroup[$groupKey] ?? []);
                                                }
                                                $total += $val;
                                                $lines[] = $groupKey . ' — ' . ($groupDef['label'] ?? '') . ': ' . $cfFmtRsd($val) . ' RSD';
                                                if (!empty($groupDef['description'])) {
                                                    $lines[] = '  (' . $groupDef['description'] . ')';
                                                }
                                            }
                                            $lines[] = '';
                                            $lines[] = 'Ukupno odliv: ' . $cfFmtRsd($total) . ' RSD';

                                            return implode("\n", $lines);
                                        };
                                        $cfOdlivPeriodTooltip = collect($ganttIsplGroupsCf)->map(function ($groupDef, $groupKey) use ($ganttIsplacenoByMonthByGroup, $cfFmtRsd) {
                                            $val = (float) array_sum($ganttIsplacenoByMonthByGroup[$groupKey] ?? []);

                                            return $groupKey . ': ' . $cfFmtRsd($val);
                                        })->implode(' · ');
                                    @endphp
                                    @foreach($ganttIsplGroupsCf as $groupKey => $groupDef)
                                    <tr class="cf-odliv-detail-row">
                                        <td class="text-danger ps-4 small" style="position: sticky; left: 0; background: #fff; z-index: 1;">
                                            <span class="text-muted">↳</span> {{ $groupKey }} — {{ $groupDef['label'] }}
                                            <i class="bi bi-info-circle text-muted ms-1 js-cashflow-info" style="cursor:pointer;"
                                               data-cf-title="Odliv — {{ $groupKey }} {{ $groupDef['label'] }}"
                                               data-cf-body="{{ e('Konto ' . $groupKey . ': ' . ($groupDef['description'] ?? '') . "\n\nKlikni na zbirni red „Odliv (ukupno)” za pregled svih konta u mesecu.") }}"></i>
                                        </td>
                                        @php $groupRowTotal = 0.0; @endphp
                                        @foreach($cfMonths as $cfMonth)
                                            @php
                                                $cfKey = $cfMonth->format('Y-m');
                                                $cfGroupVal = (float) (($ganttIsplacenoByMonthByGroup[$groupKey][$cfKey] ?? 0) ?: 0);
                                                $groupRowTotal += $cfGroupVal;
                                            @endphp
                                            <td class="text-end text-danger small js-cf-amt" data-rsd="{{ $cfGroupVal }}">{{ $cfFmtRsd($cfGroupVal) }}</td>
                                        @endforeach
                                        @php $cfOdlivTotal += $groupRowTotal; @endphp
                                        <td class="text-end fw-semibold text-danger table-secondary small js-cf-amt" data-rsd="{{ $groupRowTotal }}">{{ $cfFmtRsd($groupRowTotal) }}</td>
                                    </tr>
                                    @endforeach
                                    <tr class="table-danger table-danger-subtle">
                                        <td class="fw-bold text-danger" style="position: sticky; left: 0; background: #f8d7da; z-index: 1;">
                                            Odliv (ukupno)
                                            <button type="button" class="btn btn-link btn-sm p-0 ms-1 align-baseline text-danger js-cf-odliv-toggle" aria-expanded="true" title="Prikaži/sakrij po kontu">▼</button>
                                            <i class="bi bi-info-circle text-muted ms-1 js-cashflow-info" style="cursor:pointer;"
                                               data-cf-title="Odliv (ukupno) — razbijanje po kontu"
                                               data-cf-body="{{ e($cfOdlivBreakdownBody(null)) }}"></i>
                                            <span class="d-none d-md-inline small text-muted ms-1" data-bs-toggle="tooltip" data-bs-html="false"
                                                  title="{{ $cfOdlivPeriodTooltip }}">({{ $cfOdlivPeriodTooltip }})</span>
                                        </td>
                                        @foreach($cfMonths as $cfMonth)
                                            @php
                                                $cfKey = $cfMonth->format('Y-m');
                                                $cfOdlivMonth = (float) ($ganttIsplacenoByMonth[$cfKey] ?? 0);
                                                $cfMonthTooltip = collect($ganttIsplGroupsCf)->map(function ($groupDef, $gk) use ($ganttIsplacenoByMonthByGroup, $cfKey, $cfFmtRsd) {
                                                    $v = (float) (($ganttIsplacenoByMonthByGroup[$gk][$cfKey] ?? 0) ?: 0);

                                                    return $gk . ': ' . $cfFmtRsd($v);
                                                })->implode(' · ');
                                            @endphp
                                            <td class="text-end fw-bold text-danger js-cf-odliv-breakdown js-cf-amt"
                                                style="cursor: pointer;"
                                                title="{{ $cfMonthTooltip }}"
                                                data-cf-title="Odliv — {{ $cfMonth->format('M Y') }}"
                                                data-cf-body="{{ e($cfOdlivBreakdownBody($cfKey)) }}"
                                                data-rsd="{{ $cfOdlivMonth }}">
                                                {{ $cfFmtRsd($cfOdlivMonth) }}
                                            </td>
                                        @endforeach
                                        <td class="text-end fw-bold text-danger table-secondary js-cf-odliv-breakdown js-cf-amt"
                                            style="cursor: pointer;"
                                            title="{{ $cfOdlivPeriodTooltip }}"
                                            data-cf-title="Odliv (ukupno) — ceo period"
                                            data-cf-body="{{ e($cfOdlivBreakdownBody(null)) }}"
                                            data-rsd="{{ $cfOdlivTotal }}">
                                            {{ $cfFmtRsd($cfOdlivTotal) }}
                                        </td>
                                    </tr>
                                    @php
                                        $ganttPlanAvansPartnerRows = [];
                                        $cfIsEurAvans = static function (?string $valuta): bool {
                                            return \App\Services\Finance\GanttPlanAvansService::isEurValuta($valuta);
                                        };
                                        foreach ($ganttPlanAvansDetailsByMonth as $monthKeyRows => $monthRows) {
                                            foreach ($monthRows as $detailRow) {
                                                $partnerKey = (string) ($detailRow['partner_key'] ?? $detailRow['partner'] ?? '—');
                                                if ($partnerKey === '') {
                                                    $partnerKey = '—';
                                                }
                                                if (!isset($ganttPlanAvansPartnerRows[$partnerKey])) {
                                                    $ganttPlanAvansPartnerRows[$partnerKey] = [
                                                        'partner' => (string) ($detailRow['partner'] ?? '—'),
                                                        'months_eur' => [],
                                                        'months_rsd' => [],
                                                        'total_eur' => 0.0,
                                                        'total_rsd' => 0.0,
                                                    ];
                                                }
                                                $amt = (float) ($detailRow['amount'] ?? 0);
                                                if ($cfIsEurAvans($detailRow['valuta'] ?? '')) {
                                                    $ganttPlanAvansPartnerRows[$partnerKey]['months_eur'][$monthKeyRows] = (float) (($ganttPlanAvansPartnerRows[$partnerKey]['months_eur'][$monthKeyRows] ?? 0) + $amt);
                                                    $ganttPlanAvansPartnerRows[$partnerKey]['total_eur'] += $amt;
                                                } else {
                                                    $ganttPlanAvansPartnerRows[$partnerKey]['months_rsd'][$monthKeyRows] = (float) (($ganttPlanAvansPartnerRows[$partnerKey]['months_rsd'][$monthKeyRows] ?? 0) + $amt);
                                                    $ganttPlanAvansPartnerRows[$partnerKey]['total_rsd'] += $amt;
                                                }
                                            }
                                        }
                                        uasort($ganttPlanAvansPartnerRows, function ($a, $b) {
                                            return strcmp((string) ($a['partner'] ?? ''), (string) ($b['partner'] ?? ''));
                                        });
                                        $cfAvansBreakdownBody = static function (?string $monthKey = null, ?string $partnerKey = null) use ($ganttPlanAvansDetailsByMonth, $cfFmtRsd): string {
                                            $details = $monthKey !== null
                                                ? ($ganttPlanAvansDetailsByMonth[$monthKey] ?? [])
                                                : collect($ganttPlanAvansDetailsByMonth)->flatten(1)->all();

                                            if ($partnerKey !== null && $partnerKey !== '') {
                                                $details = array_values(array_filter($details, static function ($row) use ($partnerKey) {
                                                    $pk = (string) ($row['partner_key'] ?? $row['partner'] ?? '');

                                                    return $pk === $partnerKey;
                                                }));
                                            }

                                            if ($details === []) {
                                                return "Nema planiranih avansa za izabrani period.";
                                            }

                                            $fmtDate = static function (?string $iso): string {
                                                if (! $iso || ! preg_match('/^\d{4}-\d{2}-\d{2}/', $iso)) {
                                                    return $iso ?: '—';
                                                }
                                                $p = explode('-', substr($iso, 0, 10));

                                                return $p[2].'.'.$p[1].'.'.$p[0].'.';
                                            };

                                            $srcLabel = static function (string $src, string $osnova): string {
                                                return match ($src) {
                                                    'dinamika' => 'uvođenje — dinamika',
                                                    'plan' => 'uvođenje — plan',
                                                    'ugovor' => 'uvođenje — početak ugovora',
                                                    'potpisivanje' => 'datum zaključenja ugovora',
                                                    default => ($osnova === 'potpisivanje_ugovora' ? 'potpisivanje' : 'uvođenje'),
                                                };
                                            };

                                            $lines = [];
                                            $total = 0.0;
                                            $byValuta = [];
                                            $groupedByDate = [];
                                            foreach ($details as $row) {
                                                $date = (string) ($row['date'] ?? '—');
                                                $groupedByDate[$date] ??= [];
                                                $groupedByDate[$date][] = $row;
                                                $amt = (float) ($row['amount'] ?? 0);
                                                $total += $amt;
                                                $val = strtoupper(trim((string) ($row['valuta'] ?? 'RSD'))) ?: 'RSD';
                                                $byValuta[$val] = ($byValuta[$val] ?? 0) + $amt;
                                            }
                                            ksort($groupedByDate);

                                            if (count($byValuta) > 1) {
                                                $lines[] = 'Napomena: mešane valute — zbir po valutama:';
                                                foreach ($byValuta as $val => $sum) {
                                                    $lines[] = '  · '.$cfFmtRsd((float) $sum).' '.$val;
                                                }
                                                $lines[] = '';
                                            }

                                            foreach ($groupedByDate as $date => $rowsOnDate) {
                                                $dateTotal = collect($rowsOnDate)->sum(fn ($row) => (float) ($row['amount'] ?? 0));
                                                $valutaSample = strtoupper(trim((string) ($rowsOnDate[0]['valuta'] ?? 'RSD'))) ?: 'RSD';
                                                $lines[] = 'Dospeće: '.$fmtDate($date)
                                                    .' — ukupno '.$cfFmtRsd((float) $dateTotal).' '.$valutaSample;
                                                foreach ($rowsOnDate as $row) {
                                                    $valuta = strtoupper(trim((string) ($row['valuta'] ?? 'RSD'))) ?: 'RSD';
                                                    $tip = (($row['avans_tip'] ?? 'procenat') === 'iznos')
                                                        ? 'fiksni iznos'
                                                        : (number_format((float) ($row['procenat'] ?? 0), 2, ',', '.').'%');
                                                    $osnova = (string) ($row['avans_osnova_datuma'] ?? '');
                                                    $lines[] = '  • '.((string) ($row['partner'] ?? '—'));
                                                    $lines[] = '      Iznos: '.$cfFmtRsd((float) ($row['amount'] ?? 0)).' '.$valuta
                                                        .'  |  Tip: '.$tip;
                                                    $lines[] = '      Bazni datum: '.$fmtDate((string) ($row['base_date'] ?? ''))
                                                        .' + '.(int) ($row['payment_days'] ?? 0).' dana'
                                                        .'  →  dospeće '.$fmtDate((string) ($row['date'] ?? ''));
                                                    $lines[] = '      Osnova: '.$srcLabel((string) ($row['date_source'] ?? ''), $osnova);
                                                    if (! empty($row['uslovi_placanja'])) {
                                                        $lines[] = '      Uslovi: '.trim((string) $row['uslovi_placanja']);
                                                    }
                                                }
                                                $lines[] = '';
                                            }

                                            if (count($byValuta) === 1) {
                                                $val = array_key_first($byValuta);
                                                $lines[] = 'Ukupno plan avansa: '.$cfFmtRsd((float) $total).' '.$val;
                                            } else {
                                                $lines[] = 'Ukupno (zbir brojeva, valute nisu preračunate): '.$cfFmtRsd((float) $total);
                                            }

                                            return trim(implode("\n", $lines));
                                        };
                                        $cfAvansTotal = 0.0;
                                    @endphp
                                    @foreach($ganttPlanAvansPartnerRows as $partnerKey => $partnerRow)
                                    <tr class="cf-avans-detail-row">
                                        <td class="text-danger ps-4 small" style="position: sticky; left: 0; background: #fff; z-index: 1;">
                                            <span class="text-muted">↳</span> {{ $partnerRow['partner'] }}
                                        </td>
                                        @foreach($cfMonths as $cfMonth)
                                            @php
                                                $cfKey = $cfMonth->format('Y-m');
                                                $cfPartnerAvansEur = (float) (($partnerRow['months_eur'][$cfKey] ?? 0) ?: 0);
                                                $cfPartnerAvansRsd = (float) (($partnerRow['months_rsd'][$cfKey] ?? 0) ?: 0);
                                                $cfPartnerAvansHas = ($cfPartnerAvansEur + $cfPartnerAvansRsd) > 0;
                                            @endphp
                                            <td class="text-end text-danger small js-cf-amt js-cf-avans-amt {{ $cfPartnerAvansHas ? 'js-cf-avans-breakdown' : '' }}"
                                                data-avans-eur="{{ $cfPartnerAvansEur }}"
                                                data-avans-rsd="{{ $cfPartnerAvansRsd }}"
                                                @if($cfPartnerAvansHas)
                                                style="cursor: pointer;"
                                                title="Klik za datum dospeća i valutu"
                                                data-cf-title="Plan avansa — {{ $partnerRow['partner'] }} — {{ $cfMonth->format('M Y') }}"
                                                data-cf-body="{{ e($cfAvansBreakdownBody($cfKey, (string) $partnerKey)) }}"
                                                @endif
                                            >{{ $cfFmtRsd($cfPartnerAvansEur + $cfPartnerAvansRsd) }}</td>
                                        @endforeach
                                        @php
                                            $cfPartnerTotalEur = (float) ($partnerRow['total_eur'] ?? 0);
                                            $cfPartnerTotalRsd = (float) ($partnerRow['total_rsd'] ?? 0);
                                        @endphp
                                        <td class="text-end fw-semibold text-danger table-secondary small js-cf-amt js-cf-avans-amt {{ ($cfPartnerTotalEur + $cfPartnerTotalRsd) > 0 ? 'js-cf-avans-breakdown' : '' }}"
                                            data-avans-eur="{{ $cfPartnerTotalEur }}"
                                            data-avans-rsd="{{ $cfPartnerTotalRsd }}"
                                            @if(($cfPartnerTotalEur + $cfPartnerTotalRsd) > 0)
                                            style="cursor: pointer;"
                                            title="Klik za datum dospeća i valutu"
                                            data-cf-title="Plan avansa — {{ $partnerRow['partner'] }} — ceo period"
                                            data-cf-body="{{ e($cfAvansBreakdownBody(null, (string) $partnerKey)) }}"
                                            @endif
                                        >{{ $cfFmtRsd($cfPartnerTotalEur + $cfPartnerTotalRsd) }}</td>
                                    </tr>
                                    @endforeach
                                    <tr class="table-danger-subtle">
                                        <td class="fw-bold text-danger" style="position: sticky; left: 0; background: #f8d7da; z-index: 1;">
                                            Plan avansa
                                            <button type="button" class="btn btn-link btn-sm p-0 ms-1 align-baseline text-danger js-cf-avans-toggle" aria-expanded="true" title="Prikaži/sakrij po kooperantu">▼</button>
                                            <i class="bi bi-info-circle text-muted ms-1 js-cf-avans-breakdown" style="cursor:pointer;"
                                               title="Klik za datum dospeća i valutu"
                                               data-cf-title="Plan avansa — razbijanje po datumu"
                                               data-cf-body="{{ e($cfAvansBreakdownBody(null)) }}"></i>
                                        </td>
                                        @php $cfAvansTotalEur = 0.0; $cfAvansTotalRsd = 0.0; @endphp
                                        @foreach($cfMonths as $cfMonth)
                                            @php
                                                $cfKey = $cfMonth->format('Y-m');
                                                $cfAvansMonthEur = (float) (($ganttPlanAvansByMonthEur[$cfKey] ?? 0) ?: 0);
                                                $cfAvansMonthRsd = (float) (($ganttPlanAvansByMonthRsd[$cfKey] ?? 0) ?: 0);
                                                $cfAvansTotalEur += $cfAvansMonthEur;
                                                $cfAvansTotalRsd += $cfAvansMonthRsd;
                                                $cfAvansMonthHas = ($cfAvansMonthEur + $cfAvansMonthRsd) > 0;
                                            @endphp
                                            <td class="text-end fw-bold text-danger js-cf-amt js-cf-avans-amt {{ $cfAvansMonthHas ? 'js-cf-avans-breakdown' : '' }}"
                                                data-avans-eur="{{ $cfAvansMonthEur }}"
                                                data-avans-rsd="{{ $cfAvansMonthRsd }}"
                                                @if($cfAvansMonthHas)
                                                style="cursor: pointer;"
                                                title="Klik za datum dospeća i valutu"
                                                data-cf-title="Plan avansa — {{ $cfMonth->format('M Y') }}"
                                                data-cf-body="{{ e($cfAvansBreakdownBody($cfKey)) }}"
                                                @endif
                                            >
                                                {{ $cfFmtRsd($cfAvansMonthEur + $cfAvansMonthRsd) }}
                                            </td>
                                        @endforeach
                                        <td class="text-end fw-bold text-danger table-secondary js-cf-amt js-cf-avans-amt {{ ($cfAvansTotalEur + $cfAvansTotalRsd) > 0 ? 'js-cf-avans-breakdown' : '' }}"
                                            data-avans-eur="{{ $cfAvansTotalEur }}"
                                            data-avans-rsd="{{ $cfAvansTotalRsd }}"
                                            @if(($cfAvansTotalEur + $cfAvansTotalRsd) > 0)
                                            style="cursor: pointer;"
                                            title="Klik za datum dospeća i valutu"
                                            data-cf-title="Plan avansa — ceo period"
                                            data-cf-body="{{ e($cfAvansBreakdownBody(null)) }}"
                                            @endif
                                        >
                                            {{ $cfFmtRsd($cfAvansTotalEur + $cfAvansTotalRsd) }}
                                        </td>
                                    </tr>
                                    <tr class="table-warning">
                                        <td class="fw-bold" style="position: sticky; left: 0; background: #fff3cd; z-index: 1;">Neto tok
                                            <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                                               title="Šta: neto novčani tok projekta u mesecu. Kako: Priliv (naplata) − Odliv − Plan avansa. Prikaz u EUR po unetom kursu."></i>
                                        </td>
                                        @foreach($cfMonths as $cfMonth)
                                            @php
                                                $cfKey = $cfMonth->format('Y-m');
                                                $cfCashRsd = (float) ($ganttNaplacenoByMonth[$cfKey] ?? 0)
                                                    - (float) ($ganttIsplacenoByMonth[$cfKey] ?? 0);
                                                $cfAvansEur = (float) (($ganttPlanAvansByMonthEur[$cfKey] ?? 0) ?: 0);
                                                $cfAvansRsd = (float) (($ganttPlanAvansByMonthRsd[$cfKey] ?? 0) ?: 0);
                                            @endphp
                                            <td class="text-end fw-semibold js-cf-amt js-cf-neto"
                                                data-cash-rsd="{{ $cfCashRsd }}"
                                                data-avans-eur="{{ $cfAvansEur }}"
                                                data-avans-rsd="{{ $cfAvansRsd }}">—</td>
                                        @endforeach
                                        <td class="text-end fw-bold js-cf-amt js-cf-neto"
                                            data-cf-col="total"
                                            data-cash-rsd="{{ $cfPrilivTotal - $cfOdlivTotal }}"
                                            data-avans-eur="{{ $cfAvansTotalEur ?? 0 }}"
                                            data-avans-rsd="{{ $cfAvansTotalRsd ?? 0 }}">—</td>
                                    </tr>
                                    <tr>
                                        <td class="fw-bold" style="position: sticky; left: 0; background: #fff; z-index: 1;">Kumulativ
                                            <i class="bi bi-info-circle text-muted ms-1" style="cursor:help;" data-bs-toggle="tooltip"
                                               title="Šta: kumulativni (zbirni) neto tok od početka projekta do kraja tog meseca. Prikaz u EUR po unetom kursu."></i>
                                        </td>
                                        @foreach($cfMonths as $cfMonth)
                                            <td class="text-end fw-semibold js-cf-amt js-cf-kumulativ">—</td>
                                        @endforeach
                                        <td class="text-end fw-bold table-secondary js-cf-amt js-cf-kumulativ" data-cf-col="total">—</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="small text-muted mt-2 px-1" style="max-width: 920px; line-height: 1.45;">
                            <strong class="text-secondary">Plan avansa — kako se računa datum:</strong>
                            dospeće = <em>bazni datum</em> + broj dana iz uslova plaćanja (npr. 5 dana).
                            <strong>Klik na cifru</strong> otvara detalj (dospeće, bazni datum, valuta EUR/RSD…).
                            <br>
                            <span class="me-1">•</span><strong>Od datuma zaključenja ugovora:</strong> baza = datum zaključenja (ako nema → početak ugovora).
                            <br>
                            <span class="me-1">•</span><strong>Od uvođenja u posao:</strong> baza = početak iz dinamike → inače plan → inače početak ugovora.
                            <br>
                            <span class="me-1">•</span>Avans može biti <strong>%</strong> ili <strong>fiksni iznos</strong>; valuta = valuta ugovora (EUR se <strong>ne konvertuje</strong> kursom).
                            Ako nema baznog datuma, avans ne ulazi u plan.
                        </div>
                    </div>
                    @endif

                    @if($hasDateRange)
                    <!-- Vremenska skala: planirani trošak (PU) po mesecu -->
                    <div class="p-2 border-top bg-light">
                        <div class="small text-muted mb-2 px-1">
                            Po mesecu: <strong>PU</strong> = planirani trošak; <strong>Napl</strong> = stvarno naplaćeno iz PSIT; <strong>{{ \App\Services\Finance\GanttCashflowPsitService::isplKontaLabel() }}</strong> = FIN isplate/materijal po kontu (klik → stavke); <strong>Za napl.</strong> = projektovana vrednost iz ugovora investitora.
                            <span class="text-muted">Plan/real % ostaju kao pomoćne informacije.</span>
                        </div>
                        <div style="overflow-x:auto; -webkit-overflow-scrolling:touch;">
                        <div class="d-flex flex-nowrap gap-2" style="font-size: 12px; min-width: max-content;">
                            @php
                                $months = [];
                                $current = $minDate->copy()->startOfMonth();
                                while ($current <= $maxDate) {
                                    $months[] = $current->copy();
                                    $current->addMonth();
                                }
                                // Valuta za prikaz: primarno sa stavki plana (često prepisana iz odobrene ponude),
                                // pa fallback na valutu ugovora investitora, pa RSD.
                                $timelineCurrency = $ganttTimelineValuta ?? 'RSD';
                            @endphp
                            
                            @foreach($months as $month)
                                @php
                                    $monthKey = $month->format('Y-m');
                                    $mm = $ganttMonthlyMetrics[$monthKey] ?? null;
                                    $currency = $timelineCurrency;
                                    $naplDisplay = $ganttNaplacenoDisplayByMonth[$monthKey] ?? null;
                                    $naplLabel = is_array($naplDisplay) ? (string) ($naplDisplay['label'] ?? '') : '';
                                    $projektovanaNaplata = (float) (($ganttProjektovanaNaplataByMonth[$monthKey] ?? 0) ?: 0);
                                    $projNaplValuta = $ganttProjektovanaNaplataValuta ?? $currency;
                                    $isplaceno = (float) (($ganttIsplacenoByMonth[$monthKey] ?? 0) ?: 0);
                                    $planAvansEur = (float) (($ganttPlanAvansByMonthEur[$monthKey] ?? 0) ?: 0);
                                    $planAvansRsd = (float) (($ganttPlanAvansByMonthRsd[$monthKey] ?? 0) ?: 0);
                                    $planAvansDetails = $ganttPlanAvansDetailsByMonth[$monthKey] ?? [];
                                    $planAvansBody = "Avans (plan avansa po podizvođaču)\n\n"
                                        ."Šta znači: koliko para planiramo da isplatimo kao avans kom podizvođaču u ovom mesecu.\n\n"
                                        ."Kako se računa: za ugovore sa avans=true, iznos = vrednost ugovora × avans (%) / 100.\n\n"
                                        ."Koji datum određuje dospeće avansa:\n"
                                        ."• ako je osnova „zaključenje ugovora“ → datum zaključenja (ili početak ugovora),\n"
                                        ."• ako je osnova „uvođenje u posao“ (podrazumevano) → prioritet:\n"
                                        ."  1) početak radova iz dinamike,\n"
                                        ."  2) početak plana (plan.pocetak_ir),\n"
                                        ."  3) početak ugovora (ugovor.pocetak).\n\n"
                                        ."Na taj datum dodaje se broj dana iz uslova plaćanja sa ugovora.\n"
                                        ."Avans može biti procenat ili fiksni iznos; valuta = valuta ugovora (EUR se ne konvertuje kursom).\n\n"
                                        ."Izvor: ugovori podizvođača + dinamika izvođenja.";
                                    if (!empty($planAvansDetails) && $canSeeMoney) {
                                        $planAvansBody .= "\n\nPo podizvođaču u ".$month->format('M Y').":";
                                        foreach ($planAvansDetails as $row) {
                                            $srcLabel = match ($row['date_source'] ?? '') {
                                                'dinamika' => 'dinamika',
                                                'plan' => 'plan',
                                                'ugovor' => 'ugovor',
                                                'potpisivanje' => 'potpisivanje',
                                                default => '?',
                                            };
                                            $tipLabel = (($row['avans_tip'] ?? 'procenat') === 'iznos')
                                                ? 'fiksni iznos'
                                                : (number_format((float) ($row['procenat'] ?? 0), 0).'%');
                                            $planAvansBody .= "\n• ".($row['partner'] ?? '—')
                                                .": ".number_format((float) ($row['amount'] ?? 0), 0, ',', '.')
                                                ." ".($row['valuta'] ?? $currency)
                                                ." (".$tipLabel
                                                ." · dospeće ".($row['date'] ?? '—')
                                                ." = ".($row['base_date'] ?? '—')." + ".(int) ($row['payment_days'] ?? 0)." dana"
                                                ." · ".$srcLabel.")";
                                        }
                                    } elseif (empty($planAvansDetails)) {
                                        $planAvansBody .= "\n\nNema planiranih avansa u ovom mesecu.";
                                    }
                                @endphp
                                <div class="border rounded bg-white p-1"
                                     style="min-width: 190px; text-align: center; vertical-align: top;"
                                     data-month-key="{{ $monthKey }}">
                                    <strong>{{ $month->format('M Y') }}</strong>
                                    @if($mm !== null)
                                        <div class="mt-1 d-flex flex-column align-items-center gap-1" style="row-gap:4px;">
                                            <span class="badge bg-dark js-cashflow-info"
                                                  style="font-size: 9px; font-weight: 700; max-width: 100%; white-space: normal; line-height: 1.2; cursor:pointer;"
                                                  data-cf-title="PU"
                                                  data-cf-body="PU (planirani trošak po mesecu)\n\nKako se računa: za svaku PU stavku uzme se vrednost_radova i raspodeli proporcionalno broju planiranih dana te stavke koji upadaju u ovaj mesec (presek intervala početak_ir–kraj_ir sa intervalom meseca). Zatim se sabere preko svih stavki.\n\nIzvor: Plan ugovaranja (vrednost_radova + početak_ir/kraj_ir).">
                                                PU <span class="ms-1" style="font-weight: 900; font-size: 10px; line-height: 1;">i</span>
                                                @if($canSeeMoney)
                                                    @if(($mm['value_plan'] ?? 0) > 0)
                                                        {{ number_format($mm['value_plan'], 0, ',', '.') }}
                                                    @else
                                                        —
                                                    @endif
                                                @else
                                                    —
                                                @endif
                                                {{ $currency }}
                                            </span>

                                            <span class="badge bg-secondary js-cashflow-info"
                                                  style="font-size: 9px; font-weight: 600; max-width: 100%; white-space: normal; line-height: 1.2; cursor:pointer;"
                                                  data-cf-title="plan %"
                                                  data-cf-body="plan % (udeo plana u mesecu)\n\nŠta znači: koliki deo ukupnog planiranog trajanja (zbir planiranih dana svih PU stavki) pada u ovaj mesec.\n\nKako se računa: (planirani_dani_u_mesecu / ukupno_planiranih_dana) * 100.\n\nIzvor: Plan ugovaranja (početak_ir/kraj_ir).">
                                                plan {{ number_format($mm['plan_percent'], 1) }}% <span class="ms-1" style="font-weight: 900; font-size: 10px; line-height: 1;">i</span>
                                            </span>
                                            <span class="badge bg-primary js-cashflow-info"
                                                  style="font-size: 9px; font-weight: 600; max-width: 100%; white-space: normal; line-height: 1.2; cursor:pointer;"
                                                  data-cf-title="real %"
                                                  data-cf-body="real % (udeo realizacije u mesecu)\n\nŠta znači: udeo „realizovanih dana“ koji pada u ovaj mesec, ali sa istim imeniteljem kao plan % (ukupno planiranih dana).\n\nKako se računa: (realni_dani_u_mesecu / ukupno_planiranih_dana) * 100.\n\nKako se uzima realni opseg po stavci: ako postoje realni_pocetak i realni_kraj (iz potvrđene dinamike) koristi se taj interval; ako je status stavke Završeno smatra se da je realizovano ceo plan (početak_ir–kraj_ir); inače se računa od početak_ir do min(kraj_ir, danas).\n\nIzvor: Dinamika (realni datumi) + status stavke plana.">
                                                real {{ number_format($mm['real_percent'], 1) }}% <span class="ms-1" style="font-weight: 900; font-size: 10px; line-height: 1;">i</span>
                                            </span>

                                            <span class="badge bg-success js-cashflow-info"
                                                  style="font-size: 9px; font-weight: 700; max-width: 100%; white-space: normal; line-height: 1.2; cursor:pointer;"
                                                  data-cf-title="Napl"
                                                  data-cf-body="Napl (naplaćeno od investitora — PSIT)\n\nŠta znači: zbir potražuje (stvarno naplaćeno) od investitora u ovom mesecu.\n\nKako se računa: PSIT stavke knjiženja na kontima 2040 (potraživanja) i 4300 (primljeni avansi) — sabira se kolona potražuje po valuti dokumenta.\n\nPrioritet filtera: 1) analitika vrste projekat po nazivu/zavodnom broju (i varijantama FENIKSBUS / FENIKS BUS), 2) fallback preko investitora sa ugovora i OJ projekta.\n\nIzvor: fk_nk_stavka_naloga_za_knjizenje (+ nalog, konto, partner, analitika, OJ). Cash flow „Priliv (naplata)” = zbir kolone Napl (RSD ekv.).">
                                                Napl
                                                @if($canSeeMoney)
                                                    {{ $naplLabel !== '' ? $naplLabel : '—' }}
                                                @else
                                                    —
                                                @endif
                                                <span class="ms-1" style="font-weight: 900; font-size: 10px; line-height: 1;">i</span>
                                            </span>

                                            <span class="badge bg-info text-dark js-cashflow-info"
                                                  style="font-size: 9px; font-weight: 700; max-width: 100%; white-space: normal; line-height: 1.2; cursor:pointer;"
                                                  data-cf-title="Za napl."
                                                  data-cf-body="Za napl. (projektovana vrednost za naplatu)\n\nŠta znači: koliki deo ugovorene vrednosti sa investitorom pada u ovaj mesec.\n\nKako se računa: vrednost_ugovora sa ugovora investitora × (dani ugovora u mesecu / ukupno dana ugovora).\n\nIzvor: ugovor investitora (pocetak, kraj, vrednost_ugovora). Sekcija „Projektovana vrednost za naplatu” = zbir kolone Za napl.">
                                                Za napl. <span class="ms-1" style="font-weight: 900; font-size: 10px; line-height: 1;">i</span>
                                                @if($canSeeMoney)
                                                    {{ $projektovanaNaplata > 0 ? number_format($projektovanaNaplata, 0, ',', '.') : '—' }}
                                                @else
                                                    —
                                                @endif
                                                {{ $projNaplValuta }}
                                            </span>

                                            @foreach(\App\Services\Finance\GanttCashflowPsitService::isplKontoGroupDefinitions() as $isplGroupKey => $isplGroupDef)
                                                @php
                                                    $isplGroupMonth = (float) (($ganttIsplacenoByMonthByGroup[$isplGroupKey][$monthKey] ?? 0) ?: 0);
                                                @endphp
                                                <span class="badge bg-warning text-dark js-ispl-open"
                                                      style="font-size: 9px; font-weight: 700; max-width: 100%; white-space: normal; line-height: 1.2; cursor:pointer;"
                                                      data-month-key="{{ $monthKey }}"
                                                      data-konto-grupa="{{ $isplGroupKey }}"
                                                      title="Klikni za FIN stavke — konto {{ $isplGroupKey }} u ovom mesecu">
                                                    {{ $isplGroupKey }}
                                                    @if($canSeeMoney)
                                                        {{ $isplGroupMonth > 0 ? number_format($isplGroupMonth, 0, ',', '.') : '—' }}
                                                    @else
                                                        —
                                                    @endif
                                                    RSD
                                                </span>
                                            @endforeach

                                            <span class="badge bg-danger js-cashflow-info js-gantt-avans-badge"
                                                  style="font-size: 9px; font-weight: 700; max-width: 100%; white-space: normal; line-height: 1.2; cursor:pointer;"
                                                  data-cf-title="Avans — {{ $month->format('M Y') }}"
                                                  data-cf-body="{{ e($planAvansBody) }}"
                                                  data-avans-eur="{{ $planAvansEur }}"
                                                  data-avans-rsd="{{ $planAvansRsd }}">
                                                Avans <span class="ms-1" style="font-weight: 900; font-size: 10px; line-height: 1;">i</span>
                                                @if($canSeeMoney)
                                                    <span class="js-gantt-avans-badge-val">{{ ($planAvansEur + $planAvansRsd) > 0 ? number_format($planAvansEur, 0, ',', '.') : '—' }}</span>
                                                @else
                                                    —
                                                @endif
                                                EUR
                                            </span>
                                            @if($canSeeMoney && !empty($planAvansDetails))
                                                @php
                                                    $planAvansPartnersShort = collect($planAvansDetails)
                                                        ->pluck('partner')
                                                        ->filter()
                                                        ->unique()
                                                        ->implode(', ');
                                                @endphp
                                                <div class="small text-muted text-center"
                                                     style="max-width: 170px; line-height: 1.15;"
                                                     title="{{ $planAvansPartnersShort }}">
                                                    Koop: {{ \Illuminate\Support\Str::limit($planAvansPartnersShort, 48) }}
                                                </div>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                        </div>
                    </div>
                    @elseif($canSeeMoney)
                    <div class="p-3 border-top bg-white">
                        <div class="alert alert-light border mb-0 small text-muted">
                            Mesečni cash flow i raspodela po mesecima nisu prikazani jer projekat nema definisan period (ugovor investitora / plan). Zbirni finansijski KPI iznad i dalje važe.
                        </div>
                    </div>
                    @endif
                </div>
            </div>
            @endif

            @if($hasPlanTimeline)
            <!-- Legenda -->
            <div class="card mt-4">
                <div class="card-body">
                    <h6 class="mb-3"><strong>Legenda:</strong></h6>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <div class="d-flex align-items-center">
                                <div style="width: 50px; height: 24px; background: linear-gradient(135deg, #2196F3 25%, transparent 25%, transparent 50%, #2196F3 50%, #2196F3 75%, transparent 75%, transparent); background-size: 10px 10px; border: 2px solid #2196F3; border-radius: 3px; margin-right: 10px;"></div>
                                <span><strong>📋 Ugovorena bazna linija</strong><br><small class="text-muted">Planirani datumi iz ugovora sa investitorom</small></span>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="d-flex align-items-center">
                                <div style="width: 50px; height: 24px; background: linear-gradient(135deg, #e3f2fd 25%, transparent 25%, transparent 50%, #e3f2fd 50%, #e3f2fd 75%, transparent 75%, transparent); background-size: 10px 10px; border: 2px dashed #2196F3; border-radius: 3px; margin-right: 10px;"></div>
                                <span><strong>📋 PLANIRANO</strong><br><small class="text-muted">Planirani datumi iz poslednje importovane dinamike</small></span>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="d-flex align-items-center">
                                <div style="width: 50px; height: 24px; background: #007bff; border: 2px solid #007bff; border-radius: 3px; margin-right: 10px;"></div>
                                <span><strong>✅ REALNO</strong><br><small class="text-muted">Stvarni datumi izvođenja radova</small></span>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="d-flex align-items-center">
                                <div style="width: 50px; height: 8px; background: #e0e0e0; border-radius: 3px; margin-right: 10px; position: relative;">
                                    <div style="width: 60%; height: 100%; background: linear-gradient(90deg, #28a745, #20c997); border-radius: 3px;"></div>
                                </div>
                                <span><strong>Traka vremena</strong><br><small class="text-muted">Procenat u odnosu na planirano trajanje stavke (početak–kraj) i današnji datum. Zelena dok su pozicije predmera zatvorene količinama. <strong>Crvena</strong> dok zatvoreno nije jednako ukupnom broju pozicija. Status <strong>Završeno</strong> i dalje puni 100% širine.</small></span>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="d-flex align-items-center">
                                <div style="width: 50px; height: 11px; background: #e8f5e9; border: 1px solid #198754; border-radius: 3px; margin-right: 10px; position: relative; overflow: hidden;">
                                    <div style="width: 45%; height: 100%; background: #198754;"></div>
                                </div>
                                <span><strong>Kontrola količine</strong><br><small class="text-muted">Iznad vremenskog roka: zatvorene pozicije kroz ukupno. Zeleno kad su sve zatvorene. <strong>Crveno</strong> dok neka pozicija nije zatvorena količinom. Narandžasto je višak na već zatvorenim pozicijama.</small></span>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="d-flex align-items-center">
                                <div style="width: 50px; height: 2px; background: #dc3545; margin-right: 10px;"></div>
                                <span><strong>Linija odstupanja</strong><br><small class="text-muted">Pokazuje razliku između planiranog i realnog</small></span>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="d-flex align-items-center">
                                <div style="width: 50px; height: 18px; margin-right: 10px; position: relative;">
                                    <div style="position:absolute; left:0; width:55%; height:100%; background: rgba(108,117,125,0.18); border:1px dashed #6c757d; border-radius:3px;"></div>
                                    <div style="position:absolute; left:35%; width:55%; height:100%; background: rgba(255,193,7,0.35); border:1px solid #ff9800; border-radius:3px;"></div>
                                </div>
                                <span><strong>Pomeranje datuma</strong><br><small class="text-muted">Siva PRE traka = stari datumi; narandžasta POMERENO = novi datumi nakon pomeranja na dinamici</small></span>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-success">-5d</span>
                                <span class="badge bg-danger">+3d</span>
                                <span><small class="text-muted">Odstupanje u danima<br>(negativno = ranije, pozitivno = kasnije)</small></span>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="badge bg-secondary">plan</span>
                                <span class="badge bg-primary">real</span>
                                <span><small class="text-muted">Ispod skale: planirani %, realan % izvedenog, iznos PU (proporcionalno planu).</small></span>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="badge bg-dark">PU 120.000 RSD</span>
                                <span><small class="text-muted"><strong>PU</strong> = planirani trošak po mesecu iz <strong>vrednost_radova</strong> sa stavke plana ugovaranja, raspoređen proporcionalno broju planiranih dana stavke u tom mesecu.</small></span>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="badge bg-danger">Avans 12.500 EUR</span>
                                <span><small class="text-muted"><strong>Avans</strong> = planirani avans po podizvođaču, u valuti ugovora. EUR se ne konvertuje kursom. Mesec = dospeće avansa.</small></span>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="badge bg-secondary">plan 18.5%</span>
                                <span class="badge bg-primary">real 12.0%</span>
                                <span><small class="text-muted"><strong>plan %</strong> = udeo planiranih dana u mesecu; <strong>real %</strong> = udeo izvedenih dana (realni datumi / završeno / do danas).</small></span>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="badge bg-light text-dark">P: +3d</span>
                                <span class="badge bg-light text-dark">K: -2d</span>
                                <span><small class="text-muted">U listi ispod: odstupanje <strong>REALNO - PLAN</strong> u danima (plus = kasnije, minus = ranije).</small></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Ukupna ugovorena vrednost podizvođača -->
            @php
                $totalUgovoreno = $planItems->sum(function($it) { return optional($it->poslednjiUgovorPodizvodjac)->vrednost ?? 0; });
                $currency = $ugovor?->valuta ?? 'RSD';
            @endphp
            <div class="card mt-3 mb-4">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <strong>Ukupna ugovorena vrednost podizvođača:</strong>
                    </div>
                    <div>
                        @if($canSeeMoney)
                            @if($totalUgovoreno > 0)
                                <strong style="font-size:1.05rem;">{{ number_format($totalUgovoreno, 2, ',', '.') }} {{ $currency }}</strong>
                            @else
                                <span class="text-muted">nije unesen ugovor</span>
                            @endif
                        @else
                            <span class="text-muted">-</span>
                        @endif
                    </div>
                </div>
            </div>
            
            <!-- Napomene -->
            <div class="alert alert-warning mt-4">
                <h6><i class="bi bi-info-circle"></i> <strong>Napomene:</strong></h6>
                <ul class="mb-0">
                    <li><strong>PLANIRANO:</strong> Prikazuje datume iz poslednje importovane Excel dinamike izvođenja</li>
                    <li><strong>REALNO:</strong> Prikazuje stvarne datume izvođenja radova (realni_pocetak i realni_kraj)</li>
                    <li><strong>Odstupanje:</strong> Prikazuje se u koloni "Trajanje" i kao crvena linija na gantogramu</li>
                    <li><strong>Napredak (zelena traka / kolona):</strong> procenat po vremenu u odnosu na planirano trajanje stavke i današnji datum; status <strong>Završeno</strong> ⇒ 100%.</li>
                    <li><strong>Kontrola količine (zelena linija iznad roka):</strong> planirana količina sa vezane stavke predmera/dinamike (kategorija + opis/napomena) za tog podizvođača. Popuna = količina uneta iz građevinske knjige.</li>
                    <li><strong>Ispod meseci:</strong> <strong>plan</strong> = udeo planiranih dana u mesecu; <strong>real</strong> = udeo izvedenog (realni interval / završeno / napredak do danas); <strong>PU</strong> = <strong>vrednost_radova</strong> sa stavki plana raspoređena po mesecu. Iznad meseci: zbir ugovora PU i zbir uračunatog ka investitoru.</li>
                    <li><strong>Ugovoreno · van dinamike:</strong> stavke sa ugovorom koje nisu na dinamici izvođenja (npr. Ostale usluge). Linija koristi datume sa ugovora podizvođača, a ako fale — raspon projekta. Status je Ugovoreno; kategorije se prikazuju uz naziv grupe.</li>
                </ul>
            </div>

            <!-- Odstupanja plana (PU) vs REALNO -->
            <div class="card mt-4">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0">Odstupanja plana (stavka PU) u odnosu na REALNO</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Aktivnost</th>
                                    <th>Status</th>
                                    <th>Plan (PU)</th>
                                    <th>REALNO</th>
                                    <th>Odstupanje (dana)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($planItems as $item)
                                    @php
                                        $planPocetak = \Carbon\Carbon::parse($item->pocetak_ir);
                                        $planKraj = \Carbon\Carbon::parse($item->kraj_ir);

                                        $status = strtolower(trim((string)($item->status ?? '')));

                                        $hasRealDates = is_array($item->realna_verzija ?? null)
                                            && !empty($item->realna_verzija['realni_pocetak'])
                                            && !empty($item->realna_verzija['realni_kraj']);

                                        $realPocetak = null;
                                        $realKraj = null;
                                        if ($hasRealDates) {
                                            $realPocetak = \Carbon\Carbon::parse($item->realna_verzija['realni_pocetak']);
                                            $realKraj = \Carbon\Carbon::parse($item->realna_verzija['realni_kraj']);
                                        } elseif ($status === 'zavrseno') {
                                            // završeno bez real datuma: tretiraj kao po planu radi prikaza
                                            $realPocetak = $planPocetak->copy();
                                            $realKraj = $planKraj->copy();
                                        }

                                        $devP = null;
                                        $devK = null;
                                        if ($realPocetak && $realKraj) {
                                            $devP = $realPocetak->diffInDays($planPocetak, false);
                                            $devK = $realKraj->diffInDays($planKraj, false);
                                        }
                                    @endphp
                                    <tr style="color: #333;">
                                        <td>
                                            <strong style="color: #333;">{{ $item->grupaRadova->naziv ?? 'N/A' }}</strong>
                                        </td>
                                        <td>
                                            <span class="text-muted">{{ $item->status ?? '—' }}</span>
                                        </td>
                                        <td>
                                            <small style="color: #555;">{{ $planPocetak->format('d.m.Y') }} - {{ $planKraj->format('d.m.Y') }}</small>
                                        </td>
                                        <td>
                                            @if($realPocetak && $realKraj)
                                                <small style="color: #555;">
                                                    {{ $realPocetak->format('d.m.Y') }} - {{ $realKraj->format('d.m.Y') }}
                                                    @if(!$hasRealDates && $status === 'zavrseno')
                                                        <span class="text-muted">(bez real datuma)</span>
                                                    @endif
                                                </small>
                                            @else
                                                <span style="color: #999;">—</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if($devP !== null && $devK !== null)
                                                <small>
                                                    P: <span>{{ $devP > 0 ? '+' : '' }}{{ $devP }}d</span>
                                                    K: <span>{{ $devK > 0 ? '+' : '' }}{{ $devK }}d</span>
                                                </small>
                                            @else
                                                <span style="color: #999;">-</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-3">
                        <small style="color: #555;">
                            <strong style="color: #333;">Napomena:</strong>
                            Odstupanje je računato kao razlika (REALNO − PLAN) u danima; pozitivno = kasnije, negativno = ranije.
                        </small>
                    </div>
                </div>
            </div>
        @endif

        @if(auth()->check() && auth()->user()->hasAnyRole(['admin', 'superadmin']))
            <div class="alert alert-secondary mt-4 mb-2 border">
                <h6 class="mb-2"><i class="bi bi-shield-lock"></i> <strong>Admin — situacije i građevinska knjiga</strong></h6>
                <p class="small mb-2 mb-md-3">
                    Klik na <strong>ime kooperanta</strong> otvara modal:
                    (1) <strong>Isplaćeno iz PSIT</strong> — knjiženja odliva (konta 53*/51*) na analitici projekta, filtrirano po nazivu partnera;
                    (2) situacije sa portala (plaćeno = <code>datum_naplate</code>);
                    (3) količine građevinske knjige (ručni unos u <code>ugovor_gk_kolicinas</code>).
                    OCR / sken listova još nije uključen.
                </p>
                <div class="small mb-1"><strong>Sledeći koraci u planu:</strong></div>
                <ol class="small mb-0 ps-3">
                    <li>Pokrenuti migraciju tabele <code>ugovor_gk_kolicinas</code> na okruženju gde baza radi.</li>
                    <li>Povezati skenirane listove građevinske knjige (Drive / dokumentacija 6.03) sa ugovorom / plan stavkom.</li>
                    <li>OCR / import količina iz listova GK u iste redove (<code>izvor = sken</code>), umesto samo ručnog unosa.</li>
                    <li>Po potrebi: uskladiti „isplaćeno“ sa PSIT / knjigovodstvom ako <code>datum_naplate</code> nije dovoljan signal.</li>
                </ol>
            </div>
        @endif
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    // Inicijalizuj tooltips
    document.addEventListener('DOMContentLoaded', function() {
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });

        document.querySelectorAll('.js-gantt-grupa-toggle').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                var groupId = this.getAttribute('data-gantt-grupa');
                if (!groupId) return;
                var expanded = this.getAttribute('aria-expanded') !== 'false';
                var next = !expanded;
                this.setAttribute('aria-expanded', next ? 'true' : 'false');
                this.textContent = next ? '▼' : '▶';
                document.querySelectorAll('.gantt-grupa-child[data-gantt-grupa="' + groupId + '"]').forEach(function (row) {
                    row.classList.toggle('d-none', !next);
                });
            });
        });

        // Odstupanje modal fill
        function setText(id, v) {
            const el = document.getElementById(id);
            if (!el) return;
            el.textContent = (v === null || v === undefined || String(v).trim() === '') ? '—' : String(v);
        }

        function escapeOdstHtml(s) {
            return String(s ?? '').replace(/[&<>"']/g, function (ch) {
                return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
            });
        }

        function ganttPeerLinks(list) {
            if (!Array.isArray(list) || !list.length) return '';
            return list.map(function (p) {
                const label = escapeOdstHtml(p.label || '');
                if (p.plan_id) {
                    return '<a href="#gantt-plan-' + p.plan_id + '" class="js-gantt-plan-link">' + label + '</a>';
                }
                return label;
            }).join(' · ');
        }

        function focusGanttPlan(planId) {
            const row = document.getElementById('gantt-plan-' + planId);
            if (!row) return;
            if (row.classList.contains('gantt-grupa-child')) {
                const gid = row.getAttribute('data-gantt-grupa');
                const toggle = document.querySelector('.js-gantt-grupa-toggle[data-gantt-grupa="' + gid + '"]');
                if (toggle && toggle.getAttribute('aria-expanded') === 'false') {
                    toggle.click();
                }
            }
            document.querySelectorAll('tr.gantt-plan-highlight').forEach(function (el) {
                el.classList.remove('gantt-plan-highlight');
            });
            row.classList.add('gantt-plan-highlight');
            row.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }

        document.querySelectorAll('.js-odstupanje-open').forEach(function (el) {
            el.addEventListener('click', function () {
                setText('odst_plan_naziv', this.getAttribute('data-plan-naziv'));
                const op = this.getAttribute('data-odstupanje-poc');
                const ok = this.getAttribute('data-odstupanje-kraj');
                setText('odst_poc', (op !== null && op !== '' ? ((Number(op) > 0 ? '+' : '') + op + 'd') : '—'));
                setText('odst_kraj', (ok !== null && ok !== '' ? ((Number(ok) > 0 ? '+' : '') + ok + 'd') : '—'));
                setText('odst_ver', this.getAttribute('data-src-ver'));
                const rawLabel = (this.getAttribute('data-src-label') || '').trim().toLowerCase();
                const labelMap = { stop: 'STOP', kriticna: 'Kritična', pomereno: 'Pomereno', visak: 'Višak količine' };
                setText('odst_label', labelMap[rawLabel] || this.getAttribute('data-src-label'));
                setText('odst_napomena', this.getAttribute('data-src-napomena'));

                const spi = this.getAttribute('data-src-plan-id');
                const spn = this.getAttribute('data-src-plan-naziv');
                if (spi || spn) {
                    const labelOn = `${spi ? ('#' + spi) : ''}${(spi && spn) ? ' — ' : ''}${spn ?? ''}`;
                    setText('odst_src_plan', labelOn);
                } else {
                    setText('odst_src_plan', '—');
                }

                const wrap = document.getElementById('odst_opis_wrap');
                const box = document.getElementById('odst_opis');
                const startDev = (op !== null && op !== '') ? Number(op) : 0;
                const tr = this.closest('tr');
                if (wrap && box && startDev !== 0) {
                    let preds = [];
                    let succs = [];
                    try { preds = JSON.parse(tr?.getAttribute('data-prethodne') || '[]'); } catch (e) { preds = []; }
                    try { succs = JSON.parse(tr?.getAttribute('data-nasledne') || '[]'); } catch (e) { succs = []; }
                    const parts = ['Odstupanje na početku: ' + ((startDev > 0 ? '+' : '') + startDev + 'd') + '.'];
                    const predHtml = ganttPeerLinks(preds);
                    const succHtml = ganttPeerLinks(succs);
                    if (predHtml) parts.push('Prethodne aktivnosti: ' + predHtml + '.');
                    if (succHtml) parts.push('Nasledne aktivnosti: ' + succHtml + '.');
                    box.innerHTML = parts.join(' ');
                    wrap.style.display = '';
                } else if (wrap) {
                    wrap.style.display = 'none';
                }

                const visakWrap = document.getElementById('odst_visak_wrap');
                const visakBox = document.getElementById('odst_visak');
                let visakNotes = [];
                try { visakNotes = JSON.parse(tr?.getAttribute('data-kolicina-napomene') || '[]'); } catch (e) { visakNotes = []; }
                if (!Array.isArray(visakNotes)) visakNotes = [];
                visakNotes = visakNotes.map(function (n) { return String(n || '').trim(); }).filter(Boolean);
                if (visakWrap && visakBox && visakNotes.length) {
                    visakBox.textContent = visakNotes.join('\n');
                    visakWrap.style.display = '';
                } else if (visakWrap) {
                    visakWrap.style.display = 'none';
                }
            });
        });

        document.addEventListener('click', function (e) {
            const a = e.target.closest('a.js-gantt-plan-link');
            if (!a) return;
            const href = a.getAttribute('href') || '';
            const m = href.match(/gantt-plan-(\d+)/);
            if (!m) return;
            e.preventDefault();
            const modalEl = document.getElementById('odstupanjeModal');
            if (modalEl && typeof bootstrap !== 'undefined') {
                const inst = bootstrap.Modal.getInstance(modalEl);
                if (inst) inst.hide();
            }
            focusGanttPlan(m[1]);
            if (history.replaceState) {
                history.replaceState(null, '', '#gantt-plan-' + m[1]);
            }
        });

        const hashMatch = String(location.hash || '').match(/^#gantt-plan-(\d+)$/);
        if (hashMatch) {
            setTimeout(function () { focusGanttPlan(hashMatch[1]); }, 200);
        }

        // Ulazne situacije + PSIT isplate + GK količine modal
        (function initGanttUgovorSituacijeModal() {
            const sitMap = window.__ganttSituacijeByUgovorId || {};
            const gkMap = window.__ganttGkKolicinaByUgovorId || {};
            const monthCols = Array.isArray(window.__ganttGkMeseci) ? window.__ganttGkMeseci : [];
            const isplRowsAll = Array.isArray(window.__ganttIsplDetailRows) ? window.__ganttIsplDetailRows : [];
            const destroyBase = String(window.__ganttGkDestroyBase || '').replace(/\/$/, '');
            const canEnterGk = !!window.__ganttCanEnterGk;
            let currentStavke = [];
            let currentFilter = 'all';
            let currentGkUgovorId = '';
            let currentGkRowId = '';
            function csrfToken() {
                const fromForm = document.querySelector('#ganttGkCsrfForm input[name="_token"]')?.value || '';
                const fromMeta = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                return String(fromForm || fromMeta || '').trim();
            }

            function csrfHeaders() {
                const token = csrfToken();
                const headers = {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                };
                if (token) {
                    headers['X-CSRF-TOKEN'] = token;
                }
                const cookie = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
                if (cookie && cookie[1]) {
                    try {
                        headers['X-XSRF-TOKEN'] = decodeURIComponent(cookie[1]);
                    } catch (e) {
                        headers['X-XSRF-TOKEN'] = cookie[1];
                    }
                }
                return headers;
            }

            function withCsrf(fd) {
                const token = csrfToken();
                if (token) {
                    fd.append('_token', token);
                }
                return fd;
            }

            function httpErrorMessage(res, data) {
                if (res && res.status === 419) {
                    return 'Sesija je istekla. Osveži stranicu (F5) pa pokušaj ponovo.';
                }
                const msg = data && data.message ? String(data.message) : '';
                if (/csrf token mismatch/i.test(msg) || /page expired/i.test(msg)) {
                    return 'Sesija je istekla. Osveži stranicu (F5) pa pokušaj ponovo.';
                }
                return msg || ('Greška HTTP ' + (res ? res.status : ''));
            }

            function esc(s) {
                return String(s ?? '')
                    .replaceAll('&', '&amp;')
                    .replaceAll('<', '&lt;')
                    .replaceAll('>', '&gt;')
                    .replaceAll('"', '&quot;');
            }

            function normPartner(s) {
                return String(s || '').toLowerCase().trim().replace(/\./g, '').replace(/\s+/g, ' ');
            }

            function parseAliases(btn) {
                let aliases = [];
                try {
                    const raw = btn.getAttribute('data-partner-aliases');
                    if (raw) aliases = JSON.parse(raw);
                } catch (e) {}
                const partner = btn.getAttribute('data-partner') || '';
                if (partner) aliases.push(partner);
                return Array.from(new Set(aliases.map(function (a) { return String(a || '').trim(); }).filter(Boolean)));
            }

            function partnerMatches(rowPartner, aliases) {
                const rp = normPartner(rowPartner);
                if (!rp) return false;
                return aliases.some(function (a) {
                    const na = normPartner(a);
                    if (!na) return false;
                    return rp === na || rp.indexOf(na) !== -1 || na.indexOf(rp) !== -1;
                });
            }

            function fmtMoney(n) {
                const val = Number(n);
                if (Number.isNaN(val)) return '—';
                try {
                    return new Intl.NumberFormat('sr-RS', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(val);
                } catch (e) {
                    return val.toFixed(2);
                }
            }

            function fmtDateIso(iso) {
                if (!iso) return '—';
                const parts = String(iso).split('-');
                if (parts.length !== 3) return esc(iso);
                return esc(parts[2] + '.' + parts[1] + '.' + parts[0]);
            }

            function renderSituacije() {
                const tbody = document.getElementById('ganttSitModalBody');
                if (!tbody) return;
                const canMoney = !!window.__ganttCanSeeMoney;
                const colSpan = canMoney ? 7 : 4;
                const rows = currentFilter === 'paid'
                    ? currentStavke.filter(function (s) { return !!s.placeno; })
                    : currentStavke;
                if (!rows.length) {
                    tbody.innerHTML = '<tr><td colspan="' + colSpan + '" class="text-muted">Nema situacija na portalu za ovaj ugovor.</td></tr>';
                    return;
                }
                tbody.innerHTML = rows.map(function (s) {
                    const status = s.placeno
                        ? '<span class="badge bg-success">Isplaćena</span>'
                        : '<span class="badge bg-secondary">Nije isplaćena</span>';
                    const tip = esc(s.tip || '—');
                    const broj = esc((s.bar && String(s.bar).trim()) ? s.bar : (s.naziv || ('#' + s.id)));
                    if (!canMoney) {
                        return '<tr>'
                            + '<td>' + broj + '</td>'
                            + '<td>' + tip + '</td>'
                            + '<td>' + esc(s.datum || '—') + '</td>'
                            + '<td>' + status + '</td>'
                            + '</tr>';
                    }
                    const naziv = s.url
                        ? ('<a href="' + esc(s.url) + '" target="_blank" rel="noopener">' + esc(s.naziv || ('#' + s.id)) + '</a>')
                        : esc(s.naziv || ('#' + s.id));
                    return '<tr>'
                        + '<td>' + broj + '</td>'
                        + '<td>' + tip + '</td>'
                        + '<td>' + naziv + '</td>'
                        + '<td>' + esc(s.datum || '—') + '</td>'
                        + '<td>' + esc(s.datum_naplate || '—') + '</td>'
                        + '<td class="text-end">' + esc(s.vrednost_fmt || '—') + ' ' + esc(s.valuta || '') + '</td>'
                        + '<td>' + status + '</td>'
                        + '</tr>';
                }).join('');
            }

            function renderPsit(aliases) {
                const tbody = document.getElementById('ganttPsitModalBody');
                const hint = document.getElementById('ganttPsitEmptyHint');
                const totalEl = document.getElementById('ganttPsitModalTotal');
                if (!tbody) return;
                const rows = isplRowsAll.filter(function (r) {
                    return partnerMatches(r.partner, aliases);
                }).slice().sort(function (a, b) {
                    return String(b.datum || '').localeCompare(String(a.datum || ''));
                });
                if (hint) hint.style.display = rows.length ? 'none' : '';
                if (totalEl) {
                    const sum = rows.reduce(function (acc, r) { return acc + Number(r.iznos_rsd || 0); }, 0);
                    totalEl.textContent = rows.length ? (fmtMoney(sum) + ' RSD') : '—';
                }
                if (!rows.length) {
                    tbody.innerHTML = '<tr><td colspan="6" class="text-muted">Nema PSIT knjiženja odliva za ovog kooperanta na analitici projekta.</td></tr>';
                    return;
                }
                tbody.innerHTML = rows.map(function (r) {
                    const konto = esc(r.konto_broj || '—')
                        + (r.konto_grupa_label ? (' <span class="text-muted small">(' + esc(r.konto_grupa_label) + ')</span>') : '');
                    return '<tr>'
                        + '<td>' + fmtDateIso(r.datum) + '</td>'
                        + '<td>' + esc(r.broj_naloga || '—') + '</td>'
                        + '<td>' + konto + '</td>'
                        + '<td>' + esc(r.opis || '—')
                        + (r.analitika && r.analitika !== '—' ? ('<div class="small text-muted">' + esc(r.analitika) + '</div>') : '')
                        + '</td>'
                        + '<td class="text-end">' + fmtMoney(r.iznos) + ' ' + esc(r.valuta || '') + '</td>'
                        + '<td class="text-end">' + fmtMoney(r.iznos_rsd) + '</td>'
                        + '</tr>';
                }).join('');
            }

            function fmtQty(n) {
                const val = Number(n);
                if (Number.isNaN(val)) return '—';
                try {
                    return new Intl.NumberFormat('sr-RS', { minimumFractionDigits: 3, maximumFractionDigits: 3 }).format(val);
                } catch (e) {
                    return String(val);
                }
            }

            function monthLabel(ym) {
                const names = {
                    '01': 'januar', '02': 'februar', '03': 'mart', '04': 'april',
                    '05': 'maj', '06': 'jun', '07': 'jul', '08': 'avgust',
                    '09': 'septembar', '10': 'oktobar', '11': 'novembar', '12': 'decembar'
                };
                const parts = String(ym || '').split('-');
                if (parts.length !== 2) return String(ym || '—');
                return (names[parts[1]] || parts[1]) + ' ' + parts[0] + '.';
            }

            function monthsForRow(row) {
                const seen = {};
                const list = [];
                monthCols.forEach(function (m) {
                    const v = m && m.value ? String(m.value) : '';
                    if (!v || seen[v]) return;
                    seen[v] = true;
                    list.push({ value: v, label: m.label || monthLabel(v) });
                });
                Object.keys((row && row.realizacije) || {}).forEach(function (ym) {
                    if (!/^\d{4}-(0[1-9]|1[0-2])$/.test(ym) || seen[ym]) return;
                    seen[ym] = true;
                    list.push({ value: ym, label: monthLabel(ym) });
                });
                list.sort(function (a, b) { return String(a.value).localeCompare(String(b.value)); });
                return list;
            }

            function realQty(row, mesec) {
                const map = row && row.realizacije ? row.realizacije : {};
                const v = map[mesec] ?? map[String(mesec)];
                if (v === null || v === undefined || v === '') return '';
                return v;
            }

            function ponudaFor(ugovorId) {
                const map = window.__ganttOdobrenaPonudaByUgovorId || {};
                if (!ugovorId) return { has_file: false, kind: 'none' };
                return map[ugovorId] || map[String(ugovorId)] || { has_file: false, kind: 'none' };
            }

            function applyPonudaMeta(ugovorId, ponuda, reason) {
                if (!ugovorId) return;
                const map = window.__ganttOdobrenaPonudaByUgovorId = window.__ganttOdobrenaPonudaByUgovorId || {};
                const prev = ponudaFor(ugovorId);
                const next = Object.assign({}, prev, ponuda || {});
                next.reason = reason || null;
                if (ponuda) {
                    next.has_file = !!(ponuda.filename || ponuda.url || ponuda.google_file_id || prev.has_file);
                }
                map[ugovorId] = next;
                map[String(ugovorId)] = next;
                renderPonudaBox(ugovorId);
            }

            function renderPonudaBox(ugovorId) {
                const box = document.getElementById('ganttGkPonudaBox');
                if (!box) return;
                if (!ugovorId) {
                    box.innerHTML = '';
                    box.className = 'small mb-2';
                    return;
                }
                const p = ponudaFor(ugovorId);
                const pageUrl = window.__ganttOdobrenaPonudaPageUrl || '';
                const kind = p.kind || (p.has_file ? 'unknown' : 'none');
                const reason = p.reason || '';
                const name = p.filename || 'odobrena ponuda';
                const fileLink = p.url
                    ? ('<a href="' + esc(p.url) + '" target="_blank" rel="noopener">' + esc(name) + '</a>')
                    : esc(name);
                const pageLink = pageUrl
                    ? (' <a href="' + esc(pageUrl) + '" target="_blank" rel="noopener">Otvori stranicu odobrene ponude</a>')
                    : '';

                let cls = 'alert alert-light border py-2 px-3 mb-2';
                let body = '';
                if (!p.has_file || kind === 'none' || reason === 'missing') {
                    cls = 'alert alert-warning py-2 px-3 mb-2';
                    body = '<strong>Nema odobrene ponude</strong> za ovog kooperanta. Dodaj Excel (.xlsx) ili PDF na planu podugovaranja.' + pageLink;
                } else if (reason === 'corrupt') {
                    cls = 'alert alert-danger py-2 px-3 mb-2';
                    body = '<strong>Excel je oštećen</strong> ili se ne može otvoriti: ' + fileLink + '.' + pageLink;
                } else if (reason === 'empty') {
                    cls = 'alert alert-warning py-2 px-3 mb-2';
                    body = '<strong>Fajl je pronađen</strong> (' + fileLink + '), ali nema stavki sa količinom.' + pageLink;
                } else if (reason === 'not_excel' || kind === 'pdf') {
                    cls = 'alert alert-info py-2 px-3 mb-2';
                    body = '<strong>Odobrena ponuda je PDF:</strong> ' + fileLink
                        + '. Klikni <em>Uvezi iz odobrene ponude</em> — automatski čita PDF (Document AI), ili koristi <em>Napravi tabelu pozicija</em>.'
                        + pageLink;
                } else if (kind === 'excel') {
                    cls = 'alert alert-success py-2 px-3 mb-2';
                    body = '<strong>Odobrena ponuda:</strong> ' + fileLink
                        + ' <span class="text-muted">(Excel, spreman za uvoz)</span>' + pageLink;
                } else {
                    cls = 'alert alert-info py-2 px-3 mb-2';
                    body = '<strong>Odobrena ponuda:</strong> ' + fileLink
                        + '. Excel → Uvezi iz Excela; PDF → Napravi tabelu pozicija.' + pageLink;
                }
                box.className = cls;
                box.innerHTML = body;
            }

            function katCell(r) {
                const label = String(r.kat_label || '').trim();
                const deep = !!(r.pozicija_radova_id || r.podpozicija_radova_id);
                const linked = !!(r.grupa_radova_id || r.vrsta_radova_id || deep);
                const shown = label.length > 60 ? (label.slice(0, 57) + '…') : label;
                if (deep && label) {
                    return '<span class="badge bg-success" title="' + esc(label) + '">' + esc(shown) + '</span>';
                }
                if (linked && label) {
                    return '<span class="badge bg-info text-dark" title="Kategorija sa liste ponuda / stavke plana">'
                        + esc(shown) + '</span>';
                }
                return '<span class="text-muted small">sa liste kad se učitaju Excel pozicije</span>';
            }

            function gkStatusBadges(r) {
                let html = '';
                if (r.zatvorena) {
                    html += '<span class="badge bg-secondary ms-1">Zatvorena</span>';
                }
                if (r.visak_over_20) {
                    html += '<span class="badge bg-danger ms-1" title="Realizovano više od 20% iznad odobrene količine">Višak &gt;20%</span>';
                } else if (r.visak) {
                    html += '<span class="badge bg-warning text-dark ms-1" title="Realizovano više od odobrene količine">Višak</span>';
                }
                return html;
            }

            function gkZatvoriBtn(r) {
                if (!canEnterGk) return '';
                const closed = !!r.zatvorena;
                const label = closed ? 'Otvori poziciju' : 'Zatvori poziciju';
                const cls = closed ? 'btn-outline-secondary' : 'btn-outline-success';
                return '<button type="button" class="btn btn-sm ' + cls + ' js-gk-zatvori"'
                    + ' data-gk-id="' + esc(r.id) + '" data-zatvorena="' + (closed ? '0' : '1') + '"'
                    + ' title="' + (closed ? 'Ponovo otvori poziciju predmera' : 'Označi poziciju predmera kao zatvorenu') + '">'
                    + label
                    + '</button>';
            }

            function gkRowsFor(ugovorId) {
                if (!ugovorId) return [];
                return gkMap[ugovorId] || gkMap[String(ugovorId)] || [];
            }

            function findGkRow(gkId) {
                return gkRowsFor(currentGkUgovorId).find(function (x) {
                    return String(x.id) === String(gkId);
                }) || null;
            }

            function applyGkRowToMap(row) {
                if (!row || !currentGkUgovorId) return;
                const list = gkRowsFor(currentGkUgovorId);
                const idx = list.findIndex(function (x) { return String(x.id) === String(row.id); });
                if (idx >= 0) list[idx] = row;
                gkMap[currentGkUgovorId] = list;
                gkMap[String(currentGkUgovorId)] = list;
            }

            function izvorBadge(r) {
                if (window.__ganttHideOfferSource && String(r && r.izvor ? r.izvor : '') === 'odobrena_ponuda') {
                    return '<div class="mt-1"><span class="badge bg-light text-muted border fw-normal" style="font-size:0.7rem;">pozicija predmera</span></div>';
                }
                const label = (r && r.izvor_label) ? r.izvor_label : ({
                    odobrena_ponuda: 'odobrene pozicije',
                    pdf_boq: 'PDF tabela',
                    sken: 'sken',
                    rucno: 'ručno',
                }[String(r && r.izvor ? r.izvor : 'rucno')] || String(r && r.izvor ? r.izvor : 'ručno'));
                return '<div class="mt-1"><span class="badge bg-light text-muted border fw-normal" style="font-size:0.7rem;">'
                    + esc(label) + '</span></div>';
            }

            function renderGk(ugovorId) {
                const tbody = document.getElementById('ganttGkModalBody');
                const thead = document.getElementById('ganttGkModalHead');
                const hint = document.getElementById('ganttGkEmptyHint');
                const rowHint = document.getElementById('ganttGkRowHint');
                if (!tbody) return;
                currentGkUgovorId = ugovorId || '';
                const rows = gkRowsFor(ugovorId);
                if (hint) hint.style.display = rows.length ? 'none' : '';
                if (rowHint) rowHint.style.display = rows.length ? '' : 'none';

                if (thead) {
                    thead.innerHTML = '<tr>'
                        + '<th>Šifra</th>'
                        + '<th>Opis</th>'
                        + '<th>Kategorija</th>'
                        + '<th>Jed.</th>'
                        + '<th class="text-end">Ugovoreno</th>'
                        + '<th class="text-end table-secondary">Realizovano</th>'
                        + '<th class="text-end">Preostalo</th>'
                        + '<th></th>'
                        + '</tr>';
                }

                if (!rows.length) {
                    tbody.innerHTML = '<tr><td colspan="8" class="text-muted">Još nema predmera — uvezi iz odobrene ponude (Excel ili PDF). Za PDF se otvara draft tabela.</td></tr>';
                    return;
                }

                tbody.innerHTML = rows.map(function (r) {
                    const delForm = destroyBase && canEnterGk
                        ? ('<form method="POST" action="' + esc(destroyBase + '/' + r.id) + '" class="d-inline" onsubmit="return confirm(\'Obrisati stavku predmera?\');">'
                            + '<input type="hidden" name="_token" value="' + esc(csrfToken()) + '">'
                            + '<input type="hidden" name="_method" value="DELETE">'
                            + '<button type="submit" class="btn btn-link btn-sm text-danger p-0">Obriši</button></form>')
                        : '';
                    const rowTone = r.visak_over_20 ? ' table-danger' : (r.visak ? ' table-warning' : (r.zatvorena ? ' table-secondary' : ''));
                    return '<tr class="js-gk-open-real' + rowTone + '" data-gk-row="' + esc(r.id) + '" style="cursor:pointer;" title="Klikni za unos realizovanih količina">'
                        + '<td>' + esc(r.sifra || '—') + '</td>'
                        + '<td style="max-width:280px;">' + esc(r.opis || '—')
                        + gkStatusBadges(r)
                        + (r.napomena ? ('<div class="small text-muted">' + esc(r.napomena) + '</div>') : '')
                        + izvorBadge(r) + '</td>'
                        + '<td style="max-width:220px;">' + katCell(r) + '</td>'
                        + '<td>' + esc(r.jedinica || '—') + '</td>'
                        + '<td class="text-end">' + esc(r.kolicina_fmt != null ? r.kolicina_fmt : fmtQty(r.kolicina)) + '</td>'
                        + '<td class="text-end table-secondary js-gk-real-sum">' + esc(r.realizovano_fmt != null ? r.realizovano_fmt : fmtQty(r.realizovano || 0)) + '</td>'
                        + '<td class="text-end js-gk-remain">' + esc(r.preostalo_fmt != null ? r.preostalo_fmt : fmtQty(r.preostalo || 0)) + '</td>'
                        + '<td class="text-end text-nowrap">'
                        + '<button type="button" class="btn btn-sm ' + (canEnterGk ? 'btn-outline-primary' : 'btn-outline-secondary') + ' me-1 js-gk-open-real-btn">'
                        + (canEnterGk ? 'Unesi' : 'Pregled')
                        + '</button>'
                        + delForm
                        + '</td>'
                        + '</tr>';
                }).join('');
            }

            function renderGkRealMeta(row) {
                const meta = document.getElementById('ganttGkRealMeta');
                const title = document.getElementById('ganttGkRealTitle');
                const zatvoriWrap = document.getElementById('ganttGkRealZatvoriWrap');
                if (title) {
                    title.textContent = (row.sifra ? (row.sifra + ' — ') : '') + (row.opis || 'Pozicija');
                }
                if (zatvoriWrap) {
                    zatvoriWrap.innerHTML = gkZatvoriBtn(row);
                }
                if (!meta) return;
                meta.innerHTML = '<div class="d-flex flex-wrap gap-3 small">'
                    + '<div><div class="text-muted">Jedinica</div><div class="fw-semibold">' + esc(row.jedinica || '—') + '</div></div>'
                    + '<div><div class="text-muted">Ugovoreno</div><div class="fw-semibold">' + esc(row.kolicina_fmt != null ? row.kolicina_fmt : fmtQty(row.kolicina)) + '</div></div>'
                    + '<div><div class="text-muted">Realizovano</div><div class="fw-semibold js-gk-real-popup-sum">' + esc(row.realizovano_fmt != null ? row.realizovano_fmt : fmtQty(row.realizovano || 0)) + '</div></div>'
                    + '<div><div class="text-muted">Preostalo</div><div class="fw-semibold js-gk-real-popup-remain">' + esc(row.preostalo_fmt != null ? row.preostalo_fmt : fmtQty(row.preostalo || 0)) + '</div></div>'
                    + '</div>'
                    + (row.napomena ? ('<div class="small text-muted mt-2">' + esc(row.napomena) + '</div>') : '')
                    + '<div class="mt-2">' + katCell(row) + gkStatusBadges(row) + '</div>';
            }

            function renderGkRealizacija(row) {
                const tbody = document.getElementById('ganttGkRealBody');
                const hint = document.getElementById('ganttGkRealHint');
                if (!tbody || !row) return;
                currentGkRowId = String(row.id);
                renderGkRealMeta(row);
                const cols = monthsForRow(row);
                if (hint) {
                    hint.textContent = canEnterGk
                        ? 'Čuva se čim izađeš iz polja ili pritisneš Enter. Nije vezano za situacije / PSIT.'
                        : 'Pregled realizovanih količina po mesecu.';
                }
                if (!cols.length) {
                    tbody.innerHTML = '<tr><td colspan="2" class="text-muted">Nema meseci za unos — dodaj mesec ispod.</td></tr>';
                    return;
                }
                tbody.innerHTML = cols.map(function (c) {
                    const q = realQty(row, c.value);
                    const shown = (q === '' || q === null || q === undefined) ? '' : fmtQty(q);
                    const disabled = row.zatvorena ? ' disabled' : '';
                    const qtyCell = canEnterGk
                        ? ('<input type="text" inputmode="decimal" class="form-control form-control-sm text-end js-gk-sit-qty"'
                            + ' data-gk-id="' + esc(row.id) + '" data-mesec="' + esc(c.value) + '"'
                            + ' value="' + esc(shown) + '" placeholder="0,000"' + disabled + '>')
                        : esc(shown === '' ? '—' : shown);
                    return '<tr>'
                        + '<td>' + esc(c.label || monthLabel(c.value)) + '</td>'
                        + '<td class="text-end p-1">' + qtyCell + '</td>'
                        + '</tr>';
                }).join('');
            }

            function openGkRealizacija(gkId) {
                const row = findGkRow(gkId);
                if (!row) return;
                renderGkRealizacija(row);
                const el = document.getElementById('ganttGkRealizacijaModal');
                if (!el || typeof bootstrap === 'undefined') return;
                bootstrap.Modal.getOrCreateInstance(el).show();
            }

            async function saveGkSitQty(input) {
                const gkId = input.getAttribute('data-gk-id');
                const mesec = input.getAttribute('data-mesec');
                if (!destroyBase || !gkId || !mesec) return;
                const fd = withCsrf(new FormData());
                fd.append('_method', 'PUT');
                fd.append('mesec', mesec);
                fd.append('kolicina', String(input.value || '').trim());
                input.classList.remove('is-invalid', 'is-valid');
                try {
                    const res = await fetch(destroyBase + '/' + gkId + '/realizacija', {
                        method: 'POST',
                        headers: csrfHeaders(),
                        body: fd,
                        credentials: 'same-origin',
                    });
                    const data = await res.json().catch(function () { return {}; });
                    if (!res.ok || !data.ok) {
                        throw new Error(httpErrorMessage(res, data));
                    }
                    input.classList.add('is-valid');
                    const savedMap = data.row && data.row.realizacije ? data.row.realizacije : {};
                    const savedQty = savedMap[mesec] ?? savedMap[String(mesec)];
                    input.value = (savedQty === null || savedQty === undefined || savedQty === '') ? '' : fmtQty(savedQty);
                    const row = data.row;
                    if (row) {
                        applyGkRowToMap(row);
                        renderGk(currentGkUgovorId);
                        if (String(row.id) === String(currentGkRowId)) {
                            renderGkRealMeta(row);
                            const popupSum = document.querySelector('#ganttGkRealMeta .js-gk-real-popup-sum');
                            const popupRem = document.querySelector('#ganttGkRealMeta .js-gk-real-popup-remain');
                            if (popupSum) popupSum.textContent = row.realizovano_fmt != null ? row.realizovano_fmt : fmtQty(row.realizovano || 0);
                            if (popupRem) popupRem.textContent = row.preostalo_fmt != null ? row.preostalo_fmt : fmtQty(row.preostalo || 0);
                        }
                    }
                    setTimeout(function () { input.classList.remove('is-valid'); }, 1200);
                } catch (e) {
                    input.classList.add('is-invalid');
                    const statusEl = document.getElementById('ganttGkImportStatus');
                    if (statusEl) {
                        statusEl.textContent = (e && e.message) ? e.message : 'Nije sačuvano.';
                        statusEl.className = 'small mb-2 text-danger';
                    }
                }
            }

            async function toggleGkZatvorena(btn) {
                const gkId = btn.getAttribute('data-gk-id');
                if (!destroyBase || !gkId) return;
                const fd = withCsrf(new FormData());
                fd.append('zatvorena', btn.getAttribute('data-zatvorena') === '1' ? '1' : '0');
                btn.disabled = true;
                try {
                    const res = await fetch(destroyBase + '/' + gkId + '/zatvori', {
                        method: 'POST',
                        headers: csrfHeaders(),
                        body: fd,
                        credentials: 'same-origin',
                    });
                    const data = await res.json().catch(function () { return {}; });
                    if (!res.ok || !data.ok) {
                        throw new Error(httpErrorMessage(res, data));
                    }
                    const row = data.row;
                    if (row) {
                        applyGkRowToMap(row);
                        renderGk(currentGkUgovorId);
                        if (String(row.id) === String(currentGkRowId)) {
                            renderGkRealizacija(row);
                        }
                    }
                } catch (e) {
                    const statusEl = document.getElementById('ganttGkImportStatus');
                    if (statusEl) {
                        statusEl.textContent = (e && e.message) ? e.message : 'Nije sačuvano zatvaranje.';
                        statusEl.className = 'small mb-2 text-danger';
                    }
                } finally {
                    btn.disabled = false;
                }
            }

            document.querySelectorAll('.js-gantt-ugovor-situacije').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const ugovorId = this.getAttribute('data-ugovor-id');
                    const planId = this.getAttribute('data-plan-id');
                    const partner = this.getAttribute('data-partner') || '';
                    const aliases = parseAliases(this);
                    const listaUrl = this.getAttribute('data-lista-url') || '#';
                    const pack = (ugovorId && (sitMap[ugovorId] || sitMap[String(ugovorId)])) || { stavke: [], broj: 0, broj_placenih: 0, valuta: '' };
                    currentStavke = Array.isArray(pack.stavke) ? pack.stavke : [];
                    currentFilter = 'all';

                    const title = document.getElementById('ganttSitModalTitle');
                    if (title) {
                        const canMoney = !!window.__ganttCanSeeMoney;
                        title.textContent = partner
                            ? (partner + (canMoney ? ' — PSIT isplata / situacije / GK' : ' — građevinska knjiga'))
                            : (canMoney ? 'PSIT isplata / situacije / GK' : 'Građevinska knjiga');
                    }
                    const lista = document.getElementById('ganttSitListaLink');
                    if (lista) lista.setAttribute('href', listaUrl);

                    document.querySelectorAll('.js-gantt-sit-filter').forEach(function (b) {
                        b.classList.toggle('active', b.getAttribute('data-filter') === 'all');
                    });

                    const ugovorInput = document.getElementById('ganttGkUgovorId');
                    const planInput = document.getElementById('ganttGkPlanId');
                    if (ugovorInput) ugovorInput.value = ugovorId || '';
                    if (planInput) planInput.value = planId || '';

                    renderPsit(aliases);
                    renderSituacije();
                    renderGk(ugovorId);
                    renderPonudaBox(ugovorId);
                    if (!ugovorId && window.__ganttCanEnterGk) {
                        const statusEl = document.getElementById('ganttGkImportStatus');
                        if (statusEl) {
                            statusEl.textContent = 'Za unos količina potreban je ugovor podizvođača na ovoj stavci plana.';
                            statusEl.className = 'small mb-2 text-warning';
                        }
                    } else {
                        const statusEl = document.getElementById('ganttGkImportStatus');
                        if (statusEl && !statusEl.dataset.keep) {
                            statusEl.textContent = '';
                            statusEl.className = 'small mb-2';
                        }
                    }
                });
            });

            document.querySelectorAll('.js-gantt-sit-filter').forEach(function (b) {
                b.addEventListener('click', function () {
                    currentFilter = this.getAttribute('data-filter') || 'all';
                    document.querySelectorAll('.js-gantt-sit-filter').forEach(function (x) {
                        x.classList.toggle('active', x === b);
                    });
                    renderSituacije();
                });
            });

            document.getElementById('ganttGkModalBody')?.addEventListener('click', function (e) {
                if (e.target.closest('form') || e.target.closest('a')) return;
                const tr = e.target.closest('tr[data-gk-row]');
                if (!tr) return;
                e.preventDefault();
                openGkRealizacija(tr.getAttribute('data-gk-row'));
            });

            const realBody = document.getElementById('ganttGkRealBody');
            realBody?.addEventListener('change', function (e) {
                const input = e.target && e.target.closest ? e.target.closest('.js-gk-sit-qty') : null;
                if (input) saveGkSitQty(input);
            });
            realBody?.addEventListener('keydown', function (e) {
                if (e.key !== 'Enter') return;
                const input = e.target && e.target.closest ? e.target.closest('.js-gk-sit-qty') : null;
                if (!input) return;
                e.preventDefault();
                saveGkSitQty(input);
                input.blur();
            });

            const realModalEl = document.getElementById('ganttGkRealizacijaModal');
            realModalEl?.addEventListener('click', function (e) {
                const zatvori = e.target.closest('.js-gk-zatvori');
                if (!zatvori) return;
                e.preventDefault();
                e.stopPropagation();
                toggleGkZatvorena(zatvori);
            });
            realModalEl?.addEventListener('shown.bs.modal', function () {
                const backs = document.querySelectorAll('.modal-backdrop');
                if (backs.length) {
                    backs[backs.length - 1].classList.add('gk-real-backdrop');
                }
            });
            realModalEl?.addEventListener('hidden.bs.modal', function () {
                document.body.classList.add('modal-open');
            });

            document.getElementById('ganttGkAddMesecBtn')?.addEventListener('click', function () {
                const input = document.getElementById('ganttGkAddMesec');
                const ym = String(input && input.value ? input.value : '').trim();
                if (!/^\d{4}-(0[1-9]|1[0-2])$/.test(ym)) return;
                const exists = monthCols.some(function (m) { return String(m.value) === ym; });
                if (!exists) {
                    monthCols.push({ value: ym, label: monthLabel(ym) });
                }
                const row = findGkRow(currentGkRowId);
                if (row) renderGkRealizacija(row);
            });

            document.getElementById('ganttGkImportOdobrenaBtn')?.addEventListener('click', async function () {
                const btn = this;
                const ugovorId = document.getElementById('ganttGkUgovorId')?.value;
                const planId = document.getElementById('ganttGkPlanId')?.value;
                const statusEl = document.getElementById('ganttGkImportStatus');
                const url = window.__ganttGkImportOdobrenaUrl;
                if (!ugovorId) {
                    if (statusEl) {
                        statusEl.textContent = 'Otvori modal preko ugovora (dugme situacije/GK).';
                        statusEl.className = 'small mb-2 text-danger';
                    }
                    return;
                }

                const meta = ponudaFor(ugovorId);
                const kind = String(meta.kind || '');
                const fname = String(meta.filename || '');
                const looksPdf = kind === 'pdf' || /\.pdf$/i.test(fname);

                // PDF: odmah Document AI (bez Excel endpoint-a i bez „zameni Excelom”)
                if (looksPdf) {
                    if (!window.__ganttGkPdfBoqExtractUrl) {
                        if (statusEl) {
                            statusEl.textContent = 'PDF je pronađen, ali Document AI nije dostupan. Koristi dugme „Napravi tabelu pozicija”.';
                            statusEl.className = 'small mb-2 text-danger';
                        }
                        return;
                    }
                    if (!confirm('Odobrena ponuda je PDF. Document AI će napraviti draft tabelu pozicija za pregled i potvrdu. Nastavi?')) {
                        return;
                    }
                    btn.disabled = true;
                    if (statusEl) {
                        statusEl.textContent = 'Document AI čita PDF… (može potrajati)';
                        statusEl.className = 'small mb-2 text-muted';
                    }
                    try {
                        await runPdfBoqExtract(ugovorId, planId, statusEl);
                    } catch (e) {
                        if (statusEl) {
                            statusEl.textContent = (e && e.message) ? e.message : 'Čitanje PDF-a nije uspelo.';
                            statusEl.className = 'small mb-2 text-danger';
                        }
                    } finally {
                        btn.disabled = false;
                    }
                    return;
                }

                if (!url) {
                    if (statusEl) {
                        statusEl.textContent = 'Nema URL za uvoz.';
                        statusEl.className = 'small mb-2 text-danger';
                    }
                    return;
                }
                if (!confirm('Uvesti količine iz Excel odobrene ponude? Prethodni uvoz iz ponude biće zamenjen (ručni unos ostaje).')) {
                    return;
                }

                btn.disabled = true;
                if (statusEl) {
                    statusEl.textContent = 'Tražim Excel u odobrenoj ponudi…';
                    statusEl.className = 'small mb-2 text-muted';
                }

                const fd = withCsrf(new FormData());
                fd.append('ugovor_podizvodjac_id', ugovorId);
                if (planId) fd.append('plan_ugovaranja_id', planId);

                try {
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: csrfHeaders(),
                        body: fd,
                        credentials: 'same-origin',
                    });
                    const data = await res.json().catch(function () { return {}; });
                    if (res.status === 419) {
                        throw new Error(httpErrorMessage(res, data));
                    }
                    // Fallback: server javio da nije Excel / PDF
                    if (!res.ok || !data.ok) {
                        applyPonudaMeta(ugovorId, data.ponuda, data.reason);
                        const isPdf = data.suggest_pdf_boq
                            || data.reason === 'not_excel'
                            || (data.ponuda && (data.ponuda.kind === 'pdf' || /\.pdf$/i.test(String(data.ponuda.filename || ''))));
                        if (isPdf && window.__ganttGkPdfBoqExtractUrl) {
                            if (statusEl) {
                                statusEl.textContent = 'Ponuda je PDF — Document AI čita pozicije… (može potrajati)';
                                statusEl.className = 'small mb-2 text-muted';
                            }
                            await runPdfBoqExtract(ugovorId, planId, statusEl);
                            return;
                        }
                        throw new Error(httpErrorMessage(res, data));
                    }
                    applyPonudaMeta(ugovorId, data.ponuda || { kind: 'excel', has_file: true }, null);
                    const rows = Array.isArray(data.rows) ? data.rows : [];
                    window.__ganttGkKolicinaByUgovorId = window.__ganttGkKolicinaByUgovorId || {};
                    window.__ganttGkKolicinaByUgovorId[ugovorId] = rows;
                    window.__ganttGkKolicinaByUgovorId[String(ugovorId)] = rows;
                    gkMap[ugovorId] = rows;
                    gkMap[String(ugovorId)] = rows;
                    renderGk(ugovorId);
                    if (statusEl) {
                        statusEl.textContent = data.message || ('Uvezeno ' + (data.imported || rows.length) + ' stavki.');
                        statusEl.className = 'small mb-2 text-success';
                    }
                } catch (e) {
                    if (statusEl) {
                        statusEl.textContent = (e && e.message) ? e.message : 'Uvoz nije uspeo.';
                        statusEl.className = 'small mb-2 text-danger';
                    }
                } finally {
                    btn.disabled = false;
                }
            });

            async function runPdfBoqExtract(ugovorId, planId, statusEl) {
                const url = window.__ganttGkPdfBoqExtractUrl;
                if (!url || !ugovorId) {
                    throw new Error('Nema URL za PDF izdvajanje.');
                }
                const fd = withCsrf(new FormData());
                fd.append('ugovor_podizvodjac_id', ugovorId);
                if (planId) fd.append('plan_ugovaranja_id', planId);
                const res = await fetch(url, {
                    method: 'POST',
                    headers: csrfHeaders(),
                    body: fd,
                    credentials: 'same-origin',
                });
                const data = await res.json().catch(function () { return {}; });
                if (!res.ok || !data.ok) {
                    applyPonudaMeta(ugovorId, data.ponuda, data.reason);
                    throw new Error(httpErrorMessage(res, data));
                }
                applyPonudaMeta(ugovorId, data.draft && data.draft.ponuda ? data.draft.ponuda : data.ponuda, null);
                renderPdfBoqDraft(data.draft || {});
                if (statusEl) {
                    statusEl.textContent = data.message
                        || 'Draft tabela spremna — pregledaj opise i potvrdi.';
                    statusEl.className = 'small mb-2 text-success';
                }
            }

            function renderPdfBoqDraft(draft) {
                const panel = document.getElementById('ganttGkPdfBoqDraftPanel');
                const body = document.getElementById('ganttGkPdfBoqBody');
                const meta = document.getElementById('ganttGkPdfBoqMeta');
                if (!panel || !body) return;
                const items = Array.isArray(draft && draft.items) ? draft.items : [];
                if (meta) {
                    meta.textContent = draft && draft.provider
                        ? ('· ' + draft.provider + ' · ' + items.length + ' stavki')
                        : '';
                }
                body.innerHTML = items.map(function (it, idx) {
                    return '<tr data-idx="' + idx + '">'
                        + '<td><input class="form-control form-control-sm js-pdf-boq-sifra" value="' + esc(it.sifra || '') + '"></td>'
                        + '<td><input class="form-control form-control-sm js-pdf-boq-opis" value="' + esc(it.opis || '') + '"></td>'
                        + '<td><input class="form-control form-control-sm js-pdf-boq-jm" value="' + esc(it.jedinica || it.jm || '') + '"></td>'
                        + '<td><input type="number" step="any" class="form-control form-control-sm text-end js-pdf-boq-kol" value="' + esc(it.kolicina != null ? it.kolicina : '') + '"></td>'
                        + '<td><button type="button" class="btn btn-sm btn-outline-danger js-pdf-boq-del" title="Ukloni">×</button></td>'
                        + '</tr>';
                }).join('') || '<tr><td colspan="5" class="text-muted">Nema stavki</td></tr>';
                panel.style.display = items.length ? '' : 'none';
            }

            function collectPdfBoqItems() {
                const body = document.getElementById('ganttGkPdfBoqBody');
                if (!body) return [];
                const out = [];
                body.querySelectorAll('tr[data-idx]').forEach(function (tr) {
                    out.push({
                        sifra: tr.querySelector('.js-pdf-boq-sifra')?.value || '',
                        opis: tr.querySelector('.js-pdf-boq-opis')?.value || '',
                        jedinica: tr.querySelector('.js-pdf-boq-jm')?.value || '',
                        kolicina: tr.querySelector('.js-pdf-boq-kol')?.value || '',
                    });
                });
                return out;
            }

            document.getElementById('ganttGkPdfBoqBody')?.addEventListener('click', function (e) {
                const del = e.target.closest('.js-pdf-boq-del');
                if (!del) return;
                del.closest('tr')?.remove();
            });

            document.getElementById('ganttGkPdfBoqCancelBtn')?.addEventListener('click', function () {
                const panel = document.getElementById('ganttGkPdfBoqDraftPanel');
                if (panel) panel.style.display = 'none';
            });

            document.getElementById('ganttGkPdfBoqBtn')?.addEventListener('click', async function () {
                const btn = this;
                const ugovorId = document.getElementById('ganttGkUgovorId')?.value;
                const planId = document.getElementById('ganttGkPlanId')?.value;
                const statusEl = document.getElementById('ganttGkImportStatus');
                if (!ugovorId) {
                    if (statusEl) {
                        statusEl.textContent = 'Otvori modal preko ugovora.';
                        statusEl.className = 'small mb-2 text-danger';
                    }
                    return;
                }
                btn.disabled = true;
                if (statusEl) {
                    statusEl.textContent = 'Document AI čita PDF… (može potrajati)';
                    statusEl.className = 'small mb-2 text-muted';
                }
                try {
                    await runPdfBoqExtract(ugovorId, planId, statusEl);
                } catch (e) {
                    if (statusEl) {
                        statusEl.textContent = (e && e.message) ? e.message : 'Izrada tabele nije uspela.';
                        statusEl.className = 'small mb-2 text-danger';
                    }
                } finally {
                    btn.disabled = false;
                }
            });

            document.getElementById('ganttGkPdfBoqConfirmBtn')?.addEventListener('click', async function () {
                const btn = this;
                const ugovorId = document.getElementById('ganttGkUgovorId')?.value;
                const planId = document.getElementById('ganttGkPlanId')?.value;
                const statusEl = document.getElementById('ganttGkImportStatus');
                const url = window.__ganttGkPdfBoqConfirmUrl;
                if (!url || !ugovorId) return;
                if (!confirm('Potvrditi PDF tabelu pozicija? Prethodni uvoz iz odobrene ponude biće zamenjen (ručni unos ostaje).')) {
                    return;
                }
                btn.disabled = true;
                if (statusEl) {
                    statusEl.textContent = 'Čuvam potvrđene stavke…';
                    statusEl.className = 'small mb-2 text-muted';
                }
                try {
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: Object.assign({ 'Content-Type': 'application/json', 'Accept': 'application/json' }, csrfHeaders()),
                        body: JSON.stringify({
                            ugovor_podizvodjac_id: Number(ugovorId),
                            plan_ugovaranja_id: planId ? Number(planId) : null,
                            items: collectPdfBoqItems(),
                            _token: document.querySelector('#ganttGkCsrfForm input[name=_token]')?.value
                                || document.querySelector('meta[name="csrf-token"]')?.content,
                        }),
                        credentials: 'same-origin',
                    });
                    const data = await res.json().catch(function () { return {}; });
                    if (!res.ok || !data.ok) {
                        throw new Error(httpErrorMessage(res, data));
                    }
                    const rows = Array.isArray(data.rows) ? data.rows : [];
                    window.__ganttGkKolicinaByUgovorId = window.__ganttGkKolicinaByUgovorId || {};
                    window.__ganttGkKolicinaByUgovorId[ugovorId] = rows;
                    window.__ganttGkKolicinaByUgovorId[String(ugovorId)] = rows;
                    gkMap[ugovorId] = rows;
                    gkMap[String(ugovorId)] = rows;
                    renderGk(ugovorId);
                    const panel = document.getElementById('ganttGkPdfBoqDraftPanel');
                    if (panel) panel.style.display = 'none';
                    if (statusEl) {
                        statusEl.textContent = data.message || ('Potvrđeno ' + (data.imported || rows.length) + ' stavki.');
                        statusEl.className = 'small mb-2 text-success';
                    }
                } catch (e) {
                    if (statusEl) {
                        statusEl.textContent = (e && e.message) ? e.message : 'Potvrda nije uspela.';
                        statusEl.className = 'small mb-2 text-danger';
                    }
                } finally {
                    btn.disabled = false;
                }
            });
        })();

        // Grupa stavke modal fill
        function escapeHtml(s) {
            return String(s ?? '')
                .replaceAll('&', '&amp;')
                .replaceAll('<', '&lt;')
                .replaceAll('>', '&gt;')
                .replaceAll('"', '&quot;')
                .replaceAll("'", '&#039;');
        }

        function fmtGanttMoney(n) {
            const val = Number(n);
            if (Number.isNaN(val)) return '—';
            try {
                return new Intl.NumberFormat('sr-RS', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(val);
            } catch (e) {
                return val.toFixed(2);
            }
        }

        function dopunskeDinamikaHtml(rows, canSeeMoney, manageBase, dpTitle) {
            if (!Array.isArray(rows) || !rows.length || !manageBase) return '';
            const base = String(manageBase).replace(/\/$/, '');
            return '<div class="small mt-1">' + rows.map(function (row) {
                const id = escapeHtml(row.id);
                const v = encodeURIComponent(String(row.verzija_br != null ? row.verzija_br : ''));
                const href = base + '?verzija=' + v + '&dinamika_id=' + encodeURIComponent(String(row.id));
                const link = '<a href="' + href + '" target="_blank" rel="noopener" class="text-nowrap">Dinamika #' + id + '</a>';
                const badge = '<span class="badge bg-warning text-dark me-1 align-middle" title="' + escapeHtml(dpTitle) + '"><i class="bi bi-stars"></i></span>';
                let money = '';
                if (canSeeMoney && row.odobrena_vrednost != null) {
                    const vu = row.odobrena_valuta ? (' ' + escapeHtml(row.odobrena_valuta)) : '';
                    money = ' <span class="text-muted">&middot; odobrena ponuda:</span> <strong>' + fmtGanttMoney(row.odobrena_vrednost) + '</strong>' + vu;
                } else if (!canSeeMoney && row.ima_odobrenu_listu) {
                    money = ' <span class="text-muted small">&middot; odobrena ponuda (vrednost skrivena)</span>';
                }
                return '<div class="d-flex flex-wrap align-items-baseline gap-1">' + badge + link + money + '</div>';
            }).join('') + '</div>';
        }

        document.querySelectorAll('.js-grupa-open').forEach(function (el) {
            el.addEventListener('click', function () {
                const grupaId = this.getAttribute('data-grupa-id');
                const grupaNaziv = this.getAttribute('data-grupa-naziv');
                setText('grupa_naziv', grupaNaziv);

                const tbody = document.getElementById('grupa_stavke_tbody');
                if (!tbody) return;

                const items = (window.__ganttGroupItemsMap && grupaId) ? (window.__ganttGroupItemsMap[grupaId] || []) : [];
                if (!items.length) {
                    tbody.innerHTML = '<tr><td colspan="4" class="text-muted">Nema stavki za prikaz.</td></tr>';
                    return;
                }

                const dpTitle = 'Stavka je označena kao dopunska ponuda – obaveštenje je poslato Referentu tehničke pripreme';
                const dinBase = window.__ganttDinamikaManageBase || '';
                const canMoney = !!window.__ganttCanSeeMoney;
                tbody.innerHTML = items.map(function (it) {
                    const id = escapeHtml(it.id);
                    const naziv = escapeHtml(it.naziv);
                    const koop = escapeHtml(it.kooperant ?? '—');
                    const status = escapeHtml(it.status ?? '—');
                    const dopExtra = dopunskeDinamikaHtml(it.dopunske_dinamike, canMoney, dinBase, dpTitle);
                    return `<tr>
                        <td class="text-muted">#${id}</td>
                        <td>${naziv}${dopExtra}</td>
                        <td>${koop}</td>
                        <td>${status}</td>
                    </tr>`;
                }).join('');
            });
        });

        // Cash flow badge click -> modal popup
        const cfModalEl = document.getElementById('cashflowInfoModal');
        const cfModal = cfModalEl ? new bootstrap.Modal(cfModalEl) : null;
        document.querySelectorAll('.js-cashflow-info').forEach(function (el) {
            el.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (!cfModal) return;
                setText('cf_modal_title', this.getAttribute('data-cf-title') || 'Detalji');
                setText('cf_modal_body', this.getAttribute('data-cf-body') || '—');
                cfModal.show();
            });
        });

        document.querySelectorAll('.js-cf-odliv-breakdown').forEach(function (el) {
            el.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (!cfModal) return;
                setText('cf_modal_title', this.getAttribute('data-cf-title') || 'Odliv');
                setText('cf_modal_body', this.getAttribute('data-cf-body') || '—');
                cfModal.show();
            });
        });

        document.querySelectorAll('.js-cf-avans-breakdown').forEach(function (el) {
            el.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (!cfModal) return;
                setText('cf_modal_title', this.getAttribute('data-cf-title') || 'Plan avansa');
                setText('cf_modal_body', this.getAttribute('data-cf-body') || '—');
                cfModal.show();
            });
        });

        const cfOdlivToggle = document.querySelector('.js-cf-odliv-toggle');
        if (cfOdlivToggle) {
            cfOdlivToggle.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                const expanded = this.getAttribute('aria-expanded') !== 'false';
                const next = !expanded;
                this.setAttribute('aria-expanded', next ? 'true' : 'false');
                this.textContent = next ? '▼' : '▶';
                document.querySelectorAll('.cf-odliv-detail-row').forEach(function (row) {
                    row.classList.toggle('d-none', !next);
                });
            });
        }

        const cfAvansToggle = document.querySelector('.js-cf-avans-toggle');
        if (cfAvansToggle) {
            cfAvansToggle.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                const expanded = this.getAttribute('aria-expanded') !== 'false';
                const next = !expanded;
                this.setAttribute('aria-expanded', next ? 'true' : 'false');
                this.textContent = next ? '▼' : '▶';
                document.querySelectorAll('.cf-avans-detail-row').forEach(function (row) {
                    row.classList.toggle('d-none', !next);
                });
            });
        }

        // Ispl -> detaljne FIN stavke
        const isplModalEl = document.getElementById('isplDetailsModal');
        const isplModal = isplModalEl ? new bootstrap.Modal(isplModalEl) : null;
        const isplRowsAll = Array.isArray(window.__ganttIsplDetailRows) ? window.__ganttIsplDetailRows : [];
        const isplKontoGroups = window.__ganttIsplKontoGroups || {};
        const isplKontaKeys = Object.keys(isplKontoGroups);
        const isplKontaCsv = isplKontaKeys.join(',');
        const isplKontaLabel = isplKontaKeys.join(' + ') || '5300 + 5310 + 5334 + 5110 + 5111';
        const isplKontaDesc = isplKontaKeys.map(function (k) {
            const d = isplKontoGroups[k] || {};
            return k + (d.label ? (' (' + d.label + ')') : '');
        }).join(', ');

        function fmtIsplDate(iso) {
            if (!iso) return '—';
            const parts = String(iso).split('-');
            if (parts.length !== 3) return escapeHtml(iso);
            return escapeHtml(parts[2] + '.' + parts[1] + '.' + parts[0]);
        }

        function kontoFamilijaKey(broj) {
            const m = String(broj || '').match(/^(\d{3})/);
            return m ? m[1] : '000';
        }

        function sortIsplRows(rows) {
            return rows.slice().sort(function (a, b) {
                const fa = String(a.konto_familija || kontoFamilijaKey(a.konto_broj));
                const fb = String(b.konto_familija || kontoFamilijaKey(b.konto_broj));
                if (fa !== fb) return fa.localeCompare(fb, 'sr', { numeric: true });
                const ka = String(a.konto_broj || '');
                const kb = String(b.konto_broj || '');
                if (ka !== kb) return ka.localeCompare(kb, 'sr', { numeric: true });
                const pa = String(a.partner || '');
                const pb = String(b.partner || '');
                if (pa !== pb) return pa.localeCompare(pb, 'sr');
                return String(a.datum || '').localeCompare(String(b.datum || ''));
            });
        }

        function openIsplDetails(monthKey, kontoGrupa) {
            if (!isplModal) return;
            let filtered = monthKey
                ? isplRowsAll.filter(function (r) { return String(r.month_key || '') === String(monthKey); })
                : isplRowsAll.slice();
            if (kontoGrupa) {
                filtered = filtered.filter(function (r) { return String(r.konto_grupa || '') === String(kontoGrupa); });
            }
            const rows = sortIsplRows(filtered);

            const titleEl = document.getElementById('isplDetailsTitle');
            const subtitleEl = document.getElementById('isplDetailsSubtitle');
            const tbodyEl = document.getElementById('isplDetailsTbody');
            const totalEl = document.getElementById('isplDetailsTotal');
            const kontoLinkEl = document.getElementById('isplDetailsKontoLink');
            const kontoPeriodEl = document.getElementById('isplDetailsKontoPeriod');
            const filtersEl = document.getElementById('isplDetailsFilters');
            const groupDef = kontoGrupa && isplKontoGroups[kontoGrupa] ? isplKontoGroups[kontoGrupa] : null;
            const groupLabel = groupDef ? (kontoGrupa + ' — ' + (groupDef.label || '')) : isplKontaLabel;

            if (titleEl) {
                titleEl.textContent = monthKey
                    ? ('Odliv — ' + groupLabel + ' — ' + monthKey)
                    : ('Odliv — ' + groupLabel + ' — FIN stavke');
            }
            if (subtitleEl) {
                subtitleEl.textContent = monthKey
                    ? ('Prikaz samo za mesec ' + monthKey + ', konto ' + groupLabel + ', iznos u RSD.')
                    : ('Konta ' + (isplKontaDesc || isplKontaLabel) + ', iznos u RSD (devizno po kursu iz PS.IT).');
            }
            if (filtersEl) {
                filtersEl.innerHTML = monthKey
                    ? ('<strong>Prikaz u ovom modalu:</strong> FIN stavke za <code>' + escapeHtml(groupLabel) + '</code> u mesecu <code>' + escapeHtml(monthKey) + '</code>.')
                    : filtersEl.getAttribute('data-default-html') || filtersEl.innerHTML;
            }
            if (kontoLinkEl) {
                try {
                    const url = new URL(kontoLinkEl.href, window.location.origin);
                    if (kontoGrupa) {
                        url.searchParams.set('konta', String(kontoGrupa));
                    } else {
                        url.searchParams.set('konta', isplKontaCsv || '5300,5310,5334,5110,5111');
                    }
                    if (monthKey) {
                        const ym = String(monthKey).split('-');
                        if (ym.length === 2) {
                            const y = Number(ym[0]);
                            const m = Number(ym[1]);
                            if (!Number.isNaN(y) && !Number.isNaN(m)) {
                                const lastDay = new Date(y, m, 0).getDate();
                                const pad = function (n) { return String(n).padStart(2, '0'); };
                                url.searchParams.set('datum_od', y + '-' + pad(m) + '-01');
                                url.searchParams.set('datum_do', y + '-' + pad(m) + '-' + pad(lastDay));
                                kontoLinkEl.href = url.toString();
                                if (kontoPeriodEl) {
                                    kontoPeriodEl.textContent = '01.' + pad(m) + '.' + y + ' – ' + pad(lastDay) + '.' + pad(m) + '.' + y;
                                }
                            }
                        }
                    } else {
                        kontoLinkEl.href = url.toString();
                    }
                } catch (e) { /* ignore */ }
            } else if (kontoPeriodEl) {
                kontoPeriodEl.textContent = @json(($minDate ? $minDate->format('d.m.Y') : '—') . ' – ' . ($maxDate ? $maxDate->format('d.m.Y') : '—'));
            }

            let totalRsd = 0;
            if (tbodyEl) {
                if (!rows.length) {
                    tbodyEl.innerHTML = '<tr><td colspan="11" class="text-muted">Nema FIN stavki za izabrani period.</td></tr>';
                } else {
                    let html = '';
                    let lastGroup = null;
                    rows.forEach(function (r) {
                        totalRsd += Number(r.iznos_rsd || 0);
                        const groupKey = String(r.konto_grupa || '');
                        if (groupKey && groupKey !== lastGroup) {
                            lastGroup = groupKey;
                            const gDef = isplKontoGroups[groupKey] || {};
                            const gTitle = groupKey + (gDef.label ? (' — ' + gDef.label) : '');
                            html += '<tr class="table-secondary"><td colspan="11" class="fw-semibold small">Konto <span class="font-monospace">' + escapeHtml(gTitle) + '</span></td></tr>';
                        }
                        const dduguje = Number(r.dduguje || 0);
                        const duguje = Number(r.duguje || 0);
                        const kurs = Number(r.kurs || 0);
                        html += '<tr>'
                            + '<td class="text-nowrap">' + fmtIsplDate(r.datum) + '</td>'
                            + '<td>' + escapeHtml(r.partner) + '</td>'
                            + '<td class="text-nowrap"><span class="font-monospace">' + escapeHtml(r.konto_broj) + '</span><div class="small text-muted">' + escapeHtml(r.konto_naziv) + '</div></td>'
                            + '<td class="text-nowrap font-monospace">' + escapeHtml(r.broj_naloga) + '</td>'
                            + '<td class="text-end font-monospace">' + fmtGanttMoney(duguje) + '</td>'
                            + '<td class="text-end font-monospace">' + fmtGanttMoney(dduguje) + '</td>'
                            + '<td class="text-nowrap">' + escapeHtml(r.valuta || 'RSD') + '</td>'
                            + '<td class="text-end font-monospace">' + (kurs > 0 ? fmtGanttMoney(kurs) : '—') + '</td>'
                            + '<td class="text-end font-monospace fw-semibold">' + fmtGanttMoney(r.iznos_rsd) + '</td>'
                            + '<td class="small">' + escapeHtml(r.analitika) + '</td>'
                            + '<td class="small">' + escapeHtml(r.opis) + '</td>'
                            + '</tr>';
                    });
                    tbodyEl.innerHTML = html;
                }
            }
            if (totalEl) {
                totalEl.textContent = rows.length ? fmtGanttMoney(totalRsd) : '—';
            }
            isplModal.show();
        }

        document.querySelectorAll('.js-ispl-open').forEach(function (el) {
            el.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (!window.__ganttCanSeeMoney) return;
                const filtersEl = document.getElementById('isplDetailsFilters');
                if (filtersEl && !filtersEl.getAttribute('data-default-html')) {
                    filtersEl.setAttribute('data-default-html', filtersEl.innerHTML);
                }
                openIsplDetails(this.getAttribute('data-month-key') || '', this.getAttribute('data-konto-grupa') || '');
            });
        });

        /* Mesec -> modal sa nedeljnim sumama + stavkama — privremeno isključeno
        const monthModalEl = document.getElementById('monthDetailsModal');
        if (monthModalEl) {
            monthModalEl.addEventListener('show.bs.modal', function (event) {
                const trigger = event.relatedTarget;
                const key = trigger ? trigger.getAttribute('data-month-key') : '';
                const data = (window.__ganttMonthlyWeekDetails && key) ? window.__ganttMonthlyWeekDetails[key] : null;

                const titleEl = document.getElementById('monthDetailsTitle');
                const weeksEl = document.getElementById('monthDetailsWeeks');
                const itemsEl = document.getElementById('monthDetailsItems');

                function fmt(n) {
                    const val = Number(n || 0);
                    try { return new Intl.NumberFormat('sr-RS', { maximumFractionDigits: 0 }).format(val); }
                    catch(e) { return String(Math.round(val)); }
                }

                if (!data) {
                    if (titleEl) titleEl.textContent = 'Detalji meseca';
                    if (weeksEl) weeksEl.innerHTML = '<div class="text-muted">Nema podataka.</div>';
                    if (itemsEl) itemsEl.innerHTML = '<tr><td colspan="6" class="text-muted">Nema stavki.</td></tr>';
                    return;
                }

                const valuta = @json($timelineCurrency ?? 'RSD');
                if (titleEl) titleEl.textContent = `${data.label} — Ugovoreno po nedeljama`;

                const weeks = Array.isArray(data.weeks) ? data.weeks : [];
                const weekHtml = weeks.map(function (w) {
                    const label = escapeHtml(w.label || '');
                    return `<div class="border rounded p-2 me-2 mb-2" style="min-width:160px;">
                        <div class="small text-muted">${label}</div>
                        <div class="fw-semibold">${fmt(w.value)} ${valuta}</div>
                    </div>`;
                }).join('');

                if (weeksEl) {
                    weeksEl.innerHTML = `
                        <div class="d-flex flex-wrap">${weekHtml || '<div class="text-muted">Nema nedelja.</div>'}</div>
                        <div class="small text-muted mt-1">Ukupno u mesecu: <strong>${fmt(data.total_value_in_month)} ${valuta}</strong> <span class="text-muted">(valuta)</span></div>
                    `;
                }

                const items = Array.isArray(data.items) ? data.items : [];
                const dpTitleMonth = 'Stavka je označena kao dopunska ponuda – obaveštenje je poslato Referentu tehničke pripreme';
                const dinBaseM = window.__ganttDinamikaManageBase || '';
                const canMoneyM = !!window.__ganttCanSeeMoney;
                if (itemsEl) {
                    itemsEl.innerHTML = (items.map(function (it) {
                        const naziv = escapeHtml(it.naziv || '');
                        const koop = escapeHtml(it.kooperant || '—');
                        const plan = `${escapeHtml(it.start || '')} → ${escapeHtml(it.end || '')}`;
                        const rowValuta = it.valuta ? escapeHtml(it.valuta) : '—';
                        const suffix = rowValuta !== '—' ? (' ' + rowValuta) : '';
                        const dopExtra = dopunskeDinamikaHtml(it.dopunske_dinamike, canMoneyM, dinBaseM, dpTitleMonth);
                        return `<tr>
                            <td>${naziv}${dopExtra}</td>
                            <td>${koop}</td>
                            <td>${plan}</td>
                            <td>${rowValuta}</td>
                            <td class="text-end">${fmt(it.vrednost)}${suffix}</td>
                            <td class="text-end">${fmt(it.value_in_month)}${suffix}</td>
                        </tr>`;
                    }).join('')) || '<tr><td colspan="6" class="text-muted">Nema stavki.</td></tr>';
                }
            });
        }
        */

        // Finansijski grafikoni
        const chartData = window.__ganttFinanceChart || {};
        if (typeof Chart !== 'undefined') {
            const srFmt = function (v) {
                const n = Number(v || 0);
                try {
                    return new Intl.NumberFormat('sr-RS', { maximumFractionDigits: 0 }).format(n);
                } catch (e) {
                    return String(Math.round(n));
                }
            };

            const tooltipMoney = {
                callbacks: {
                    label: function (ctx) {
                        const label = ctx.label || '';
                        const val = ctx.parsed.y != null ? ctx.parsed.y : (ctx.parsed ?? 0);
                        return label + ': ' + srFmt(val);
                    }
                }
            };

            const invBarEl = document.getElementById('ganttInvestitorBarChart');
            if (invBarEl && chartData.investitor && chartData.investitor.has_ugovor) {
                const inv = chartData.investitor;
                const invValueLabels = {
                    id: 'invValueLabels',
                    afterDatasetsDraw: function (chart) {
                        const ctx = chart.ctx;
                        const valuta = inv.valuta || 'RSD';
                        const meta = chart.getDatasetMeta(0);
                        ctx.save();
                        ctx.font = '700 12px sans-serif';
                        ctx.textBaseline = 'middle';
                        meta.data.forEach(function (bar, i) {
                            const raw = (inv.bar_values || [])[i];
                            if (raw == null) return;
                            const text = srFmt(raw) + ' ' + valuta;
                            const textWidth = ctx.measureText(text).width;
                            const fitsInside = (bar.x - bar.base) > (textWidth + 12);
                            if (fitsInside) {
                                ctx.fillStyle = '#fff';
                                ctx.textAlign = 'right';
                                ctx.fillText(text, bar.x - 6, bar.y);
                            } else {
                                ctx.fillStyle = '#212529';
                                ctx.textAlign = 'left';
                                ctx.fillText(text, bar.x + 6, bar.y);
                            }
                        });
                        ctx.restore();
                    }
                };
                new Chart(invBarEl, {
                    type: 'bar',
                    data: {
                        labels: inv.bar_labels || [],
                        datasets: [{
                            label: inv.valuta || 'RSD',
                            data: inv.bar_values || [],
                            backgroundColor: inv.bar_colors || ['#0d6efd', '#198754', '#dc3545'],
                            borderRadius: 6,
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        layout: { padding: { right: 90 } },
                        plugins: {
                            legend: { display: false },
                            tooltip: tooltipMoney,
                        },
                        scales: {
                            x: {
                                beginAtZero: true,
                                ticks: { callback: function (v) { return srFmt(v); } }
                            }
                        }
                    },
                    plugins: [invValueLabels]
                });
            }

            const invEl = document.getElementById('ganttInvestitorChart');
            if (invEl && chartData.investitor && chartData.investitor.has_ugovor) {
                const inv = chartData.investitor;
                new Chart(invEl, {
                    type: 'doughnut',
                    data: {
                        labels: inv.labels || [],
                        datasets: [{
                            data: inv.values || [],
                            backgroundColor: inv.colors || ['#198754', '#f8d7da'],
                            borderWidth: 1,
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { position: 'bottom' },
                            tooltip: tooltipMoney,
                        }
                    }
                });
            }

            const cashflowEl = document.getElementById('ganttCashflowChart');
            if (cashflowEl && chartData.cashflow) {
                const cf = chartData.cashflow;
                new Chart(cashflowEl, {
                    type: 'bar',
                    data: {
                        labels: cf.labels || [],
                        datasets: [{
                            label: 'Iznos',
                            data: cf.values || [],
                            backgroundColor: cf.colors || [],
                            borderRadius: 6,
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: tooltipMoney,
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: { callback: function (v) { return srFmt(v); } }
                            }
                        }
                    }
                });
            }

            const subEl = document.getElementById('ganttSubcontractorChart');
            if (subEl && chartData.subcontractor) {
                const sc = chartData.subcontractor;
                new Chart(subEl, {
                    type: 'doughnut',
                    data: {
                        labels: sc.labels || [],
                        datasets: [{
                            data: sc.values || [],
                            backgroundColor: sc.colors || ['#0d6efd', '#e9ecef'],
                            borderWidth: 1,
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { position: 'bottom' },
                            tooltip: tooltipMoney,
                        }
                    }
                });
            }

            const dinEl = document.getElementById('ganttDinamikaChart');
            if (dinEl && chartData.dinamika) {
                const dn = chartData.dinamika;
                new Chart(dinEl, {
                    type: 'doughnut',
                    data: {
                        labels: dn.labels || [],
                        datasets: [{
                            data: dn.values || [],
                            backgroundColor: dn.colors || ['#198754', '#dc3545'],
                            borderWidth: 1,
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { position: 'bottom' },
                            tooltip: {
                                callbacks: {
                                    label: function (ctx) {
                                        const total = (dn.values || []).reduce(function (a, b) { return a + Number(b || 0); }, 0);
                                        const val = Number(ctx.parsed || 0);
                                        const pct = total > 0 ? ((val / total) * 100).toFixed(1) : '0.0';
                                        return (ctx.label || '') + ': ' + val + ' stav. (' + pct + '%)';
                                    }
                                }
                            }
                        }
                    }
                });
            }
        }
    });

    // Kurs EUR: RSD → EUR za prikaz na Gantt vremenskoj liniji + cashflow (JS, pri promeni kursa)
    (function () {
        const DEFAULT_RATE = 117.5;
        const STORAGE_KEY = 'gantt_eur_rsd_rate';
        const inputs = Array.from(document.querySelectorAll('.js-gantt-eur-rate-input'));
        const badges = Array.from(document.querySelectorAll('.js-gantt-eur-rate-badge'));
        const table = document.getElementById('ganttCashflowTable');
        if (!inputs.length) return;

        function fmtEur(n, maxFrac) {
            if (!Number.isFinite(n) || Math.abs(n) < 0.0005) return '—';
            const mf = (typeof maxFrac === 'number') ? maxFrac : 2;
            try {
                return new Intl.NumberFormat('sr-RS', { minimumFractionDigits: 0, maximumFractionDigits: mf }).format(n);
            } catch (e) {
                return n.toFixed(mf);
            }
        }

        function isRsd(cur) {
            const c = String(cur || '').trim().toUpperCase();
            return c === '' || c === 'RSD' || c === 'DIN' || c === 'РСД' || c === '—';
        }

        function isEur(cur) {
            const c = String(cur || '').trim().toUpperCase();
            return c === 'EUR' || c === '€' || c === 'EVRO' || c === 'EURO';
        }

        function resolveRate(fromInput) {
            const src = fromInput || inputs[0];
            const raw = String(src.value || '').trim().replace(',', '.');
            let rate = parseFloat(raw);
            if (!Number.isFinite(rate) || rate <= 0) {
                rate = DEFAULT_RATE;
            }
            return rate;
        }

        function applyRate(fromInput) {
            const rate = resolveRate(fromInput);
            const rateLabel = String(rate).replace('.', ',');
            inputs.forEach(function (inp) {
                if (String(inp.value || '').trim() === '') {
                    inp.value = String(DEFAULT_RATE);
                } else if (fromInput && inp !== fromInput) {
                    inp.value = String(rate);
                }
            });
            try { localStorage.setItem(STORAGE_KEY, String(rate)); } catch (e) {}
            badges.forEach(function (badge) {
                badge.textContent = 'prikaz EUR @ ' + rateLabel;
            });

            if (table) {
                table.querySelectorAll('.js-cf-amt[data-rsd]').forEach(function (td) {
                    const rsd = parseFloat(td.getAttribute('data-rsd') || '0');
                    if (!Number.isFinite(rsd) || Math.abs(rsd) < 0.0005) {
                        td.textContent = '—';
                        return;
                    }
                    td.textContent = fmtEur(rsd / rate, 2);
                });

                function avansToEur(el) {
                    const eur = parseFloat(el.getAttribute('data-avans-eur') || '0') || 0;
                    const rsd = parseFloat(el.getAttribute('data-avans-rsd') || '0') || 0;
                    return eur + (rsd / rate);
                }

                table.querySelectorAll('.js-cf-avans-amt').forEach(function (td) {
                    const show = avansToEur(td);
                    td.textContent = fmtEur(show, 2);
                });

                let run = 0;
                const netoMonth = [];
                table.querySelectorAll('.js-cf-neto').forEach(function (td) {
                    const cashRsd = parseFloat(td.getAttribute('data-cash-rsd') || '0') || 0;
                    const show = (cashRsd / rate) - avansToEur(td);
                    td.textContent = fmtEur(show, 2);
                    td.classList.toggle('text-danger', show < -0.0005);
                    td.classList.toggle('text-success', show > 0.0005);
                    if (td.getAttribute('data-cf-col') !== 'total') {
                        run += show;
                        netoMonth.push(show);
                    }
                });
                const kumCells = table.querySelectorAll('.js-cf-kumulativ');
                let acc = 0;
                kumCells.forEach(function (td, idx) {
                    if (td.getAttribute('data-cf-col') === 'total') {
                        td.textContent = fmtEur(acc, 2);
                        td.classList.toggle('text-danger', acc < -0.0005);
                        td.classList.toggle('text-success', acc > 0.0005);
                        return;
                    }
                    acc += (netoMonth[idx] || 0);
                    td.textContent = fmtEur(acc, 2);
                    td.classList.toggle('text-danger', acc < -0.0005);
                    td.classList.toggle('text-success', acc > 0.0005);
                });

                table.setAttribute('data-eur-rate', String(rate));
            }

            document.querySelectorAll('.js-gantt-avans-badge').forEach(function (el) {
                const eur = parseFloat(el.getAttribute('data-avans-eur') || '0') || 0;
                const rsd = parseFloat(el.getAttribute('data-avans-rsd') || '0') || 0;
                const show = eur + (rsd / rate);
                const valEl = el.querySelector('.js-gantt-avans-badge-val');
                if (valEl) {
                    valEl.textContent = fmtEur(show, 0);
                }
            });

            document.querySelectorAll('.js-gantt-amt[data-amount]').forEach(function (el) {
                // Isplaćeno / Preostalo računa posebno iz PSIT + kurs (vidi ispod)
                if (el.classList.contains('js-gantt-isplaceno-amt') || el.classList.contains('js-gantt-preostalo-amt')) {
                    return;
                }
                const amount = parseFloat(el.getAttribute('data-amount') || '0');
                const cur = el.getAttribute('data-currency') || 'RSD';
                const valEl = el.querySelector('.js-gantt-amt-val');
                const curEl = el.querySelector('.js-gantt-amt-cur');
                if (!valEl) return;

                let show = amount;
                let showCur = cur;
                if (isRsd(cur)) {
                    show = amount / rate;
                    showCur = 'EUR';
                } else if (isEur(cur)) {
                    showCur = 'EUR';
                }

                if (!Number.isFinite(show) || Math.abs(show) < 0.0005) {
                    valEl.textContent = '—';
                } else {
                    valEl.textContent = fmtEur(show, 2);
                }
                if (curEl) {
                    curEl.textContent = showCur;
                }
            });

            document.querySelectorAll('.js-gantt-pu-saldo').forEach(function (box) {
                const ugovor = parseFloat(box.getAttribute('data-ugovor-amount') || '0');
                const ugCur = box.getAttribute('data-ugovor-currency') || 'RSD';
                const psitRsd = parseFloat(box.getAttribute('data-psit-rsd') || '0');
                const preferPsit = box.getAttribute('data-prefer-psit') === '1';
                const sitPaid = parseFloat(box.getAttribute('data-situacije-paid') || '0');
                const sitCur = box.getAttribute('data-situacije-currency') || ugCur;
                const limitPct = parseFloat(box.getAttribute('data-limit-pct') || '90');

                function toUgovorCur(amount, fromCur) {
                    if (!Number.isFinite(amount)) return 0;
                    if (isEur(ugCur)) {
                        return isRsd(fromCur) ? (amount / rate) : amount;
                    }
                    if (isRsd(ugCur)) {
                        return isEur(fromCur) ? (amount * rate) : amount;
                    }
                    return amount;
                }

                let isplaceno = 0;
                if (preferPsit && psitRsd > 0) {
                    isplaceno = toUgovorCur(psitRsd, 'RSD');
                } else if (sitPaid > 0) {
                    isplaceno = toUgovorCur(sitPaid, sitCur);
                }
                const preostalo = Math.max(0, ugovor - isplaceno);
                const pct = ugovor > 0 ? (isplaceno / ugovor * 100) : 0;

                function paintAmt(el, value) {
                    if (!el) return;
                    el.setAttribute('data-amount', String(value));
                    el.setAttribute('data-currency', ugCur);
                    const valEl = el.querySelector('.js-gantt-amt-val');
                    const curEl = el.querySelector('.js-gantt-amt-cur');
                    let show = value;
                    let showCur = ugCur;
                    if (isRsd(ugCur)) {
                        show = value / rate;
                        showCur = 'EUR';
                    } else if (isEur(ugCur)) {
                        showCur = 'EUR';
                    }
                    if (valEl) {
                        valEl.textContent = (!Number.isFinite(show) || Math.abs(show) < 0.0005) ? '—' : fmtEur(show, 2);
                    }
                    if (curEl) curEl.textContent = showCur;
                }

                paintAmt(box.querySelector('.js-gantt-isplaceno-amt'), isplaceno);
                paintAmt(box.querySelector('.js-gantt-preostalo-amt'), preostalo);

                const pctEl = box.querySelector('.js-gantt-iskorisceno-pct');
                if (pctEl) {
                    pctEl.textContent = fmtEur(pct, 1);
                }
                const iskEl = box.querySelector('.js-gantt-iskorisceno');
                if (iskEl) {
                    iskEl.classList.toggle('text-success', pct <= limitPct + 0.05);
                    iskEl.classList.toggle('text-danger', pct > limitPct + 0.05);
                }
            });
        }

        try {
            const saved = localStorage.getItem(STORAGE_KEY);
            if (saved && parseFloat(saved) > 0) {
                inputs.forEach(function (inp) { inp.value = saved; });
            }
        } catch (e) {}

        inputs.forEach(function (inp) {
            inp.addEventListener('input', function () { applyRate(inp); });
            inp.addEventListener('change', function () { applyRate(inp); });
        });
        applyRate(inputs[0]);
    })();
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

    #ganttGkMatrixTable th.gk-sticky,
    #ganttGkMatrixTable td.gk-sticky {
        position: sticky;
        z-index: 3;
        background: #fff;
        box-shadow: 1px 0 0 #dee2e6;
    }
    #ganttGkMatrixTable thead th.gk-sticky {
        z-index: 4;
        background: #f8f9fa;
    }
    #ganttUgovorSituacijeModal .modal-dialog {
        max-width: min(96vw, 1200px);
    }
    #ganttGkRealizacijaModal {
        z-index: 1070;
    }
    .modal-backdrop.gk-real-backdrop {
        z-index: 1065;
    }
</style>

@endsection
