@extends('layouts.app')
@include('layouts.navigation')

@section('content')
@php
    $bids = $comparison->bids;
    $rows = $diff['rows'] ?? [];
    $counts = $diff['counts'] ?? [];
    $missingMaterijalCount = (int) ($diff['missing_materijal_count'] ?? ($counts['fali_materijal'] ?? 0));
    $fmt = fn ($n) => $n === null || $n === '' ? '—' : number_format((float) $n, 2, ',', '.');
    $priceFormat = \App\Support\OfferPriceFormat::normalize($priceFormat ?? ($comparison->meta['price_format'] ?? null));
    $fmtPrice = fn ($n) => \App\Support\OfferPriceFormat::format($n, $priceFormat);
    $composed = $composed ?? ['total' => 0, 'selected_count' => 0, 'line_count' => count($rows), 'included_count' => 0];
    $selectUrlTpl = url('/poredjenje-ponuda/'.$comparison->id.'/linija/__LINE__/izbor');
    $tipOptions = $tipOptions ?? \App\Models\ListaPonuda::tipAngazovanjaOptions();
    $partners = $partners ?? collect();
    $predmerLines = $predmerLines ?? $comparison->lines->where('in_predmer', true)->values();
    $manualBids = $bids->filter(fn ($b) => $b->isManualEntry() && ! $b->isRucnaKalkulacija());
    $bidTipMap = $bids->mapWithKeys(fn ($b) => [(string) $b->id => ($b->tipAngazovanja() ?: 'radimaterijal')])->all();
    $bidDiffInfo = [];
    $bidDiffLines = [];
    foreach ($bids as $bid) {
        $bidDiffInfo[(int) $bid->id] = ['missing' => 0, 'added' => 0, 'opis' => 0, 'cena' => 0, 'qty' => 0];
        $bidDiffLines[(int) $bid->id] = ['missing' => [], 'added' => [], 'opis' => [], 'cena' => [], 'qty' => []];
    }
    foreach ($rows as $diffRow) {
        if (! is_array($diffRow)) {
            continue;
        }
        $inPredmer = ! empty($diffRow['in_predmer']);
        $diffLineId = (int) ($diffRow['line_id'] ?? 0);
        $cellsByBid = is_array($diffRow['bids'] ?? null) ? $diffRow['bids'] : [];
        foreach ($bidDiffInfo as $bidId => $_) {
            $cell = $cellsByBid[$bidId] ?? $cellsByBid[(string) $bidId] ?? null;
            if (! is_array($cell)) {
                if ($inPredmer) {
                    $bidDiffInfo[$bidId]['missing']++;
                    if ($diffLineId > 0) {
                        $bidDiffLines[$bidId]['missing'][] = $diffLineId;
                    }
                }
                continue;
            }
            if ($inPredmer && ! empty($cell['missing'])) {
                $bidDiffInfo[$bidId]['missing']++;
                if ($diffLineId > 0) {
                    $bidDiffLines[$bidId]['missing'][] = $diffLineId;
                }
            }
            if (! empty($cell['added'])) {
                $bidDiffInfo[$bidId]['added']++;
                if ($diffLineId > 0) {
                    $bidDiffLines[$bidId]['added'][] = $diffLineId;
                }
            }
            if (! empty($cell['opis_changed'])) {
                $bidDiffInfo[$bidId]['opis']++;
                if ($diffLineId > 0) {
                    $bidDiffLines[$bidId]['opis'][] = $diffLineId;
                }
            }
            if (! empty($cell['cena_diff'])) {
                $bidDiffInfo[$bidId]['cena']++;
                if ($diffLineId > 0) {
                    $bidDiffLines[$bidId]['cena'][] = $diffLineId;
                }
            }
            if (! empty($cell['qty_diff'])) {
                $bidDiffInfo[$bidId]['qty']++;
                if ($diffLineId > 0) {
                    $bidDiffLines[$bidId]['qty'][] = $diffLineId;
                }
            }
        }
    }
@endphp
<style>
    .oc-cell-ok { background: #ffffff; }
    .oc-xl-formula { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 0.68rem; line-height: 1.2; color: #0f5132; white-space: normal; word-break: break-all; }
    .oc-recap { border-collapse: collapse; background: #fff; }
    .oc-recap td, .oc-recap th { border: 1px solid #d9d9d9; padding: 2px 6px; vertical-align: bottom; white-space: nowrap; font-size: 0.82rem; }
    .oc-recap th { font-size: 0.68rem; color: #6c757d; text-align: center; font-weight: 600; background: #f8f9fa; }
    .oc-recap.oc-recap-sheet { table-layout: fixed; font-family: Calibri, "Segoe UI", Arial, sans-serif; font-size: 11pt; background: #fff; border-collapse: collapse; }
    .oc-recap.oc-recap-sheet td, .oc-recap.oc-recap-sheet th { border: 1px solid #d4d4d4; padding: 1px 4px; font-size: 11pt; line-height: 1.2; font-family: Calibri, "Segoe UI", Arial, sans-serif; white-space: nowrap; vertical-align: bottom; }
    .oc-recap.oc-recap-sheet td.oc-tip, .oc-recap.oc-recap-sheet td.oc-offer-cell { white-space: normal; vertical-align: top; background: #fff; }
    .oc-recap.oc-recap-sheet thead th { background: #f3f3f3; color: #666; font-size: 10px; font-weight: 600; text-align: center; position: sticky; top: 0; z-index: 2; }
    .oc-recap.oc-recap-sheet .oc-xl-rowhead { position: sticky; left: 0; z-index: 3; background: #f3f3f3; color: #666; text-align: center; font-size: 10px; min-width: 44px; width: 44px; }
    .oc-recap.oc-recap-sheet thead th.oc-xl-rowhead { z-index: 4; }
    .oc-recap.oc-recap-sheet tr.oc-naknadni-inline > th,
    .oc-recap.oc-recap-sheet tr.oc-naknadni-inline > td { background: #d5e0ea !important; }
    .oc-naknadni-mark { display: block; font-size: 9px; font-weight: 700; letter-spacing: 0.04em; color: #13243a; }
    .oc-insert-below {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 22px;
        height: 22px;
        margin: 2px auto 0;
        padding: 0;
        border: 0;
        border-radius: 4px;
        background: #13243a;
        color: #ffd400;
        font-size: 18px;
        font-weight: 700;
        line-height: 1;
        cursor: pointer;
    }
    .oc-insert-below:hover,
    .oc-insert-below:focus {
        background: #ffd400;
        color: #13243a;
    }
    .oc-bid-info {
        display: inline-flex;
        align-items: center;
        gap: 2px;
        margin: 0;
        padding: 0 2px;
        border: 0;
        background: transparent;
        color: #13243a;
        font-size: 11px;
        font-weight: 700;
        line-height: 1;
        cursor: pointer;
    }
    .oc-bid-info i { font-size: 13px; }
    .oc-bid-info.is-on { background: #fde8ef; border-radius: 4px; box-shadow: inset 0 0 0 1px #d6336c; }
    #oc-cmp-scroll tr.oc-bid-mark > td,
    #oc-cmp-scroll tr.oc-bid-mark > th { background-color: #fde8ef !important; }
    .oc-bid-tip {
        position: fixed;
        z-index: 1080;
        max-width: 280px;
        padding: 6px 8px;
        background: #13243a;
        color: #fff;
        font-size: 12px;
        line-height: 1.35;
        border-radius: 4px;
        pointer-events: none;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.25);
    }
    .oc-bid-info.is-missing { color: #6c757d; }
    .oc-bid-info.is-added { color: #0f5132; }
    .oc-bid-info.is-opis { color: #b02a37; }
    .oc-bid-info.is-cena { color: #997404; }
    .oc-bid-info.is-qty { color: #0d6efd; }
    .oc-btn-rucna { background: #0f5132; border-color: #0f5132; color: #fff; }
    .oc-btn-rucna:hover, .oc-btn-rucna:focus { background: #0c4128; border-color: #0c4128; color: #fff; }
    #oc-sheet-panel-toggle .bi,
    #oc-tender-docs-toggle .bi,
    #oc-bid-docs-toggle .bi,
    #oc-add-bid-toggle .bi { transition: transform .15s ease; }
    #oc-sheet-panel-toggle:not(.collapsed) .bi,
    #oc-tender-docs-toggle:not(.collapsed) .bi,
    #oc-bid-docs-toggle:not(.collapsed) .bi,
    #oc-add-bid-toggle:not(.collapsed) .bi { transform: rotate(180deg); }
    .oc-cell-changed { background: #ffe0b2; }
    .oc-cell-missing { background: #ffcdd2; }
    .oc-cell-added { background: #bbdefb; }
    .oc-cell-opis { background: #ffebee; }
    .oc-table th, .oc-table td { font-size: 0.82rem; vertical-align: top; }
    .oc-sticky { position: sticky; left: 0; background: #f8f9fa; z-index: 2; }
    .js-cmp-table {
        border-collapse: separate;
        border-spacing: 0;
    }
    .js-cmp-table th,
    .js-cmp-table td {
        border-top-width: 0;
        border-left-width: 0;
    }
    .js-cmp-table tr > :first-child {
        border-left-width: 1px;
    }
    .js-cmp-table thead th {
        position: sticky;
        z-index: 4;
        background-color: #f8f9fa;
        background-clip: padding-box;
        box-shadow: inset 0 -1px 0 #dee2e6;
    }
    .js-cmp-table .oc-pin {
        position: sticky;
        background-clip: padding-box;
    }
    .js-cmp-table thead th.oc-pin {
        z-index: 7;
        background-color: #f8f9fa;
    }
    .js-cmp-table tbody td.oc-pin {
        z-index: 3;
        background-color: #fff;
    }
    .js-cmp-table .oc-pin-opis {
        min-width: 14rem;
        max-width: 18rem;
        width: 16rem;
    }
    .js-cmp-table .oc-pin-sifra,
    .js-cmp-table .oc-pin-redni {
        min-width: 4.5rem;
        max-width: 8rem;
    }
    .js-cmp-table .oc-pin-last {
        box-shadow: 2px 0 4px rgba(0, 0, 0, 0.08);
    }
    .js-cmp-table thead th.oc-pin-last {
        box-shadow: inset 0 -1px 0 #dee2e6, 2px 0 4px rgba(0, 0, 0, 0.08);
    }
    .js-cmp-table thead tr:first-child th { top: 0; }
    .js-cmp-table thead tr:nth-child(2) th { top: var(--oc-th1-h, 2.75rem); }
    .js-cmp-table thead th.oc-sticky { z-index: 5; }
    .js-cmp-table tbody td.oc-sticky { z-index: 2; background-clip: padding-box; }
    .oc-table del { text-decoration: line-through; }
    .oc-cell-tools { display: flex; justify-content: flex-end; gap: 0.35rem; line-height: 1; position: relative; z-index: 3; }
    .oc-cell-tools .btn { line-height: 1; position: relative; z-index: 4; }
    td .js-oc-cell-pencil,
    td .js-oc-digitron { opacity: 0.45; }
    td:hover .js-oc-cell-pencil,
    td:hover .js-oc-digitron,
    td:focus-within .js-oc-cell-pencil,
    td:focus-within .js-oc-digitron { opacity: 1; }
    .oc-digitron-keys { display: grid; grid-template-columns: repeat(4, 1fr); gap: 0.35rem; }
    .oc-digitron-keys button { font-size: 1.05rem; padding: 0.55rem 0; }
    .oc-digitron-keys .oc-span-2 { grid-column: span 2; }
    #oc-digitron-input { font-variant-numeric: tabular-nums; }
    .oc-find-hit { outline: 2px solid #ffc107; background: #fff8e1 !important; }
    .oc-find-current { outline: 2px solid #0d6efd !important; background: #cfe2ff !important; }
    #oc-find-bar { max-width: 26rem; }
    .js-oc-izmena-pick { cursor: pointer; display: inline-block; margin-top: 0.15rem; padding: 0 0.2rem; border-radius: 0.2rem; user-select: none; -webkit-user-select: none; }
    .oc-izmena-picked { outline: 2px solid #0d6efd; background: #e7f1ff; font-weight: 700; }
    .oc-cell-note {
        margin-top: 0.25rem;
        padding: 0.2rem 0.4rem;
        background: #fff8e1;
        border-left: 3px solid #f0ad4e;
        white-space: pre-wrap;
        font-size: 0.75rem;
    }
    .js-oc-stamp {
        line-height: 1;
        color: #212529;
    }
    .oc-stamp-svg {
        width: 1.15rem;
        height: 1.15rem;
        display: block;
    }
    .oc-stamp-svg path {
        fill: none;
        stroke: currentColor;
        stroke-width: 28;
        stroke-linejoin: round;
    }
    .oc-stamp-svg.is-solid path {
        fill: currentColor;
        stroke: none;
    }
    #oc-sheet-tabs {
        position: sticky;
        top: 0;
        z-index: 5;
        background: #f8f9fa;
        border: 1px solid #dee2e6;
        border-bottom: 0;
        border-radius: 0.375rem 0.375rem 0 0;
        padding: 0.35rem 0.5rem;
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem;
        align-items: center;
    }
    #oc-sheet-tabs .btn { font-size: 0.78rem; }
    #oc-sheet-tabs .oc-tab-hint { font-size: 0.72rem; color: #6c757d; margin-left: auto; }
    #oc-formula-status { font-size: 0.72rem; color: #6c757d; min-height: 1em; }
    #oc-formula-status.is-busy { color: #0d6efd; }
    .js-oc-sheet-block.oc-sheet-hidden {
        display: none !important;
        content-visibility: hidden;
    }
    .js-oc-pick { cursor: pointer; }
    .js-oc-pick:hover { filter: brightness(0.98); }
    .js-oc-pick-value {
        cursor: pointer;
        display: inline-block;
        max-width: 100%;
        user-select: none;
        -webkit-user-select: none;
    }
    .js-oc-pick-value:hover {
        text-decoration: underline;
        text-underline-offset: 0.15em;
        filter: brightness(0.92);
    }
    #oc-cmp-scroll.oc-copy-mode td { cursor: cell; }
    #oc-cmp-scroll.oc-copy-mode .oc-cell-tools,
    #oc-cmp-scroll.oc-copy-mode .js-oc-insert-after,
    #oc-cmp-scroll.oc-copy-mode .js-oc-copy-col { visibility: hidden; }
    td.oc-copy-sel {
        box-shadow: inset 0 0 0 2px #198754;
        background: #e8f6ee !important;
    }
    #oc-cmp-scroll.oc-copy-mode .js-oc-stamp {
        pointer-events: none;
        opacity: 0.35;
    }
    #oc-cmp-scroll.oc-stamp-mode .oc-stamp-target {
        cursor: cell;
        box-shadow: inset 0 0 0 1px rgba(33, 37, 41, 0.35);
    }
    td.oc-stamp-sel {
        box-shadow: inset 0 0 0 2px #212529 !important;
        background: #eceff1 !important;
    }
    tr.js-cmp-row.is-picking { opacity: 0.65; pointer-events: none; }
    .oc-picked {
        outline: 2px solid #0d6efd;
        outline-offset: -2px;
        background: #dbeafe !important;
    }
    .oc-picked-predmer {
        outline: 2px dashed #6c757d;
        outline-offset: -2px;
        background: #f1f3f5 !important;
    }
    .oc-picked-rad {
        outline: 2px solid #fd7e14;
        outline-offset: -2px;
        background: #fff1e6 !important;
    }
    .oc-picked-mat {
        outline: 2px solid #0dcaf0;
        outline-offset: -2px;
        background: #e7f8fb !important;
    }
    tr.js-cmp-row.oc-fali-materijal {
        box-shadow: inset 3px 0 0 #fd7e14;
    }
    .js-cmp-table tbody tr.oc-naknadni-row > td {
        background: #d5e0ea !important;
    }
    .oc-table-scroll-wrap {
        position: relative;
    }
    .oc-table-scroll-wrap .table-responsive {
        max-height: min(70vh, calc(100vh - 12rem));
        overflow: auto;
        scroll-behavior: smooth;
    }
    .oc-scroll-btn {
        position: absolute;
        top: calc(var(--oc-thead-h, 5.25rem) + 0.4rem);
        z-index: 6;
        width: 2.25rem;
        height: 2.25rem;
        border-radius: 6px;
        border: 0;
        background: #13243a;
        color: #ffd400;
        font-size: 1.1rem;
        line-height: 1;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 0;
        cursor: pointer;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.25);
    }
    .oc-scroll-btn:hover:not(:disabled) {
        background: #ffd400;
        color: #13243a;
    }
    .oc-scroll-btn:disabled {
        opacity: 0.35;
        cursor: default;
        box-shadow: none;
    }
    .oc-scroll-btn.oc-scroll-left {
        left: 0.45rem;
    }
    .oc-scroll-btn.oc-scroll-right {
        right: 0.45rem;
    }
    .oc-scroll-btn.d-none-force { display: none !important; }
    .oc-fi-badge {
        display: inline-block;
        margin-left: 0.3rem;
        padding: 0 0.3rem;
        border-radius: 0.25rem;
        font-size: 0.68rem;
        font-weight: 700;
        line-height: 1.35;
        color: #13243a;
        background: #ffd400;
        white-space: nowrap;
        vertical-align: middle;
    }
    .oc-tip {
        position: relative;
    }
    .oc-tip[data-oc-tip]:hover::after {
        content: attr(data-oc-tip);
        position: absolute;
        left: 50%;
        bottom: calc(100% + 6px);
        transform: translateX(-50%);
        z-index: 20;
        min-width: 12rem;
        max-width: 22rem;
        padding: 0.4rem 0.55rem;
        border-radius: 0.35rem;
        background: #212529;
        color: #fff;
        font-size: 0.75rem;
        font-weight: 500;
        line-height: 1.35;
        white-space: normal;
        text-align: left;
        pointer-events: none;
        box-shadow: 0 4px 14px rgba(0, 0, 0, 0.25);
    }
    .oc-unmatched-offer {
        cursor: not-allowed;
    }
    .oc-unmatched-offer .js-oc-pick-value {
        cursor: not-allowed;
        text-decoration: none;
    }
</style>

<div class="container-fluid px-3" style="max-width: 1600px;">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
        <div>
            <h2 class="fw-bold mb-1">{{ $comparison->title ?: ('Poređenje #'.$comparison->id) }}</h2>
            <p class="text-muted small mb-0">
                Status: <span class="badge text-bg-{{ $comparison->status === 'ready' ? 'success' : ($comparison->status === 'failed' ? 'danger' : 'warning') }}">{{ $comparison->status }}</span>
                @if($comparison->tender) · Tender: {{ $comparison->tender->name }}@endif
                @if($comparison->project) · Projekat: {{ $comparison->project->name }}@endif
                · {{ optional($comparison->created_at)->format('d.m.Y H:i') }}
            </p>
            @if(!empty($hidePredmerPrices))
                <p class="small mb-0">Izlazna ponuda je konačno odobrena. Predmer je otvoren bez jediničnih cena i ukupnih iznosa.</p>
            @endif
            @php
                $predmerDocsHeader = is_array($comparison->meta['predmer_drive_docs'] ?? null)
                    ? $comparison->meta['predmer_drive_docs']
                    : [];
                $predmerNamesHeader = is_array($comparison->meta['predmer_file_names'] ?? null)
                    ? $comparison->meta['predmer_file_names']
                    : [];
                $predmerFilesHeader = [];
                if ($predmerDocsHeader !== []) {
                    foreach ($predmerDocsHeader as $doc) {
                        $predmerFilesHeader[] = [
                            'name' => (string) ($doc['name'] ?? 'Fajl'),
                            'url' => $doc['url'] ?? null,
                        ];
                    }
                } elseif ($predmerNamesHeader !== []) {
                    foreach ($predmerNamesHeader as $n) {
                        $predmerFilesHeader[] = ['name' => (string) $n, 'url' => null];
                    }
                } elseif ($comparison->predmer_name || $comparison->predmer_url) {
                    $predmerFilesHeader[] = [
                        'name' => (string) ($comparison->predmer_name ?: 'Drive'),
                        'url' => $comparison->predmer_url,
                    ];
                }
            @endphp
            @if($predmerFilesHeader !== [])
                <div class="small mt-1">
                    Predmer investitora:
                    @foreach($predmerFilesHeader as $pf)
                        @if(! $loop->first), @endif
                        @if(! empty($pf['url']))
                            <a href="{{ $pf['url'] }}" target="_blank" rel="noopener">{{ $pf['name'] }}</a>
                        @else
                            {{ $pf['name'] }}
                        @endif
                    @endforeach
                </div>
            @endif
            <p class="small mt-1 mb-0">Pečat: klik / Ctrl+klik / Shift+klik na jedinične te ponude (kao u Excelu), pa potvrdi — FI % ide u obračun izlazne jedinične.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('offer-comparison.index', array_filter(['tender_id' => $comparison->tender_id, 'project_id' => $comparison->project_id])) }}"
               class="btn btn-outline-secondary btn-sm">← Lista</a>
            @if($canViewLog ?? false)
                <a href="{{ route('offer-comparison.log', $comparison) }}" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-clock-history"></i> Log pripreme
                </a>
            @endif
            @if($comparison->tender_id)
                <a href="{{ route('lista-upita-ponuda', $comparison->tender_id) }}" class="btn btn-outline-secondary btn-sm">Lista upita i ponuda</a>
            @endif
        </div>
    </div>

    @if(! empty($gridPickLabel))
        <div class="alert alert-light border small py-2">Aktivno u obradi: {{ $gridPickLabel }}</div>
    @endif

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if($comparison->error_message)
        <div class="alert alert-danger">{{ $comparison->error_message }}</div>
    @endif

    <div class="alert alert-light border small mb-3">
        <strong>Napomena:</strong>
        Predmer investitora je osnova za poređenje (na tenderu obavezan).
        Tip ponude (Materijal / Rad / Rad i materijal) vidiš pored svake kolone.
        Cena <em>samo rad</em> ili <em>samo materijal</em> ostaje narandžasta dok se ne izabere i druga strana. Ponuda <em>rad i materijal</em> pokriva obe.
        Kooperant bez Excela: dodaj <strong>ručni unos</strong> JC na predmer linijama.
        Možeš i <strong>ručno dodati poziciju</strong> u predmer — ulazi u draft predmer + predračun.
        Ponude već u analizi sa neobjavljenim izlaznim draftom ne pojavljuju se u pretrazi pri novoj analizi.
        Filteri pozicija pre označavanja „ponuda dobra za slanje” dolaze kasnije.
    </div>

    @if($comparison->izlaznaInProgress())
        <div class="alert alert-warning py-2 mb-3">
            <i class="bi bi-hourglass-split"></i>
            <strong>Izrada izlazne ponude je u toku.</strong>
            @if(($comparison->izlaznaDrafts->where('status', '!=', 'published')->count() ?? 0) > 0)
                Postoji neobjavljen draft.
            @elseif($comparison->sheetStatuses->where('is_ready', true)->isNotEmpty())
                Sheet-ovi su označeni kao spremni — sačuvaj draft ili objavi kada završite.
            @endif
        </div>
    @elseif($comparison->izlaznaPublished())
        <div class="alert alert-success py-2 mb-3">
            <i class="bi bi-check-circle"></i>
            Izlazna ponuda je <strong>objavljena</strong> iz ove analize.
        </div>
    @endif

    @if($comparison->status === 'ready' || $comparison->lines->isNotEmpty())
        <div class="card mb-3">
            <div class="card-header py-2">
                <button type="button" class="btn btn-link btn-sm text-dark text-decoration-none fw-semibold p-0 collapsed" id="oc-postavka-toggle" data-bs-toggle="collapse" data-bs-target="#oc-postavka" aria-expanded="false" aria-controls="oc-postavka">
                    Postavka
                    <i class="bi bi-chevron-down"></i>
                </button>
            </div>
            <div class="collapse" id="oc-postavka">
            <div class="card-body py-3">
                {{--
                <div>
                    <div class="text-muted small">Naša vrednost (količine investitora × izabrane jc)</div>
                    <div class="fs-4 fw-bold" id="oc-total">{{ $fmtPrice($composed['total'] ?? 0) }}</div>
                    <div class="small text-muted">
                        Izabrano <span id="oc-selected-count">{{ (int) ($fillStats['filled'] ?? 0) }}</span>
                        od <span id="oc-line-count">{{ (int) ($fillStats['total'] ?? 0) }}</span> pozicija
                        · Popunjeno <span id="oc-fill-percent">{{ (int) ($fillStats['percent'] ?? 0) }}</span>%.
                        Bez klika ostaje cena iz predmera investitora.
                    </div>
                </div>
                --}}
                <div class="d-flex flex-wrap gap-2">
                    @php
                        $zipAnytime = (bool) ($canDownloadIzlaznaAnytime ?? false);
                        $zipReadyNow = $zipAnytime || ($izlaznaZipReady ?? false);
                    @endphp
                    <div class="btn-group">
                        <button type="button" id="oc-izlazna-zip" class="btn btn-success dropdown-toggle {{ $zipReadyNow ? '' : 'disabled' }}"
                                data-bs-toggle="dropdown"
                                data-zip-always="{{ $zipAnytime ? '1' : '0' }}"
                                data-href-bez="{{ route('offer-comparison.izlazna-zip', ['comparison' => $comparison, 'dodatne' => 0]) }}"
                                data-href-sa="{{ route('offer-comparison.izlazna-zip', ['comparison' => $comparison, 'dodatne' => 1]) }}"
                                aria-disabled="{{ $zipReadyNow ? 'false' : 'true' }}"
                                @if(! $zipReadyNow) disabled @endif
                                title="{{ $zipAnytime ? 'Član tima preuzima ZIP u svakom trenutku, i dok nisu izabrane sve pozicije.' : ($zipReadyNow ? 'ZIP sa Excel fajlovima predmera. Izaberite da li ulaze dodatne pozicije.' : 'Dostupno kada je za svaku poziciju izabrana ponuda za rad i za materijal, ili jedna ponuda za rad i materijal.') }}">
                            Preuzmi izlaznu (ZIP)
                        </button>
                        <ul class="dropdown-menu">
                            <li>
                                <a class="dropdown-item js-oc-izlazna-zip" data-dodatne="0"
                                   @if($zipReadyNow) href="{{ route('offer-comparison.izlazna-zip', ['comparison' => $comparison, 'dodatne' => 0]) }}" @endif>
                                    Bez dodatnih pozicija
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item js-oc-izlazna-zip" data-dodatne="1"
                                   @if($zipReadyNow) href="{{ route('offer-comparison.izlazna-zip', ['comparison' => $comparison, 'dodatne' => 1]) }}" @endif>
                                    Sa dodatnim pozicijama
                                </a>
                            </li>
                        </ul>
                    </div>
                    <form method="POST" action="{{ route('offer-comparison.izlazna-draft.save', $comparison) }}" id="oc-save-obrada-form">
                        @csrf
                        <button type="submit" class="btn btn-outline-success" title="Pravi snimak verzije obrade. Izbori cena i izmene ćelija se već čuvaju odmah; FI dolazi iz TEP 0.">
                            Sačuvaj verziju
                        </button>
                    </form>
                    @php
                        $openDraft = collect($comparison->izlaznaDrafts ?? [])
                            ->filter(fn ($draft) => ! $draft->isPublished())
                            ->sortByDesc('version_no')
                            ->first();
                    @endphp
                    @if($openDraft && $comparison->tender_id && ($canEditObrada ?? false) && ! ($izlaznaLocked ?? false))
                        <form method="POST" action="{{ route('offer-comparison.izlazna-draft.publish', [$comparison, $openDraft]) }}" class="d-flex flex-wrap align-items-center gap-1"
                              onsubmit="return confirm('Objaviti varijantu v{{ $openDraft->version_no }}? Otvoriće se forma izlazne ponude, a ZIP će biti priložen na Upload ponude.');">
                            @csrf
                            <select name="dodatne" class="form-select form-select-sm" style="width:auto;">
                                <option value="0">Bez dodatnih pozicija</option>
                                <option value="1">Sa dodatnim pozicijama</option>
                            </select>
                            <button type="submit" class="btn btn-success" title="Objavi znači potvrdu verzije.">Objavi v{{ $openDraft->version_no }}</button>
                        </form>
                    @endif
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="small text-muted mb-0">FI % (TEP 0)</span>
                        @if($marginDefined ?? false)
                            <span class="form-control form-control-sm bg-light" style="width:6.5rem;" title="Dodaje se na izabranu cenu pri upisu u predmer">{{ (int) round((float) ($marginPercent ?? 0)) }}</span>
                        @else
                            <span class="form-control form-control-sm bg-warning-subtle text-danger" style="width:auto;min-width:6.5rem;" title="Bez FI nije moguć izbor cene u predmer">Nije uneta</span>
                        @endif
                        @if($comparison->tender_id)
                            <a href="{{ route('tenders.index') }}" class="small" title="Otvori listu tendera i unesi FI % u TEP 0">Izmena na TEP 0</a>
                        @endif
                        <form method="POST" action="{{ route('offer-comparison.price-format', $comparison) }}" class="d-flex align-items-center gap-1">
                            @csrf
                            <label for="oc-price-format" class="small text-muted mb-0">Format cene</label>
                            <select name="price_format" id="oc-price-format" class="form-select form-select-sm" style="width:auto;max-width:22rem;"
                                    title="Primenjuje se na cene i ukupno posle obračuna FI"
                                    @if(!($canEditObrada ?? false) || ($izlaznaLocked ?? false)) disabled @endif
                                    onchange="this.form.submit()">
                                @foreach(\App\Support\OfferPriceFormat::options() as $formatKey => $formatOpt)
                                    <option value="{{ $formatKey }}" @selected($priceFormat === $formatKey)>{{ $formatOpt['label'] }}</option>
                                @endforeach
                            </select>
                        </form>
                        <span class="small text-muted" id="oc-autosave-hint" title="Izbori cena i izmene ćelija">Čuva se odmah</span>
                        <button type="button" class="btn btn-outline-dark" id="oc-download-obrada">
                            Preuzmi dokument obrade
                        </button>
                    </div>
                    <form method="POST" action="{{ route('offer-comparison.obrada-dokument', $comparison) }}" id="oc-obrada-download-form" class="d-none">
                        @csrf
                        <div id="oc-obrada-line-ids"></div>
                    </form>
                </div>
            @php
                $pricePicker = $priceColumnPicker ?? ['unique_headers' => [], 'recap_sheets' => []];
                $priceHeaders = collect($pricePicker['unique_headers'] ?? []);
                $priceLikeHeaders = $priceHeaders->where('is_price', true)->values();
                $otherHeaders = $priceHeaders->where('is_price', false)->values();
                $recapSheets = $pricePicker['recap_sheets'] ?? [];
            @endphp
            @if($priceHeaders->isNotEmpty() || $recapSheets !== [])
                <form method="POST" action="{{ route('offer-comparison.value-columns', $comparison) }}"
                      class="border-top mt-3 pt-3 js-oc-value-columns"
                      data-autosave="1">
                    @csrf
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <div class="small fw-semibold mb-0">Kolone predmera: opis (uparivanje), cena (FI) i formula obračuna.</div>
                        <span class="small text-muted js-oc-value-columns-hint">Čuva se odmah</span>
                    </div>
                    <p class="small text-muted mb-2">Isti nazivi kolona se prikazuju jednom. Opis pozicije i jedinična cena se biraju iz padajućih listi. Sheetovi rekapitulacije su ispod, po sheetu. Izmena se čuva odmah.</p>

                    @if($priceHeaders->isNotEmpty())
                        @php
                            $selectedUnitHeader = (string) ($priceHeaders->firstWhere('checked', true)['label'] ?? '');
                        @endphp
                        <label class="small fw-semibold mb-3 d-block">
                            Jedinična cena
                            <select name="price_headers[]" class="form-select form-select-sm mt-1" style="max-width:24rem;"
                                    @if(! ($canEditObrada ?? false) || ($izlaznaLocked ?? false)) disabled @endif>
                                <option value="">— izaberi kolonu —</option>
                                @if($priceLikeHeaders->isNotEmpty())
                                    <optgroup label="Cena / price">
                                        @foreach($priceLikeHeaders as $colHeader)
                                            <option value="{{ $colHeader['label'] }}" @selected($selectedUnitHeader === (string) $colHeader['label'])>{{ $colHeader['label'] }}</option>
                                        @endforeach
                                    </optgroup>
                                @endif
                                @if($otherHeaders->isNotEmpty())
                                    <optgroup label="Ostale kolone">
                                        @foreach($otherHeaders as $colHeader)
                                            <option value="{{ $colHeader['label'] }}" @selected($selectedUnitHeader === (string) $colHeader['label'])>{{ $colHeader['label'] }}</option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            </select>
                        </label>
                    @endif

                    @if($recapSheets !== [])
                        <div class="small fw-semibold mb-1">Sheetovi rekapitulacije</div>
                        <div class="d-flex flex-column gap-2 mb-2">
                            @foreach($recapSheets as $recapIndex => $recapSheet)
                                <div class="border rounded p-2">
                                    <div class="small fw-semibold mb-1">
                                        {{ $recapSheet['file'] !== '' ? $recapSheet['file'].' · ' : '' }}{{ $recapSheet['sheet'] !== '' ? $recapSheet['sheet'] : 'Sheet' }}
                                    </div>
                                    <input type="hidden" name="recap[{{ $recapIndex }}][key]" value="{{ $recapSheet['key'] }}">
                                    <div class="d-flex flex-wrap gap-2">
                                        @foreach($recapSheet['headers'] as $colHeader)
                                            <label class="form-check form-check-inline small mb-0">
                                                <input type="checkbox" class="form-check-input"
                                                       name="recap[{{ $recapIndex }}][indexes][]" value="{{ $colHeader['index'] }}"
                                                       @checked(!empty($colHeader['checked']))
                                                       @if(! ($canEditObrada ?? false) || ($izlaznaLocked ?? false)) disabled @endif>
                                                <span class="form-check-label">{{ $colHeader['label'] }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    @php
                        $formulaSaved = is_array($comparison->meta['price_formula'] ?? null) ? $comparison->meta['price_formula'] : [];
                        $formulaOpis = trim((string) ($formulaSaved['opis'] ?? ''));
                        $formulaJedinicna = trim((string) ($formulaSaved['jedinicna'] ?? ''));
                        $formulaKolicina = trim((string) ($formulaSaved['kolicina'] ?? ''));
                        $formulaUkupno = trim((string) ($formulaSaved['ukupno'] ?? ''));
                        if ($formulaUkupno === 'jedinicna_x_kolicina') {
                            $formulaUkupno = '';
                        }
                        $opisLikeHeaders = $priceHeaders->filter(function ($col) {
                            return \App\Support\PredmerHeaderColumns::kind((string) ($col['label'] ?? '')) === 'opis';
                        })->values();
                        if ($formulaOpis === '') {
                            $formulaOpis = (string) ($opisLikeHeaders->first()['label'] ?? '');
                        }
                        if ($formulaJedinicna === '') {
                            $formulaJedinicna = (string) ($priceLikeHeaders->firstWhere('checked', true)['label'] ?? $priceLikeHeaders->first()['label'] ?? '');
                        }
                        if ($formulaKolicina === '') {
                            $formulaKolicina = (string) ($priceHeaders->first(function ($col) {
                                $name = mb_strtolower((string) ($col['label'] ?? ''));
                                return str_contains($name, 'količ') || str_contains($name, 'kolic');
                            })['label'] ?? '');
                        }
                        if ($formulaUkupno === '') {
                            $formulaUkupno = (string) ($priceHeaders->first(function ($col) {
                                $name = mb_strtolower((string) ($col['label'] ?? ''));
                                return str_contains($name, 'ukup');
                            })['label'] ?? '');
                        }
                    @endphp
                    <div class="border rounded p-2 mt-2 bg-light">
                        <div class="small fw-semibold mb-2">Formula obračuna i uparivanje</div>
                        <div class="d-flex flex-wrap gap-3 mb-2">
                            <label class="small mb-0">
                                Opis pozicije
                                <select name="formula_opis" class="form-select form-select-sm mt-1" style="min-width:14rem;"
                                        title="Kolona po kojoj se uparuju predmer i ponuda"
                                        @if(! ($canEditObrada ?? false) || ($izlaznaLocked ?? false)) disabled @endif>
                                    <option value="">— kolona —</option>
                                    @if($opisLikeHeaders->isNotEmpty())
                                        <optgroup label="Opis / naziv">
                                            @foreach($opisLikeHeaders as $colHeader)
                                                <option value="{{ $colHeader['label'] }}" @selected($formulaOpis === $colHeader['label'])>{{ $colHeader['label'] }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endif
                                    @php
                                        $opisOtherHeaders = $priceHeaders->filter(function ($col) use ($opisLikeHeaders) {
                                            $label = (string) ($col['label'] ?? '');
                                            return ! $opisLikeHeaders->contains(fn ($o) => ($o['label'] ?? '') === $label);
                                        })->values();
                                    @endphp
                                    @if($opisOtherHeaders->isNotEmpty())
                                        <optgroup label="Ostale kolone">
                                            @foreach($opisOtherHeaders as $colHeader)
                                                <option value="{{ $colHeader['label'] }}" @selected($formulaOpis === $colHeader['label'])>{{ $colHeader['label'] }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endif
                                </select>
                            </label>
                            <label class="small mb-0">
                                Jedinična cena
                                <select name="formula_jedinicna" class="form-select form-select-sm mt-1" style="min-width:14rem;"
                                        @if(! ($canEditObrada ?? false) || ($izlaznaLocked ?? false)) disabled @endif>
                                    <option value="">— kolona —</option>
                                    @foreach($priceHeaders as $colHeader)
                                        <option value="{{ $colHeader['label'] }}" @selected($formulaJedinicna === $colHeader['label'])>{{ $colHeader['label'] }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="small mb-0">
                                Količina
                                <select name="formula_kolicina" class="form-select form-select-sm mt-1" style="min-width:14rem;"
                                        @if(! ($canEditObrada ?? false) || ($izlaznaLocked ?? false)) disabled @endif>
                                    <option value="">— kolona —</option>
                                    @foreach($priceHeaders as $colHeader)
                                        <option value="{{ $colHeader['label'] }}" @selected($formulaKolicina === $colHeader['label'])>{{ $colHeader['label'] }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="small mb-0">
                                Cena ukupno
                                <select name="formula_ukupno" class="form-select form-select-sm mt-1" style="min-width:14rem;"
                                        @if(! ($canEditObrada ?? false) || ($izlaznaLocked ?? false)) disabled @endif>
                                    <option value="">— kolona —</option>
                                    @foreach($priceHeaders as $colHeader)
                                        <option value="{{ $colHeader['label'] }}" @selected($formulaUkupno === $colHeader['label'])>{{ $colHeader['label'] }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </div>
                        <div class="small mb-0" id="oc-price-formula">
                            Uparivanje po opisu = <strong class="js-oc-formula-opis">{{ $formulaOpis !== '' ? $formulaOpis : '—' }}</strong><br>
                            Jedinična cena = <strong class="js-oc-formula-jc">{{ $formulaJedinicna !== '' ? $formulaJedinicna : '—' }}</strong><br>
                            Cena ukupno = <strong class="js-oc-formula-jc">{{ $formulaJedinicna !== '' ? $formulaJedinicna : 'jedinična cena' }}</strong>
                            × <strong class="js-oc-formula-kol">{{ $formulaKolicina !== '' ? $formulaKolicina : 'količina' }}</strong>,
                            upis u kolonu <strong class="js-oc-formula-uk">{{ $formulaUkupno !== '' ? $formulaUkupno : '—' }}</strong>
                        </div>
                        <p class="small text-muted mb-0 mt-2">
                            <strong>Opis pozicije</strong> koristi se za uparivanje predmera i ponude (zatim šifra / rb).
                            Jedinična prima cenu sa FI; količina se čita; ukupno je njihov proizvod.
                            Izmena kolone opisa ponovo uparuje stavke (čuva izabrane cene).
                        </p>
                    </div>

                </form>
            @endif
            </div>
            </div>
        </div>

        @if(($canEditObrada ?? false) && ! ($izlaznaLocked ?? false))
            <div class="mb-3">
                <button type="button" class="btn btn-sm oc-btn-rucna" data-bs-toggle="modal" data-bs-target="#ocManualBidModal">
                    Dodaj ponudu za ručnu kalkulaciju
                </button>
            </div>
            <div class="card mb-3">
                <div class="card-header py-2 small fw-semibold">
                    <button type="button" class="btn btn-link btn-sm text-dark text-decoration-none fw-semibold p-0 collapsed" id="oc-add-bid-toggle" data-bs-toggle="collapse" data-bs-target="#oc-add-bid-panel" aria-expanded="false" aria-controls="oc-add-bid-panel">
                        Dodaj ponudu u ovu obradu
                        <i class="bi bi-chevron-down"></i>
                    </button>
                </div>
                <div class="collapse" id="oc-add-bid-panel">
                <div class="card-body py-2">
                    @if(($availableListaDocs ?? collect())->isEmpty())
                        <p class="small text-muted mb-0">Nema novih dokumenata sa liste upita za ovaj tender.</p>
                    @else
                        <form method="POST" action="{{ route('offer-comparison.add-bids', $comparison) }}">
                            @csrf
                            <label class="form-label small mb-1" for="oc-add-docs">Dokumenti sa liste upita</label>
                            <select id="oc-add-docs" name="selected_dokument_ids[]" class="form-select form-select-sm mb-2" multiple size="6">
                                @foreach($availableListaDocs as $doc)
                                    <option value="{{ (int) $doc['dokument_id'] }}">{{ $doc['option_label'] ?? $doc['file_name'] }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-sm btn-dark">Dodaj u obradu</button>
                            <span class="small text-muted ms-2">Izabrane cene ostaju. Drži Ctrl za više dokumenata.</span>
                        </form>
                    @endif
                </div>
                </div>
            </div>
        @endif

        @php
            $predmerAvail = $availableSheets['predmer'] ?? [];
            $bidAvail = $availableSheets['bids'] ?? [];
            $sheetsByFile = $comparison->meta['available_sheets_by_file'] ?? [];
            $predmerByFile = $sheetsByFile['predmer'] ?? null;
            if (! is_array($predmerByFile) || $predmerByFile === []) {
                $predmerByFile = [[
                    'index' => 1,
                    'file_name' => $comparison->predmer_name ?: 'Predmer',
                    'sheets' => $predmerAvail,
                ]];
            }
            $bidSheetsByFile = is_array($sheetsByFile['bids'] ?? null) ? $sheetsByFile['bids'] : [];
            $predmerSelected = $comparison->predmerSheets() ?? $predmerAvail;
            $sheetStatusMap = $sheetStatusMap ?? [];
            $sheetReadyUrl = route('offer-comparison.sheet-ready', $comparison);
            $hasBidSheets = collect($bidAvail)->flatten()->isNotEmpty();
            $offerHasManySheets = false;
            foreach ($comparison->bids as $sheetBid) {
                if (count($bidAvail[(string) $sheetBid->id] ?? []) > 1) {
                    $offerHasManySheets = true;
                    break;
                }
            }
        @endphp
        @if(!empty($predmerAvail) || $hasBidSheets)
            <form method="POST" action="{{ route('offer-comparison.sheets', $comparison) }}" id="oc-sheet-filter-form" class="d-none">
                @csrf
            </form>
        @endif
        @if($hasBidSheets)
        <div class="card mb-3 border-secondary">
            <div class="card-header py-2 small fw-semibold d-flex justify-content-between align-items-center flex-wrap gap-2">
                <button type="button" class="btn btn-link btn-sm text-dark text-decoration-none fw-semibold p-0 {{ $offerHasManySheets ? '' : 'collapsed' }}" id="oc-sheet-panel-toggle" data-bs-toggle="collapse" data-bs-target="#oc-sheet-panel" aria-expanded="{{ $offerHasManySheets ? 'true' : 'false' }}" aria-controls="oc-sheet-panel">
                    Sheetovi ponuda
                    <i class="bi bi-chevron-down"></i>
                </button>
                @php
                    $allSheetKeys = collect();
                    foreach ($comparison->bids as $b) {
                        foreach ($bidAvail[(string) $b->id] ?? [] as $s) {
                            $allSheetKeys->push(\App\Models\OfferComparisonSheetStatus::lookupKey(\App\Models\OfferComparisonSheetStatus::bidKey($b->id), $s));
                        }
                    }
                    $readyCount = $allSheetKeys->filter(fn ($k) => !empty($sheetStatusMap[$k]?->is_ready))->count();
                    $totalSheets = $allSheetKeys->count();
                @endphp
                <span class="badge text-bg-{{ $readyCount === $totalSheets && $totalSheets > 0 ? 'success' : 'secondary' }}">
                    Spremano {{ $readyCount }}/{{ $totalSheets }}
                </span>
            </div>
            <div class="collapse {{ $offerHasManySheets ? 'show' : '' }}" id="oc-sheet-panel">
            <div class="card-body py-2 small">
                <p class="text-muted mb-2">Isključi sheet ponude koji ne ulazi u poređenje. Ako Excel ima više sheetova, upari svaki sa sheetom predmera — stavke tog sheeta porede se samo sa tim delom predmera. Prazan izbor znači ceo predmer.</p>

                @foreach($comparison->bids as $bid)
                    @php
                        $sheets = $bidAvail[(string) $bid->id] ?? [];
                        $bidFileMeta = $bidSheetsByFile[(string) $bid->id] ?? null;
                        $bidFileName = (string) ($bidFileMeta['file_name'] ?? $bid->file_name ?? '');
                    @endphp
                    @continue(empty($sheets))
                    @php
                        $savedBidSheets = $bid->selected_sheets;
                        $bidSheetsChosen = is_array($savedBidSheets);
                        $savedSheetPairs = is_array($bid->meta['sheet_pairs'] ?? null) ? $bid->meta['sheet_pairs'] : [];
                    @endphp
                    <input form="oc-sheet-filter-form" type="hidden" name="bid_sheet_scope[]" value="{{ $bid->id }}">
                    <div class="mb-3">
                        <div class="fw-semibold mb-1">
                            {{ $bid->displayLabel() }} — sheet-ovi
                            <span class="fw-normal text-muted js-oc-bid-worker" data-bid-id="{{ $bid->id }}" style="font-size:0.8rem;">
                                · Obrađuje: {{ $bid->workedByUser?->name ?: '—' }}
                            </span>
                        </div>
                        @if($bidFileName !== '')
                            <div class="text-muted mb-2" style="font-size:0.78rem;">
                                Excel: <span class="text-dark fw-semibold text-break">{{ $bidFileName }}</span>
                            </div>
                        @endif
                        <div class="d-flex flex-column gap-2">
                            @foreach($sheets as $sheetIndex => $sheet)
                                @php
                                    $stKey = \App\Models\OfferComparisonSheetStatus::lookupKey(\App\Models\OfferComparisonSheetStatus::bidKey($bid->id), $sheet);
                                    $st = $sheetStatusMap[$stKey] ?? null;
                                    $isReady = (bool) ($st?->is_ready);
                                    $sheetOn = ! $bidSheetsChosen || in_array((string) $sheet, array_map('strval', $savedBidSheets), true);
                                    $pairedPredmer = (string) ($savedSheetPairs[$sheet] ?? '');
                                @endphp
                                <div class="d-flex flex-wrap align-items-center gap-2 border rounded px-2 py-1 {{ $isReady ? 'border-success bg-success-subtle' : '' }}">
                                    <label class="form-check mb-0">
                                        <input form="oc-sheet-filter-form" class="form-check-input" type="checkbox" name="bid_sheets[{{ $bid->id }}][]" value="{{ $sheet }}" @checked($sheetOn)>
                                        <span class="form-check-label">{{ $sheet }}</span>
                                    </label>
                                    <input form="oc-sheet-filter-form" type="hidden" name="bid_sheet_pair[{{ $bid->id }}][{{ $sheetIndex }}][sheet]" value="{{ $sheet }}">
                                    <label class="d-flex align-items-center gap-1 mb-0 text-muted">
                                        <span>Upari sa</span>
                                        <select form="oc-sheet-filter-form" name="bid_sheet_pair[{{ $bid->id }}][{{ $sheetIndex }}][predmer]" class="form-select form-select-sm" style="width:auto;max-width:16rem;">
                                            <option value="">Ceo predmer</option>
                                            @foreach($predmerAvail as $predmerSheet)
                                                @php
                                                    $predmerShort = preg_match('/^F\d+:\s*(.+)$/u', (string) $predmerSheet, $pm) ? $pm[1] : $predmerSheet;
                                                @endphp
                                                <option value="{{ $predmerSheet }}" @selected($pairedPredmer === (string) $predmerSheet)>{{ $predmerShort }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <form method="POST" action="{{ $sheetReadyUrl }}" class="ms-auto">
                                        @csrf
                                        <input type="hidden" name="source" value="bid">
                                        <input type="hidden" name="bid_id" value="{{ $bid->id }}">
                                        <input type="hidden" name="sheet_name" value="{{ $sheet }}">
                                        <input type="hidden" name="is_ready" value="{{ $isReady ? 0 : 1 }}">
                                        <button type="submit" class="btn btn-sm {{ $isReady ? 'btn-outline-success' : 'btn-outline-secondary' }}">
                                            {{ $isReady ? 'Spreman ✓' : 'Označi spreman' }}
                                        </button>
                                    </form>
                                    @if($isReady)
                                        <span class="text-muted" style="font-size:0.75rem;">
                                            Spremno: {{ $st?->readyByUser?->name ?? '—' }}
                                            @if($st?->ready_at) · {{ $st->ready_at->format('d.m. H:i') }}@endif
                                        </span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach

                <button form="oc-sheet-filter-form" type="submit" class="btn btn-sm btn-outline-dark"
                        onclick="return confirm('Primeniti izabrane sheetove ponuda i uparivanje sa predmerom? Poređenje se računa ponovo i izbor cena se resetuje.');">
                    Primeni sheet-ove i upari
                </button>
            </div>
            </div>
        </div>
        @endif

        @if($comparison->bids->isNotEmpty())
        <div class="card mb-3">
            <div class="card-header py-2 small fw-semibold d-flex justify-content-between align-items-center flex-wrap gap-2">
                <button type="button" class="btn btn-link btn-sm text-dark text-decoration-none fw-semibold p-0 collapsed" id="oc-bid-docs-toggle" data-bs-toggle="collapse" data-bs-target="#oc-bid-docs" aria-expanded="false" aria-controls="oc-bid-docs">
                    Ponude u obradi
                    <i class="bi bi-chevron-down"></i>
                </button>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="text-muted fw-normal" id="oc-bid-docs-visible">U predmeru: {{ $comparison->bids->count() }}/{{ $comparison->bids->count() }}</span>
                    @if($comparison->tender_id && ! empty($aiDocComments['analiza_id']))
                        <a class="small" href="{{ route('tenders.analiza-dokumentacije.show', [$comparison->tender_id, $aiDocComments['analiza_id']]) }}">Cela AI analiza</a>
                    @endif
                </div>
            </div>
            <div class="collapse" id="oc-bid-docs">
            <div class="card-body py-2">
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <thead>
                            <tr>
                                <th>Naziv</th>
                                <th>Link</th>
                                <th>Komentari</th>
                                <th>Dodatni komentar</th>
                                <th>Popunjeno</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($comparison->bids as $bid)
                                @php
                                    $picked = (int) (($fillStats['bid_counts'][(int) $bid->id] ?? 0));
                                    $allLines = max(1, (int) ($fillStats['total'] ?? 0));
                                    $bidPercent = (int) ($fillStats['total'] ?? 0) > 0
                                        ? (int) round(100 * $picked / $allLines)
                                        : 0;
                                    $teamComments = $bidTeamComments[(int) $bid->id] ?? [];
                                @endphp
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-start gap-2">
                                            <button type="button"
                                                    class="btn btn-sm btn-link text-dark p-0 js-oc-bid-eye"
                                                    data-bid-id="{{ $bid->id }}"
                                                    data-hidden="0"
                                                    title="Sakrij u predmeru"
                                                    aria-label="Sakrij u predmeru">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                            <div>
                                                <div class="fw-semibold">{{ $bid->displayLabel() }}</div>
                                                @if($bid->file_name)
                                                    <div class="small text-muted">{{ $bid->file_name }}</div>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        @if($bid->file_url)
                                            <a href="{{ $bid->file_url }}" target="_blank" rel="noopener">Otvori fajl</a>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td style="min-width:220px;">
                                        @if($teamComments === [])
                                            <span class="small text-muted">Nema komentara direktora ni tima.</span>
                                        @else
                                            @foreach($teamComments as $note)
                                                <div class="small mb-2">
                                                    @if(! empty($note['who']))
                                                        <span class="badge {{ ($note['who'] ?? '') === 'Direktor' ? 'text-bg-dark' : 'text-bg-secondary' }}">{{ $note['who'] }}</span>
                                                    @endif
                                                    @if(! empty($note['status']))
                                                        <span class="badge {{ $note['badge'] ?? 'bg-secondary' }}">{{ $note['status'] }}</span>
                                                    @endif
                                                    @if(! empty($note['user']))
                                                        <span class="fw-semibold">{{ $note['user'] }}</span>
                                                    @endif
                                                    <div style="white-space:pre-wrap;">{{ $note['text'] }}</div>
                                                </div>
                                            @endforeach
                                        @endif
                                    </td>
                                    <td style="min-width:200px;">
                                        @if(filled($bid->comment))
                                            <div class="small mb-1">{{ $bid->comment }}</div>
                                        @endif
                                        @if(($canEditObrada ?? false) && ! ($izlaznaLocked ?? false))
                                            <button type="button" class="btn btn-sm btn-outline-dark" data-bs-toggle="collapse" data-bs-target="#oc-bid-comment-{{ $bid->id }}">
                                                {{ filled($bid->comment) ? 'Izmeni komentar' : 'Dodatni komentar' }}
                                            </button>
                                            <div class="collapse mt-1 {{ $errors->has('comment') ? 'show' : '' }}" id="oc-bid-comment-{{ $bid->id }}">
                                                <form method="POST" action="{{ route('offer-comparison.bids.comment', [$comparison, $bid]) }}">
                                                    @csrf
                                                    <textarea name="comment" class="form-control form-control-sm mb-1" rows="2" maxlength="5000">{{ $bid->comment }}</textarea>
                                                    <button type="submit" class="btn btn-sm btn-dark">Sačuvaj</button>
                                                </form>
                                            </div>
                                        @elseif(! filled($bid->comment))
                                            <span class="small text-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="js-oc-bid-percent" data-bid-id="{{ $bid->id }}">{{ $bidPercent }}%</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            </div>
        </div>
        @endif

        @php
            $gapRows = collect($rows)->filter(fn ($r) => ! empty($r['fali_materijal']) || ! empty($r['fali_izvodjenje']));
            $gapsByFile = $gapRows->groupBy(fn ($r) => trim((string) ($r['source_file'] ?? '')) !== '' ? $r['source_file'] : 'Bez fajla');
        @endphp
        <div id="oc-fali-materijal-summary"
             class="alert alert-warning py-2 mb-3 {{ $missingMaterijalCount > 0 ? '' : 'd-none' }}">
            <div>
                <i class="bi bi-exclamation-triangle"></i>
                Izabrana je cena <strong>samo rad</strong> ili <strong>samo materijal</strong> na
                <strong id="oc-fali-materijal-count">{{ $missingMaterijalCount }}</strong>
                pozicija. Narandžasto je dok se ne izabere i druga strana, ili ponuda koja ima i rad i materijal.
            </div>
            <ul class="mb-0 mt-2 small" id="oc-fali-materijal-files">
                @foreach($gapsByFile as $fileName => $fileRows)
                    <li>
                        <span class="fw-semibold">{{ $fileName }}</span>
                        @foreach($fileRows as $gr)
                            @php
                                $gapLabel = trim((string) ($gr['sifra'] ?? ''));
                                if (! empty($gr['redni_broj'])) {
                                    $gapLabel = $gapLabel !== '' ? $gapLabel.' / rb '.$gr['redni_broj'] : 'rb '.$gr['redni_broj'];
                                }
                                $gapReason = ! empty($gr['fali_materijal']) ? 'fali materijal' : 'fali izvođenje';
                                $gapSheet = trim((string) ($gr['source_sheet'] ?? ''));
                            @endphp
                            <span class="badge text-bg-warning ms-1">{{ $gapLabel !== '' ? $gapLabel : 'pozicija' }}{{ $gapSheet !== '' ? ' · '.$gapSheet : '' }} · {{ $gapReason }}</span>
                        @endforeach
                    </li>
                @endforeach
            </ul>
        </div>

        @if($manualBids->isNotEmpty())
        <div class="card mb-3">
            <div class="card-header py-2 small fw-semibold">Ručni unos cena (bez Excela)</div>
            <div class="card-body py-2">
                <div class="d-flex flex-wrap gap-2">
                    @foreach($manualBids as $mBid)
                        <button type="button" class="btn btn-sm btn-outline-primary js-oc-open-manual-lines"
                                data-bid-id="{{ $mBid->id }}"
                                data-bid-label="{{ $mBid->displayLabel() }}">
                            Unesi JC: {{ $mBid->displayLabel() }}
                            @if($mBid->tipAngazovanjaLabel())
                                <span class="badge {{ $mBid->tipBadgeClass() }}">{{ $mBid->tipAngazovanjaLabel() }}</span>
                            @endif
                        </button>
                    @endforeach
                </div>
            </div>
        </div>
        @endif

        @php
            $predmerFileFilterOptions = [];
            $byFileMeta = $comparison->meta['available_sheets_by_file']['predmer'] ?? null;
            if (is_array($byFileMeta)) {
                foreach ($byFileMeta as $fg) {
                    $fn = trim((string) ($fg['file_name'] ?? ''));
                    if ($fn !== '') {
                        $predmerFileFilterOptions[$fn] = $fn;
                    }
                }
            }
            foreach ($rows as $r) {
                $fn = trim((string) ($r['source_file'] ?? ''));
                if ($fn !== '') {
                    $predmerFileFilterOptions[$fn] = $fn;
                }
            }
            $predmerFileFilterOptions = array_values($predmerFileFilterOptions);
            $fileFillCounts = [];
            $sheetFillCounts = [];
            foreach ($rows as $r) {
                if (! empty($r['van_obrade']) || ! empty($r['nije_pozicija'])) {
                    continue;
                }
                $fn = trim((string) ($r['source_file'] ?? ''));
                $key = $fn !== '' ? $fn : '__other__';
                if (! isset($fileFillCounts[$key])) {
                    $fileFillCounts[$key] = ['total' => 0, 'filled' => 0];
                }
                $fileFillCounts[$key]['total']++;
                $rowFilled = ! empty($r['selected_bid_id']) || ! empty($r['selected_rad_bid_id']) || ! empty($r['selected_materijal_bid_id']);
                if ($rowFilled) {
                    $fileFillCounts[$key]['filled']++;
                }
                $sheetName = trim((string) ($r['source_sheet'] ?? ''));
                if ($sheetName !== '') {
                    $sheetKey = $fn.'|'.$sheetName;
                    if (! isset($sheetFillCounts[$sheetKey])) {
                        $sheetFillCounts[$sheetKey] = ['total' => 0, 'filled' => 0];
                    }
                    $sheetFillCounts[$sheetKey]['total']++;
                    if ($rowFilled) {
                        $sheetFillCounts[$sheetKey]['filled']++;
                    }
                }
            }
            $sheetsByPredmerFile = [];
            foreach (($predmerByFile ?? []) as $fg) {
                $fgName = trim((string) ($fg['file_name'] ?? ''));
                if ($fgName === '') {
                    continue;
                }
                $sheetsByPredmerFile[$fgName] = is_array($fg['sheets'] ?? null) ? $fg['sheets'] : [];
            }
            $showFileVisibilityFilter = count($predmerFileFilterOptions) > 1
                || (count($predmerFileFilterOptions) === 1 && collect($rows)->contains(fn ($r) => trim((string) ($r['source_file'] ?? '')) === ''));
        @endphp
        @if($showFileVisibilityFilter || count($predmerFileFilterOptions) > 0)
            @php
                $aiStatus = $aiDocComments['status'] ?? 'missing';
                $aiAnalyzedFiles = $aiDocComments['analyzed_files'] ?? [];
                $aiByFile = $aiDocComments['by_file'] ?? [];
                $aiProjectDocs = $aiDocComments['project'] ?? [];
                $tdFilled = 0;
                $tdTotal = 0;
                foreach ($fileFillCounts as $c) {
                    $tdFilled += (int) ($c['filled'] ?? 0);
                    $tdTotal += (int) ($c['total'] ?? 0);
                }
                $tdPct = $tdTotal > 0 ? (int) round(100 * $tdFilled / $tdTotal) : 0;
                $tdBadge = ($tdTotal > 0 && $tdFilled === $tdTotal) ? 'text-bg-success' : ($tdFilled > 0 ? 'text-bg-primary' : 'text-bg-secondary');
                $tdFileCount = count($predmerFileFilterOptions) + ((($fileFillCounts['__other__']['total'] ?? 0) > 0) ? 1 : 0);
                $tdMarginFactor = ($marginDefined ?? false) ? (1 + ((float) ($marginPercent ?? 0) / 100)) : 1.0;
                $tdComposedByLine = collect($composed['lines'] ?? [])->keyBy(fn ($line) => (int) ($line['line_id'] ?? 0));
                $tdValueColumns = is_array($comparison->meta['value_columns'] ?? null) ? $comparison->meta['value_columns'] : [];
                $tdPriceFormat = $priceFormat ?? \App\Support\OfferPriceFormat::normalize($comparison->meta['price_format'] ?? null);
                $tdValueWithMargin = 0.0;
                foreach ($rows as $tdRow) {
                    if (! empty($tdRow['van_obrade']) || ! empty($tdRow['nije_pozicija'])) {
                        continue;
                    }
                    $tdLine = $tdComposedByLine->get((int) ($tdRow['line_id'] ?? 0));
                    if (! is_array($tdLine) || empty($tdLine['source_bid_id']) || ($tdLine['cena'] ?? null) === null || $tdLine['cena'] === '') {
                        continue;
                    }
                    $tdQty = null;
                    $tdColKey = trim((string) ($tdRow['source_file'] ?? '')).'||'.trim((string) ($tdRow['source_sheet'] ?? ''));
                    $tdQtyIndex = is_array($tdValueColumns[$tdColKey] ?? null) ? ($tdValueColumns[$tdColKey]['kolicina'] ?? null) : null;
                    $tdCells = is_array($tdRow['grid_cells'] ?? null) ? $tdRow['grid_cells'] : [];
                    if ($tdQtyIndex !== null && $tdQtyIndex !== '' && array_key_exists((int) $tdQtyIndex, $tdCells)) {
                        $tdQty = \App\Support\LocalizedNumber::parse($tdCells[(int) $tdQtyIndex] ?? null);
                    }
                    if ($tdQty === null && ($tdLine['kolicina'] ?? null) !== null && $tdLine['kolicina'] !== '') {
                        $tdQty = (float) $tdLine['kolicina'];
                    }
                    if ($tdQty === null && ($tdRow['predmer_kolicina'] ?? null) !== null && $tdRow['predmer_kolicina'] !== '') {
                        $tdQty = (float) $tdRow['predmer_kolicina'];
                    }
                    if ($tdQty === null) {
                        continue;
                    }
                    $tdUnit = \App\Support\OfferPriceFormat::round((float) $tdLine['cena'] * $tdMarginFactor, $tdPriceFormat);
                    $tdAmount = round($tdQty * $tdUnit, 4);
                    $tdValueWithMargin += $tdAmount;
                }
            @endphp
            <div class="card mb-3" id="oc-tender-docs">
                <div class="card-header py-2 small fw-semibold d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <button type="button" class="btn btn-link btn-sm text-dark text-decoration-none fw-semibold p-0 collapsed" id="oc-tender-docs-toggle" data-bs-toggle="collapse" data-bs-target="#oc-tender-docs-files" aria-expanded="false" aria-controls="oc-tender-docs-files">
                        Tenderska dokumentacija
                        <i class="bi bi-chevron-down"></i>
                    </button>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="badge {{ $tdBadge }}" id="oc-tender-docs-fill">Popunjeno {{ $tdFilled }}/{{ $tdTotal }} · {{ $tdPct }}%</span>
                        <span class="badge text-bg-dark" id="oc-tender-docs-sum" title="Ukupna vrednost izabranih pozicija sa FI">{{ !empty($hidePredmerPrices) ? '—' : $fmtPrice($tdValueWithMargin) }}</span>
                        <span class="text-muted fw-normal" id="oc-tender-docs-included">U predmeru: {{ $tdFileCount }}/{{ $tdFileCount }}</span>
                        @if($aiStatus !== 'done')
                            <span class="badge text-bg-warning">{{ $aiStatus === 'processing' ? 'AI analiza u toku' : 'AI analiza nije odrađena' }}</span>
                        @endif
                        <button type="button" class="btn btn-sm btn-outline-dark" data-bs-toggle="collapse" data-bs-target="#oc-tender-docs-comments" aria-expanded="false" aria-controls="oc-tender-docs-comments">
                            Čitaj komentare
                        </button>
                    </div>
                </div>
                <div class="collapse" id="oc-tender-docs-comments">
                    <div class="card-body py-2 border-bottom small">
                        @if($aiStatus !== 'done')
                            <div class="alert alert-warning py-2 mb-0">
                                {{ $aiStatus === 'processing' ? 'AI analiza dokumentacije je u toku.' : 'AI analiza dokumentacije nije odrađena.' }}
                            </div>
                        @else
                            @if($aiProjectDocs !== [])
                                <div class="fw-semibold mb-1">Ceo projekat</div>
                                @foreach($aiProjectDocs as $finding)
                                    <div class="mb-2">
                                        <span class="badge text-bg-{{ ($finding['severity'] ?? '') === 'high' ? 'danger' : (($finding['severity'] ?? '') === 'low' ? 'secondary' : 'warning') }}">{{ $finding['severity'] ?? '' }}</span>
                                        <span class="fw-semibold">{{ $finding['title'] ?? '' }}</span>
                                        @if(! empty($finding['reason']))
                                            <div class="text-muted">{{ $finding['reason'] }}</div>
                                        @endif
                                        @if(! empty($finding['suggestion']))
                                            <div>Predlog: {{ $finding['suggestion'] }}</div>
                                        @endif
                                    </div>
                                @endforeach
                            @endif
                            @foreach($predmerFileFilterOptions as $fileOpt)
                                @php
                                    $aiFileKey = mb_strtolower((string) (preg_replace('/\.[^.]+$/', '', basename($fileOpt)) ?? $fileOpt));
                                    $aiFileDone = isset($aiAnalyzedFiles[$aiFileKey]);
                                    $aiFileFindings = $aiByFile[$aiFileKey] ?? [];
                                @endphp
                                <div class="mb-2">
                                    <div class="fw-semibold text-break">{{ $fileOpt }}</div>
                                    @if(! $aiFileDone)
                                        <span class="badge text-bg-warning">AI nije odrađeno</span>
                                    @elseif($aiFileFindings === [])
                                        <span class="text-muted">Nema AI komentara za ovaj fajl.</span>
                                    @else
                                        @foreach($aiFileFindings as $finding)
                                            <div class="mb-1">
                                                <span class="badge text-bg-{{ ($finding['severity'] ?? '') === 'high' ? 'danger' : (($finding['severity'] ?? '') === 'low' ? 'secondary' : 'warning') }}">{{ $finding['severity'] ?? '' }}</span>
                                                <span class="fw-semibold">{{ $finding['title'] ?? '' }}</span>
                                                @if(! empty($finding['reason']))
                                                    <div class="text-muted">{{ $finding['reason'] }}</div>
                                                @endif
                                                @if(! empty($finding['suggestion']))
                                                    <div>Predlog: {{ $finding['suggestion'] }}</div>
                                                @endif
                                            </div>
                                        @endforeach
                                    @endif
                                </div>
                            @endforeach
                            @if($comparison->tender_id && ! empty($aiDocComments['analiza_id']))
                                <a class="small" href="{{ route('tenders.analiza-dokumentacije.show', [$comparison->tender_id, $aiDocComments['analiza_id']]) }}">Cela AI analiza</a>
                            @endif
                        @endif
                    </div>
                </div>
                <div class="collapse" id="oc-tender-docs-files">
                    <div class="card-body py-2">
                        <div class="small text-muted mb-2">Jedan Excel fajl, ispod njega njegovi sheetovi. Čekboks fajla ga uključuje u prikaz predmera. Čekboks sheeta određuje da li taj sheet ulazi u poređenje. Komentar sheeta vidi ceo tenderski tim. Ko na sheetu poveže poziciju sa ponudom ulazi na listu Obrađuju.</div>
            <div class="d-flex flex-column gap-2 small" id="cmp-file-filters">
                @foreach($predmerFileFilterOptions as $fileOpt)
                    @php
                        $ff = $fileFillCounts[$fileOpt] ?? ['total' => 0, 'filled' => 0];
                        $ffPct = $ff['total'] > 0 ? (int) round(100 * $ff['filled'] / $ff['total']) : 0;
                        $ffDone = $ff['total'] > 0 && $ff['filled'] === $ff['total'];
                        $ffBadge = $ffDone ? 'text-bg-success' : ($ff['filled'] > 0 ? 'text-bg-primary' : 'text-bg-secondary');
                        $aiFileKey = mb_strtolower((string) (preg_replace('/\.[^.]+$/', '', basename($fileOpt)) ?? $fileOpt));
                        $aiFileDone = $aiStatus === 'done' && isset($aiAnalyzedFiles[$aiFileKey]);
                        $fileSheets = $sheetsByPredmerFile[$fileOpt] ?? [];
                    @endphp
                    <div class="border rounded p-2 bg-white">
                        <label class="form-check mb-0 d-flex flex-wrap align-items-center gap-2">
                            <input class="form-check-input js-oc-file-filter mt-0" type="checkbox" value="{{ $fileOpt }}" checked>
                            <span class="form-check-label fw-semibold text-break" title="{{ $fileOpt }}">{{ $fileOpt }}</span>
                            <span class="badge {{ $ffBadge }} js-oc-file-fill" data-file-key="{{ $fileOpt }}">Popunjeno {{ $ff['filled'] }}/{{ $ff['total'] }} · {{ $ffPct }}%</span>
                            <span class="badge text-bg-dark js-oc-file-sum" data-file-key="{{ $fileOpt }}" title="Zbir izabranih pozicija">{{ !empty($hidePredmerPrices) ? '—' : $fmtPrice(($selectedValue['by_file'][$fileOpt] ?? 0)) }}</span>
                            <span class="badge text-bg-success js-oc-file-popunjeno" data-file-key="{{ $fileOpt }}" @if(! $ffDone) hidden @endif>POPUNJENO</span>
                            @if(! $aiFileDone)
                                <span class="badge text-bg-warning">{{ $aiStatus === 'processing' ? 'AI u toku' : 'AI nije odrađeno' }}</span>
                            @endif
                        </label>
                        @if($fileSheets !== [])
                            <div class="d-flex flex-column gap-1 mt-2 ms-4">
                                @foreach($fileSheets as $sheet)
                                    @php
                                        $stKey = \App\Models\OfferComparisonSheetStatus::lookupKey('predmer', $sheet);
                                        $sheetShort = preg_match('/^F\d+:\s*(.+)$/u', (string) $sheet, $m) ? $m[1] : $sheet;
                                        $stShortKey = \App\Models\OfferComparisonSheetStatus::lookupKey('predmer', $sheetShort);
                                        $st = ($sheetStatusMap ?? [])[$stKey] ?? null;
                                        $stShort = ($sheetShort !== $sheet) ? (($sheetStatusMap ?? [])[$stShortKey] ?? null) : null;
                                        $isReady = (bool) ($st?->is_ready || $stShort?->is_ready);
                                        $workedPeople = ($sheetWorkerLabels ?? [])[$stKey] ?? ($sheetWorkerLabels ?? [])[$stShortKey] ?? [];
                                        if ($workedPeople === []) {
                                            $fallbackWorker = $st?->workedByUser?->name ?? $stShort?->workedByUser?->name;
                                            $workedPeople = $fallbackWorker ? [$fallbackWorker] : [];
                                        }
                                        $workedName = $workedPeople !== [] ? implode(', ', $workedPeople) : '—';
                                        $readyName = $st?->readyByUser?->name ?? $stShort?->readyByUser?->name;
                                        $readyAt = $st?->ready_at ?? $stShort?->ready_at;
                                        $popKeys = $fillStats['popunjeno'] ?? [];
                                        $isPopunjeno = in_array($fileOpt.'|'.$sheetShort, $popKeys, true)
                                            || in_array($fileOpt.'|'.$sheet, $popKeys, true)
                                            || in_array('|'.$sheetShort, $popKeys, true)
                                            || in_array('|'.$sheet, $popKeys, true);
                                        $sf = $sheetFillCounts[$fileOpt.'|'.$sheetShort] ?? $sheetFillCounts[$fileOpt.'|'.$sheet] ?? ['total' => 0, 'filled' => 0];
                                        $sfPct = $sf['total'] > 0 ? (int) round(100 * $sf['filled'] / $sf['total']) : 0;
                                        $sfBadge = ($sf['total'] > 0 && $sf['filled'] === $sf['total']) ? 'text-bg-success' : ($sf['filled'] > 0 ? 'text-bg-primary' : 'text-bg-secondary');
                                        $sheetRole = $comparison->sheetRole($fileOpt, $sheet) ?: $comparison->sheetRole($fileOpt, $sheetShort);
                                        $sheetVanObrade = in_array($sheetRole, \App\Models\OfferComparison::SHEET_ROLES_OUTSIDE_OBRADA, true);
                                    @endphp
                                    <div class="d-flex flex-wrap align-items-center gap-2 border rounded px-2 py-1 {{ $isReady ? 'border-success bg-success-subtle' : '' }}">
                                        <label class="form-check mb-0">
                                            <input form="oc-sheet-filter-form" class="form-check-input" type="checkbox" name="predmer_sheets[]" value="{{ $sheet }}"
                                                   @checked(in_array($sheet, $predmerSelected ?? [], true))>
                                            <span class="form-check-label">{{ $sheetShort }}</span>
                                        </label>
                                        @if($sheetVanObrade)
                                            <span class="badge text-bg-secondary">van obrade</span>
                                        @else
                                            <span class="badge {{ $sfBadge }} js-oc-sheet-fill"
                                                  data-file-key="{{ $fileOpt }}"
                                                  data-sheet-key="{{ $sheet }}"
                                                  data-sheet-short="{{ $sheetShort }}">{{ $sf['filled'] }}/{{ $sf['total'] }} · {{ $sfPct }}%</span>
                                        @endif
                                        <span class="badge text-bg-success js-oc-popunjeno"
                                              data-popunjeno-file="{{ $fileOpt }}"
                                              data-popunjeno-sheet="{{ $sheetShort }}"
                                              data-popunjeno-raw="{{ $sheet }}"
                                              @if(! $isPopunjeno) hidden @endif>POPUNJENO</span>
                                        <span class="text-muted js-oc-worked" style="font-size:0.75rem;"
                                              data-worked-file="{{ $fileOpt }}"
                                              data-worked-sheet="{{ $sheetShort }}"
                                              data-worked-raw="{{ $sheet }}">Obrađuju: {{ $workedName }} · nije zaključano</span>
                                        <form method="POST" action="{{ $sheetReadyUrl ?? route('offer-comparison.sheet-ready', $comparison) }}" class="ms-auto">
                                            @csrf
                                            <input type="hidden" name="source" value="predmer">
                                            <input type="hidden" name="sheet_name" value="{{ $sheet }}">
                                            <input type="hidden" name="is_ready" value="{{ $isReady ? 0 : 1 }}">
                                            <button type="submit" class="btn btn-sm {{ $isReady ? 'btn-outline-success' : 'btn-outline-secondary' }}">
                                                {{ $isReady ? 'Spreman ✓' : 'Označi spreman' }}
                                            </button>
                                        </form>
                                        @if($isReady)
                                            <span class="text-muted" style="font-size:0.75rem;">
                                                Spremno: {{ $readyName ?: '—' }}
                                                @if($readyAt) · {{ $readyAt->format('d.m. H:i') }}@endif
                                            </span>
                                        @endif
                                        @php
                                            $sheetNotes = ($sheetComments ?? [])[$fileOpt.'||'.$sheet]
                                                ?? ($sheetComments ?? [])[$fileOpt.'||'.$sheetShort]
                                                ?? [];
                                        @endphp
                                        <div class="w-100 mt-1">
                                            @php
                                                $sheetRole = $sheetRole ?? ($comparison->sheetRole($fileOpt, $sheet) ?: $comparison->sheetRole($fileOpt, $sheetShort));
                                            @endphp
                                            @if(($canEditObrada ?? false) && ! ($izlaznaLocked ?? false))
                                                <form method="POST" action="{{ route('offer-comparison.sheet-material-only', $comparison) }}" class="d-inline-flex align-items-center gap-2">
                                                    @csrf
                                                    <input type="hidden" name="file_name" value="{{ $fileOpt }}">
                                                    <input type="hidden" name="sheet_name" value="{{ $sheet }}">
                                                    <label class="small text-muted mb-0">Oznaka</label>
                                                    <select name="role" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                                                        <option value="">Bez oznake</option>
                                                        @foreach(\App\Models\OfferComparison::SHEET_ROLES as $roleKey => $roleLabel)
                                                            <option value="{{ $roleKey }}" @selected($sheetRole === $roleKey)>{{ $roleLabel }}</option>
                                                        @endforeach
                                                    </select>
                                                </form>
                                            @elseif($sheetRole)
                                                <span class="badge text-bg-info">{{ \App\Models\OfferComparison::SHEET_ROLES[$sheetRole] }}</span>
                                            @endif
                                            @foreach($sheetNotes as $note)
                                                <div class="small mt-1">
                                                    <span class="fw-semibold">{{ $note['name'] ?? '' }}</span>
                                                    @if(! empty($note['at']))
                                                        <span class="text-muted">{{ $note['at'] }}</span>
                                                    @endif
                                                    <div style="white-space:pre-wrap;">{{ $note['text'] ?? '' }}</div>
                                                </div>
                                            @endforeach
                                            @if(($canEditObrada ?? false) && ! ($izlaznaLocked ?? false))
                                                <form method="POST" action="{{ route('offer-comparison.sheet-comment', $comparison) }}" class="d-flex flex-wrap gap-1 mt-1">
                                                    @csrf
                                                    <input type="hidden" name="file_name" value="{{ $fileOpt }}">
                                                    <input type="hidden" name="sheet_name" value="{{ $sheet }}">
                                                    <input type="text" name="comment" class="form-control form-control-sm" maxlength="2000" placeholder="Komentar sheeta" required style="min-width:12rem;flex:1;">
                                                    <button type="submit" class="btn btn-sm btn-outline-dark">Dodaj komentar</button>
                                                </form>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
                @php
                    $ffOther = $fileFillCounts['__other__'] ?? ['total' => 0, 'filled' => 0];
                    $ffOtherPct = $ffOther['total'] > 0 ? (int) round(100 * $ffOther['filled'] / $ffOther['total']) : 0;
                    $ffOtherDone = $ffOther['total'] > 0 && $ffOther['filled'] === $ffOther['total'];
                    $ffOtherBadge = $ffOtherDone ? 'text-bg-success' : ($ffOther['filled'] > 0 ? 'text-bg-primary' : 'text-bg-secondary');
                @endphp
                @if(($ffOther['total'] ?? 0) > 0)
                <label class="form-check mb-0 border rounded px-2 py-1 bg-light d-flex flex-wrap align-items-center gap-2">
                    <input class="form-check-input js-oc-file-filter mt-0" type="checkbox" value="__other__" checked>
                    <span class="form-check-label d-inline-flex flex-wrap align-items-center gap-1">
                        <span>Ostalo / bez fajla</span>
                        <span class="badge {{ $ffOtherBadge }} js-oc-file-fill" data-file-key="__other__">Popunjeno {{ $ffOther['filled'] }}/{{ $ffOther['total'] }} · {{ $ffOtherPct }}%</span>
                        <span class="badge text-bg-dark js-oc-file-sum" data-file-key="__other__" title="Zbir izabranih pozicija">{{ !empty($hidePredmerPrices) ? '—' : $fmtPrice(($selectedValue['by_file']['__other__'] ?? 0)) }}</span>
                        <span class="badge text-bg-success js-oc-file-popunjeno" data-file-key="__other__" @if(! $ffOtherDone) hidden @endif>POPUNJENO</span>
                    </span>
                </label>
                @endif
            </div>
                        <div class="mt-3" id="oc-sheet-recap">
                            <div class="fw-semibold mb-1">Rekapitulacija spremnih sheetova</div>
                            @if(($readySheetRecap ?? []) === [])
                                <div class="text-muted">Nema sheetova označenih kao spremni.</div>
                            @else
                                <div class="table-responsive">
                                    <table class="table table-sm table-bordered mb-0 bg-white">
                                        <thead>
                                            <tr>
                                                <th>Fajl</th>
                                                <th>Sheet</th>
                                                <th>Popunjeno</th>
                                                <th class="text-end">Vrednost sa FI</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($readySheetRecap as $recap)
                                                <tr class="js-oc-sheet-recap"
                                                    data-file-key="{{ $recap['file'] }}"
                                                    data-sheet-key="{{ $recap['sheet'] }}"
                                                    data-sheet-short="{{ $recap['short'] }}"
                                                    data-recap-value="{{ !empty($hidePredmerPrices) ? '' : $recap['value'] }}">
                                                    <td class="text-break">{{ $recap['file'] }}</td>
                                                    <td>{{ $recap['short'] }}</td>
                                                    <td class="js-oc-recap-fill">{{ $recap['filled'] }}/{{ $recap['total'] }}</td>
                                                    <td class="text-end js-oc-recap-value">{{ !empty($hidePredmerPrices) ? '—' : $fmtPrice($recap['value']) }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                        <tfoot>
                                            <tr>
                                                <th colspan="3">Ukupno spremni sheetovi</th>
                                                <th class="text-end" id="oc-sheet-recap-sum">{{ !empty($hidePredmerPrices) ? '—' : $fmtPrice(array_sum(array_column($readySheetRecap, 'value'))) }}</th>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            @endif
                        </div>
                        @if(!empty($predmerAvail))
                            <button form="oc-sheet-filter-form" type="submit" class="btn btn-sm btn-outline-dark mt-2"
                                    onclick="return confirm('Primeniti sheet filter i ponovo uporediti? Izbor cena se resetuje.');">
                                Primeni sheet-ove i ponovo uporedi
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        <div class="d-flex flex-wrap gap-1 mb-3" id="cmp-filters">
            <label class="small text-muted mb-0" for="oc-sheet-view">Sheet predmera</label>
            {{-- Inline onchange: works even if bottom scripts fail to load (timeout / partial HTML). --}}
            <select id="oc-sheet-view" class="form-select form-select-sm" style="max-width:280px;"
                    data-base-url="{{ route('offer-comparison.show', $comparison) }}"
                    onchange="(function(el){var v=el.value||'';if(!v)return;var u=new URL(el.getAttribute('data-base-url')||location.pathname,location.origin);u.searchParams.set('prikaz','1');u.searchParams.delete('sheets[]');u.searchParams.append('sheets[]',v);location.assign(u.toString());})(this)">
                @forelse(($sheetFilterOptions ?? []) as $sheetOpt)
                    @php
                        $sheetOptName = ($sheetOpt['sheet'] ?? '') !== '' ? (string) $sheetOpt['sheet'] : 'Bez sheeta';
                        $sheetOptShort = mb_strtolower(\App\Support\ExcelSheetCopy::shortSheet($sheetOptName));
                        $sheetOptRecap = ($sheetOpt['role'] ?? '') === 'rekapitulacija' && ! str_contains($sheetOptShort, 'rekap');
                    @endphp
                    <option value="{{ $sheetOpt['key'] }}" @selected(($sheetFilterSelected ?? '') === $sheetOpt['key'])>
                        {{ ($sheetOpt['file'] ?? '') !== '' ? $sheetOpt['file'].' · ' : '' }}{{ $sheetOptName }}{{ $sheetOptRecap ? ' · Rekapitulacija' : '' }}
                        ({{ (int) ($sheetOpt['rows'] ?? 0) }})
                    </option>
                @empty
                    <option value="">Nema sheetova</option>
                @endforelse
            </select>
            <button type="button" class="btn btn-sm btn-dark" data-cmp-filter="all">Sve ({{ (int) ($counts['total'] ?? count($rows)) }})</button>
            <button type="button" class="btn btn-sm btn-outline-success" data-cmp-filter="unique_b" title="Stavke iz ponude koje nisu uparene sa predmerom">Nove ({{ (int) ($counts['unique_b'] ?? 0) }})</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-cmp-filter="unique_a" title="Stavke predmera koje nema u ponudi">Samo u predmeru ({{ (int) ($counts['unique_a'] ?? 0) }})</button>
            {{-- Filter Δ isporuka je isključen. Kasnije: opcija u administratorskom panelu da se uključi.
            <button type="button" class="btn btn-sm btn-outline-info" data-cmp-filter="isporuka">Δ isporuka ({{ (int) ($counts['isporuka_diff'] ?? 0) }})</button>
            --}}
            <button type="button" class="btn btn-sm btn-outline-warning" data-cmp-filter="fali_materijal">Fali rad ili materijal ({{ $missingMaterijalCount }})</button>
            <button type="button" class="btn btn-sm btn-outline-dark" data-cmp-filter="naknadni">Naknadna pozicija</button>
            <button type="button" class="btn btn-sm btn-outline-success" id="oc-copy-cells">Selektuj ćelije</button>
            <div class="input-group input-group-sm" id="oc-find-bar" title="Ctrl+F / Cmd+F">
                <span class="input-group-text"><i class="bi bi-search"></i></span>
                <input type="search" id="oc-find-input" class="form-control" placeholder="Pronađi vrednost…" autocomplete="off">
                <button type="button" class="btn btn-outline-dark" id="oc-find-prev" title="Prethodno (Shift+F3)">↑</button>
                <button type="button" class="btn btn-outline-dark" id="oc-find-next" title="Sledeće (F3)">↓</button>
            </div>
            <span class="small text-muted align-self-center" id="oc-find-count"></span>
        </div>
        <div id="oc-stamp-bar" class="alert alert-dark py-2 d-none d-flex flex-wrap align-items-center gap-2 mb-3">
            <span id="oc-stamp-bar-label" class="me-auto"></span>
            <button type="button" class="btn btn-sm btn-outline-light" id="oc-stamp-cancel">Otkaži</button>
            <button type="button" class="btn btn-sm btn-light" id="oc-stamp-review">Potvrdi pečat</button>
        </div>
        <div class="oc-table-scroll-wrap">
            <button type="button" class="oc-scroll-btn oc-scroll-left" id="oc-scroll-left" aria-label="Skrol predmera levo" title="Levo">
                <i class="bi bi-chevron-left"></i>
            </button>
            <button type="button" class="oc-scroll-btn oc-scroll-right" id="oc-scroll-right" aria-label="Skrol predmera desno" title="Desno">
                <i class="bi bi-chevron-right"></i>
            </button>
            <div class="table-responsive border rounded" id="oc-cmp-scroll"
                 data-select-url="{{ $selectUrlTpl }}"
                 data-formula-url="{{ route('offer-comparison.formulas.refresh', $comparison) }}"
                 data-cell-note-url="{{ route('offer-comparison.cell-note', $comparison) }}"
                 data-cell-history-url="{{ route('offer-comparison.cell-history', $comparison) }}"
                 data-stamp-url="{{ route('offer-comparison.stamp', $comparison) }}"
                 data-margin-defined="{{ ($marginDefined ?? false) ? '1' : '0' }}"
                 data-margin-percent="{{ (float) ($marginPercent ?? 0) }}"
                 data-price-format="{{ $priceFormat }}"
                 data-hide-predmer-prices="{{ !empty($hidePredmerPrices) ? '1' : '0' }}">
            @php
                $excelGrids = is_array($comparison->meta['excel_grids'] ?? null) ? $comparison->meta['excel_grids'] : [];
                $formulaForGrid = is_array($comparison->meta['price_formula'] ?? null) ? $comparison->meta['price_formula'] : [];
                $formulaJcLabel = trim((string) ($formulaJedinicna ?? ($formulaForGrid['jedinicna'] ?? '')));
                $formulaKolLabel = trim((string) ($formulaKolicina ?? ($formulaForGrid['kolicina'] ?? '')));
                $formulaUkLabel = trim((string) ($formulaUkupno ?? ($formulaForGrid['ukupno'] ?? '')));
                if ($formulaUkLabel === 'jedinicna_x_kolicina') {
                    $formulaUkLabel = '';
                }
                $ocHeaderNorm = function ($label): string {
                    if (is_array($label)) {
                        $parts = [];
                        array_walk_recursive($label, function ($item) use (&$parts) {
                            if (is_string($item) || is_numeric($item)) {
                                $text = trim((string) $item);
                                if ($text !== '') {
                                    $parts[] = $text;
                                }
                            }
                        });
                        $label = trim(implode(' ', $parts));
                    }
                    $text = is_string($label) || is_numeric($label) ? trim((string) $label) : '';
                    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

                    return $text === '' ? '' : \Illuminate\Support\Str::slug(mb_strtolower($text), '_');
                };
                $ocIndexByLabel = function (array $headers, string $wanted) use ($ocHeaderNorm): ?int {
                    $wantedNorm = $ocHeaderNorm($wanted);
                    if ($wantedNorm === '') {
                        return null;
                    }
                    foreach ($headers as $index => $header) {
                        if ($ocHeaderNorm($header) === $wantedNorm) {
                            return (int) $index;
                        }
                    }

                    return null;
                };
                $sheetBlocks = [];
                if ($excelGrids !== []) {
                    foreach ($rows as $gridRow) {
                        $gridKey = trim((string) ($gridRow['source_file'] ?? '')).'||'.trim((string) ($gridRow['source_sheet'] ?? ''));
                        if (! isset($sheetBlocks[$gridKey])) {
                            $gridMeta = $excelGrids[$gridKey] ?? null;
                            $savedCols = is_array($comparison->meta['value_columns'][$gridKey] ?? null) ? $comparison->meta['value_columns'][$gridKey] : null;
                            $rawHeaders = is_array($gridMeta['headers'] ?? null) ? $gridMeta['headers'] : [];
                            $flatHeaders = [];
                            foreach ($rawHeaders as $rawHeader) {
                                if (is_array($rawHeader)) {
                                    $parts = [];
                                    array_walk_recursive($rawHeader, function ($item) use (&$parts) {
                                        if (is_string($item) || is_numeric($item)) {
                                            $text = trim((string) $item);
                                            if ($text !== '') {
                                                $parts[] = $text;
                                            }
                                        }
                                    });
                                    $flatHeaders[] = trim(implode(' ', $parts));
                                } else {
                                    $flatHeaders[] = is_string($rawHeader) || is_numeric($rawHeader) ? trim((string) $rawHeader) : '';
                                }
                            }
                            $cenaIndex = is_array($savedCols) && array_key_exists('cena', $savedCols) ? $savedCols['cena'] : ($gridMeta['cena_index'] ?? null);
                            $kolicinaIndex = is_array($savedCols) && array_key_exists('kolicina', $savedCols) ? $savedCols['kolicina'] : null;
                            $ukupnoIndex = is_array($savedCols) && array_key_exists('ukupno', $savedCols) ? $savedCols['ukupno'] : ($gridMeta['ukupno_index'] ?? null);
                            $cenaIndexes = [];
                            if (is_array($savedCols) && isset($savedCols['cena_indexes']) && is_array($savedCols['cena_indexes'])) {
                                $cenaIndexes = array_map('intval', $savedCols['cena_indexes']);
                            }
                            if ($cenaIndex !== null && $cenaIndex !== '') {
                                $cenaIndexes[] = (int) $cenaIndex;
                            }
                            $cenaIndexes = array_values(array_unique($cenaIndexes));
                            $formulaJcIndex = $ocIndexByLabel($flatHeaders, $formulaJcLabel);
                            $formulaKolIndex = $ocIndexByLabel($flatHeaders, $formulaKolLabel);
                            $formulaUkIndex = $ocIndexByLabel($flatHeaders, $formulaUkLabel);
                            if ($formulaJcIndex !== null) {
                                $cenaIndex = $formulaJcIndex;
                            }
                            if ($formulaKolIndex !== null) {
                                $kolicinaIndex = $formulaKolIndex;
                            }
                            if ($formulaUkIndex !== null) {
                                $ukupnoIndex = $formulaUkIndex;
                            }
                            $ocKindIndex = function (array $headers, string $kind): ?int {
                                foreach ($headers as $hi => $hLabel) {
                                    if (\App\Support\PredmerHeaderColumns::kind(\App\Support\PredmerHeaderColumns::scalarLabel($hLabel)) === $kind) {
                                        return (int) $hi;
                                    }
                                }

                                return null;
                            };
                            if ($cenaIndex === null || $cenaIndex === '') {
                                $cenaIndex = $ocKindIndex($flatHeaders, 'cena');
                            }
                            if ($kolicinaIndex === null || $kolicinaIndex === '') {
                                $kolicinaIndex = $ocKindIndex($flatHeaders, 'kolicina');
                            }
                            if ($ukupnoIndex === null || $ukupnoIndex === '') {
                                $ukupnoIndex = $ocKindIndex($flatHeaders, 'ukupno');
                            }
                            // Ako picker još nije sačuvan i meta nema cena_index — auto-detektuj
                            // kolone cena/ukupno iz headera (isti kriterijum kao checkbox UI).
                            if ($cenaIndexes === [] && ! is_array($savedCols)) {
                                foreach ($flatHeaders as $hi => $hLabel) {
                                    $hKind = \App\Support\PredmerHeaderColumns::kind((string) $hLabel);
                                    if ($hKind === 'cena') {
                                        $cenaIndexes[] = (int) $hi;
                                    }
                                    if ($hKind === 'ukupno' && ($ukupnoIndex === null || $ukupnoIndex === '')) {
                                        $ukupnoIndex = (int) $hi;
                                    }
                                }
                                $cenaIndexes = array_values(array_unique($cenaIndexes));
                                if ($cenaIndexes !== [] && ($cenaIndex === null || $cenaIndex === '')) {
                                    $cenaIndex = $cenaIndexes[0];
                                }
                            }
                            $sheetBlocks[$gridKey] = [
                                'file' => (string) ($gridRow['source_file'] ?? ''),
                                'sheet' => (string) ($gridRow['source_sheet'] ?? ''),
                                'headers' => $flatHeaders,
                                'bid_columns' => \App\Support\PredmerHeaderColumns::fromOpis($flatHeaders),
                                'cena_index' => $cenaIndex,
                                'kolicina_index' => $kolicinaIndex,
                                'ukupno_index' => $ukupnoIndex,
                                'cena_indexes' => $cenaIndexes,
                                'header_height_px' => $gridMeta['header_height_px'] ?? null,
                                'rows' => [],
                            ];
                        }
                        $sheetBlocks[$gridKey]['rows'][] = $gridRow;
                    }
                }
                if ($sheetBlocks === []) {
                    $sheetBlocks['__legacy__'] = [
                        'file' => '',
                        'sheet' => '',
                        'headers' => [],
                        'bid_columns' => \App\Support\PredmerHeaderColumns::legacyBidColumns(),
                        'cena_index' => null,
                        'ukupno_index' => null,
                        'cena_indexes' => [],
                        'rows' => $rows,
                    ];
                }
                // Keep marked rekapitulacija sheets in the page so price picks can paint their formulas live.
                foreach (\App\Support\ExcelSheetCopy::listedSheets($comparison) as $extraRecap) {
                    $extraFile = (string) ($extraRecap['file'] ?? '');
                    $extraSheet = (string) ($extraRecap['sheet'] ?? '');
                    if ($extraFile === '' && $extraSheet === '') {
                        continue;
                    }
                    $already = false;
                    foreach ($sheetBlocks as $existingBlock) {
                        if (\App\Support\ExcelSheetCopy::sameSheet(
                            (string) ($existingBlock['file'] ?? ''),
                            (string) ($existingBlock['sheet'] ?? ''),
                            $extraFile,
                            $extraSheet
                        )) {
                            $already = true;
                            break;
                        }
                    }
                    if ($already) {
                        continue;
                    }
                    $sheetBlocks[$extraFile.'||'.$extraSheet] = [
                        'file' => $extraFile,
                        'sheet' => $extraSheet,
                        'headers' => [],
                        'bid_columns' => \App\Support\PredmerHeaderColumns::legacyBidColumns(),
                        'cena_index' => null,
                        'kolicina_index' => null,
                        'ukupno_index' => null,
                        'cena_indexes' => [],
                        'header_height_px' => null,
                        'rows' => [],
                    ];
                }
                $selectedSheetOpt = null;
                foreach (($sheetFilterOptions ?? []) as $sheetOpt) {
                    if (($sheetOpt['key'] ?? '') !== '' && ($sheetOpt['key'] ?? '') === ($sheetFilterSelected ?? '')) {
                        $selectedSheetOpt = $sheetOpt;
                        break;
                    }
                }
                if (is_array($selectedSheetOpt)) {
                    $selectedFile = trim((string) ($selectedSheetOpt['file'] ?? ''));
                    $selectedSheetName = trim((string) ($selectedSheetOpt['sheet'] ?? ''));
                    $selectedBlockExists = false;
                    foreach ($sheetBlocks as $existingBlock) {
                        if (\App\Support\ExcelSheetCopy::sameSheet(
                            (string) ($existingBlock['file'] ?? ''),
                            (string) ($existingBlock['sheet'] ?? ''),
                            $selectedFile,
                            $selectedSheetName
                        )) {
                            $selectedBlockExists = true;
                            break;
                        }
                    }
                    if (! $selectedBlockExists && ($selectedFile !== '' || $selectedSheetName !== '')) {
                        unset($sheetBlocks['__legacy__']);
                        $sheetBlocks[$selectedFile.'||'.$selectedSheetName] = [
                            'file' => $selectedFile,
                            'sheet' => $selectedSheetName,
                            'headers' => [],
                            'bid_columns' => \App\Support\PredmerHeaderColumns::legacyBidColumns(),
                            'cena_index' => null,
                            'kolicina_index' => null,
                            'ukupno_index' => null,
                            'cena_indexes' => [],
                            'header_height_px' => null,
                            'rows' => [],
                        ];
                    }
                }
                $composedByLine = collect($composed['lines'] ?? [])->keyBy(fn ($line) => (int) ($line['line_id'] ?? 0));
                $ocSheetTabItems = [];
                $ocDefaultSheetTab = '__all__';
                foreach ($sheetBlocks as $tabKey => $tabBlock) {
                    $tabSheet = (string) ($tabBlock['sheet'] ?? '');
                    $tabFile = (string) ($tabBlock['file'] ?? '');
                    $tabIsRecap = \App\Support\ExcelSheetCopy::isRecapSheet($comparison, $tabFile, $tabSheet);
                    $ocSheetTabItems[] = [
                        'key' => (string) $tabKey,
                        'label' => $tabSheet !== '' ? $tabSheet : 'Sheet',
                        'file' => $tabFile,
                        'recap' => $tabIsRecap,
                        'rows' => count($tabBlock['rows'] ?? []),
                    ];
                    if ($ocDefaultSheetTab === '__all__' && ! $tabIsRecap) {
                        $ocDefaultSheetTab = (string) $tabKey;
                    }
                }
                if ($ocDefaultSheetTab === '__all__' && $ocSheetTabItems !== []) {
                    $ocDefaultSheetTab = (string) $ocSheetTabItems[0]['key'];
                }
            @endphp
            @if(count($ocSheetTabItems) > 1)
                <div id="oc-sheet-tabs" data-active="{{ $ocDefaultSheetTab }}" role="tablist" aria-label="Sheetovi predmera">
                    <button type="button" class="btn btn-sm btn-outline-dark" data-oc-sheet-tab="__all__">Svi</button>
                    @foreach($ocSheetTabItems as $tabItem)
                        <button type="button"
                                class="btn btn-sm {{ $tabItem['key'] === $ocDefaultSheetTab ? 'btn-dark' : 'btn-outline-dark' }}"
                                data-oc-sheet-tab="{{ $tabItem['key'] }}"
                                data-oc-sheet-recap="{{ $tabItem['recap'] ? '1' : '0' }}"
                                title="{{ $tabItem['file'] !== '' ? $tabItem['file'].' · ' : '' }}{{ $tabItem['label'] }}">
                            {{ \Illuminate\Support\Str::limit($tabItem['label'], 28) }}
                            @if($tabItem['recap'])
                                <span class="badge text-bg-secondary">Rekap</span>
                            @endif
                        </button>
                    @endforeach
                    <span class="oc-tab-hint">Jedan sheet + rekapitulacija — brži prikaz</span>
                </div>
            @endif
            <div id="oc-formula-status" class="px-2 py-1 border-bottom bg-white small" hidden></div>
            @foreach($sheetBlocks as $blockKey => $block)
            @php
                $excelHeaders = $block['headers'];
                $useExcelGrid = $excelHeaders !== [];
                $pinIndexes = [];
                if ($useExcelGrid) {
                    $opisPinned = false;
                    foreach ($excelHeaders as $pinHeaderIndex => $pinHeaderLabel) {
                        $pinField = \App\Support\PredmerHeaderColumns::field(\App\Support\PredmerHeaderColumns::scalarLabel($pinHeaderLabel));
                        if ($pinField === 'sifra' || $pinField === 'redni_broj') {
                            $pinIndexes[(int) $pinHeaderIndex] = $pinField === 'sifra' ? 'sifra' : 'redni';
                        } elseif ($pinField === 'opis' && ! $opisPinned) {
                            $pinIndexes[(int) $pinHeaderIndex] = 'opis';
                            $opisPinned = true;
                        }
                    }
                    if (! $opisPinned) {
                        $opisAt = \App\Support\PredmerHeaderColumns::opisIndex($excelHeaders);
                        $pinIndexes[(int) ($opisAt ?? 0)] = 'opis';
                    }
                }
                $bidColumns = $block['bid_columns'] ?? \App\Support\PredmerHeaderColumns::legacyBidColumns();
                $bidColCount = max(1, count($bidColumns));
                $blockCenaIndexes = array_map('intval', $block['cena_indexes'] ?? []);
                $blockFormulaCena = ($block['cena_index'] ?? null) !== null && ($block['cena_index'] ?? '') !== '' ? (int) $block['cena_index'] : null;
                $blockFormulaKol = ($block['kolicina_index'] ?? null) !== null && ($block['kolicina_index'] ?? '') !== '' ? (int) $block['kolicina_index'] : null;
                $blockFormulaUk = ($block['ukupno_index'] ?? null) !== null && ($block['ukupno_index'] ?? '') !== '' ? (int) $block['ukupno_index'] : null;
                if ($blockFormulaCena === null) {
                    foreach ($blockCenaIndexes as $fallbackCena) {
                        if ($fallbackCena === $blockFormulaKol || $fallbackCena === $blockFormulaUk) {
                            continue;
                        }
                        $blockFormulaCena = $fallbackCena;
                        break;
                    }
                }
                $ocGridNumber = function ($raw) {
                    if (is_array($raw)) {
                        $parts = [];
                        array_walk_recursive($raw, function ($item) use (&$parts) {
                            if (is_string($item) || is_numeric($item)) {
                                $text = trim((string) $item);
                                if ($text !== '') {
                                    $parts[] = $text;
                                }
                            }
                        });
                        $raw = trim(implode(' ', $parts));
                    }

                    return \App\Support\LocalizedNumber::parse(is_scalar($raw) ? $raw : null);
                };
            @endphp
            @php
                $sheetIsRecap = \App\Support\ExcelSheetCopy::isRecapSheet($comparison, (string) ($block['file'] ?? ''), (string) ($block['sheet'] ?? ''));
                $excelCopy = $sheetIsRecap
                    ? \App\Support\ExcelSheetCopy::resolve(
                        $comparison,
                        (string) ($block['file'] ?? ''),
                        (string) ($block['sheet'] ?? ''),
                        is_array($block['rows'] ?? null) ? $block['rows'] : []
                    )
                    : \App\Support\ExcelSheetCopy::find(
                        is_array($comparison->meta['excel_sheet_grids'] ?? null) ? $comparison->meta['excel_sheet_grids'] : [],
                        (string) ($block['file'] ?? ''),
                        (string) ($block['sheet'] ?? '')
                    );
                if ($sheetIsRecap && is_array($excelCopy)) {
                    $excelCopy = \App\Support\ExcelSheetCopy::fillDisplayedCrossSheets(
                        $excelCopy,
                        (string) ($block['file'] ?? ''),
                        (string) ($block['sheet'] ?? ''),
                        is_array($comparison->meta['excel_sheet_grids'] ?? null) ? $comparison->meta['excel_sheet_grids'] : [],
                        is_array($comparison->meta['excel_formula_grids'] ?? null) ? $comparison->meta['excel_formula_grids'] : [],
                        is_array($diff['formula_sheet_values'] ?? null) ? $diff['formula_sheet_values'] : []
                    );
                }
                $showExcelCopy = \App\Support\ExcelSheetCopy::hasContent(is_array($excelCopy) ? $excelCopy : []);
                $blockHasNaknadni = false;
                foreach ($block['rows'] as $naknadniProbe) {
                    if (! empty($naknadniProbe['naknadni_radovi'])) {
                        $blockHasNaknadni = true;
                        break;
                    }
                }
                $onlyNaknadniRows = $showExcelCopy && ! $sheetIsRecap && $blockHasNaknadni;
                $showTrackingTable = (! $showExcelCopy && ! $sheetIsRecap) || $onlyNaknadniRows;
                $placedNaknadniIds = [];
            @endphp
            @php
                $ocBlockKey = (string) $blockKey;
                $ocBlockHidden = count($ocSheetTabItems) > 1
                    && $ocDefaultSheetTab !== '__all__'
                    && $ocBlockKey !== $ocDefaultSheetTab
                    && ! $sheetIsRecap;
            @endphp
            <div class="js-oc-sheet-block mb-3{{ $ocBlockHidden ? ' oc-sheet-hidden' : '' }}"
                 data-oc-sheet-key="{{ $ocBlockKey }}"
                 data-sheet="{{ $block['sheet'] }}"
                 data-file="{{ $block['file'] !== '' ? $block['file'] : '__other__' }}"
                 @if($sheetIsRecap) data-oc-keep-sheet="1" @endif>
            @php
                $manualHeaderJson = [];
                foreach ($excelHeaders as $manualHeaderIndex => $manualHeaderLabel) {
                    $manualHeaderText = \App\Support\PredmerHeaderColumns::scalarLabel($manualHeaderLabel);
                    $manualHeaderJson[] = [
                        'index' => (int) $manualHeaderIndex,
                        'label' => $manualHeaderText !== '' ? $manualHeaderText : ('Kolona '.((int) $manualHeaderIndex + 1)),
                        'field' => \App\Support\PredmerHeaderColumns::field($manualHeaderText),
                    ];
                }
            @endphp
            <script type="application/json" class="js-oc-predmer-headers">@json($manualHeaderJson)</script>
            @if($useExcelGrid || $sheetIsRecap)
                <div class="small fw-semibold px-2 py-1 bg-light border border-bottom-0">
                    {{ $block['file'] }}{{ ($block['file'] ?? '') !== '' && ($block['sheet'] ?? '') !== '' ? ' · ' : '' }}{{ $block['sheet'] }}
                    @if($sheetIsRecap)
                        <span class="badge text-bg-secondary ms-1">Rekapitulacija</span>
                    @endif
                </div>
            @endif
            @if($showExcelCopy)
                @php
                    $recapCalc = [];
                    $recapLines = [];
                    $offerByExcel = [];
                    $canWriteOffer = ($canEditObrada ?? false) && ! ($izlaznaLocked ?? false);
                    $naknadniPending = [];
                    foreach ($block['rows'] as $recapRow) {
                        $recapExcelRow = (int) ($recapRow['excel_row'] ?? 0);
                        if ($recapExcelRow < 1) {
                            continue;
                        }
                        $isManualInsert = ! empty($recapRow['naknadni_radovi']);
                        if ($isManualInsert) {
                            $naknadniPending[] = [
                                'excel_row' => $recapExcelRow,
                                'sort' => (int) ($recapRow['sort_order'] ?? 0),
                                'line_id' => (int) ($recapRow['line_id'] ?? 0),
                                'values' => is_array($recapRow['grid_cells'] ?? null) ? array_values($recapRow['grid_cells']) : [],
                                'offer' => null,
                            ];
                        } else {
                            $recapLines[$recapExcelRow] = (int) ($recapRow['line_id'] ?? 0);
                            $recapCalc[$recapExcelRow] = is_array($recapRow['grid_formula_values'] ?? null) ? $recapRow['grid_formula_values'] : [];
                        }
                        if ($sheetIsRecap || empty($showPositionTracking)) {
                            continue;
                        }
                        if (($recapRow['grid_section'] ?? '') === 'recap' || ($recapRow['grid_layout'] ?? '') === 'exception') {
                            continue;
                        }
                        if (! empty($recapRow['nije_pozicija']) || ! empty($recapRow['van_obrade'])) {
                            continue;
                        }
                        $offerLineId = (int) ($recapRow['line_id'] ?? 0);
                        if ($offerLineId < 1) {
                            continue;
                        }
                        $offerSelectedBid = $recapRow['selected_bid_id'] ?? null;
                        $offerSelectedRad = $recapRow['selected_rad_bid_id'] ?? null;
                        $offerSelectedMat = $recapRow['selected_materijal_bid_id'] ?? null;
                        $offerPickedPredmer = $offerSelectedBid === null && $offerSelectedRad === null && $offerSelectedMat === null;
                        $offerMatch = (string) ($recapRow['match_key'] ?? '');
                        $offerIzmena = is_array($comparison->meta['jc_izmena_pick'][(string) $offerLineId] ?? null)
                            ? $comparison->meta['jc_izmena_pick'][(string) $offerLineId]
                            : [];
                        $offerComposed = $composedByLine->get($offerLineId);
                        $offerCenaRaw = is_array($offerComposed) && ($offerComposed['cena'] ?? null) !== null && ($offerComposed['cena'] ?? '') !== ''
                            ? (float) $offerComposed['cena']
                            : null;
                        $offerPecatMap = is_array($comparison->meta['pecat_linije'] ?? null) ? $comparison->meta['pecat_linije'] : [];
                        $offerPecat = is_array($offerPecatMap[(string) $offerLineId] ?? null) ? $offerPecatMap[(string) $offerLineId] : null;
                        $offerPecatBid = (int) ($offerPecat['bid_id'] ?? 0);
                        $offerPecatOn = $offerPecatBid > 0 && (
                            (int) ($offerSelectedBid ?? 0) === $offerPecatBid
                            || (int) ($offerSelectedRad ?? 0) === $offerPecatBid
                            || (int) ($offerSelectedMat ?? 0) === $offerPecatBid
                        );
                        $offerHasSelection = ! $offerPickedPredmer;
                        $offerIzborFi = is_array($comparison->meta['izbor_fi'][(string) $offerLineId] ?? null)
                            ? $comparison->meta['izbor_fi'][(string) $offerLineId]
                            : null;
                        if ($offerPecatOn && isset($offerPecat['margin_percent'])) {
                            $offerMargin = (float) $offerPecat['margin_percent'];
                        } elseif ($offerHasSelection && isset($offerIzborFi['margin_percent'])) {
                            $offerMargin = (float) $offerIzborFi['margin_percent'];
                        } elseif ($offerHasSelection && ($marginDefined ?? false)) {
                            $offerMargin = (float) ($marginPercent ?? 0);
                        } else {
                            $offerMargin = null;
                        }
                        $offerFactor = $offerMargin !== null ? (1 + ($offerMargin / 100)) : 1.0;
                        $offerUnit = ($offerHasSelection && $offerCenaRaw !== null && $offerMargin !== null)
                            ? \App\Support\OfferPriceFormat::round($offerCenaRaw * $offerFactor, $priceFormat)
                            : null;
                        if ($offerPecatOn && isset($offerPecat['cena']) && is_numeric($offerPecat['cena'])) {
                            $offerUnit = (float) $offerPecat['cena'];
                        }
                        $offerPencil = is_array($comparison->meta['predmer_jc_izmena'][(string) $offerLineId] ?? null)
                            ? $comparison->meta['predmer_jc_izmena'][(string) $offerLineId]
                            : null;
                        if (is_array($offerPencil) && isset($offerPencil['cena']) && is_numeric($offerPencil['cena'])) {
                            $offerUnit = (float) $offerPencil['cena'];
                        }
                        $offerQty = null;
                        $offerQtyCells = is_array($recapRow['grid_cells'] ?? null) ? $recapRow['grid_cells'] : [];
                        if ($blockFormulaKol !== null && $blockFormulaKol !== '') {
                            $offerQty = $ocGridNumber($offerQtyCells[$blockFormulaKol] ?? $offerQtyCells[(string) $blockFormulaKol] ?? null);
                        }
                        if ($offerQty === null && $recapRow['predmer_kolicina'] !== null && $recapRow['predmer_kolicina'] !== '') {
                            $offerQty = (float) $recapRow['predmer_kolicina'];
                        }
                        $offerRowView = $recapRow;
                        if ($offerQty !== null) {
                            $offerRowView['formula_kolicina'] = $offerQty;
                        }
                        $builtOffer = [
                            'row' => $offerRowView,
                            'line_id' => $offerLineId,
                            'match_key' => $offerMatch,
                            'selected_bid' => $offerSelectedBid ?? '',
                            'selected_rad' => $offerSelectedRad ?? '',
                            'selected_mat' => $offerSelectedMat ?? '',
                            'notes' => is_array(($cellNotes ?? [])[$offerMatch] ?? null) ? $cellNotes[$offerMatch] : [],
                            'izmena' => $offerIzmena,
                            'file' => trim((string) ($recapRow['source_file'] ?? '')),
                            'sheet' => trim((string) ($recapRow['source_sheet'] ?? '')),
                            'cena_fill' => ($offerUnit !== null && empty($hidePredmerPrices)) ? $fmtPrice($offerUnit) : null,
                            'applied_fi' => $offerMargin,
                            'cmp_kinds' => implode(' ', array_values(array_unique(array_filter(array_merge(
                                is_array($recapRow['filters'] ?? null) ? $recapRow['filters'] : [trim((string) ($recapRow['kind'] ?? 'ok'))],
                                (! empty($recapRow['fali_materijal']) || ! empty($recapRow['fali_izvodjenje'])) ? ['fali_materijal'] : [],
                                ! empty($recapRow['naknadni_radovi']) ? ['naknadni'] : []
                            ))))),
                        ];
                        if ($isManualInsert) {
                            foreach ($naknadniPending as $pendingIndex => $pendingRow) {
                                if ((int) $pendingRow['line_id'] === $offerLineId && (int) $pendingRow['excel_row'] === $recapExcelRow) {
                                    $naknadniPending[$pendingIndex]['offer'] = $builtOffer;
                                    break;
                                }
                            }
                        } else {
                            $offerByExcel[$recapExcelRow] = $builtOffer;
                        }
                    }
                    $sheetFormulaValues = is_array($diff['formula_sheet_values'] ?? null) ? $diff['formula_sheet_values'] : [];
                    foreach ($sheetFormulaValues as $formulaSheetTitle => $formulaSheetRows) {
                        $formulaSheetMatches = \App\Support\ExcelSheetCopy::sameFormulaSheet((string) ($block['sheet'] ?? ''), (string) $formulaSheetTitle);
                        if (! $formulaSheetMatches || ! is_array($formulaSheetRows)) {
                            continue;
                        }
                        foreach ($formulaSheetRows as $formulaExcelRow => $formulaCols) {
                            if (! is_array($formulaCols)) {
                                continue;
                            }
                            $formulaRowNo = (int) $formulaExcelRow;
                            $existingFormula = is_array($recapCalc[$formulaRowNo] ?? null) ? $recapCalc[$formulaRowNo] : [];
                            foreach ($formulaCols as $formulaIndex => $formulaRaw) {
                                $existingRaw = $existingFormula[$formulaIndex] ?? null;
                                $existingBlank = $existingRaw === null || $existingRaw === '' || (is_numeric($existingRaw) && abs((float) $existingRaw) < 0.0000001);
                                $incomingNumber = is_numeric($formulaRaw) && abs((float) $formulaRaw) >= 0.0000001;
                                if ($existingBlank && ($incomingNumber || $existingRaw === null || $existingRaw === '')) {
                                    $existingFormula[$formulaIndex] = $formulaRaw;
                                }
                            }
                            $recapCalc[$formulaRowNo] = $existingFormula;
                        }
                    }
                    $insertTemplates = [];
                    foreach (is_array($excelCopy['rows'] ?? null) ? $excelCopy['rows'] : [] as $copyRow) {
                        $insertTemplates[(int) ($copyRow['excel_row'] ?? 0)] = is_array($copyRow['cells'] ?? null) ? $copyRow['cells'] : [];
                    }
                    usort($naknadniPending, function (array $a, array $b): int {
                        $sort = $a['sort'] <=> $b['sort'];

                        return $sort !== 0 ? $sort : ($a['line_id'] <=> $b['line_id']);
                    });
                    $insertsByRow = [];
                    foreach ($naknadniPending as $pendingRow) {
                        $pendingExcelRow = (int) $pendingRow['excel_row'];
                        $templateCells = $insertTemplates[$pendingExcelRow] ?? null;
                        if (! is_array($templateCells)) {
                            continue;
                        }
                        $pendingValues = is_array($pendingRow['values']) ? $pendingRow['values'] : [];
                        $builtCells = [];
                        $hasText = false;
                        foreach ($templateCells as $templateCell) {
                            if (! is_array($templateCell)) {
                                continue;
                            }
                            if (! empty($templateCell['skip'])) {
                                $builtCells[] = ['skip' => 1];
                                continue;
                            }
                            $cellIndex = (int) ($templateCell['i'] ?? count($builtCells));
                            $rawValue = $pendingValues[$cellIndex] ?? $pendingValues[(string) $cellIndex] ?? '';
                            $cellText = is_scalar($rawValue) ? trim((string) $rawValue) : '';
                            if ($cellText !== '') {
                                $hasText = true;
                            }
                            $builtCell = [
                                'i' => $cellIndex,
                                't' => $cellText,
                                'formula' => '',
                                'style' => [],
                            ];
                            if ((int) ($templateCell['cs'] ?? 1) > 1) {
                                $builtCell['cs'] = (int) $templateCell['cs'];
                            }
                            $builtCells[] = $builtCell;
                        }
                        if (! $hasText && $pendingValues !== []) {
                            $cursor = 0;
                            foreach ($builtCells as $builtIndex => $builtCell) {
                                if (! empty($builtCell['skip'])) {
                                    continue;
                                }
                                $rawValue = $pendingValues[$cursor] ?? '';
                                $builtCells[$builtIndex]['t'] = is_scalar($rawValue) ? trim((string) $rawValue) : '';
                                $cursor++;
                            }
                        }
                        $insertsByRow[$pendingExcelRow][] = [
                            'line_id' => (int) $pendingRow['line_id'],
                            'cells' => $builtCells,
                            'offer' => is_array($pendingRow['offer'] ?? null) ? $pendingRow['offer'] : null,
                        ];
                        $placedNaknadniIds[(int) $pendingRow['line_id']] = true;
                    }
                    if (is_array($excelCopy['rows'] ?? null)) {
                        foreach ($excelCopy['rows'] as $copyIndex => $copyRow) {
                            $copyExcelRow = (int) ($copyRow['excel_row'] ?? 0);
                            $excelCopy['rows'][$copyIndex]['inserts'] = $insertsByRow[$copyExcelRow] ?? [];
                        }
                    }
                    $unplacedNaknadni = false;
                    foreach ($block['rows'] as $naknadniProbe) {
                        if (empty($naknadniProbe['naknadni_radovi'])) {
                            continue;
                        }
                        if (! isset($placedNaknadniIds[(int) ($naknadniProbe['line_id'] ?? 0)])) {
                            $unplacedNaknadni = true;
                            break;
                        }
                    }
                    $onlyNaknadniRows = $unplacedNaknadni;
                    $showTrackingTable = $unplacedNaknadni;
                @endphp
                @if(! $sheetIsRecap && $canWriteOffer)
                    <div class="small px-2 py-1 border border-bottom-0" style="background:#fff6d8;">
                        Žuti plus ubacuje naknadnu poziciju odmah ispod tog reda. Sačuvan red je sivo-plav, na tom mestu.
                    </div>
                @endif
                @include('offer-comparison.partials.recap-table', [
                    'recapTable' => $excelCopy,
                    'recapCalc' => $recapCalc,
                    'recapLines' => $recapLines,
                    'recapHeading' => '',
                    'offerCols' => ! empty($showPositionTracking) && ! $sheetIsRecap,
                    'offerByExcel' => $offerByExcel,
                    'offerCenaIndex' => $sheetIsRecap ? null : $blockFormulaCena,
                    'offerUkupnoIndex' => $sheetIsRecap ? null : $blockFormulaUk,
                    'formulaCellsOnly' => $sheetIsRecap,
                    'canWriteOffer' => $canWriteOffer,
                    'allowInsert' => ! $sheetIsRecap && $canWriteOffer,
                    'crossSheetLookup' => [
                        'file' => (string) ($block['file'] ?? ''),
                        'sheets' => is_array($comparison->meta['excel_sheet_grids'] ?? null) ? $comparison->meta['excel_sheet_grids'] : [],
                        'formulas' => is_array($comparison->meta['excel_formula_grids'] ?? null) ? $comparison->meta['excel_formula_grids'] : [],
                        'calculated' => is_array($diff['formula_sheet_values'] ?? null) ? $diff['formula_sheet_values'] : [],
                    ],
                ])
            @endif
            @if($sheetIsRecap && ! $showExcelCopy)
                <div class="alert alert-light border m-2 mb-0">
                    Sheet <strong>{{ $block['sheet'] }}</strong> je označen kao rekapitulacija. Kopija iz Excela nije sačuvana u ovom poređenju, zato se tabela ovde ne vidi. Primeni sheetove da se učita kakav jeste. Izbor cena se tada resetuje.
                </div>
            @endif
            @if($showTrackingTable)
            @if(! empty($onlyNaknadniRows))
                <div class="small fw-semibold px-2 py-1 bg-light border border-bottom-0 mt-3">Naknadne pozicije</div>
            @endif
            <table class="table table-bordered table-sm oc-table mb-0 js-cmp-table @if($loop->first && empty($onlyNaknadniRows)) @endif"
                   @if($loop->first && empty($onlyNaknadniRows)) id="cmp-table" @endif
                   data-select-url="{{ $selectUrlTpl }}">
                <thead class="table-light">
                    <tr>
                        @if($useExcelGrid)
                            @foreach($excelHeaders as $headerIndex => $headerLabel)
                                @php
                                    $headerKindForRole = \App\Support\PredmerHeaderColumns::kind(\App\Support\PredmerHeaderColumns::scalarLabel($headerLabel));
                                    $headerRole = null;
                                    if ($headerKindForRole === 'ukupno' || ($blockFormulaUk !== null && (int) $headerIndex === (int) $blockFormulaUk)) {
                                        $headerRole = 'Cena ukupno';
                                    } elseif ($blockFormulaCena !== null && (int) $headerIndex === $blockFormulaCena) {
                                        $headerRole = 'Jedinična cena';
                                    } elseif ($headerKindForRole === 'kolicina' || ($blockFormulaKol !== null && (int) $headerIndex === (int) $blockFormulaKol)) {
                                        $headerRole = 'Količina';
                                    }
                                @endphp
                                @php
                                    $headerText = \App\Support\PredmerHeaderColumns::scalarLabel($headerLabel);
                                    $headerField = \App\Support\PredmerHeaderColumns::field($headerText);
                                    if ($blockFormulaKol !== null && (int) $headerIndex === (int) $blockFormulaKol) {
                                        $headerField = 'kolicina';
                                    } elseif ($blockFormulaCena !== null && (int) $headerIndex === (int) $blockFormulaCena) {
                                        $headerField = 'cena';
                                    } elseif ($blockFormulaUk !== null && (int) $headerIndex === (int) $blockFormulaUk) {
                                        $headerField = 'ukupno';
                                    }
                                @endphp
                                <th rowspan="2" @if(isset($pinIndexes[(int) $headerIndex])) class="oc-pin oc-pin-{{ $pinIndexes[(int) $headerIndex] }}" data-oc-pin="g-{{ (int) $headerIndex }}" @endif data-oc-predmer-col="{{ (int) $headerIndex }}" data-oc-header="{{ $headerText }}" data-oc-field="{{ $headerField }}" @if($headerField === 'kolicina' && $blockFormulaKol !== null && (int) $headerIndex === (int) $blockFormulaKol) data-oc-formula="kolicina" @elseif($headerField === 'cena' && $blockFormulaCena !== null && (int) $headerIndex === (int) $blockFormulaCena) data-oc-formula="cena" @elseif($headerField === 'ukupno' && $blockFormulaUk !== null && (int) $headerIndex === (int) $blockFormulaUk) data-oc-formula="ukupno" @endif @if(! empty($block['header_height_px'])) style="height: {{ (int) $block['header_height_px'] }}px;" @endif>
                                    <span class="d-inline-flex align-items-start gap-1">
                                        <span>
                                            {{ is_scalar($headerLabel) ? $headerLabel : '' }}
                                            @if($headerRole)
                                                <span class="badge text-bg-light border fw-normal d-block mt-1">{{ $headerRole }}</span>
                                            @endif
                                        </span>
                                        <button type="button" class="btn btn-link btn-sm p-0 text-secondary js-oc-copy-col" data-oc-col="g-{{ $headerIndex }}" title="Kopiraj celu kolonu za Excel">
                                            <i class="bi bi-clipboard"></i>
                                        </button>
                                    </span>
                                </th>
                            @endforeach
                        @else
                        @foreach(['Oznaka', 'Šifra / rb', 'Opis predmer', 'JM', 'Predmer kol.', 'Predmer jc', 'Predmer uk.', 'Isporuka predmer'] as $legacyIndex => $legacyLabel)
                        <th @if($legacyIndex === 1) class="oc-pin oc-pin-sifra" data-oc-pin="p-1" @elseif($legacyIndex === 2) class="oc-pin oc-pin-opis" data-oc-pin="p-2" @endif>
                            <span class="d-inline-flex align-items-start gap-1">
                                <span>{{ $legacyLabel }}</span>
                                <button type="button" class="btn btn-link btn-sm p-0 text-secondary js-oc-copy-col" data-oc-col="p-{{ $legacyIndex }}" title="Kopiraj celu kolonu za Excel">
                                    <i class="bi bi-clipboard"></i>
                                </button>
                            </span>
                        </th>
                        @endforeach
                        @endif
                        @if(! empty($showPositionTracking))
                        @foreach($bids as $bid)
                            <th colspan="{{ $bidColCount }}" class="text-center" data-bid-col="{{ $bid->id }}">
                                <span class="d-inline-flex align-items-center justify-content-center gap-1">
                                    <span>{{ $bid->displayLabel() }}</span>
                                    @include('offer-comparison.partials.bid-diff-icons', ['bid' => $bid])
                                    @if(($canEditObrada ?? false) && ! ($izlaznaLocked ?? false))
                                        <button type="button"
                                                class="btn btn-link btn-sm p-0 text-dark js-oc-stamp"
                                                data-bid-id="{{ $bid->id }}"
                                                data-bid-rucna="{{ $bid->isRucnaKalkulacija() ? '1' : '0' }}"
                                                data-bid-label="{{ $bid->displayLabel() }}"
                                                title="{{ ! empty($stampedBidIds[(int) $bid->id]) ? 'Pečatirano — pregled izbora i procenat izlazne jedinične' : 'Pečat — pregled izbora i procenat izlazne jedinične' }}"
                                                aria-label="{{ ! empty($stampedBidIds[(int) $bid->id]) ? 'Pečat postoji' : 'Pečat, pregled izbora' }}">
                                            <svg class="oc-stamp-svg {{ ! empty($stampedBidIds[(int) $bid->id]) ? 'is-solid' : '' }}" viewBox="0 0 512 512" aria-hidden="true">
                                                <path d="M312 201.8c0-17.4 9.2-33.2 19.9-47C344.5 138.5 352 118.1 352 96c0-53-43-96-96-96s-96 43-96 96c0 22.1 7.5 42.5 20.1 58.8c10.7 13.8 19.9 29.6 19.9 47c0 29.9-24.3 54.2-54.2 54.2H112C50.1 256 0 306.1 0 368c0 20.9 13.4 38.7 32 45.3V464c0 26.5 21.5 48 48 48H432c26.5 0 48-21.5 48-48V413.3c18.6-6.6 32-24.4 32-45.3c0-61.9-50.1-112-112-112H366.2c-29.9 0-54.2-24.3-54.2-54.2zM416 416v32H96V416H416z"/>
                                            </svg>
                                        </button>
                                    @endif
                                </span>
                                <div class="fw-normal text-muted js-oc-bid-worker" data-bid-id="{{ $bid->id }}" style="font-size:0.75rem;">
                                    Obrađuje: {{ $bid->workedByUser?->name ?: '—' }}
                                </div>
                                @if($bid->tipAngazovanjaLabel())
                                    <div><span class="badge {{ $bid->tipBadgeClass() }}">{{ $bid->tipAngazovanjaLabel() }}</span></div>
                                @endif
                                @if($bid->isRucnaKalkulacija())
                                    <div><span class="badge text-bg-dark">Ručna kalkulacija</span></div>
                                @elseif($bid->isManualEntry())
                                    <div><span class="badge text-bg-secondary">Ručni unos</span></div>
                                @endif
                            </th>
                        @endforeach
                        @endif
                    </tr>
                    <tr>
                        @unless($useExcelGrid)
                        <th></th>
                        <th class="oc-pin oc-pin-sifra" data-oc-pin="p-1"></th>
                        <th class="oc-pin oc-pin-opis" data-oc-pin="p-2"></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        @endunless
                        @if(! empty($showPositionTracking))
                        @foreach($bids as $bid)
                            @foreach($bidColumns as $bidCol)
                                <th data-bid-col="{{ $bid->id }}">{{ $bidCol['label'] }}</th>
                            @endforeach
                        @endforeach
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach($block['rows'] as $row)
                        @if(! empty($onlyNaknadniRows) && (empty($row['naknadni_radovi']) || isset($placedNaknadniIds[(int) ($row['line_id'] ?? 0)])))
                            @continue
                        @endif
                        @if(($row['grid_section'] ?? '') === 'recap')
                            @continue
                        @endif
                        @if(($row['grid_layout'] ?? '') === 'exception')
                            @php
                                $layoutCells = is_array($row['layout_cells'] ?? null) ? $row['layout_cells'] : [];
                                $exceptionSpan = $useExcelGrid ? count($excelHeaders) : 8;
                                if (! empty($showPositionTracking)) {
                                    foreach ($bids as $exceptionBid) {
                                        $exceptionSpan += count($bidColumns);
                                    }
                                }
                            @endphp
                            @if($layoutCells !== [])
                                <tr class="oc-xl-exception js-cmp-row"
                                    data-line-id="{{ (int) ($row['line_id'] ?? 0) }}"
                                    data-nije-pozicija="1"
                                    data-van-obrade="1"
                                    data-source-sheet="{{ trim((string) ($row['source_sheet'] ?? '')) }}"
                                    data-predmer-file="{{ trim((string) ($row['source_file'] ?? '')) !== '' ? trim((string) ($row['source_file'] ?? '')) : '__other__' }}">
                                    <td colspan="{{ max(1, $exceptionSpan) }}">
                                        <table class="oc-recap mb-0">
                                            <tr @if(! empty($row['row_height_px'])) style="height: {{ (int) $row['row_height_px'] }}px;" @endif>
                                                @foreach($layoutCells as $layoutCell)
                                                    @if(! empty($layoutCell['skip']))
                                                        @continue
                                                    @endif
                                                    @php
                                                        $layoutText = trim((string) ($layoutCell['t'] ?? ''));
                                                        $layoutFormula = trim((string) ($layoutCell['formula'] ?? ''));
                                                        $layoutIndex = (int) ($layoutCell['i'] ?? 0);
                                                        $layoutCalc = is_array($row['grid_formula_values'] ?? null) ? ($row['grid_formula_values'][$layoutIndex] ?? '') : '';
                                                        $layoutIsSum = preg_match('/\bSUM(?:IF)?\s*\(/i', $layoutFormula) === 1;
                                                        $layoutCalculates = $layoutIsSum || preg_match('/[+\-*\/]/', $layoutFormula) === 1;
                                                        if ($layoutFormula !== '' && is_numeric($layoutCalc) && ! \App\Support\PredmerSifra::isSpacedCode($layoutText) && ($layoutCalculates || ! \App\Support\PredmerSifra::isCellCode($layoutText))) {
                                                            $layoutText = $fmtPrice((float) $layoutCalc);
                                                        }
                                                        $layoutAddr = '';
                                                        $layoutRowNo = (int) ($row['excel_row'] ?? 0);
                                                        if ($layoutRowNo > 0) {
                                                            try {
                                                                $layoutAddr = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($layoutIndex + 1).$layoutRowNo;
                                                            } catch (\Throwable) {
                                                                $layoutAddr = '';
                                                            }
                                                        }
                                                    @endphp
                                                    <td data-oc-col="g-{{ $layoutIndex }}"
                                                        @if($layoutAddr !== '') title="{{ $layoutAddr }}" data-oc-addr="{{ $layoutAddr }}" @endif
                                                        @if((int) ($layoutCell['cs'] ?? 1) > 1) colspan="{{ (int) $layoutCell['cs'] }}" @endif
                                                        @if((int) ($layoutCell['rs'] ?? 1) > 1) rowspan="{{ (int) $layoutCell['rs'] }}" @endif>
                                                        <span class="js-oc-cell-value" @if($layoutAddr !== '') title="{{ $layoutAddr }}" @endif>{{ $layoutText }}</span>
                                                        @if($layoutFormula !== '')
                                                            <div class="oc-xl-formula" @if($layoutAddr !== '') title="{{ $layoutAddr }}" @endif>{{ $layoutFormula }}</div>
                                                        @endif
                                                    </td>
                                                @endforeach
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                                @if(empty($showPositionTracking))
                                    @continue
                                @endif
                            @endif
                        @endif
                        @php
                            $kind = $row['kind'] ?? 'ok';
                            $lineId = (int) ($row['line_id'] ?? 0);
                            $selectedBid = $row['selected_bid_id'] ?? null;
                            $selectedRad = $row['selected_rad_bid_id'] ?? null;
                            $selectedMat = $row['selected_materijal_bid_id'] ?? null;
                            $predmerPicked = $selectedBid === null && $selectedRad === null && $selectedMat === null;
                            $faliMaterijal = ! empty($row['fali_materijal']);
                            $faliIzvodjenje = ! empty($row['fali_izvodjenje']);
                            $faliPokrice = $faliMaterijal || $faliIzvodjenje;
                            $naknadniRadovi = ! empty($row['naknadni_radovi']);
                            $sourceFile = trim((string) ($row['source_file'] ?? ''));
                            $sourceSheet = trim((string) ($row['source_sheet'] ?? ''));
                            $opisFileTip = $sourceFile !== ''
                                ? ('Fajl: '.$sourceFile.($sourceSheet !== '' ? ' · Sheet: '.$sourceSheet : ''))
                                : ($sourceSheet !== '' ? 'Sheet: '.$sourceSheet : '');
                            $matchKey = (string) ($row['match_key'] ?? '');
                            $izmenaPicks = is_array($comparison->meta['jc_izmena_pick'][(string) $lineId] ?? null)
                                ? $comparison->meta['jc_izmena_pick'][(string) $lineId]
                                : [];
                            $rowNotes = is_array(($cellNotes ?? [])[$matchKey] ?? null) ? $cellNotes[$matchKey] : [];
                            $canWriteCell = ($canEditObrada ?? false) && ! ($izlaznaLocked ?? false);
                            $composedRow = $composedByLine->get($lineId);
                            $pecatLinije = is_array($comparison->meta['pecat_linije'] ?? null) ? $comparison->meta['pecat_linije'] : [];
                            $pecatLinija = is_array($pecatLinije[(string) $lineId] ?? null) ? $pecatLinije[(string) $lineId] : null;
                            $pecatBidId = (int) ($pecatLinija['bid_id'] ?? 0);
                            $pecatNaIzboru = $pecatBidId > 0 && (
                                (int) ($selectedBid ?? 0) === $pecatBidId
                                || (int) ($selectedRad ?? 0) === $pecatBidId
                                || (int) ($selectedMat ?? 0) === $pecatBidId
                            );
                            $izborFi = is_array($comparison->meta['izbor_fi'][(string) $lineId] ?? null)
                                ? $comparison->meta['izbor_fi'][(string) $lineId]
                                : null;
                            $hasOfferSelection = ! $predmerPicked;
                            if ($pecatNaIzboru && isset($pecatLinija['margin_percent'])) {
                                $appliedFi = (float) $pecatLinija['margin_percent'];
                            } elseif ($hasOfferSelection && isset($izborFi['margin_percent'])) {
                                $appliedFi = (float) $izborFi['margin_percent'];
                            } elseif ($hasOfferSelection && ($marginDefined ?? false)) {
                                $appliedFi = (float) ($marginPercent ?? 0);
                            } else {
                                $appliedFi = null;
                            }
                            $lineMargin = $appliedFi ?? 0.0;
                            $marginFactor = $appliedFi !== null ? (1 + ($lineMargin / 100)) : 1.0;
                            $fiBadgeLabel = null;
                            if ($appliedFi !== null) {
                                $fiBadgeLabel = abs($appliedFi - round($appliedFi)) < 0.0001
                                    ? (string) (int) round($appliedFi)
                                    : rtrim(rtrim(number_format($appliedFi, 2, ',', ''), '0'), ',');
                            }
                            $composedCenaRaw = is_array($composedRow) && ($composedRow['cena'] ?? null) !== null && ($composedRow['cena'] ?? '') !== ''
                                ? (float) $composedRow['cena']
                                : null;
                            $writeSelectedToPredmer = $hasOfferSelection && $appliedFi !== null;
                            $formulaQty = null;
                            $formulaQtyCells = is_array($row['grid_cells'] ?? null) ? $row['grid_cells'] : [];
                            if ($blockFormulaKol !== null && $blockFormulaKol !== '') {
                                $formulaQty = $ocGridNumber($formulaQtyCells[$blockFormulaKol] ?? $formulaQtyCells[(string) $blockFormulaKol] ?? null);
                            }
                            if ($formulaQty === null) {
                                foreach ($excelHeaders as $qtyHeaderIndex => $qtyHeaderLabel) {
                                    if (\App\Support\PredmerHeaderColumns::kind(\App\Support\PredmerHeaderColumns::scalarLabel($qtyHeaderLabel)) !== 'kolicina') {
                                        continue;
                                    }
                                    $parsedQty = $ocGridNumber($formulaQtyCells[$qtyHeaderIndex] ?? $formulaQtyCells[(string) $qtyHeaderIndex] ?? null);
                                    if ($parsedQty !== null) {
                                        $formulaQty = $parsedQty;
                                        break;
                                    }
                                }
                            }
                            if ($formulaQty === null && is_array($composedRow) && ($composedRow['kolicina'] ?? null) !== null && $composedRow['kolicina'] !== '') {
                                $formulaQty = (float) $composedRow['kolicina'];
                            }
                            if ($formulaQty === null && $row['predmer_kolicina'] !== null && $row['predmer_kolicina'] !== '') {
                                $formulaQty = (float) $row['predmer_kolicina'];
                            }
                            $marginedUnit = ($writeSelectedToPredmer && $composedCenaRaw !== null)
                                ? \App\Support\OfferPriceFormat::round($composedCenaRaw * $marginFactor, $priceFormat)
                                : null;
                            $marginedTotal = ($marginedUnit !== null && $formulaQty !== null)
                                ? round($formulaQty * $marginedUnit, 4)
                                : null;
                            if ($pecatNaIzboru && isset($pecatLinija['cena']) && is_numeric($pecatLinija['cena'])) {
                                $marginedUnit = (float) $pecatLinija['cena'];
                                $marginedTotal = isset($pecatLinija['ukupno']) && is_numeric($pecatLinija['ukupno'])
                                    ? (float) $pecatLinija['ukupno']
                                    : $marginedTotal;
                            }
                            $predmerJcIzmena = is_array($comparison->meta['predmer_jc_izmena'][(string) $lineId] ?? null)
                                ? $comparison->meta['predmer_jc_izmena'][(string) $lineId]
                                : null;
                            if (is_array($predmerJcIzmena) && isset($predmerJcIzmena['cena']) && is_numeric($predmerJcIzmena['cena'])) {
                                $marginedUnit = (float) $predmerJcIzmena['cena'];
                                $marginedTotal = isset($predmerJcIzmena['ukupno']) && is_numeric($predmerJcIzmena['ukupno'])
                                    ? (float) $predmerJcIzmena['ukupno']
                                    : (($formulaQty !== null) ? round($formulaQty * $marginedUnit, 4) : null);
                            }
                            $composedCena = $marginedUnit !== null ? $fmtPrice($marginedUnit) : null;
                            $composedUkupno = $marginedTotal !== null ? $fmtPrice($marginedTotal) : null;
                            $rowUkupnoMarza = '';
                            if (empty($row['van_obrade']) && empty($row['nije_pozicija']) && $marginedTotal !== null) {
                                $rowUkupnoMarza = (string) $marginedTotal;
                            }
                        @endphp
                        <tr class="js-cmp-row {{ $faliPokrice ? 'oc-fali-materijal' : '' }} {{ $naknadniRadovi ? 'oc-naknadni-row' : '' }}"
                            data-oc-sifra="{{ trim((string) (($row['sifra'] ?? '') !== '' && ($row['sifra'] ?? null) !== null ? $row['sifra'] : ($row['redni_broj'] ?? ''))) }}"
                            data-oc-opis="{{ \Illuminate\Support\Str::limit(trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) ($row['opis_html'] ?? '')))), 140) }}"
                            data-oc-kolicina="{{ $formulaQty !== null ? $formulaQty : '' }}"
                            @if(! empty($row['row_height_px'])) style="height: {{ (int) $row['row_height_px'] }}px;" @endif
                            data-cmp-kinds="{{ implode(' ', array_merge($row['filters'] ?? [$kind], $faliPokrice ? ['fali_materijal'] : [], $naknadniRadovi ? ['naknadni'] : [])) }}"
                            data-line-id="{{ $lineId }}"
                            data-predmer-file="{{ $sourceFile !== '' ? $sourceFile : '__other__' }}"
                            data-source-sheet="{{ $sourceSheet }}"
                            data-selected-bid="{{ $selectedBid ?? '' }}"
                            data-selected-rad="{{ $selectedRad ?? '' }}"
                            data-selected-mat="{{ $selectedMat ?? '' }}"
                            data-fali-materijal="{{ $faliPokrice ? '1' : '0' }}"
                            data-van-obrade="{{ ! empty($row['van_obrade']) ? '1' : '0' }}"
                            data-nije-pozicija="{{ ! empty($row['nije_pozicija']) ? '1' : '0' }}"
                            data-in-predmer="{{ ! empty($row['in_predmer']) ? '1' : '0' }}"
                            data-izmena-puna="{{ (int) ($izmenaPicks['puna'] ?? 0) ?: '' }}"
                            data-izmena-rad="{{ (int) ($izmenaPicks['rad'] ?? 0) ?: '' }}"
                            data-izmena-materijal="{{ (int) ($izmenaPicks['materijal'] ?? 0) ?: '' }}"
                            data-applied-fi="{{ $appliedFi !== null ? $appliedFi : '' }}"
                            data-ukupno-marza="{{ !empty($hidePredmerPrices) ? '' : $rowUkupnoMarza }}">
                            @if($useExcelGrid)
                                @foreach($excelHeaders as $cellIndex => $headerLabel)
                                    @php
                                        $gridCellRaw = $row['grid_cells'][$cellIndex] ?? '';
                                        if (is_array($gridCellRaw)) {
                                            $parts = [];
                                            array_walk_recursive($gridCellRaw, function ($item) use (&$parts) {
                                                if (is_string($item) || is_numeric($item)) {
                                                    $text = trim((string) $item);
                                                    if ($text !== '') {
                                                        $parts[] = $text;
                                                    }
                                                }
                                            });
                                            $gridCell = trim(implode(' ', $parts));
                                        } elseif (is_string($gridCellRaw) || is_numeric($gridCellRaw)) {
                                            $gridCell = trim((string) $gridCellRaw);
                                        } else {
                                            $gridCell = '';
                                        }
                                        $formulaRaw = is_array($row['grid_formulas'] ?? null) ? ($row['grid_formulas'][$cellIndex] ?? '') : '';
                                        $formulaText = is_string($formulaRaw) && str_starts_with(ltrim($formulaRaw), '=') ? ltrim($formulaRaw) : '';
                                        $headerKind = \App\Support\PredmerHeaderColumns::kind(\App\Support\PredmerHeaderColumns::scalarLabel($headerLabel));
                                        $isUkupnoCell = $headerKind === 'ukupno'
                                            || ($blockFormulaUk !== null && (int) $cellIndex === (int) $blockFormulaUk && ! in_array($headerKind, ['kolicina', 'cena', 'opis', 'jm'], true));
                                        $isKolicinaCell = $headerKind === 'kolicina'
                                            || ($blockFormulaKol !== null && (int) $cellIndex === (int) $blockFormulaKol);
                                        $isCenaCell = ! $isUkupnoCell && ! $isKolicinaCell && (
                                            $headerKind === 'cena'
                                            || ($blockFormulaCena !== null && (int) $cellIndex === (int) $blockFormulaCena)
                                        );
                                        $isPriceCell = $isCenaCell || $isUkupnoCell;
                                        $predmerKind = $isCenaCell ? 'cena' : ($isUkupnoCell ? 'ukupno' : null);
                                        $originalPrice = $gridCell !== '' ? $gridCell : '—';
                                        $displayPrice = $originalPrice;
                                        if (! empty($hidePredmerPrices) && $isPriceCell) {
                                            $originalPrice = '—';
                                            $displayPrice = '—';
                                        } elseif ($writeSelectedToPredmer && $predmerKind === 'cena' && $composedCena !== null) {
                                            $displayPrice = $composedCena;
                                        }
                                        if (empty($hidePredmerPrices) && is_array($predmerJcIzmena ?? null) && isset($predmerJcIzmena['cena']) && is_numeric($predmerJcIzmena['cena'])) {
                                            if ($predmerKind === 'cena') {
                                                $displayPrice = $fmtPrice((float) $predmerJcIzmena['cena']);
                                            }
                                        }
                                        $recapFormulaRaw = is_array($row['grid_formula_values'] ?? null) ? ($row['grid_formula_values'][$cellIndex] ?? '') : '';
                                        $recapFormulaNumber = is_numeric($recapFormulaRaw) ? (float) $recapFormulaRaw : null;
                                        $headerField = \App\Support\PredmerHeaderColumns::field(\App\Support\PredmerHeaderColumns::scalarLabel($headerLabel));
                                        $formulaCalculates = $formulaText !== '' && (
                                            preg_match('/\bSUM(?:IF)?\s*\(/i', $formulaText) === 1
                                            || preg_match('/[+\-*\/]/', $formulaText) === 1
                                        );
                                        $keepImportedFormat = ! $formulaCalculates && (
                                            in_array($headerField, ['sifra', 'opis', 'jm', 'isporuka'], true)
                                            || (! $isPriceCell && ! $isKolicinaCell && \App\Support\PredmerSifra::isCellCode($gridCell))
                                        );
                                        $keepSelectedPrice = $isCenaCell && $composedCena !== null && ! empty($writeSelectedToPredmer);
                                        $excelAddr = '';
                                        $excelRowNo = (int) ($row['excel_row'] ?? 0);
                                        if ($useExcelGrid && $excelRowNo > 0) {
                                            try {
                                                $excelAddr = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(((int) $cellIndex) + 1).$excelRowNo;
                                            } catch (\Throwable) {
                                                $excelAddr = '';
                                            }
                                        }
                                        if (! \App\Support\PredmerSifra::isSpacedCode($gridCell) && ! $keepImportedFormat && ! $keepSelectedPrice && $recapFormulaNumber !== null && empty($hidePredmerPrices) && ($formulaText !== '' || $isUkupnoCell)) {
                                            $linkedPrice = $fmtPrice($recapFormulaNumber);
                                            $displayPrice = $linkedPrice;
                                            $gridCell = $linkedPrice;
                                        }
                                    @endphp
                                    <td class="{{ isset($pinIndexes[(int) $cellIndex]) ? 'oc-pin oc-pin-'.$pinIndexes[(int) $cellIndex] : '' }} {{ $isPriceCell ? 'js-oc-pick oc-pick-predmer '.($predmerPicked ? 'oc-picked-predmer' : '') : '' }}"
                                        data-oc-col="g-{{ $cellIndex }}"
                                        @if($excelAddr !== '') title="{{ $excelAddr }}" data-oc-addr="{{ $excelAddr }}" @endif
                                        @if(isset($pinIndexes[(int) $cellIndex])) data-oc-pin="g-{{ (int) $cellIndex }}" @endif
                                        @if($isPriceCell) data-bid-id="" @endif>
                                        @foreach(($row['grid_images'][(string) $cellIndex] ?? $row['grid_images'][$cellIndex] ?? []) as $gridImage)
                                            <div>
                                                <img src="{{ route('offer-comparison.grid-image', [$comparison, $gridImage['file']]) }}"
                                                     alt=""
                                                     class="js-oc-grid-image"
                                                     title="Klikni za uvećanje"
                                                     style="max-width:100%;height:auto;max-height:{{ max(24, (int) ($gridImage['height'] ?? 24)) }}px;">
                                            </div>
                                        @endforeach
                                        @if((int) $cellIndex === 0)
                                            <div class="js-oc-fali-badge {{ $faliPokrice ? 'mb-1' : 'd-none' }}">
                                                <span class="badge text-bg-warning js-oc-fali-badge-text">{{ $faliIzvodjenje ? 'Samo materijal — fali izvođenje' : 'Samo rad — fali materijal' }}</span>
                                            </div>
                                            @if($naknadniRadovi)
                                                <div class="mb-1"><span class="badge text-bg-dark">Naknadna pozicija</span></div>
                                            @endif
                                            @if($canWriteCell)
                                                <button type="button" class="oc-insert-below js-oc-insert-after" data-line-id="{{ $lineId }}" title="Ubaci naknadnu poziciju odmah ispod ovog reda" aria-label="Ubaci naknadnu poziciju ispod">+</button>
                                            @endif
                                        @endif
                                        @if($isPriceCell)
                                            <span class="js-oc-cell-value js-oc-pick-value"
                                                  data-oc-predmer-kind="{{ $predmerKind }}"
                                                  data-oc-original="{{ $originalPrice }}"
                                                  title="{{ ($excelAddr !== '' ? $excelAddr.' — ' : '').'Dupli klik: zadrži cenu iz predmera investitora' }}">{{ $displayPrice }}</span>@if($predmerKind === 'cena' && $fiBadgeLabel !== null && $writeSelectedToPredmer)<span class="oc-fi-badge js-oc-fi-badge" title="FI dodat pri izboru cene">FI {{ $fiBadgeLabel }}%</span>@endif
                                        @else
                                            <span class="js-oc-cell-value" @if($excelAddr !== '') title="{{ $excelAddr }}" @endif @if($isKolicinaCell) data-oc-predmer-kind="kolicina" @endif>{{ $gridCell !== '' ? $gridCell : '' }}</span>@if($gridCell === '')<span class="text-muted" @if($excelAddr !== '') title="{{ $excelAddr }}" @endif>—</span>@endif
                                        @endif
                                        @if($formulaText !== '')
                                            <div class="oc-xl-formula" title="{{ $excelAddr !== '' ? $excelAddr : 'Formula iz Excela' }}">{{ $formulaText }}</div>
                                        @endif
                                        @include('offer-comparison.partials.cell-note', [
                                            'matchKey' => $matchKey,
                                            'cellKey' => 'g:'.$cellIndex,
                                            'note' => $rowNotes['g:'.$cellIndex] ?? null,
                                            'canWrite' => $canWriteCell,
                                            'digitron' => $isCenaCell,
                                        ])
                                    </td>
                                @endforeach
                            @else
                            <td data-oc-col="p-0">
                                <span class="js-oc-cell-value d-none"></span>
                                <div class="js-oc-fali-badge {{ $faliPokrice ? '' : 'd-none' }}">
                                    <span class="badge text-bg-warning js-oc-fali-badge-text">{{ $faliIzvodjenje ? 'Samo materijal — fali izvođenje' : 'Samo rad — fali materijal' }}</span>
                                </div>
                                @if($naknadniRadovi)
                                    <div><span class="badge text-bg-dark" title="Ručno dodata pozicija">Naknadna pozicija</span></div>
                                @endif
                                @if($canWriteCell)
                                    <button type="button" class="oc-insert-below js-oc-insert-after" data-line-id="{{ $lineId }}" title="Ubaci naknadnu poziciju odmah ispod ovog reda" aria-label="Ubaci naknadnu poziciju ispod">+</button>
                                @endif
                                @include('offer-comparison.partials.cell-note', ['matchKey' => $matchKey, 'cellKey' => 'p:status', 'note' => $rowNotes['p:status'] ?? null, 'canWrite' => $canWriteCell])
                            </td>
                            <td class="oc-pin oc-pin-sifra" data-oc-col="p-1" data-oc-pin="p-1">
                                <span class="js-oc-cell-value d-none">{{ trim(($row['sifra'] ?: '').((! empty($row['redni_broj'])) ? ' '.$row['redni_broj'] : '')) }}</span>
                                <div class="fw-semibold">{{ $row['sifra'] ?: '—' }}</div>
                                @if(! empty($row['redni_broj']))
                                    <div class="text-muted">rb {{ $row['redni_broj'] }}</div>
                                @endif
                                @include('offer-comparison.partials.cell-note', ['matchKey' => $matchKey, 'cellKey' => 'p:sifra', 'note' => $rowNotes['p:sifra'] ?? null, 'canWrite' => $canWriteCell])
                            </td>
                            <td class="oc-pin oc-pin-opis" style="min-width:180px;max-width:320px;" data-oc-col="p-2" data-oc-pin="p-2"
                                @if($opisFileTip !== '') title="{{ $opisFileTip }}" @endif><span class="js-oc-cell-value">{!! $row['opis_html'] !!}</span>
                                @include('offer-comparison.partials.cell-note', ['matchKey' => $matchKey, 'cellKey' => 'p:opis', 'note' => $rowNotes['p:opis'] ?? null, 'canWrite' => $canWriteCell])
                            </td>
                            <td data-oc-col="p-3"><span class="js-oc-cell-value">{{ $row['jm'] ?: '' }}</span>{{ ($row['jm'] ?? '') !== '' && $row['jm'] !== null ? '' : '—' }}
                                @include('offer-comparison.partials.cell-note', ['matchKey' => $matchKey, 'cellKey' => 'p:jm', 'note' => $rowNotes['p:jm'] ?? null, 'canWrite' => $canWriteCell])
                            </td>
                            <td data-oc-col="p-4"><span class="js-oc-cell-value">{{ $row['predmer_kolicina'] === null || $row['predmer_kolicina'] === '' ? '' : $fmt($row['predmer_kolicina']) }}</span>{{ $row['predmer_kolicina'] === null || $row['predmer_kolicina'] === '' ? '—' : '' }}
                                @include('offer-comparison.partials.cell-note', ['matchKey' => $matchKey, 'cellKey' => 'p:kol', 'note' => $rowNotes['p:kol'] ?? null, 'canWrite' => $canWriteCell])
                            </td>
                            @php
                                $origCena = $row['predmer_cena'] === null || $row['predmer_cena'] === '' ? '—' : $fmtPrice($row['predmer_cena']);
                                $calcPredmerUkupno = ($row['predmer_kolicina'] !== null && $row['predmer_kolicina'] !== '' && $row['predmer_cena'] !== null && $row['predmer_cena'] !== '')
                                    ? round((float) $row['predmer_kolicina'] * (float) $row['predmer_cena'], 4)
                                    : null;
                                $origUkupno = $calcPredmerUkupno !== null
                                    ? $fmtPrice($calcPredmerUkupno)
                                    : ($row['predmer_ukupno'] === null || $row['predmer_ukupno'] === '' ? '—' : $fmtPrice($row['predmer_ukupno']));
                                $dispCena = ($writeSelectedToPredmer && $composedCena !== null) ? $composedCena : $origCena;
                                $dispUkupno = $origUkupno;
                                if (is_array($predmerJcIzmena ?? null) && isset($predmerJcIzmena['cena']) && is_numeric($predmerJcIzmena['cena'])) {
                                    $dispCena = $fmtPrice((float) $predmerJcIzmena['cena']);
                                }
                                if (! empty($hidePredmerPrices)) {
                                    $origCena = '—';
                                    $origUkupno = '—';
                                    $dispCena = '—';
                                    $dispUkupno = '—';
                                }
                            @endphp
                            <td class="js-oc-pick oc-pick-predmer {{ $predmerPicked ? 'oc-picked-predmer' : '' }}"
                                data-oc-col="p-5"
                                data-bid-id="">
                                <span class="js-oc-cell-value js-oc-pick-value"
                                      data-oc-predmer-kind="cena"
                                      data-oc-original="{{ $origCena }}"
                                      title="Dupli klik: zadrži cenu iz predmera investitora">{{ $dispCena }}</span>@if($fiBadgeLabel !== null && $writeSelectedToPredmer && empty($hidePredmerPrices))<span class="oc-fi-badge js-oc-fi-badge" title="FI dodat pri izboru cene">FI {{ $fiBadgeLabel }}%</span>@endif
                                @include('offer-comparison.partials.cell-note', ['matchKey' => $matchKey, 'cellKey' => 'p:cena', 'note' => $rowNotes['p:cena'] ?? null, 'canWrite' => $canWriteCell, 'digitron' => true])
                            </td>
                            <td class="js-oc-pick oc-pick-predmer {{ $predmerPicked ? 'oc-picked-predmer' : '' }}"
                                data-oc-col="p-6"
                                data-bid-id="">
                                <span class="js-oc-cell-value js-oc-pick-value"
                                      data-oc-predmer-kind="ukupno"
                                      data-oc-original="{{ $origUkupno }}"
                                      title="Dupli klik: zadrži cenu iz predmera investitora">{{ $dispUkupno }}</span>
                                @include('offer-comparison.partials.cell-note', ['matchKey' => $matchKey, 'cellKey' => 'p:ukupno', 'note' => $rowNotes['p:ukupno'] ?? null, 'canWrite' => $canWriteCell])
                            </td>
                            <td data-oc-col="p-7"><span class="js-oc-cell-value">{{ ($row['predmer_isporuka'] ?? '') !== '' ? $row['predmer_isporuka'] : '' }}</span>{{ ($row['predmer_isporuka'] ?? '') !== '' ? '' : '—' }}
                                @include('offer-comparison.partials.cell-note', ['matchKey' => $matchKey, 'cellKey' => 'p:isporuka', 'note' => $rowNotes['p:isporuka'] ?? null, 'canWrite' => $canWriteCell])
                            </td>
                            @endif
                            @include('offer-comparison.partials.bid-cells', ['appliedFi' => $appliedFi, 'fiBadgeLabel' => $fiBadgeLabel])
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @php
                $recapKey = ($block['file'] ?? '').'||'.($block['sheet'] ?? '');
                $recapTables = is_array($comparison->meta['excel_recap_tables'] ?? null) ? $comparison->meta['excel_recap_tables'] : [];
                $recapTable = is_array($recapTables[$recapKey] ?? null) ? $recapTables[$recapKey] : null;
                if (is_array($recapTable)) {
                    $recapTable = \App\Support\ExcelSheetCopy::fillDisplayedCrossSheets(
                        $recapTable,
                        (string) ($block['file'] ?? ''),
                        (string) ($block['sheet'] ?? ''),
                        is_array($comparison->meta['excel_sheet_grids'] ?? null) ? $comparison->meta['excel_sheet_grids'] : [],
                        is_array($comparison->meta['excel_formula_grids'] ?? null) ? $comparison->meta['excel_formula_grids'] : [],
                        is_array($diff['formula_sheet_values'] ?? null) ? $diff['formula_sheet_values'] : []
                    );
                }
                $recapCalc = [];
                $recapLines = [];
                foreach ($block['rows'] as $recapRow) {
                    if (($recapRow['grid_section'] ?? '') !== 'recap') {
                        continue;
                    }
                    $recapExcelRow = (int) ($recapRow['excel_row'] ?? 0);
                    if ($recapExcelRow < 1) {
                        continue;
                    }
                    $recapLines[$recapExcelRow] = (int) ($recapRow['line_id'] ?? 0);
                    $recapCalc[$recapExcelRow] = is_array($recapRow['grid_formula_values'] ?? null) ? $recapRow['grid_formula_values'] : [];
                }
                $fallbackFormulaValues = is_array($diff['formula_sheet_values'] ?? null) ? $diff['formula_sheet_values'] : [];
                foreach ($fallbackFormulaValues as $fallbackFormulaSheet => $fallbackFormulaRows) {
                    $fallbackMatches = \App\Support\ExcelSheetCopy::sameFormulaSheet((string) ($block['sheet'] ?? ''), (string) $fallbackFormulaSheet);
                    if (! $fallbackMatches || ! is_array($fallbackFormulaRows)) {
                        continue;
                    }
                    foreach ($fallbackFormulaRows as $fallbackExcelRow => $fallbackCols) {
                        if (! is_array($fallbackCols)) {
                            continue;
                        }
                        $fallbackRowNo = (int) $fallbackExcelRow;
                        $fallbackExisting = is_array($recapCalc[$fallbackRowNo] ?? null) ? $recapCalc[$fallbackRowNo] : [];
                        foreach ($fallbackCols as $fallbackIndex => $fallbackRaw) {
                            $fallbackCurrent = $fallbackExisting[$fallbackIndex] ?? null;
                            $fallbackBlank = $fallbackCurrent === null || $fallbackCurrent === '' || (is_numeric($fallbackCurrent) && abs((float) $fallbackCurrent) < 0.0000001);
                            $fallbackIncoming = is_numeric($fallbackRaw) && abs((float) $fallbackRaw) >= 0.0000001;
                            if ($fallbackBlank && ($fallbackIncoming || $fallbackCurrent === null || $fallbackCurrent === '')) {
                                $fallbackExisting[$fallbackIndex] = $fallbackRaw;
                            }
                        }
                        $recapCalc[$fallbackRowNo] = $fallbackExisting;
                    }
                }
            @endphp
            @if(empty($showExcelCopy))
            @include('offer-comparison.partials.recap-table', [
                'recapTable' => $recapTable,
                'recapCalc' => $recapCalc,
                'recapLines' => $recapLines,
                'formulaCellsOnly' => true,
                'crossSheetLookup' => [
                    'file' => (string) ($block['file'] ?? ''),
                    'sheets' => is_array($comparison->meta['excel_sheet_grids'] ?? null) ? $comparison->meta['excel_sheet_grids'] : [],
                    'formulas' => is_array($comparison->meta['excel_formula_grids'] ?? null) ? $comparison->meta['excel_formula_grids'] : [],
                    'calculated' => is_array($diff['formula_sheet_values'] ?? null) ? $diff['formula_sheet_values'] : [],
                ],
            ])
            @endif
            @endif
            </div>
            @endforeach
            </div>
        </div>
        <div class="small text-muted mt-2">
            {{ count($rows) }} stavki · {{ $bids->count() }} ponuda.
            Header ponude prati kolone predmera od opisa pozicije.
            Dupli klik na jediničnu cenu ponude bira tu cenu, dodaje FI iz TEP 0 i upisuje je u predmer (plavo se označi samo ta ćelija); bez unetog FI izbor nije moguć.
            Ponovni dupli klik deselektuje (vraća predmer).
            Dupli klik na drugu jediničnu cenu za istu poziciju zamenjuje prethodni izbor.
            Dupli klik na vrednost predmera vraća cenu investitora.
            Olovka upisuje izmenu ćelije (i u kolonama cene) — čuva se odmah, bez dugmeta Sačuvaj.
            Na ponudi za ručnu kalkulaciju, digitron računa izraz na = (uključujući zagrade) i čuva celu formulu. Broj posle znaka = je jedinična cena.
            Na jediničnoj ceni predmera, isti digitron čuva formulu. Broj posle znaka = je jedinična cena predmera, a ukupno je ta cena puta količina.
            Pretraga (Ctrl+F) traži tekst ili broj u ćelijama predmera i ponuda; F3 / Shift+F3 ide na sledeće / prethodno.
            Strelice levo/desno skroluju široku tabelu.
            Plus na broju reda otvara unos naknadne pozicije: forma je već popunjena tim redom i ubacuje se odmah ispod njega. Sačuvan red je sivo-plav.
            Izmenjen opis: crveni tekst je nov/izmenjen, precrtano je uklonjeno.
        </div>
        @if(! empty($formulaErrors))
            <div class="alert alert-warning mt-3 mb-0 small">
                <div class="fw-semibold mb-1">Formule nisu izračunate</div>
                <ul class="mb-0">
                    @foreach($formulaErrors as $formulaError)
                        <li>{{ $formulaError }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    @elseif($comparison->status === 'processing')
        <div class="alert alert-warning">Obrada u toku — osveži stranicu za trenutak.</div>
    @else
        <div class="alert alert-secondary">Nema rezultata.</div>
    @endif
</div>

{{-- Modal: nova ručna ponuda --}}
<div class="modal fade" id="ocManualBidModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('offer-comparison.bids.manual', $comparison) }}" class="modal-content" id="oc-manual-bid-form">
            @csrf
            <input type="hidden" name="idempotency_key" id="oc-manual-bid-idemp" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
            <div class="modal-header">
                <h5 class="modal-title">Dodaj ponudu za ručnu kalkulaciju</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">Kolone prate predmer tenderske dokumentacije. Jediničnu cenu upiši olovkom ili digitronom. Iznos posle znaka = postaje jedinična cena, a ukupno je ta cena puta količina predmera.</p>
                <div class="alert alert-info py-2 small d-none mb-3" id="oc-manual-bid-busy">Dodajem ponudu… Ne zatvaraj ni ne šalji ponovo — zatvaranje prozora ne prekida unos.</div>
                <div class="mb-3">
                    <label class="form-label">Oznaka / kooperant</label>
                    <input type="text" name="label" class="form-control" required maxlength="255" placeholder="npr. Gradnja d.o.o." value="{{ old('label') }}">
                </div>
                <div class="mb-3">
                    <label class="form-label">Partner (opciono)</label>
                    <select name="poslovni_partner_id" class="form-select">
                        <option value="">—</option>
                        @foreach($partners as $p)
                            <option value="{{ $p->id }}">{{ $p->naziv }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-0">
                    <label class="form-label">Tip angažovanja</label>
                    <select name="tip_angazovanja" class="form-select" required>
                        @foreach($tipOptions as $tipVal => $tipLabel)
                            <option value="{{ $tipVal }}" @selected($tipVal === 'rad')>{{ $tipLabel }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal" id="oc-manual-bid-cancel">Otkaži</button>
                <button type="submit" class="btn btn-primary" id="oc-manual-bid-submit">Dodaj ponudu</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="ocDigitronModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Digitron — jedinična cena</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Sastavi izraz tasterima (uključujući <strong>( )</strong>). <strong>=</strong> ga izračuna. <strong>Sačuvaj izraz</strong> čuva celu formulu, a broj posle znaka = je jedinična cena.</p>
                <input id="oc-digitron-input" class="form-control form-control-lg text-end mb-1" readonly placeholder="0" aria-label="Izraz">
                <div id="oc-digitron-error" class="small text-danger mb-2 d-none"></div>
                <div class="oc-digitron-keys" id="oc-digitron-keys">
                    <button type="button" class="btn btn-outline-secondary" data-oc-key="c">C</button>
                    <button type="button" class="btn btn-outline-secondary" data-oc-key="bs" aria-label="Obriši poslednji znak">⌫</button>
                    <button type="button" class="btn btn-outline-secondary" data-oc-key="(">(</button>
                    <button type="button" class="btn btn-outline-secondary" data-oc-key=")">)</button>
                    <button type="button" class="btn btn-light border" data-oc-key="7">7</button>
                    <button type="button" class="btn btn-light border" data-oc-key="8">8</button>
                    <button type="button" class="btn btn-light border" data-oc-key="9">9</button>
                    <button type="button" class="btn btn-outline-secondary" data-oc-key="/">÷</button>
                    <button type="button" class="btn btn-light border" data-oc-key="4">4</button>
                    <button type="button" class="btn btn-light border" data-oc-key="5">5</button>
                    <button type="button" class="btn btn-light border" data-oc-key="6">6</button>
                    <button type="button" class="btn btn-outline-secondary" data-oc-key="*">×</button>
                    <button type="button" class="btn btn-light border" data-oc-key="1">1</button>
                    <button type="button" class="btn btn-light border" data-oc-key="2">2</button>
                    <button type="button" class="btn btn-light border" data-oc-key="3">3</button>
                    <button type="button" class="btn btn-outline-secondary" data-oc-key="-">−</button>
                    <button type="button" class="btn btn-light border" data-oc-key="0">0</button>
                    <button type="button" class="btn btn-light border" data-oc-key=",">,</button>
                    <button type="button" class="btn btn-outline-secondary" data-oc-key="+">+</button>
                    <button type="button" class="btn btn-dark" data-oc-key="=">=</button>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Otkaži</button>
                <button type="button" class="btn btn-dark" id="oc-digitron-save">Sačuvaj izraz</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="ocCellHistoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Istorija izmena</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <div id="oc-cell-history-body" class="small text-muted">Učitavanje…</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Zatvori</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="ocStampModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Pečat — <span id="oc-stamp-title">ponuda</span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Pregled označenih jediničnih (klik / Ctrl / Shift). FI % obračunava izlaznu jediničnu: JC ponude × (1 + FI / 100), pa ukupno × količina.</p>
                <div id="oc-stamp-all" class="border rounded p-2 mb-2 d-none">
                    <p class="small mb-2">Nijedna jedinična nije označena.</p>
                    <button type="button" class="btn btn-sm btn-outline-dark" id="oc-stamp-all-btn">Sve jedinične ove ponude</button>
                </div>
                <div class="mb-3" style="max-width: 16rem;">
                    <label class="form-label small mb-1" for="oc-stamp-margin">FI % za pečat</label>
                    <div class="input-group">
                        <input type="number" step="any" class="form-control" id="oc-stamp-margin" placeholder="npr. 10">
                        <span class="input-group-text">%</span>
                    </div>
                </div>
                <div id="oc-stamp-empty" class="alert alert-light border small d-none mb-2">Nema jediničnih cena za pečat. Potvrda je neaktivna.</div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Šifra</th>
                                <th>Opis</th>
                                <th class="text-end">Jedinična ponude</th>
                                <th class="text-end">Izlazna jedinična</th>
                                <th class="text-end">Izlazno ukupno</th>
                            </tr>
                        </thead>
                        <tbody id="oc-stamp-rows"></tbody>
                    </table>
                </div>
                <div id="oc-stamp-error" class="small text-danger mt-2 d-none"></div>
                <div id="oc-stamp-ok" class="small text-success mt-2 d-none"></div>
                <div id="oc-stamp-restored" class="small text-muted mt-2 d-none"></div>
                <div id="oc-stamp-history" class="d-none"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Zatvori</button>
                <button type="button" class="btn btn-dark" id="oc-stamp-save">Potvrdi pečat</button>
            </div>
        </div>
    </div>
</div>
<script type="application/json" id="oc-pecat-istorija">@json($pecatIstorija ?? [])</script>
<script type="application/json" id="oc-pecat-linije">@json(is_array($comparison->meta['pecat_linije'] ?? null) ? $comparison->meta['pecat_linije'] : [])</script>

{{-- Modal: JC na predmer linijama --}}
<div class="modal fade" id="ocManualLinesModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <form method="POST" id="oc-manual-lines-form" class="modal-content" action="#">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Ručni unos JC — <span id="oc-manual-lines-title">ponuda</span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Količina je iz predmera investitora. Unesi JC (ukupno se računa automatski ako ostaviš prazno).</p>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Šifra / rb</th>
                                <th>Opis</th>
                                <th>JM</th>
                                <th>Kol.</th>
                                <th style="min-width:110px;">JC</th>
                                <th style="min-width:110px;">Ukupno</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($predmerLines as $idx => $pline)
                                @php
                                    $existingByBid = [];
                                    foreach ($manualBids as $mb) {
                                        $ev = $pline->valueForBid((int) $mb->id);
                                        $existingByBid[(int) $mb->id] = [
                                            'cena' => $ev && $ev->status !== 'missing' ? $ev->cena : null,
                                            'ukupno' => $ev && $ev->status !== 'missing' ? $ev->ukupno : null,
                                        ];
                                    }
                                @endphp
                                <tr class="js-oc-manual-line"
                                    data-line-id="{{ $pline->id }}"
                                    data-existing='@json($existingByBid)'>
                                    <td>
                                        <div class="fw-semibold">{{ $pline->sifra ?: '—' }}</div>
                                        @if($pline->redni_broj)<div class="text-muted small">rb {{ $pline->redni_broj }}</div>@endif
                                    </td>
                                    <td style="max-width:280px;">{{ \Illuminate\Support\Str::limit((string) $pline->opis, 120) }}</td>
                                    <td>{{ $pline->jm ?: '—' }}</td>
                                    <td>{{ $fmt($pline->predmer_kolicina) }}</td>
                                    <td>
                                        <input type="hidden" name="lines[{{ $idx }}][line_id]" value="{{ $pline->id }}">
                                        <input type="number" step="any" name="lines[{{ $idx }}][cena]"
                                               class="form-control form-control-sm js-oc-manual-cena"
                                               data-kolicina="{{ $pline->predmer_kolicina }}"
                                               placeholder="0,00">
                                    </td>
                                    <td>
                                        <input type="number" step="any" name="lines[{{ $idx }}][ukupno]"
                                               class="form-control form-control-sm js-oc-manual-ukupno"
                                               placeholder="auto">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($predmerLines->isEmpty())
                    <div class="alert alert-warning mb-0">Nema predmer linija — prvo uporedi sa predmerom investitora.</div>
                @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Otkaži</button>
                <button type="submit" class="btn btn-primary" @disabled($predmerLines->isEmpty())>Sačuvaj cene</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="ocManualLineModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="POST" action="{{ route('offer-comparison.lines.manual', $comparison) }}" id="oc-manual-line-form" class="modal-content">
            @csrf
            <input type="hidden" name="after_line_id" id="oc-after-line-id" value="">
            <div class="modal-header">
                <h5 class="modal-title">Naknadna pozicija</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning mb-3" id="oc-insert-banner">
                    <div class="fw-semibold">Ubaciće se odmah ispod ovog reda</div>
                    <div id="oc-after-line-label" class="mt-1"></div>
                </div>
                <input type="hidden" name="naknadni_radovi" value="0">
                <input class="form-check-input d-none" type="checkbox" name="naknadni_radovi" value="1" id="oc-naknadni-check" checked>
                <input type="hidden" name="source_file" id="oc-ml-source-file" value="">
                <input type="hidden" name="source_sheet" id="oc-ml-source-sheet" value="">
                <p class="small text-muted mb-2 d-none" id="oc-ml-columns-note">Kolone su iste kao na ovom predmeru.</p>
                <div class="row g-2 d-none" id="oc-ml-columns"></div>
                <div class="row g-2" id="oc-ml-fixed">
                    <div class="col-md-4">
                        <label class="form-label small">Šifra</label>
                        <input type="text" name="sifra" class="form-control form-control-sm" maxlength="128">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Redni broj</label>
                        <input type="text" name="redni_broj" class="form-control form-control-sm" maxlength="64">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">JM</label>
                        <input type="text" name="jm" class="form-control form-control-sm" maxlength="64">
                    </div>
                    <div class="col-12">
                        <label class="form-label small">Opis</label>
                        <textarea name="opis" class="form-control form-control-sm" rows="3" required maxlength="5000"></textarea>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Količina</label>
                        <input type="number" step="any" name="kolicina" id="oc-ml-kolicina" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Jedinična cena</label>
                        <input type="number" step="any" name="cena" id="oc-ml-cena" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Ukupno</label>
                        <div class="form-control form-control-sm bg-light" id="oc-ml-ukupno">—</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small">Isporuka</label>
                        <input type="text" name="isporuka" class="form-control form-control-sm" maxlength="255">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Otkaži</button>
                <button type="submit" class="btn btn-primary">Sačuvaj red</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="ocImageModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content bg-dark border-0">
            <div class="modal-header border-0 py-2">
                <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body pt-0 text-center">
                <img id="oc-image-modal-img" alt="" style="max-width:100%;max-height:82vh;width:auto;height:auto;">
            </div>
        </div>
    </div>
</div>
<script type="application/json" id="oc-bid-diff-lines">@json($bidDiffLines)</script>
@endsection

@push('scripts')
<script>
(function () {
    const grid = document.getElementById('oc-cmp-scroll');
    const raw = document.getElementById('oc-bid-diff-lines');
    if (!grid || !raw) return;
    let lines = {};
    try { lines = JSON.parse(raw.textContent || '{}'); } catch (e) { lines = {}; }
    let activeBtn = null;
    const tip = document.createElement('div');
    tip.className = 'oc-bid-tip';
    tip.hidden = true;
    document.body.appendChild(tip);

    function hideTip() { tip.hidden = true; }

    function clearBidMark() {
        grid.querySelectorAll('tr.oc-bid-mark').forEach(function (tr) { tr.classList.remove('oc-bid-mark'); });
        if (activeBtn) activeBtn.classList.remove('is-on');
        activeBtn = null;
    }

    function showBidMark(btn) {
        const bidId = String(btn.getAttribute('data-bid-id') || '');
        const mark = String(btn.getAttribute('data-mark') || '');
        const ids = new Set(((lines[bidId] && lines[bidId][mark]) || []).map(function (id) { return String(id); }));
        clearBidMark();
        if (!ids.size) return;
        grid.querySelectorAll('tr[data-line-id]').forEach(function (tr) {
            if (ids.has(String(tr.getAttribute('data-line-id') || ''))) tr.classList.add('oc-bid-mark');
        });
        btn.classList.add('is-on');
        activeBtn = btn;
    }

    grid.addEventListener('mouseover', function (e) {
        const btn = e.target.closest('.oc-bid-info');
        if (!btn || !grid.contains(btn)) return;
        tip.textContent = btn.getAttribute('aria-label') || '';
        tip.hidden = false;
        const box = btn.getBoundingClientRect();
        tip.style.left = Math.max(8, box.left) + 'px';
        tip.style.top = (box.bottom + 6) + 'px';
    });
    grid.addEventListener('mouseout', function (e) {
        const btn = e.target.closest('.oc-bid-info');
        if (!btn) return;
        const next = e.relatedTarget && e.relatedTarget.closest ? e.relatedTarget.closest('.oc-bid-info') : null;
        if (next === btn) return;
        hideTip();
    });
    grid.addEventListener('click', function (e) {
        const btn = e.target.closest('.oc-bid-info');
        if (btn && grid.contains(btn)) {
            e.preventDefault();
            e.stopPropagation();
            hideTip();
            if (btn === activeBtn) clearBidMark();
            else showBidMark(btn);
            return;
        }
        if (activeBtn) clearBidMark();
    });
})();
</script>
<script>
(function () {
    const grid = document.getElementById('oc-cmp-scroll');
    const btn = document.getElementById('oc-copy-cells');
    if (!grid || !btn) return;
    let on = false;
    let anchor = null;

    function rowTds(tr) {
        return Array.from(tr.querySelectorAll(':scope > td'));
    }

    function visibleRows(table) {
        return Array.from(table.querySelectorAll('tbody tr.js-cmp-row')).filter(function (tr) {
            if (tr.style.display === 'none') return false;
            const block = tr.closest('.js-oc-sheet-block');
            if (!block) return true;
            if (block.classList.contains('oc-sheet-hidden')) return false;
            return block.style.display !== 'none';
        });
    }

    function posOf(td) {
        const tr = td.closest('tr');
        const table = td.closest('table');
        if (!tr || !table || !tr.classList.contains('js-cmp-row')) return null;
        const rows = visibleRows(table);
        const rowIndex = rows.indexOf(tr);
        const colIndex = rowTds(tr).indexOf(td);
        if (rowIndex < 0 || colIndex < 0) return null;
        return { table: table, rows: rows, rowIndex: rowIndex, colIndex: colIndex, td: td };
    }

    function clearSel() {
        grid.querySelectorAll('td.oc-copy-sel').forEach(function (td) {
            td.classList.remove('oc-copy-sel');
        });
    }

    function paintButton() {
        const n = grid.querySelectorAll('td.oc-copy-sel').length;
        btn.classList.toggle('btn-success', on);
        btn.classList.toggle('btn-outline-success', !on);
        if (!on) {
            btn.textContent = 'Selektuj ćelije';
            return;
        }
        btn.textContent = n > 0 ? ('Kopiraj (' + n + ')') : 'Prekini kopiranje';
    }

    function setMode(next) {
        if (next && grid.classList.contains('oc-stamp-mode')) return;
        on = next;
        grid.classList.toggle('oc-copy-mode', on);
        if (!on) {
            clearSel();
            anchor = null;
        } else {
            grid.querySelectorAll('.js-oc-cell-editor').forEach(function (editor) {
                editor.classList.add('d-none');
            });
        }
        paintButton();
    }

    function cellText(td) {
        const value = td.querySelector('.js-oc-cell-value');
        let text = value ? value.textContent : '';
        if (!String(text).trim()) {
            const clone = td.cloneNode(true);
            clone.querySelectorAll('.oc-cell-tools, .js-oc-cell-note, .js-oc-cell-editor, .js-oc-fali-badge, .js-oc-insert-after, button, img, .badge').forEach(function (el) {
                el.remove();
            });
            text = clone.textContent || '';
        }
        text = String(text).replace(/\s+/g, ' ').trim();
        if (text === '—') text = '';
        return text;
    }

    function selectedMatrix() {
        const cells = Array.from(grid.querySelectorAll('td.oc-copy-sel'));
        if (!cells.length) return [];
        const table = cells[0].closest('table');
        const rows = visibleRows(table);
        let r1 = Infinity;
        let r2 = -1;
        let c1 = Infinity;
        let c2 = -1;
        const picked = new Set(cells);
        cells.forEach(function (td) {
            const pos = posOf(td);
            if (!pos || pos.table !== table) return;
            r1 = Math.min(r1, pos.rowIndex);
            r2 = Math.max(r2, pos.rowIndex);
            c1 = Math.min(c1, pos.colIndex);
            c2 = Math.max(c2, pos.colIndex);
        });
        const matrix = [];
        for (let r = r1; r <= r2; r++) {
            const tds = rowTds(rows[r]);
            const line = [];
            for (let c = c1; c <= c2; c++) {
                line.push(tds[c] && picked.has(tds[c]) ? cellText(tds[c]) : '');
            }
            matrix.push(line);
        }
        return matrix;
    }

    function copySelection() {
        const matrix = selectedMatrix();
        if (!matrix.length) return Promise.resolve(false);
        const payload = matrix.map(function (line) { return line.join('\t'); }).join('\r\n');
        const html = '<table><tbody>' + matrix.map(function (line) {
            return '<tr>' + line.map(function (cell) {
                return '<td>' + String(cell).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</td>';
            }).join('') + '</tr>';
        }).join('') + '</tbody></table>';
        const write = function () {
            if (navigator.clipboard && window.ClipboardItem && navigator.clipboard.write) {
                return navigator.clipboard.write([new ClipboardItem({
                    'text/plain': new Blob([payload], { type: 'text/plain' }),
                    'text/html': new Blob([html], { type: 'text/html' })
                })]);
            }
            if (navigator.clipboard && navigator.clipboard.writeText) {
                return navigator.clipboard.writeText(payload);
            }
            const area = document.createElement('textarea');
            area.value = payload;
            area.setAttribute('readonly', 'readonly');
            area.style.position = 'fixed';
            area.style.left = '-9999px';
            document.body.appendChild(area);
            area.select();
            document.execCommand('copy');
            area.remove();
            return Promise.resolve();
        };
        return write().then(function () {
            btn.textContent = 'Kopirano';
            setTimeout(function () { setMode(false); }, 700);
        }).catch(function () {
            btn.textContent = 'Nije kopirano';
            setTimeout(paintButton, 1200);
        });
    }

    function applyClick(td, e) {
        const pos = posOf(td);
        if (!pos) return;
        if (anchor && anchor.table !== pos.table && !e.shiftKey) {
            clearSel();
            anchor = null;
        }
        if (e.shiftKey && anchor && anchor.table === pos.table) {
            clearSel();
            const r1 = Math.min(anchor.rowIndex, pos.rowIndex);
            const r2 = Math.max(anchor.rowIndex, pos.rowIndex);
            const c1 = Math.min(anchor.colIndex, pos.colIndex);
            const c2 = Math.max(anchor.colIndex, pos.colIndex);
            for (let r = r1; r <= r2; r++) {
                const tds = rowTds(anchor.rows[r] || pos.rows[r]);
                for (let c = c1; c <= c2 && c < tds.length; c++) {
                    if (tds[c]) tds[c].classList.add('oc-copy-sel');
                }
            }
        } else if (e.ctrlKey || e.metaKey) {
            if (anchor && anchor.table !== pos.table) clearSel();
            td.classList.toggle('oc-copy-sel');
            anchor = pos;
        } else {
            clearSel();
            td.classList.add('oc-copy-sel');
            anchor = pos;
        }
        paintButton();
    }

    btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (!on) {
            setMode(true);
            return;
        }
        const n = grid.querySelectorAll('td.oc-copy-sel').length;
        if (n === 0) {
            setMode(false);
            return;
        }
        copySelection();
    });

    function blockGridEvent(e) {
        if (!on || !grid.contains(e.target)) return;
        if (e.target.closest && e.target.closest('#oc-copy-cells')) return;
        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();
    }

    ['mousedown', 'mouseup', 'click', 'dblclick', 'contextmenu'].forEach(function (type) {
        grid.addEventListener(type, function (e) {
            if (!on) return;
            blockGridEvent(e);
            if (type === 'mousedown') {
                const td = e.target.closest('td');
                if (td && grid.contains(td)) applyClick(td, e);
            }
        }, true);
    });

    document.addEventListener('keydown', function (e) {
        if (!on) return;
        const typing = e.target && (e.target.closest && e.target.closest('input, textarea, select'));
        if (e.key === 'Escape') {
            e.preventDefault();
            setMode(false);
            return;
        }
        if ((e.ctrlKey || e.metaKey) && (e.key === 'c' || e.key === 'C') && !typing) {
            if (grid.querySelector('td.oc-copy-sel')) {
                e.preventDefault();
                copySelection();
            }
        }
    });
})();
(function () {
    const grid = document.getElementById('oc-cmp-scroll');
    const modalEl = document.getElementById('ocStampModal');
    const rowsBody = document.getElementById('oc-stamp-rows');
    const marginInput = document.getElementById('oc-stamp-margin');
    const saveBtn = document.getElementById('oc-stamp-save');
    const emptyEl = document.getElementById('oc-stamp-empty');
    const errorEl = document.getElementById('oc-stamp-error');
    const okEl = document.getElementById('oc-stamp-ok');
    const titleEl = document.getElementById('oc-stamp-title');
    if (!grid || !modalEl || !rowsBody || !marginInput || !saveBtn) return;
    let stampBidId = '';
    let stampBidRucna = false;
    let stampRows = [];
    const historyBox = document.getElementById('oc-stamp-history');
    const restoredEl = document.getElementById('oc-stamp-restored');

    function readJson(id, fallback) {
        const el = document.getElementById(id);
        if (!el) return fallback;
        try {
            const parsed = JSON.parse(el.textContent || '');
            return parsed && typeof parsed === 'object' ? parsed : fallback;
        } catch (e) {
            return fallback;
        }
    }

    let pecatHistory = readJson('oc-pecat-istorija', []);
    let pecatLinije = readJson('oc-pecat-linije', {});
    if (!Array.isArray(pecatHistory)) pecatHistory = [];
    if (!pecatLinije || Array.isArray(pecatLinije)) pecatLinije = {};

    function parseAmount(text) {
        let t = String(text || '').replace(/\u00a0/g, '').replace(/\s/g, '');
        if (t === '' || t === '—' || t === '-') return null;
        if (t.indexOf(',') >= 0) t = t.replace(/\./g, '').replace(',', '.');
        else if ((t.match(/\./g) || []).length > 1) t = t.replace(/\./g, '');
        const n = Number(t);
        return Number.isFinite(n) ? n : null;
    }

    function cellAmount(td) {
        if (!td) return null;
        if (stampBidRucna) {
            const note = td.querySelector('.js-oc-izmena-pick');
            if (note && !note.classList.contains('d-none')) {
                const fromNote = parseAmount(note.textContent);
                if (fromNote !== null) return fromNote;
            }
        }
        const value = td.querySelector('.js-oc-pick-value, .js-oc-cell-value');
        return parseAmount(value ? value.textContent : '');
    }

    function rowIsOnScreen(tr) {
        if (!tr || tr.style.display === 'none') return false;
        const block = tr.closest('.js-oc-sheet-block');
        if (!block) return true;
        if (block.classList.contains('oc-sheet-hidden')) return false;
        return block.style.display !== 'none';
    }

    function fmtMoney(n) {
        if (n === null || !Number.isFinite(n)) return '—';
        return n.toLocaleString('sr-RS', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function predmerPricesHidden() {
        const el = document.getElementById('oc-cmp-scroll');
        return !!(el && el.getAttribute('data-hide-predmer-prices') === '1');
    }

    function paintStampedPredmer(data) {
        if (predmerPricesHidden()) return;
        const rows = (data && data.predmer) || [];
        const bidId = String((data && data.bid_id) || stampBidId || '');
        const slot = (data && data.slot) || 'puna';
        rows.forEach(function (row) {
            grid.querySelectorAll('tr.js-cmp-row[data-line-id="' + row.line_id + '"]').forEach(function (tr) {
                tr.querySelectorAll('[data-oc-predmer-kind="cena"]').forEach(function (el) {
                    el.textContent = fmtMoney(row.cena);
                });
                if (row.ukupno !== null && row.ukupno !== undefined) {
                    tr.setAttribute('data-ukupno-marza', String(row.ukupno));
                }
                if (slot === 'rad') {
                    tr.setAttribute('data-selected-rad', bidId);
                    tr.setAttribute('data-selected-bid', '');
                } else if (slot === 'materijal') {
                    tr.setAttribute('data-selected-mat', bidId);
                    tr.setAttribute('data-selected-bid', '');
                } else {
                    tr.setAttribute('data-selected-bid', bidId);
                    tr.setAttribute('data-selected-rad', '');
                    tr.setAttribute('data-selected-mat', '');
                }
            });
        });
    }

    function showNote(el, text) {
        if (!el) return;
        if (!text) {
            el.textContent = '';
            el.classList.add('d-none');
            return;
        }
        el.textContent = text;
        el.classList.remove('d-none');
    }

    function rowFromUnitCell(td, allowEmpty) {
        const tr = td.closest('tr.js-cmp-row');
        if (!tr || !rowIsOnScreen(tr)) return null;
        if (tr.getAttribute('data-nije-pozicija') === '1' || tr.getAttribute('data-van-obrade') === '1') return null;
        const lineId = tr.getAttribute('data-line-id') || '';
        if (lineId === '') return null;
        const cena = cellAmount(td);
        if (cena === null && !allowEmpty) return null;
        return {
            lineId: lineId,
            sifra: tr.getAttribute('data-oc-sifra') || '',
            opis: tr.getAttribute('data-oc-opis') || '',
            cena: cena,
            kolicina: parseAmount(tr.getAttribute('data-oc-kolicina') || ''),
            td: td
        };
    }

    function lineStampedForBid(lineId, bidId) {
        const saved = pecatLinije[String(lineId)];
        return !!(saved && String(saved.bid_id) === String(bidId));
    }

    function unitCells(bidId, onlyMarked, onlyPriced) {
        const id = String(bidId);
        const selector = (onlyMarked ? 'td.oc-stamp-sel' : 'td') + '[data-bid-kind="cena"][data-bid-col="' + id + '"]';
        const seen = new Set();
        const out = [];
        grid.querySelectorAll(selector).forEach(function (td) {
            const tr = td.closest('tr.js-cmp-row');
            if (!tr || seen.has(tr) || !rowIsOnScreen(tr)) return;
            const row = rowFromUnitCell(td, !onlyPriced);
            if (!row) return;
            seen.add(tr);
            out.push(row);
        });
        return out;
    }

    const stampBar = document.getElementById('oc-stamp-bar');
    const stampBarLabel = document.getElementById('oc-stamp-bar-label');
    const stampCancelBtn = document.getElementById('oc-stamp-cancel');
    const stampReviewBtn = document.getElementById('oc-stamp-review');
    const stampAllBox = document.getElementById('oc-stamp-all');
    const stampAllBtn = document.getElementById('oc-stamp-all-btn');
    const copyBtn = document.getElementById('oc-copy-cells');
    let stampLabel = '';

    function stampMarkCount() {
        let n = 0;
        grid.querySelectorAll('td.oc-stamp-sel').forEach(function (td) {
            if (rowIsOnScreen(td.closest('tr.js-cmp-row'))) n++;
        });
        return n;
    }

    function stampCountWord(n) {
        if (n % 10 === 1 && n % 100 !== 11) return 'jedinična';
        if (n % 10 >= 2 && n % 10 <= 4 && (n % 100 < 12 || n % 100 > 14)) return 'jedinične';
        return 'jediničnih';
    }

    function paintStampBar() {
        if (!stampBarLabel) return;
        const n = stampMarkCount();
        stampBarLabel.textContent = 'Pečat za ' + (stampLabel || 'ponudu') + ' · ' + n + ' ' + stampCountWord(n);
    }

    let stampAnchor = null;

    function clearStampMarks() {
        grid.querySelectorAll('.oc-stamp-target, .oc-stamp-sel').forEach(function (td) {
            td.classList.remove('oc-stamp-target', 'oc-stamp-sel');
        });
        stampAnchor = null;
    }

    function clearStampSelectionOnly() {
        grid.querySelectorAll('td.oc-stamp-sel').forEach(function (td) {
            td.classList.remove('oc-stamp-sel');
        });
    }

    function stampTargetsOnScreen() {
        return Array.from(grid.querySelectorAll('td.oc-stamp-target')).filter(function (td) {
            return rowIsOnScreen(td.closest('tr.js-cmp-row'));
        });
    }

    function markStampTargets() {
        if (!stampBidId) return;
        // Every on-screen unit cell of this bid is a target. Unmatched / already-stamped
        // rows are filtered later in the review modal (same as pre-Excel pečat).
        grid.querySelectorAll('td[data-bid-kind="cena"][data-bid-col="' + stampBidId + '"]').forEach(function (td) {
            const tr = td.closest('tr.js-cmp-row');
            if (!tr || !rowIsOnScreen(tr)) return;
            td.classList.add('oc-stamp-target');
        });
    }

    /** Resolve unit-price td even if markStampTargets has not painted the class yet. */
    function resolveStampUnitTd(fromEl) {
        if (!stampBidId || !fromEl || !fromEl.closest) return null;
        const td = fromEl.closest('td[data-bid-kind="cena"]');
        if (!td || !grid.contains(td)) return null;
        if (String(td.getAttribute('data-bid-col') || '') !== String(stampBidId)) return null;
        const tr = td.closest('tr.js-cmp-row');
        if (!tr || !rowIsOnScreen(tr)) return null;
        td.classList.add('oc-stamp-target');
        return td;
    }

    /** Excel-like: click = one cell; Ctrl/Cmd = toggle; Shift = range from anchor. */
    function applyStampClick(td, e) {
        td.classList.add('oc-stamp-target');
        const targets = stampTargetsOnScreen();
        let index = targets.indexOf(td);
        if (index < 0) {
            // Fallback: still allow single-cell select if filter list is stale.
            clearStampSelectionOnly();
            td.classList.add('oc-stamp-sel');
            stampAnchor = td;
            paintStampBar();
            return;
        }
        if (e.shiftKey && stampAnchor && targets.indexOf(stampAnchor) >= 0) {
            const a = targets.indexOf(stampAnchor);
            const from = Math.min(a, index);
            const to = Math.max(a, index);
            clearStampSelectionOnly();
            for (let i = from; i <= to; i++) {
                targets[i].classList.add('oc-stamp-sel');
            }
            stampAnchor = td;
        } else if (e.ctrlKey || e.metaKey) {
            td.classList.toggle('oc-stamp-sel');
            stampAnchor = td;
        } else {
            clearStampSelectionOnly();
            td.classList.add('oc-stamp-sel');
            stampAnchor = td;
        }
        paintStampBar();
    }

    function endStampMode() {
        clearStampMarks();
        grid.classList.remove('oc-stamp-mode');
        if (stampBar) stampBar.classList.add('d-none');
        if (copyBtn) {
            copyBtn.disabled = false;
            copyBtn.removeAttribute('title');
        }
    }

    function startStampMode(btn) {
        if (grid.classList.contains('oc-copy-mode')) return;
        const nextId = btn.getAttribute('data-bid-id') || '';
        if (nextId === '') return;
        clearStampMarks();
        stampBidId = nextId;
        stampBidRucna = btn.getAttribute('data-bid-rucna') === '1';
        stampLabel = btn.getAttribute('data-bid-label') || 'ponuda';
        // Mark targets before mode class so the first click has something to hit.
        markStampTargets();
        grid.classList.add('oc-stamp-mode');
        if (stampBar) stampBar.classList.remove('d-none');
        if (copyBtn) {
            copyBtn.disabled = true;
            copyBtn.title = 'Prvo otkaži pečat.';
        }
        paintStampBar();
        if (stampBar) stampBar.scrollIntoView({ block: 'nearest' });
    }

    function lastMarginForBid(bidId) {
        const hit = pecatHistory.find(function (event) {
            return String(event.bid_id) === String(bidId) && event.margin_percent !== null && event.margin_percent !== undefined && event.margin_percent !== '';
        });
        return hit ? String(hit.margin_percent) : '';
    }

    function paintHistory(bidId) {
        if (!historyBox) return;
        historyBox.replaceChildren();
        const mine = pecatHistory.filter(function (event) { return String(event.bid_id) === String(bidId); });
        if (!mine.length) {
            historyBox.classList.add('d-none');
            return;
        }
        historyBox.classList.remove('d-none');
        const title = document.createElement('div');
        title.className = 'small fw-semibold mt-3 mb-2';
        title.textContent = 'Istorija izbora';
        historyBox.appendChild(title);
        mine.forEach(function (event) {
            const block = document.createElement('div');
            block.className = 'border rounded p-2 mb-2 small';
            const head = document.createElement('div');
            head.className = 'text-muted mb-1';
            const percent = event.margin_percent !== null && event.margin_percent !== undefined && event.margin_percent !== ''
                ? String(event.margin_percent) + '%'
                : '';
            head.textContent = [event.at, event.user, percent].filter(Boolean).join(' · ');
            block.appendChild(head);
            (event.stavke || []).forEach(function (line) {
                const row = document.createElement('div');
                row.textContent = line;
                block.appendChild(row);
            });
            historyBox.appendChild(block);
        });
    }

    function paintRows() {
        rowsBody.replaceChildren();
        const margin = parseAmount(marginInput.value);
        const factor = margin === null ? null : (1 + margin / 100);
        stampRows.forEach(function (row) {
            const tr = document.createElement('tr');
            const margined = (row.cena !== null && factor !== null) ? Math.round(row.cena * factor * 100) / 100 : null;
            const ukupno = (margined !== null && row.kolicina !== null) ? Math.round(margined * row.kolicina * 10000) / 10000 : null;
            [row.sifra || '—', row.opis || '—', fmtMoney(row.cena), fmtMoney(margined), fmtMoney(ukupno)].forEach(function (text, index) {
                const td = document.createElement('td');
                if (index >= 2) td.className = 'text-end';
                td.textContent = text;
                tr.appendChild(td);
            });
            rowsBody.appendChild(tr);
        });
        const pricedCount = stampRows.filter(function (row) { return row.cena !== null; }).length;
        saveBtn.disabled = pricedCount === 0 || margin === null;
        if (emptyEl) emptyEl.classList.toggle('d-none', pricedCount > 0);
    }

    function openStampReview(useAll) {
        if (titleEl) titleEl.textContent = stampLabel || 'ponuda';
        const pickedRows = useAll ? unitCells(stampBidId, false, true) : unitCells(stampBidId, true, false);
        const skippedStamped = pickedRows.filter(function (row) { return lineStampedForBid(row.lineId, stampBidId); }).length;
        stampRows = pickedRows.filter(function (row) { return !lineStampedForBid(row.lineId, stampBidId); });
        if (stampAllBox) stampAllBox.classList.toggle('d-none', useAll || stampMarkCount() > 0);
        if (!useAll) {
            const defined = grid.getAttribute('data-margin-defined') === '1';
            const earlierMargin = lastMarginForBid(stampBidId);
            marginInput.value = earlierMargin !== '' ? earlierMargin : (defined ? (grid.getAttribute('data-margin-percent') || '') : '');
        }
        showNote(errorEl, '');
        showNote(okEl, '');
        showNote(restoredEl, '');
        paintRows();
        if (skippedStamped > 0) {
            const freshCount = stampRows.filter(function (row) { return row.cena !== null; }).length;
            showNote(restoredEl, freshCount === 0
                ? 'Ove pozicije su već pečatirane. FI na njima ostaje.'
                : 'Već pečatirane pozicije ostaju sa svojim FI: ' + skippedStamped + '.');
            if (freshCount === 0 && emptyEl) emptyEl.classList.add('d-none');
        }
        paintHistory(stampBidId);
        if (window.bootstrap) window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.js-oc-stamp');
        if (!btn || !grid.contains(btn)) return;
        e.preventDefault();
        e.stopPropagation();
        startStampMode(btn);
    });

    // Capture like Excel / "Selektuj ćelije": block pick/dblclick while marking units.
    ['mousedown', 'mouseup', 'click', 'dblclick', 'contextmenu'].forEach(function (type) {
        grid.addEventListener(type, function (e) {
            if (!grid.classList.contains('oc-stamp-mode')) return;
            if (e.target.closest('.js-oc-stamp, #oc-stamp-bar, #oc-stamp-cancel, #oc-stamp-review')) return;
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();
            if (type !== 'mousedown') return;
            const td = resolveStampUnitTd(e.target);
            if (!td) return;
            applyStampClick(td, e);
        }, true);
    });

    if (stampCancelBtn) stampCancelBtn.addEventListener('click', endStampMode);
    if (stampReviewBtn) stampReviewBtn.addEventListener('click', function () { openStampReview(false); });
    if (stampAllBtn) stampAllBtn.addEventListener('click', function () { openStampReview(true); });
    document.addEventListener('keydown', function (e) {
        if (!grid.classList.contains('oc-stamp-mode')) return;
        if (e.key !== 'Escape') return;
        const typing = e.target && e.target.closest && e.target.closest('input, textarea, select');
        if (typing) return;
        endStampMode();
    });

    marginInput.addEventListener('input', paintRows);

    saveBtn.addEventListener('click', function () {
        const url = grid.getAttribute('data-stamp-url') || '';
        const margin = parseAmount(marginInput.value);
        const pricedRows = stampRows.filter(function (row) { return row.cena !== null; });
        showNote(errorEl, '');
        showNote(okEl, '');
        if (pricedRows.length === 0) {
            saveBtn.disabled = true;
            showNote(errorEl, 'Nema jediničnih cena za pečat.');
            return;
        }
        if (url === '' || stampBidId === '' || margin === null) {
            showNote(errorEl, 'Unesi procenat.');
            return;
        }
        saveBtn.disabled = true;
        const csrf = document.querySelector('meta[name="csrf-token"]');
        fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf ? (csrf.getAttribute('content') || '') : ''
            },
            body: JSON.stringify({
                bid_id: Number(stampBidId),
                margin_percent: margin,
                line_ids: stampRows.map(function (row) { return Number(row.lineId); })
            })
        }).then(function (res) {
            return res.json().then(function (data) { return { ok: res.ok, data: data }; });
        }).then(function (out) {
            if (!out.ok) {
                const msg = (out.data && (out.data.message || (out.data.errors && Object.values(out.data.errors)[0] && Object.values(out.data.errors)[0][0]))) || 'Pečat nije sačuvan.';
                showNote(errorEl, msg);
                paintRows();
                return;
            }
            const saved = out.data || {};
            showNote(okEl, saved.message || ('Preimenovano ' + (saved.count || 0) + ' cena.'));
            paintStampedPredmer(saved);
            if (Array.isArray(saved.formula_cells) && saved.formula_cells.length
                && typeof window.ocPaintFormulaCells === 'function') {
                window.ocPaintFormulaCells(saved.formula_cells);
            }
            if (saved.formula_pending && typeof window.ocScheduleFormulaRefresh === 'function') {
                window.ocScheduleFormulaRefresh();
            }
            if (saved.istorija) pecatHistory.unshift(saved.istorija);
            (saved.predmer || []).forEach(function (row) {
                pecatLinije[String(row.line_id)] = {
                    bid_id: Number(stampBidId),
                    margin_percent: margin,
                    cena: row.cena,
                    ukupno: row.ukupno
                };
            });
            paintHistory(stampBidId);
            document.querySelectorAll('.js-oc-stamp[data-bid-id="' + stampBidId + '"] .oc-stamp-svg').forEach(function (icon) {
                icon.classList.add('is-solid');
            });
            document.querySelectorAll('.js-oc-stamp[data-bid-id="' + stampBidId + '"]').forEach(function (btn) {
                btn.title = 'Pečatirano — pregled izbora i procenat izlazne jedinične';
            });
            endStampMode();
            saveBtn.disabled = true;
        }).catch(function () {
            showNote(errorEl, 'Pečat nije sačuvan.');
            paintRows();
        });
    });
})();
window.ocPaintFormulaCells = function (list) {
    const grid = document.getElementById('oc-cmp-scroll');
    if (!grid || !Array.isArray(list)) return;
    const sheetKey = function (name) {
        return String(name || '').replace(/^F\d+:\s*/i, '').trim().toLowerCase();
    };
    const asNumber = function (text) {
        let raw = String(text || '').replace(/\u00a0/g, '').replace(/\s/g, '');
        if (raw.indexOf(',') >= 0) raw = raw.replace(/\./g, '').replace(',', '.');
        const number = Number(raw);
        return Number.isFinite(number) ? number : null;
    };
    const sheetRoot = function (sheet) {
        if (!sheet) return grid;
        const exact = grid.querySelector('.js-oc-sheet-block[data-sheet="' + sheet.replace(/"/g, '\\"') + '"]');
        if (exact) return exact;
        const wanted = sheetKey(sheet);
        const blocks = grid.querySelectorAll('.js-oc-sheet-block');
        for (let i = 0; i < blocks.length; i++) {
            if (sheetKey(blocks[i].getAttribute('data-sheet') || '') === wanted) return blocks[i];
        }
        return grid;
    };
    list.forEach(function (cell) {
        if (!cell || !cell.formatted) return;
        const paint = function (td) {
            if (!td) return;
            const value = td.querySelector('.js-oc-cell-value');
            if (!value || value.getAttribute('data-oc-predmer-kind') === 'cena') return;
            const current = (value.textContent || '').replace(/\u00a0/g, ' ').replace(/\s+/g, ' ').trim();
            const parts = current.split(' ');
            const spacedCode = parts.length > 1 && parts.every(function (part) { return /^\d{1,4}$/.test(part); })
                && parts.slice(1).some(function (part) { return part.length !== 3; });
            if (spacedCode) return;
            const next = asNumber(cell.formatted);
            const previous = asNumber(current);
            if (next === 0 && previous !== null && Math.abs(previous) >= 0.0000001) return;
            value.textContent = cell.formatted;
        };
        if (cell.addr) {
            const root = sheetRoot(cell.sheet ? String(cell.sheet) : '');
            root.querySelectorAll('[data-oc-addr="' + String(cell.addr).replace(/"/g, '') + '"]').forEach(function (td) {
                paint(td);
            });
        }
        if (cell.line_id && cell.index !== undefined) {
            grid.querySelectorAll('tr.js-cmp-row[data-line-id="' + cell.line_id + '"]').forEach(function (tr) {
                paint(tr.querySelector('td[data-oc-col="g-' + cell.index + '"]'));
            });
        }
    });
};
document.addEventListener('click', function (e) {
    const thumb = e.target.closest('.js-oc-grid-image');
    if (!thumb) return;
    e.preventDefault();
    e.stopPropagation();
    const modalEl = document.getElementById('ocImageModal');
    const modalImg = document.getElementById('oc-image-modal-img');
    if (!modalEl || !modalImg || !window.bootstrap) return;
    modalImg.src = thumb.currentSrc || thumb.src;
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
});
(function () {
    const sheetView = document.getElementById('oc-sheet-view');
    if (!sheetView) return;
    sheetView.addEventListener('change', function () {
        const value = sheetView.value || '';
        if (value === '') return;
        const base = sheetView.getAttribute('data-base-url') || window.location.pathname;
        const url = new URL(base, window.location.origin);
        url.searchParams.set('prikaz', '1');
        url.searchParams.append('sheets[]', value);
        window.location.assign(url.toString());
    });
})();
(function () {
    const grid = document.getElementById('oc-cmp-scroll');
    if (!grid) return;
    const cellNoteUrl = grid.getAttribute('data-cell-note-url') || '';

    function fmtPrice(n) {
        const x = Number(n);
        if (!Number.isFinite(x)) return '—';
        return x.toLocaleString('sr-RS', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function applySavedCellNote(host, data) {
        const note = host.querySelector('.js-oc-cell-note');
        const editor = host.querySelector('.js-oc-cell-editor');
        const eyeBtn = host.querySelector('.js-oc-cell-eye');
        if (!note) return;
        const saved = String((data && data.text) || '').trim();
        note.textContent = saved;
        const who = [data && data.name, data && data.at].filter(Boolean).join(' · ');
        if (who) note.setAttribute('title', who);
        else note.removeAttribute('title');
        if (editor) editor.classList.add('d-none');
        const tools = host.querySelector('.js-oc-cell-tools');
        const cellKey = tools ? (tools.getAttribute('data-cell-key') || '') : '';
        const jcBid = cellKey.match(/^b:(\d+):jc$/);
        const priceLike = (data && data.rucna)
            ? (data.rucna_cena !== null && data.rucna_cena !== undefined && data.rucna_cena !== '')
            : !!(jcBid && saved !== '' && /[0-9]/.test(saved));
        note.classList.toggle('js-oc-izmena-pick', priceLike);
        if (priceLike) {
            note.setAttribute('data-bid-id', jcBid[1]);
            note.setAttribute('title', 'Dupli klik: izaberi ovu izmenu kao jediničnu cenu i ponudu');
            note.classList.remove('d-none');
            host.classList.add('js-oc-pick');
            if (!host.getAttribute('data-bid-id')) host.setAttribute('data-bid-id', jcBid[1]);
        } else {
            note.removeAttribute('data-bid-id');
            note.classList.remove('oc-izmena-picked');
        }
        if (eyeBtn) {
            const hasHistory = saved !== '' || !!(data && data.has_history);
            eyeBtn.classList.toggle('d-none', !hasHistory);
            if (!priceLike) note.classList.toggle('d-none', saved === '');
            const icon = eyeBtn.querySelector('i');
            if (icon) icon.className = 'bi bi-stopwatch';
            eyeBtn.title = 'Istorija izmena';
        }
        if (data && data.recalculated) {
            const tr = host.closest('tr');
            const composed = data.composed || {};
            if (tr) {
                if (typeof window.ocPaintIzmena === 'function') {
                    window.ocPaintIzmena(tr, {
                        puna: data.izmena_puna,
                        rad: data.izmena_rad,
                        materijal: data.izmena_materijal
                    });
                }
                if (!predmerPricesHidden()) {
                if (typeof window.ocSyncPredmer === 'function') {
                    window.ocSyncPredmer(tr, composed);
                } else {
                    tr.querySelectorAll('.js-oc-pick-value[data-oc-predmer-kind]').forEach(function (el) {
                        const kind = el.getAttribute('data-oc-predmer-kind');
                        if (kind === 'cena' && composed.cena !== null && composed.cena !== undefined && composed.cena !== '') {
                            el.textContent = fmtPrice(composed.cena);
                        } else if (kind === 'ukupno' && composed.ukupno !== null && composed.ukupno !== undefined && composed.ukupno !== '') {
                            el.textContent = fmtPrice(composed.ukupno);
                        }
                    });
                }
                const ukupno = composed.ukupno;
                tr.setAttribute('data-ukupno-marza', (ukupno !== null && ukupno !== undefined && ukupno !== '') ? String(ukupno) : '');
                }
                if (typeof window.ocRecountFileFill === 'function') window.ocRecountFileFill();
            }
        }
        if (data && data.rucna) {
            const tr = host.closest('tr');
            const bidId = String(data.rucna_bid_id || '');
            if (tr && bidId !== '') {
                const jcEl = tr.querySelector('td[data-bid-kind="cena"][data-bid-col="' + bidId + '"] .js-oc-pick-value');
                const ukEl = tr.querySelector('td[data-bid-kind="ukupno"][data-bid-col="' + bidId + '"] .js-oc-bid-ukupno');
                const jcText = (data.rucna_cena === null || data.rucna_cena === undefined || data.rucna_cena === '') ? '—' : fmtPrice(data.rucna_cena);
                const ukText = (data.rucna_ukupno === null || data.rucna_ukupno === undefined || data.rucna_ukupno === '') ? '—' : fmtPrice(data.rucna_ukupno);
                if (jcEl) jcEl.textContent = jcText;
                if (ukEl) ukEl.textContent = ukText;
            }
        }
        if (data && data.predmer && !predmerPricesHidden()) {
            const tr = host.closest('tr');
            if (tr) {
                let uk = data.predmer_ukupno;
                const jc = data.predmer_cena;
                const qtyEl = tr.querySelector('[data-oc-predmer-kind="kolicina"]');
                let qtyText = String((qtyEl ? qtyEl.textContent : '') || tr.getAttribute('data-oc-kolicina') || '').replace(/\u00a0/g, '').replace(/\s/g, '');
                if (qtyText.indexOf(',') >= 0) qtyText = qtyText.replace(/\./g, '').replace(',', '.');
                else if ((qtyText.match(/\./g) || []).length > 1) qtyText = qtyText.replace(/\./g, '');
                const qty = Number(qtyText);
                if (jc !== null && jc !== undefined && jc !== '' && Number.isFinite(qty)) {
                    uk = Math.round(Number(jc) * qty * 10000) / 10000;
                }
                const jcText = (jc === null || jc === undefined || jc === '') ? '—' : fmtPrice(jc);
                const ownCena = host.querySelector('[data-oc-predmer-kind="cena"]');
                if (ownCena) {
                    ownCena.textContent = jcText;
                    ownCena.setAttribute('data-oc-original', jcText);
                }
                tr.setAttribute('data-ukupno-marza', (uk === null || uk === undefined || uk === '') ? '' : String(uk));
                if (typeof window.ocRecountFileFill === 'function') window.ocRecountFileFill();
            }
        }
        if (data && Array.isArray(data.formula_cells) && data.formula_cells.length
            && typeof window.ocPaintFormulaCells === 'function') {
            window.ocPaintFormulaCells(data.formula_cells);
        }
        if (data && data.formula_pending && typeof window.ocScheduleFormulaRefresh === 'function') {
            window.ocScheduleFormulaRefresh();
        }
    }

    function saveCellNote(host, opts) {
        const options = opts || {};
        const tools = host.querySelector('.js-oc-cell-tools');
        const note = host.querySelector('.js-oc-cell-note');
        const editor = host.querySelector('.js-oc-cell-editor');
        if (!tools || !note || !editor || cellNoteUrl === '') {
            return Promise.resolve(false);
        }
        if (host.getAttribute('data-oc-note-cancel') === '1') {
            host.removeAttribute('data-oc-note-cancel');
            return Promise.resolve(false);
        }
        const input = editor.querySelector('.js-oc-cell-input');
        const text = input ? input.value.trim() : '';
        const previous = (note.textContent || '').trim();
        if (!options.force && text === previous) {
            if (options.close) editor.classList.add('d-none');
            return Promise.resolve(true);
        }
        if (host.getAttribute('data-oc-note-saving') === '1') {
            return Promise.resolve(false);
        }
        host.setAttribute('data-oc-note-saving', '1');
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        return fetch(cellNoteUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                match_key: tools.getAttribute('data-match-key') || '',
                cell_key: tools.getAttribute('data-cell-key') || '',
                text: text
            })
        }).then(function (res) {
            return res.json().then(function (data) { return { ok: res.ok, data: data }; }).catch(function () { return { ok: false, data: {} }; });
        }).then(function (result) {
            if (!result.ok) {
                alert((result.data && result.data.message) || 'Izmena nije sačuvana.');
                return false;
            }
            applySavedCellNote(host, result.data);
            const hint = document.getElementById('oc-autosave-hint');
            if (hint) {
                const prev = hint.textContent;
                hint.textContent = 'Izmena sačuvana';
                hint.classList.add('text-success');
                hint.classList.remove('text-muted');
                setTimeout(function () {
                    hint.textContent = prev || 'Čuva se odmah';
                    hint.classList.add('text-muted');
                    hint.classList.remove('text-success');
                }, 1600);
            }
            return true;
        }).catch(function () {
            alert('Izmena nije sačuvana.');
            return false;
        }).finally(function () {
            host.removeAttribute('data-oc-note-saving');
        });
    }

    window.ocSaveCellNote = saveCellNote;

    let digitronHost = null;
    let digitronFresh = false;
    const digitronModalEl = document.getElementById('ocDigitronModal');
    const digitronInput = document.getElementById('oc-digitron-input');
    const digitronSave = document.getElementById('oc-digitron-save');
    const digitronKeys = document.getElementById('oc-digitron-keys');
    const digitronError = document.getElementById('oc-digitron-error');

    function digitronShowError(message) {
        if (!digitronError) return;
        digitronError.textContent = message || '';
        digitronError.classList.toggle('d-none', !message);
    }

    function evaluateArithmetic(raw) {
        let src = String(raw || '').replace(/×/g, '*').replace(/÷/g, '/').replace(/−/g, '-').replace(/\s/g, '');
        src = src.replace(/(\d),(\d)/g, '$1.$2');
        if (src === '' || !/^[\d.+\-*/()]+$/.test(src)) return null;
        let i = 0;
        function peek() { return src[i]; }
        function readNumber() {
            let s = '';
            let dot = false;
            while (i < src.length && /[\d.]/.test(src[i])) {
                if (src[i] === '.') {
                    if (dot) return null;
                    dot = true;
                }
                s += src[i++];
            }
            if (s === '' || s === '.') return null;
            const n = Number(s);
            return Number.isFinite(n) ? n : null;
        }
        function factor() {
            if (peek() === '+') { i++; return factor(); }
            if (peek() === '-') { i++; const v = factor(); return v === null ? null : -v; }
            if (peek() === '(') {
                i++;
                const v = expr();
                if (v === null || peek() !== ')') return null;
                i++;
                return v;
            }
            return readNumber();
        }
        function term() {
            let v = factor();
            if (v === null) return null;
            while (peek() === '*' || peek() === '/') {
                const op = src[i++];
                const r = factor();
                if (r === null || (op === '/' && r === 0)) return null;
                v = op === '*' ? v * r : v / r;
            }
            return v;
        }
        function expr() {
            let v = term();
            if (v === null) return null;
            while (peek() === '+' || peek() === '-') {
                const op = src[i++];
                const r = term();
                if (r === null) return null;
                v = op === '+' ? v + r : v - r;
            }
            return v;
        }
        const result = expr();
        if (result === null || i !== src.length || !Number.isFinite(result)) return null;
        return result;
    }

    function formatCalcResult(n) {
        const rounded = Math.round((n + Number.EPSILON) * 10000) / 10000;
        if (!Number.isFinite(rounded)) return null;
        let s = rounded.toFixed(4).replace(/0+$/, '').replace(/\.$/, '');
        return s.replace('.', ',');
    }

    function digitronScreen() {
        return digitronInput ? String(digitronInput.value || '') : '';
    }

    function digitronSet(value, fresh) {
        if (digitronInput) digitronInput.value = value;
        digitronFresh = !!fresh;
        digitronShowError('');
    }

    function digitronLeft(text) {
        const eq = text.lastIndexOf('=');
        return eq >= 0 ? text.slice(0, eq) : text;
    }

    function digitronEndsWithOp(text) {
        return /[+\-×÷*/−]$/.test(text);
    }

    function digitronOpenParens(text) {
        let n = 0;
        for (let k = 0; k < text.length; k++) {
            if (text[k] === '(') n++;
            else if (text[k] === ')') n--;
        }
        return n;
    }

    function pressDigitron(key) {
        const current = digitronScreen();
        if (key === 'c') {
            digitronSet('', false);
            return;
        }
        if (key === 'bs') {
            const base = digitronFresh ? digitronLeft(current) : current;
            digitronSet(base.slice(0, -1), false);
            return;
        }
        if (key === '=') {
            const left = digitronLeft(current).replace(/[+\-×÷*/−]+$/, '');
            const n = evaluateArithmetic(left);
            const shown = n === null ? null : formatCalcResult(n);
            if (shown === null) {
                digitronShowError('Izraz se ne može izračunati.');
                return;
            }
            digitronSet(left + '=' + shown, true);
            return;
        }
        if (key === '(') {
            let base = digitronFresh ? '' : current;
            if (digitronFresh) digitronFresh = false;
            if (base !== '' && !digitronEndsWithOp(base) && !/\($/.test(base)) {
                base += '×';
            }
            digitronSet(base + '(', false);
            return;
        }
        if (key === ')') {
            let base = digitronFresh ? digitronLeft(current) : current;
            if (digitronFresh) digitronFresh = false;
            if (digitronOpenParens(base) <= 0 || digitronEndsWithOp(base) || /\($/.test(base)) return;
            digitronSet(base + ')', false);
            return;
        }
        if (key === '+' || key === '-' || key === '*' || key === '/') {
            const symbol = key === '*' ? '×' : (key === '/' ? '÷' : (key === '-' ? '−' : '+'));
            let base = current;
            if (digitronFresh) {
                const eq = current.lastIndexOf('=');
                base = eq >= 0 ? current.slice(eq + 1) : current;
            }
            if (base === '' || /\($/.test(base)) {
                if (key === '-') digitronSet(base + '−', false);
                return;
            }
            if (digitronEndsWithOp(base)) base = base.slice(0, -1);
            digitronSet(base + symbol, false);
            return;
        }
        if (key === ',') {
            let base = digitronFresh ? '' : current;
            if (digitronFresh) digitronFresh = false;
            if (digitronEndsWithOp(base) || base === '' || /\($/.test(base)) base += '0';
            const token = (base.match(/[\d,]+$/) || [''])[0];
            if (token.indexOf(',') !== -1) return;
            digitronSet(base + ',', false);
            return;
        }
        if (/^\d$/.test(key)) {
            let base = digitronFresh ? '' : current;
            if (/\)$/.test(base)) base += '×';
            digitronSet(base + key, false);
        }
    }

    function expressionToSave() {
        const raw = digitronScreen().trim();
        if (raw === '') return '';
        const left = digitronLeft(raw).replace(/[+\-×÷*/−]+$/, '').trim();
        if (left === '') return null;
        const n = evaluateArithmetic(left);
        const shown = n === null ? null : formatCalcResult(n);
        if (shown === null) return null;
        return left + '=' + shown;
    }

    function openDigitron(host) {
        if (!host || !digitronModalEl || !digitronInput || !window.bootstrap) return;
        digitronHost = host;
        const note = host.querySelector('.js-oc-cell-note');
        const text = note ? String(note.textContent || '').trim() : '';
        digitronSet(text, text.indexOf('=') !== -1);
        window.bootstrap.Modal.getOrCreateInstance(digitronModalEl).show();
    }

    if (digitronKeys) {
        digitronKeys.addEventListener('click', function (e) {
            const btn = e.target.closest('[data-oc-key]');
            if (!btn || !digitronKeys.contains(btn)) return;
            pressDigitron(btn.getAttribute('data-oc-key') || '');
        });
    }

    if (digitronModalEl) {
        digitronModalEl.addEventListener('keydown', function (e) {
            if (e.target && e.target.closest && e.target.closest('#oc-digitron-save, [data-bs-dismiss]')) return;
            if (e.key === 'Enter') {
                e.preventDefault();
                pressDigitron('=');
                return;
            }
            if (e.key === 'Backspace') {
                e.preventDefault();
                pressDigitron('bs');
                return;
            }
            if (e.key === 'Escape') return;
            const map = { '/': '/', '*': '*', '+': '+', '-': '-', ',': ',', '.': ',', '−': '-', '(': '(', ')': ')' };
            const key = map[e.key] || e.key;
            if (/^\d$/.test(key) || key === ',' || key === '+' || key === '-' || key === '*' || key === '/' || key === '(' || key === ')') {
                e.preventDefault();
                pressDigitron(key);
            }
        });
    }

    if (digitronSave) {
        digitronSave.addEventListener('click', function () {
            if (!digitronHost) return;
            const saved = expressionToSave();
            if (saved === null) {
                digitronShowError('Izraz se ne može izračunati.');
                return;
            }
            if (digitronInput) digitronInput.value = saved;
            const editor = digitronHost.querySelector('.js-oc-cell-editor');
            const input = editor ? editor.querySelector('.js-oc-cell-input') : null;
            if (input) input.value = saved;
            saveCellNote(digitronHost, { force: true, close: true }).then(function (ok) {
                if (!ok || !digitronModalEl || !window.bootstrap) return;
                const modal = window.bootstrap.Modal.getInstance(digitronModalEl);
                if (modal) modal.hide();
            });
        });
    }

    function renderCellHistory(entries) {
        const body = document.getElementById('oc-cell-history-body');
        if (!body) return;
        body.classList.remove('text-muted');
        body.replaceChildren();
        if (!entries || !entries.length) {
            body.className = 'small text-muted';
            body.textContent = 'Nema zabeleženih izmena.';
            return;
        }
        const list = document.createElement('div');
        list.className = 'list-group';
        entries.forEach(function (row) {
            const item = document.createElement('div');
            item.className = 'list-group-item';
            const head = document.createElement('div');
            head.className = 'fw-semibold';
            head.textContent = [row && row.name, row && row.at].filter(Boolean).join(' · ') || 'Izmena';
            const text = document.createElement('div');
            text.className = 'mt-1';
            text.style.whiteSpace = 'pre-wrap';
            text.textContent = (row && row.cleared) ? 'Obrisano' : String((row && row.text) || '');
            item.appendChild(head);
            item.appendChild(text);
            list.appendChild(item);
        });
        body.appendChild(list);
    }

    function openCellHistory(host) {
        const tools = host ? host.querySelector('.js-oc-cell-tools') : null;
        const historyUrl = grid.getAttribute('data-cell-history-url') || '';
        const body = document.getElementById('oc-cell-history-body');
        const modalEl = document.getElementById('ocCellHistoryModal');
        if (!tools || historyUrl === '' || !body || !modalEl || !window.bootstrap) return;
        const matchKey = tools.getAttribute('data-match-key') || '';
        const cellKey = tools.getAttribute('data-cell-key') || '';
        body.className = 'small text-muted';
        body.textContent = 'Učitavanje…';
        window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        const url = new URL(historyUrl, window.location.origin);
        url.searchParams.set('match_key', matchKey);
        url.searchParams.set('cell_key', cellKey);
        fetch(url.toString(), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        }).then(function (res) {
            if (!res.ok) throw new Error('history');
            return res.json();
        }).then(function (data) {
            renderCellHistory((data && data.entries) || []);
        }).catch(function () {
            body.className = 'small text-danger';
            body.textContent = 'Istorija se nije učitala.';
        });
    }

    grid.addEventListener('mousedown', function (e) {
        const cancelBtn = e.target.closest('.js-oc-cell-cancel');
        if (!cancelBtn || !grid.contains(cancelBtn)) return;
        const host = cancelBtn.closest('td');
        if (host) host.setAttribute('data-oc-note-cancel', '1');
    }, true);

    grid.addEventListener('click', function (e) {
        const digitronBtn = e.target.closest('.js-oc-digitron');
        if (digitronBtn && grid.contains(digitronBtn)) {
            e.preventDefault();
            e.stopPropagation();
            openDigitron(digitronBtn.closest('td'));
            return;
        }
        const pencil = e.target.closest('.js-oc-cell-pencil');
        const eye = e.target.closest('.js-oc-cell-eye');
        const cancelBtn = e.target.closest('.js-oc-cell-cancel');
        if (!pencil && !eye && !cancelBtn) return;
        if (!grid.contains(pencil || eye || cancelBtn)) return;
        e.preventDefault();
        e.stopPropagation();
        const host = (pencil || eye || cancelBtn).closest('td');
        if (!host) return;
        const note = host.querySelector('.js-oc-cell-note');
        const editor = host.querySelector('.js-oc-cell-editor');
        if (pencil && editor) {
            host.removeAttribute('data-oc-note-cancel');
            editor.classList.remove('d-none');
            const input = editor.querySelector('.js-oc-cell-input');
            if (input) {
                input.value = note ? note.textContent : '';
                input.setAttribute('data-oc-original', input.value);
                input.focus();
            }
            return;
        }
        if (eye) {
            openCellHistory(host);
            return;
        }
        if (cancelBtn && editor) {
            const input = editor.querySelector('.js-oc-cell-input');
            if (input) {
                input.value = input.getAttribute('data-oc-original') || (note ? note.textContent : '');
            }
            editor.classList.add('d-none');
            host.removeAttribute('data-oc-note-cancel');
        }
    }, true);

    grid.addEventListener('focusout', function (e) {
        const input = e.target.closest && e.target.closest('.js-oc-cell-input');
        if (!input || !grid.contains(input)) return;
        const editor = input.closest('.js-oc-cell-editor');
        const host = input.closest('td');
        if (!editor || !host || editor.classList.contains('d-none')) return;
        const next = e.relatedTarget;
        if (next && editor.contains(next)) return;
        if (next && next.closest && next.closest('.js-oc-cell-cancel')) return;
        setTimeout(function () {
            if (host.getAttribute('data-oc-note-cancel') === '1') {
                host.removeAttribute('data-oc-note-cancel');
                return;
            }
            if (editor.classList.contains('d-none')) return;
            saveCellNote(host, { close: true });
        }, 0);
    }, true);

    grid.addEventListener('keydown', function (e) {
        const input = e.target.closest && e.target.closest('.js-oc-cell-input');
        if (!input || !grid.contains(input)) return;
        if (e.key === 'Escape') {
            e.preventDefault();
            const host = input.closest('td');
            const editor = input.closest('.js-oc-cell-editor');
            const note = host ? host.querySelector('.js-oc-cell-note') : null;
            input.value = input.getAttribute('data-oc-original') || (note ? note.textContent : '');
            if (editor) editor.classList.add('d-none');
            return;
        }
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            input.blur();
        }
    }, true);
})();
</script>
<script>
(function () {
    const table = document.getElementById('cmp-table');
    const filters = document.getElementById('cmp-filters');
    const gridRootBoot = document.getElementById('oc-cmp-scroll') || table;
    const bidTipMap = @json($bidTipMap);
    const viewPrefs = @json($viewPrefs ?? []);
    const viewPrefsUrl = @json(route('offer-comparison.view-prefs', $comparison));
    const openManualBidId = @json(session('open_manual_bid_id'));
    const manualLinesUrlTpl = @json(url('/poredjenje-ponuda/'.$comparison->id.'/bids/__BID__/manual-lines'));

    if (gridRootBoot && filters) {
        let activeKindFilter = 'all';
        let restoringView = false;
        let viewPrefTimer = null;

        function allowedFiles() {
            const boxes = document.querySelectorAll('.js-oc-file-filter');
            if (!boxes.length) return null;
            const set = new Set();
            boxes.forEach((box) => {
                if (box.checked) set.add(box.value);
            });
            return set;
        }

        function sheetStatKey(file, sheet) {
            return (file || '__other__') + '|' + (sheet || '');
        }

        function recountFileFill() {
            const stats = {};
            const sheetStats = {};
            let valueWithMargin = 0;
            document.querySelectorAll('#oc-cmp-scroll .js-cmp-row').forEach((tr) => {
                if (tr.getAttribute('data-van-obrade') === '1' || tr.getAttribute('data-nije-pozicija') === '1') return;
                const key = tr.getAttribute('data-predmer-file') || '__other__';
                const sheet = tr.getAttribute('data-source-sheet') || '';
                const skey = sheetStatKey(key, sheet);
                if (!stats[key]) stats[key] = { total: 0, filled: 0 };
                if (!sheetStats[skey]) sheetStats[skey] = { total: 0, filled: 0, value: 0, file: key, sheet: sheet };
                stats[key].total++;
                sheetStats[skey].total++;
                const chosen = (tr.getAttribute('data-selected-bid') || '') !== ''
                    || (tr.getAttribute('data-selected-rad') || '') !== ''
                    || (tr.getAttribute('data-selected-mat') || '') !== '';
                if (chosen) {
                    stats[key].filled++;
                    sheetStats[skey].filled++;
                }
                const uk = parseFloat(tr.getAttribute('data-ukupno-marza') || '');
                if (!Number.isNaN(uk)) {
                    valueWithMargin += uk;
                    sheetStats[skey].value += uk;
                }
            });
            document.querySelectorAll('.js-oc-file-fill').forEach((el) => {
                const key = el.getAttribute('data-file-key') || '';
                const s = stats[key] || { total: 0, filled: 0 };
                const pct = s.total ? Math.round(100 * s.filled / s.total) : 0;
                el.textContent = 'Popunjeno ' + s.filled + '/' + s.total + ' · ' + pct + '%';
                el.classList.remove('text-bg-success', 'text-bg-primary', 'text-bg-secondary');
                el.classList.add(s.total > 0 && s.filled === s.total ? 'text-bg-success' : (s.filled > 0 ? 'text-bg-primary' : 'text-bg-secondary'));
                const badge = el.parentElement?.querySelector('.js-oc-file-popunjeno[data-file-key="' + CSS.escape(key) + '"]');
                if (badge) badge.hidden = !(s.total > 0 && s.filled === s.total);
            });
            let total = 0;
            let filled = 0;
            Object.keys(stats).forEach((key) => {
                total += stats[key].total;
                filled += stats[key].filled;
            });
            const pct = total ? Math.round(100 * filled / total) : 0;
            const summary = document.getElementById('oc-tender-docs-fill');
            if (summary) {
                summary.textContent = 'Popunjeno ' + filled + '/' + total + ' · ' + pct + '%';
                summary.classList.remove('text-bg-success', 'text-bg-primary', 'text-bg-secondary');
                summary.classList.add(total > 0 && filled === total ? 'text-bg-success' : (filled > 0 ? 'text-bg-primary' : 'text-bg-secondary'));
            }
            const selectedCountEl = document.getElementById('oc-selected-count');
            const lineCountEl = document.getElementById('oc-line-count');
            const fillPercentEl = document.getElementById('oc-fill-percent');
            if (selectedCountEl) selectedCountEl.textContent = String(filled);
            if (lineCountEl) lineCountEl.textContent = String(total);
            if (fillPercentEl) fillPercentEl.textContent = String(pct);
            const sumEl = document.getElementById('oc-tender-docs-sum');
            const hidePrices = gridRootBoot && gridRootBoot.getAttribute('data-hide-predmer-prices') === '1';
            if (sumEl && !hidePrices) sumEl.textContent = fmt(valueWithMargin);
            document.querySelectorAll('.js-oc-sheet-fill').forEach((el) => {
                const file = el.getAttribute('data-file-key') || '';
                const raw = el.getAttribute('data-sheet-key') || '';
                const shortName = el.getAttribute('data-sheet-short') || '';
                const s = sheetStats[sheetStatKey(file, raw)] || sheetStats[sheetStatKey(file, shortName)] || { total: 0, filled: 0 };
                const pct = s.total ? Math.round(100 * s.filled / s.total) : 0;
                el.textContent = s.filled + '/' + s.total + ' · ' + pct + '%';
                el.classList.remove('text-bg-success', 'text-bg-primary', 'text-bg-secondary');
                el.classList.add(s.total > 0 && s.filled === s.total ? 'text-bg-success' : (s.filled > 0 ? 'text-bg-primary' : 'text-bg-secondary'));
            });
            let recapSum = 0;
            document.querySelectorAll('.js-oc-sheet-recap').forEach((row) => {
                const file = row.getAttribute('data-file-key') || '';
                const raw = row.getAttribute('data-sheet-key') || '';
                const shortName = row.getAttribute('data-sheet-short') || '';
                const s = sheetStats[sheetStatKey(file, raw)] || sheetStats[sheetStatKey(file, shortName)];
                const fillCell = row.querySelector('.js-oc-recap-fill');
                const valueCell = row.querySelector('.js-oc-recap-value');
                let value = parseFloat(row.getAttribute('data-recap-value') || '');
                if (Number.isNaN(value)) value = 0;
                if (s) {
                    if (fillCell) fillCell.textContent = s.filled + '/' + s.total;
                    if (!hidePrices) {
                        value = s.value || 0;
                        row.setAttribute('data-recap-value', String(value));
                        if (valueCell) valueCell.textContent = fmt(value);
                    }
                }
                if (!hidePrices) recapSum += value;
            });
            const recapTotal = document.getElementById('oc-sheet-recap-sum');
            if (recapTotal && !hidePrices) recapTotal.textContent = fmt(recapSum);
        }

        function recountIncludedFiles() {
            const boxes = document.querySelectorAll('.js-oc-file-filter');
            const el = document.getElementById('oc-tender-docs-included');
            if (!el || !boxes.length) return;
            let on = 0;
            boxes.forEach((box) => {
                if (box.checked) on++;
            });
            el.textContent = 'U predmeru: ' + on + '/' + boxes.length;
        }

        function hiddenBidIds() {
            const hidden = new Set();
            document.querySelectorAll('.js-oc-bid-eye[data-hidden="1"]').forEach((btn) => {
                hidden.add(String(btn.getAttribute('data-bid-id')));
            });
            return hidden;
        }

        function bidColumnVisible(id) {
            return !hiddenBidIds().has(String(id));
        }

        function applyBidColumns() {
            let visible = 0;
            document.querySelectorAll('#oc-cmp-scroll [data-bid-col]').forEach((el) => {
                const show = bidColumnVisible(el.getAttribute('data-bid-col'));
                el.style.display = show ? '' : 'none';
            });
            document.querySelectorAll('#oc-cmp-scroll thead tr:first-child th[data-bid-col]').forEach((el) => {
                if (bidColumnVisible(el.getAttribute('data-bid-col'))) visible++;
            });
            const visEl = document.getElementById('oc-bid-docs-visible');
            if (visEl) {
                const total = document.querySelectorAll('.js-oc-bid-eye').length;
                visEl.textContent = 'U predmeru: ' + Math.max(0, total - hiddenBidIds().size) + '/' + total;
            }
        }

        function setBidEye(btn, hidden) {
            const icon = btn.querySelector('i');
            btn.setAttribute('data-hidden', hidden ? '1' : '0');
            btn.title = hidden ? 'Prikaži u predmeru' : 'Sakrij u predmeru';
            btn.setAttribute('aria-label', btn.title);
            if (icon) {
                icon.classList.toggle('bi-eye', !hidden);
                icon.classList.toggle('bi-eye-slash', hidden);
            }
        }

        function collectViewPrefs() {
            const hiddenBids = [];
            document.querySelectorAll('.js-oc-bid-eye[data-hidden="1"]').forEach((btn) => {
                hiddenBids.push(parseInt(btn.getAttribute('data-bid-id'), 10));
            });
            const hiddenFiles = [];
            document.querySelectorAll('.js-oc-file-filter').forEach((box) => {
                if (!box.checked) hiddenFiles.push(box.value);
            });
            return {
                hidden_bid_ids: hiddenBids,
                hidden_files: hiddenFiles,
                kind: activeKindFilter || 'all',
            };
        }

        function scheduleSaveViewPrefs() {
            if (restoringView || !viewPrefsUrl) return;
            clearTimeout(viewPrefTimer);
            viewPrefTimer = setTimeout(() => {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                fetch(viewPrefsUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify(collectViewPrefs())
                }).catch(() => {});
            }, 400);
        }

        function applySavedViewPrefs() {
            restoringView = true;
            const hidden = new Set((viewPrefs.hidden_bid_ids || []).map((id) => String(id)));
            if (hidden.size === 0 && viewPrefs.bid) {
                document.querySelectorAll('.js-oc-bid-eye').forEach((btn) => {
                    if (String(btn.getAttribute('data-bid-id')) !== String(viewPrefs.bid)) {
                        hidden.add(String(btn.getAttribute('data-bid-id')));
                    }
                });
            }
            document.querySelectorAll('.js-oc-bid-eye').forEach((btn) => {
                setBidEye(btn, hidden.has(String(btn.getAttribute('data-bid-id'))));
            });
            const hiddenFiles = new Set(viewPrefs.hidden_files || []);
            document.querySelectorAll('.js-oc-file-filter').forEach((box) => {
                if (hiddenFiles.has(box.value)) box.checked = false;
            });
            const kind = viewPrefs.kind && viewPrefs.kind !== 'all' ? viewPrefs.kind : '';
            if (kind) {
                const kindBtn = filters.querySelector('[data-cmp-filter="' + kind + '"]');
                if (kindBtn) kindBtn.click();
            }
            applyBidColumns();
            applyRowVisibility();
            recountIncludedFiles();
            restoringView = false;
        }

        document.querySelectorAll('.js-oc-bid-eye').forEach((btn) => {
            btn.addEventListener('click', () => {
                setBidEye(btn, btn.getAttribute('data-hidden') !== '1');
                applyBidColumns();
                scheduleSaveViewPrefs();
            });
        });

        function activeSheetTab() {
            const tabs = document.getElementById('oc-sheet-tabs');
            return tabs ? (tabs.getAttribute('data-active') || '__all__') : '__all__';
        }
        function applySheetTabVisibility(block, fileOk) {
            const active = activeSheetTab();
            if (active === '__all__') {
                block.classList.remove('oc-sheet-hidden');
                return fileOk;
            }
            const key = block.getAttribute('data-oc-sheet-key') || '';
            const isRecap = block.getAttribute('data-oc-keep-sheet') === '1'
                || !!block.querySelector('.oc-recap-sheet');
            const activeBtn = document.querySelector('#oc-sheet-tabs [data-oc-sheet-tab="' + active.replace(/"/g, '\\"') + '"]');
            const activeIsRecap = activeBtn && activeBtn.getAttribute('data-oc-sheet-recap') === '1';
            let show;
            if (activeIsRecap) {
                show = key === active;
            } else {
                show = key === active || isRecap;
            }
            block.classList.toggle('oc-sheet-hidden', !show);
            return fileOk && show;
        }
        function applyRowVisibility() {
            const files = allowedFiles();
            document.querySelectorAll('#oc-cmp-scroll .js-cmp-row').forEach((tr) => {
                if (tr.closest('.oc-recap-sheet')) {
                    tr.style.display = '';
                    return;
                }
                const kinds = (tr.getAttribute('data-cmp-kinds') || '').split(/\s+/);
                const kindOk = activeKindFilter === 'all' || kinds.includes(activeKindFilter);
                const fileKey = tr.getAttribute('data-predmer-file') || '__other__';
                const fileOk = !files || files.has(fileKey);
                tr.style.display = (kindOk && fileOk) ? '' : 'none';
            });
            document.querySelectorAll('.js-oc-sheet-block').forEach((block) => {
                if (block.querySelector('.oc-recap-sheet') || block.getAttribute('data-oc-keep-sheet') === '1') {
                    const fileKey = block.getAttribute('data-file') || '__other__';
                    const knownFile = Array.from(document.querySelectorAll('.js-oc-file-filter')).some((box) => box.value === fileKey);
                    const fileOk = !files || files.has(fileKey) || !knownFile;
                    const visible = applySheetTabVisibility(block, fileOk);
                    block.style.display = visible ? '' : 'none';
                    return;
                }
                const hasRow = Array.from(block.querySelectorAll('.js-cmp-row')).some((tr) => tr.style.display !== 'none');
                const visible = applySheetTabVisibility(block, hasRow);
                block.style.display = visible ? '' : 'none';
            });
            if (window.ocPinIdentityColumns) {
                requestAnimationFrame(window.ocPinIdentityColumns);
            }
            if (window.ocUpdateScrollBtns) {
                requestAnimationFrame(window.ocUpdateScrollBtns);
            }
        }

        (function bindSheetTabs() {
            const tabs = document.getElementById('oc-sheet-tabs');
            if (!tabs) return;
            tabs.addEventListener('click', function (e) {
                const btn = e.target.closest('[data-oc-sheet-tab]');
                if (!btn || !tabs.contains(btn)) return;
                const key = btn.getAttribute('data-oc-sheet-tab') || '__all__';
                tabs.setAttribute('data-active', key);
                tabs.querySelectorAll('[data-oc-sheet-tab]').forEach(function (el) {
                    const on = el.getAttribute('data-oc-sheet-tab') === key;
                    el.classList.toggle('btn-dark', on);
                    el.classList.toggle('btn-outline-dark', !on);
                });
                applyRowVisibility();
            });
        })();

        filters.querySelectorAll('[data-cmp-filter]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const f = btn.getAttribute('data-cmp-filter');
                activeKindFilter = f || 'all';
                filters.querySelectorAll('button').forEach((b) => {
                    b.classList.remove('btn-dark');
                    if (!b.classList.contains('btn-outline-success')
                        && !b.classList.contains('btn-outline-secondary')
                        && !b.classList.contains('btn-outline-danger')
                        && !b.classList.contains('btn-outline-warning')
                        && !b.classList.contains('btn-outline-info')
                        && !b.classList.contains('btn-outline-primary')) {
                        b.classList.add('btn-outline-dark');
                    }
                });
                btn.classList.remove('btn-outline-dark', 'btn-outline-success', 'btn-outline-secondary', 'btn-outline-danger', 'btn-outline-warning', 'btn-outline-info', 'btn-outline-primary');
                btn.classList.add('btn-dark');
                applyRowVisibility();
                scheduleSaveViewPrefs();
            });
        });

        document.querySelectorAll('.js-oc-file-filter').forEach((box) => {
            box.addEventListener('change', () => {
                applyRowVisibility();
                recountIncludedFiles();
                scheduleSaveViewPrefs();
            });
        });
        applySavedViewPrefs();

        const autosaveHint = document.getElementById('oc-autosave-hint');
        function flashAutosave(text) {
            if (!autosaveHint) return;
            const prev = autosaveHint.textContent;
            autosaveHint.textContent = text;
            autosaveHint.classList.add('text-success');
            autosaveHint.classList.remove('text-muted');
            setTimeout(() => {
                autosaveHint.textContent = prev || 'Čuva se odmah';
                autosaveHint.classList.add('text-muted');
                autosaveHint.classList.remove('text-success');
            }, 1600);
        }

        // Kolone predmera (checkbox) — čuva se odmah, bez dugmeta Sačuvaj.
        const valueColumnsForm = document.querySelector('form.js-oc-value-columns');
        if (valueColumnsForm && !valueColumnsForm.querySelector('input[type="checkbox"][disabled]')) {
            let valueColTimer = null;
            let valueColSaving = false;
            const valueColHint = valueColumnsForm.querySelector('.js-oc-value-columns-hint');
            function flashValueColHint(text, ok) {
                if (!valueColHint) return;
                valueColHint.textContent = text;
                valueColHint.classList.toggle('text-success', !!ok);
                valueColHint.classList.toggle('text-danger', ok === false);
                valueColHint.classList.toggle('text-muted', ok !== true && ok !== false);
            }
            function saveValueColumnsNow() {
                if (valueColSaving) return;
                valueColSaving = true;
                flashValueColHint('Čuvam…', null);
                const fd = new FormData(valueColumnsForm);
                fetch(valueColumnsForm.getAttribute('action'), {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: fd
                }).then((res) => res.json().then((data) => ({ ok: res.ok, data })).catch(() => ({ ok: false, data: {} })))
                    .then(({ ok, data }) => {
                        if (!ok) {
                            flashValueColHint(data.message || 'Nije sačuvano', false);
                            return;
                        }
                        flashValueColHint(data.message || 'Sačuvano', true);
                        flashAutosave(data.opis_rematched ? 'Uparivanje osveženo' : 'Kolone sačuvane');
                        // Osveži tabelu (cene / novo uparivanje po opisu).
                        setTimeout(function () { window.location.reload(); }, data.opis_rematched ? 600 : 350);
                    })
                    .catch(() => flashValueColHint('Nije sačuvano', false))
                    .finally(() => { valueColSaving = false; });
            }
            function paintPriceFormula() {
                const opis = valueColumnsForm.querySelector('[name="formula_opis"]');
                const jc = valueColumnsForm.querySelector('[name="formula_jedinicna"]');
                const kol = valueColumnsForm.querySelector('[name="formula_kolicina"]');
                const uk = valueColumnsForm.querySelector('[name="formula_ukupno"]');
                const opisLabel = opis && opis.selectedOptions[0] ? opis.selectedOptions[0].text : '—';
                const jcLabel = jc && jc.selectedOptions[0] ? jc.selectedOptions[0].text : '—';
                const kolLabel = kol && kol.selectedOptions[0] ? kol.selectedOptions[0].text : 'količina';
                const ukLabel = uk && uk.selectedOptions[0] ? uk.selectedOptions[0].text : '—';
                valueColumnsForm.querySelectorAll('.js-oc-formula-opis').forEach((el) => {
                    el.textContent = !opis || opis.value === '' ? '—' : opisLabel;
                });
                valueColumnsForm.querySelectorAll('.js-oc-formula-jc').forEach((el) => {
                    el.textContent = !jc || jc.value === '' ? '—' : jcLabel;
                });
                valueColumnsForm.querySelectorAll('.js-oc-formula-kol').forEach((el) => {
                    el.textContent = !kol || kol.value === '' ? 'količina' : kolLabel;
                });
                valueColumnsForm.querySelectorAll('.js-oc-formula-uk').forEach((el) => {
                    el.textContent = !uk || uk.value === '' ? '—' : ukLabel;
                });
            }
            valueColumnsForm.addEventListener('change', function (e) {
                if (!e.target) return;
                if (e.target.name === 'formula_opis' || e.target.name === 'formula_jedinicna' || e.target.name === 'formula_kolicina' || e.target.name === 'formula_ukupno') {
                    paintPriceFormula();
                }
                if (e.target.type !== 'checkbox' && e.target.tagName !== 'SELECT') return;
                clearTimeout(valueColTimer);
                valueColTimer = setTimeout(saveValueColumnsNow, 250);
            });
            valueColumnsForm.addEventListener('submit', function (e) {
                e.preventDefault();
                clearTimeout(valueColTimer);
                saveValueColumnsNow();
            });
        }

        const obradaBtn = document.getElementById('oc-download-obrada');
        const obradaForm = document.getElementById('oc-obrada-download-form');
        if (obradaBtn && obradaForm) {
            obradaBtn.addEventListener('click', () => {
                const idsHost = document.getElementById('oc-obrada-line-ids');
                if (!idsHost) return;
                idsHost.innerHTML = '';
                const ids = [];
                document.querySelectorAll('#oc-cmp-scroll .js-cmp-row').forEach((tr) => {
                    if (tr.style.display === 'none') return;
                    const id = tr.getAttribute('data-line-id');
                    if (id) ids.push(id);
                });
                if (ids.length === 0) {
                    alert('Nema vidljivih pozicija za preuzimanje.');
                    return;
                }
                ids.forEach((id) => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'line_ids[]';
                    input.value = id;
                    idsHost.appendChild(input);
                });
                obradaForm.submit();
            });
        }

        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const urlTpl = gridRootBoot.getAttribute('data-select-url')
            || (table ? table.getAttribute('data-select-url') : '')
            || '';
        const totalEl = document.getElementById('oc-total');
        const selectedEl = document.getElementById('oc-selected-count');
        const faliSummary = document.getElementById('oc-fali-materijal-summary');
        const faliCountEl = document.getElementById('oc-fali-materijal-count');

        const priceFormats = @json(\App\Support\OfferPriceFormat::forJs());
        const priceFormatKey = (gridRootBoot && gridRootBoot.getAttribute('data-price-format')) || 'sr_2';
        function fmt(n) {
            if (n === null || n === undefined || n === '') return '—';
            const opt = priceFormats[priceFormatKey] || priceFormats.sr_2;
            const decimals = opt.decimals;
            const negative = Number(n) < 0;
            const abs = Math.abs(Number(n));
            const fixed = abs.toFixed(decimals);
            const parts = fixed.split('.');
            let whole = parts[0];
            if (opt.thousands) {
                whole = whole.replace(/\B(?=(\d{3})+(?!\d))/g, opt.thousands);
            }
            const text = decimals > 0 ? whole + opt.decimal + parts[1] : whole;
            return negative ? '-' + text : text;
        }

        function setFaliMaterijal(tr, on, reason) {
            const badge = tr.querySelector('.js-oc-fali-badge');
            const text = tr.querySelector('.js-oc-fali-badge-text');
            tr.classList.toggle('oc-fali-materijal', !!on);
            tr.setAttribute('data-fali-materijal', on ? '1' : '0');
            let kinds = (tr.getAttribute('data-cmp-kinds') || '').split(/\s+/).filter(Boolean);
            kinds = kinds.filter((k) => k !== 'fali_materijal');
            if (on) kinds.push('fali_materijal');
            tr.setAttribute('data-cmp-kinds', kinds.join(' '));
            if (badge) badge.classList.toggle('d-none', !on);
            if (text) {
                text.textContent = reason === 'izvodjenje'
                    ? 'Samo materijal — fali izvođenje'
                    : 'Samo rad — fali materijal';
            }
        }

        function renderGapList(gaps) {
            const list = document.getElementById('oc-fali-materijal-files');
            if (!list) return;
            const groups = {};
            (gaps || []).forEach((g) => {
                const file = g.file || 'Bez fajla';
                if (!groups[file]) groups[file] = [];
                groups[file].push(g);
            });
            list.innerHTML = '';
            Object.keys(groups).forEach((file) => {
                const li = document.createElement('li');
                const name = document.createElement('span');
                name.className = 'fw-semibold';
                name.textContent = file;
                li.appendChild(name);
                groups[file].forEach((g) => {
                    const badge = document.createElement('span');
                    badge.className = 'badge text-bg-warning ms-1';
                    const sheet = g.sheet ? ' · ' + g.sheet : '';
                    badge.textContent = (g.label || 'pozicija') + sheet + ' · ' + (g.reason || '');
                    li.appendChild(badge);
                });
                list.appendChild(li);
            });
        }

        function recountFali() {
            let n = 0;
            document.querySelectorAll('#oc-cmp-scroll .js-cmp-row').forEach((tr) => {
                if (tr.getAttribute('data-fali-materijal') === '1') n++;
            });
            if (faliCountEl) faliCountEl.textContent = String(n);
            if (faliSummary) faliSummary.classList.toggle('d-none', n === 0);
            const filterBtn = filters.querySelector('[data-cmp-filter="fali_materijal"]');
            if (filterBtn) {
                filterBtn.textContent = 'Fali rad ili materijal (' + n + ')';
            }
        }

        function fiBadgeText(margin) {
            if (margin === null || margin === undefined || margin === '') return '';
            const n = Number(margin);
            if (!Number.isFinite(n)) return '';
            const label = Math.abs(n - Math.round(n)) < 0.0001
                ? String(Math.round(n))
                : String(n).replace('.', ',');
            return 'FI ' + label + '%';
        }

        function paintFiBadges(tr, margin) {
            const text = fiBadgeText(margin);
            tr.setAttribute('data-applied-fi', text ? String(margin) : '');
            tr.querySelectorAll('.js-oc-fi-badge').forEach(function (el) { el.remove(); });
            if (!text) return;
            const hidePredmer = gridRootBoot && gridRootBoot.getAttribute('data-hide-predmer-prices') === '1';
            const combined = tr.getAttribute('data-selected-bid') || '';
            const rad = tr.getAttribute('data-selected-rad') || '';
            const mat = tr.getAttribute('data-selected-mat') || '';
            tr.querySelectorAll('td[data-bid-kind="cena"]').forEach(function (td) {
                const bid = td.getAttribute('data-bid-id') || '';
                const picked = (combined !== '' && bid === combined)
                    || (rad !== '' && bid === rad)
                    || (mat !== '' && bid === mat);
                if (!picked) return;
                const badge = document.createElement('span');
                badge.className = 'oc-fi-badge js-oc-fi-badge';
                badge.title = 'FI dodat pri izboru cene';
                badge.textContent = text;
                const after = td.querySelector('.js-oc-pick-value, .js-oc-cell-value');
                if (after && after.nextSibling) td.insertBefore(badge, after.nextSibling);
                else td.appendChild(badge);
            });
            if (!hidePredmer && (combined || rad || mat)) {
                const predmerCena = tr.querySelector('[data-oc-predmer-kind="cena"]');
                if (predmerCena && predmerCena.parentElement) {
                    const badge = document.createElement('span');
                    badge.className = 'oc-fi-badge js-oc-fi-badge';
                    badge.title = 'FI dodat pri izboru cene';
                    badge.textContent = text;
                    if (predmerCena.nextSibling) predmerCena.parentElement.insertBefore(badge, predmerCena.nextSibling);
                    else predmerCena.parentElement.appendChild(badge);
                }
            }
        }

        function paintRow(tr, slots) {
            const combined = slots && slots.combined ? String(slots.combined) : '';
            const rad = slots && slots.rad ? String(slots.rad) : '';
            const mat = slots && slots.materijal ? String(slots.materijal) : '';
            tr.setAttribute('data-selected-bid', combined);
            tr.setAttribute('data-selected-rad', rad);
            tr.setAttribute('data-selected-mat', mat);
            // Highlight only jedinična cena (offer) / predmer cena-ukupno — not whole bid block.
            tr.querySelectorAll('.js-oc-pick').forEach((td) => {
                td.classList.remove('oc-picked', 'oc-picked-predmer', 'oc-picked-rad', 'oc-picked-mat');
                const bid = td.getAttribute('data-bid-id') ?? '';
                const kind = td.getAttribute('data-bid-kind') || '';
                const isPredmerPick = td.classList.contains('oc-pick-predmer');
                if (!isPredmerPick && kind !== 'cena') {
                    return;
                }
                if (combined === '' && rad === '' && mat === '' && bid === '') {
                    td.classList.add('oc-picked-predmer');
                } else if (combined !== '' && bid === combined) {
                    td.classList.add('oc-picked');
                } else if (rad !== '' && bid === rad) {
                    td.classList.add('oc-picked-rad');
                } else if (mat !== '' && bid === mat) {
                    td.classList.add('oc-picked-mat');
                }
            });
        }

        function syncPredmerFromComposed(tr, composed) {
            if (gridRootBoot && gridRootBoot.getAttribute('data-hide-predmer-prices') === '1') return;
            const pickedOffer = !!(composed && composed.source_bid_id);
            tr.querySelectorAll('.js-oc-pick-value[data-oc-predmer-kind]').forEach((el) => {
                const kind = el.getAttribute('data-oc-predmer-kind');
                const original = el.getAttribute('data-oc-original');
                let text = original !== null ? original : '—';
                if (pickedOffer && kind === 'cena' && composed.cena !== null && composed.cena !== undefined && composed.cena !== '') {
                    text = fmt(composed.cena);
                } else if (pickedOffer && kind === 'ukupno' && composed.ukupno !== null && composed.ukupno !== undefined && composed.ukupno !== '') {
                    text = fmt(composed.ukupno);
                } else if (pickedOffer && kind === 'ukupno' && (composed.ukupno === null || composed.ukupno === undefined || composed.ukupno === '')) {
                    const cenaEl = tr.querySelector('[data-oc-predmer-kind="cena"]');
                    const kolEl = tr.querySelector('[data-oc-predmer-kind="kolicina"]');
                    const cenaN = cenaEl ? Number(String(composed.cena ?? '').replace(/\s/g, '').replace(',', '.')) : NaN;
                    let kolN = NaN;
                    if (kolEl) {
                        let raw = String(kolEl.textContent || '').replace(/\u00a0/g, '').replace(/\s/g, '');
                        if (raw.indexOf(',') >= 0) raw = raw.replace(/\./g, '').replace(',', '.');
                        kolN = Number(raw);
                    }
                    const unit = Number.isFinite(cenaN) ? cenaN : Number(String(composed.cena ?? '').replace(',', '.'));
                    if (Number.isFinite(unit) && Number.isFinite(kolN)) {
                        text = fmt(unit * kolN);
                    }
                }
                el.textContent = text === '' || text === null ? '—' : String(text);
            });
        }

        let formulaRefreshTimer = null;
        let formulaRefreshSeq = 0;
        function setFormulaStatus(text, busy) {
            const el = document.getElementById('oc-formula-status');
            if (!el) return;
            if (!text) {
                el.hidden = true;
                el.textContent = '';
                el.classList.remove('is-busy');
                return;
            }
            el.hidden = false;
            el.textContent = text;
            el.classList.toggle('is-busy', !!busy);
        }
        function scheduleFormulaRefresh() {
            const url = gridRootBoot ? gridRootBoot.getAttribute('data-formula-url') : '';
            if (!url) return;
            if (formulaRefreshTimer) clearTimeout(formulaRefreshTimer);
            const seq = ++formulaRefreshSeq;
            setFormulaStatus('Preračunavam formule (rekapitulacija)…', true);
            formulaRefreshTimer = setTimeout(function () {
                fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: '{}'
                }).then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
                    .then(function (result) {
                        if (seq !== formulaRefreshSeq) return;
                        if (result.ok && result.data && Array.isArray(result.data.formula_cells)
                            && typeof window.ocPaintFormulaCells === 'function') {
                            window.ocPaintFormulaCells(result.data.formula_cells);
                        }
                        setFormulaStatus(result.ok ? 'Formule ažurirane' : 'Preračun formula nije uspeo', false);
                        if (result.ok) {
                            setTimeout(function () { if (seq === formulaRefreshSeq) setFormulaStatus('', false); }, 1800);
                        }
                    })
                    .catch(function () {
                        if (seq !== formulaRefreshSeq) return;
                        setFormulaStatus('Preračun formula nije uspeo', false);
                    });
            }, 120);
        }
        window.ocScheduleFormulaRefresh = scheduleFormulaRefresh;

        const gridRoot = gridRootBoot;
        const marginDefined = gridRoot.getAttribute('data-margin-defined') === '1';
        gridRoot.addEventListener('click', function (e) {
            const btn = e.target.closest('.js-oc-copy-col');
            if (!btn || !gridRoot.contains(btn)) return;
            e.preventDefault();
            e.stopPropagation();
            const col = btn.getAttribute('data-oc-col');
            const scroll = document.getElementById('oc-cmp-scroll');
            if (!col || !scroll) return;
            const header = btn.parentElement?.querySelector('span')?.textContent?.trim() || '';
            const lines = header ? [header] : [];
            scroll.querySelectorAll('tr.js-cmp-row').forEach((tr) => {
                const td = tr.querySelector('[data-oc-col="' + CSS.escape(col) + '"]');
                let text = '';
                if (td) {
                    const value = td.querySelector('.js-oc-cell-value');
                    text = value ? value.textContent : '';
                    if (!String(text).trim()) {
                        const clone = td.cloneNode(true);
                        clone.querySelectorAll('.oc-cell-tools, .js-oc-cell-note, .js-oc-cell-editor, .js-oc-fali-badge, .js-oc-insert-after, button, img').forEach((el) => el.remove());
                        text = clone.textContent || '';
                    }
                }
                text = String(text).replace(/\s+/g, ' ').trim();
                if (text === '—') text = '';
                lines.push(text);
            });
            const payload = lines.join('\r\n');
            const html = '<table><tbody>' + lines.map(function (line) {
                return '<tr><td>' + String(line)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;') + '</td></tr>';
            }).join('') + '</tbody></table>';
            const mark = function () {
                const icon = btn.querySelector('i');
                if (!icon) return;
                icon.className = 'bi bi-check2';
                setTimeout(function () { icon.className = 'bi bi-clipboard'; }, 1200);
            };
            const fallback = function () {
                const area = document.createElement('textarea');
                area.value = payload;
                area.setAttribute('readonly', 'readonly');
                area.style.position = 'fixed';
                area.style.left = '-9999px';
                document.body.appendChild(area);
                area.select();
                document.execCommand('copy');
                area.remove();
                mark();
            };
            if (navigator.clipboard && window.ClipboardItem && navigator.clipboard.write) {
                const item = new ClipboardItem({
                    'text/plain': new Blob([payload], { type: 'text/plain' }),
                    'text/html': new Blob([html], { type: 'text/html' })
                });
                navigator.clipboard.write([item]).then(mark).catch(function () {
                    if (navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(payload).then(mark).catch(fallback);
                    } else {
                        fallback();
                    }
                });
            } else if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(payload).then(mark).catch(fallback);
            } else {
                fallback();
            }
        });
        function paintIzmena(tr, picks) {
            const puna = picks && picks.puna ? String(picks.puna) : '';
            const rad = picks && picks.rad ? String(picks.rad) : '';
            const mat = picks && picks.materijal ? String(picks.materijal) : '';
            tr.setAttribute('data-izmena-puna', puna);
            tr.setAttribute('data-izmena-rad', rad);
            tr.setAttribute('data-izmena-materijal', mat);
            tr.querySelectorAll('.js-oc-izmena-pick').forEach((el) => {
                const bid = el.getAttribute('data-bid-id') || '';
                el.classList.toggle('oc-izmena-picked', bid !== '' && (bid === puna || bid === rad || bid === mat));
            });
        }

        window.ocPaintIzmena = paintIzmena;
        window.ocSyncPredmer = syncPredmerFromComposed;
        window.ocRecountFileFill = recountFileFill;

        gridRoot.addEventListener('dblclick', function (e) {
            if (gridRoot.classList.contains('oc-stamp-mode')) return;
            if (e.target.closest('.js-oc-cell-pencil, .js-oc-digitron, .js-oc-cell-eye, .js-oc-cell-cancel, .js-oc-insert-after, .js-oc-grid-image, .js-oc-copy-col, .js-oc-stamp, .oc-bid-info')) return;
            const typing = e.target.closest('.js-oc-cell-input');
            if (typing) {
                e.preventDefault();
                const host = typing.closest('td');
                if (!host) return;
                const saveNote = window.ocSaveCellNote;
                if (!saveNote) return;
                saveNote(host, { close: true, force: true }).then(function (ok) {
                    if (!ok) return;
                    const note = host.querySelector('.js-oc-izmena-pick');
                    if (note) note.dispatchEvent(new MouseEvent('dblclick', { bubbles: true, cancelable: true }));
                });
                return;
            }
            let izmenaEl = e.target.closest('.js-oc-izmena-pick');
            const noteEl = e.target.closest('.js-oc-cell-note');
            if (!izmenaEl && noteEl && /[0-9]/.test(noteEl.textContent || '')) {
                const tools = noteEl.parentElement && noteEl.parentElement.querySelector('.js-oc-cell-tools');
                const cellKey = tools ? (tools.getAttribute('data-cell-key') || '') : '';
                if (/^b:\d+:jc$/.test(cellKey)) izmenaEl = noteEl;
            }
            if (!izmenaEl && e.target.closest('.js-oc-cell-editor, .js-oc-cell-note')) return;
            // Izbor ponude samo na jediničnoj ceni (ili izmeni JC); predmer cena/ukupno i dalje za deselekciju.
            const cell = e.target.closest('.js-oc-pick') || (izmenaEl && izmenaEl.closest('td'));
            if (!cell || !gridRoot.contains(cell)) return;
            const cellKind = cell.getAttribute('data-bid-kind') || '';
            const isPredmerPick = cell.classList.contains('oc-pick-predmer');
            if (!izmenaEl && !isPredmerPick && cellKind !== 'cena') return;
            e.preventDefault();
            e.stopPropagation();
            if (!urlTpl) {
                alert('URL za izbor cene nije podešen. Osveži stranicu.');
                return;
            }
            const tr = cell.closest('.js-cmp-row');
            if (!tr) return;
            const lineId = tr.getAttribute('data-line-id');
            if (!lineId) return;
            let rawBid = cell.getAttribute('data-bid-id');
            if ((rawBid === null || rawBid === '') && izmenaEl) rawBid = izmenaEl.getAttribute('data-bid-id');
            const clickedBid = rawBid === null || rawBid === '' ? '' : String(parseInt(rawBid, 10));
            const currentCombined = tr.getAttribute('data-selected-bid') || '';
            const currentRad = tr.getAttribute('data-selected-rad') || '';
            const currentMat = tr.getAttribute('data-selected-mat') || '';
            const tip = clickedBid !== '' ? (bidTipMap[clickedBid] || 'radimaterijal') : '';
            const useIzmena = !!izmenaEl;

            let bidId = null;
            let slot = 'all';
            if (clickedBid === '') {
                if (currentCombined === '' && currentRad === '' && currentMat === '') return;
                slot = 'all';
            } else if (tip === 'rad') {
                slot = 'rad';
                const on = currentRad === clickedBid;
                const onIzmena = (tr.getAttribute('data-izmena-rad') || '') === clickedBid;
                bidId = (useIzmena ? (on && onIzmena) : (on && !onIzmena)) ? null : parseInt(clickedBid, 10);
            } else if (tip === 'materijal') {
                slot = 'materijal';
                const on = currentMat === clickedBid;
                const onIzmena = (tr.getAttribute('data-izmena-materijal') || '') === clickedBid;
                bidId = (useIzmena ? (on && onIzmena) : (on && !onIzmena)) ? null : parseInt(clickedBid, 10);
            } else {
                slot = 'puna';
                const on = currentCombined === clickedBid;
                const onIzmena = (tr.getAttribute('data-izmena-puna') || '') === clickedBid;
                bidId = (useIzmena ? (on && onIzmena) : (on && !onIzmena)) ? null : parseInt(clickedBid, 10);
            }

            // Offer pick only on positions matched to predmer; clearing selection always allowed.
            if (bidId !== null && tr.getAttribute('data-in-predmer') === '0') {
                return;
            }
            // Offer pick requires FI % from TEP 0; clearing selection / predmer always allowed.
            if (bidId !== null && !marginDefined) {
                alert('FI nije unet. Unesi FI % u TEP 0 na tenderu, pa ponovo izaberi cenu.');
                return;
            }

            const url = urlTpl.replace('__LINE__', lineId);
            tr.classList.add('is-picking');

            fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    bid_id: bidId,
                    slot: slot,
                    use_izmena: useIzmena && bidId !== null,
                    izmena_text: (useIzmena && izmenaEl) ? (izmenaEl.textContent || '').trim() : null
                })
            }).then((res) => res.json().then((data) => ({ ok: res.ok, data })))
                .then(({ ok, data }) => {
                    if (!ok) {
                        alert(data.message || 'Izbor nije sačuvan.');
                        return;
                    }
                    paintRow(tr, {
                        combined: data.selected_bid_id,
                        rad: data.selected_rad_bid_id,
                        materijal: data.selected_materijal_bid_id
                    });
                    paintIzmena(tr, {
                        puna: data.izmena_puna,
                        rad: data.izmena_rad,
                        materijal: data.izmena_materijal
                    });
                    syncPredmerFromComposed(tr, data.composed || {
                        source_bid_id: data.selected_bid_id || data.selected_rad_bid_id || data.selected_materijal_bid_id || null,
                        cena: null,
                        ukupno: null
                    });
                    const pickedNow = data.selected_bid_id || data.selected_rad_bid_id || data.selected_materijal_bid_id;
                    paintFiBadges(tr, pickedNow && data.composed ? data.composed.margin_percent : null);
                    if (Array.isArray(data.formula_cells) && data.formula_cells.length
                        && typeof window.ocPaintFormulaCells === 'function') {
                        window.ocPaintFormulaCells(data.formula_cells);
                    }
                    if (data.formula_pending && typeof window.ocScheduleFormulaRefresh === 'function') {
                        window.ocScheduleFormulaRefresh();
                    }
                    const pickedOffer = data.selected_bid_id || data.selected_rad_bid_id || data.selected_materijal_bid_id;
                    if (pickedOffer && data.composed && data.composed.ukupno !== null && data.composed.ukupno !== undefined && data.composed.ukupno !== '') {
                        tr.setAttribute('data-ukupno-marza', String(data.composed.ukupno));
                    } else {
                        tr.setAttribute('data-ukupno-marza', '');
                    }
                    flashAutosave('Izbor sačuvan');
                    recountFileFill();
                    const gapOn = !!data.fali_materijal || !!data.fali_izvodjenje;
                    setFaliMaterijal(tr, gapOn, data.fali_izvodjenje ? 'izvodjenje' : 'materijal');
                    if (Array.isArray(data.gaps)) {
                        renderGapList(data.gaps);
                    }
                    if (totalEl && data.totals) {
                        totalEl.textContent = fmt(data.totals.ukupno);
                    }
                    if (data.bid_counts && data.line_total) {
                        document.querySelectorAll('.js-oc-bid-percent').forEach((el) => {
                            const id = String(el.getAttribute('data-bid-id'));
                            const n = Number(data.bid_counts[id] || 0);
                            const pct = Math.round(100 * n / Number(data.line_total));
                            el.textContent = pct + '%';
                        });
                    }
                    if (Array.isArray(data.popunjeno)) {
                        document.querySelectorAll('.js-oc-popunjeno').forEach((el) => {
                            const file = el.getAttribute('data-popunjeno-file') || '';
                            const sheet = el.getAttribute('data-popunjeno-sheet') || '';
                            const raw = el.getAttribute('data-popunjeno-raw') || '';
                            const hit = data.popunjeno.some((key) => key === (file + '|' + sheet)
                                || key === (file + '|' + raw)
                                || key === ('|' + sheet)
                                || key === ('|' + raw));
                            el.hidden = !hit;
                        });
                    }
                    const zipBtn = document.getElementById('oc-izlazna-zip');
                    if (zipBtn && zipBtn.getAttribute('data-zip-always') !== '1' && data.izlazna_zip_ready !== undefined) {
                        const zipReady = !!data.izlazna_zip_ready;
                        zipBtn.classList.toggle('disabled', !zipReady);
                        zipBtn.toggleAttribute('disabled', !zipReady);
                        zipBtn.setAttribute('aria-disabled', zipReady ? 'false' : 'true');
                        zipBtn.setAttribute('title', zipReady
                            ? 'ZIP sa Excel fajlovima predmera. Izaberite da li ulaze dodatne pozicije.'
                            : 'Dostupno kada je za svaku poziciju izabrana ponuda za rad i za materijal, ili jedna ponuda za rad i materijal.');
                        document.querySelectorAll('.js-oc-izlazna-zip').forEach((link) => {
                            const withExtra = link.getAttribute('data-dodatne') === '1';
                            const href = withExtra ? zipBtn.getAttribute('data-href-sa') : zipBtn.getAttribute('data-href-bez');
                            if (zipReady && href) {
                                link.setAttribute('href', href);
                            } else {
                                link.removeAttribute('href');
                            }
                        });
                    }
                    if (data.selected_total !== undefined && !(gridRootBoot && gridRootBoot.getAttribute('data-hide-predmer-prices') === '1')) {
                        const byFile = data.selected_by_file || {};
                        document.querySelectorAll('.js-oc-file-sum').forEach((el) => {
                            const key = el.getAttribute('data-file-key') || '';
                            el.textContent = fmt(byFile[key] || 0);
                        });
                    }
                    if (Array.isArray(data.worked_names) && data.worked_names.length) {
                        const sheet = data.worked_sheet || '';
                        const file = data.worked_file || '';
                        const names = data.worked_names.join(', ');
                        document.querySelectorAll('.js-oc-worked').forEach((el) => {
                            const elSheet = el.getAttribute('data-worked-sheet') || '';
                            const elRaw = el.getAttribute('data-worked-raw') || '';
                            const elFile = el.getAttribute('data-worked-file') || '';
                            const sheetHit = sheet !== '' && (elSheet === sheet || elRaw === sheet);
                            const fileHit = file === '' || elFile === '' || elFile === file;
                            if (sheetHit && fileHit) {
                                el.textContent = 'Obrađuju: ' + names + ' · nije zaključano';
                            }
                        });
                        if (data.worked_bid_id) {
                            document.querySelectorAll('.js-oc-bid-worker').forEach((el) => {
                                if (String(el.getAttribute('data-bid-id')) === String(data.worked_bid_id)) {
                                    const inHeader = el.closest('th');
                                    el.textContent = (inHeader ? '' : '· ') + 'Obrađuje: ' + data.worked_by_name;
                                }
                            });
                        }
                    }
                    if (data.totals && data.totals.missing_materijal_count !== undefined) {
                        if (faliCountEl) faliCountEl.textContent = String(data.totals.missing_materijal_count);
                        if (faliSummary) faliSummary.classList.toggle('d-none', !data.totals.missing_materijal_count);
                        const filterBtn = filters.querySelector('[data-cmp-filter="fali_materijal"]');
                        if (filterBtn) {
                            filterBtn.textContent = 'Fali rad ili materijal (' + data.totals.missing_materijal_count + ')';
                        }
                    } else {
                        recountFali();
                    }
                })
                .catch(() => alert('Greška pri čuvanju izbora.'))
                .finally(() => tr.classList.remove('is-picking'));
        });
        recountFileFill();
    }

    // Dodaj ručnu kalkulaciju — jedan submit, bez duplikata
    (function () {
        const form = document.getElementById('oc-manual-bid-form');
        const modal = document.getElementById('ocManualBidModal');
        const submitBtn = document.getElementById('oc-manual-bid-submit');
        const cancelBtn = document.getElementById('oc-manual-bid-cancel');
        const busy = document.getElementById('oc-manual-bid-busy');
        const idemp = document.getElementById('oc-manual-bid-idemp');
        if (!form || !submitBtn) return;
        let submitting = false;
        function freshIdemp() {
            if (!idemp || !window.crypto || !crypto.randomUUID) return;
            idemp.value = crypto.randomUUID();
        }
        if (modal) {
            modal.addEventListener('show.bs.modal', function () {
                if (!submitting) freshIdemp();
            });
        }
        form.addEventListener('submit', function (e) {
            if (submitting) {
                e.preventDefault();
                return;
            }
            submitting = true;
            submitBtn.disabled = true;
            submitBtn.textContent = 'Dodajem…';
            if (cancelBtn) cancelBtn.disabled = true;
            if (busy) busy.classList.remove('d-none');
            form.querySelectorAll('input, select, button').forEach(function (el) {
                if (el === submitBtn || el === cancelBtn) return;
                if (el.type === 'hidden') return;
                el.readOnly = el.tagName === 'INPUT';
                if (el.tagName === 'SELECT') el.style.pointerEvents = 'none';
            });
        });
    })();

    // Ručni unos linija
    const linesForm = document.getElementById('oc-manual-lines-form');
    const linesModalEl = document.getElementById('ocManualLinesModal');
    const linesTitle = document.getElementById('oc-manual-lines-title');
    let linesModal = null;
    if (linesModalEl && typeof bootstrap !== 'undefined') {
        linesModal = bootstrap.Modal.getOrCreateInstance(linesModalEl);
    }

    function fillManualLines(bidId) {
        document.querySelectorAll('.js-oc-manual-line').forEach((tr) => {
            let existing = {};
            try {
                existing = JSON.parse(tr.getAttribute('data-existing') || '{}');
            } catch (e) { existing = {}; }
            const vals = existing[String(bidId)] || existing[bidId] || {};
            const cena = tr.querySelector('.js-oc-manual-cena');
            const uk = tr.querySelector('.js-oc-manual-ukupno');
            if (cena) cena.value = vals.cena != null ? vals.cena : '';
            if (uk) uk.value = vals.ukupno != null ? vals.ukupno : '';
        });
    }

    function openManualLines(bidId, label) {
        if (!linesForm) return;
        linesForm.action = manualLinesUrlTpl.replace('__BID__', String(bidId));
        if (linesTitle) linesTitle.textContent = label || ('#' + bidId);
        fillManualLines(bidId);
        if (linesModal) linesModal.show();
    }

    document.querySelectorAll('.js-oc-open-manual-lines').forEach((btn) => {
        btn.addEventListener('click', () => {
            openManualLines(btn.getAttribute('data-bid-id'), btn.getAttribute('data-bid-label'));
        });
    });

    if (openManualBidId) {
        const btn = document.querySelector('.js-oc-open-manual-lines[data-bid-id="' + openManualBidId + '"]');
        if (btn) {
            setTimeout(() => openManualLines(String(openManualBidId), btn.getAttribute('data-bid-label')), 400);
        }
    }

    document.querySelectorAll('.js-oc-manual-cena').forEach((input) => {
        input.addEventListener('input', function () {
            const tr = input.closest('tr');
            const uk = tr && tr.querySelector('.js-oc-manual-ukupno');
            if (!uk) return;
            const kol = parseFloat(input.getAttribute('data-kolicina'));
            const cena = parseFloat(input.value);
            if (!isNaN(kol) && !isNaN(cena)) {
                uk.value = String(Math.round(cena * kol * 10000) / 10000);
            }
        });
    });

    // Novi red u tabeli — pregled ukupno + fokus
    const mlKol = document.getElementById('oc-ml-kolicina');
    const mlCena = document.getElementById('oc-ml-cena');
    const mlUk = document.getElementById('oc-ml-ukupno');
    function refreshMlUkupno() {
        if (!mlUk) return;
        const k = parseFloat(mlKol && mlKol.value);
        const c = parseFloat(mlCena && mlCena.value);
        if (!isNaN(k) && !isNaN(c)) {
            mlUk.textContent = (Math.round(k * c * 10000) / 10000).toLocaleString('sr-RS', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        } else {
            mlUk.textContent = '—';
        }
    }
    if (mlKol) mlKol.addEventListener('input', refreshMlUkupno);
    if (mlCena) mlCena.addEventListener('input', refreshMlUkupno);

    const afterLineInput = document.getElementById('oc-after-line-id');
    const afterLineLabel = document.getElementById('oc-after-line-label');
    const manualLineModalEl = document.getElementById('ocManualLineModal');
    const manualColumnsEl = document.getElementById('oc-ml-columns');
    const manualFixedEl = document.getElementById('oc-ml-fixed');
    const manualColumnsNote = document.getElementById('oc-ml-columns-note');
    function cellPlain(td) {
        if (!td) return '';
        const value = td.querySelector('.js-oc-cell-value');
        let text = value ? value.textContent : '';
        text = String(text || '').replace(/\u00a0/g, ' ').replace(/\s+/g, ' ').trim();
        return text === '—' ? '' : text;
    }
    function valuesFromRow(tr) {
        const map = {};
        if (!tr) return map;
        tr.querySelectorAll(':scope > td[data-oc-col]').forEach(function (td) {
            const match = String(td.getAttribute('data-oc-col') || '').match(/^g-(\d+)$/);
            if (!match) return;
            map[match[1]] = cellPlain(td);
        });
        return map;
    }
    function describeRow(tr) {
        if (!tr) return '';
        const head = tr.querySelector('th.oc-xl-rowhead');
        const rowNo = head ? String(head.innerText || '').replace(/\s+/g, ' ').trim() : '';
        const texts = [];
        tr.querySelectorAll(':scope > td[data-oc-col^="g-"] .js-oc-cell-value').forEach(function (el) {
            const text = String(el.textContent || '').replace(/\u00a0/g, ' ').replace(/\s+/g, ' ').trim();
            if (text && text !== '—' && texts.length < 3) texts.push(text);
        });
        const preview = texts.join(' · ');
        const short = preview.length > 180 ? preview.slice(0, 177) + '…' : preview;
        const place = rowNo ? ('reda ' + rowNo) : 'izabranog reda';
        return 'Odmah ispod ' + place + (short ? (': ' + short) : '') + '.';
    }
    function setInsertAnchor(lineId, tr) {
        if (!afterLineInput) return;
        afterLineInput.value = lineId || '';
        if (afterLineLabel) afterLineLabel.textContent = describeRow(tr);
    }
    function visibleSheetBlock() {
        return document.querySelector('.js-oc-sheet-block:not([style*="display: none"])')
            || document.querySelector('.js-oc-sheet-block');
    }
    function predmerHeadersFrom(block) {
        const table = block ? block.querySelector('table') : null;
        if (!table) return [];
        return Array.from(table.querySelectorAll('thead th[data-oc-predmer-col]')).map(function (th) {
            return {
                index: th.getAttribute('data-oc-predmer-col'),
                label: th.getAttribute('data-oc-header') || '',
                field: th.getAttribute('data-oc-field') || 'other',
                formula: th.getAttribute('data-oc-formula') || ''
            };
        });
    }
    function bindManualTotals(root) {
        const kol = root.querySelector('[data-oc-amount="kolicina"]');
        const cena = root.querySelector('[data-oc-amount="cena"]');
        const uk = root.querySelector('[data-oc-amount="ukupno"]');
        function refresh() {
            if (!uk) return;
            const k = parseFloat(kol && kol.value);
            const c = parseFloat(cena && cena.value);
            if (!isNaN(k) && !isNaN(c)) {
                uk.textContent = (Math.round(k * c * 10000) / 10000).toLocaleString('sr-RS', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });
            } else {
                uk.textContent = '—';
            }
        }
        if (kol) kol.addEventListener('input', refresh);
        if (cena) cena.addEventListener('input', refresh);
        refresh();
    }
    function headersFor(block, tr) {
        const node = block ? block.querySelector('.js-oc-predmer-headers') : null;
        let headers = [];
        if (node) {
            try {
                const parsed = JSON.parse(node.textContent || '[]');
                if (Array.isArray(parsed)) headers = parsed;
            } catch (e) {
                headers = [];
            }
        }
        if (!headers.length) headers = predmerHeadersFrom(block);
        const known = {};
        headers.forEach(function (header) { known[String(header.index)] = true; });
        if (tr) {
            tr.querySelectorAll(':scope > td[data-oc-col]').forEach(function (td) {
                const match = String(td.getAttribute('data-oc-col') || '').match(/^g-(\d+)$/);
                if (!match || known[match[1]]) return;
                const addr = String(td.getAttribute('data-oc-addr') || '');
                const letter = addr.replace(/[0-9]/g, '');
                headers.push({
                    index: match[1],
                    label: letter || ('Kolona ' + (Number(match[1]) + 1)),
                    field: 'other'
                });
                known[match[1]] = true;
            });
        }
        headers.sort(function (a, b) { return Number(a.index) - Number(b.index); });
        return headers.slice(0, 80);
    }
    function fillManualColumns(block, tr) {
        if (!manualColumnsEl || !manualFixedEl) return;
        const fileInput = document.getElementById('oc-ml-source-file');
        const sheetInput = document.getElementById('oc-ml-source-sheet');
        const file = block ? (block.getAttribute('data-file') || '') : '';
        const sheet = block ? (block.getAttribute('data-sheet') || '') : '';
        if (fileInput) fileInput.value = file === '__other__' ? '' : file;
        if (sheetInput) sheetInput.value = sheet;
        const copied = valuesFromRow(tr);
        const headers = headersFor(block, tr);
        manualColumnsEl.innerHTML = '';
        const fixedOpis = manualFixedEl.querySelector('[name="opis"]');
        if (!headers.length) {
            manualColumnsEl.classList.add('d-none');
            manualFixedEl.classList.remove('d-none');
            if (manualColumnsNote) manualColumnsNote.classList.add('d-none');
            manualFixedEl.querySelectorAll('input, textarea').forEach(function (el) { el.disabled = false; });
            if (fixedOpis) fixedOpis.required = true;
            const sifra = tr ? (tr.getAttribute('data-oc-sifra') || '') : '';
            const opis = tr ? (tr.getAttribute('data-oc-opis') || '') : '';
            const sifraInput = manualFixedEl.querySelector('[name="sifra"]');
            if (sifraInput) sifraInput.value = sifra;
            if (fixedOpis) fixedOpis.value = opis;
            return;
        }
        manualFixedEl.classList.add('d-none');
        manualFixedEl.querySelectorAll('input, textarea').forEach(function (el) { el.disabled = true; });
        if (fixedOpis) fixedOpis.required = false;
        manualColumnsEl.classList.remove('d-none');
        if (manualColumnsNote) {
            manualColumnsNote.textContent = 'Prepisano je iz reda iznad. Izmeni šta treba, pa sačuvaj. Red se ubacuje odmah ispod.';
            manualColumnsNote.classList.remove('d-none');
        }
        const amountIndex = { kolicina: null, cena: null };
        headers.forEach(function (header) {
            if (header.field !== 'kolicina' && header.field !== 'cena') return;
            if (amountIndex[header.field] === null || header.formula === header.field) amountIndex[header.field] = String(header.index);
        });
        let copiedUkupno = '';
        headers.forEach(function (header) {
            const copiedValue = copied[String(header.index)] || '';
            if (header.field === 'ukupno' && copiedValue) copiedUkupno = copiedValue;
            const col = document.createElement('div');
            col.className = header.field === 'opis' ? 'col-12' : 'col-md-4';
            const label = document.createElement('label');
            label.className = 'form-label small';
            label.textContent = header.label || ('Kolona ' + (Number(header.index) + 1));
            col.appendChild(label);
            let input;
            if (header.field === 'ukupno') {
                input = document.createElement('div');
                input.className = 'form-control form-control-sm bg-light';
                input.setAttribute('data-oc-amount', 'ukupno');
                input.textContent = copiedValue || '—';
            } else if (header.field === 'opis') {
                input = document.createElement('textarea');
                input.name = 'cells[' + header.index + ']';
                input.className = 'form-control form-control-sm';
                input.rows = 3;
                input.required = true;
                input.maxLength = 5000;
                input.value = copiedValue;
            } else {
                input = document.createElement('input');
                input.name = 'cells[' + header.index + ']';
                input.className = 'form-control form-control-sm';
                input.maxLength = 5000;
                input.type = 'text';
                input.value = copiedValue;
                if ((header.field === 'kolicina' || header.field === 'cena') && amountIndex[header.field] === String(header.index)) {
                    input.setAttribute('data-oc-amount', header.field);
                }
            }
            col.appendChild(input);
            manualColumnsEl.appendChild(col);
        });
        bindManualTotals(manualColumnsEl);
        const uk = manualColumnsEl.querySelector('[data-oc-amount="ukupno"]');
        if (uk && copiedUkupno) uk.textContent = copiedUkupno;
    }
    function openManualLineModal(lineId, fromEl) {
        if (!lineId) return;
        const sourceRow = (fromEl && fromEl.closest) ? fromEl.closest('tr') : null;
        setInsertAnchor(lineId, sourceRow);
        const block = (fromEl && fromEl.closest) ? fromEl.closest('.js-oc-sheet-block') : visibleSheetBlock();
        fillManualColumns(block, sourceRow);
        if (!manualLineModalEl || !window.bootstrap) return;
        bootstrap.Modal.getOrCreateInstance(manualLineModalEl).show();
        setTimeout(function () {
            const opis = manualColumnsEl && !manualColumnsEl.classList.contains('d-none')
                ? manualColumnsEl.querySelector('textarea')
                : manualLineModalEl.querySelector('[name="opis"]');
            if (opis) opis.focus();
        }, 200);
    }
    document.querySelectorAll('.js-oc-insert-after').forEach((btn) => {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            openManualLineModal(btn.getAttribute('data-line-id') || '', btn);
        });
    });
    const focusBtn = document.getElementById('oc-focus-manual-line');
    if (focusBtn) {
        focusBtn.addEventListener('click', function (e) {
            e.preventDefault();
        });
    }

    // Find in predmer / bid grid (Excel-like value search)
    (function bindOcFind() {
        const grid = document.getElementById('oc-cmp-scroll');
        const input = document.getElementById('oc-find-input');
        const countEl = document.getElementById('oc-find-count');
        const prevBtn = document.getElementById('oc-find-prev');
        const nextBtn = document.getElementById('oc-find-next');
        if (!grid || !input) return;

        let hits = [];
        let hitIndex = -1;
        let lastQuery = '';

        function normalizeText(value) {
            return String(value || '')
                .replace(/\u00a0/g, ' ')
                .replace(/\s+/g, ' ')
                .trim()
                .toLowerCase();
        }

        function normalizeNumberKey(value) {
            let raw = String(value || '').replace(/\u00a0/g, '').replace(/\s/g, '');
            if (!raw) return '';
            if (raw.indexOf(',') >= 0) raw = raw.replace(/\./g, '').replace(',', '.');
            else if ((raw.match(/\./g) || []).length > 1) raw = raw.replace(/\./g, '');
            const n = Number(raw);
            if (!Number.isFinite(n)) return '';
            return String(Math.round(n * 1000000) / 1000000);
        }

        function cellSearchText(td) {
            const clone = td.cloneNode(true);
            clone.querySelectorAll('.oc-cell-tools, .js-oc-cell-editor, .js-oc-insert-after, .js-oc-fali-badge, button, img, .badge, .oc-bid-info').forEach(function (el) {
                el.remove();
            });
            return normalizeText(clone.textContent || '');
        }

        function clearHighlights() {
            grid.querySelectorAll('.oc-find-hit, .oc-find-current').forEach(function (el) {
                el.classList.remove('oc-find-hit', 'oc-find-current');
            });
        }

        function setCount(text) {
            if (countEl) countEl.textContent = text || '';
        }

        function revealSheetFor(td) {
            const block = td.closest('.js-oc-sheet-block');
            if (!block) return;
            const key = block.getAttribute('data-oc-sheet-key') || '';
            const tabs = document.getElementById('oc-sheet-tabs');
            if (!tabs || !key) {
                block.classList.remove('oc-sheet-hidden');
                block.style.display = '';
                return;
            }
            const active = tabs.getAttribute('data-active') || '__all__';
            if (active === '__all__' || active === key) return;
            const btn = tabs.querySelector('[data-oc-sheet-tab="' + key.replace(/"/g, '\\"') + '"]');
            if (btn) btn.click();
        }

        function collectHits(query) {
            const q = normalizeText(query);
            const qNum = normalizeNumberKey(query);
            if (!q) return [];
            const out = [];
            grid.querySelectorAll('td, th').forEach(function (td) {
                if (td.closest('thead') && !td.classList.contains('oc-xl-rowhead')) {
                    // still allow header search for labels
                }
                if (td.classList.contains('oc-xl-rowhead')) return;
                const text = cellSearchText(td);
                if (!text || text === '—') return;
                let ok = text.indexOf(q) !== -1;
                if (!ok && qNum !== '') {
                    ok = normalizeNumberKey(text) === qNum;
                }
                if (ok) out.push(td);
            });
            return out;
        }

        function paintHits() {
            clearHighlights();
            hits.forEach(function (td) { td.classList.add('oc-find-hit'); });
            if (hitIndex >= 0 && hits[hitIndex]) {
                const cur = hits[hitIndex];
                cur.classList.add('oc-find-current');
                revealSheetFor(cur);
                requestAnimationFrame(function () {
                    cur.scrollIntoView({ block: 'center', inline: 'nearest', behavior: 'smooth' });
                });
                setCount((hitIndex + 1) + ' / ' + hits.length);
            } else if (lastQuery !== '') {
                setCount(hits.length ? (hits.length + ' pogodaka') : 'Nema pogodaka');
            } else {
                setCount('');
            }
        }

        function runFind(query, keepIndex) {
            lastQuery = String(query || '');
            hits = collectHits(lastQuery);
            if (!hits.length) {
                hitIndex = -1;
                paintHits();
                return;
            }
            if (!keepIndex || hitIndex < 0 || hitIndex >= hits.length) {
                hitIndex = 0;
            }
            paintHits();
        }

        function step(delta) {
            if (!lastQuery) {
                runFind(input.value, false);
                return;
            }
            if (!hits.length) {
                runFind(lastQuery, false);
                return;
            }
            hitIndex = (hitIndex + delta + hits.length) % hits.length;
            paintHits();
        }

        let debounce = null;
        input.addEventListener('input', function () {
            if (debounce) clearTimeout(debounce);
            debounce = setTimeout(function () {
                runFind(input.value, false);
            }, 180);
        });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                if (e.shiftKey) step(-1);
                else if (hits.length && normalizeText(input.value) === normalizeText(lastQuery)) step(1);
                else runFind(input.value, false);
            } else if (e.key === 'Escape') {
                input.value = '';
                lastQuery = '';
                hits = [];
                hitIndex = -1;
                clearHighlights();
                setCount('');
                input.blur();
            }
        });
        if (nextBtn) nextBtn.addEventListener('click', function () { step(1); });
        if (prevBtn) prevBtn.addEventListener('click', function () { step(-1); });

        document.addEventListener('keydown', function (e) {
            const tag = (e.target && e.target.tagName) ? e.target.tagName.toLowerCase() : '';
            const typing = tag === 'input' || tag === 'textarea' || tag === 'select' || (e.target && e.target.isContentEditable);
            if ((e.ctrlKey || e.metaKey) && !e.altKey && String(e.key || '').toLowerCase() === 'f') {
                if (typing && e.target !== input) return;
                e.preventDefault();
                input.focus();
                input.select();
                return;
            }
            if (e.key === 'F3') {
                e.preventDefault();
                if (e.shiftKey) step(-1);
                else step(1);
            }
        });
    })();

    // Horizontalni skrol predmera — strelice ispod sticky thead-a
    const scrollEl = document.getElementById('oc-cmp-scroll');
    const scrollWrap = scrollEl ? scrollEl.closest('.oc-table-scroll-wrap') : null;
    const btnLeft = document.getElementById('oc-scroll-left');
    const btnRight = document.getElementById('oc-scroll-right');
    if (scrollEl && btnLeft && btnRight) {
        const step = () => Math.max(280, Math.floor(scrollEl.clientWidth * 0.7));

        function visibleScrollSheetBlock() {
            const blocks = Array.from(document.querySelectorAll('#oc-cmp-scroll .js-oc-sheet-block'));
            return blocks.find(function (block) {
                if (block.classList.contains('oc-sheet-hidden')) return false;
                if (block.style.display === 'none') return false;
                return block.getClientRects().length > 0;
            }) || null;
        }

        function pinIdentityColumns() {
            document.querySelectorAll('.js-cmp-table').forEach(function (table) {
                const headPins = Array.from(table.querySelectorAll('thead tr:first-child > th.oc-pin'));
                let left = 0;
                headPins.forEach(function (th, index) {
                    const key = th.getAttribute('data-oc-pin');
                    const isLast = index === headPins.length - 1;
                    if (!key) return;
                    table.querySelectorAll('[data-oc-pin="' + key + '"]').forEach(function (cell) {
                        cell.style.left = left + 'px';
                        cell.classList.toggle('oc-pin-last', isLast);
                    });
                    left += Math.ceil(th.getBoundingClientRect().width);
                });
            });
        }
        window.ocPinIdentityColumns = pinIdentityColumns;

        function syncTheadMetrics() {
            pinIdentityColumns();
            const block = visibleScrollSheetBlock();
            const thead = (block && (
                    block.querySelector('.js-cmp-table thead')
                    || block.querySelector('.oc-recap-sheet thead')
                    || block.querySelector('table thead')
                ))
                || document.querySelector('#oc-cmp-scroll .js-cmp-table thead')
                || document.querySelector('#oc-cmp-scroll .oc-recap-sheet thead');
            const tabs = document.getElementById('oc-sheet-tabs');
            const tabsH = tabs && tabs.getClientRects().length
                ? Math.ceil(tabs.getBoundingClientRect().height)
                : 0;
            const row1 = thead && thead.rows[0] ? thead.rows[0] : null;
            const h1 = row1 ? Math.ceil(row1.getBoundingClientRect().height) : 44;
            const hAll = (thead ? Math.ceil(thead.getBoundingClientRect().height) : h1 * 2) + tabsH;
            scrollEl.style.setProperty('--oc-th1-h', h1 + 'px');
            if (scrollWrap) {
                scrollWrap.style.setProperty('--oc-thead-h', hAll + 'px');
            }
        }

        function updateScrollBtns() {
            syncTheadMetrics();
            const max = scrollEl.scrollWidth - scrollEl.clientWidth;
            const needs = max > 4;
            btnLeft.classList.toggle('d-none-force', !needs);
            btnRight.classList.toggle('d-none-force', !needs);
            if (!needs) return;
            btnLeft.disabled = scrollEl.scrollLeft <= 2;
            btnRight.disabled = scrollEl.scrollLeft >= max - 2;
        }
        window.ocUpdateScrollBtns = updateScrollBtns;

        btnLeft.addEventListener('click', () => {
            scrollEl.scrollBy({ left: -step(), behavior: 'smooth' });
        });
        btnRight.addEventListener('click', () => {
            scrollEl.scrollBy({ left: step(), behavior: 'smooth' });
        });
        scrollEl.addEventListener('scroll', updateScrollBtns, { passive: true });
        window.addEventListener('resize', updateScrollBtns);
        const sheetTabs = document.getElementById('oc-sheet-tabs');
        if (sheetTabs) {
            sheetTabs.addEventListener('click', function () {
                requestAnimationFrame(function () {
                    updateScrollBtns();
                    setTimeout(updateScrollBtns, 50);
                });
            });
        }
        updateScrollBtns();
        setTimeout(updateScrollBtns, 300);
        setTimeout(updateScrollBtns, 1000);
    }
})();
</script>
@endpush
