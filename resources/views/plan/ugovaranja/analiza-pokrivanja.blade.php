@extends('layouts.app')

@section('content')
@php $canSeeMoney = auth()->user()?->canSeeFinanceSensitiveValues() ?? false; @endphp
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
                            @if($canSeeMoney)
                                {{ number_format($ugovor->vrednost_ugovora, 2, ',', '.') }} RSD
                            @else
                                <span class="text-muted">—</span>
                            @endif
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
                            <strong>Dinamika (v1) stavki:</strong> {{ ($dinamikaV1 ?? collect())->count() }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row mb-3">
        <div class="col-12">
            @include('plan.ugovaranja.partials.predmer-offer-gap-chart', ['predmerOfferGap' => $predmerOfferGap ?? []])
        </div>
    </div>

    <!-- Glavni prikaz: Dinamika izvođenja (verzija 1) -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="fas fa-list"></i> Dinamika izvođenja — verzija 1</h5>
                    <small>Prikaz početne dinamike (v1), grupisano po grupama radova</small>
                </div>
                <div class="px-3 py-2 border-bottom bg-light">
                    @php
                        $cc = $dinamikaContractCounts ?? ['ugovoreno' => 0, 'na_planu' => 0, 'nije' => 0];
                        $total = (int)(($cc['ugovoreno'] ?? 0) + ($cc['na_planu'] ?? 0) + ($cc['nije'] ?? 0));
                    @endphp
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="badge bg-success">Ugovoreno: {{ (int)($cc['ugovoreno'] ?? 0) }}</span>
                        <span class="badge bg-warning text-dark">Na planu: {{ (int)($cc['na_planu'] ?? 0) }}</span>
                        <span class="badge bg-secondary">Nije ugovoreno: {{ (int)($cc['nije'] ?? 0) }}</span>
                        <span class="text-muted small ms-2">Ukupno: {{ $total }}</span>

                        <div class="ms-auto d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-sm btn-outline-dark js-filter-status" data-status="all">Sve</button>
                            <button type="button" class="btn btn-sm btn-outline-success js-filter-status" data-status="ugovoreno">Samo ugovoreno</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary js-filter-status" data-status="nije">Samo nije</button>
                        </div>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover table-bordered mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th style="width: 24%;">Grupa radova</th>
                                    <th style="width: 18%;">Vrsta radova</th>
                                    <th style="width: 26%;">Pozicija / opis</th>
                                    <th style="width: 10%;">Šifra ugovaranja</th>
                                    <th style="width: 10%; text-align:center;">Status</th>
                                    <th style="width: 12%; text-align: right;">Ugovor</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php
                                    $projectLabel = $project->name ?? $project->naziv ?? '';
                                    $din = $dinamikaV1 ?? collect();
                                    $byGroup = $din->groupBy('grupa_radova_id');
                                @endphp

                                @if($din->isEmpty())
                                    <tr>
                                        <td colspan="5" class="text-muted" style="padding: 16px;">
                                            Nema stavki dinamike u verziji 1 za projekat <strong>{{ $projectLabel ?: ('#' . ($project->id ?? '')) }}</strong>.
                                        </td>
                                    </tr>
                                @endif
                                @foreach($byGroup as $gid => $items)
                                    @php
                                        $first = $items->first();
                                        $grupaName = $first?->grupaRadova?->naziv ?? 'N/A';
                                        $groupSum = $items->sum('vrednost_radova');
                                    @endphp
                                    <tr class="table-primary" style="font-weight: 600;">
                                        <td colspan="5" style="background-color: #4a90e2; color: white; padding: 12px;">
                                            <i class="fas fa-folder-open"></i>
                                            {{ $grupaName }}
                                            <small class="ml-2" style="opacity: 0.9;">
                                                ({{ $items->count() }} stavki{{ $canSeeMoney ? ', ' . number_format($groupSum, 2, ',', '.') . ' RSD' : '' }})
                                            </small>
                                        </td>
                                    </tr>
                                    @foreach($items as $stavka)
                                        @php
                                            $did = (int) ($stavka->id ?? 0);
                                            $statusKey = $dinamikaContractStatus[$did] ?? 'nije';
                                            $planId = !empty($dinamikaToPlanId[$did] ?? null) ? (int) $dinamikaToPlanId[$did] : null;
                                            $plan = ($planId && !empty($planMap)) ? ($planMap[$planId] ?? null) : null;
                                            $ug = $plan?->poslednjiUgovorPodizvodjac;

                                            $gS = trim((string)($stavka->grupaRadova->sifra ?? ''));
                                            $gN = trim((string)($stavka->grupaRadova->naziv ?? 'N/A'));
                                            $vS = trim((string)($stavka->vrstaRadova->sifra ?? ''));
                                            $vN = trim((string)($stavka->vrstaRadova->naziv ?? 'N/A'));
                                            $pS = trim((string)($stavka->pozicijaRadova->sifra ?? ''));
                                            $pN = trim((string)($stavka->pozicijaRadova->naziv ?? 'N/A'));
                                            $val = $ug?->valuta ?? ($plan?->valuta ?? null);
                                        @endphp
                                        <tr class="table-light js-din-row" data-status="{{ $statusKey }}" style="border-left: 4px solid #4a90e2;">
                                            <td style="padding-left: 30px; font-size: 0.92em;">
                                                <div class="mb-1">@include('dinamika.panel.partials.dopunska-ponuda-badge', ['stavka' => $stavka, 'compact' => true])</div>
                                                {{ ($gS !== '' ? ($gS . ' - ') : '') . $gN }}
                                            </td>
                                            <td style="font-size: 0.92em;">
                                                {{ ($vS !== '' ? ($vS . ' - ') : '') . $vN }}
                                            </td>
                                            <td style="font-size: 0.92em;">
                                                <strong>{{ ($pS !== '' ? ($pS . ' - ') : '') . $pN }}</strong>
                                                @if(!empty($stavka->opis_radova))
                                                    <div class="text-muted small">{{ $stavka->opis_radova }}</div>
                                                @endif
                                            </td>
                                            <td style="font-size: 0.92em;">
                                                {{ $stavka->sifra_ugovaranja ?? '—' }}
                                            </td>
                                            <td style="text-align: center; font-size: 0.92em;">
                                                @if($statusKey === 'ugovoreno')
                                                    <span class="badge bg-success">Ugovoreno</span>
                                                @elseif($statusKey === 'na_planu')
                                                    <span class="badge bg-warning text-dark">Na planu</span>
                                                @else
                                                    <span class="badge bg-secondary">Nije</span>
                                                @endif
                                            </td>
                                            <td style="text-align: right; font-size: 0.92em;">
                                                @if(!$canSeeMoney)
                                                    <span class="text-muted">—</span>
                                                @elseif($ug && (float)($ug->vrednost ?? 0) > 0)
                                                    {{ number_format((float)($ug->vrednost ?? 0), 2, ',', '.') }} {{ $val ?: '—' }}
                                                @elseif($plan && (float)($plan->vrednost_radova ?? 0) > 0)
                                                    {{ number_format((float)($plan->vrednost_radova ?? 0), 2, ',', '.') }} {{ $plan->valuta ?: '—' }}
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const buttons = document.querySelectorAll('.js-filter-status');
            const rows = document.querySelectorAll('.js-din-row');
            function apply(status) {
                rows.forEach(function (tr) {
                    const s = tr.getAttribute('data-status') || 'nije';
                    const show = (status === 'all') || (s === status);
                    tr.style.display = show ? '' : 'none';
                });
            }
            buttons.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const status = this.getAttribute('data-status') || 'all';
                    apply(status);
                });
            });
        });
    </script>

    <!-- Lista promena po verzijama -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0"><i class="fas fa-history"></i> Lista promena po verzijama</h5>
                    <small>Prikaz stavki označenih kao promenjene po verzijama dinamike (v2...v{{ $maxVerzija ?? 1 }})</small>
                </div>
                <div class="card-body">
                    @if(empty($promenePoVerziji) || count($promenePoVerziji) === 0)
                        <div class="text-muted">Nema detektovanih promena po verzijama.</div>
                    @else
                        @foreach($promenePoVerziji as $verzija => $rows)
                            <div class="mb-3">
                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <span class="badge bg-primary">Verzija {{ $verzija }}</span>
                                    <span class="text-muted small">Promenjenih stavki: <strong>{{ count($rows) }}</strong></span>
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-sm table-bordered align-middle mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width: 90px;">ID</th>
                                                <th>Opis</th>
                                                <th style="width: 220px;">Pozicija</th>
                                                <th>Promene</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($rows as $r)
                                                @php $cur = $r['current']; @endphp
                                                <tr>
                                                    <td class="text-muted">#{{ $cur->id }}</td>
                                                    <td>
                                                        <div class="mb-1">@include('dinamika.panel.partials.dopunska-ponuda-badge', ['stavka' => $cur, 'compact' => true])</div>
                                                        {{ $cur->opis_radova ?? '—' }}
                                                    </td>
                                                    <td>{{ $cur->pozicijaRadova->naziv ?? '—' }}</td>
                                                    <td>
                                                        @if(!empty($r['diffs']))
                                                            <ul class="mb-0 ps-3">
                                                                @foreach($r['diffs'] as $d)
                                                                    <li class="small">{{ $d }}</li>
                                                                @endforeach
                                                            </ul>
                                                        @else
                                                            <span class="text-muted small">Nije moguće izračunati (nema `copied_from_id` ili nema razlika po ključnim poljima).</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endforeach
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Rezime -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0"><i class="fas fa-chart-bar"></i> Rezime</h5>
                </div>
                <div class="card-body">
                    @php
                        $din = $dinamikaV1 ?? collect();
                        $groupsCount = $din->groupBy('grupa_radova_id')->count();
                        $itemsCount = $din->count();
                        $sumValue = $din->sum('vrednost_radova');
                        $versionsMax = (int) ($maxVerzija ?? 1);
                        $changeVersions = is_array($promenePoVerziji ?? null) ? count($promenePoVerziji) : 0;
                        $changedItems = 0;
                        if (is_array($promenePoVerziji ?? null)) {
                            foreach ($promenePoVerziji as $vv => $rows) {
                                $changedItems += is_array($rows) ? count($rows) : 0;
                            }
                        }
                    @endphp
                    <div class="row">
                        <div class="col-md-3">
                            <div class="card border-success mb-3">
                                <div class="card-body text-center">
                                    <h3 class="text-success">
                                        {{ $groupsCount }}
                                    </h3>
                                    <p class="mb-0"><strong>Grupa u dinamici v1</strong></p>
                                    <small class="text-muted">grupisano po grupa_radova_id</small>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-3">
                            <div class="card border-warning mb-3">
                                <div class="card-body text-center">
                                    <h3 class="text-warning">
                                        {{ $itemsCount }}
                                    </h3>
                                    <p class="mb-0"><strong>Stavki u v1</strong></p>
                                    <small class="text-muted">ukupno stavki dinamike (v1)</small>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-3">
                            <div class="card border-danger mb-3">
                                <div class="card-body text-center">
                                    <h3 class="text-danger">{{ $changedItems }}</h3>
                                    <p class="mb-0"><strong>Promenjenih stavki</strong></p>
                                    <small class="text-muted">zbir preko v2..v{{ $versionsMax }}</small>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-3">
                            <div class="card border-primary mb-3">
                                <div class="card-body text-center">
                                    <h5 class="text-primary">
                                        @if($canSeeMoney)
                                            {{ number_format((float)$sumValue, 0, ',', '.') }}
                                        @else
                                            —
                                        @endif
                                    </h5>
                                    <p class="mb-0"><strong>Ukupno v1</strong></p>
                                    <small class="text-muted">@if($canSeeMoney) RSD (vrednost_radova zbir) @else bez finansijskih iznosa @endif</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="small text-muted">
                        Verzija dinamike: v1 prikaz + promene po verzijama do v{{ $versionsMax }} (verzija sa promenama: {{ $changeVersions }}).
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
