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
    $includeObradaUrlTpl = url('/poredjenje-ponuda/'.$comparison->id.'/linija/__LINE__/ukljuci-u-obradu');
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
    td.oc-sum-mark { box-shadow: inset 0 0 0 2px #0b5ed7; background-color: #d6e6ff !important; }
    .oc-recap { border-collapse: collapse; background: #fff; }
    .oc-recap td, .oc-recap th { border: 1px solid #d9d9d9; padding: 2px 6px; vertical-align: bottom; white-space: nowrap; font-size: 0.82rem; }
    .oc-recap th { font-size: 0.68rem; color: #6c757d; text-align: center; font-weight: 600; background: #f8f9fa; }
    .oc-recap.oc-recap-sheet { table-layout: fixed; font-family: Calibri, "Segoe UI", Arial, sans-serif; font-size: 11pt; background: #fff; border-collapse: collapse; }
    .oc-recap.oc-recap-sheet td, .oc-recap.oc-recap-sheet th { border: 1px solid #d4d4d4; padding: 1px 4px; font-size: 11pt; line-height: 1.2; font-family: Calibri, "Segoe UI", Arial, sans-serif; white-space: nowrap; vertical-align: bottom; }
    .oc-recap.oc-recap-sheet td.oc-tip, .oc-recap.oc-recap-sheet td.oc-offer-cell { white-space: normal; vertical-align: top; background: #fff; }
    .oc-recap.oc-recap-sheet thead th { background: #f3f3f3; color: #666; font-size: 10px; font-weight: 600; text-align: center; position: sticky; top: 0; z-index: 2; }
    .oc-recap.oc-recap-sheet thead tr:first-child > th { top: 0; }
    .oc-recap.oc-recap-sheet thead tr:nth-child(2) > th { top: var(--oc-th1-h, 2.75rem); }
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
    .oc-include-obrada-wrap {
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        gap: 0.25rem;
        margin: 0.15rem 0 0.35rem;
        padding: 0.4rem 0.5rem;
        border: 2px solid #b45309;
        border-radius: 4px;
        background: #fef3c7;
        max-width: 14rem;
        position: relative;
        z-index: 5;
        box-shadow: 0 1px 0 rgba(180, 83, 9, 0.25);
    }
    .oc-nije-pozicija-hint {
        display: block;
        font-size: 0.72rem;
        line-height: 1.25;
        color: #92400e;
    }
    .oc-include-obrada {
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        margin: 0.1rem 0 0;
        padding: 0.35rem 0.7rem;
        border: 1px solid #13243a;
        border-radius: 4px;
        background: #13243a;
        color: #ffd400;
        font-size: 0.8rem;
        font-weight: 700;
        line-height: 1.2;
        cursor: pointer;
        white-space: nowrap;
    }
    .oc-include-obrada:hover,
    .oc-include-obrada:focus {
        background: #ffd400;
        color: #13243a;
    }
    .oc-include-obrada:disabled {
        opacity: 0.6;
        cursor: wait;
    }
    /* Excel row_height inače seče dugme — neka red/ ćelije rastu. */
    #oc-cmp-scroll tr.js-cmp-row.oc-needs-include {
        height: auto !important;
    }
    #oc-cmp-scroll tr.js-cmp-row.oc-needs-include > td {
        overflow: visible !important;
        vertical-align: top;
        background-image: linear-gradient(90deg, #fef3c7 0, #fef3c7 4px, transparent 4px);
    }
    #oc-include-all-obrada {
        font-weight: 700;
        border: 2px solid #92400e;
        box-shadow: 0 0 0 2px #fde68a;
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
    .js-oc-refresh-lista-docs .bi.oc-spin { animation: oc-spin .7s linear infinite; }
    @keyframes oc-spin { to { transform: rotate(360deg); } }
    .oc-cell-changed { background: #ffe0b2; }
    .oc-cell-missing { background: #ffcdd2; }
    .oc-cell-added { background: #bbdefb; }
    .oc-cell-opis { background: #ffebee; }
    .oc-excel-cell-diff { outline: 2px solid #8e44ad; outline-offset: -2px; }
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
    #oc-cmp-scroll tr.js-cmp-row.oc-row-selected-price > td {
        background-color: #e8f6ee;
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
    .oc-cell-tools { display: flex; justify-content: flex-end; gap: 0.25rem; line-height: 1; position: relative; z-index: 3; }
    .oc-cell-tools .btn { line-height: 1; position: relative; z-index: 4; padding: 0 !important; border: 0 !important; background: transparent !important; box-shadow: none !important; text-decoration: none !important; }
    td .js-oc-cell-pencil,
    td .js-oc-digitron,
    td .js-oc-cell-fi-edit,
    td .js-oc-cell-eye { opacity: 0.75; color: #6c757d; }
    td:hover .js-oc-cell-pencil,
    td:hover .js-oc-digitron,
    td:hover .js-oc-cell-fi-edit,
    td:hover .js-oc-cell-eye,
    td:focus-within .js-oc-cell-pencil,
    td:focus-within .js-oc-digitron,
    td:focus-within .js-oc-cell-fi-edit,
    td:focus-within .js-oc-cell-eye { opacity: 1; color: #212529; }
    /* Iste ikonice bez okvira, gornji desni ugao ćelije. */
    #oc-cmp-scroll td:has(> .oc-cell-tools):not(.oc-pin),
    .oc-recap td:has(> .oc-cell-tools):not(.oc-pin),
    .js-cmp-table td:has(> .oc-cell-tools):not(.oc-pin) {
        position: relative;
    }
    #oc-cmp-scroll td:has(> .oc-cell-tools),
    .oc-recap td:has(> .oc-cell-tools),
    .js-cmp-table td:has(> .oc-cell-tools) {
        overflow: visible;
        padding-top: 1.1rem;
    }
    .oc-cell-tools.oc-predmer-tools,
    .oc-predmer-tools {
        display: flex !important;
        justify-content: flex-end;
        align-items: center;
        gap: 0.2rem;
        position: absolute;
        top: 0.15rem;
        right: 0.2rem;
        z-index: 8;
        margin: 0;
        min-height: 0;
        visibility: visible !important;
        pointer-events: auto !important;
    }
    .oc-predmer-tools .js-oc-cell-pencil,
    .oc-predmer-tools .js-oc-cell-eye,
    .oc-predmer-tools .js-oc-digitron,
    .oc-predmer-tools .js-oc-cell-fi-edit {
        opacity: 0.75 !important;
        color: #6c757d !important;
        font-size: 0.85rem;
        line-height: 1;
        padding: 0 !important;
        border: 0 !important;
        border-radius: 0;
        background: transparent !important;
        box-shadow: none !important;
        text-decoration: none !important;
    }
    .oc-predmer-tools .js-oc-cell-pencil:hover,
    .oc-predmer-tools .js-oc-cell-eye:hover,
    .oc-predmer-tools .js-oc-digitron:hover,
    .oc-predmer-tools .js-oc-cell-fi-edit:hover {
        opacity: 1 !important;
        color: #212529 !important;
        background: transparent !important;
    }
    .oc-bid-type-badge {
        display: inline-block;
        margin-top: 0.2rem;
        font-size: 0.68rem;
        letter-spacing: 0.02em;
        vertical-align: middle;
        cursor: pointer;
        user-select: none;
    }
    .oc-bid-type-badge:hover {
        filter: brightness(0.96);
    }
    .oc-cell-type-box {
        display: inline-block;
        max-width: 100%;
        padding: 0.2rem;
        border: 1px solid #dee2e6;
        border-radius: 0.35rem;
        background: #f8f9fa;
        white-space: nowrap;
    }
    .oc-cell-type-box .btn-group {
        flex-wrap: nowrap;
    }
    .oc-cell-type-box .js-oc-cell-type {
        min-width: 2.1rem;
        padding-left: 0.45rem;
        padding-right: 0.45rem;
        font-weight: 700;
    }
    /* Samo skraćenice R / M / RM — pun naziv ostaje u title. */
    .oc-cell-type-box .oc-type-full {
        display: none !important;
    }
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
    /* Original + poslednja izmena u istoj ćeliji */
    .oc-cell-has-izmena .js-oc-cell-value[data-oc-original],
    .oc-cell-has-izmena .js-oc-bid-grid-value[data-oc-original] {
        display: block;
        color: #6c757d;
        text-decoration: line-through;
        font-size: 0.78rem;
    }
    .oc-cell-original-label,
    .oc-cell-izmena-label {
        display: block;
        font-size: 0.65rem;
        line-height: 1.1;
        color: #6c757d;
        text-transform: uppercase;
        letter-spacing: 0.02em;
    }
    .oc-cell-has-izmena .oc-cell-original-label { display: block; }
    .oc-cell-original-label { display: none; }
    .oc-cell-note.oc-cell-izmena-value {
        display: inline-block;
        margin-top: 0.15rem;
        font-weight: 600;
        color: #664d03;
        background: #fff3cd;
        border-left-color: #ffc107;
        vertical-align: middle;
    }
    .oc-cell-note .oc-fi-badge,
    .oc-cell-note + .oc-fi-badge {
        margin-left: 0.35rem;
        vertical-align: baseline;
        background: #13243a;
        color: #ffd400;
        border-color: #13243a;
    }
    .oc-fi-on-izmena {
        display: inline-block;
        margin-left: 0.35rem;
        padding: 0 0.35rem;
        font-size: 0.75rem;
        font-weight: 700;
        line-height: 1.35;
        color: #13243a;
        background: #ffd400;
        border: 1px solid #13243a;
        vertical-align: baseline;
    }
    button.oc-fi-on-izmena {
        cursor: pointer;
        font-family: inherit;
    }
    .oc-cell-note.oc-cell-izmena-value .oc-cell-izmena-label {
        color: #997404;
        font-weight: 500;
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
    #oc-formula-status {
        font-size: 0.7rem;
        color: #adb5bd;
        letter-spacing: 0.01em;
        padding: 0.15rem 0.5rem;
        border: 0;
        background: transparent;
        min-height: 0;
        transition: opacity 0.25s ease, color 0.25s ease;
    }
    #oc-formula-status.is-busy {
        color: #868e96;
        opacity: 0.9;
    }
    #oc-autosave-hint.is-formula-busy {
        color: #868e96 !important;
        font-style: italic;
    }
    #oc-run-formulas.is-busy .bi-arrow-repeat {
        display: inline-block;
        animation: oc-formula-spin 0.8s linear infinite;
    }
    @keyframes oc-formula-spin { to { transform: rotate(360deg); } }
    .js-oc-sheet-block.oc-sheet-hidden {
        display: none !important;
        content-visibility: hidden;
    }
    .js-oc-pick { cursor: pointer; }
    .js-oc-pick-value {
        cursor: pointer;
        display: inline-block;
        max-width: 100%;
        user-select: none;
        -webkit-user-select: none;
    }
    #oc-cmp-scroll.oc-copy-mode td { cursor: cell; }
    #oc-cmp-scroll.oc-copy-mode .oc-cell-tools,
    #oc-cmp-scroll.oc-copy-mode .js-oc-insert-after,
    #oc-cmp-scroll.oc-copy-mode .js-oc-include-obrada,
    #oc-cmp-scroll.oc-copy-mode .js-oc-copy-col,
    #oc-cmp-scroll.oc-stamp-mode .oc-cell-tools,
    #oc-cmp-scroll.oc-stamp-mode .js-oc-insert-after,
    #oc-cmp-scroll.oc-stamp-mode .js-oc-include-obrada,
    #oc-cmp-scroll.oc-stamp-mode .js-oc-copy-col,
    #oc-cmp-scroll.oc-stamp-mode .js-oc-cell-note:not(.js-oc-izmena-pick),
    #oc-cmp-scroll.oc-stamp-mode .oc-bid-type-badge,
    #oc-cmp-scroll.oc-stamp-mode .oc-fi-badge {
        visibility: hidden;
        pointer-events: none;
    }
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
        user-select: none;
        -webkit-user-select: none;
        box-shadow: inset 0 0 0 1px rgba(33, 37, 41, 0.35);
    }
    #oc-cmp-scroll.oc-copy-mode .oc-cell-tools,
    #oc-cmp-scroll.oc-copy-mode .js-oc-cell-note,
    #oc-cmp-scroll.oc-copy-mode .oc-bid-type-badge,
    #oc-cmp-scroll.oc-copy-mode .oc-fi-badge,
    #oc-cmp-scroll.oc-copy-mode .oc-cell-original-label,
    #oc-cmp-scroll.oc-stamp-mode .oc-cell-original-label {
        pointer-events: none;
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
    td.oc-stamp-sel {
        outline: none !important;
        box-shadow: inset 0 0 0 3px #198754 !important;
        background: #e8f6ee !important;
    }
    td.oc-stamp-applied {
        outline: none !important;
        box-shadow: inset 0 0 0 3px #212529 !important;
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
    .oc-loading-overlay {
        position: fixed;
        inset: 0;
        z-index: 20000;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 1rem;
        background: rgba(15, 23, 42, 0.42);
        opacity: 1;
        visibility: visible;
        transition: opacity 0.15s ease, visibility 0.15s ease;
    }
    .oc-loading-overlay.is-hidden {
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
    }
    .oc-loading-card {
        min-width: 15rem;
        max-width: 90vw;
        padding: 1.25rem 1.5rem;
        border-radius: 0.75rem;
        background: #fff;
        color: #13243a;
        text-align: center;
        box-shadow: 0 0.75rem 2rem rgba(0, 0, 0, 0.2);
    }
    .oc-loading-spinner {
        width: 2rem;
        height: 2rem;
        margin: 0 auto 0.75rem;
        border: 0.22rem solid #dce3eb;
        border-top-color: #13243a;
        border-radius: 50%;
        animation: oc-loading-spin 0.7s linear infinite;
    }
    .oc-grid-loading {
        position: absolute;
        inset: 0;
        z-index: 7;
        display: flex;
        align-items: center;
        justify-content: center;
        background: rgba(255, 255, 255, 0.78);
    }
    .oc-grid-loading[hidden] {
        display: none;
    }
    .oc-grid-loading .oc-loading-card {
        min-width: 13rem;
        padding: 1rem 1.25rem;
        border: 1px solid #dee2e6;
    }
    @keyframes oc-loading-spin {
        to { transform: rotate(360deg); }
    }
    .oc-table-scroll-wrap .table-responsive {
        max-height: min(70vh, calc(100vh - 12rem));
        overflow: auto;
        scroll-behavior: smooth;
    }
    /* Skip layout/paint for off-screen rows when a sheet has 200+ positions. */
    #oc-cmp-scroll tr.js-cmp-row,
    #oc-cmp-scroll tr.js-oc-grid-row {
        content-visibility: auto;
        /* Više prostora zbog olovčice + original/izmena u ćeliji. */
        contain-intrinsic-size: auto 3.75rem;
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
        margin-left: 0.35rem;
        padding: 0.12rem 0.4rem;
        border-radius: 0.25rem;
        font-size: 0.75rem;
        font-weight: 700;
        line-height: 1.35;
        color: #13243a;
        background: #ffd400;
        border: 1px solid #e6c200;
        white-space: nowrap;
        vertical-align: middle;
    }
    .oc-fi-badge.oc-fi-split {
        white-space: nowrap;
        max-width: none;
        text-align: left;
        font-weight: 700;
        vertical-align: middle;
    }
    button.oc-fi-badge {
        cursor: pointer;
        text-decoration: underline;
        text-underline-offset: 2px;
    }
    button.oc-fi-badge:hover {
        filter: brightness(0.95);
    }
    td .js-oc-cell-fi-edit {
        opacity: 1 !important;
        color: #997404 !important;
    }
    .oc-fi-badge.js-oc-fi-edit {
        cursor: pointer;
        text-decoration: underline;
        text-underline-offset: 2px;
    }
    .oc-fi-badge.js-oc-fi-edit:hover {
        filter: brightness(0.95);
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
{{-- Overlay kreće sakriven: inače belo „Učitavanje…“ stoji dok browser ne parsira ceo teški grid. --}}
<div id="oc-page-loading" class="oc-loading-overlay is-hidden" role="status" aria-live="polite" aria-hidden="true">
    <div class="oc-loading-card">
        <div class="oc-loading-spinner" aria-hidden="true"></div>
        <div class="fw-semibold" data-oc-loading-message>Učitavanje stranice…</div>
        <div class="small text-muted mt-1">Molimo sačekajte.</div>
    </div>
</div>

<div class="container-fluid px-3" style="max-width: 1600px;">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
        <div>
            <h2 class="fw-bold mb-1">{{ $comparison->title ?: ('Poređenje #'.$comparison->id) }}</h2>
            <p class="text-muted small mb-0">
                Status: <span class="badge text-bg-{{ $comparison->status === 'ready' ? 'success' : ($comparison->status === 'failed' ? 'danger' : 'warning') }}">{{ $comparison->status === 'awaiting_columns' ? 'izbor kolona' : $comparison->status }}</span>
                @if($comparison->tender) · Tender: {{ $comparison->tender->name }}@endif
                @if($comparison->project) · Projekat: {{ $comparison->project->name }}@endif
                · {{ optional($comparison->created_at)->format('d.m.Y H:i') }}
                @if(in_array((string) $comparison->status, ['processing', 'failed', 'draft'], true))
                    ·
                    <form method="POST" action="{{ route('offer-comparison.retry', $comparison) }}" class="d-inline"
                          onsubmit="return confirm('Ponovo pokrenuti obradu ove analize?');">
                        @csrf
                        <button type="submit" class="btn btn-link btn-sm p-0 align-baseline">Pokreni obradu ponovo</button>
                    </form>
                @endif
            </p>
            @if($comparison->status === 'failed' && filled($comparison->error_message))
                <p class="small text-danger mb-0">{{ $comparison->error_message }}</p>
            @endif
            @if(!empty($predmerOnly))
                <p class="small mb-0">Predmer je u gridu, bez ponuđača i bez kolona jedinične i ukupne cene. Olovka unosi izmenu na ostalim ćelijama. Original se ne prepisuje.</p>
            @elseif(!empty($hidePredmerPrices))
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
            <p class="small mt-1 mb-0">Pečat: klik / Ctrl+klik / Shift+klik na jedinične te ponude (kao u Excelu), pa potvrdi — FI % ide u obračun izlazne jedinične. Već pečatirane možeš ponovo selektovati i prepisati novim FI %.</p>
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
    @if(session('info'))
        <div class="alert alert-info">{{ session('info') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif
    @if(session('popup_error'))
        <script>alert(@json(session('popup_error')));</script>
    @endif
    <div class="modal fade" id="oc-pack-modal" tabindex="-1" aria-labelledby="oc-pack-modal-label" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="oc-pack-modal-label">Paket za investitora</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-2">Excel izlazna ulazi uvek. Označite dokumente iz tenderske dokumentacije. Analiza / Obradi formule se ne menjaju.</p>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">Dodatne pozicije</label>
                            <select id="oc-pack-dodatne" class="form-select form-select-sm">
                                <option value="0">Bez dodatnih</option>
                                <option value="1">Sa dodatnim</option>
                            </select>
                        </div>
                        <div class="col-md-6 d-flex align-items-end">
                            <div class="form-check mb-1">
                                <input class="form-check-input" type="checkbox" id="oc-pack-nulla" checked>
                                <label class="form-check-label small" for="oc-pack-nulla">Nulta rekapitulacija u Excel kopiji (ZIP)</label>
                            </div>
                        </div>
                    </div>
                    <div class="small fw-semibold mb-1">Tenderska dokumentacija</div>
                    <div id="oc-pack-docs-status" class="small text-muted mb-2">Učitavanje…</div>
                    <div id="oc-pack-docs-list" class="border rounded p-2" style="max-height:18rem;overflow:auto;"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Otkaži</button>
                    <button type="button" class="btn btn-success" id="oc-pack-continue">Nastavi</button>
                </div>
            </div>
        </div>
    </div>
    <script>
    (function () {
        var pending = null;
        var modalEl = document.getElementById('oc-pack-modal');
        var docsList = document.getElementById('oc-pack-docs-list');
        var docsStatus = document.getElementById('oc-pack-docs-status');
        var bsModal = null;
        var docsUrl = @json($comparison->tender_id ? route('offer-comparison.tender-pack-docs', $comparison) : '');

        function getModal() {
            if (!bsModal && modalEl && typeof bootstrap !== 'undefined') {
                bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
            }
            return bsModal;
        }

        function loadDocs() {
            docsList.innerHTML = '';
            if (!docsUrl) {
                docsStatus.textContent = 'Nema tendera — samo Excel.';
                return;
            }
            docsStatus.textContent = 'Učitavanje…';
            fetch(docsUrl, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    var files = (data && data.files) || [];
                    var selected = {};
                    ((data && data.selected) || []).forEach(function (id) { selected[String(id)] = true; });
                    if (!files.length) {
                        docsStatus.textContent = 'Nema fajlova u tenderskoj dokumentaciji.';
                        return;
                    }
                    docsStatus.textContent = files.length + ' fajl(ova).';
                    files.forEach(function (f) {
                        var id = String(f.file_id || '');
                        var wrap = document.createElement('div');
                        wrap.className = 'form-check';
                        var input = document.createElement('input');
                        input.type = 'checkbox';
                        input.className = 'form-check-input js-oc-pack-doc';
                        input.value = id;
                        input.id = 'oc-show-pack-doc-' + id;
                        if (selected[id]) input.checked = true;
                        var label = document.createElement('label');
                        label.className = 'form-check-label small';
                        label.setAttribute('for', input.id);
                        label.textContent = (f.name || id) + (f.path ? ' — ' + f.path : '');
                        wrap.appendChild(input);
                        wrap.appendChild(label);
                        docsList.appendChild(wrap);
                    });
                })
                .catch(function () {
                    docsStatus.textContent = 'Lista dokumenata nije učitana.';
                });
        }

        function openPack(opts) {
            pending = opts || {};
            document.getElementById('oc-pack-modal-label').textContent = pending.title || 'Paket za investitora';
            document.getElementById('oc-pack-dodatne').value = String(pending.dodatne || '0');
            var nullaBox = document.getElementById('oc-izlazna-nulla');
            document.getElementById('oc-pack-nulla').checked = nullaBox ? !!nullaBox.checked : true;
            loadDocs();
            getModal() && getModal().show();
        }

        window.objaviVarijantu = function (form) {
            openPack({
                mode: 'publish',
                form: form,
                title: 'Paket za investitora — Objavi v' + (form.getAttribute('data-version') || ''),
                dodatne: (form.querySelector('[name="dodatne"]') || {}).value || '0'
            });
            return false;
        };

        window.ocOpenIzlaznaZipPack = function (dodatne) {
            openPack({
                mode: 'download',
                title: 'Paket za investitora — Preuzmi ZIP',
                dodatne: String(dodatne || '0')
            });
            return false;
        };

        document.getElementById('oc-pack-continue').addEventListener('click', function () {
            if (!pending) return;
            var dodatne = document.getElementById('oc-pack-dodatne').value;
            var nulla = document.getElementById('oc-pack-nulla').checked ? '1' : '0';
            var ids = [];
            docsList.querySelectorAll('.js-oc-pack-doc:checked').forEach(function (cb) {
                ids.push(cb.value);
            });
            getModal() && getModal().hide();
            if (pending.mode === 'publish' && pending.form) {
                if (!confirm('Objaviti ovu varijantu? ZIP ide na Upload ponude; poslata je tek posle čuvanja ponude.')) {
                    pending = null;
                    return;
                }
                var form = pending.form;
                var sel = form.querySelector('[name="dodatne"]');
                if (sel) sel.value = dodatne;
                var nul = form.querySelector('input[name="nulla"][type="hidden"]');
                if (nul) nul.value = nulla;
                var check = form.querySelector('#oc-publish-nulla');
                if (check) check.checked = nulla === '1';
                form.querySelectorAll('input[name="pack_file_ids[]"]').forEach(function (el) { el.remove(); });
                ids.forEach(function (id) {
                    var input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'pack_file_ids[]';
                    input.value = id;
                    form.appendChild(input);
                });
                pending = null;
                fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                }).then(function (response) {
                    if (response.status === 422) {
                        return response.json().then(function (data) {
                            alert(data.message || 'Ova varijanta je već sačuvana kao izlazna ponuda.');
                        });
                    }
                    if (response.redirected && response.url) {
                        window.location = response.url;
                        return;
                    }
                    window.location.reload();
                }).catch(function () {
                    HTMLFormElement.prototype.submit.call(form);
                });
                return;
            }
            var url = new URL(@json(route('offer-comparison.izlazna-zip', $comparison)), window.location.origin);
            url.searchParams.set('dodatne', dodatne);
            url.searchParams.set('nulla', nulla);
            ids.forEach(function (id) { url.searchParams.append('pack_file_ids[]', id); });
            pending = null;
            window.location.href = url.toString();
        });
    })();
    </script>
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
                    <div class="form-check mb-0 align-self-center">
                        <input class="form-check-input" type="checkbox" id="oc-izlazna-nulla" checked>
                        <label class="form-check-label small" for="oc-izlazna-nulla">Nulta rekapitulacija na sheetovima</label>
                    </div>
                    <button type="button" id="oc-izlazna-zip" class="btn btn-success {{ $zipReadyNow ? '' : 'disabled' }}"
                            data-zip-always="{{ $zipAnytime ? '1' : '0' }}"
                            aria-disabled="{{ $zipReadyNow ? 'false' : 'true' }}"
                            @if(! $zipReadyNow) disabled @endif
                            onclick="return window.ocOpenIzlaznaZipPack && ocOpenIzlaznaZipPack(0);"
                            title="{{ $zipAnytime ? 'Član tima preuzima ZIP u svakom trenutku, i dok nisu izabrane sve pozicije.' : ($zipReadyNow ? 'ZIP: Excel + izabrana tenderska dokumentacija.' : 'Dostupno kada je za svaku poziciju izabrana ponuda za rad i za materijal, ili jedna ponuda za rad i materijal.') }}">
                        Preuzmi izlaznu (ZIP)
                    </button>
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
                              data-version="{{ $openDraft->version_no }}"
                              onsubmit="return objaviVarijantu(this);">
                            @csrf
                            <select name="dodatne" class="form-select form-select-sm" style="width:auto;">
                                <option value="0">Bez dodatnih pozicija</option>
                                <option value="1">Sa dodatnim pozicijama</option>
                            </select>
                            <input type="hidden" name="nulla" value="1">
                            <button type="submit" class="btn btn-success" title="Objavi: dijalog paketa → ZIP + Upload ponude.">Objavi v{{ $openDraft->version_no }}</button>
                        </form>
                    @endif
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="small text-muted mb-0">FI % (TEP 0)</span>
                        @if($marginDefined ?? false)
                            <span class="form-control form-control-sm bg-light" style="width:6.5rem;" title="Dodaje se na izabranu cenu pri upisu u predmer">{{ (int) round((float) ($marginPercent ?? 0)) }}</span>
                        @else
                            <span class="form-control form-control-sm bg-warning-subtle text-danger" style="width:auto;min-width:6.5rem;" title="FI nije unesen. Izbor cene u predmeru čeka TEP 0.">nije unesen</span>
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
                $sheetColRowsEarly = collect($valueColumnSheets ?? [])->filter(function ($sheet) {
                    return empty($sheet['is_recap']);
                })->values();
                $hasColumnSettings = $priceHeaders->isNotEmpty()
                    || $recapSheets !== []
                    || $sheetColRowsEarly->isNotEmpty();
            @endphp
            @if($hasColumnSettings)
                <form method="POST" action="{{ route('offer-comparison.value-columns', $comparison) }}"
                      class="border-top mt-3 pt-3 js-oc-value-columns"
                      data-autosave="1">
                    @csrf
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <div class="small fw-semibold mb-0">Kolone predmera: opis (uparivanje), cena (FI) i formula obračuna.</div>
                        <span class="small text-muted js-oc-value-columns-hint">Čuva se odmah</span>
                    </div>
                    <p class="small text-muted mb-2">Isti nazivi kolona se prikazuju jednom. Opis pozicije i jedinična cena se biraju iz padajućih listi. Mapiranje po sheetu (aktivni u obradi) je ispod. Izmena se čuva odmah.</p>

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
                        @php
                            $formulaJcRad = trim((string) ($formulaSaved['jedinicna_rad'] ?? ''));
                            $formulaJcMat = trim((string) ($formulaSaved['jedinicna_materijal'] ?? ''));
                            $dualJcMode = trim((string) ($formulaSaved['dual_jc_mode'] ?? ''));
                            // Standard: jedna JC kolona; split samo ako je eksplicitno sačuvan.
                            if ($dualJcMode !== 'split') {
                                $dualJcMode = 'merge';
                            }
                        @endphp
                        <div class="border rounded p-2 mt-2 bg-white">
                            <div class="small fw-semibold mb-1">Dodatno: rad + materijal iz ponuda</div>
                            <p class="small text-muted mb-2">
                                <strong>Standard:</strong> predmer ima jednu kolonu jedinične cene.
                                Ako su izabrane ponude za rad i za materijal, njihove JC se sabiraju i upisuju u tu jednu kolonu; ukupno = (JC rad + JC materijal) × količina.
                                Opcija ispod služi samo ako predmer već ima odvojene kolone za rad i materijal.
                            </p>
                            <div class="d-flex flex-wrap gap-3 mb-2">
                                <label class="form-check small mb-0">
                                    <input type="radio" class="form-check-input" name="dual_jc_mode" value="merge"
                                           @checked($dualJcMode !== 'split')
                                           @if(! ($canEditObrada ?? false) || ($izlaznaLocked ?? false)) disabled @endif>
                                    <span class="form-check-label">Standard — saberi u jednu JC kolonu</span>
                                </label>
                                <label class="form-check small mb-0">
                                    <input type="radio" class="form-check-input" name="dual_jc_mode" value="split"
                                           @checked($dualJcMode === 'split')
                                           @if(! ($canEditObrada ?? false) || ($izlaznaLocked ?? false)) disabled @endif>
                                    <span class="form-check-label">Opcija — upari u dve kolone (rad + materijal)</span>
                                </label>
                            </div>
                            <div class="d-flex flex-wrap gap-3 js-oc-dual-split-cols" @if($dualJcMode !== 'split') style="opacity:.55" @endif>
                                <label class="small mb-0">
                                    Jedinična cena rada
                                    <select name="formula_jedinicna_rad" class="form-select form-select-sm mt-1" style="min-width:14rem;"
                                            @if(! ($canEditObrada ?? false) || ($izlaznaLocked ?? false)) disabled @endif>
                                        <option value="">— kolona (samo za uparivanje) —</option>
                                        @foreach($priceHeaders as $colHeader)
                                            <option value="{{ $colHeader['label'] }}" @selected($formulaJcRad === $colHeader['label'])>{{ $colHeader['label'] }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="small mb-0">
                                    Jedinična cena materijala
                                    <select name="formula_jedinicna_materijal" class="form-select form-select-sm mt-1" style="min-width:14rem;"
                                            @if(! ($canEditObrada ?? false) || ($izlaznaLocked ?? false)) disabled @endif>
                                        <option value="">— kolona (samo za uparivanje) —</option>
                                        @foreach($priceHeaders as $colHeader)
                                            <option value="{{ $colHeader['label'] }}" @selected($formulaJcMat === $colHeader['label'])>{{ $colHeader['label'] }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            </div>
                        </div>
                        <div class="small mb-0 mt-2" id="oc-price-formula">
                            Uparivanje po opisu = <strong class="js-oc-formula-opis">{{ $formulaOpis !== '' ? $formulaOpis : '—' }}</strong><br>
                            Jedinična cena = <strong class="js-oc-formula-jc">{{ $formulaJedinicna !== '' ? $formulaJedinicna : '—' }}</strong>
                            <span class="js-oc-dual-formula-extra" @if($dualJcMode !== 'split' || ($formulaJcRad === '' && $formulaJcMat === '')) style="display:none" @endif>
                                <br>JC rad = <strong class="js-oc-formula-jc-rad">{{ $formulaJcRad !== '' ? $formulaJcRad : '—' }}</strong>
                                · JC materijal = <strong class="js-oc-formula-jc-mat">{{ $formulaJcMat !== '' ? $formulaJcMat : '—' }}</strong>
                                · režim = <strong class="js-oc-dual-mode">{{ $dualJcMode === 'split' ? 'uparivanje' : 'zbir u jednu JC' }}</strong>
                            </span>
                            <br>
                            Cena ukupno = <strong class="js-oc-formula-jc-total">{{ $formulaJedinicna !== '' ? $formulaJedinicna : 'jedinična cena' }}</strong>
                            × <strong class="js-oc-formula-kol">{{ $formulaKolicina !== '' ? $formulaKolicina : 'količina' }}</strong>,
                            upis u kolonu <strong class="js-oc-formula-uk">{{ $formulaUkupno !== '' ? $formulaUkupno : '—' }}</strong>
                            <span class="text-muted"> · pri izboru rad + materijal: JC = zbir obe</span>
                        </div>
                        <p class="small text-muted mb-0 mt-2">
                            <strong>Opis pozicije</strong> koristi se za uparivanje predmera i ponude (zatim šifra / rb).
                            Jedinična prima cenu sa FI; količina se čita; ukupno je njihov proizvod.
                            Izmena kolone opisa ponovo uparuje stavke (čuva izabrane cene).
                        </p>
                    </div>
                    @php
                        $sheetColRows = $sheetColRowsEarly;
                        $sheetColFields = [
                            'jm' => 'Jedinica mere',
                            'kolicina' => 'Količina',
                            'cena' => 'Jedinična cena rada i materijala',
                            'cena_materijal' => 'Jedinična cena materijala',
                            'cena_rad' => 'Jedinična cena rada',
                            'ukupno' => 'Ukupna cena',
                        ];
                        $activeSheetKey = (string) ($sheetFilterSelected ?? '');
                        $activeSheetLabel = trim((string) ($gridPickLabel ?? ''));
                    @endphp
                    @if($sheetColRows->isNotEmpty())
                        <div class="border rounded p-2 mt-2 border-primary">
                            <div class="small fw-semibold mb-1">Kolone za sheet u obradi</div>
                            <p class="small text-muted mb-2">
                                Mapiranje važi <strong>po sheetu</strong>.
                                @if($activeSheetLabel !== '')
                                    Trenutno aktivno: <strong>{{ $activeSheetLabel }}</strong> —
                                @endif
                                ovde izaberi koja Excel kolona je JC rada i materijala, a koja je samo materijal (i JM / količina / ukupno).
                                Prazno = automatski po nazivu zaglavlja.
                            </p>
                            @foreach($sheetColRows as $sheetIndex => $sheetCol)
                                @php
                                    $sheetLabel = (($sheetCol['file'] ?? '') !== '' ? $sheetCol['file'].' · ' : '').(($sheetCol['sheet'] ?? '') !== '' ? $sheetCol['sheet'] : 'Sheet');
                                    $activeFile = '';
                                    $activeSheetName = '';
                                    if ($activeSheetKey !== '' && str_contains($activeSheetKey, "\t")) {
                                        [$af, $as] = array_pad(explode("\t", $activeSheetKey, 2), 2, '');
                                        $activeFile = rawurldecode($af);
                                        $activeSheetName = rawurldecode($as);
                                    }
                                    $isActiveSheet = $activeFile !== '' && $activeSheetName !== ''
                                        && mb_strtolower(trim((string) ($sheetCol['file'] ?? ''))) === mb_strtolower(trim($activeFile))
                                        && mb_strtolower(trim((string) ($sheetCol['sheet'] ?? ''))) === mb_strtolower(trim($activeSheetName));
                                    if (! $isActiveSheet && $activeSheetLabel !== '') {
                                        $isActiveSheet = str_contains(mb_strtolower($activeSheetLabel), mb_strtolower((string) ($sheetCol['sheet'] ?? '')))
                                            && ($sheetCol['file'] === '' || str_contains(mb_strtolower($activeSheetLabel), mb_strtolower((string) ($sheetCol['file'] ?? ''))));
                                    }
                                    $missing = [];
                                    foreach (['jm', 'kolicina', 'ukupno', 'cena'] as $need) {
                                        $known = in_array($need, $sheetCol['explicit'] ?? [], true) || ($sheetCol[$need.'_guess'] ?? null) !== null;
                                        if (! $known) {
                                            $missing[] = $sheetColFields[$need];
                                        }
                                    }
                                @endphp
                                <details class="mb-2 {{ $isActiveSheet ? 'border border-success rounded p-2' : '' }}" @if($isActiveSheet || $missing !== []) open @endif>
                                    <summary class="small">
                                        @if($isActiveSheet)
                                            <span class="badge text-bg-success me-1">Aktivno u obradi</span>
                                        @endif
                                        {{ $sheetLabel }}
                                        @if($missing !== [])
                                            <span class="badge text-bg-warning">nije prepoznato: {{ implode(', ', $missing) }}</span>
                                        @else
                                            <span class="badge text-bg-light border">prepoznato</span>
                                        @endif
                                    </summary>
                                    <input type="hidden" name="sheet_cols[{{ $sheetIndex }}][key]" value="{{ $sheetCol['key'] }}">
                                    <div class="d-flex flex-wrap gap-2 mt-2">
                                        @foreach($sheetColFields as $field => $fieldLabel)
                                            @php
                                                $selectedIndex = in_array($field, $sheetCol['explicit'] ?? [], true) ? ($sheetCol[$field] ?? null) : null;
                                                $guessIndex = $sheetCol[$field.'_guess'] ?? null;
                                                $guessLabel = ($guessIndex !== null && isset($sheetCol['headers'][$guessIndex])) ? $sheetCol['headers'][$guessIndex] : '';
                                            @endphp
                                            <label class="small mb-0">
                                                {{ $fieldLabel }}
                                                <select name="sheet_cols[{{ $sheetIndex }}][{{ $field }}]" class="form-select form-select-sm mt-1" style="min-width:14rem;"
                                                        @if(! ($canEditObrada ?? false) || ($izlaznaLocked ?? false)) disabled @endif>
                                                    <option value="">{{ $guessLabel !== '' ? 'Automatski ('.$guessLabel.')' : 'Nije prepoznato — izaberi' }}</option>
                                                    @foreach($sheetCol['headers'] as $headerIndex => $headerLabel)
                                                        <option value="{{ $headerIndex }}" @selected($selectedIndex !== null && (int) $selectedIndex === (int) $headerIndex)>{{ $headerLabel !== '' ? $headerLabel : ('Kolona '.($headerIndex + 1)) }}</option>
                                                    @endforeach
                                                </select>
                                            </label>
                                        @endforeach
                                    </div>
                                </details>
                            @endforeach
                        </div>
                    @endif

                </form>
            @else
                <div class="border-top mt-3 pt-3">
                    <div class="alert alert-warning small mb-0">
                        Postavke kolona trenutno nemaju zaglavlja sheeta.
                        Sačekaj da se sheet učita, pa osveži stranicu — ili klikni ponovo na sheet u obradi.
                    </div>
                </div>
            @endif
            </div>
            </div>
        </div>

        <div class="mb-3 d-flex flex-wrap align-items-start gap-3">
            @if(($canEditObrada ?? false) && ! ($izlaznaLocked ?? false))
                <div>
                    <button type="button"
                            class="btn btn-sm btn-outline-secondary"
                            id="oc-run-formulas"
                            title="1. Računa Excel formule samo na sheetu koji je otvoren.">
                        <i class="bi bi-arrow-repeat"></i>
                        1. Obradi formule
                        <span class="badge text-bg-dark ms-1 d-none" id="oc-formula-pending-count">0</span>
                    </button>
                    <div class="small text-muted mt-1" style="max-width:16rem;">Računa formule otvorenog sheeta. Drugi sheet otvori i klikni ponovo.</div>
                    <div class="small mt-1" id="oc-formula-run" hidden></div>
                </div>
            @endif
            <div>
                <button type="button"
                        class="btn btn-sm btn-outline-dark"
                        id="oc-load-recap"
                        data-include-recap="{{ !empty($includeRecapSheets) ? '1' : '0' }}"
                        title="2. Ne računa. Otvara Excel sheet rekapitulacije posle Obradi formule.">
                    <i class="bi bi-table"></i>
                    <span data-oc-recap-label>{{ !empty($includeRecapSheets) ? '2. Osveži rekapitulaciju' : '2. Učitaj rekapitulaciju' }}</span>
                </button>
                <div class="small text-muted mt-1" style="max-width:16rem;">Ne računa. Otvara sheet rekapitulacije da se pročitaju zbirovi.</div>
            </div>
            @if(($canEditObrada ?? false) && ! ($izlaznaLocked ?? false))
                <div>
                    <form method="POST" action="{{ route('offer-comparison.recap.calculate', $comparison) }}" class="mb-0">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-primary"
                                title="3. Snima uporedni zbir po sheetu, bez FI i sa FI. Nije Excel prolaz.">
                            <i class="bi bi-percent"></i> 3. FI lista po sheetovima
                        </button>
                    </form>
                    @php
                        $listChangedRaw = $comparison->meta['list_fi_changed_at'] ?? null;
                        $listCalcRaw = $comparison->meta['list_fi_recap_calculated_at'] ?? null;
                        $listChangedAt = is_string($listChangedRaw) && $listChangedRaw !== '' ? \Illuminate\Support\Carbon::parse($listChangedRaw) : null;
                        $listCalcAt = is_string($listCalcRaw) && $listCalcRaw !== '' ? \Illuminate\Support\Carbon::parse($listCalcRaw) : null;
                        $listSavedSheets = $comparison->meta['list_fi_recap']['sheets'] ?? null;
                        $listHasRecap = is_array($listSavedSheets) && $listSavedSheets !== [];
                        $listNeedsRefresh = ! $listHasRecap || ($listChangedAt && (! $listCalcAt || $listChangedAt->gt($listCalcAt)));
                    @endphp
                    <div class="small text-muted mt-1" style="max-width:16rem;">
                        Snima uporedni zbir po sheetu, bez FI i sa FI. Lista se menja ovim klikom.
                        @if($listChangedAt)
                            Poslednja izmena {{ $listChangedAt->format('d.m.Y H:i') }}.
                        @endif
                        @if($listNeedsRefresh)
                            {{ (! $listChangedAt && ! $listHasRecap) ? 'Još nije osveženo.' : 'Potreban je refresh.' }}
                        @else
                            @if($listCalcAt)
                                Obračun {{ $listCalcAt->format('d.m.Y H:i') }}.
                            @endif
                            Ažurno.
                        @endif
                    </div>
                </div>
                <div>
                    <button type="button" class="btn btn-sm oc-btn-rucna" data-bs-toggle="modal" data-bs-target="#ocManualBidModal">
                        Dodaj ponudu za ručnu kalkulaciju
                    </button>
                </div>
            @endif
        </div>
        @if(($canEditObrada ?? false) && ! ($izlaznaLocked ?? false))
            <div class="card mb-3" id="oc-add-bid-card"
                 data-available-docs-url="{{ route('offer-comparison.available-lista-docs', $comparison) }}"
                 data-add-bids-url="{{ route('offer-comparison.add-bids', $comparison) }}">
                <div class="card-header py-2 small fw-semibold d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <button type="button" class="btn btn-link btn-sm text-dark text-decoration-none fw-semibold p-0 collapsed" id="oc-add-bid-toggle" data-bs-toggle="collapse" data-bs-target="#oc-add-bid-panel" aria-expanded="false" aria-controls="oc-add-bid-panel">
                        Dodaj ponudu u ovu obradu
                        <i class="bi bi-chevron-down"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary js-oc-refresh-lista-docs" title="Ponovo učitaj dokumente sa liste upita">
                        <i class="bi bi-arrow-clockwise"></i> Osveži
                    </button>
                </div>
                <div class="collapse" id="oc-add-bid-panel">
                <div class="card-body py-2" id="oc-add-bid-body">
                    @if(($availableListaDocs ?? collect())->isEmpty())
                        <p class="small text-muted mb-0 js-oc-add-bid-empty">Nema novih dokumenata sa liste upita za ovaj tender.</p>
                    @else
                        <form method="POST" action="{{ route('offer-comparison.add-bids', $comparison) }}" class="js-oc-add-bid-form">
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
                                    $pairedPredmerFile = '';
                                    $pairedPredmerSheet = '';
                                    if ($pairedPredmer !== '') {
                                        if (preg_match('/^F(\d+):\s*(.+)$/u', $pairedPredmer, $pairedMatch)) {
                                            foreach ($predmerByFile as $predmerFile) {
                                                if ((int) ($predmerFile['index'] ?? 0) === (int) $pairedMatch[1]) {
                                                    $pairedPredmerFile = (string) ($predmerFile['file_name'] ?? '');
                                                    $pairedPredmerSheet = trim($pairedMatch[2]);
                                                    break;
                                                }
                                            }
                                        } else {
                                            $pairedPredmerSheet = $pairedPredmer;
                                            $pairedPredmerFile = (string) ($predmerByFile[0]['file_name'] ?? '');
                                        }
                                    }
                                @endphp
                                <div class="js-oc-bid-sheet-row d-flex flex-wrap align-items-center gap-2 border rounded px-2 py-1 {{ $isReady ? 'border-success bg-success-subtle' : '' }}">
                                    <label class="form-check mb-0">
                                        <input form="oc-sheet-filter-form" class="form-check-input" type="checkbox" name="bid_sheets[{{ $bid->id }}][]" value="{{ $sheet }}" @checked($sheetOn)>
                                        <span class="form-check-label">{{ $sheet }}</span>
                                    </label>
                                    @if(count($sheets) > 1)
                                        <button type="button"
                                                class="btn btn-sm btn-link p-0 js-oc-bid-sheet-eye {{ $sheetOn ? 'text-success' : 'text-dark d-none' }}"
                                                data-view-key="{{ base64_encode((string) $bid->id.'|'.(string) $sheet) }}"
                                                data-predmer-file="{{ $pairedPredmerFile }}"
                                                data-predmer-sheet="{{ $pairedPredmerSheet }}"
                                                data-hidden="0"
                                                @disabled(! $sheetOn)
                                                title="Sakrij pozicije ovog sheeta"
                                                aria-label="Sakrij pozicije ovog sheeta">
                                            <i class="bi bi-eye" aria-hidden="true"></i>
                                        </button>
                                    @endif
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
                        onclick="return confirm('Primeniti izabrane sheetove ponuda i uparivanje sa predmerom? Poređenje se računa ponovo; postojeći izbori cena se čuvaju za pozicije koje ostanu uparene.');">
                    Primeni sheet-ove i upari
                </button>
            </div>
            </div>
        </div>
        @endif

        @if($comparison->bids->isNotEmpty())
        <div class="card mb-3">
            <div class="card-header py-2 small fw-semibold d-flex justify-content-between align-items-center flex-wrap gap-2">
                <button type="button" class="btn btn-sm btn-outline-dark collapsed" id="oc-bid-docs-toggle" data-bs-toggle="collapse" data-bs-target="#oc-bid-docs" aria-expanded="false" aria-controls="oc-bid-docs">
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
                                <th class="text-end">Export</th>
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
                                    <td class="text-end text-nowrap">
                                        <button type="button"
                                                class="btn btn-sm btn-outline-dark js-oc-export-bid-prices"
                                                data-bid-id="{{ $bid->id }}"
                                                title="Excel: pečatirane / izabrane cene ove ponude">
                                            <i class="bi bi-file-earmark-excel"></i> Export Excel
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <form method="POST" action="{{ route('offer-comparison.export-bid-prices', $comparison) }}" id="oc-export-bid-prices-form" class="d-none">
                    @csrf
                    <input type="hidden" name="bid_id" id="oc-export-bid-id" value="">
                    <div id="oc-export-bid-line-ids"></div>
                </form>
            </div>
            </div>
        </div>
        @endif

        @php
            $gapRows = collect($rows)->filter(fn ($r) => ! empty($r['fali_materijal']) || ! empty($r['fali_izvodjenje']) || ! empty($r['fali_kolicina']));
            $gapsByFile = $gapRows->groupBy(fn ($r) => trim((string) ($r['source_file'] ?? '')) !== '' ? $r['source_file'] : 'Bez fajla');
        @endphp
        <div id="oc-fali-materijal-summary"
             class="alert alert-warning py-2 mb-3 {{ $missingMaterijalCount > 0 ? '' : 'd-none' }}">
            {{--
            <div>
                <i class="bi bi-exclamation-triangle"></i>
                Nepotpuno pokriće (rad/materijal ili količina) na
                <strong id="oc-fali-materijal-count">{{ $missingMaterijalCount }}</strong>
                pozicija. Klik na badge ili dugme „Fali…“ skače na taj red (kao pretraga).
            </div>
            --}}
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
                                $gapReason = match (true) {
                                    ! empty($gr['fali_kolicina']) && ! empty($gr['fali_materijal']) => 'fali materijal + količina',
                                    ! empty($gr['fali_kolicina']) && ! empty($gr['fali_izvodjenje']) => 'fali izvođenje + količina',
                                    ! empty($gr['fali_kolicina']) => 'fali količina',
                                    ! empty($gr['fali_materijal']) => 'fali materijal',
                                    default => 'fali izvođenje',
                                };
                                $gapSheet = trim((string) ($gr['source_sheet'] ?? ''));
                                $gapLineId = (int) ($gr['line_id'] ?? 0);
                            @endphp
                            <button type="button"
                                    class="badge text-bg-warning ms-1 border-0 js-oc-gap-jump"
                                    @if($gapLineId > 0) data-line-id="{{ $gapLineId }}" @endif
                                    title="Idi na poziciju">{{ $gapLabel !== '' ? $gapLabel : 'pozicija' }}{{ $gapSheet !== '' ? ' · '.$gapSheet : '' }} · {{ $gapReason }}</button>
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
                <div class="collapse {{ session('sheet_oznaka_saved') ? 'show' : '' }}" id="oc-tender-docs-files">
                    <div class="card-body py-2">
                        <div class="small text-muted mb-2">Jedan Excel fajl, ispod njega njegovi sheetovi. Oznaka <strong>OPIS</strong> ili <strong>PRILOG</strong> važi ili za ceo dokument, ili za jedan sheet. Dok dokument ima tu oznaku, sheet se ne bira posebno i nijedan njegov sheet ne ide u grid predmera ni predračuna. Komentar sheeta vidi ceo tenderski tim.</div>
            <div class="accordion accordion-flush d-flex flex-column gap-2 small overflow-auto" id="cmp-file-filters" style="max-height: 70vh;">
                @foreach($predmerFileFilterOptions as $fileOpt)
                    @php
                        $ff = $fileFillCounts[$fileOpt] ?? ['total' => 0, 'filled' => 0];
                        $ffPct = $ff['total'] > 0 ? (int) round(100 * $ff['filled'] / $ff['total']) : 0;
                        $ffDone = $ff['total'] > 0 && $ff['filled'] === $ff['total'];
                        $ffBadge = $ffDone ? 'text-bg-success' : ($ff['filled'] > 0 ? 'text-bg-primary' : 'text-bg-secondary');
                        $aiFileKey = mb_strtolower((string) (preg_replace('/\.[^.]+$/', '', basename($fileOpt)) ?? $fileOpt));
                        $aiFileDone = $aiStatus === 'done' && isset($aiAnalyzedFiles[$aiFileKey]);
                        $fileSheets = $sheetsByPredmerFile[$fileOpt] ?? [];
                        $fileGridRole = $comparison->fileGridRole($fileOpt);
                    @endphp
                    <div class="accordion-item border rounded bg-white">
                        <div class="d-flex flex-wrap align-items-center gap-2 px-2 pt-2">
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
                        @if(($canEditObrada ?? false) && ! ($izlaznaLocked ?? false))
                            <form method="POST" action="{{ route('offer-comparison.file-grid-role', $comparison) }}" class="d-inline-flex align-items-center gap-1">
                                @csrf
                                <input type="hidden" name="file_name" value="{{ $fileOpt }}">
                                <label class="small text-muted mb-0">Ceo dokument</label>
                                <select name="role" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                                    <option value="" @selected($fileGridRole === null)>Po sheetu</option>
                                    <option value="opis" @selected($fileGridRole === 'opis')>OPIS — ceo dokument</option>
                                    <option value="prilog" @selected($fileGridRole === 'prilog')>PRILOG — ceo dokument</option>
                                </select>
                            </form>
                        @elseif($fileGridRole)
                            <span class="badge text-bg-info">{{ $fileGridRole === 'opis' ? 'OPIS — ceo dokument' : 'PRILOG — ceo dokument' }}</span>
                        @endif
                        </div>
                        @if($fileSheets !== [])
                            @php
                                $docCollapseId = 'oc-doc-sheets-'.$loop->index;
                                $docSheetsOpen = (string) session('sheet_oznaka_file') === (string) $fileOpt;
                            @endphp
                            <button type="button"
                                    class="accordion-button {{ $docSheetsOpen ? '' : 'collapsed' }} bg-white shadow-none py-1 px-2 small"
                                    data-bs-toggle="collapse"
                                    data-bs-target="#{{ $docCollapseId }}"
                                    aria-expanded="{{ $docSheetsOpen ? 'true' : 'false' }}"
                                    aria-controls="{{ $docCollapseId }}">
                                Sheetovi ({{ count($fileSheets) }})
                            </button>
                            <div class="collapse {{ $docSheetsOpen ? 'show' : '' }}" id="{{ $docCollapseId }}" data-bs-parent="#cmp-file-filters">
                            <div class="d-flex flex-column gap-1 px-2 pb-2 overflow-auto" style="max-height: 320px;">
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
                                        $sheetVanObrade = $fileGridRole !== null || in_array($sheetRole, \App\Models\OfferComparison::SHEET_ROLES_OUTSIDE_OBRADA, true);
                                    @endphp
                                    <div class="d-flex flex-wrap align-items-center gap-2 border rounded px-2 py-1 {{ $isReady ? 'border-success bg-success-subtle' : '' }}">
                                        <label class="form-check mb-0">
                                            <input form="oc-sheet-filter-form" class="form-check-input" type="checkbox" name="predmer_sheets[]" value="{{ $sheet }}"
                                                   @checked(! $sheetVanObrade && in_array($sheet, $predmerSelected ?? [], true))>
                                            <span class="form-check-label">{{ $sheetShort }}</span>
                                        </label>
                                        @if($fileGridRole)
                                            <span class="badge text-bg-secondary">važi ceo dokument</span>
                                        @elseif(($canEditObrada ?? false) && ! ($izlaznaLocked ?? false))
                                            <form method="POST" action="{{ route('offer-comparison.sheet-material-only', $comparison) }}" class="d-inline-flex align-items-center gap-1">
                                                @csrf
                                                <input type="hidden" name="file_name" value="{{ $fileOpt }}">
                                                <input type="hidden" name="sheet_name" value="{{ $sheet }}">
                                                <label class="small text-muted mb-0">Ovaj sheet</label>
                                                <select name="role" class="form-select form-select-sm" style="width:auto;" title="Rekapitulacija: Excel formule tog sheeta obrađuju se kao formule sheetova predmera." onchange="this.form.submit()">
                                                    <option value="">Predmer / predračun</option>
                                                    @foreach(\App\Models\OfferComparison::SHEET_ROLES as $roleKey => $roleLabel)
                                                        <option value="{{ $roleKey }}" @selected($sheetRole === $roleKey)>{{ $roleLabel }}</option>
                                                    @endforeach
                                                </select>
                                            </form>
                                        @elseif($sheetRole)
                                            <span class="badge text-bg-info">{{ \App\Models\OfferComparison::SHEET_ROLES[$sheetRole] }}</span>
                                        @endif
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
                            @if($readySheetRecapCalculatedAt)
                                <div class="small text-muted mb-1">
                                    Sačuvan obračun: {{ \Illuminate\Support\Carbon::parse($readySheetRecapCalculatedAt)->format('d.m.Y H:i') }}
                                </div>
                            @endif
                            @if(($readySheetRecap ?? []) === [])
                                <div class="text-muted">
                                    @if($hasReadySheets && ! $hasSavedReadySheetRecap)
                                        FI lista još nije obračunata. Koristi dugme „FI lista po sheetovima“.
                                    @elseif($hasSavedReadySheetRecap && $hasReadySheets)
                                        Nema obračunatih iznosa za spremne sheetove.
                                    @else
                                        Nema sheetova označenih kao spremni.
                                    @endif
                                </div>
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
                                    onclick="return confirm('Ponovo obračunati poređenje za izabrane sheetove? Fajlovi će se ponovo obraditi; postojeći izbori cena se čuvaju za pozicije koje ostanu uparene.');">
                                Primeni sheet-ove i ponovo uporedi
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        <div id="oc-formula-wait" class="alert alert-warning py-2 mb-2 small" hidden></div>
        <div class="d-flex flex-wrap gap-1 mb-3" id="cmp-filters">
            <label class="small text-muted mb-0" for="oc-sheet-view">Sheet predmera</label>
            {{-- Inline onchange: works even if bottom scripts fail to load (timeout / partial HTML). --}}
            <select id="oc-sheet-view" class="form-select form-select-sm" style="max-width:280px;"
                    data-base-url="{{ route('offer-comparison.show', $comparison) }}"
                    onchange="(function(el){var v=el.value||'';if(!v||typeof window.ocLoadSheetGrid==='function')return;var u=new window.URL(el.getAttribute('data-base-url')||location.pathname,location.origin);u.searchParams.set('prikaz','1');u.searchParams.delete('sheets[]');u.searchParams.append('sheets[]',v);location.assign(u.toString());})(this)">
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
            <!-- @if(($canEditObrada ?? false) && ! ($izlaznaLocked ?? false))
                <button type="button"
                        class="btn btn-sm btn-warning"
                        id="oc-include-all-obrada"
                        title="Za trenutni sheet: prepiši JM i količinu iz Excela u obradu za sve neprepoznate pozicije">
                    Uključi sve neprepoznate
                </button>
            @endif -->
            <button type="button" class="btn btn-sm btn-dark" data-cmp-filter="all" data-cmp-label="Sve">Sve ({{ (int) ($gridRowsTotal ?? $counts['total'] ?? count($rows)) }})</button>
            <button type="button" class="btn btn-sm btn-outline-success" data-cmp-filter="unique_b" data-cmp-label="Nove" title="Stavke iz ponude koje nisu uparene sa predmerom">Nove ({{ (int) ($counts['unique_b'] ?? 0) }})</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-cmp-filter="unique_a" data-cmp-label="Samo u predmeru" title="Stavke predmera koje nema u ponudi">Samo u predmeru ({{ (int) ($counts['unique_a'] ?? 0) }})</button>
            {{-- Filter Δ isporuka je isključen. Kasnije: opcija u administratorskom panelu da se uključi.
            <button type="button" class="btn btn-sm btn-outline-info" data-cmp-filter="isporuka">Δ isporuka ({{ (int) ($counts['isporuka_diff'] ?? 0) }})</button>
            --}}
            <button type="button" class="btn btn-sm btn-outline-warning" data-cmp-filter="fali_materijal" data-cmp-label="Fali rad, materijal ili količina" title="Kao pretraga: skoči na pozicije gde fali rad, materijal ili količina (↑↓ / F3 za sledeću)">Fali rad, materijal ili količina ({{ $missingMaterijalCount }})</button>
            <button type="button" class="btn btn-sm btn-outline-dark" data-cmp-filter="naknadni">Naknadna pozicija</button>
            <button type="button" class="btn btn-sm btn-outline-success" id="oc-copy-cells">Selektuj ćelije</button>
            <span class="small text-muted align-self-center"><span class="d-inline-block border border-2 rounded me-1" style="width:0.9rem;border-color:#8e44ad!important;"></span>Ljubičasti okvir: vrednost Excel ćelije se razlikuje</span>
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
            <button type="button" class="btn btn-sm btn-light" id="oc-stamp-review"
                    data-bs-toggle="modal" data-bs-target="#ocStampModal">Potvrdi pečat</button>
        </div>
        <div class="oc-table-scroll-wrap">
            <div id="oc-grid-loading" class="oc-grid-loading" role="status" aria-live="polite" @if(empty($deferGrid)) hidden @endif>
                <div class="oc-loading-card">
                    <div class="oc-loading-spinner" aria-hidden="true"></div>
                    <div class="fw-semibold">Učitavanje sheeta…</div>
                    <div class="small text-muted mt-1">Molimo sačekajte.</div>
                </div>
            </div>
            <button type="button" class="oc-scroll-btn oc-scroll-left" id="oc-scroll-left" aria-label="Skrol predmera levo" title="Levo">
                <i class="bi bi-chevron-left"></i>
            </button>
            <button type="button" class="oc-scroll-btn oc-scroll-right" id="oc-scroll-right" aria-label="Skrol predmera desno" title="Desno">
                <i class="bi bi-chevron-right"></i>
            </button>
            <div class="table-responsive border rounded" id="oc-cmp-scroll"
                 data-select-url="{{ $selectUrlTpl }}"
                 data-include-obrada-url="{{ $includeObradaUrlTpl }}"
                 data-include-all-obrada-url="{{ route('offer-comparison.lines.include-all', $comparison) }}"
                 data-formula-url="{{ route('offer-comparison.formulas.refresh', $comparison) }}"
                 data-cell-note-url="{{ route('offer-comparison.cell-note', $comparison) }}"
                 data-cell-type-url="{{ route('offer-comparison.cell-type', $comparison) }}"
                 data-cell-history-url="{{ route('offer-comparison.cell-history', $comparison) }}"
                 data-stamp-url="{{ route('offer-comparison.stamp', $comparison) }}"
                 data-predmer-fi-url="{{ route('offer-comparison.predmer-fi', [$comparison, 'LINE_ID']) }}"
                 data-can-adjust-fi="{{ !empty($canAdjustSelectedFi) ? '1' : '0' }}"
                 data-include-recap="{{ !empty($includeRecapSheets) ? '1' : '0' }}"
                 data-oc-defer-grid="{{ !empty($deferGrid) ? '1' : '0' }}"
                 data-rows-offset="{{ (int) ($gridRowsOffset ?? 0) }}"
                 data-rows-limit="{{ (int) (($gridRowsLimit ?? 0) ?: (($gridRowsTotal ?? 0) ?: 200)) }}"
                 data-rows-total="{{ (int) ($gridRowsTotal ?? 0) }}"
                 data-has-more="{{ !empty($gridHasMore) ? '1' : '0' }}"
                 data-full-load-max="{{ (int) ($fullLoadMax ?? 200) }}"
                 data-margin-defined="{{ ($marginDefined ?? false) ? '1' : '0' }}"
                 data-margin-percent="{{ (float) ($marginPercent ?? 0) }}"
                 data-price-format="{{ $priceFormat }}"
                 data-hide-predmer-prices="{{ !empty($hidePredmerPrices) ? '1' : '0' }}">
                @if(!empty($deferGrid))
                    <div class="p-5 text-center text-muted" id="oc-grid-deferred-placeholder">
                        Pripremam tabelu…
                    </div>
                @else
                    @include('offer-comparison.partials.grid-content')
                @endif
            </div>
            <div id="oc-rows-sentinel" class="small text-muted text-center py-2 {{ empty($gridHasMore) ? 'd-none' : '' }}" aria-live="polite">
                Skroluj za još redova…
            </div>
        </div>
        <div class="small text-muted mt-2">
            {{ (int) ($gridRowsTotal ?? count($rows)) }} stavki
            @if(!empty($gridHasMore)) (prikazano prvih {{ (int) (($gridRowsLimit ?? 200) ?: 200) }} — sheet je veliki, ostatak na skrol)@endif
            · {{ $bids->count() }} ponuda.
            <button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-bs-toggle="collapse" data-bs-target="#oc-grid-help" aria-expanded="false">Uputstvo</button>
            <div class="collapse mt-1" id="oc-grid-help">
                Olovka na predmeru čuva izmenu odmah. Original ostaje, izmena je ispod. Na jediničnoj olovka otvara FI i iznos. Na ostalim kolonama otvara polje u ćeliji.
                Količina ili jedinična odmah računa ukupno reda (JC × količina; rad i materijal razdvojeni: zbir × količina).
                Svaka izmena računa vezane formule. 1. Obradi formule računa samo otvoreni sheet. 2. Učitaj rekapitulaciju. 3. FI lista po sheetovima.
                Pečat: klik, Shift opseg, Ctrl pojedinačno, pa Potvrdi. Zeleni okvir je izbor, crni je već pečatirano.
                Pretraga je Ctrl+F, F3 i Shift+F3. Strelice skroluju tabelu. Plus na broju reda ubacuje naknadnu poziciju.
            </div>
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
        {{-- Live progress UI (0% / Fajlovi) privremeno isključen — ostaje jednostavan banner + osveži/retry. --}}
        <div class="alert alert-warning" id="oc-processing-banner"
             data-oc-poll="1"
             data-oc-status-url="{{ route('offer-comparison.status', $comparison) }}">
            <div class="fw-semibold mb-1">Obrada u toku</div>
            <p class="mb-2 small">Obrada ide u pozadini. Osveži stranicu kad završi, ili sačekaj automatski reload.</p>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <form method="POST" action="{{ route('offer-comparison.retry', $comparison) }}" class="d-inline"
                      onsubmit="return confirm('Ponovo pokrenuti obradu ove analize?');">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-dark">Pokreni ponovo</button>
                </form>
                <a href="{{ route('offer-comparison.show', $comparison) }}" class="btn btn-sm btn-outline-secondary">Osveži sada</a>
            </div>
        </div>
        <script>
        (function () {
            // Samo tihi poll za reload kad status nije više processing — bez progress bara.
            const banner = document.getElementById('oc-processing-banner');
            if (!banner || banner.getAttribute('data-oc-poll') !== '1') return;
            const statusUrl = banner.getAttribute('data-oc-status-url') || '';
            let busy = false;
            function poll() {
                if (!statusUrl || busy) return;
                busy = true;
                fetch(statusUrl, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin'
                }).then(function (res) {
                    return res.json().then(function (data) { return { ok: res.ok, data: data }; });
                }).then(function (out) {
                    if (!out.ok || !out.data) return;
                    if (out.data.ready || out.data.failed || (out.data.status && out.data.status !== 'processing')) {
                        window.location.reload();
                    }
                }).catch(function () {}).finally(function () {
                    busy = false;
                });
            }
            setInterval(poll, 5000);
            setTimeout(poll, 1500);
        })();
        </script>
    @elseif($comparison->status === 'awaiting_columns')
        @include('offer-comparison.partials.column-map-dialog')
    @elseif($comparison->status === 'failed')
        <div class="alert alert-danger">
            <div class="fw-semibold mb-1">Obrada nije uspela</div>
            <p class="mb-2 small">{{ $comparison->error_message ?: 'Nepoznata greška.' }}</p>
            <form method="POST" action="{{ route('offer-comparison.retry', $comparison) }}" class="d-inline"
                  onsubmit="return confirm('Ponovo pokrenuti obradu ove analize?');">
                @csrf
                <button type="submit" class="btn btn-sm btn-dark">Pokreni ponovo</button>
            </form>
        </div>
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
                    <select name="poslovni_partner_id" class="form-select" id="oc-manual-bid-partner"
                        data-partners-url="{{ route('offer-comparison.partners', $comparison) }}">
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

<div class="modal fade" id="ocPriceRecalcModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Preračunavam izabrane jedinične cene iz ponuda za ovu poziciju</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body" id="oc-recalc-body"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-dark" data-bs-dismiss="modal">Zatvori</button>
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

<div class="modal fade" id="ocPredmerFiModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Izmena FI / JC na predmeru</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2" id="oc-predmer-fi-label">Pozicija</p>
                <p class="small text-muted mb-3">Jedinična i FI % su povezani: izmena jednog preračunava drugo polje (izlazna = JC × (1 + FI/100)). FI % po defaultu je sa TEP 0. Ako su rad i materijal sa različitim FI, bedž na predmeru pokazuje iz koje ponude je koji deo. Izmena jedinične ovde traži jedan FI i skida tu podelu.</p>
                <div class="mb-3">
                    <label class="form-label small mb-1" for="oc-predmer-fi-unit">Jedinična cena (pre FI)</label>
                    <input type="number" step="any" min="0" class="form-control" id="oc-predmer-fi-unit" placeholder="prazno = iz izabranih ponuda">
                    <div class="form-text">Može ostati prazno (upustivo) — uzima se Σ JC izabranih R/M ponuda.</div>
                </div>
                <div class="mb-3" style="max-width: 12rem;">
                    <label class="form-label small mb-1" for="oc-predmer-fi-margin">FI %</label>
                    <div class="input-group">
                        <input type="number" step="any" class="form-control" id="oc-predmer-fi-margin">
                        <span class="input-group-text">%</span>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small mb-1" for="oc-predmer-fi-out">Izlazna jedinična (sa FI)</label>
                    <input type="number" step="any" min="0" class="form-control" id="oc-predmer-fi-out">
                    <div class="form-text">Menjaš izlaznu → preračunava se FI % (JC ostaje). Menjaš JC ili FI → preračunava se izlazna. Istorija izmena je na dugmetu satić pored olovčice.</div>
                </div>
                <div id="oc-predmer-fi-error" class="small text-danger d-none"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Otkaži</button>
                <button type="button" class="btn btn-dark" id="oc-predmer-fi-save">Sačuvaj</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="ocStampModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Pečat — <span id="oc-stamp-title">ponuda</span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Pregled označenih jediničnih (klik / Ctrl / Shift). FI % obračunava izlaznu jediničnu: JC ponude × (1 + FI / 100).</p>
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
                            <tr id="oc-stamp-head">
                                <th>Šifra</th>
                                <th>Opis</th>
                                <th class="text-end">Jedinična ponude</th>
                                <th class="text-end">Izlazna jedinična</th>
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
    const overlay = document.getElementById('oc-page-loading');
    if (!overlay) return;

    function hidePageLoading() {
        overlay.classList.add('is-hidden');
        overlay.setAttribute('aria-hidden', 'true');
    }

    function showPageLoading(message) {
        const label = overlay.querySelector('[data-oc-loading-message]');
        if (label && message) label.textContent = message;
        overlay.classList.remove('is-hidden');
        overlay.removeAttribute('aria-hidden');
    }

    window.ocShowPageLoading = showPageLoading;
    window.ocHidePageLoading = hidePageLoading;
    // Uvek sakrij na ulazu — sadržaj (zaglavlje) treba da se vidi odmah, ne čeka ceo grid.
    hidePageLoading();
    window.addEventListener('pageshow', function () {
        hidePageLoading();
    });

    document.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest('a[href]');
        if (!link || link.hasAttribute('download') || (link.target && link.target !== '_self')) return;
        // Novi tab: ne belimo ovu stranicu.
        if (link.target && link.target !== '_self') return;
        const destination = new URL(link.href, window.location.href);
        if (destination.origin !== window.location.origin) return;
        if (destination.pathname === window.location.pathname
            && destination.search === window.location.search
            && destination.hash !== '') return;
        showPageLoading('Učitavanje stranice…');
    });

    const recalculateForm = document.getElementById('oc-sheet-filter-form');
    if (recalculateForm) {
        recalculateForm.addEventListener('submit', function () {
            showPageLoading('Ponovno obračunavanje poređenja…');
        });
    }
})();
</script>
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
    const stampHead = document.getElementById('oc-stamp-head');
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
    let stampJcCols = [];
    let stampIdHeaders = { sifra: 'Šifra', opis: 'Opis' };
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
    window.ocPecatHistory = pecatHistory;
    window.ocPecatLinije = pecatLinije;

    function parseAmount(text) {
        let t = String(text || '').replace(/\u00a0/g, '').replace(/\s/g, '');
        if (t === '' || t === '—' || t === '-') return null;
        if (t.indexOf(',') >= 0) t = t.replace(/\./g, '').replace(',', '.');
        else if ((t.match(/\./g) || []).length > 1) t = t.replace(/\./g, '');
        const n = Number(t);
        return Number.isFinite(n) ? n : null;
    }

    function amountAfterEquals(text) {
        const raw = String(text || '').trim();
        if (raw === '') return NaN;
        const equalsAt = raw.lastIndexOf('=');
        const amount = parseAmount(equalsAt >= 0 ? raw.slice(equalsAt + 1) : raw);
        return amount === null ? NaN : amount;
    }

    function cellAmount(td) {
        if (!td) return null;
        const notePick = td.querySelector('.js-oc-izmena-pick');
        if (notePick && !notePick.classList.contains('d-none')) {
            const noteText = notePick.querySelector('.js-oc-cell-note-text') || notePick;
            const fromNote = amountAfterEquals(noteText.textContent);
            if (Number.isFinite(fromNote)) return fromNote;
        }
        // Pečat uzima sirovu JC ponude (pick/unit). FI izmena pripada predmeru — ne čitati je kao bazu.
        const value = td.querySelector('.js-oc-unit-amount, .js-oc-pick-value, .js-oc-bid-grid-value');
        if (value) {
            const fromValue = parseAmount(value.getAttribute('data-oc-original') || value.textContent || '');
            if (fromValue !== null) return fromValue;
        }
        const noteAny = td.querySelector('.js-oc-cell-note:not(.d-none) .js-oc-cell-note-text');
        if (noteAny) {
            const fromAny = amountAfterEquals(noteAny.textContent);
            if (Number.isFinite(fromAny)) return fromAny;
        }
        const fallback = td.querySelector('.js-oc-cell-value');
        return parseAmount(fallback ? fallback.textContent : '');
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
        rows.forEach(function (row) {
            const slot = row.slot || (data && data.slot) || 'puna';
            grid.querySelectorAll('tr.js-cmp-row[data-line-id="' + row.line_id + '"]').forEach(function (tr) {
                const radVal = row.cena_rad;
                const matVal = row.cena_materijal;
                const hasRad = radVal !== null && radVal !== undefined && radVal !== '';
                const hasMat = matVal !== null && matVal !== undefined && matVal !== '';
                // Samo .js-oc-cell-value — NE td[data-oc-jc-role] (textContent na td briše span/alatke).
                tr.querySelectorAll('.js-oc-cell-value[data-oc-predmer-kind="cena"], .js-oc-cell-value[data-oc-predmer-kind="cena_rad"], .js-oc-cell-value[data-oc-predmer-kind="cena_materijal"], .js-oc-cell-value[data-oc-jc-role]').forEach(function (el) {
                    if (el.closest && el.closest('[data-oc-nulta]')) return;
                    const role = el.getAttribute('data-oc-jc-role') || el.getAttribute('data-oc-predmer-kind') || '';
                    // Nikad ne upisuj jediničnu u kolonu ukupno.
                    if (role === 'ukupno' || el.getAttribute('data-oc-predmer-kind') === 'ukupno') return;
                    let val = null;
                    if (role === 'cena_rad') {
                        if (hasRad) val = radVal;
                        else if (slot === 'rad' && row.cena != null) val = row.cena;
                        else return;
                    } else if (role === 'cena_materijal') {
                        if (hasMat) val = matVal;
                        else if (slot === 'materijal' && row.cena != null) val = row.cena;
                        else return;
                    } else if (role === 'cena' || role === '') {
                        if (row.cena === null || row.cena === undefined || row.cena === '') return;
                        val = row.cena;
                    } else {
                        return;
                    }
                    el.textContent = fmtMoney(val);
                    el.setAttribute('data-oc-original', fmtMoney(val));
                    el.classList.add('fw-semibold');
                    const td = el.closest('td');
                    if (td) td.classList.remove('oc-cell-has-izmena');
                });
                if (row.ukupno !== null && row.ukupno !== undefined) {
                    tr.querySelectorAll('.js-oc-cell-value[data-oc-predmer-kind="ukupno"]').forEach(function (el) {
                        const role = el.getAttribute('data-oc-jc-role') || '';
                        if (role === 'cena' || role === 'cena_rad' || role === 'cena_materijal') return;
                        el.textContent = fmtMoney(row.ukupno);
                        el.setAttribute('data-oc-original', fmtMoney(row.ukupno));
                    });
                    tr.setAttribute('data-ukupno-marza', String(row.ukupno));
                    tr.setAttribute('data-composed-ukupno', String(row.ukupno));
                }
                if (row.fi_split && row.fi_split.rad && row.fi_split.mat) {
                    tr.setAttribute('data-fi-split', JSON.stringify(row.fi_split));
                    const rawSum = Number(row.fi_split.rad.unit) + Number(row.fi_split.mat.unit);
                    if (Number.isFinite(rawSum) && rawSum > 0) {
                        tr.setAttribute('data-offer-unit', String(Math.round(rawSum * 1e6) / 1e6));
                    }
                } else {
                    tr.removeAttribute('data-fi-split');
                }
                if (row.cena !== null && row.cena !== undefined && row.cena !== '') {
                    tr.setAttribute('data-composed-cena', String(row.cena));
                    const m = Number(data && data.margin_percent != null ? data.margin_percent : '');
                    if (Number.isFinite(m) && !(row.fi_split && row.fi_split.rad && row.fi_split.mat)) {
                        const unit = Number(row.cena) / (1 + (m / 100));
                        if (Number.isFinite(unit) && unit > 0) {
                            tr.setAttribute('data-offer-unit', String(Math.round(unit * 1e6) / 1e6));
                        }
                        tr.setAttribute('data-applied-fi', String(m));
                    }
                }
                if (typeof window.ocPaintFiBadges === 'function') {
                    const mPaint = Number(data && data.margin_percent != null ? data.margin_percent : '');
                    window.ocPaintFiBadges(tr, Number.isFinite(mPaint) ? mPaint : null);
                }
                if (slot === 'rad') {
                    tr.setAttribute('data-selected-rad', bidId);
                    tr.setAttribute('data-selected-bid', '');
                    if (tr.getAttribute('data-selected-mat') === bidId) tr.setAttribute('data-selected-mat', '');
                } else if (slot === 'materijal') {
                    tr.setAttribute('data-selected-mat', bidId);
                    tr.setAttribute('data-selected-bid', '');
                    if (tr.getAttribute('data-selected-rad') === bidId) tr.setAttribute('data-selected-rad', '');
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

    function stampHeaderLabel(el) {
        if (!el) return '';
        const fromAttr = String(el.getAttribute('data-oc-header') || '').trim();
        if (fromAttr !== '') return fromAttr;
        const clone = el.cloneNode(true);
        clone.querySelectorAll('button, .btn, .badge, .js-oc-copy-col').forEach(function (n) { n.remove(); });
        return String(clone.textContent || '').replace(/\s+/g, ' ').trim();
    }

    function stampDefaultJcLabel(role) {
        if (role === 'cena_rad') return 'JC rad';
        if (role === 'cena_materijal') return 'JC materijal';
        return 'Jedinična cena';
    }

    function stampIdentityHeaders() {
        let sifra = 'Šifra';
        let opis = 'Opis';
        const sifraTh = grid.querySelector('thead th[data-oc-field="sifra"], thead th[data-oc-field="redni_broj"]');
        if (sifraTh) {
            const label = stampHeaderLabel(sifraTh);
            if (label !== '') sifra = label;
        }
        const offerOpisTh = stampBidId
            ? grid.querySelector('thead th[data-bid-col="' + stampBidId + '"][data-bid-kind="opis"]')
            : null;
        if (offerOpisTh) {
            const label = stampHeaderLabel(offerOpisTh);
            if (label !== '') opis = label;
        } else {
            const predmerOpisTh = grid.querySelector('thead th[data-oc-field="opis"]');
            if (predmerOpisTh) {
                const label = stampHeaderLabel(predmerOpisTh);
                if (label !== '') opis = label;
            }
        }
        return { sifra: sifra, opis: opis };
    }

    function stampOfferJcColumns(bidId) {
        const id = String(bidId || '');
        const out = [];
        const seen = new Set();
        const push = function (role, label) {
            const key = role || 'cena';
            if (seen.has(key)) return;
            seen.add(key);
            const text = String(label || '').trim();
            out.push({ role: key, label: text !== '' ? text : stampDefaultJcLabel(key) });
        };
        if (id !== '') {
            grid.querySelectorAll('thead th[data-bid-col="' + id + '"]').forEach(function (th) {
                const kind = th.getAttribute('data-bid-kind') || '';
                if (kind !== 'cena' && kind !== 'cena_rad' && kind !== 'cena_materijal') return;
                push(kind, stampHeaderLabel(th));
            });
            if (out.length === 0) {
                grid.querySelectorAll('td[data-bid-kind="cena"][data-bid-col="' + id + '"]').forEach(function (td) {
                    const role = td.getAttribute('data-oc-jc-role') || 'cena';
                    if (seen.has(role)) return;
                    const colIdx = td.getAttribute('data-oc-predmer-col');
                    let label = '';
                    if (colIdx !== null && colIdx !== '') {
                        const predmerTh = grid.querySelector('thead th[data-oc-predmer-col="' + colIdx + '"]');
                        label = stampHeaderLabel(predmerTh);
                    }
                    if (label === '') {
                        const roleTh = grid.querySelector('thead th[data-oc-jc-role="' + role + '"]');
                        label = stampHeaderLabel(roleTh);
                    }
                    push(role, label);
                });
            }
        }
        if (out.length === 0) {
            push('cena', 'Jedinična ponude');
        }
        return out;
    }

    function stampPrimaryUnit(row) {
        if (!row) return null;
        if (row.cena !== null && row.cena !== undefined) return row.cena;
        const prices = row.prices || {};
        if (prices.cena !== null && prices.cena !== undefined) return prices.cena;
        const rad = prices.cena_rad;
        const mat = prices.cena_materijal;
        if (rad !== null && rad !== undefined && mat !== null && mat !== undefined) {
            return Math.round((Number(rad) + Number(mat)) * 1e6) / 1e6;
        }
        if (rad !== null && rad !== undefined) return rad;
        if (mat !== null && mat !== undefined) return mat;
        const keys = Object.keys(prices);
        for (let i = 0; i < keys.length; i++) {
            if (prices[keys[i]] !== null && prices[keys[i]] !== undefined) return prices[keys[i]];
        }
        return null;
    }

    function stampShortOpis(text, maxLen) {
        const limit = maxLen || 72;
        let t = String(text || '').replace(/\s+/g, ' ').trim();
        if (t === '' || t === '—' || t === '-' || t.toLowerCase() === 'isto') return '';
        if (t.length <= limit) return t;
        return t.slice(0, Math.max(1, limit - 1)).trimEnd() + '…';
    }

    function stampRowOpis(tr) {
        if (!tr) return { short: '', full: '' };
        let full = String(tr.getAttribute('data-oc-opis') || '').replace(/\s+/g, ' ').trim();
        if (full === '') {
            const fieldTd = tr.querySelector('td[data-oc-field="opis"] .js-oc-cell-value, td[data-oc-field="opis"]');
            if (fieldTd) full = String(fieldTd.textContent || '').replace(/\s+/g, ' ').trim();
        }
        if (full === '') {
            const opisTh = grid.querySelector('thead th[data-oc-field="opis"]');
            const col = opisTh ? opisTh.getAttribute('data-oc-predmer-col') : null;
            if (col !== null && col !== '') {
                const cell = tr.querySelector('td[data-oc-col="g-' + col + '"] .js-oc-cell-value, td[data-oc-col="g-' + col + '"]');
                if (cell) full = String(cell.textContent || '').replace(/\s+/g, ' ').trim();
            }
        }
        if (full === '' && stampBidId) {
            const offerOpisTh = grid.querySelector('thead th[data-bid-col="' + stampBidId + '"][data-bid-kind="opis"]');
            if (offerOpisTh) {
                const ths = Array.from(offerOpisTh.parentElement.querySelectorAll('th'));
                const idx = ths.indexOf(offerOpisTh);
                if (idx >= 0) {
                    const tds = tr.children;
                    if (tds[idx]) {
                        const raw = String(tds[idx].textContent || '').replace(/\s+/g, ' ').trim();
                        if (raw && raw.toLowerCase() !== 'isto' && raw !== '—') full = raw;
                    }
                }
            }
        }
        if (full === '') {
            const pinOpis = tr.querySelector('td.oc-pin-opis .js-oc-cell-value, td[data-oc-pin="p-2"] .js-oc-cell-value');
            if (pinOpis) full = String(pinOpis.textContent || '').replace(/\s+/g, ' ').trim();
        }
        return { short: stampShortOpis(full, 72), full: full };
    }

    function rowFromUnitCell(td, allowEmpty) {
        const tr = td.closest('tr.js-cmp-row');
        if (!tr || !rowIsOnScreen(tr)) return null;
        if (tr.getAttribute('data-van-obrade') === '1') return null;
        const lineId = tr.getAttribute('data-line-id') || '';
        if (lineId === '') return null;
        const cena = cellAmount(td);
        if (cena === null && !allowEmpty) return null;
        const role = td.getAttribute('data-oc-jc-role') || 'cena';
        const prices = {};
        prices[role] = cena;
        const opisInfo = stampRowOpis(tr);
        return {
            lineId: lineId,
            sifra: tr.getAttribute('data-oc-sifra') || '',
            opis: opisInfo.short,
            opisFull: opisInfo.full,
            cena: cena,
            prices: prices,
            kolicina: parseAmount(tr.getAttribute('data-oc-kolicina') || ''),
            td: td
        };
    }

    function lineStampedForBid(lineId, bidId) {
        const saved = pecatLinije[String(lineId)];
        return !!(saved && String(saved.bid_id) === String(bidId));
    }

    function paintStampedOfferCells() {
        grid.querySelectorAll('tr.js-cmp-row').forEach(function (tr) {
            const saved = pecatLinije[String(tr.getAttribute('data-line-id') || '')];
            const stampedBidId = saved ? String(saved.bid_id) : '';
            tr.querySelectorAll('td[data-bid-kind="cena"][data-bid-col]').forEach(function (td) {
                td.classList.toggle('oc-stamp-applied', stampedBidId !== '' && td.getAttribute('data-bid-col') === stampedBidId);
            });
        });
    }

    function unitCells(bidId, onlyMarked, onlyPriced) {
        const id = String(bidId);
        const selector = (onlyMarked ? 'td.oc-stamp-sel' : 'td') + '[data-bid-kind="cena"][data-bid-col="' + id + '"]';
        const byLine = new Map();
        grid.querySelectorAll(selector).forEach(function (td) {
            if (!isStampTarget(td)) return;
            const tr = td.closest('tr.js-cmp-row');
            const lineId = tr.getAttribute('data-line-id') || '';
            if (lineId === '') return;
            const cena = cellAmount(td);
            if (cena === null && onlyPriced) return;
            const role = td.getAttribute('data-oc-jc-role') || 'cena';
            let row = byLine.get(lineId);
            if (!row) {
                const opisInfo = stampRowOpis(tr);
                row = {
                    lineId: lineId,
                    sifra: tr.getAttribute('data-oc-sifra') || '',
                    opis: opisInfo.short,
                    opisFull: opisInfo.full,
                    cena: null,
                    prices: {},
                    kolicina: parseAmount(tr.getAttribute('data-oc-kolicina') || ''),
                    td: td
                };
                byLine.set(lineId, row);
            }
            if (cena !== null) {
                row.prices[role] = cena;
                if (role === 'cena' || row.cena === null) row.cena = cena;
            } else if (!onlyPriced && row.prices[role] === undefined) {
                row.prices[role] = null;
            }
            row.td = td;
        });
        const out = Array.from(byLine.values());
        out.forEach(function (row) {
            if (row.cena === null) row.cena = stampPrimaryUnit(row);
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
    let stampSession = 0;
    let stampConfirmed = false;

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
        let text = 'Pečat za ' + (stampLabel || 'ponudu') + ' · ' + n + ' ' + stampCountWord(n);
        if (typeof window.ocGridHasMoreRows === 'function' && window.ocGridHasMoreRows()) {
            text += ' · skroluj za još redova (sheet nije ceo učitan)';
        }
        stampBarLabel.textContent = text;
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

    function clearStampSelection() {
        clearStampSelectionOnly();
        stampAnchor = null;
    }

    /** Resolve unit-price td even if markStampTargets has not painted the class yet. */
    function resolveStampUnitTd(fromEl) {
        if (!stampBidId || !fromEl || !fromEl.closest) return null;
        const td = fromEl.closest('td[data-bid-kind="cena"]');
        if (!td || !grid.contains(td)) return null;
        if (String(td.getAttribute('data-bid-col') || '') !== String(stampBidId)) return null;
        const tr = td.closest('tr.js-cmp-row');
        if (!tr || !rowIsOnScreen(tr)) return null;
        if (!isStampTarget(td)) return null;
        td.classList.add('oc-stamp-target');
        return td;
    }

    function stampTargetsOnScreen() {
        return Array.from(grid.querySelectorAll('td[data-bid-kind="cena"][data-bid-col]')).filter(function (td) {
            return isStampTarget(td);
        });
    }

    function isStampTarget(td) {
        if (!td || td.getAttribute('data-bid-col') !== stampBidId) return false;
        const tr = td.closest('tr.js-cmp-row');
        if (!rowIsOnScreen(tr) || tr.getAttribute('data-in-predmer') === '0') return false;
        if (tr.getAttribute('data-van-obrade') === '1') return false;
        return true;
    }

    function markStampTargets() {
        if (!stampBidId) return;
        paintStampedOfferCells();
        grid.querySelectorAll('td[data-bid-kind="cena"][data-bid-col="' + stampBidId + '"]').forEach(function (td) {
            const isTarget = isStampTarget(td);
            td.classList.toggle('oc-stamp-target', isTarget);
            if (!isTarget) td.classList.remove('oc-stamp-sel');
        });
    }

    paintStampedOfferCells();

    function endStampMode() {
        stampSession += 1;
        clearStampMarks();
        grid.classList.remove('oc-stamp-mode');
        if (stampBar) stampBar.classList.add('d-none');
        if (copyBtn) {
            copyBtn.disabled = false;
            copyBtn.removeAttribute('title');
        }
    }

    function captureStampView() {
        const first = (stampRows && stampRows[0]) || null;
        return {
            lineId: first ? String(first.lineId || '') : '',
            gridScrollTop: grid.scrollTop || 0,
            gridScrollLeft: grid.scrollLeft || 0,
            winScrollX: window.scrollX || window.pageXOffset || 0,
            winScrollY: window.scrollY || window.pageYOffset || 0
        };
    }

    function restoreStampView(pos) {
        if (!pos) return;
        const apply = function () {
            window.scrollTo(pos.winScrollX, pos.winScrollY);
            grid.scrollTop = pos.gridScrollTop;
            grid.scrollLeft = pos.gridScrollLeft;
            if (!pos.lineId) return;
            const tr = grid.querySelector('tr.js-cmp-row[data-line-id="' + String(pos.lineId).replace(/"/g, '') + '"]');
            if (!tr) return;
            tr.scrollIntoView({ block: 'center', inline: 'nearest', behavior: 'auto' });
            tr.classList.add('table-warning');
            setTimeout(function () { tr.classList.remove('table-warning'); }, 1800);
        };
        // Posle zatvaranja modala / paint formula — sačekaj layout.
        requestAnimationFrame(function () {
            requestAnimationFrame(apply);
            setTimeout(apply, 80);
            setTimeout(apply, 250);
        });
    }

    /** Excel-like: click = one cell; Ctrl/Cmd = toggle; Shift = range from anchor. */
    function applyStampClick(td, e) {
        td.classList.add('oc-stamp-target');
        const targets = stampTargetsOnScreen();
        let index = targets.indexOf(td);
        if (index < 0) {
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

    async function startStampMode(btn) {
        if (grid.classList.contains('oc-copy-mode')) return;
        const nextId = btn.getAttribute('data-bid-id') || '';
        if (nextId === '') return;
        const session = stampSession;
        stampConfirmed = false;
        clearStampMarks();
        stampBidId = nextId;
        stampBidRucna = btn.getAttribute('data-bid-rucna') === '1';
        stampLabel = btn.getAttribute('data-bid-label') || 'ponuda';
        // Mark targets before mode class so the first click has something to hit.
        markStampTargets();
        grid.classList.add('oc-stamp-mode');
        markStampTargets();
        if (stampBar) stampBar.classList.remove('d-none');
        if (copyBtn) {
            copyBtn.disabled = true;
            copyBtn.title = 'Prvo otkaži pečat.';
        }
        paintStampBar();
        // Ne učitavaj ceo sheet ovde — rows_all + Excel HTML zakuca browser.
        // Selekcija radi na učitanim redovima; skrol dopunjuje. „Sve jedinične“ učitava ostatak.
        if (session !== stampSession || !grid.classList.contains('oc-stamp-mode')) return;
        markStampTargets();
        if (stampBar) stampBar.classList.remove('d-none');
        paintStampBar();
        if (stampBar) stampBar.scrollIntoView({ block: 'nearest' });
    }

    window.ocRefreshStampTargets = function () {
        if (!grid.classList.contains('oc-stamp-mode') || !stampBidId) return;
        paintStampedOfferCells();
        markStampTargets();
        paintStampBar();
    };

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

    function paintStampHead() {
        if (!stampHead) return;
        stampIdHeaders = stampIdentityHeaders();
        stampJcCols = stampOfferJcColumns(stampBidId);
        stampHead.replaceChildren();
        const appendTh = function (label, endAlign) {
            const th = document.createElement('th');
            if (endAlign) th.className = 'text-end';
            th.textContent = label;
            stampHead.appendChild(th);
        };
        appendTh(stampIdHeaders.sifra || 'Šifra', false);
        const opisTh = document.createElement('th');
        opisTh.textContent = stampIdHeaders.opis || 'Opis';
        opisTh.style.minWidth = '12rem';
        opisTh.style.maxWidth = '18rem';
        stampHead.appendChild(opisTh);
        stampJcCols.forEach(function (col) {
            appendTh(col.label, true);
        });
        stampJcCols.forEach(function (col) {
            appendTh('Izlazna · ' + col.label, true);
        });
    }

    function paintRows() {
        paintStampHead();
        rowsBody.replaceChildren();
        const margin = parseAmount(marginInput.value);
        const factor = margin === null ? null : (1 + margin / 100);
        const jcCols = stampJcCols.length ? stampJcCols : [{ role: 'cena', label: 'Jedinična ponude' }];
        stampRows.forEach(function (row) {
            const tr = document.createElement('tr');
            const prices = row.prices || {};
            const appendTd = function (text, endAlign, opts) {
                const td = document.createElement('td');
                if (endAlign) td.className = 'text-end';
                td.textContent = text;
                if (opts && opts.title) td.title = opts.title;
                if (opts && opts.minWidth) td.style.minWidth = opts.minWidth;
                if (opts && opts.maxWidth) {
                    td.style.maxWidth = opts.maxWidth;
                    td.style.whiteSpace = 'normal';
                    td.style.wordBreak = 'break-word';
                }
                tr.appendChild(td);
            };
            appendTd(row.sifra || '—', false);
            const opisShort = row.opis || stampShortOpis(row.opisFull || '', 72) || '—';
            const opisFull = row.opisFull || row.opis || '';
            appendTd(opisShort, false, {
                title: opisFull,
                minWidth: '12rem',
                maxWidth: '18rem'
            });
            jcCols.forEach(function (col) {
                const unit = prices[col.role];
                const value = (unit !== null && unit !== undefined)
                    ? unit
                    : (jcCols.length === 1 ? row.cena : null);
                appendTd(fmtMoney(value), true);
            });
            jcCols.forEach(function (col) {
                const unit = prices[col.role];
                const value = (unit !== null && unit !== undefined)
                    ? unit
                    : (jcCols.length === 1 ? row.cena : null);
                const margined = (value !== null && factor !== null) ? Math.round(value * factor * 100) / 100 : null;
                appendTd(fmtMoney(margined), true);
            });
            rowsBody.appendChild(tr);
        });
        const pricedCount = stampRows.filter(function (row) { return stampPrimaryUnit(row) !== null; }).length;
        saveBtn.disabled = pricedCount === 0 || margin === null;
        if (emptyEl) emptyEl.classList.toggle('d-none', pricedCount > 0);
    }

    async function openStampReview(useAll) {
        const session = stampSession;
        if (titleEl) titleEl.textContent = stampLabel || 'ponuda';
        // Pun load samo za „Sve jedinične“. Selektovani pečat koristi već učitane redove.
        if (useAll && typeof window.ocEnsureAllGridRows === 'function' && window.ocGridHasMoreRows && window.ocGridHasMoreRows()) {
            try {
                await window.ocEnsureAllGridRows('Učitavam redove za pečat…');
            } catch (err) { /* ignore */ }
        }
        if (session !== stampSession || !grid.classList.contains('oc-stamp-mode')) return;
        markStampTargets();
        stampIdHeaders = stampIdentityHeaders();
        stampJcCols = stampOfferJcColumns(stampBidId);
        const pickedRows = useAll ? unitCells(stampBidId, false, true) : unitCells(stampBidId, true, false);
        const restampedCount = pickedRows.filter(function (row) { return lineStampedForBid(row.lineId, stampBidId); }).length;
        stampRows = pickedRows;
        const markedCount = stampMarkCount();
        if (stampAllBox) stampAllBox.classList.toggle('d-none', useAll || pickedRows.length > 0);
        if (!useAll) {
            const defined = grid.getAttribute('data-margin-defined') === '1';
            const earlierMargin = lastMarginForBid(stampBidId);
            marginInput.value = earlierMargin !== '' ? earlierMargin : (defined ? (grid.getAttribute('data-margin-percent') || '') : '');
        }
        showNote(errorEl, pickedRows.length === 0 && (markedCount > 0 || useAll)
            ? 'Označene jedinične cene nisu pronađene za ovu ponudu.'
            : '');
        showNote(okEl, '');
        showNote(restoredEl, '');
        paintRows();
        if (restampedCount > 0) {
            showNote(restoredEl, 'Uključeno ' + restampedCount + ' već pečatiranih — novi FI % će ih prepisati.');
        }
        paintHistory(stampBidId);
    }

    function refreshStampReview(useAll) {
        openStampReview(useAll).catch(function (error) {
            console.error('Pregled pečata nije učitan.', error);
            const detail = error instanceof Error ? error.message : String(error || '');
            showNote(errorEl, detail !== ''
                ? 'Vrednosti za potvrdu pečata nisu učitane: ' + detail
                : 'Vrednosti za potvrdu pečata nisu učitane.');
        });
    }

    grid.addEventListener('click', function (e) {
        const btn = e.target.closest('.js-oc-stamp');
        if (!btn || !grid.contains(btn)) return;
        e.preventDefault();
        e.stopPropagation();
        startStampMode(btn);
    }, true);
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.js-oc-stamp');
        if (!btn || grid.contains(btn)) return;
        e.preventDefault();
        e.stopPropagation();
        startStampMode(btn);
    });

    // Capture kao „Selektuj ćelije”: na mousedown označi JC; blokiraj pick/dblclick.
    // Ne stavljati document capture stopPropagation — gasi event pre ovog handlera.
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
    if (modalEl) {
        modalEl.addEventListener('hidden.bs.modal', function () {
            if (!stampConfirmed) return;
            stampConfirmed = false;
            endStampMode();
        });
    }
    if (stampReviewBtn) stampReviewBtn.addEventListener('click', function () { refreshStampReview(false); });
    if (stampAllBtn) stampAllBtn.addEventListener('click', function () { refreshStampReview(true); });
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
        const pricedRows = stampRows.filter(function (row) { return stampPrimaryUnit(row) !== null; });
        showNote(errorEl, '');
        showNote(okEl, '');
        if (pricedRows.length === 0) {
            showNote(errorEl, 'Nema jediničnih cena za pečat.');
            return;
        }
        if (url === '' || stampBidId === '' || margin === null) {
            showNote(errorEl, 'Unesi procenat.');
            return;
        }
        saveBtn.disabled = true;
        let stampSaved = false;
        const viewPos = captureStampView();
        const stampedLineIds = stampRows.map(function (row) { return String(row.lineId); });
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
            body: JSON.stringify((function () {
                const units = {};
                stampRows.forEach(function (row) {
                    const unit = stampPrimaryUnit(row);
                    if (unit === null || unit === undefined) return;
                    units[String(row.lineId)] = Number(unit);
                });
                return {
                    bid_id: Number(stampBidId),
                    margin_percent: margin,
                    line_ids: stampRows.map(function (row) { return Number(row.lineId); }),
                    units: units
                };
            })())
        }).then(function (res) {
            return res.json().then(function (data) { return { ok: res.ok, data: data }; });
        }).then(async function (out) {
            if (!out.ok) {
                const msg = (out.data && (out.data.message || (out.data.errors && Object.values(out.data.errors)[0] && Object.values(out.data.errors)[0][0]))) || 'Pečat nije sačuvan.';
                showNote(errorEl, msg);
                paintRows();
                saveBtn.disabled = false;
                return;
            }
            const saved = out.data || {};
            stampSaved = true;
            stampConfirmed = true;
            const okMessage = saved.message || ('Preimenovano ' + (saved.count || 0) + ' cena.');
            showNote(okEl, okMessage);
            // UX pravilo: uspeh → poruka ≥1,5 s → uvek zatvori modal (ne čekaj formule/paint).
            const closePromise = new Promise(function (resolve) { setTimeout(resolve, 1500); });
            let formulasRefreshed = true;

            const paintPromise = (async function () {
                try {
                    if (saved.istorija) {
                        pecatHistory.unshift(saved.istorija);
                        window.ocPecatHistory = pecatHistory;
                    }
                    (saved.predmer || []).forEach(function (row) {
                        pecatLinije[String(row.line_id)] = {
                            bid_id: Number(stampBidId),
                            margin_percent: margin,
                            unit: row.cena != null && margin !== null
                                ? (Number(row.cena) / (1 + margin / 100))
                                : null,
                            cena: row.cena,
                            ukupno: row.ukupno,
                            cena_rad: row.cena_rad != null ? row.cena_rad : null,
                            cena_materijal: row.cena_materijal != null ? row.cena_materijal : null,
                            slot: row.slot || null
                        };
                    });
                    window.ocPecatLinije = pecatLinije;
                    paintStampedPredmer(saved);
                    if (Array.isArray(saved.formula_cells) && saved.formula_cells.length
                        && typeof window.ocPaintFormulaCells === 'function') {
                        window.ocPaintFormulaCells(saved.formula_cells);
                    }
                    if (saved.formula_pending && typeof window.ocScheduleFormulaRefresh === 'function') {
                        try {
                            formulasRefreshed = await Promise.race([
                                window.ocScheduleFormulaRefresh({ soft: true, label: 'Formule…' }),
                                new Promise(function (resolve) { setTimeout(function () { resolve(false); }, 8000); })
                            ]);
                        } catch (err) {
                            formulasRefreshed = false;
                        }
                    }
                    paintStampedPredmer(saved);
                    paintStampedOfferCells();
                    paintHistory(stampBidId);
                    document.querySelectorAll('.js-oc-stamp[data-bid-id="' + stampBidId + '"] .oc-stamp-svg').forEach(function (icon) {
                        icon.classList.add('is-solid');
                    });
                    document.querySelectorAll('.js-oc-stamp[data-bid-id="' + stampBidId + '"]').forEach(function (btn) {
                        btn.title = 'Pečatirano — pregled izbora i procenat izlazne jedinične';
                    });
                    if (typeof window.ocRestoreSelectedUnitPrices === 'function') {
                        stampedLineIds.forEach(function (id) {
                            const tr = grid.querySelector('tr.js-cmp-row[data-line-id="' + String(id).replace(/"/g, '') + '"]');
                            if (tr) window.ocRestoreSelectedUnitPrices(tr);
                        });
                    }
                    if (typeof window.ocRecalcRowUkupnoFromQty === 'function') {
                        (saved.predmer || []).forEach(function (row) {
                            const unit = Number(row.cena);
                            if (!Number.isFinite(unit)) return;
                            grid.querySelectorAll('tr.js-cmp-row[data-line-id="' + row.line_id + '"]').forEach(function (tr) {
                                let qtyN = parseAmount(tr.getAttribute('data-oc-kolicina') || '');
                                if (qtyN === null) {
                                    const kolEl = tr.querySelector('[data-oc-predmer-kind="kolicina"]');
                                    qtyN = parseAmount(kolEl ? kolEl.textContent : '');
                                }
                                if (qtyN === null) return;
                                window.ocRecalcRowUkupnoFromQty(tr, qtyN, unit, true);
                            });
                        });
                    }
                } catch (err) {
                    formulasRefreshed = false;
                }
            })();

            await closePromise;
            endStampMode();
            if (window.bootstrap && modalEl) {
                window.bootstrap.Modal.getOrCreateInstance(modalEl).hide();
            }
            saveBtn.disabled = false;
            restoreStampView(viewPos);
            paintPromise.finally(function () {
                if (!formulasRefreshed && typeof window.ocFlashAutosave === 'function') {
                    window.ocFlashAutosave('Pečat sačuvan — Excel formule nisu uspele');
                } else if (typeof window.ocFlashAutosave === 'function') {
                    window.ocFlashAutosave('Pečat sačuvan');
                }
            });
        }).catch(function () {
            showNote(errorEl, stampSaved
                ? 'Pečat je sačuvan, ali završetak obrade nije uspeo.'
                : 'Pečat nije sačuvan.');
            paintRows();
            if (stampSaved) {
                endStampMode();
                if (window.bootstrap && modalEl) {
                    window.bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                }
                restoreStampView(viewPos);
            }
            saveBtn.disabled = false;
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
            if (!value) return;
            const predmerKind = value.getAttribute('data-oc-predmer-kind')
                || value.getAttribute('data-oc-jc-role')
                || '';
            const isPredmerJc = predmerKind === 'cena'
                || predmerKind === 'cena_rad'
                || predmerKind === 'cena_materijal';
            // Unit price: only paint when linker sends selected_unit (FI-margined pick).
            if (isPredmerJc && !cell.selected_unit) return;
            const current = (value.textContent || '').replace(/\u00a0/g, ' ').replace(/\s+/g, ' ').trim();
            const parts = current.split(' ');
            const spacedCode = parts.length > 1 && parts.every(function (part) { return /^\d{1,4}$/.test(part); })
                && parts.slice(1).some(function (part) { return part.length !== 3; });
            if (spacedCode) return;
            const next = asNumber(cell.formatted);
            const previous = asNumber(current);
            // Ne briši postojeću jediničnu praznim / nula rezultatom formule.
            if ((cell.formatted === '' || cell.formatted === '—' || next === 0)
                && previous !== null && Math.abs(previous) >= 0.0000001
                && isPredmerJc) {
                return;
            }
            if (next === 0 && previous !== null && Math.abs(previous) >= 0.0000001 && isPredmerJc) return;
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
    const grid = document.getElementById('oc-cmp-scroll');
    const loading = document.getElementById('oc-grid-loading');
    const loadRecapBtn = document.getElementById('oc-load-recap');
    const sentinel = document.getElementById('oc-rows-sentinel');
    if (!sheetView || !grid) return;
    const initialSheet = sheetView.value || '';
    let currentSheet = initialSheet;
    let includeRecap = (grid.getAttribute('data-include-recap') === '1')
        || (new URL(window.location.href).searchParams.get('include_recap') === '1');
    let rowsOffset = Number(grid.getAttribute('data-rows-offset') || 0) || 0;
    const fullLoadMax = Number(grid.getAttribute('data-full-load-max') || 1000) || 1000;
    let rowsLimit = Number(grid.getAttribute('data-rows-limit') || 200) || 200;
    let rowsTotal = Number(grid.getAttribute('data-rows-total') || 0) || 0;
    let hasMore = grid.getAttribute('data-has-more') === '1';
    let loadingMore = false;

    function setRecapUi(on) {
        includeRecap = !!on;
        grid.setAttribute('data-include-recap', includeRecap ? '1' : '0');
        if (!loadRecapBtn) return;
        loadRecapBtn.setAttribute('data-include-recap', includeRecap ? '1' : '0');
        const label = loadRecapBtn.querySelector('[data-oc-recap-label]');
        if (label) label.textContent = includeRecap ? '2. Osveži rekapitulaciju' : '2. Učitaj rekapitulaciju';
    }

    function setPagingUi(data) {
        rowsOffset = Number(data.rows_offset || 0) || 0;
        rowsLimit = Number(data.rows_limit || rowsLimit) || rowsLimit;
        rowsTotal = Number(data.rows_total || 0) || 0;
        hasMore = !!data.has_more;
        grid.setAttribute('data-rows-offset', String(rowsOffset));
        grid.setAttribute('data-rows-limit', String(rowsLimit));
        grid.setAttribute('data-rows-total', String(rowsTotal));
        grid.setAttribute('data-has-more', hasMore ? '1' : '0');
        if (sentinel) {
            sentinel.classList.toggle('d-none', !hasMore);
            sentinel.textContent = hasMore
                ? ('Veliki sheet — skroluj za još redova… (' + Math.min(rowsOffset + rowsLimit, rowsTotal) + '/' + rowsTotal + ')')
                : '';
        }
    }

    function applyFragmentMeta(data) {
        sheetView.value = data.sheet || sheetView.value;
        currentSheet = sheetView.value;
        setRecapUi(!!data.include_recap || includeRecap);
        setPagingUi(data);
        const filterCounts = {
            all: data.line_count !== undefined ? data.line_count : (data.counts && data.counts.total),
            unique_b: data.counts && data.counts.unique_b !== undefined ? data.counts.unique_b : 0,
            unique_a: data.counts && data.counts.unique_a !== undefined ? data.counts.unique_a : 0,
            fali_materijal: data.missing_materijal_count || 0
        };
        document.querySelectorAll('#cmp-filters [data-cmp-filter]').forEach(function (button) {
            const kind = button.getAttribute('data-cmp-filter');
            const label = button.getAttribute('data-cmp-label');
            if (label && Object.prototype.hasOwnProperty.call(filterCounts, kind) && filterCounts[kind] !== undefined) {
                button.textContent = label + ' (' + filterCounts[kind] + ')';
            }
        });
        const diffLinesFragment = grid.querySelector('.oc-bid-diff-lines-fragment');
        const diffLines = document.getElementById('oc-bid-diff-lines');
        if (diffLinesFragment && diffLines) {
            diffLines.textContent = diffLinesFragment.textContent || '{}';
        }
        if (window.ocRecountFileFill) window.ocRecountFileFill();
        const activeFilter = document.querySelector('#cmp-filters [data-cmp-filter].btn-dark');
        if (activeFilter) activeFilter.click();
        const findCount = document.getElementById('oc-find-count');
        if (findCount) findCount.textContent = '';
        if (window.ocPinIdentityColumns) requestAnimationFrame(window.ocPinIdentityColumns);
        if (window.ocUpdateScrollBtns) requestAnimationFrame(window.ocUpdateScrollBtns);
    }

    function appendRowsFromHtml(html) {
        const parsed = new DOMParser().parseFromString(html, 'text/html');
        const liveTables = grid.querySelectorAll('.js-cmp-table tbody');
        const fragTables = parsed.querySelectorAll('.js-cmp-table tbody');
        fragTables.forEach(function (srcBody, index) {
            const dest = liveTables[index];
            if (!dest) return;
            Array.from(srcBody.querySelectorAll('tr')).forEach(function (tr) {
                dest.appendChild(document.importNode(tr, true));
            });
        });
        const liveRecap = grid.querySelectorAll('.oc-recap tbody');
        const fragRecap = parsed.querySelectorAll('.oc-recap tbody');
        fragRecap.forEach(function (srcBody, index) {
            const dest = liveRecap[index];
            if (!dest) return;
            Array.from(srcBody.querySelectorAll('tr')).forEach(function (tr) {
                dest.appendChild(document.importNode(tr, true));
            });
        });
    }

    async function fetchGrid(url, opts) {
        opts = opts || {};
        const controller = new AbortController();
        const timeoutMs = opts.timeoutMs || 90000;
        const timer = setTimeout(function () { controller.abort(); }, timeoutMs);
        let response;
        try {
            response = await fetch(url.toString(), {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin',
                signal: controller.signal
            });
        } catch (err) {
            clearTimeout(timer);
            if (err && err.name === 'AbortError') {
                throw new Error('Učitavanje je predugo trajalo (preko ' + Math.round(timeoutMs / 1000) + 's). Pokušajte ponovo — sheet se učitava u delovima.');
            }
            throw err;
        }
        clearTimeout(timer);
        if (!response.ok) {
            throw new Error('Server je vratio status ' + response.status + '.');
        }
        const data = await response.json();
        if (!data || typeof data.html !== 'string') {
            throw new Error('Odgovor servera nije ispravan.');
        }
        if (opts.append) {
            appendRowsFromHtml(data.html);
            setPagingUi({
                rows_offset: data.next_offset != null ? data.next_offset : (rowsOffset + rowsLimit),
                rows_limit: data.rows_limit || rowsLimit,
                rows_total: data.rows_total || rowsTotal,
                has_more: !!data.has_more
            });
            // Keep data-rows-offset as "already loaded count" for next page start.
            rowsOffset = Number(data.next_offset != null ? data.next_offset : (rowsOffset + rowsLimit));
            grid.setAttribute('data-rows-offset', String(rowsOffset));
            if (window.ocRecountFileFill) window.ocRecountFileFill();
            const activeFilter = document.querySelector('#cmp-filters [data-cmp-filter].btn-dark');
            if (activeFilter) activeFilter.click();
            if (window.ocPinIdentityColumns) requestAnimationFrame(window.ocPinIdentityColumns);
            if (window.ocRefreshStampTargets) window.ocRefreshStampTargets();
        } else {
            grid.innerHTML = data.html;
            applyFragmentMeta(data);
            rowsOffset = Number(data.rows_limit || rowsLimit) || rowsLimit;
            // After a fresh page (offset 0), next fetch starts at loaded count.
            if (!data.rows_append) {
                rowsOffset = Number(data.rows_limit || rowsLimit) || rowsLimit;
                grid.setAttribute('data-rows-offset', String(data.has_more ? rowsOffset : Number(data.rows_total || rowsOffset)));
                setPagingUi({
                    rows_offset: data.has_more ? rowsOffset : Number(data.rows_total || 0),
                    rows_limit: data.rows_limit || rowsLimit,
                    rows_total: data.rows_total || 0,
                    has_more: !!data.has_more
                });
            }
            if (window.ocRefreshStampTargets) window.ocRefreshStampTargets();
        }
        return data;
    }

    async function loadSheet(value, updateHistory, forceIncludeRecap) {
        const url = new URL(window.location.href);
        url.searchParams.set('prikaz', '1');
        url.searchParams.delete('sheets[]');
        url.searchParams.append('sheets[]', value);
        url.searchParams.set('grid_fragment', '1');
        // Let the server load the whole sheet under ~1000 rows (no forced paging).
        url.searchParams.delete('rows_offset');
        url.searchParams.delete('rows_limit');
        url.searchParams.delete('rows_append');
        url.searchParams.delete('rows_all');
        const wantRecap = forceIncludeRecap === true ? true : (forceIncludeRecap === false ? false : includeRecap);
        if (wantRecap) url.searchParams.set('include_recap', '1');
        else url.searchParams.delete('include_recap');

        const missingColumnSettings = document.querySelector('#oc-postavka .alert-warning');
        if (updateHistory && missingColumnSettings
            && (missingColumnSettings.textContent || '').includes('Postavke kolona')) {
            url.searchParams.delete('grid_fragment');
            window.location.assign(url.toString());
            return;
        }

        sheetView.disabled = true;
        sheetView.setAttribute('aria-busy', 'true');
        grid.setAttribute('aria-busy', 'true');
        if (loadRecapBtn) loadRecapBtn.disabled = true;
        if (loading) {
            const label = loading.querySelector('.fw-semibold');
            if (label) label.textContent = 'Učitavanje sheeta (prvih redova)…';
            loading.hidden = false;
        }
        try {
            const data = await fetchGrid(url, { append: false, timeoutMs: 90000 });
            if (updateHistory) {
                url.searchParams.delete('grid_fragment');
                window.history.pushState({ gridSheet: value, includeRecap: wantRecap }, '', url.toString());
            }
            if (data && data.has_more && loading) {
                // First chunk done — hide spinner; sentinel invites scroll for the rest.
            }
        } catch (error) {
            sheetView.value = currentSheet;
            window.alert('Sheet nije učitan. ' + (error && error.message ? error.message : 'Pokušajte ponovo.'));
        } finally {
            sheetView.disabled = false;
            sheetView.removeAttribute('aria-busy');
            grid.removeAttribute('aria-busy');
            if (loadRecapBtn) loadRecapBtn.disabled = false;
            if (loading) {
                const label = loading.querySelector('.fw-semibold');
                if (label) label.textContent = 'Učitavanje sheeta…';
                loading.hidden = true;
            }
        }
    }

    async function loadMoreRows() {
        if (!hasMore || loadingMore) return;
        const value = sheetView.value || currentSheet || initialSheet;
        if (!value) return;
        loadingMore = true;
        if (sentinel) sentinel.textContent = 'Učitavam još redova…';
        const url = new URL(window.location.href);
        url.searchParams.set('prikaz', '1');
        url.searchParams.delete('sheets[]');
        url.searchParams.append('sheets[]', value);
        url.searchParams.set('grid_fragment', '1');
        url.searchParams.set('rows_append', '1');
        url.searchParams.set('rows_offset', String(rowsOffset));
        url.searchParams.set('rows_limit', String(rowsLimit || 200));
        if (includeRecap) url.searchParams.set('include_recap', '1');
        else url.searchParams.delete('include_recap');
        try {
            await fetchGrid(url, { append: true });
        } catch (error) {
            if (sentinel) sentinel.textContent = 'Neuspelo učitavanje. Skroluj ponovo.';
            window.alert('Sledeći redovi nisu učitani. ' + (error && error.message ? error.message : ''));
        } finally {
            loadingMore = false;
        }
    }

    /**
     * Filters / „sve pečat“ vide samo učitane DOM redove.
     * Učitava ostatak u chunkovima (append) — ne rows_all (to zakuca Excel HTML).
     * @returns {Promise<boolean>} true if more rows were loaded
     */
    async function ensureAllGridRows(reason) {
        if (!hasMore) return false;
        const value = sheetView.value || currentSheet || initialSheet;
        if (!value) return false;
        sheetView.disabled = true;
        grid.setAttribute('aria-busy', 'true');
        if (loading) {
            const label = loading.querySelector('.fw-semibold');
            if (label) label.textContent = reason || 'Učitavam sve redove…';
            loading.hidden = false;
        }
        let loadedAny = false;
        try {
            // Sačekaj trenutni scroll-load ako je u toku.
            let wait = 0;
            while (loadingMore && wait < 120) {
                await new Promise(function (r) { setTimeout(r, 250); });
                wait += 1;
            }
            let guard = 0;
            while (hasMore && guard < 200) {
                guard += 1;
                if (sentinel) {
                    sentinel.classList.remove('d-none');
                    sentinel.textContent = (reason || 'Učitavam redove…')
                        + ' (' + Math.min(rowsOffset, rowsTotal) + ' / ' + rowsTotal + ')';
                }
                if (loading) {
                    const label = loading.querySelector('.fw-semibold');
                    if (label) {
                        label.textContent = (reason || 'Učitavam sve redove…')
                            + ' (' + Math.min(rowsOffset, rowsTotal) + ' / ' + rowsTotal + ')';
                    }
                }
                const before = rowsOffset;
                await loadMoreRows();
                loadedAny = true;
                if (rowsOffset <= before && hasMore) {
                    // Nema napretka — prekini da ne loop-uje zauvek.
                    break;
                }
                // Dah browseru da iscrta chunk pre sledećeg.
                await new Promise(function (r) { setTimeout(r, 0); });
            }
            if (!hasMore && sentinel) {
                sentinel.classList.add('d-none');
                sentinel.textContent = '';
            }
            return loadedAny;
        } catch (error) {
            window.alert('Nije moguće učitati sve redove. ' + (error && error.message ? error.message : ''));
            return loadedAny;
        } finally {
            sheetView.disabled = false;
            grid.removeAttribute('aria-busy');
            if (loading) {
                const label = loading.querySelector('.fw-semibold');
                if (label) label.textContent = 'Učitavanje sheeta…';
                loading.hidden = true;
            }
        }
    }

    window.ocLoadSheetGrid = loadSheet;
    window.ocEnsureAllGridRows = ensureAllGridRows;
    window.ocGridHasMoreRows = function () { return !!hasMore; };

    sheetView.addEventListener('change', function () {
        const value = sheetView.value || '';
        if (value && value !== currentSheet) loadSheet(value, true);
    });
    window.addEventListener('popstate', function () {
        const url = new URL(window.location.href);
        const value = url.searchParams.get('sheets[]') || initialSheet;
        includeRecap = url.searchParams.get('include_recap') === '1';
        if (value) loadSheet(value, false);
    });
    if (loadRecapBtn) {
        loadRecapBtn.addEventListener('click', function () {
            const value = sheetView.value || currentSheet || initialSheet;
            if (!value) {
                window.alert('Izaberi sheet predmera, pa učitaj rekapitulaciju.');
                return;
            }
            loadSheet(value, true, true);
        });
    }

    grid.addEventListener('scroll', function () {
        if (!hasMore || loadingMore) return;
        if (grid.scrollTop + grid.clientHeight < grid.scrollHeight - 240) return;
        loadMoreRows();
    });
    // Initial paging label after first paint (only when sheet is huge).
    setPagingUi({
        rows_offset: hasMore ? (Number(grid.getAttribute('data-rows-limit') || 200) || 200) : rowsTotal,
        rows_limit: rowsLimit,
        rows_total: rowsTotal,
        has_more: hasMore
    });
    if (hasMore) {
        rowsOffset = Number(grid.getAttribute('data-rows-limit') || 200) || 200;
        grid.setAttribute('data-rows-offset', String(rowsOffset));
    }

    // Brzi shell: stranica je već tu — grid se dopuni AJAX fragmentom (prvih N redova).
    if (grid.getAttribute('data-oc-defer-grid') === '1') {
        const value = sheetView.value || initialSheet;
        grid.removeAttribute('data-oc-defer-grid');
        if (value) {
            loadSheet(value, false);
        } else if (loading) {
            loading.hidden = true;
        }
    }
})();
(function () {
    const grid = document.getElementById('oc-cmp-scroll');
    if (!grid) return;
    const cellNoteUrl = grid.getAttribute('data-cell-note-url') || '';
    const cellTypeUrl = grid.getAttribute('data-cell-type-url') || '';
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    function fmtPrice(n) {
        const x = Number(n);
        if (!Number.isFinite(x)) return '—';
        return x.toLocaleString('sr-RS', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function parseAmountText(raw) {
        let t = String(raw || '').replace(/\u00a0/g, '').replace(/\s/g, '');
        if (t === '' || t === '—' || t === '-') return NaN;
        if (t.indexOf(',') >= 0) t = t.replace(/\./g, '').replace(',', '.');
        else if ((t.match(/\./g) || []).length > 1) t = t.replace(/\./g, '');
        const n = Number(t);
        return Number.isFinite(n) ? n : NaN;
    }
    window.ocParseAmountText = parseAmountText;

    function amountAfterEquals(text) {
        const raw = String(text || '').trim();
        if (raw === '') return NaN;
        const eq = raw.lastIndexOf('=');
        return parseAmountText(eq >= 0 ? raw.slice(eq + 1) : raw);
    }

    function paintBidUnitAmount(tr, bidId, amount, ukupno, jcRole) {
        if (!tr || bidId === '' || bidId == null || !Number.isFinite(amount)) return;
        const id = String(bidId);
        const role = jcRole || 'cena';
        // Samo ciljana JC kolona te ponude — ne prepisuj druge JC kolone istog bida.
        let jcEl = tr.querySelector('td[data-bid-kind="cena"][data-bid-col="' + id + '"][data-oc-jc-role="' + role + '"] .js-oc-unit-amount');
        if (!jcEl && role === 'cena') {
            jcEl = tr.querySelector('td[data-bid-kind="cena"][data-bid-col="' + id + '"]:not([data-oc-jc-role]) .js-oc-unit-amount')
                || tr.querySelector('td[data-bid-kind="cena"][data-bid-col="' + id + '"][data-oc-jc-role="cena"] .js-oc-unit-amount');
        }
        if (jcEl) jcEl.textContent = fmtPrice(amount);
        let uk = Number(ukupno);
        if (!Number.isFinite(uk)) {
            const kolTd = tr.querySelector('td[data-bid-kind="kolicina"][data-bid-col="' + id + '"]');
            const qty = kolTd ? parseAmountText(kolTd.getAttribute('data-oc-qty') || '') : NaN;
            if (Number.isFinite(qty)) uk = Math.round(amount * qty * 10000) / 10000;
        }
        const ukEl = tr.querySelector('td[data-bid-kind="ukupno"][data-bid-col="' + id + '"] .js-oc-bid-ukupno');
        if (ukEl && Number.isFinite(uk)) ukEl.textContent = fmtPrice(uk);
    }

    function readFiSplit(tr) {
        if (!tr) return null;
        const raw = tr.getAttribute('data-fi-split') || '';
        if (!raw) return null;
        try {
            const data = JSON.parse(raw);
            if (!data || !data.rad || !data.mat) return null;
            const radFi = Number(data.rad.fi);
            const matFi = Number(data.mat.fi);
            if (!Number.isFinite(radFi) || !Number.isFinite(matFi)) return null;
            if (Math.abs(radFi - matFi) < 0.0001) return null;
            return data;
        } catch (e) {
            return null;
        }
    }

    /** Posle izmene količine/JC: ukupno = JC × kol; R+M = svaka JC sa svojim FI. */
    function recalcRowUkupnoFromQty(tr, qtyN, unitHint, forceUnit, extraIndexes) {
        if (!tr || !Number.isFinite(qtyN)) return null;
        tr.setAttribute('data-oc-kolicina', String(qtyN));
        let unit = Number.isFinite(unitHint) ? unitHint : NaN;
        const radId = String(tr.getAttribute('data-selected-rad') || tr.getAttribute('data-selected-rads') || '').split(',')[0] || '';
        const matId = String(tr.getAttribute('data-selected-mat') || tr.getAttribute('data-selected-mats') || '').split(',')[0] || '';
        // R+M razdvojeno: (JC rad + JC mat) sa FI. Pečat već šalje zbir sa FI.
        if (!forceUnit && radId !== '' && matId !== '' && radId !== '0' && matId !== '0') {
            const radEl = tr.querySelector('td[data-bid-kind="cena"][data-bid-col="' + radId + '"] .js-oc-pick-value, td[data-bid-kind="cena"][data-bid-id="' + radId + '"] .js-oc-pick-value');
            const matEl = tr.querySelector('td[data-bid-kind="cena"][data-bid-col="' + matId + '"] .js-oc-pick-value, td[data-bid-kind="cena"][data-bid-id="' + matId + '"] .js-oc-pick-value');
            const radU = parseAmountText(radEl ? radEl.textContent : '');
            const matU = parseAmountText(matEl ? matEl.textContent : '');
            if (Number.isFinite(radU) || Number.isFinite(matU)) {
                const split = readFiSplit(tr);
                const fiOf = function (part, fallback) {
                    const n = part ? Number(part.fi) : NaN;
                    return Number.isFinite(n) ? n : fallback;
                };
                if (split) {
                    const fiRad = fiOf(split.rad, NaN);
                    const fiMat = fiOf(split.mat, NaN);
                    const radPart = (Number.isFinite(radU) ? radU : 0) * (Number.isFinite(fiRad) ? (1 + fiRad / 100) : 1);
                    const matPart = (Number.isFinite(matU) ? matU : 0) * (Number.isFinite(fiMat) ? (1 + fiMat / 100) : 1);
                    unit = radPart + matPart;
                } else {
                    let sum = (Number.isFinite(radU) ? radU : 0) + (Number.isFinite(matU) ? matU : 0);
                    const fi = parseAmountText(tr.getAttribute('data-applied-fi') || '');
                    if (Number.isFinite(fi)) sum = sum * (1 + fi / 100);
                    unit = sum;
                }
            }
        }
        if (!Number.isFinite(unit)) {
            unit = parseAmountText(tr.getAttribute('data-composed-cena') || '');
        }
        if (!Number.isFinite(unit)) {
            unit = parseAmountText(tr.getAttribute('data-offer-unit') || '');
        }
        if (!Number.isFinite(unit)) {
            const cenaEl = tr.querySelector('[data-oc-jc-role="cena"]')
                || Array.prototype.find.call(tr.querySelectorAll('[data-oc-predmer-kind="cena"]'), function (el) {
                    const role = el.getAttribute('data-oc-jc-role') || el.getAttribute('data-oc-predmer-kind') || '';
                    return role !== 'cena_rad' && role !== 'cena_materijal';
                });
            if (cenaEl) {
                unit = parseAmountText(cenaEl.getAttribute('data-oc-original') || '');
                if (!Number.isFinite(unit)) unit = parseAmountText(cenaEl.textContent || '');
            }
        }
        if (!Number.isFinite(unit)) {
            const pick = tr.querySelector('td.oc-picked .js-oc-pick-value, td.oc-picked-rad .js-oc-pick-value, td.oc-picked-mat .js-oc-pick-value');
            if (pick) unit = parseAmountText(pick.textContent || '');
        }
        if (!Number.isFinite(unit)) {
            const oldUk = parseAmountText(tr.getAttribute('data-composed-ukupno') || tr.getAttribute('data-ukupno-marza') || '');
            const oldKol = parseAmountText(tr.getAttribute('data-oc-kolicina-prev') || '');
            if (Number.isFinite(oldUk) && Number.isFinite(oldKol) && Math.abs(oldKol) > 1e-12) {
                unit = oldUk / oldKol;
            }
        }
        const nultaJcEl = tr.querySelector('[data-oc-nulta="cena"] .js-oc-nulta-value');
        const nultaUkEl = tr.querySelector('[data-oc-nulta="ukupno"] .js-oc-nulta-ukupno');
        if (nultaJcEl || nultaUkEl) {
            let raw = parseAmountText(tr.getAttribute('data-nulta-cena') || '');
            if (!Number.isFinite(raw) && radId !== '' && matId !== '' && radId !== '0' && matId !== '0') {
                const radEl = tr.querySelector('td[data-bid-kind="cena"][data-bid-col="' + radId + '"] .js-oc-pick-value');
                const matEl = tr.querySelector('td[data-bid-kind="cena"][data-bid-col="' + matId + '"] .js-oc-pick-value');
                const radU = parseAmountText(radEl ? radEl.textContent : '');
                const matU = parseAmountText(matEl ? matEl.textContent : '');
                if (Number.isFinite(radU) || Number.isFinite(matU)) {
                    raw = (Number.isFinite(radU) ? radU : 0) + (Number.isFinite(matU) ? matU : 0);
                }
            }
            if (!Number.isFinite(raw) && Number.isFinite(unitHint)) raw = unitHint;
            if (!Number.isFinite(raw)) return null;
            const nultaUk = Math.round(raw * qtyN * 10000) / 10000;
            if (nultaJcEl) nultaJcEl.textContent = fmtPrice(raw);
            if (nultaUkEl) nultaUkEl.textContent = fmtPrice(nultaUk);
            const nultaKol = tr.querySelector('[data-oc-nulta="kolicina"]');
            if (nultaKol) nultaKol.textContent = fmtPrice(qtyN);
            tr.setAttribute('data-nulta-cena', String(raw));
            const fiNow = parseAmountText(tr.getAttribute('data-applied-fi') || '');
            const saFi = Number.isFinite(fiNow) ? raw * (1 + fiNow / 100) : raw;
            const saUk = Math.round(saFi * qtyN * 10000) / 10000;
            tr.querySelectorAll('[data-oc-predmer-kind="cena"], [data-oc-jc-role="cena"]').forEach(function (el) {
                const role = el.getAttribute('data-oc-jc-role') || el.getAttribute('data-oc-predmer-kind') || '';
                if (role === 'cena_rad' || role === 'cena_materijal') return;
                el.textContent = fmtPrice(saFi);
            });
            tr.querySelectorAll('[data-oc-predmer-kind="ukupno"]').forEach(function (el) {
                el.textContent = fmtPrice(saUk);
            });
            tr.setAttribute('data-composed-cena', String(saFi));
            tr.setAttribute('data-composed-ukupno', String(saUk));
            return saUk;
        }
        if (!Number.isFinite(unit)) return null;
        const uk = Math.round(unit * qtyN * 10000) / 10000;
        const ukText = fmtPrice(uk);
        const paintUkCol = function (col) {
            if (col === null || col === undefined || col === '') return;
            const td = tr.querySelector('td[data-oc-col="g-' + col + '"]');
            const val = td ? td.querySelector('.js-oc-cell-value') : null;
            if (!val) return;
            const kind = val.getAttribute('data-oc-predmer-kind') || '';
            if (kind === 'kolicina' || kind === 'cena' || kind === 'cena_rad' || kind === 'cena_materijal' || kind === 'jm') return;
            val.textContent = ukText;
        };
        tr.querySelectorAll('[data-oc-predmer-kind="ukupno"]').forEach(function (el) {
            el.textContent = ukText;
        });
        const block = tr.closest('.js-oc-sheet-block');
        if (block) {
            block.querySelectorAll('th[data-oc-formula="ukupno"], th[data-oc-field="ukupno"]').forEach(function (ukTh) {
                paintUkCol(ukTh.getAttribute('data-oc-predmer-col'));
            });
        }
        (extraIndexes || []).forEach(paintUkCol);
        tr.setAttribute('data-composed-ukupno', String(uk));
        tr.setAttribute('data-ukupno-marza', String(uk));
        tr.setAttribute('data-composed-cena', String(unit));
        return uk;
    }

    function saneQty(n) {
        return Number.isFinite(n) && Math.abs(n) < 1e8 ? n : NaN;
    }

    /** Izmena količine je u napomeni. Glavni broj u ćeliji ostaje original iz Excela. */
    function qtyFromNote(td) {
        if (!td) return NaN;
        const note = td.querySelector('.js-oc-cell-note-text');
        if (!note) return NaN;
        return saneQty(parseAmountText(note.textContent));
    }

    function rowQty(tr) {
        const el = tr.querySelector('[data-oc-predmer-kind="kolicina"]');
        const fromKindNote = qtyFromNote(el ? el.closest('td') : null);
        if (Number.isFinite(fromKindNote)) return fromKindNote;
        const pinned = tr.querySelector('.js-oc-cell-tools[data-cell-key="p:kol"], .js-oc-cell-tools[data-cell-key="p:kolicina"]');
        const fromPinned = qtyFromNote(pinned ? pinned.closest('td') : null);
        if (Number.isFinite(fromPinned)) return fromPinned;
        const fromCell = el ? saneQty(parseAmountText(el.textContent)) : NaN;
        if (Number.isFinite(fromCell)) return fromCell;
        return saneQty(parseAmountText(tr.getAttribute('data-oc-kolicina') || ''));
    }

    function recalcSameRow(tr, unitHint) {
        if (!tr) return;
        const qtyN = rowQty(tr);
        if (!Number.isFinite(qtyN)) return;
        let unit = Number.isFinite(unitHint) ? unitHint : NaN;
        if (!Number.isFinite(unit)) unit = parseAmountText(tr.getAttribute('data-composed-cena') || '');
        if (!Number.isFinite(unit)) {
            const cenaEl = tr.querySelector('[data-oc-jc-role="cena"]')
                || Array.prototype.find.call(tr.querySelectorAll('[data-oc-predmer-kind="cena"]'), function (el) {
                    const role = el.getAttribute('data-oc-jc-role') || '';
                    return role !== 'cena_rad' && role !== 'cena_materijal';
                });
            unit = cenaEl ? parseAmountText(cenaEl.textContent) : NaN;
        }
        if (!Number.isFinite(unit) || Math.abs(unit) >= 1e9) return;
        recalcRowUkupnoFromQty(tr, qtyN, unit);
    }

    function paintOfferQtyUkupno(tr, data) {
        if (!tr || !data || !data.offer_recalc) return;
        const bidId = String(data.offer_bid_id || '');
        if (bidId === '') return;
        if (data.offer_ukupno !== null && data.offer_ukupno !== undefined && data.offer_ukupno !== '') {
            const ukEl = tr.querySelector('td[data-bid-kind="ukupno"][data-bid-col="' + bidId + '"] .js-oc-bid-ukupno');
            if (ukEl) {
                ukEl.textContent = fmtPrice(data.offer_ukupno);
                if (ukEl.hasAttribute('data-oc-original')) {
                    ukEl.setAttribute('data-oc-original', fmtPrice(data.offer_ukupno));
                }
            }
        }
        if (data.offer_kolicina !== null && data.offer_kolicina !== undefined && data.offer_kolicina !== '') {
            const kolTd = tr.querySelector('td[data-bid-kind="kolicina"][data-bid-col="' + bidId + '"]');
            if (kolTd) kolTd.setAttribute('data-oc-qty', String(data.offer_kolicina));
        }
    }

    function paintCellNoteText(note, saved, dual) {
        if (!note) return;
        let textEl = note.querySelector('.js-oc-cell-note-text');
        if (!textEl) {
            textEl = document.createElement('span');
            textEl.className = 'js-oc-cell-note-text';
            note.appendChild(textEl);
        }
        textEl.textContent = saved;
        const oldFi = note.querySelector('.js-oc-fi-badge');
        if (oldFi) oldFi.remove();
        let label = note.querySelector('.oc-cell-izmena-label');
        if (dual && saved !== '') {
            note.classList.add('oc-cell-izmena-value');
            if (!label) {
                label = document.createElement('span');
                label.className = 'oc-cell-izmena-label';
                label.textContent = 'Izmena';
                note.insertBefore(label, textEl);
            }
        } else {
            if (label) label.remove();
            note.classList.remove('oc-cell-izmena-value');
        }
    }

    function clearNijePozicijaUi(tr) {
        if (!tr) return;
        tr.setAttribute('data-nije-pozicija', '0');
        tr.querySelectorAll('.oc-include-obrada-wrap, .js-oc-nije-pozicija-badge, .js-oc-nije-pozicija-hint, .js-oc-include-obrada').forEach(function (el) {
            el.remove();
        });
    }
    window.ocClearNijePozicijaUi = clearNijePozicijaUi;

    function syncNijePozicijaFromData(tr, data) {
        if (!tr || !data || !Object.prototype.hasOwnProperty.call(data, 'nije_pozicija')) return;
        if (data.nije_pozicija) {
            tr.setAttribute('data-nije-pozicija', '1');
            return;
        }
        clearNijePozicijaUi(tr);
    }

    function applySavedCellNote(host, data) {
        let note = host.querySelector('.js-oc-cell-note');
        const editor = host.querySelector('.js-oc-cell-editor');
        const eyeBtn = host.querySelector('.js-oc-cell-eye');
        if (!note) {
            note = document.createElement('div');
            note.className = 'js-oc-cell-note oc-cell-note d-none';
            note.innerHTML = '<span class="js-oc-cell-note-text"></span>';
            if (editor && editor.parentNode) editor.parentNode.insertBefore(note, editor);
            else host.appendChild(note);
        }
        if (data && (data.jm_qty_role === 'jm' || data.jm_qty_role === 'kolicina' || data.predmer_qty_updated
            || Object.prototype.hasOwnProperty.call(data, 'nije_pozicija'))) {
            syncNijePozicijaFromData(host.closest('tr'), data);
        }
        const savedRaw = String((data && data.text) || '').trim();
        const hostTools = host.querySelector('.js-oc-cell-tools');
        const hostCellKey = hostTools ? (hostTools.getAttribute('data-cell-key') || '') : '';
        const hostIsOfferJc = /^b:\d+:jc(?:_rad|_mat)?$/.test(hostCellKey);
        // FI display_text ide na predmer; na ponudi ostaje sirov unos.
        const displayOverride = (!hostIsOfferJc && data && data.display_text != null && String(data.display_text).trim() !== '')
            ? String(data.display_text).trim()
            : ((!hostIsOfferJc && data && data.predmer_part_cena != null && data.predmer_part_cena !== '')
                ? fmtPrice(data.predmer_part_cena)
                : '');
        const saved = displayOverride !== '' ? displayOverride : savedRaw;
        const hostJcRole = (function () {
            const el = host.querySelector('[data-oc-jc-role]');
            return (el && el.getAttribute('data-oc-jc-role'))
                || host.getAttribute('data-oc-jc-role')
                || String((data && data.predmer_role) || '');
        })();
        const keepOriginal = !!(data && data.keep_original) && !hostIsOfferJc;
        paintCellNoteText(note, savedRaw !== '' ? savedRaw : saved, keepOriginal);
        if (!keepOriginal && !note.querySelector('.js-oc-cell-note-text')) {
            note.textContent = savedRaw !== '' ? savedRaw : saved;
        }
        const gridValue = host.querySelector('.js-oc-bid-grid-value, .js-oc-cell-value[data-oc-original], .js-oc-pick-value');
        const cellTd = host.closest('td') || host;
        const sifraCell = cellTd.getAttribute('data-oc-field') === 'sifra';
        if (gridValue && (!keepOriginal || sifraCell)) {
            gridValue.textContent = saved !== '' ? saved : (gridValue.getAttribute('data-oc-original') || '');
            if (saved !== '') gridValue.setAttribute('data-oc-original', saved);
            cellTd.classList.remove('oc-cell-has-izmena');
        } else if (gridValue && keepOriginal) {
            gridValue.textContent = gridValue.getAttribute('data-oc-original') || gridValue.textContent || '';
            cellTd.classList.toggle('oc-cell-has-izmena', saved !== '');
        }
        if (sifraCell) {
            const orig = gridValue ? (gridValue.getAttribute('data-oc-original') || '') : '';
            let bilo = cellTd.querySelector('.js-oc-sifra-bilo');
            if (saved !== '' && saved !== orig) {
                if (!bilo) {
                    bilo = document.createElement('div');
                    bilo.className = 'text-muted small js-oc-sifra-bilo';
                    cellTd.appendChild(bilo);
                }
                bilo.textContent = 'Bilo: ' + (orig !== '' ? orig : '—');
            } else if (bilo) {
                bilo.remove();
            }
            const tr = cellTd.closest('tr');
            if (tr) tr.setAttribute('data-oc-sifra', saved);
        }
        const savedInput = host.querySelector('.js-oc-cell-input');
        if (savedInput && document.activeElement !== savedInput) savedInput.value = saved;
        if (data && Array.isArray(data.mirrored_notes)) {
            const tr = host.closest('tr');
            data.mirrored_notes.forEach(function (item) {
                if (!tr || !item || !item.cell_key) return;
                const tools = tr.querySelector('.js-oc-cell-tools[data-cell-key="' + item.cell_key + '"]');
                const mirrorHost = tools ? tools.closest('td') : null;
                if (!mirrorHost) return;
                applySavedCellNote(mirrorHost, {
                    text: item.text || '',
                    name: item.name || '',
                    at: item.at || '',
                    has_history: !!item.has_history,
                    keep_original: true
                });
            });
        }
        const who = [data && data.name, data && data.at].filter(Boolean).join(' · ');
        if (who) note.setAttribute('title', who);
        else note.removeAttribute('title');
        if (editor) editor.classList.add('d-none');
        const tools = host.querySelector('.js-oc-cell-tools');
        const cellKey = tools ? (tools.getAttribute('data-cell-key') || '') : '';
        const jcBid = cellKey.match(/^b:(\d+):jc(?:_rad|_mat)?$/);
        const jcRole = jcBid
            ? (cellKey.indexOf(':jc_rad') >= 0 ? 'cena_rad' : (cellKey.indexOf(':jc_mat') >= 0 ? 'cena_materijal' : 'cena'))
            : '';
        const priceLike = (data && data.rucna)
            ? (data.rucna_cena !== null && data.rucna_cena !== undefined && data.rucna_cena !== '')
            : !!(jcBid && saved !== '' && /[0-9]/.test(saved));
        note.classList.toggle('js-oc-izmena-pick', priceLike);
        if (priceLike) {
            note.setAttribute('data-bid-id', jcBid[1]);
            note.removeAttribute('title');
            note.classList.remove('d-none');
            host.classList.add('js-oc-pick');
            if (!host.getAttribute('data-bid-id')) host.setAttribute('data-bid-id', jcBid[1]);
            // Prikaži izmenu i u iznosu te JC kolone (ne diraj druge JC kolone iste ponude).
            const unitEl = host.querySelector('.js-oc-unit-amount, .js-oc-pick-value');
            const parsedUnit = (data && data.rucna && data.rucna_cena != null)
                ? Number(data.rucna_cena)
                : amountAfterEquals(saved);
            if (unitEl && Number.isFinite(parsedUnit)) {
                unitEl.textContent = fmtPrice(parsedUnit);
            } else if (unitEl && saved !== '') {
                unitEl.textContent = saved;
            }
            if (jcRole) host.setAttribute('data-oc-jc-role', jcRole);
        } else {
            note.removeAttribute('data-bid-id');
            note.classList.remove('oc-izmena-picked');
        }
        if (gridValue && !jcBid && (!keepOriginal || sifraCell)) note.classList.add('d-none');
        if (eyeBtn) {
            const hasHistory = saved !== '' || !!(data && data.has_history);
            eyeBtn.classList.toggle('d-none', !hasHistory);
            if (!priceLike) note.classList.toggle('d-none', keepOriginal ? false : saved === '');
            if (keepOriginal) note.classList.toggle('d-none', saved === '');
            const icon = eyeBtn.querySelector('i');
            if (icon) icon.className = 'bi bi-stopwatch';
            eyeBtn.title = 'Istorija izmena';
        }
        const toolsEl = host.querySelector('.js-oc-cell-tools');
        const toolsKey = toolsEl ? (toolsEl.getAttribute('data-cell-key') || '') : '';
        const isQtyHost = !!(host.querySelector('[data-oc-predmer-kind="kolicina"]')
            || host.getAttribute('data-bid-kind') === 'kolicina'
            || data.jm_qty_role === 'kolicina'
            || data.predmer_qty_updated
            || /^(p:(kol|kolicina))$/.test(toolsKey));
        // Količina → ukupno lokalno. Predmer: JC×kol (R+M = zbir×kol). Ponuda: samo ta ponuda.
        const isOfferKolHost = host.getAttribute('data-bid-kind') === 'kolicina'
            || /^b:\d+:kol$/.test(toolsKey);
        if (isQtyHost && !isOfferKolHost) {
            const tr = host.closest('tr');
            if (tr) {
                const prevKol = tr.getAttribute('data-oc-kolicina') || '';
                if (prevKol !== '') tr.setAttribute('data-oc-kolicina-prev', prevKol);
                let qtyN = saneQty(parseAmountText(saved));
                if (!Number.isFinite(qtyN)) qtyN = saneQty(parseAmountText(data.predmer_kolicina));
                if (!Number.isFinite(qtyN) && saved === '') {
                    const origQty = host.querySelector('[data-oc-predmer-kind="kolicina"], .js-oc-cell-value[data-oc-original]');
                    qtyN = saneQty(parseAmountText(origQty ? (origQty.getAttribute('data-oc-original') || origQty.textContent) : ''));
                }
                const unitHint = (data.composed && data.composed.cena != null)
                    ? parseAmountText(data.composed.cena)
                    : NaN;
                if (Number.isFinite(qtyN)) {
                    recalcRowUkupnoFromQty(tr, qtyN, unitHint);
                }
            }
        }
        if (isOfferKolHost) {
            const tr = host.closest('tr');
            const bidId = String(host.getAttribute('data-bid-col') || '');
            if (tr && bidId !== '') {
                if (data && data.offer_recalc) {
                    paintOfferQtyUkupno(tr, data);
                } else {
                    let qtyN = saneQty(parseAmountText(saved));
                    if (!Number.isFinite(qtyN)) qtyN = saneQty(parseAmountText(data.offer_kolicina));
                    const jcEl = tr.querySelector('td[data-bid-kind="cena"][data-bid-col="' + bidId + '"] .js-oc-pick-value');
                    const unit = Number.isFinite(parseAmountText(data.offer_cena))
                        ? parseAmountText(data.offer_cena)
                        : parseAmountText(jcEl ? jcEl.textContent : '');
                    if (Number.isFinite(qtyN) && Number.isFinite(unit)) {
                        paintOfferQtyUkupno(tr, {
                            offer_recalc: true,
                            offer_bid_id: bidId,
                            offer_kolicina: qtyN,
                            offer_cena: unit,
                            offer_ukupno: Math.round(qtyN * unit * 10000) / 10000
                        });
                    }
                }
            }
        } else if (data && data.offer_recalc) {
            paintOfferQtyUkupno(host.closest('tr'), data);
        }
        if (data && (data.recalculated || data.predmer_qty_updated)) {
            const tr = host.closest('tr');
            const composed = data.composed || {};
            if (tr) {
                    if (data.predmer_qty_updated || data.jm_qty_role === 'kolicina') {
                    const qtyVal = saneQty(parseAmountText(
                        (data.predmer_kolicina !== null && data.predmer_kolicina !== undefined && data.predmer_kolicina !== '')
                            ? data.predmer_kolicina
                            : saved
                    ));
                    if (Number.isFinite(qtyVal)) {
                        recalcRowUkupnoFromQty(tr, qtyVal, parseAmountText(composed.cena));
                    }
                }
                if (typeof window.ocPaintIzmena === 'function') {
                    window.ocPaintIzmena(tr, {
                        puna: data.izmena_puna,
                        rad: data.izmena_rad,
                        materijal: data.izmena_materijal
                    });
                }
                if (Object.prototype.hasOwnProperty.call(data, 'fi_split')) {
                    if (data.fi_split && data.fi_split.rad && data.fi_split.mat) {
                        tr.setAttribute('data-fi-split', JSON.stringify(data.fi_split));
                    } else {
                        tr.removeAttribute('data-fi-split');
                    }
                    if (typeof window.ocPaintFiBadges === 'function') {
                        window.ocPaintFiBadges(tr, tr.getAttribute('data-applied-fi'));
                    }
                }
                if (!predmerPricesHidden()) {
                    const hasOffer = !!(composed.source_bid_id
                        || tr.getAttribute('data-selected-bid')
                        || tr.getAttribute('data-selected-rad')
                        || tr.getAttribute('data-selected-mat')
                        || tr.getAttribute('data-selected-bids')
                        || tr.getAttribute('data-selected-rads')
                        || tr.getAttribute('data-selected-mats'));
                    if (hasOffer && typeof window.ocSyncPredmer === 'function') {
                        window.ocSyncPredmer(tr, Object.assign({}, composed, {
                            source_bid_id: composed.source_bid_id
                                || tr.getAttribute('data-selected-bid')
                                || tr.getAttribute('data-selected-rad')
                                || tr.getAttribute('data-selected-mat')
                                || 1
                        }));
                    }
                    // Posle syncPredmer ponovo nametni ukupno iz nove količine.
                    if (data.predmer_qty_updated || data.jm_qty_role === 'kolicina') {
                        const qtyN = saneQty(parseAmountText(tr.getAttribute('data-oc-kolicina') || data.predmer_kolicina || saved));
                        if (Number.isFinite(qtyN)) {
                            recalcRowUkupnoFromQty(tr, qtyN, parseAmountText(composed.cena));
                        }
                    }
                    const composedUk = Number(composed.ukupno);
                    const composedCena = Number(composed.cena);
                    const impliedQty = (Number.isFinite(composedUk) && Number.isFinite(composedCena) && Math.abs(composedCena) > 1e-9)
                        ? composedUk / composedCena
                        : composedUk;
                    const hasNulta = !!tr.querySelector('[data-oc-nulta="cena"]');
                    if (!hasNulta && composed.ukupno !== null && composed.ukupno !== undefined && composed.ukupno !== ''
                        && Number.isFinite(composedUk) && Math.abs(impliedQty) < 1e8) {
                        const ukText = fmtPrice(composed.ukupno);
                        tr.querySelectorAll('[data-oc-predmer-kind="ukupno"]').forEach(function (el) {
                            el.textContent = ukText;
                        });
                        tr.setAttribute('data-composed-ukupno', String(composed.ukupno));
                        tr.setAttribute('data-ukupno-marza', String(composed.ukupno));
                    }
                    if (!hasNulta && composed.cena !== null && composed.cena !== undefined && composed.cena !== '') {
                        tr.setAttribute('data-composed-cena', String(composed.cena));
                    }
                    if (!hasNulta && jcBid && data.recalculated && composed.cena !== null && composed.cena !== undefined && composed.cena !== '') {
                        const cenaText = fmtPrice(composed.cena);
                        const targetRole = composed.jc_role || 'cena';
                        tr.querySelectorAll('.js-oc-cell-value[data-oc-predmer-kind="cena"], .js-oc-cell-value[data-oc-predmer-kind="cena_rad"], .js-oc-cell-value[data-oc-predmer-kind="cena_materijal"], .js-oc-cell-value[data-oc-jc-role]').forEach(function (el) {
                            const role = el.getAttribute('data-oc-jc-role') || el.getAttribute('data-oc-predmer-kind') || 'cena';
                            if (role === 'ukupno' || role === 'kolicina' || role === 'jm') return;
                            if (role === targetRole || (targetRole === 'cena' && (role === 'cena' || role === ''))) {
                                el.textContent = cenaText;
                                el.setAttribute('data-oc-original', cenaText);
                            }
                        });
                    }
                    if (jcBid && data.recalculated && typeof window.ocOpenPriceRecalc === 'function') {
                        window.ocOpenPriceRecalc(tr, data);
                    }
                }
                if (typeof window.ocSetFaliMaterijal === 'function'
                    && ('fali_materijal' in data || 'fali_izvodjenje' in data || 'fali_kolicina' in data)) {
                    const reason = typeof window.ocFaliReasonFromData === 'function'
                        ? window.ocFaliReasonFromData(data)
                        : (data.fali_kolicina ? 'kolicina' : (data.fali_izvodjenje ? 'izvodjenje' : 'materijal'));
                    window.ocSetFaliMaterijal(
                        tr,
                        !!(data.fali_materijal || data.fali_izvodjenje || data.fali_kolicina),
                        reason
                    );
                }
                if (Array.isArray(data.gaps) && typeof window.ocRenderGapList === 'function') {
                    window.ocRenderGapList(data.gaps);
                }
                if (typeof window.ocRecountFileFill === 'function') window.ocRecountFileFill();
            }
        }
        if (jcBid) {
            const tr = host.closest('tr');
            const serverAmount = (data && data.rucna_cena !== null && data.rucna_cena !== undefined && data.rucna_cena !== '')
                ? Number(data.rucna_cena)
                : ((data && data.offer_cena !== null && data.offer_cena !== undefined && data.offer_cena !== '')
                    ? Number(data.offer_cena)
                    : NaN);
            const amount = Number.isFinite(serverAmount) ? serverAmount : amountAfterEquals(saved);
            const serverUk = (data && data.rucna_ukupno !== null && data.rucna_ukupno !== undefined && data.rucna_ukupno !== '')
                ? Number(data.rucna_ukupno)
                : ((data && data.offer_ukupno !== null && data.offer_ukupno !== undefined && data.offer_ukupno !== '')
                    ? Number(data.offer_ukupno)
                    : NaN);
            paintBidUnitAmount(tr, jcBid[1], amount, Number.isFinite(serverUk) ? serverUk : NaN);
        }
        if (data && data.predmer && !predmerPricesHidden()) {
            const tr = host.closest('tr');
            if (tr) {
                const predmerRole = String(data.predmer_role || '');
                const isSplitJc = predmerRole === 'cena_rad' || predmerRole === 'cena_materijal';
                const sumCombined = !!data.predmer_sum_combined;
                const jc = data.predmer_cena;
                const jcText = (jc === null || jc === undefined || jc === '') ? '—' : fmtPrice(jc);
                // Ako je sačuvana JC ponude, FI/izmena ide u ćeliju predmera — ne u host ponude.
                const offerTools = host.querySelector('.js-oc-cell-tools');
                const savedOfferJc = offerTools && /^b:\d+:jc(?:_rad|_mat)?$/.test(offerTools.getAttribute('data-cell-key') || '');
                const predmerHost = savedOfferJc
                    ? (tr.querySelector('td [data-oc-predmer-kind="cena"], td [data-oc-jc-role="cena"]') || null)
                    : null;
                const paintHost = (predmerHost && predmerHost.closest('td')) ? predmerHost.closest('td') : host;
                const ownCena = paintHost.querySelector('[data-oc-predmer-kind="cena"], [data-oc-jc-role="cena"], [data-oc-jc-role]')
                    || (predmerHost || null);
                // Rad/materijal: primarni broj u ćeliji (bez precrtavanja / dual layout).
                if (isSplitJc) {
                    const part = data.predmer_part_cena;
                    const partText = (part !== null && part !== undefined && part !== '')
                        ? fmtPrice(part)
                        : String((data && (data.display_text || data.text)) || '').trim();
                    if (ownCena && partText !== '') {
                        ownCena.textContent = partText;
                        ownCena.classList.add('fw-semibold');
                        const cellTdSplit = ownCena.closest('td');
                        if (cellTdSplit) cellTdSplit.classList.remove('oc-cell-has-izmena');
                    }
                    const noteHide = paintHost.querySelector('.js-oc-cell-note');
                    if (noteHide) noteHide.classList.add('d-none');
                    if (sumCombined) {
                        const combinedEl = tr.querySelector('[data-oc-jc-role="cena"]');
                        if (combinedEl && jc !== null && jc !== undefined && jc !== '') {
                            combinedEl.textContent = jcText;
                        }
                    }
                } else if (ownCena && !savedOfferJc) {
                    // Na predmeru: original ostaje, FI je izmena ispod (keep_original).
                    const orig = ownCena.getAttribute('data-oc-original') || ownCena.textContent || '';
                    if (orig && !ownCena.getAttribute('data-oc-original')) {
                        ownCena.setAttribute('data-oc-original', orig);
                    }
                } else if (ownCena && savedOfferJc) {
                    // Upis sa FI u predmer ćeliju; ponuda ostaje netaknuta.
                    const prevOrig = ownCena.getAttribute('data-oc-original') || ownCena.textContent || '';
                    if (prevOrig && !ownCena.getAttribute('data-oc-original')) {
                        ownCena.setAttribute('data-oc-original', prevOrig);
                    }
                    ownCena.textContent = prevOrig || ownCena.textContent;
                    const predmerTd = ownCena.closest('td');
                    if (predmerTd && jcText !== '—') {
                        predmerTd.classList.add('oc-cell-has-izmena');
                        let pNote = predmerTd.querySelector('.js-oc-cell-note');
                        if (!pNote) {
                            pNote = document.createElement('div');
                            pNote.className = 'js-oc-cell-note oc-cell-note oc-cell-izmena-value';
                            pNote.innerHTML = '<span class="oc-cell-izmena-label">Izmena</span> <span class="js-oc-cell-note-text"></span>';
                            predmerTd.appendChild(pNote);
                        }
                        pNote.classList.remove('d-none');
                        pNote.classList.add('oc-cell-izmena-value');
                        const pText = pNote.querySelector('.js-oc-cell-note-text');
                        if (pText) pText.textContent = jcText;
                        else pNote.appendChild(document.createTextNode(jcText));
                    }
                }
                const unitNow = (!isSplitJc || sumCombined) && jc !== null && jc !== undefined && jc !== ''
                    ? Number(jc)
                    : NaN;
                const uk = data.predmer_ukupno;
                if ((!isSplitJc || sumCombined) && uk !== null && uk !== undefined && uk !== '') {
                    const ukText = fmtPrice(uk);
                    tr.querySelectorAll('[data-oc-predmer-kind="ukupno"]').forEach(function (el) {
                        el.textContent = ukText;
                    });
                    tr.setAttribute('data-composed-ukupno', String(uk));
                    tr.setAttribute('data-ukupno-marza', String(uk));
                }
                if ((!isSplitJc || sumCombined) && jc !== null && jc !== undefined && jc !== '') {
                    tr.setAttribute('data-composed-cena', String(jc));
                }
                if (!isSplitJc || sumCombined) {
                    recalcSameRow(tr, unitNow);
                }
                if (data.predmer_entry && (isSplitJc
                    ? (data.predmer_part_cena !== null && data.predmer_part_cena !== undefined && data.predmer_part_cena !== '')
                    : (jc !== null && jc !== undefined && jc !== ''))) {
                    tr.removeAttribute('data-fi-split');
                    tr.querySelectorAll('.js-oc-fi-badge').forEach(function (el) {
                        if (el.closest('[data-oc-nulta="fi"]')) return;
                        el.remove();
                    });
                    const directMargin = data.composed && data.composed.margin_percent;
                    let directN = directMargin === null || directMargin === undefined || directMargin === '' ? NaN : Number(directMargin);
                    const gridEl = document.getElementById('oc-cmp-scroll');
                    if (!Number.isFinite(directN) && gridEl) {
                        const tep = gridEl.getAttribute('data-margin-percent');
                        directN = tep === null || tep === '' ? NaN : Number(tep);
                    }
                    const noteBox = paintHost.querySelector('.js-oc-cell-note');
                    if (noteBox && !savedOfferJc) {
                        noteBox.classList.remove('d-none');
                        noteBox.classList.add('oc-cell-izmena-value');
                    }
                    const noteVisible = noteBox && !noteBox.classList.contains('d-none');
                    const noteTextEl = noteVisible ? noteBox.querySelector('.js-oc-cell-note-text') : null;
                    const fiAnchor = savedOfferJc
                        ? (paintHost.querySelector('.js-oc-cell-note-text') || ownCena)
                        : (noteTextEl || (noteVisible ? noteBox : ownCena));
                    const fiLabel = data.fi_label ? String(data.fi_label) : '';
                    const badgeText = fiLabel === 'nije unesen'
                        ? 'nije unesen'
                        : (fiLabel !== '' ? ('FI ' + fiLabel + '%') : (Number.isFinite(directN) ? ('FI ' + (Math.abs(directN - Math.round(directN)) < 0.0001 ? String(Math.round(directN)) : String(directN).replace('.', ',')) + '%') : ''));
                    if (tr.querySelector('[data-oc-nulta="fi"]')) {
                        if (Number.isFinite(directN)) paintFiBadges(tr, directN);
                    } else if (fiAnchor && fiAnchor.parentElement && badgeText !== '' && fiLabel !== 'nije unesen') {
                        const badge = document.createElement('span');
                        badge.className = 'oc-fi-badge js-oc-fi-badge js-oc-fi-edit';
                        badge.title = 'Izmena FI % ili jedinične cene';
                        badge.textContent = badgeText;
                        badge.setAttribute('role', 'button');
                        badge.tabIndex = 0;
                        fiAnchor.insertAdjacentElement('afterend', badge);
                        tr.setAttribute('data-applied-fi', String(directN));
                        const preFi = data.recalc_lines && data.recalc_lines[0] ? data.recalc_lines[0].unit : null;
                        if (preFi !== null && preFi !== undefined && preFi !== '') {
                            tr.setAttribute('data-offer-unit', String(preFi));
                        }
                    }
                    if (typeof window.ocOpenPriceRecalc === 'function' && !isSplitJc) {
                        window.ocOpenPriceRecalc(tr, data);
                    }
                }
                if (typeof window.ocRecountFileFill === 'function') window.ocRecountFileFill();
            }
        }
        if (data && Array.isArray(data.formula_cells) && data.formula_cells.length
            && typeof window.ocPaintFormulaCells === 'function') {
            window.ocPaintFormulaCells(data.formula_cells);
            const tr = host.closest('tr');
            if (tr && typeof window.ocRestoreSelectedUnitPrices === 'function') {
                window.ocRestoreSelectedUnitPrices(tr);
            }
            if (tr && isQtyHost) {
                const qtyN = saneQty(parseAmountText(saved));
                const qtyKeep = Number.isFinite(qtyN)
                    ? qtyN
                    : saneQty(parseAmountText(data && data.predmer_kolicina));
                if (Number.isFinite(qtyKeep)) {
                    recalcRowUkupnoFromQty(tr, qtyKeep, parseAmountText(tr.getAttribute('data-composed-cena') || ''));
                }
            }
        }
        // Formula istog reda odmah: ukupno = JC × količina. Cela sveska i rekap ostaju na „Obradi formule”.
        const splitRoleNow = String((data && data.predmer_role) || hostJcRole || '');
        const skipSplitRecalc = (splitRoleNow === 'cena_rad' || splitRoleNow === 'cena_materijal')
            && !(data && data.predmer_sum_combined);
        const isCenaHost = !skipSplitRecalc && !!(host.querySelector('[data-oc-predmer-kind="cena"], [data-oc-jc-role="cena"]')
            || host.getAttribute('data-bid-kind') === 'cena'
            || /^(p:cena|b:\d+:jc)$/.test(toolsKey)
            || (data && data.predmer));
        const trNow = host.closest('tr');
        const qtyCell = !!(host.querySelector('[data-oc-predmer-kind="kolicina"]')
            || host.getAttribute('data-bid-kind') === 'kolicina'
            || (data && (data.jm_qty_role === 'kolicina' || data.predmer_qty_updated))
            || /^(p:(kol|kolicina))$/.test(toolsKey));
        const manualCalcHost = host.getAttribute('data-bid-manual-calculation') === '1';
        if (trNow && (qtyCell || isCenaHost) && !isOfferKolHost && !manualCalcHost) {
            const typedQty = qtyCell ? saneQty(parseAmountText(saved)) : NaN;
            const serverQty = saneQty(parseAmountText(data && data.predmer_kolicina));
            const qtyN = Number.isFinite(typedQty) ? typedQty : serverQty;
            const unitHint = (data && data.composed && data.composed.cena != null && data.composed.cena !== '')
                ? parseAmountText(data.composed.cena)
                : ((data && data.predmer_cena != null && data.predmer_cena !== '')
                    ? parseAmountText(data.predmer_cena)
                    : NaN);
            const formulaIndexes = (data && Array.isArray(data.formula_cells))
                ? data.formula_cells.map(function (cell) { return cell ? cell.index : null; })
                : [];
            if (Number.isFinite(qtyN)) {
                recalcRowUkupnoFromQty(trNow, qtyN, unitHint, false, formulaIndexes);
            } else if (isCenaHost) {
                recalcSameRow(trNow, unitHint);
            }
        }
        // Faza predmer (ovaj odgovor) vs faza Excel (poseban poziv).
        if (data && data.rucna && !data.recalculated && typeof window.ocFlashAutosave === 'function') {
            window.ocFlashAutosave('Ručna kalkulacija sačuvana');
        } else if (data && (data.recalculated || data.predmer_qty_updated || data.predmer)
            && typeof window.ocFlashAutosave === 'function') {
            window.ocFlashAutosave('Predmer ažuriran');
        }
        // Izmena u kolonama predmera → Excel formule istog reda (+ zavisne / rekap).
        if (data && data.formula_pending && typeof window.ocScheduleFormulaRefresh === 'function') {
            const rowTr = host && host.closest ? host.closest('tr.js-cmp-row') : null;
            window.ocScheduleFormulaRefresh({
                host: host,
                row: rowTr,
                label: 'Formule…'
            });
        }
    }

    window.ocRecalcRowUkupnoFromQty = recalcRowUkupnoFromQty;

    const pendingCellNoteSaves = new WeakMap();

    function saveCellNote(host, opts) {
        const options = opts || {};
        const tools = host.querySelector('.js-oc-cell-tools');
        let note = host.querySelector('.js-oc-cell-note');
        let editor = host.querySelector('.js-oc-cell-editor');
        if (!tools || cellNoteUrl === '') {
            window.alert('Ćelija nema alatke za čuvanje (tools/url).');
            return Promise.resolve(false);
        }
        // Digitron može da pošalje text bez otvorenog editora.
        if (!editor && options.text !== undefined && options.text !== null) {
            editor = document.createElement('div');
            editor.className = 'js-oc-cell-editor d-none';
            editor.innerHTML = '<input type="text" class="form-control form-control-sm js-oc-cell-input" value="">';
            host.appendChild(editor);
        }
        if (!editor) {
            window.alert('Ćelija nema editor — osveži stranicu i probaj ponovo.');
            return Promise.resolve(false);
        }
        if (!note) {
            note = document.createElement('div');
            note.className = 'js-oc-cell-note oc-cell-note d-none';
            note.innerHTML = '<span class="js-oc-cell-note-text"></span>';
            editor.parentNode.insertBefore(note, editor);
        }
        if (host.getAttribute('data-oc-note-cancel') === '1') {
            host.removeAttribute('data-oc-note-cancel');
            return Promise.resolve(false);
        }
        const input = editor.querySelector('.js-oc-cell-input');
        // textSnapshot sa Enter-a ima prednost — blur može da stigne pre čitanja value.
        const text = (options.text !== undefined && options.text !== null)
            ? String(options.text).trim()
            : (input ? String(input.value || '').trim() : '');
        const noteTextEl = note.querySelector('.js-oc-cell-note-text');
        const previous = ((noteTextEl ? noteTextEl.textContent : note.textContent) || '').trim()
            .replace(/^\s*Izmena\s*/i, '')
            .trim();
        const openedWith = input ? String(input.getAttribute('data-oc-original') || '').trim() : '';
        // Prvi Enter na originalu bez izmene note-a: ne šalji isti broj kao „izmenu”.
        // Prava izmena: text !== previous (ili text !== ono što je bilo u editoru na open).
        if (host.getAttribute('data-oc-note-saving') === '1') {
            return new Promise(function (resolve) {
                const pending = pendingCellNoteSaves.get(host);
                if (pending) {
                    pending.text = text;
                    pending.options = { close: !!options.close, force: !!options.force };
                    pending.resolvers.push(resolve);
                } else {
                    pendingCellNoteSaves.set(host, {
                        text: text,
                        options: { close: !!options.close, force: !!options.force },
                        resolvers: [resolve]
                    });
                }
            });
        }
        const unchanged = text === previous || (previous === '' && openedWith !== '' && text === openedWith);
        if (!options.force && unchanged) {
            if (options.close) editor.classList.add('d-none');
            const hintSkip = document.getElementById('oc-autosave-hint');
            if (hintSkip && text !== '') {
                const prevSkip = hintSkip.textContent;
                hintSkip.textContent = 'Nema izmene za čuvanje';
                hintSkip.classList.add('text-muted');
                setTimeout(function () { hintSkip.textContent = prevSkip || 'Čuva se odmah'; }, 1600);
            }
            return Promise.resolve(true);
        }
        host.setAttribute('data-oc-note-saving', '1');
        // Optimistički prikaz odmah — korisnik vidi broj i pre odgovora servera.
        // Ako server odbije (npr. stari cell_key regex), vraćamo prethodni prikaz — inače deluje kao da je sačuvano.
        const optimistic = amountAfterEquals(text);
        const paintEl = host.querySelector('.js-oc-cell-value, .js-oc-pick-value, .js-oc-unit-amount');
        const paintBefore = paintEl ? {
            text: paintEl.textContent || '',
            original: paintEl.getAttribute('data-oc-original') || '',
            hadIzmena: host.classList.contains('oc-cell-has-izmena')
        } : null;
        if (paintEl && text !== '') {
            const painted = Number.isFinite(optimistic) ? fmtPrice(optimistic) : text;
            paintEl.textContent = painted;
            paintEl.setAttribute('data-oc-original', painted);
            host.classList.remove('oc-cell-has-izmena');
        }
        const matchKey = tools.getAttribute('data-match-key') || '';
        const cellKey = tools.getAttribute('data-cell-key') || '';
        const kindEl = host.querySelector('[data-oc-predmer-kind]');
        let predmerKind = kindEl ? (kindEl.getAttribute('data-oc-predmer-kind') || '') : '';
        const jcRoleEl = host.querySelector('[data-oc-jc-role]');
        let jcRole = jcRoleEl ? (jcRoleEl.getAttribute('data-oc-jc-role') || '') : '';
        if (jcRole === '' && host.getAttribute('data-oc-jc-role')) {
            jcRole = host.getAttribute('data-oc-jc-role') || '';
        }
        if (jcRole === '' && (predmerKind === 'cena' || predmerKind === 'cena_rad' || predmerKind === 'cena_materijal')) {
            jcRole = predmerKind;
        }
        if ((predmerKind === '' || jcRole === '') && /^g:\d+$/.test(cellKey)) {
            const col = cellKey.slice(2);
            const th = document.querySelector('th[data-oc-predmer-col="' + col + '"]');
            if (th) {
                const thRole = th.getAttribute('data-oc-jc-role') || '';
                if (jcRole === '' && (thRole === 'cena' || thRole === 'cena_rad' || thRole === 'cena_materijal')) {
                    jcRole = thRole;
                }
                if (predmerKind === '') {
                    const formula = th.getAttribute('data-oc-formula') || '';
                    const field = th.getAttribute('data-oc-field') || '';
                    predmerKind = jcRole || (formula === 'cena' || field === 'cena' ? 'cena' : '');
                }
            }
        }
        if (jcRole === 'cena_rad' || jcRole === 'cena_materijal') {
            predmerKind = jcRole;
        }
        if (!matchKey || !cellKey) {
            host.removeAttribute('data-oc-note-saving');
            alert('Ćelija nema ključ za čuvanje.');
            return Promise.resolve(false);
        }
        return fetch(cellNoteUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                match_key: matchKey,
                cell_key: cellKey,
                text: text,
                predmer_kind: predmerKind,
                jc_role: jcRole
            })
        }).then(function (res) {
            return res.json().then(function (data) { return { ok: res.ok, status: res.status, data: data }; }).catch(function () {
                // Odgovor nije JSON (npr. HTML gateway) — ako je HTTP 2xx, izmena je verovatno sačuvana.
                return { ok: res.ok, status: res.status, data: {}, parseFailed: true };
            });
        }).then(function (result) {
            if (!result.ok) {
                if (paintEl && paintBefore) {
                    paintEl.textContent = paintBefore.text;
                    if (paintBefore.original !== '') {
                        paintEl.setAttribute('data-oc-original', paintBefore.original);
                    } else {
                        paintEl.removeAttribute('data-oc-original');
                    }
                    host.classList.toggle('oc-cell-has-izmena', !!paintBefore.hadIzmena);
                }
                const msg = (result.data && (result.data.message || (result.data.errors && JSON.stringify(result.data.errors)))) || 'Izmena nije sačuvana';
                window.alert(msg);
                const hint = document.getElementById('oc-autosave-hint');
                if (hint) {
                    hint.textContent = msg;
                    hint.classList.add('text-danger');
                    hint.classList.remove('text-muted', 'text-success');
                }
                return false;
            }
            // Sačuvano na serveru — ne vraćaj prikaz i ne prijavljuj timeout ako UI paint pukne.
            try {
                if (!result.parseFailed) {
                    applySavedCellNote(host, result.data);
                } else if (paintEl && text !== '') {
                    const optimistic = amountAfterEquals(text);
                    paintEl.textContent = Number.isFinite(optimistic) ? fmtPrice(optimistic) : text;
                    host.classList.add('oc-cell-has-izmena');
                }
                // Ponuda JC: obavezno osveži unit amount da pečat modal vidi izmenu.
                const unitEl = host.querySelector('.js-oc-unit-amount, .js-oc-pick-value');
                if (unitEl && text !== '') {
                    const painted = amountAfterEquals(text);
                    unitEl.textContent = Number.isFinite(painted) ? fmtPrice(painted) : text;
                }
                const noteBox = host.querySelector('.js-oc-cell-note');
                if (noteBox && text !== '') {
                    noteBox.classList.remove('d-none');
                    noteBox.classList.add('js-oc-izmena-pick', 'oc-cell-izmena-value');
                    let noteTextEl = noteBox.querySelector('.js-oc-cell-note-text');
                    if (!noteTextEl) {
                        noteTextEl = document.createElement('span');
                        noteTextEl.className = 'js-oc-cell-note-text';
                        noteBox.appendChild(noteTextEl);
                    }
                    const paintedNote = amountAfterEquals(text);
                    noteTextEl.textContent = Number.isFinite(paintedNote) ? fmtPrice(paintedNote) : text;
                }
            } catch (paintErr) {
                console.warn('Izmena sačuvana, UI refresh nije uspeo', paintErr);
            }
            if (options.close) editor.classList.add('d-none');
            const hint = document.getElementById('oc-autosave-hint');
            if (hint && !(result.data && result.data.formula_pending)) {
                const prev = hint.textContent;
                hint.textContent = 'Izmena sačuvana';
                hint.classList.add('text-success');
                hint.classList.remove('text-muted', 'text-danger');
                setTimeout(function () {
                    hint.textContent = prev || 'Čuva se odmah';
                    hint.classList.add('text-muted');
                    hint.classList.remove('text-success', 'text-danger');
                }, 1600);
            }
            // Ako applySavedCellNote nije radio (parse fail), i dalje pokreni formule istog reda.
            if (result.parseFailed && typeof window.ocScheduleFormulaRefresh === 'function') {
                window.ocScheduleFormulaRefresh({
                    host: host,
                    row: host.closest('tr.js-cmp-row'),
                    label: 'Formule…'
                });
            }
            return true;
        }).catch(function (err) {
            // Pravi mrežni pad — ne mešaj sa greškom posle uspešnog odgovora.
            if (paintEl && paintBefore) {
                paintEl.textContent = paintBefore.text;
                if (paintBefore.original !== '') {
                    paintEl.setAttribute('data-oc-original', paintBefore.original);
                } else {
                    paintEl.removeAttribute('data-oc-original');
                }
                host.classList.toggle('oc-cell-has-izmena', !!paintBefore.hadIzmena);
            }
            window.alert('Čuvanje nije uspelo (mreža/timeout). Probaj ponovo.');
            const hint = document.getElementById('oc-autosave-hint');
            if (hint) {
                hint.textContent = 'Čuvanje nije uspelo';
                hint.classList.add('text-danger');
                hint.classList.remove('text-muted', 'text-success');
            }
            return false;
        }).finally(function () {
            host.removeAttribute('data-oc-note-saving');
            const pending = pendingCellNoteSaves.get(host);
            if (!pending) return;
            pendingCellNoteSaves.delete(host);
            return saveCellNote(host, { ...pending.options, text: pending.text }).then(function (ok) {
                pending.resolvers.forEach(function (resolve) { resolve(ok); });
                return ok;
            });
        });
    }

    function closeCellEditor(host) {
        if (!host) return;
        const editor = host.querySelector('.js-oc-cell-editor');
        if (editor) editor.classList.add('d-none');
        const input = editor ? editor.querySelector('.js-oc-cell-input') : null;
        if (input && document.activeElement === input) input.blur();
    }

    function confirmCellNote(host) {
        if (!host || !grid.contains(host)) return Promise.resolve(false);
        const editor = host.querySelector('.js-oc-cell-editor');
        if (!editor || editor.classList.contains('d-none')) return Promise.resolve(false);
        host.removeAttribute('data-oc-note-cancel');
        const input = editor.querySelector('.js-oc-cell-input');
        // Sačuvaj value PRE blur/hide — inače Enter često „ništa ne uradi”.
        const textSnapshot = input ? String(input.value || '').trim() : '';
        editor.classList.add('d-none');
        if (input && document.activeElement === input) input.blur();
        return saveCellNote(host, { close: true, text: textSnapshot }).then(function (ok) {
            return ok;
        });
    }

    window.ocSaveCellNote = saveCellNote;
    window.ocConfirmCellNote = confirmCellNote;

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
            if (input) {
                input.value = saved;
                input.setAttribute('data-oc-original', saved);
            }
            // Uvek prosledi text — bez oslanjanja na editor / zaglavljeno „saving”.
            digitronHost.removeAttribute('data-oc-note-saving');
            digitronShowError('');
            digitronSave.disabled = true;
            saveCellNote(digitronHost, { force: true, close: true, text: saved }).then(function (ok) {
                digitronSave.disabled = false;
                if (!ok) {
                    digitronShowError('Izmena nije sačuvana. Probaj ponovo.');
                    return;
                }
                // Forsiraj vidljiv broj u ćeliji (posle =).
                const shown = amountAfterEquals(saved);
                const valEl = digitronHost.querySelector('.js-oc-cell-value, .js-oc-pick-value');
                if (valEl && Number.isFinite(shown)) {
                    const painted = fmtPrice(shown);
                    valEl.textContent = painted;
                    valEl.setAttribute('data-oc-original', painted);
                } else if (valEl && saved !== '') {
                    valEl.textContent = saved;
                    valEl.setAttribute('data-oc-original', saved);
                }
                digitronHost.classList.remove('oc-cell-has-izmena');
                if (!digitronModalEl || !window.bootstrap) return;
                const modal = window.bootstrap.Modal.getInstance(digitronModalEl);
                if (modal) modal.hide();
            }).catch(function () {
                digitronSave.disabled = false;
                digitronShowError('Greška pri čuvanju.');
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

    function renderFiJcHistory(lineId, sifra) {
        const body = document.getElementById('oc-cell-history-body');
        if (!body) return;
        const hist = Array.isArray(window.ocPecatHistory) ? window.ocPecatHistory : [];
        const lineKey = String(lineId || '');
        const sifraKey = String(sifra || '').trim();
        const mine = hist.filter(function (event) {
            if (!event) return false;
            if (lineKey !== '' && String(event.line_id || '') === lineKey) return true;
            if (sifraKey === '') return false;
            return (event.stavke || []).some(function (row) {
                return String(row || '').indexOf(sifraKey + ':') === 0
                    || String(row || '').indexOf(sifraKey + ' ') === 0;
            });
        }).slice(0, 20);
        const entries = mine.map(function (event) {
            const percent = event.margin_percent !== null && event.margin_percent !== undefined && event.margin_percent !== ''
                ? ('FI ' + event.margin_percent + '%')
                : '';
            return {
                name: [event.user, percent].filter(Boolean).join(' · '),
                at: event.at || '',
                text: (event.stavke || []).join('\n')
            };
        });
        renderCellHistory(entries);
    }

    function openCellHistory(host) {
        const tools = host ? host.querySelector('.js-oc-cell-tools') : null;
        const historyUrl = grid.getAttribute('data-cell-history-url') || '';
        const body = document.getElementById('oc-cell-history-body');
        const modalEl = document.getElementById('ocCellHistoryModal');
        if (!tools || !body || !modalEl || !window.bootstrap) return;
        const matchKey = tools.getAttribute('data-match-key') || '';
        const cellKey = tools.getAttribute('data-cell-key') || '';
        const tr = host.closest('tr.js-cmp-row');
        const histRoleEl = host.querySelector('[data-oc-jc-role]');
        const histJcRole = (histRoleEl && histRoleEl.getAttribute('data-oc-jc-role'))
            || host.getAttribute('data-oc-jc-role')
            || '';
        // FI istorija samo za objedinjenu JC (fi-popup / p:cena) — NE za materijal/rad / JM / količinu.
        const isPredmerFiCell = tools.getAttribute('data-oc-fi-popup') === '1'
            || cellKey === 'p:cena'
            || histJcRole === 'cena';
        if (isPredmerFiCell && histJcRole !== 'cena_rad' && histJcRole !== 'cena_materijal' && tr && (tr.getAttribute('data-selected-bid')
            || tr.getAttribute('data-selected-rad')
            || tr.getAttribute('data-selected-mat')
            || tr.getAttribute('data-selected-bids')
            || tr.getAttribute('data-selected-rads')
            || tr.getAttribute('data-selected-mats'))) {
            body.className = 'small text-muted';
            body.textContent = 'Učitavanje…';
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
            renderFiJcHistory(tr.getAttribute('data-line-id') || '', tr.getAttribute('data-oc-sifra') || '');
            return;
        }
        if (historyUrl === '') return;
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
        const typeBadge = e.target.closest('.js-oc-bid-type-badge');
        if (typeBadge && grid.contains(typeBadge)) {
            e.preventDefault();
            e.stopPropagation();
            const host = typeBadge.closest('td');
            const picker = host ? host.querySelector('.js-oc-cell-type-picker') : null;
            if (!picker) return;
            const opening = picker.classList.contains('d-none');
            document.querySelectorAll('#oc-cmp-scroll .js-oc-cell-type-picker').forEach(function (el) {
                if (el !== picker) el.classList.add('d-none');
            });
            picker.classList.toggle('d-none', !opening);
            return;
        }
        const typeButton = e.target.closest('.js-oc-cell-type');
        if (typeButton && grid.contains(typeButton)) {
            e.preventDefault();
            e.stopPropagation();
            const host = typeButton.closest('td');
            const tools = host ? host.querySelector('.js-oc-cell-tools') : null;
            const cellKey = tools ? (tools.getAttribute('data-cell-key') || '') : '';
            const matchKey = tools ? (tools.getAttribute('data-match-key') || '') : '';
            const bidMatch = cellKey.match(/^b:(\d+):jc(?:_rad|_mat)?$/);
            const line = host ? host.closest('.js-cmp-row') : null;
            const lineId = line ? line.getAttribute('data-line-id') : '';
            if (!cellTypeUrl || !bidMatch || !matchKey || !lineId) {
                window.alert('Oznaka ćelije ne može da se sačuva. Osveži stranicu.');
                return;
            }
            const buttons = host.querySelectorAll('.js-oc-cell-type');
            buttons.forEach((button) => { button.disabled = true; });
            fetch(cellTypeUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    match_key: matchKey,
                    bid_id: parseInt(bidMatch[1], 10),
                    type: typeButton.getAttribute('data-type')
                })
            }).then((res) => res.json().then((data) => ({ ok: res.ok, data })))
                .then(({ ok, data }) => {
                    if (!ok) {
                        window.alert(data.message || 'Oznaka nije sačuvana.');
                        return;
                    }
                    host.setAttribute('data-bid-type', data.type);
                    const badge = host.querySelector('.js-oc-bid-type-badge');
                    if (badge) {
                        const label = (data.label || typeButton.getAttribute('data-label') || String(data.type || '').toUpperCase());
                        badge.textContent = label;
                        badge.setAttribute('data-type', data.type);
                        badge.classList.remove('text-bg-warning', 'text-bg-info', 'text-bg-secondary');
                        badge.classList.add(
                            data.type === 'rad' ? 'text-bg-warning'
                                : (data.type === 'materijal' ? 'text-bg-info' : 'text-bg-secondary')
                        );
                        badge.title = (data.title || label) + ' — klikni za R / M / RM';
                    }
                    buttons.forEach((button) => {
                        const active = button.getAttribute('data-type') === data.type;
                        const isDefault = button.getAttribute('data-type') === data.default_type;
                        button.classList.toggle('btn-dark', active);
                        button.classList.toggle('btn-outline-dark', !active);
                        button.classList.toggle('fw-semibold', isDefault);
                        button.setAttribute('aria-pressed', active ? 'true' : 'false');
                    });
                    const picker = host.querySelector('.js-oc-cell-type-picker');
                    if (picker) picker.classList.add('d-none');
                    if (data.slot_updated && line) {
                        if (typeof window.ocPaintRow === 'function') {
                            window.ocPaintRow(line, {
                                combined: data.selected_bid_id,
                                rad: data.selected_rad_bid_id,
                                materijal: data.selected_materijal_bid_id,
                                combined_ids: data.selected_bid_ids || [],
                                rad_ids: data.selected_rad_bid_ids || [],
                                materijal_ids: data.selected_materijal_bid_ids || [],
                                qty_short_bid_ids: data.qty_short_bid_ids || []
                            });
                        }
                        if (typeof window.ocPaintIzmena === 'function') {
                            window.ocPaintIzmena(line, {
                                puna: data.izmena_puna,
                                rad: data.izmena_rad,
                                materijal: data.izmena_materijal
                            });
                        }
                        if (typeof window.ocSyncPredmer === 'function') {
                            window.ocSyncPredmer(line, data.composed || {
                                source_bid_id: data.selected_bid_id || data.selected_rad_bid_id || data.selected_materijal_bid_id || null,
                                cena: null,
                                ukupno: null
                            });
                        }
                        if (typeof window.ocPaintFiBadges === 'function' && data.composed) {
                            window.ocPaintFiBadges(line, data.composed.margin_percent);
                        }
                        if (data.composed && data.composed.ukupno != null && data.composed.ukupno !== '') {
                            line.setAttribute('data-ukupno-marza', String(data.composed.ukupno));
                        }
                        if (typeof window.ocSetFaliMaterijal === 'function') {
                            const reason = typeof window.ocFaliReasonFromData === 'function'
                                ? window.ocFaliReasonFromData(data)
                                : (data.fali_kolicina ? 'kolicina' : (data.fali_izvodjenje ? 'izvodjenje' : 'materijal'));
                            window.ocSetFaliMaterijal(
                                line,
                                !!(data.fali_materijal || data.fali_izvodjenje || data.fali_kolicina),
                                reason
                            );
                        }
                        if (typeof window.ocFlashAutosave === 'function') {
                            window.ocFlashAutosave('Predmer: oznaka sačuvana');
                        }
                        if (data.formula_pending && typeof window.ocScheduleFormulaRefresh === 'function') {
                            window.ocScheduleFormulaRefresh({ label: 'Formule…', row: line });
                        }
                        if (typeof window.ocRecountFileFill === 'function') {
                            window.ocRecountFileFill();
                        }
                    }
                }).catch(() => {
                    window.alert('Oznaka nije sačuvana zbog greške u vezi.');
                }).finally(() => {
                    buttons.forEach((button) => { button.disabled = false; });
                });
            return;
        }
        const digitronBtn = e.target.closest('.js-oc-digitron');
        if (digitronBtn && grid.contains(digitronBtn)) {
            e.preventDefault();
            e.stopPropagation();
            openDigitron(digitronBtn.closest('td'));
            return;
        }
        const pencil = e.target.closest('.js-oc-cell-pencil');
        const eye = e.target.closest('.js-oc-cell-eye');
        if (!pencil && !eye) return;
        if (!grid.contains(pencil || eye)) return;
        e.preventDefault();
        e.stopPropagation();
        const host = (pencil || eye).closest('td');
        if (!host) return;
        // JC predmera: olovčica otvara popup FI % / jedinična (uzajamno).
        // Količina/JM nikad — samo inline editor (Enter/blur čuva, bez potvrde).
        const toolsForPencil = host.querySelector('.js-oc-cell-tools');
        const pencilCellKey = toolsForPencil ? (toolsForPencil.getAttribute('data-cell-key') || '') : '';
        const qtyJmKind = host.querySelector('[data-oc-predmer-kind="kolicina"], [data-oc-predmer-kind="jm"]');
        const isQtyJmPencil = /^(p:(kol|kolicina|jm)|b:\d+:(kol|jm))$/.test(pencilCellKey)
            || !!(qtyJmKind && qtyJmKind.closest('td') === host)
            || host.getAttribute('data-bid-kind') === 'kolicina'
            || host.getAttribute('data-bid-kind') === 'jm';
        const pencilRow = host.closest('tr.js-cmp-row');
        const rowHasOffer = !!(pencilRow && (
            pencilRow.getAttribute('data-selected-bid')
            || pencilRow.getAttribute('data-selected-rad')
            || pencilRow.getAttribute('data-selected-mat')
            || pencilRow.getAttribute('data-selected-bids')
            || pencilRow.getAttribute('data-selected-rads')
            || pencilRow.getAttribute('data-selected-mats')
        ));
        // FI popup samo za objedinjenu JC. Rad/materijal = uvek inline (upis u bazu preko cell-note).
        let hostJcRole = (host.querySelector('[data-oc-jc-role]') || host).getAttribute('data-oc-jc-role') || '';
        if (hostJcRole === '' && /^g:\d+$/.test(pencilCellKey)) {
            const th = document.querySelector('th[data-oc-predmer-col="' + pencilCellKey.slice(2) + '"]');
            hostJcRole = th ? (th.getAttribute('data-oc-jc-role') || '') : '';
            if (hostJcRole === '' && th) {
                const hdr = String(th.getAttribute('data-oc-header') || th.textContent || '').toLowerCase();
                const hasMat = hdr.indexOf('materij') >= 0;
                const hasRad = hdr.indexOf('rad') >= 0 || hdr.indexOf('izvođ') >= 0 || hdr.indexOf('izvod') >= 0;
                if (hasMat && !hasRad) hostJcRole = 'cena_materijal';
                else if (hasRad && !hasMat) hostJcRole = 'cena_rad';
            }
        }
        const isSplitJcHost = hostJcRole === 'cena_rad' || hostJcRole === 'cena_materijal';
        if (pencil && rowHasOffer && !isQtyJmPencil && !isSplitJcHost && (pencil.classList.contains('js-oc-predmer-jc-edit')
            || (toolsForPencil && toolsForPencil.getAttribute('data-oc-fi-popup') === '1'))) {
            if (pencilRow && typeof window.ocOpenPredmerFi === 'function') {
                window.ocOpenPredmerFi(pencilRow);
                return;
            }
        }
        const note = host.querySelector('.js-oc-cell-note');
        const editor = host.querySelector('.js-oc-cell-editor');
        if (pencil && editor) {
            host.removeAttribute('data-oc-note-cancel');
            editor.classList.remove('d-none');
            const input = editor.querySelector('.js-oc-cell-input');
            if (input) {
                const gridValue = host.querySelector('.js-oc-bid-grid-value, .js-oc-cell-value[data-oc-original]');
                const noteTextEl = note ? note.querySelector('.js-oc-cell-note-text') : null;
                const noteVal = noteTextEl
                    ? String(noteTextEl.textContent || '').trim()
                    : (note ? String(note.textContent || '').trim() : '');
                input.value = noteVal !== ''
                    ? noteVal
                    : (gridValue ? (gridValue.getAttribute('data-oc-original') || gridValue.textContent) : '');
                input.setAttribute('data-oc-original', input.value);
                input.focus();
                if (typeof input.select === 'function') input.select();
            }
            return;
        }
        if (eye) {
            openCellHistory(host);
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
        setTimeout(function () {
            if (host.getAttribute('data-oc-note-cancel') === '1') {
                host.removeAttribute('data-oc-note-cancel');
                return;
            }
            if (editor.classList.contains('d-none')) return;
            confirmCellNote(host);
        }, 0);
    }, true);

    // Enter uvek potvrđuje i zatvara (i na document nivou, da ne propadne).
    function onCellInputKey(e) {
        const input = e.target && e.target.closest && e.target.closest('.js-oc-cell-input');
        if (!input || !grid.contains(input)) return;
        const key = e.key || '';
        const isEnter = key === 'Enter' || e.keyCode === 13;
        const isEsc = key === 'Escape' || e.keyCode === 27;
        if (isEsc) {
            e.preventDefault();
            e.stopPropagation();
            const host = input.closest('td');
            const editor = input.closest('.js-oc-cell-editor');
            const note = host ? host.querySelector('.js-oc-cell-note') : null;
            const noteTextEl = note ? note.querySelector('.js-oc-cell-note-text') : null;
            input.value = input.getAttribute('data-oc-original')
                || (noteTextEl ? noteTextEl.textContent : (note ? note.textContent : ''));
            if (host) host.setAttribute('data-oc-note-cancel', '1');
            if (editor) editor.classList.add('d-none');
            input.blur();
            return;
        }
        if (isEnter && !e.shiftKey) {
            e.preventDefault();
            e.stopPropagation();
            if (typeof e.stopImmediatePropagation === 'function') e.stopImmediatePropagation();
            const host = input.closest('td');
            if (host) confirmCellNote(host);
        }
    }
    // Samo na gridu — document+grid capture je ranije dva puta gasio Enter.
    grid.addEventListener('keydown', onCellInputKey, true);
    // Bid grid ćelije (osim JM/količine): ako postoji izmena, prikaži je umesto originala.
    // JM/količina: original + izmena ostaju oba vidljiva (oc-cell-has-izmena).
    grid.querySelectorAll('td[data-oc-bid-grid-cell="1"]').forEach(function (host) {
        if (host.classList.contains('oc-cell-has-izmena')) return;
        const kind = host.getAttribute('data-bid-kind') || '';
        if (kind === 'kolicina' || kind === 'jm') return;
        const note = host.querySelector('.js-oc-cell-note');
        const value = host.querySelector('.js-oc-bid-grid-value');
        const noteTextEl = note ? note.querySelector('.js-oc-cell-note-text') : null;
        const saved = noteTextEl
            ? String(noteTextEl.textContent || '').trim()
            : (note ? String(note.textContent || '').trim() : '');
        if (value && saved !== '') value.textContent = saved;
    });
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
    const parseAmountText = window.ocParseAmountText;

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
        window.ocRecountFileFill = recountFileFill;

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

        function normalizedSheetName(sheet) {
            return String(sheet || '').replace(/^F\d+:\s*/i, '').trim().toLocaleLowerCase();
        }

        function bidSheetVisibilityAllows(tr) {
            const sheetEyes = document.querySelectorAll('.js-oc-bid-sheet-eye');
            if (!sheetEyes.length) return true;
            const rowFile = String(tr.getAttribute('data-predmer-file') || '');
            const rowSheet = normalizedSheetName(tr.getAttribute('data-source-sheet'));
            const applicable = [];
            sheetEyes.forEach((eye) => {
                const row = eye.closest('.js-oc-bid-sheet-row');
                const checkbox = row ? row.querySelector('input[type="checkbox"][name^="bid_sheets["]') : null;
                if (!checkbox || !checkbox.checked) return;
                const targetFile = String(eye.getAttribute('data-predmer-file') || '');
                const targetSheet = normalizedSheetName(eye.getAttribute('data-predmer-sheet'));
                if (targetFile && targetFile !== rowFile) return;
                if (targetSheet && targetSheet !== rowSheet) return;
                applicable.push(eye);
            });
            return applicable.length === 0 || applicable.some((eye) => eye.getAttribute('data-hidden') !== '1');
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
            const hiddenBidSheets = Array.from(document.querySelectorAll('.js-oc-bid-sheet-eye[data-hidden="1"]'))
                .map((btn) => btn.getAttribute('data-view-key') || '')
                .filter(Boolean);
            return {
                hidden_bid_ids: hiddenBids,
                hidden_files: hiddenFiles,
                hidden_bid_sheets: hiddenBidSheets,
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
            const hiddenBidSheets = new Set((viewPrefs.hidden_bid_sheets || []).map(String));
            document.querySelectorAll('.js-oc-bid-sheet-eye').forEach((btn) => {
                setBidSheetEye(btn, hiddenBidSheets.has(String(btn.getAttribute('data-view-key') || '')));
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

        function setBidSheetEye(btn, hidden) {
            const icon = btn.querySelector('i');
            btn.setAttribute('data-hidden', hidden ? '1' : '0');
            btn.title = hidden ? 'Prikaži pozicije ovog sheeta' : 'Sakrij pozicije ovog sheeta';
            btn.setAttribute('aria-label', btn.title);
            btn.classList.toggle('text-success', !hidden);
            btn.classList.toggle('text-dark', hidden);
            if (icon) {
                icon.classList.toggle('bi-eye', !hidden);
                icon.classList.toggle('bi-eye-slash', hidden);
            }
        }

        function syncBidSheetEyeAvailability(row) {
            const checkbox = row.querySelector('input[type="checkbox"][name^="bid_sheets["]');
            const eye = row.querySelector('.js-oc-bid-sheet-eye');
            if (!checkbox || !eye) return;
            const available = checkbox.checked;
            eye.disabled = !available;
            eye.classList.toggle('d-none', !available);
        }

        document.querySelectorAll('.js-oc-bid-sheet-eye').forEach((btn) => {
            btn.addEventListener('click', () => {
                if (btn.disabled) return;
                setBidSheetEye(btn, btn.getAttribute('data-hidden') !== '1');
                applyRowVisibility();
                scheduleSaveViewPrefs();
            });
        });
        document.querySelectorAll('.js-oc-bid-sheet-row').forEach((row) => {
            const checkbox = row.querySelector('input[type="checkbox"][name^="bid_sheets["]');
            if (!checkbox) return;
            syncBidSheetEyeAvailability(row);
            checkbox.addEventListener('change', () => {
                syncBidSheetEyeAvailability(row);
                applyRowVisibility();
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
                tr.style.display = (kindOk && fileOk && bidSheetVisibilityAllows(tr)) ? '' : 'none';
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
            if (!gridRootBoot) return;
            gridRootBoot.addEventListener('click', function (e) {
                const btn = e.target.closest('[data-oc-sheet-tab]');
                const tabs = btn ? btn.closest('#oc-sheet-tabs') : null;
                if (!btn || !tabs || !gridRootBoot.contains(btn)) return;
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
            btn.addEventListener('click', async () => {
                const f = btn.getAttribute('data-cmp-filter') || 'all';
                // „Fali rad/materijal/količina“: kao pretraga — označi i skroluj na te redove (↑↓ / F3).
                if (f === 'fali_materijal') {
                    btn.disabled = true;
                    try {
                        if (typeof window.ocEnsureAllGridRows === 'function' && window.ocGridHasMoreRows && window.ocGridHasMoreRows()) {
                            await window.ocEnsureAllGridRows('Učitavam redove sa nepotpunim pokrićem…');
                        }
                        if (typeof window.ocNavigateGapRows === 'function') {
                            const n = window.ocNavigateGapRows();
                            if (!n) {
                                flashAutosave('Nema pozicija sa nepotpunim pokrićem');
                            }
                        }
                    } finally {
                        btn.disabled = false;
                    }
                    return;
                }
                // Ostali filteri sakrivaju DOM redove — učitaj ostatak ako treba.
                if (f !== 'all' && typeof window.ocEnsureAllGridRows === 'function' && window.ocGridHasMoreRows && window.ocGridHasMoreRows()) {
                    btn.disabled = true;
                    await window.ocEnsureAllGridRows('Učitavam sve redove za filter…');
                    btn.disabled = false;
                }
                activeKindFilter = f;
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
            let valueColSaving = false;
            let valueColDirty = false;
            const valueColHint = valueColumnsForm.querySelector('.js-oc-value-columns-hint');
            function flashValueColHint(text, ok) {
                if (!valueColHint) return;
                valueColHint.textContent = text;
                valueColHint.classList.toggle('text-success', !!ok);
                valueColHint.classList.toggle('text-danger', ok === false);
                valueColHint.classList.toggle('text-muted', ok !== true && ok !== false);
            }
            function saveValueColumnsNow() {
                if (valueColSaving) {
                    valueColDirty = true;
                    return;
                }
                valueColSaving = true;
                valueColDirty = false;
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
                        flashAutosave(data.opis_rematched
                            ? 'Sačuvano — osveži stranicu za novo uparivanje'
                            : 'Sačuvano — osveži stranicu za grid');
                        // Bez reload-a: izmene su u pozadini; grid se vidi posle ručnog refresh-a.
                    })
                    .catch(() => flashValueColHint('Nije sačuvano', false))
                    .finally(() => {
                        valueColSaving = false;
                        if (valueColDirty) {
                            valueColDirty = false;
                            saveValueColumnsNow();
                        }
                    });
            }
            window.addEventListener('beforeunload', function (e) {
                if (valueColSaving || valueColDirty || document.querySelector('[data-oc-note-saving="1"]')) {
                    e.preventDefault();
                    e.returnValue = '';
                }
            });
            function paintPriceFormula() {
                const opis = valueColumnsForm.querySelector('[name="formula_opis"]');
                const jc = valueColumnsForm.querySelector('[name="formula_jedinicna"]');
                const jcRad = valueColumnsForm.querySelector('[name="formula_jedinicna_rad"]');
                const jcMat = valueColumnsForm.querySelector('[name="formula_jedinicna_materijal"]');
                const kol = valueColumnsForm.querySelector('[name="formula_kolicina"]');
                const uk = valueColumnsForm.querySelector('[name="formula_ukupno"]');
                const dualMode = valueColumnsForm.querySelector('[name="dual_jc_mode"]:checked');
                const isSplit = !!(dualMode && dualMode.value === 'split');
                const opisLabel = opis && opis.selectedOptions[0] ? opis.selectedOptions[0].text : '—';
                const jcLabel = jc && jc.selectedOptions[0] ? jc.selectedOptions[0].text : '—';
                const kolLabel = kol && kol.selectedOptions[0] ? kol.selectedOptions[0].text : 'količina';
                const ukLabel = uk && uk.selectedOptions[0] ? uk.selectedOptions[0].text : '—';
                const jcRadLabel = jcRad && jcRad.value && jcRad.selectedOptions[0] ? jcRad.selectedOptions[0].text : '—';
                const jcMatLabel = jcMat && jcMat.value && jcMat.selectedOptions[0] ? jcMat.selectedOptions[0].text : '—';
                valueColumnsForm.querySelectorAll('.js-oc-formula-opis').forEach((el) => {
                    el.textContent = !opis || opis.value === '' ? '—' : opisLabel;
                });
                valueColumnsForm.querySelectorAll('.js-oc-formula-jc').forEach((el) => {
                    el.textContent = !jc || jc.value === '' ? '—' : jcLabel;
                });
                valueColumnsForm.querySelectorAll('.js-oc-formula-jc-total').forEach((el) => {
                    el.textContent = !jc || jc.value === '' ? 'jedinična cena' : jcLabel;
                });
                valueColumnsForm.querySelectorAll('.js-oc-formula-kol').forEach((el) => {
                    el.textContent = !kol || kol.value === '' ? 'količina' : kolLabel;
                });
                valueColumnsForm.querySelectorAll('.js-oc-formula-uk').forEach((el) => {
                    el.textContent = !uk || uk.value === '' ? '—' : ukLabel;
                });
                const extra = valueColumnsForm.querySelector('.js-oc-dual-formula-extra');
                if (extra) {
                    extra.style.display = isSplit ? '' : 'none';
                }
                const radEl = valueColumnsForm.querySelector('.js-oc-formula-jc-rad');
                if (radEl) radEl.textContent = jcRadLabel;
                const matEl = valueColumnsForm.querySelector('.js-oc-formula-jc-mat');
                if (matEl) matEl.textContent = jcMatLabel;
                const modeEl = valueColumnsForm.querySelector('.js-oc-dual-mode');
                if (modeEl) {
                    modeEl.textContent = isSplit ? 'uparivanje' : 'zbir u jednu JC';
                }
                const splitCols = valueColumnsForm.querySelector('.js-oc-dual-split-cols');
                if (splitCols) {
                    splitCols.style.opacity = isSplit ? '1' : '0.55';
                }
            }
            valueColumnsForm.addEventListener('change', function (e) {
                if (!e.target) return;
                const formulaNames = [
                    'formula_opis', 'formula_jedinicna', 'formula_jedinicna_rad',
                    'formula_jedinicna_materijal', 'formula_kolicina', 'formula_ukupno', 'dual_jc_mode'
                ];
                if (formulaNames.includes(e.target.name)) {
                    paintPriceFormula();
                }
                if (e.target.type !== 'checkbox' && e.target.type !== 'radio' && e.target.tagName !== 'SELECT') return;
                saveValueColumnsNow();
            });
            valueColumnsForm.addEventListener('submit', function (e) {
                e.preventDefault();
                saveValueColumnsNow();
            });
        }

        const obradaBtn = document.getElementById('oc-download-obrada');
        const obradaForm = document.getElementById('oc-obrada-download-form');
        function collectVisibleLineIds() {
            const ids = [];
            document.querySelectorAll('#oc-cmp-scroll .js-cmp-row').forEach((tr) => {
                if (tr.style.display === 'none') return;
                const id = tr.getAttribute('data-line-id');
                if (id) ids.push(id);
            });
            return ids;
        }
        if (obradaBtn && obradaForm) {
            obradaBtn.addEventListener('click', () => {
                const idsHost = document.getElementById('oc-obrada-line-ids');
                if (!idsHost) return;
                idsHost.innerHTML = '';
                const ids = collectVisibleLineIds();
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

        const exportBidForm = document.getElementById('oc-export-bid-prices-form');
        const exportBidIdInput = document.getElementById('oc-export-bid-id');
        const exportBidLineHost = document.getElementById('oc-export-bid-line-ids');
        document.querySelectorAll('.js-oc-export-bid-prices').forEach((btn) => {
            btn.addEventListener('click', () => {
                if (!exportBidForm || !exportBidIdInput || !exportBidLineHost) return;
                const bidId = btn.getAttribute('data-bid-id');
                if (!bidId) return;
                exportBidIdInput.value = bidId;
                exportBidLineHost.innerHTML = '';
                collectVisibleLineIds().forEach((id) => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'line_ids[]';
                    input.value = id;
                    exportBidLineHost.appendChild(input);
                });
                exportBidForm.submit();
            });
        });

        (function bootRefreshListaDocs() {
            const card = document.getElementById('oc-add-bid-card');
            const body = document.getElementById('oc-add-bid-body');
            const btn = card && card.querySelector('.js-oc-refresh-lista-docs');
            if (!card || !body || !btn) return;
            const url = card.getAttribute('data-available-docs-url') || '';
            const addUrl = card.getAttribute('data-add-bids-url') || '';
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

            function renderDocs(docs) {
                if (!Array.isArray(docs) || docs.length === 0) {
                    body.innerHTML = '<p class="small text-muted mb-0 js-oc-add-bid-empty">Nema novih dokumenata sa liste upita za ovaj tender.</p>';
                    return;
                }
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = addUrl;
                form.className = 'js-oc-add-bid-form';
                const token = document.createElement('input');
                token.type = 'hidden';
                token.name = '_token';
                token.value = csrfToken;
                form.appendChild(token);
                const label = document.createElement('label');
                label.className = 'form-label small mb-1';
                label.setAttribute('for', 'oc-add-docs');
                label.textContent = 'Dokumenti sa liste upita';
                form.appendChild(label);
                const select = document.createElement('select');
                select.id = 'oc-add-docs';
                select.name = 'selected_dokument_ids[]';
                select.className = 'form-select form-select-sm mb-2';
                select.multiple = true;
                select.size = 6;
                docs.forEach(function (doc) {
                    const opt = document.createElement('option');
                    opt.value = String(doc.dokument_id || '');
                    opt.textContent = doc.option_label || doc.file_name || ('dokument-' + doc.dokument_id);
                    select.appendChild(opt);
                });
                form.appendChild(select);
                const submit = document.createElement('button');
                submit.type = 'submit';
                submit.className = 'btn btn-sm btn-dark';
                submit.textContent = 'Dodaj u obradu';
                form.appendChild(submit);
                const hint = document.createElement('span');
                hint.className = 'small text-muted ms-2';
                hint.textContent = 'Izabrane cene ostaju. Drži Ctrl za više dokumenata.';
                form.appendChild(hint);
                body.replaceChildren(form);
            }

            btn.addEventListener('click', function () {
                if (!url) return;
                const panel = document.getElementById('oc-add-bid-panel');
                if (panel && !panel.classList.contains('show') && window.bootstrap?.Collapse) {
                    window.bootstrap.Collapse.getOrCreateInstance(panel, { toggle: false }).show();
                }
                btn.disabled = true;
                const icon = btn.querySelector('.bi');
                if (icon) icon.classList.add('oc-spin');
                fetch(url, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin'
                })
                    .then(function (res) {
                        if (!res.ok) throw new Error('Osvežavanje nije uspelo.');
                        return res.json();
                    })
                    .then(function (data) {
                        renderDocs(data.docs || []);
                    })
                    .catch(function (err) {
                        alert(err.message || 'Osvežavanje nije uspelo.');
                    })
                    .finally(function () {
                        btn.disabled = false;
                        if (icon) icon.classList.remove('oc-spin');
                    });
            });
        })();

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
                if (reason === 'kolicina') {
                    text.textContent = 'Količina ponude ne pokriva predmer';
                } else if (reason === 'izvodjenje+kolicina') {
                    text.textContent = 'Samo materijal — fali izvođenje + količina';
                } else if (reason === 'materijal+kolicina') {
                    text.textContent = 'Samo rad — fali materijal + količina';
                } else if (reason === 'izvodjenje') {
                    text.textContent = 'Samo materijal — fali izvođenje';
                } else {
                    text.textContent = 'Samo rad — fali materijal';
                }
            }
        }

        function faliReasonFromData(data) {
            const kol = !!data.fali_kolicina;
            const izv = !!data.fali_izvodjenje;
            const mat = !!data.fali_materijal;
            if (kol && izv) return 'izvodjenje+kolicina';
            if (kol && mat) return 'materijal+kolicina';
            if (kol) return 'kolicina';
            if (izv) return 'izvodjenje';
            return 'materijal';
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
                    const badge = document.createElement('button');
                    badge.type = 'button';
                    badge.className = 'badge text-bg-warning ms-1 border-0 js-oc-gap-jump';
                    badge.title = 'Idi na poziciju';
                    if (g.line_id) badge.setAttribute('data-line-id', String(g.line_id));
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
                filterBtn.textContent = 'Fali rad, materijal ili količina (' + n + ')';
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

        function fiShort(n) {
            const t = fiBadgeText(n);
            return t ? t.replace(/^FI\s+/, '') : '—';
        }

        function splitComboText(split) {
            if (!split || !split.rad || !split.mat) return '';
            return 'Rad ' + fiShort(split.rad.fi) + ' + Mat ' + fiShort(split.mat.fi);
        }

        function paintFiBadges(tr, margin) {
            const host = tr.querySelector('[data-oc-nulta="fi"]');
            if (!host) return;
            let text = fiBadgeText(margin);
            if (!text && gridRootBoot) {
                const fallback = gridRootBoot.getAttribute('data-margin-percent') || '';
                if (fallback !== '') text = fiBadgeText(fallback);
            }
            host.replaceChildren();
            if (!text) {
                const empty = document.createElement('span');
                empty.className = 'text-muted js-oc-fi-edit';
                empty.setAttribute('role', 'button');
                empty.tabIndex = 0;
                empty.title = 'Unesi FI % na nultu jediničnu';
                empty.textContent = 'nije unesen';
                host.appendChild(empty);
                tr.setAttribute('data-applied-fi', '');
                return;
            }
            const badge = document.createElement('span');
            badge.className = 'oc-fi-badge js-oc-fi-badge js-oc-fi-edit';
            badge.setAttribute('role', 'button');
            badge.tabIndex = 0;
            badge.title = 'FI na nultu jediničnu';
            badge.textContent = text;
            host.appendChild(badge);
            tr.setAttribute('data-applied-fi', String(margin));
        }
        window.ocPaintFiBadges = paintFiBadges;

        function readFiSplit(tr) {
            if (!tr) return null;
            const raw = tr.getAttribute('data-fi-split') || '';
            if (!raw) return null;
            try {
                const data = JSON.parse(raw);
                if (!data || !data.rad || !data.mat) return null;
                const radFi = Number(data.rad.fi);
                const matFi = Number(data.mat.fi);
                if (!Number.isFinite(radFi) || !Number.isFinite(matFi)) return null;
                if (Math.abs(radFi - matFi) < 0.0001) return null;
                return data;
            } catch (e) {
                return null;
            }
        }

        function moneyText(n) {
            const v = Number(n);
            return Number.isFinite(v) ? fmt(v) : '—';
        }

        function bidHeading(id) {
            if (!id) return '';
            const th = document.querySelector('#cmp-table th[data-bid-id="' + id + '"]');
            if (!th) return '';
            return String(th.innerText || '').replace(/\s+/g, ' ').trim().slice(0, 80);
        }

        function appendRecalcRow(tbody, role, label, unit, fi, out) {
            const tr = document.createElement('tr');
            [role, label || '', moneyText(unit), fiShort(fi), moneyText(out)].forEach(function (value, index) {
                const td = document.createElement('td');
                if (index >= 2) td.className = 'text-end';
                td.textContent = value;
                tr.appendChild(td);
            });
            tbody.appendChild(tr);
        }

        function openPriceRecalc(tr, data) {
            const modalEl = document.getElementById('ocPriceRecalcModal');
            const body = document.getElementById('oc-recalc-body');
            if (!modalEl || !body || !tr) return;
            const direct = !!(data && data.predmer_entry);
            const split = direct
                ? null
                : ((data && data.fi_split && data.fi_split.rad && data.fi_split.mat)
                    ? data.fi_split
                    : readFiSplit(tr));
            const composed = (data && data.composed) || {};
            const title = modalEl.querySelector('.modal-title');
            if (title) {
                title.textContent = 'Nulta jedinična bez FI, pa jedan FI na taj zbir';
            }
            body.replaceChildren();
            const table = document.createElement('table');
            table.className = 'table table-sm mb-3';
            const thead = document.createElement('thead');
            const head = document.createElement('tr');
            ['Uloga', 'Ponuda', 'JC pre FI', 'FI', 'Posle FI'].forEach(function (label, index) {
                const th = document.createElement('th');
                if (index >= 2) th.className = 'text-end';
                th.textContent = label;
                head.appendChild(th);
            });
            thead.appendChild(head);
            table.appendChild(thead);
            const tbody = document.createElement('tbody');
            const lines = data && Array.isArray(data.recalc_lines) ? data.recalc_lines : [];
            if (direct && !lines.length) {
                const entered = data.predmer_cena != null && data.predmer_cena !== ''
                    ? data.predmer_cena
                    : composed.cena;
                appendRecalcRow(tbody, 'Predmer', 'Unos u ćeliju', entered, null, entered);
            } else if (lines.length) {
                lines.forEach(function (row) {
                    appendRecalcRow(tbody, row.role || '', row.label, row.unit, row.fi, row.out);
                });
            } else if (split && split.rad && split.mat) {
                appendRecalcRow(tbody, 'Rad', split.rad.label, split.rad.unit, split.rad.fi, split.rad.out);
                appendRecalcRow(tbody, 'Materijal', split.mat.label, split.mat.unit, split.mat.fi, split.mat.out);
            } else {
                const bidId = composed.source_bid_id
                    || tr.getAttribute('data-selected-bid')
                    || tr.getAttribute('data-selected-rad')
                    || tr.getAttribute('data-selected-mat')
                    || '';
                let role = 'Cela';
                if (bidId && String(bidId) === String(tr.getAttribute('data-selected-rad') || '')) role = 'Rad';
                if (bidId && String(bidId) === String(tr.getAttribute('data-selected-mat') || '')) role = 'Materijal';
                const raw = data && (data.rucna_cena != null && data.rucna_cena !== ''
                    ? data.rucna_cena
                    : data.offer_cena);
                const unit = (raw != null && raw !== '') ? raw : tr.getAttribute('data-offer-unit');
                const fi = composed.margin_percent != null ? composed.margin_percent : tr.getAttribute('data-applied-fi');
                const out = composed.cena != null && composed.cena !== ''
                    ? composed.cena
                    : tr.getAttribute('data-composed-cena');
                appendRecalcRow(tbody, role, bidHeading(bidId), unit, fi, out);
            }
            table.appendChild(tbody);
            body.appendChild(table);
            const unit = (composed.nulta_sa_fi != null && composed.nulta_sa_fi !== '')
                ? composed.nulta_sa_fi
                : ((direct && data.predmer_cena != null && data.predmer_cena !== '')
                    ? data.predmer_cena
                    : tr.getAttribute('data-composed-cena'));
            const qtyForUk = parseAmountText(tr.getAttribute('data-oc-kolicina') || '');
            const uk = (Number.isFinite(Number(unit)) && Number.isFinite(qtyForUk))
                ? Number(unit) * qtyForUk
                : tr.getAttribute('data-composed-ukupno');
            const unitP = document.createElement('p');
            unitP.className = 'mb-1';
            unitP.innerHTML = '<strong>Predmer, jedinična sa FI:</strong> ';
            unitP.appendChild(document.createTextNode(moneyText(unit)));
            const ukP = document.createElement('p');
            ukP.className = 'mb-1';
            ukP.innerHTML = '<strong>Ukupno reda:</strong> ';
            ukP.appendChild(document.createTextNode(moneyText(uk)));
            const note = document.createElement('p');
            note.className = 'small text-muted mb-0';
            note.innerHTML = 'Excel veze i rekapitulacija čekaju dugme <strong>Obradi formule</strong>.';
            body.appendChild(unitP);
            body.appendChild(ukP);
            body.appendChild(note);
            if (!window.bootstrap || !window.bootstrap.Modal) return;
            const waitFor = ['ocDigitronModal', 'ocPredmerFiModal'];
            for (let i = 0; i < waitFor.length; i++) {
                const other = document.getElementById(waitFor[i]);
                const otherModal = other ? window.bootstrap.Modal.getInstance(other) : null;
                if (other && otherModal && other.classList.contains('show')) {
                    other.addEventListener('hidden.bs.modal', function once() {
                        other.removeEventListener('hidden.bs.modal', once);
                        window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
                    });
                    return;
                }
            }
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
        window.ocOpenPriceRecalc = openPriceRecalc;

        function parseIdList(raw) {
            if (Array.isArray(raw)) {
                return raw.map((v) => String(parseInt(v, 10))).filter((v) => v && v !== 'NaN');
            }
            const text = String(raw || '').trim();
            if (!text) return [];
            return text.split(',').map((v) => String(parseInt(v, 10))).filter((v) => v && v !== 'NaN');
        }

        function paintRow(tr, slots) {
            const combinedIds = parseIdList(
                (slots && (slots.combined_ids || slots.combinedIds))
                || (slots && slots.combined ? [slots.combined] : [])
            );
            const radIds = parseIdList(
                (slots && (slots.rad_ids || slots.radIds))
                || (slots && slots.rad ? [slots.rad] : [])
            );
            const matIds = parseIdList(
                (slots && (slots.materijal_ids || slots.materijalIds || slots.mat_ids))
                || (slots && slots.materijal ? [slots.materijal] : [])
            );
            const combined = combinedIds[0] || '';
            const rad = radIds[0] || '';
            const mat = matIds[0] || '';
            tr.setAttribute('data-selected-bid', combined);
            tr.setAttribute('data-selected-rad', rad);
            tr.setAttribute('data-selected-mat', mat);
            tr.setAttribute('data-selected-bids', combinedIds.join(','));
            tr.setAttribute('data-selected-rads', radIds.join(','));
            tr.setAttribute('data-selected-mats', matIds.join(','));
            if (slots && Array.isArray(slots.qty_short_bid_ids)) {
                tr.setAttribute('data-qty-short-bids', slots.qty_short_bid_ids.map((v) => String(v)).join(','));
            }
            tr.classList.toggle('oc-row-selected-price', !!(combinedIds.length || radIds.length || matIds.length));
            tr.querySelectorAll('.js-oc-pick').forEach((td) => {
                td.classList.remove('oc-picked', 'oc-picked-predmer', 'oc-picked-rad', 'oc-picked-mat');
                const bid = td.getAttribute('data-bid-id') ?? '';
                const kind = td.getAttribute('data-bid-kind') || '';
                const jcRole = td.getAttribute('data-oc-jc-role') || '';
                const bidType = td.getAttribute('data-bid-type') || '';
                const isPredmerPick = td.classList.contains('oc-pick-predmer');
                if (isPredmerPick && !combinedIds.length && !radIds.length && !matIds.length && bid === '') {
                    td.classList.add('oc-picked-predmer');
                } else if (!isPredmerPick && kind === 'cena' && bid !== '') {
                    if (jcRole === 'cena_rad' || (jcRole === 'cena' && bidType === 'rad')) {
                        if (radIds.indexOf(bid) >= 0) td.classList.add('oc-picked-rad');
                    } else if (jcRole === 'cena_materijal' || (jcRole === 'cena' && bidType === 'materijal')) {
                        if (matIds.indexOf(bid) >= 0) td.classList.add('oc-picked-mat');
                    } else if (combinedIds.indexOf(bid) >= 0) {
                        td.classList.add('oc-picked');
                    }
                }
                const removeButton = td.querySelector('.js-oc-remove-selected-price');
                if (removeButton) {
                    removeButton.classList.toggle('d-none', !td.matches('.oc-picked, .oc-picked-rad, .oc-picked-mat'));
                }
            });
            paintQtyShortBadges(tr);
        }

        function paintPredmerAfterRemoval(tr, state) {
            if (!tr || !state) return;
            const role = state.role || 'cena';
            const setValue = function (selector, raw) {
                tr.querySelectorAll(selector).forEach(function (el) {
                    const text = raw === null || raw === undefined || raw === ''
                        ? '—'
                        : fmtPrice(raw);
                    el.textContent = text;
                    el.setAttribute('data-oc-original', text);
                });
            };
            const priceCells = 'td.oc-pick-predmer .js-oc-cell-value[data-oc-predmer-kind="cena"], td.oc-pick-predmer .js-oc-cell-value[data-oc-predmer-kind="cena_rad"], td.oc-pick-predmer .js-oc-cell-value[data-oc-predmer-kind="cena_materijal"]';
            tr.querySelectorAll(priceCells).forEach(function (el) {
                const kind = el.getAttribute('data-oc-jc-role')
                    || el.getAttribute('data-oc-predmer-kind')
                    || 'cena';
                if (kind === role) {
                    setValueSelector(el, null);
                } else if (role !== 'cena' && kind === 'cena') {
                    setValueSelector(el, state.cena);
                }
            });
            setValue('td.oc-pick-predmer .js-oc-cell-value[data-oc-predmer-kind="ukupno"]', state.ukupno);
            tr.setAttribute('data-composed-cena', state.cena == null ? '' : String(state.cena));
            tr.setAttribute('data-composed-ukupno', state.ukupno == null ? '' : String(state.ukupno));

            function setValueSelector(el, raw) {
                const text = raw === null || raw === undefined || raw === ''
                    ? '—'
                    : fmtPrice(raw);
                el.textContent = text;
                el.setAttribute('data-oc-original', text);
            }
        }

        function paintQtyShortBadges(tr) {
            const shortIds = parseIdList(tr.getAttribute('data-qty-short-bids') || '');
            const picked = parseIdList([
                ...(tr.getAttribute('data-selected-bids') || '').split(','),
                ...(tr.getAttribute('data-selected-rads') || '').split(','),
                ...(tr.getAttribute('data-selected-mats') || '').split(',')
            ].join(','));
            const predmerKol = tr.getAttribute('data-oc-kolicina') || '';
            tr.querySelectorAll('td[data-bid-kind="kolicina"]').forEach((td) => {
                const bid = String(td.getAttribute('data-bid-col') || '');
                let badge = td.querySelector('.js-oc-qty-short');
                const show = bid !== '' && shortIds.indexOf(bid) >= 0 && picked.indexOf(bid) >= 0;
                if (!show) {
                    if (badge) badge.remove();
                    return;
                }
                const qtyEl = td.querySelector('.js-oc-bid-grid-value');
                const offerKol = qtyEl ? String(qtyEl.textContent || '').trim() : '—';
                if (!badge) {
                    badge = document.createElement('div');
                    badge.className = 'js-oc-qty-short mt-1';
                    badge.innerHTML = '<span class="badge text-bg-warning" title="Količina ponude ne pokriva predmer"></span>';
                    td.appendChild(badge);
                }
                const label = badge.querySelector('.badge');
                if (label) label.textContent = offerKol + ' / ' + (predmerKol !== '' ? predmerKol : '—');
            });
        }

        function syncPredmerFromComposed(tr, composed) {
            if (gridRootBoot && gridRootBoot.getAttribute('data-hide-predmer-prices') === '1') return;
            // Izbor može biti na redu (data-selected-*) i kad composer vrati source_bid_id=null.
            const rowPicked = !!(tr.getAttribute('data-selected-bid')
                || tr.getAttribute('data-selected-rad')
                || tr.getAttribute('data-selected-mat')
                || tr.getAttribute('data-selected-bids')
                || tr.getAttribute('data-selected-rads')
                || tr.getAttribute('data-selected-mats'));
            const composedBid = composed && (composed.source_bid_id
                || (Array.isArray(composed.source_bid_ids) && composed.source_bid_ids[0])
                || null);
            const pickedOffer = !!(composedBid || rowPicked);
            const unitOut = (composed && composed.nulta_sa_fi != null && composed.nulta_sa_fi !== '')
                ? composed.nulta_sa_fi
                : (composed && composed.cena != null && composed.cena !== '' ? composed.cena : null);
            if (pickedOffer && unitOut !== null && unitOut !== undefined && unitOut !== '') {
                tr.setAttribute('data-composed-cena', String(unitOut));
            } else if (!pickedOffer) {
                tr.setAttribute('data-composed-cena', '');
            }
            if (pickedOffer && composed && composed.ukupno !== null && composed.ukupno !== undefined && composed.ukupno !== '') {
                tr.setAttribute('data-composed-ukupno', String(composed.ukupno));
            } else if (!pickedOffer) {
                tr.setAttribute('data-composed-ukupno', '');
            }
            const nultaJc = tr.querySelector('[data-oc-nulta="cena"] .js-oc-nulta-value');
            const nultaUk = tr.querySelector('[data-oc-nulta="ukupno"] .js-oc-nulta-ukupno');
            if (nultaJc || nultaUk) {
                const raw = (composed && composed.nulta_cena !== undefined && composed.nulta_cena !== null && composed.nulta_cena !== '')
                    ? composed.nulta_cena
                    : (pickedOffer && composed ? composed.cena : null);
                const rawUk = (composed && composed.nulta_ukupno !== undefined && composed.nulta_ukupno !== null && composed.nulta_ukupno !== '')
                    ? composed.nulta_ukupno
                    : null;
                if (nultaJc) nultaJc.textContent = (raw === null || raw === undefined || raw === '') ? '—' : fmt(raw);
                if (nultaUk) nultaUk.textContent = (rawUk === null || rawUk === undefined || rawUk === '') ? '—' : fmt(rawUk);
                const fiCell = tr.querySelector('[data-oc-nulta="fi"] .js-oc-fi-badge');
                if (fiCell && composed && composed.nulta_fi !== null && composed.nulta_fi !== undefined && composed.nulta_fi !== '') {
                    const n = Number(composed.nulta_fi);
                    fiCell.textContent = 'FI ' + (Number.isFinite(n) ? String(n).replace('.', ',') : String(composed.nulta_fi)) + '%';
                }
                if (pickedOffer && raw !== null && raw !== undefined && raw !== '') {
                    tr.setAttribute('data-nulta-cena', String(raw));
                } else if (!pickedOffer) {
                    tr.setAttribute('data-nulta-cena', '');
                }
                let saFi = (composed && composed.nulta_sa_fi !== undefined && composed.nulta_sa_fi !== null && composed.nulta_sa_fi !== '')
                    ? Number(composed.nulta_sa_fi)
                    : NaN;
                if (!Number.isFinite(saFi) && unitOut !== null && unitOut !== undefined && unitOut !== '') {
                    saFi = Number(unitOut);
                }
                if (!Number.isFinite(saFi) && raw !== null && raw !== undefined && raw !== '') {
                    const fiNow = (composed && composed.nulta_fi !== undefined && composed.nulta_fi !== null && composed.nulta_fi !== '')
                        ? Number(composed.nulta_fi)
                        : parseAmountText(tr.getAttribute('data-applied-fi') || '');
                    saFi = Number.isFinite(fiNow) ? Number(raw) * (1 + fiNow / 100) : Number(raw);
                }
                const qtyNow = parseAmountText(tr.getAttribute('data-oc-kolicina') || '');
                const targetRoleNulta = (composed && composed.jc_role) ? composed.jc_role : 'cena';
                const partRadN = composed && composed.cena_rad != null && composed.cena_rad !== '' ? Number(composed.cena_rad) : NaN;
                const partMatN = composed && composed.cena_materijal != null && composed.cena_materijal !== '' ? Number(composed.cena_materijal) : NaN;
                tr.querySelectorAll('.js-oc-cell-value[data-oc-predmer-kind="cena"], .js-oc-cell-value[data-oc-predmer-kind="cena_rad"], .js-oc-cell-value[data-oc-predmer-kind="cena_materijal"], .js-oc-cell-value[data-oc-predmer-kind="ukupno"]').forEach(function (el) {
                    const kind = el.getAttribute('data-oc-predmer-kind');
                    const jcRole = el.getAttribute('data-oc-jc-role') || ((kind === 'cena' || kind === 'cena_rad' || kind === 'cena_materijal') ? kind : '');
                    const original = el.getAttribute('data-oc-original');
                    if (!pickedOffer || !Number.isFinite(saFi)) {
                        if (!pickedOffer) el.textContent = original !== null && original !== '' ? original : '—';
                        return;
                    }
                    if (kind === 'cena' || kind === 'cena_rad' || kind === 'cena_materijal') {
                        if (jcRole === 'cena_rad' || jcRole === 'cena_materijal') {
                            const n = el.closest('td') && el.closest('td').querySelector('.js-oc-cell-note-text');
                            if (n && String(n.textContent || '').trim() !== '') return;
                        }
                        let paint = null;
                        if (jcRole === 'cena_rad' && Number.isFinite(partRadN)) paint = partRadN;
                        else if (jcRole === 'cena_materijal' && Number.isFinite(partMatN)) paint = partMatN;
                        else if (jcRole === 'cena_rad' && targetRoleNulta === 'cena_rad') paint = saFi;
                        else if (jcRole === 'cena_materijal' && targetRoleNulta === 'cena_materijal') paint = saFi;
                        else if (jcRole === 'cena' || jcRole === '') {
                            if (Number.isFinite(partRadN) || Number.isFinite(partMatN)) {
                                paint = (Number.isFinite(partRadN) ? partRadN : 0) + (Number.isFinite(partMatN) ? partMatN : 0);
                            } else if (targetRoleNulta === 'cena' || targetRoleNulta === '') {
                                paint = saFi;
                            }
                        }
                        if (paint !== null && Number.isFinite(paint)) {
                            el.textContent = fmt(paint);
                            el.setAttribute('data-oc-original', fmt(paint));
                            el.classList.add('fw-semibold');
                            const td = el.closest('td');
                            if (td) td.classList.remove('oc-cell-has-izmena');
                        }
                        return;
                    }
                    const ukSa = Number.isFinite(qtyNow) ? saFi * qtyNow : saFi;
                    el.textContent = fmt(ukSa);
                    el.setAttribute('data-oc-original', fmt(ukSa));
                });
                if (pickedOffer && Number.isFinite(saFi)) {
                    tr.setAttribute('data-composed-cena', String(saFi));
                    if (Number.isFinite(qtyNow)) {
                        tr.setAttribute('data-composed-ukupno', String(saFi * qtyNow));
                    }
                }
                return;
            }
            const split = (function () {
                try {
                    const raw = tr.getAttribute('data-fi-split');
                    return raw ? JSON.parse(raw) : null;
                } catch (e) { return null; }
            })();
            const splitRad = split && split.rad && split.rad.out != null ? Number(split.rad.out) : NaN;
            const splitMat = split && split.mat && split.mat.out != null ? Number(split.mat.out) : NaN;
            const partRad = composed.cena_rad != null && composed.cena_rad !== '' ? Number(composed.cena_rad) : splitRad;
            const partMat = composed.cena_materijal != null && composed.cena_materijal !== '' ? Number(composed.cena_materijal) : splitMat;
            const hasPartRad = Number.isFinite(partRad);
            const hasPartMat = Number.isFinite(partMat);
            const targetRole = (composed && composed.jc_role) || 'cena';
            const unitNum = unitOut != null && unitOut !== '' ? Number(unitOut) : NaN;
            tr.querySelectorAll('.js-oc-cell-value[data-oc-predmer-kind="cena"], .js-oc-cell-value[data-oc-predmer-kind="cena_rad"], .js-oc-cell-value[data-oc-predmer-kind="cena_materijal"], .js-oc-cell-value[data-oc-predmer-kind="ukupno"]').forEach((el) => {
                const kind = el.getAttribute('data-oc-predmer-kind');
                const jcRole = el.getAttribute('data-oc-jc-role') || ((kind === 'cena' || kind === 'cena_rad' || kind === 'cena_materijal') ? kind : '');
                const original = el.getAttribute('data-oc-original');
                const td = el.closest('td');
                // Ako ćelija ima izmenu (original + izmena), ne zamenjuj original izabranom cenom.
                const hasIzmena = !!(td && td.classList.contains('oc-cell-has-izmena'));
                let text = original !== null ? original : '—';
                const isJcKind = kind === 'cena' || kind === 'cena_rad' || kind === 'cena_materijal';
                const noteEl = td ? td.querySelector('.js-oc-cell-note-text') : null;
                const hasPartNote = !!(noteEl && String(noteEl.textContent || '').trim() !== '');
                // Ručni upis u rad/materijal: prikaži note/part kao primarni broj (ne ostavljaj precrtan original).
                if (hasPartNote && (jcRole === 'cena_rad' || jcRole === 'cena_materijal')) {
                    const notePrimary = String(noteEl.textContent || '').trim();
                    el.textContent = notePrimary !== '' ? notePrimary : (text === '' || text === null ? '—' : String(text));
                    el.classList.add('fw-semibold');
                    if (td) td.classList.remove('oc-cell-has-izmena');
                    return;
                }
                let writeVal = null;
                if (pickedOffer && isJcKind && !hasIzmena) {
                    if (jcRole === 'cena_rad' && hasPartRad) {
                        writeVal = partRad;
                    } else if (jcRole === 'cena_materijal' && hasPartMat) {
                        writeVal = partMat;
                    } else if (jcRole === 'cena_rad' && targetRole === 'cena_rad' && Number.isFinite(unitNum)) {
                        writeVal = unitNum;
                    } else if (jcRole === 'cena_materijal' && targetRole === 'cena_materijal' && Number.isFinite(unitNum)) {
                        writeVal = unitNum;
                    } else if ((jcRole === 'cena' || jcRole === '') && (hasPartRad || hasPartMat)) {
                        writeVal = (hasPartRad ? partRad : 0) + (hasPartMat ? partMat : 0);
                    } else if ((jcRole === 'cena' || jcRole === '') && (targetRole === 'cena' || targetRole === '') && Number.isFinite(unitNum)) {
                        writeVal = unitNum;
                    }
                }
                if (writeVal !== null && Number.isFinite(writeVal)) {
                    text = fmt(writeVal);
                } else if (!hasIzmena && pickedOffer && kind === 'ukupno' && composed && composed.ukupno !== null && composed.ukupno !== undefined && composed.ukupno !== '') {
                    text = fmt(composed.ukupno);
                } else if (!hasIzmena && pickedOffer && kind === 'ukupno' && (!composed || composed.ukupno === null || composed.ukupno === undefined || composed.ukupno === '')) {
                    const kolEl = tr.querySelector('.js-oc-cell-value[data-oc-predmer-kind="kolicina"]');
                    let kolN = NaN;
                    if (kolEl) {
                        let raw = String(kolEl.textContent || '').replace(/\u00a0/g, '').replace(/\s/g, '');
                        if (raw.indexOf(',') >= 0) raw = raw.replace(/\./g, '').replace(',', '.');
                        kolN = Number(raw);
                    }
                    if (Number.isFinite(unitNum) && Number.isFinite(kolN)) {
                        text = fmt(unitNum * kolN);
                    }
                } else if (hasIzmena && original !== null && original !== '') {
                    text = original;
                }
                el.textContent = text === '' || text === null ? '—' : String(text);
                if (writeVal !== null && Number.isFinite(writeVal)) {
                    el.setAttribute('data-oc-original', String(text));
                    el.classList.add('fw-semibold');
                    if (td) td.classList.remove('oc-cell-has-izmena');
                }
            });
        }

        function restoreSelectedUnitPrices(scope) {
            if (gridRootBoot && gridRootBoot.getAttribute('data-hide-predmer-prices') === '1') return;
            const rows = scope
                ? (scope.matches && scope.matches('tr.js-cmp-row') ? [scope] : scope.querySelectorAll('tr.js-cmp-row'))
                : document.querySelectorAll('#oc-cmp-scroll tr.js-cmp-row');
            Array.from(rows).forEach(function (tr) {
                const picked = tr.getAttribute('data-selected-bid')
                    || tr.getAttribute('data-selected-rad')
                    || tr.getAttribute('data-selected-mat');
                if (!picked) return;
                const lineId = String(tr.getAttribute('data-line-id') || '');
                const nultaRaw = tr.getAttribute('data-nulta-cena') || '';
                const cena = tr.getAttribute('data-composed-cena') || '';
                const ukupno = tr.getAttribute('data-composed-ukupno') || '';
                const pecat = (window.ocPecatLinije && lineId) ? window.ocPecatLinije[lineId] : null;
                const withFi = cena !== ''
                    ? Number(cena)
                    : (pecat && pecat.cena != null && pecat.cena !== '' ? Number(pecat.cena) : null);
                const ukFromPecat = (ukupno === '' && pecat && pecat.ukupno != null && pecat.ukupno !== '')
                    ? Number(pecat.ukupno)
                    : (ukupno === '' ? null : Number(ukupno));
                let partRad = (pecat && pecat.cena_rad != null && pecat.cena_rad !== '') ? Number(pecat.cena_rad) : null;
                let partMat = (pecat && pecat.cena_materijal != null && pecat.cena_materijal !== '') ? Number(pecat.cena_materijal) : null;
                if ((partRad === null || !Number.isFinite(partRad) || partMat === null || !Number.isFinite(partMat))) {
                    try {
                        const split = tr.getAttribute('data-fi-split') ? JSON.parse(tr.getAttribute('data-fi-split')) : null;
                        if (split && split.rad && split.rad.out != null && (partRad === null || !Number.isFinite(partRad))) {
                            partRad = Number(split.rad.out);
                        }
                        if (split && split.mat && split.mat.out != null && (partMat === null || !Number.isFinite(partMat))) {
                            partMat = Number(split.mat.out);
                        }
                    } catch (e) { /* ignore */ }
                }
                let jcRole = 'cena';
                if (tr.getAttribute('data-selected-rad') && !tr.getAttribute('data-selected-bid') && !tr.getAttribute('data-selected-mat')) {
                    jcRole = 'cena_rad';
                } else if (tr.getAttribute('data-selected-mat') && !tr.getAttribute('data-selected-bid') && !tr.getAttribute('data-selected-rad')) {
                    jcRole = 'cena_materijal';
                }
                if (nultaRaw !== '' || withFi !== null || ukFromPecat !== null || partRad !== null || partMat !== null) {
                    syncPredmerFromComposed(tr, {
                        source_bid_id: picked,
                        nulta_cena: nultaRaw === '' ? null : Number(nultaRaw),
                        nulta_sa_fi: withFi,
                        // Predmer JC mora biti sa FI (pečat/izbor), ne sirova nulta.
                        cena: withFi !== null && Number.isFinite(withFi)
                            ? withFi
                            : (nultaRaw === '' ? null : Number(nultaRaw)),
                        ukupno: ukFromPecat,
                        cena_rad: partRad !== null && Number.isFinite(partRad) ? partRad : null,
                        cena_materijal: partMat !== null && Number.isFinite(partMat) ? partMat : null,
                        jc_role: jcRole
                    });
                }
                let fi = tr.getAttribute('data-applied-fi');
                if ((fi === null || fi === '') && pecat && pecat.margin_percent != null && pecat.margin_percent !== '') {
                    fi = String(pecat.margin_percent);
                }
                if (fi === null || fi === '') {
                    fi = (gridRootBoot && gridRootBoot.getAttribute('data-margin-percent')) || '';
                }
                if (fi !== null && fi !== '') paintFiBadges(tr, Number(fi));
            });
        }
        window.ocRestoreSelectedUnitPrices = restoreSelectedUnitPrices;
        document.querySelectorAll('tr.js-cmp-row[data-direct-fi]').forEach(function (tr) {
            const fi = tr.getAttribute('data-direct-fi');
            if (fi === null || fi === '') return;
            const cena = tr.querySelector('[data-oc-predmer-kind="cena"]');
            if (!cena || cena.parentElement.querySelector('.js-oc-fi-badge')) return;
            paintFiBadges(tr, Number(fi));
        });

        let formulaRefreshTimer = null;
        let formulaRefreshSeq = 0;
        let formulaRefreshWaiters = [];
        let formulaHintRestore = null;
        function formulaStatusIsError(text) {
            const t = String(text || '').toLowerCase();
            return t.indexOf('nisu') >= 0 || t.indexOf('grešk') >= 0;
        }
        function formatFormulaDoneStatus(data) {
            if (!data || typeof data !== 'object') return 'Formule gotove';
            const cells = Number(data.cell_count);
            const recap = !!data.recap_included;
            const recapCells = Number(data.recap_cell_count);
            const errors = Array.isArray(data.errors) ? data.errors.filter(Boolean) : [];
            const atRaw = String(data.calculated_at || '');
            let clock = '';
            if (atRaw) {
                const d = new Date(atRaw);
                if (!isNaN(d.getTime())) {
                    clock = String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
                }
            }
            const parts = [errors.length ? 'Formule gotove (upozorenja)' : 'Formule gotove'];
            if (Number.isFinite(cells)) parts.push(cells + ' ćel.');
            if (recap) {
                parts.push(Number.isFinite(recapCells) && recapCells > 0
                    ? ('rekap ' + recapCells)
                    : 'rekap da');
            } else {
                parts.push('rekap —');
            }
            if (clock) parts.push(clock);
            return parts.join(' · ');
        }
        function setFormulaStatus(text, busy) {
            const el = document.getElementById('oc-formula-status');
            const hint = document.getElementById('oc-autosave-hint');
            const isErr = !busy && formulaStatusIsError(text);
            if (hint) {
                if (busy && text) {
                    if (formulaHintRestore === null) {
                        formulaHintRestore = {
                            text: hint.textContent || 'Čuva se odmah',
                            muted: hint.classList.contains('text-muted'),
                            success: hint.classList.contains('text-success')
                        };
                    }
                    hint.textContent = text;
                    hint.classList.add('is-formula-busy');
                    hint.classList.add('text-muted');
                    hint.classList.remove('text-success', 'text-danger');
                    if (text) hint.setAttribute('title', text);
                } else if (formulaHintRestore !== null) {
                    const restore = formulaHintRestore;
                    formulaHintRestore = null;
                    hint.classList.remove('is-formula-busy');
                    if (text && !busy) {
                        hint.textContent = text;
                        hint.classList.toggle('text-success', !isErr);
                        hint.classList.toggle('text-muted', isErr && text.indexOf('upozoren') < 0);
                        hint.classList.toggle('text-danger', text.indexOf('nisu') >= 0);
                        hint.setAttribute('title', text);
                        setTimeout(function () {
                            if (hint.classList.contains('is-formula-busy')) return;
                            hint.textContent = restore.text;
                            hint.classList.remove('text-danger');
                            hint.classList.toggle('text-muted', restore.muted || !restore.success);
                            hint.classList.toggle('text-success', !!restore.success);
                            hint.setAttribute('title', 'Izbori cena i izmene ćelija');
                        }, isErr ? 2800 : 2200);
                    } else {
                        hint.textContent = restore.text;
                        hint.classList.remove('text-danger');
                        hint.classList.toggle('text-muted', restore.muted || !restore.success);
                        hint.classList.toggle('text-success', !!restore.success);
                        hint.setAttribute('title', 'Izbori cena i izmene ćelija');
                    }
                }
            }
            if (!el) return;
            // Tihi fallback (npr. fragment bez toolbar hint-a) — bez banner trake.
            if (!text || (hint && busy)) {
                el.hidden = true;
                el.textContent = '';
                el.classList.remove('is-busy');
                return;
            }
            if (!hint) {
                el.hidden = false;
                el.textContent = text;
                el.classList.toggle('is-busy', !!busy);
            } else {
                el.hidden = true;
                el.textContent = '';
                el.classList.remove('is-busy');
            }
        }
        let formulaOrigins = [];
        function rememberFormulaOrigin(sheet, addr) {
            addr = String(addr || '').replace(/\$/g, '').toUpperCase();
            if (!/^[A-Z]{1,3}\d+$/.test(addr)) return;
            const key = String(sheet || '') + '|' + addr;
            for (let i = 0; i < formulaOrigins.length; i++) {
                if ((formulaOrigins[i].sheet + '|' + formulaOrigins[i].addr) === key) return;
            }
            if (formulaOrigins.length >= 200) return;
            formulaOrigins.push({ sheet: String(sheet || ''), addr: addr });
        }
        function originsFromRow(tr) {
            if (!tr) return;
            const block = tr.closest('.js-oc-sheet-block');
            const sheet = block ? (block.getAttribute('data-sheet') || '') : '';
            // Sve adrese u redu: linker onda izvršava Excel formule istog reda (+ zavisne).
            tr.querySelectorAll('[data-oc-addr]').forEach(function (el) {
                rememberFormulaOrigin(sheet, el.getAttribute('data-oc-addr'));
            });
            // Formule bez data-oc-addr na value span-u — uzmi sa td / formula markera.
            tr.querySelectorAll('td[data-oc-addr], td[data-oc-sum], .oc-xl-formula').forEach(function (el) {
                const addr = el.getAttribute('data-oc-addr')
                    || (el.closest && el.closest('[data-oc-addr]')
                        ? el.closest('[data-oc-addr]').getAttribute('data-oc-addr')
                        : '');
                if (addr) rememberFormulaOrigin(sheet, addr);
            });
        }
        function originFromHost(host) {
            if (!host) return;
            const marked = host.matches && host.matches('[data-oc-addr]')
                ? host
                : host.querySelector('[data-oc-addr]');
            const tr = host.closest ? host.closest('tr.js-cmp-row') : null;
            if (marked) {
                const block = host.closest('.js-oc-sheet-block');
                rememberFormulaOrigin(block ? (block.getAttribute('data-sheet') || '') : '', marked.getAttribute('data-oc-addr'));
            }
            // Uvek ceo red — pravilo: izmena predmera obrađuje Excel formule u tom redu.
            originsFromRow(tr);
        }
        function scheduleFormulaRefresh(opts) {
            const options = opts || {};
            if (options.row) originsFromRow(options.row);
            if (options.host) originFromHost(options.host);
            const url = gridRootBoot ? gridRootBoot.getAttribute('data-formula-url') : '';
            if (!url) return Promise.resolve(false);
            if (formulaRefreshTimer) clearTimeout(formulaRefreshTimer);
            formulaRefreshTimer = null;
            const seq = ++formulaRefreshSeq;
            // Poseban moment: samo Excel formule / rekap (ne predmer JC×kol).
            setFormulaStatus(options.label || 'Formule…', true);
            return new Promise(function (resolve) {
                formulaRefreshWaiters.push(resolve);
                formulaRefreshTimer = setTimeout(function () {
                    formulaRefreshTimer = null;
                    fetch(url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: JSON.stringify({
                            origins: options.full ? [] : formulaOrigins.slice(),
                            sheet: options.sheet ? String(options.sheet) : ''
                        })
                    }).then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
                        .then(function (result) {
                            if (seq !== formulaRefreshSeq) {
                                // Superseded — still unblock waiters from this call's promise chain.
                                return;
                            }
                            if (result.ok && result.data && Array.isArray(result.data.formula_cells)
                                && typeof window.ocPaintFormulaCells === 'function') {
                                window.ocPaintFormulaCells(result.data.formula_cells);
                            }
                            // Posle Excel painta uvek vrati izabranu JC — inače predmer jedinična nestane / ostane stara.
                            if (result.ok) {
                                restoreSelectedUnitPrices();
                            }
                            const doneOk = !!(result.ok && result.data && (result.data.ok !== false) && result.data.success !== false);
                            if (doneOk) formulaOrigins = [];
                            const statusText = doneOk
                                ? formatFormulaDoneStatus(result.data)
                                : ((result.data && result.data.message) || 'Formule nisu uspele');
                            setFormulaStatus(statusText, false);
                            formulaRefreshWaiters.splice(0).forEach(function (waiter) { waiter(doneOk); });
                        })
                        .catch(function () {
                            if (seq !== formulaRefreshSeq) return;
                            setFormulaStatus('Formule nisu uspele', false);
                            formulaRefreshWaiters.splice(0).forEach(function (waiter) { waiter(false); });
                        });
                }, 120);
            });
        }
        window.ocScheduleFormulaRefresh = scheduleFormulaRefresh;
        window.ocSetFormulaStatus = setFormulaStatus;

        let formulaEditPending = 0;
        function paintFormulaButton(doneText) {
            const btn = document.getElementById('oc-run-formulas');
            const badge = document.getElementById('oc-formula-pending-count');
            const bar = document.getElementById('oc-formula-wait');
            const n = formulaEditPending;
            if (btn) {
                if (badge) {
                    badge.textContent = String(n);
                    badge.classList.toggle('d-none', n < 1);
                }
                btn.classList.toggle('btn-warning', n >= 10);
                btn.classList.toggle('btn-outline-primary', n > 0 && n < 10);
                btn.classList.toggle('btn-outline-secondary', n < 1);
                btn.title = n < 1
                    ? 'Računa formule sheeta koji je otvoren.'
                    : ('Čeka ' + n + ' izmena. Klik računa formule otvorenog sheeta.');
            }
            if (!bar) return;
            if (doneText) {
                bar.hidden = false;
                bar.className = 'alert alert-success py-2 mb-2 small';
                bar.textContent = doneText;
                return;
            }
            if (n < 1) {
                bar.hidden = true;
                bar.textContent = '';
                return;
            }
            bar.hidden = false;
            bar.className = n >= 10 ? 'alert alert-warning py-2 mb-2 small' : 'alert alert-light border py-2 mb-2 small';
            bar.textContent = n >= 10
                ? (n + ' izmena čeka. Klikni „Obradi formule” — povezane ćelije još nisu osvežene.')
                : (n + (n === 1 ? ' izmena je sačuvana' : ' izmena su sačuvane') + ' u redu. Formule reda i povezane ćelije čekaju „Obradi formule”.');
        }
        window.ocNoteFormulaPending = function (host) {
            originFromHost(host);
            formulaEditPending += 1;
            paintFormulaButton();
            const hint = document.getElementById('oc-autosave-hint');
            if (hint && !hint.classList.contains('is-formula-busy')) {
                hint.textContent = formulaEditPending >= 10
                    ? ('Obradi formule (' + formulaEditPending + ')')
                    : ('Izmena sačuvana · formule čekaju (' + formulaEditPending + ')');
            }
        };
        function activeFormulaSheet() {
            const blocks = Array.from(document.querySelectorAll('.js-oc-sheet-block'));
            const tabs = document.getElementById('oc-sheet-tabs');
            const activeTab = tabs ? (tabs.getAttribute('data-active') || '__all__') : '__all__';
            if (activeTab !== '__all__') {
                const tabBlock = blocks.find(function (block) {
                    return (block.getAttribute('data-oc-sheet-key') || '') === activeTab;
                });
                if (tabBlock) return tabBlock.getAttribute('data-sheet') || '';
            }

            const view = document.getElementById('oc-sheet-view');
            const key = view ? String(view.value || '') : '';
            const separator = key.indexOf('\t');
            if (separator >= 0) {
                const decodePart = function (value) {
                    try {
                        return decodeURIComponent(value);
                    } catch (error) {
                        return value;
                    }
                };
                const wantedFile = decodePart(key.slice(0, separator)).trim().toLocaleLowerCase();
                const wantedSheet = decodePart(key.slice(separator + 1)).trim().toLocaleLowerCase();
                const selectedBlock = blocks.find(function (block) {
                    return (block.getAttribute('data-file') || '').trim().toLocaleLowerCase() === wantedFile
                        && (block.getAttribute('data-sheet') || '').trim().toLocaleLowerCase() === wantedSheet;
                });
                if (selectedBlock) return selectedBlock.getAttribute('data-sheet') || '';
            }

            const visibleBlocks = blocks.filter(function (block) {
                return !block.classList.contains('oc-sheet-hidden') && block.style.display !== 'none';
            });
            const positionBlocks = visibleBlocks.filter(function (block) {
                return block.getAttribute('data-oc-keep-sheet') !== '1';
            });
            const activeBlocks = positionBlocks.length > 0 ? positionBlocks : visibleBlocks;

            return activeBlocks.length === 1 ? (activeBlocks[0].getAttribute('data-sheet') || '') : '';
        }
        const runFormulasBtn = document.getElementById('oc-run-formulas');
        const formulaRunLine = document.getElementById('oc-formula-run');
        let formulaRunTimer = null;
        let formulaRunStarted = 0;
        function formulaElapsed() {
            const s = Math.max(0, Math.floor((Date.now() - formulaRunStarted) / 1000));
            return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
        }
        function paintFormulaRun(state) {
            if (!formulaRunLine) return;
            formulaRunLine.hidden = false;
            if (state === 'busy') {
                formulaRunLine.className = 'small mt-1 text-primary';
                formulaRunLine.textContent = 'Obrađujem Excel formule… ' + formulaElapsed();
                return;
            }
            if (state === 'ok') {
                formulaRunLine.className = 'small mt-1 text-success fw-semibold';
                formulaRunLine.textContent = 'Gotovo za ' + formulaElapsed() + '. Formule ovog sheeta su obrađene.';
                return;
            }
            formulaRunLine.className = 'small mt-1 text-danger fw-semibold';
            formulaRunLine.textContent = 'Obrada nije uspela posle ' + formulaElapsed() + '.';
        }
        if (runFormulasBtn) {
            runFormulasBtn.addEventListener('click', function () {
                if (runFormulasBtn.getAttribute('data-oc-busy') === '1') return;
                const sheet = activeFormulaSheet();
                if (!sheet) {
                    setFormulaStatus('Greška: izaberi otvoreni sheet pre obrade formula.', false);
                    return;
                }
                runFormulasBtn.setAttribute('data-oc-busy', '1');
                runFormulasBtn.disabled = true;
                runFormulasBtn.classList.add('is-busy');
                formulaRunStarted = Date.now();
                if (formulaRunTimer) clearInterval(formulaRunTimer);
                paintFormulaRun('busy');
                formulaRunTimer = setInterval(function () { paintFormulaRun('busy'); }, 1000);
                scheduleFormulaRefresh({ label: 'Formule…', full: true, sheet: sheet }).then(function (ok) {
                    if (ok) {
                        formulaEditPending = 0;
                        paintFormulaButton('Formule ovog sheeta su gotove. Drugi sheet otvori i klikni ponovo.');
                    }
                    paintFormulaRun(ok ? 'ok' : 'fail');
                }).catch(function () {
                    paintFormulaRun('fail');
                }).finally(function () {
                    if (formulaRunTimer) clearInterval(formulaRunTimer);
                    formulaRunTimer = null;
                    runFormulasBtn.removeAttribute('data-oc-busy');
                    runFormulasBtn.disabled = false;
                    runFormulasBtn.classList.remove('is-busy');
                });
            });
        }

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

        window.ocPaintRow = paintRow;
        window.ocPaintIzmena = paintIzmena;
        window.ocSyncPredmer = syncPredmerFromComposed;
        window.ocRecountFileFill = recountFileFill;
        window.ocPaintFiBadges = paintFiBadges;
        window.ocSetFaliMaterijal = setFaliMaterijal;
        window.ocFaliReasonFromData = faliReasonFromData;
        window.ocRenderGapList = renderGapList;
        window.ocFlashAutosave = flashAutosave;

        document.querySelectorAll('#oc-cmp-scroll tr.js-cmp-row').forEach(function (tr) {
            paintQtyShortBadges(tr);
        });

        (function bindPredmerFiEdit() {
            if (!gridRoot) return;
            const modalEl = document.getElementById('ocPredmerFiModal');
            const unitInput = document.getElementById('oc-predmer-fi-unit');
            const marginInput = document.getElementById('oc-predmer-fi-margin');
            const outInput = document.getElementById('oc-predmer-fi-out');
            const errEl = document.getElementById('oc-predmer-fi-error');
            const labelEl = document.getElementById('oc-predmer-fi-label');
            const saveBtn = document.getElementById('oc-predmer-fi-save');
            if (!modalEl || !unitInput || !marginInput || !outInput || !saveBtn || !window.bootstrap) return;
            let activeTr = null;
            let syncLock = false;

            function showErr(msg) {
                if (!errEl) return;
                errEl.textContent = msg || '';
                errEl.classList.toggle('d-none', !msg);
            }

            function numOf(el) {
                const raw = String((el && el.value) || '').trim().replace(/\s/g, '').replace(',', '.');
                if (raw === '') return NaN;
                return Number(raw);
            }

            function setNum(el, value) {
                if (!el) return;
                if (!Number.isFinite(value)) {
                    el.value = '';
                    return;
                }
                el.value = String(Math.round(value * 10000) / 10000);
            }

            /** JC ili FI → izlazna; izlazna → FI % (JC ostaje). */
            function syncFrom(source) {
                if (syncLock) return;
                syncLock = true;
                const unit = numOf(unitInput);
                const margin = numOf(marginInput);
                const out = numOf(outInput);
                try {
                    if (source === 'out') {
                        if (Number.isFinite(out) && Number.isFinite(unit) && Math.abs(unit) > 1e-12) {
                            setNum(marginInput, ((out / unit) - 1) * 100);
                        }
                    } else if (Number.isFinite(unit) && Number.isFinite(margin)) {
                        setNum(outInput, unit * (1 + (margin / 100)));
                    } else if (source !== 'out') {
                        outInput.value = '';
                    }
                } finally {
                    syncLock = false;
                }
            }

            function parseJcText(text) {
                let t = String(text || '').replace(/\u00a0/g, '').replace(/\s/g, '');
                if (t === '' || t === '—' || t === '-') return null;
                if (t.indexOf(',') >= 0) t = t.replace(/\./g, '').replace(',', '.');
                else if ((t.match(/\./g) || []).length > 1) t = t.replace(/\./g, '');
                const n = Number(t);
                return Number.isFinite(n) ? n : null;
            }

            /** Prefill JC (pre FI) from row attrs / selected offer cells — never treat empty as 0. */
            function resolveUnitAmount(tr, marginN) {
                const attr = tr.getAttribute('data-offer-unit') || '';
                const attrN = Number(String(attr).replace(',', '.'));
                if (Number.isFinite(attrN) && attrN > 0) return attrN;

                const lineId = tr.getAttribute('data-line-id') || '';
                const pecat = (window.ocPecatLinije && lineId) ? window.ocPecatLinije[lineId] : null;
                if (pecat && pecat.unit != null && pecat.unit !== '') {
                    const pu = Number(pecat.unit);
                    if (Number.isFinite(pu) && pu > 0) return pu;
                }

                const ids = [];
                ['data-selected-bids', 'data-selected-rads', 'data-selected-mats'].forEach(function (attrName) {
                    String(tr.getAttribute(attrName) || '').split(',').forEach(function (id) {
                        id = String(id || '').trim();
                        if (id !== '') ids.push(id);
                    });
                });
                ['data-selected-bid', 'data-selected-rad', 'data-selected-mat'].forEach(function (attrName) {
                    const id = String(tr.getAttribute(attrName) || '').trim();
                    if (id !== '') ids.push(id);
                });
                const unique = Array.from(new Set(ids));
                let sum = 0;
                let found = 0;
                unique.forEach(function (bidId) {
                    const td = tr.querySelector('td[data-bid-kind="cena"][data-bid-col="' + bidId + '"]');
                    if (!td) return;
                    const noteText = td.querySelector('.js-oc-izmena-pick .js-oc-cell-note-text, .js-oc-cell-note:not(.d-none) .js-oc-cell-note-text');
                    const pick = td.querySelector('.js-oc-pick-value');
                    const raw = noteText && String(noteText.textContent || '').trim() !== ''
                        ? noteText.textContent
                        : (pick ? pick.textContent : '');
                    const amt = parseJcText(raw);
                    if (amt !== null && amt >= 0) {
                        sum += amt;
                        found += 1;
                    }
                });
                if (found > 0 && sum > 0) return Math.round(sum * 1000000) / 1000000;

                const nultaNow = parseAmountText(tr.getAttribute('data-nulta-cena') || '');
                if (Number.isFinite(nultaNow) && nultaNow > 0) return nultaNow;
                const nultaEl = tr.querySelector('[data-oc-nulta="cena"] .js-oc-nulta-value');
                const nultaText = parseAmountText(nultaEl ? nultaEl.textContent : '');
                if (Number.isFinite(nultaText) && nultaText > 0) return nultaText;
                const composed = parseAmountText(tr.getAttribute('data-composed-cena') || '');
                if (Number.isFinite(composed) && composed > 0) return composed;
                return null;
            }

            function openFor(tr) {
                activeTr = tr;
                const lineId = tr.getAttribute('data-line-id') || '';
                const bidId = tr.getAttribute('data-selected-bid')
                    || tr.getAttribute('data-selected-rad')
                    || tr.getAttribute('data-selected-mat')
                    || '';
                const tep0Fi = gridRoot.getAttribute('data-margin-percent') || '0';
                // FI default = TEP 0; ako linija već ima sačuvan FI, prikaži njega.
                let fi = tr.getAttribute('data-applied-fi') || tr.getAttribute('data-direct-fi') || '';
                if (fi === '') fi = tep0Fi;
                const marginN = Number(String(fi).replace(',', '.'));
                const unitN = resolveUnitAmount(tr, marginN);
                if (labelEl) {
                    const sifra = tr.getAttribute('data-oc-sifra') || '';
                    const opis = tr.getAttribute('data-oc-opis') || '';
                    const multi = (tr.getAttribute('data-selected-rads') || '').indexOf(',') >= 0
                        || (tr.getAttribute('data-selected-mats') || '').indexOf(',') >= 0
                        || (tr.getAttribute('data-selected-bids') || '').indexOf(',') >= 0
                        || (
                            (tr.getAttribute('data-selected-rads') || tr.getAttribute('data-selected-rad') || '')
                            && (tr.getAttribute('data-selected-mats') || tr.getAttribute('data-selected-mat') || '')
                            && !(tr.getAttribute('data-selected-bids') || tr.getAttribute('data-selected-bid') || '')
                        );
                    const head = [sifra, opis].filter(Boolean).join(' — ') || ('Linija ' + lineId);
                    labelEl.textContent = multi ? (head + ' · objedinjena cena (R/M)') : head;
                }
                unitInput.value = unitN !== null ? String(unitN) : '';
                marginInput.value = fi;
                outInput.value = '';
                showErr('');
                syncFrom('unit');
                tr.setAttribute('data-fi-edit-bid', bidId);
                const modal = window.bootstrap.Modal.getOrCreateInstance(modalEl);
                modal.show();
                setTimeout(function () {
                    if (unitInput.value === '') {
                        unitInput.focus();
                        if (typeof unitInput.select === 'function') unitInput.select();
                    } else {
                        outInput.focus();
                    }
                }, 200);
            }

            unitInput.addEventListener('input', function () { syncFrom('unit'); });
            marginInput.addEventListener('input', function () { syncFrom('margin'); });
            outInput.addEventListener('input', function () { syncFrom('out'); });

            gridRoot.addEventListener('click', function (e) {
                const combo = e.target.closest('.js-oc-fi-combo');
                if (combo && gridRoot.contains(combo)) {
                    const row = combo.closest('tr.js-cmp-row');
                    if (!row) return;
                    e.preventDefault();
                    e.stopPropagation();
                    if (typeof window.ocOpenPriceRecalc === 'function') window.ocOpenPriceRecalc(row, null);
                    return;
                }
                const trigger = e.target.closest('.js-oc-fi-edit, .js-oc-cell-fi-edit');
                if (!trigger || !gridRoot.contains(trigger)) return;
                const tr = trigger.closest('tr.js-cmp-row');
                if (!tr) return;
                e.preventDefault();
                e.stopPropagation();
                openFor(tr);
            });
            gridRoot.addEventListener('keydown', function (e) {
                if (e.key !== 'Enter' && e.key !== ' ') return;
                const trigger = e.target.closest('.js-oc-fi-edit, .js-oc-cell-fi-edit');
                if (!trigger || !gridRoot.contains(trigger)) return;
                const tr = trigger.closest('tr.js-cmp-row');
                if (!tr) return;
                e.preventDefault();
                openFor(tr);
            });
            window.ocOpenPredmerFi = openFor;

            saveBtn.addEventListener('click', function () {
                if (!activeTr) return;
                const lineId = activeTr.getAttribute('data-line-id') || '';
                const tpl = gridRoot.getAttribute('data-predmer-fi-url') || '';
                const url = tpl.replace('LINE_ID', encodeURIComponent(lineId));
                const unitRaw = String(unitInput.value || '').trim();
                const unit = unitRaw === '' ? null : Number(unitRaw.replace(',', '.'));
                const margin = Number(String(marginInput.value || '').replace(',', '.'));
                if (!url || !lineId) {
                    showErr('Pozicija nije spremna.');
                    return;
                }
                if (unit !== null && (!Number.isFinite(unit) || unit < 0)) {
                    showErr('Unesi ispravan iznos ili ostavi prazno.');
                    return;
                }
                if (!Number.isFinite(margin)) {
                    showErr('Unesi FI %.');
                    return;
                }
                showErr('');
                saveBtn.disabled = true;
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                fetch(url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrf
                    },
                    body: JSON.stringify({
                        unit_amount: unit,
                        margin_percent: margin
                    })
                }).then(function (res) {
                    return res.json().then(function (data) { return { ok: res.ok, data: data }; });
                }).then(function (out) {
                    saveBtn.disabled = false;
                    if (!out.ok) {
                        showErr((out.data && out.data.message) || 'Izmena nije sačuvana.');
                        return;
                    }
                    const data = out.data || {};
                    const savedUnit = (data.unit_amount !== null && data.unit_amount !== undefined)
                        ? Number(data.unit_amount)
                        : unit;
                    if (data.istorija) {
                        if (!Array.isArray(window.ocPecatHistory)) window.ocPecatHistory = [];
                        window.ocPecatHistory.unshift(data.istorija);
                    }
                    if (!window.ocPecatLinije || Array.isArray(window.ocPecatLinije)) window.ocPecatLinije = {};
                    window.ocPecatLinije[String(lineId)] = {
                        bid_id: data.bid_id || 0,
                        margin_percent: margin,
                        cena: data.composed && data.composed.cena != null ? data.composed.cena : null,
                        ukupno: data.composed && data.composed.ukupno != null ? data.composed.ukupno : null,
                        unit: savedUnit,
                        objedinjeno: !!data.objedinjeno,
                        source: data.objedinjeno ? 'predmer_fi_objedinjeno' : 'predmer_fi'
                    };
                    const eyeBtn = activeTr.querySelector('.js-oc-cell-tools[data-oc-fi-popup="1"] .js-oc-cell-eye');
                    if (eyeBtn) eyeBtn.classList.remove('d-none');
                    if (data.composed) {
                        if (savedUnit !== null && Number.isFinite(savedUnit)) {
                            activeTr.setAttribute('data-offer-unit', String(savedUnit));
                        }
                        activeTr.setAttribute('data-composed-cena', data.composed.cena != null ? String(data.composed.cena) : '');
                        activeTr.setAttribute('data-composed-ukupno', data.composed.ukupno != null ? String(data.composed.ukupno) : '');
                        if (data.composed.ukupno != null && data.composed.ukupno !== '') {
                            activeTr.setAttribute('data-ukupno-marza', String(data.composed.ukupno));
                        }
                        syncPredmerFromComposed(activeTr, data.composed);
                        activeTr.removeAttribute('data-fi-split');
                        paintFiBadges(activeTr, data.margin_percent);
                    }
                    if (Array.isArray(data.formula_cells) && data.formula_cells.length
                        && typeof window.ocPaintFormulaCells === 'function') {
                        window.ocPaintFormulaCells(data.formula_cells);
                    }
                    flashAutosave('Nulta kalkulacija: FI sačuvan');
                    if (data.formula_pending && typeof window.ocScheduleFormulaRefresh === 'function') {
                        window.ocScheduleFormulaRefresh({ row: activeTr, label: 'Formule…' });
                    }
                    if (typeof window.ocRecountFileFill === 'function') window.ocRecountFileFill();
                    const recalcPayload = {
                        predmer_entry: true,
                        predmer_cena: data.composed && data.composed.cena != null ? data.composed.cena : null,
                        predmer_ukupno: data.composed && data.composed.ukupno != null ? data.composed.ukupno : null,
                        composed: data.composed || {},
                        recalc_lines: [{
                            role: 'Predmer',
                            label: 'Unos',
                            unit: data.unit_amount,
                            fi: data.margin_percent,
                            out: data.composed && data.composed.cena != null ? data.composed.cena : null
                        }]
                    };
                    if (modalEl && modalEl.classList.contains('show')) {
                        modalEl.addEventListener('hidden.bs.modal', function once() {
                            modalEl.removeEventListener('hidden.bs.modal', once);
                            if (typeof window.ocOpenPriceRecalc === 'function') {
                                window.ocOpenPriceRecalc(activeTr, recalcPayload);
                            }
                        });
                    } else if (typeof window.ocOpenPriceRecalc === 'function') {
                        window.ocOpenPriceRecalc(activeTr, recalcPayload);
                    }
                    window.bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                }).catch(function () {
                    saveBtn.disabled = false;
                    showErr('Izmena nije sačuvana.');
                });
            });
        })();

        gridRoot.addEventListener('click', function (e) {
            if (e.detail !== 1) return;
            const cell = e.target.closest('td.js-oc-pick[data-bid-manual-calculation="1"]');
            if (!cell || e.target.closest('.js-oc-cell-pencil, .js-oc-digitron, .js-oc-cell-eye, .js-oc-cell-cancel, .js-oc-cell-input, .js-oc-remove-selected-price, .js-oc-stamp, .js-oc-fi-edit, .js-oc-fi-combo, .js-oc-cell-fi-edit, .js-oc-cell-type, .js-oc-cell-type-picker, .oc-bid-info')) return;
            e.target.dispatchEvent(new MouseEvent('dblclick', { bubbles: true, cancelable: true }));
        });

        gridRoot.addEventListener('click', function (e) {
            const button = e.target.closest('.js-oc-remove-selected-price');
            if (!button) return;
            e.preventDefault();
            e.stopPropagation();
            if (gridRoot.classList.contains('oc-stamp-mode')) return;
            if (!urlTpl) {
                alert('URL za izbor cene nije podešen. Osveži stranicu.');
                return;
            }
            if (!button.closest('tr.js-cmp-row')) return;
            button.disabled = true;
            button.dispatchEvent(new MouseEvent('dblclick', { bubbles: true, cancelable: true }));
        });

        gridRoot.addEventListener('dblclick', function (e) {
            if (gridRoot.classList.contains('oc-stamp-mode')) return;
            if (e.detail > 0 && e.target.closest('td[data-bid-manual-calculation="1"]')) return;
            const removeSelectedPriceButton = e.target.closest('.js-oc-remove-selected-price');
            if (!removeSelectedPriceButton && e.target.closest('.js-oc-cell-pencil, .js-oc-digitron, .js-oc-cell-eye, .js-oc-cell-cancel, .js-oc-insert-after, .js-oc-include-obrada, .js-oc-grid-image, .js-oc-copy-col, .js-oc-stamp, .js-oc-fi-edit, .js-oc-fi-combo, .js-oc-cell-fi-edit, .js-oc-bid-type-badge, .js-oc-cell-type, .js-oc-cell-type-picker, .oc-bid-info')) return;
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
                if (/^b:\d+:jc(?:_rad|_mat)?$/.test(cellKey)) izmenaEl = noteEl;
            }
            if (!izmenaEl && e.target.closest('.js-oc-cell-editor, .js-oc-cell-note')) return;
            // Izbor ponude samo na jediničnoj ceni (ili izmeni JC); predmer cena/ukupno i dalje za deselekciju.
            const cell = e.target.closest('.js-oc-pick') || (izmenaEl && izmenaEl.closest('td'));
            if (!cell || !gridRoot.contains(cell)) return;
            if (!izmenaEl) {
                const cellIzmena = cell.querySelector('.js-oc-izmena-pick:not(.d-none)');
                if (cellIzmena) izmenaEl = cellIzmena;
            }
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
            const currentCombinedIds = parseIdList(tr.getAttribute('data-selected-bids') || tr.getAttribute('data-selected-bid') || '');
            const currentRadIds = parseIdList(tr.getAttribute('data-selected-rads') || tr.getAttribute('data-selected-rad') || '');
            const currentMatIds = parseIdList(tr.getAttribute('data-selected-mats') || tr.getAttribute('data-selected-mat') || '');
            const tip = clickedBid !== ''
                ? (cell.getAttribute('data-bid-type') || bidTipMap[clickedBid] || 'radimaterijal')
                : '';
            const jcRole = clickedBid !== ''
                ? (cell.getAttribute('data-oc-jc-role') || 'cena')
                : '';
            const useIzmena = !!izmenaEl;

            let bidId = null;
            let slot = 'all';
            if (clickedBid === '') {
                if (!currentCombinedIds.length && !currentRadIds.length && !currentMatIds.length) return;
                slot = 'all';
            } else if (jcRole === 'cena_rad' || tip === 'rad') {
                slot = 'rad';
                // Multi-select: uvek šaljemo bid — server radi toggle.
                bidId = parseInt(clickedBid, 10);
            } else if (jcRole === 'cena_materijal' || tip === 'materijal') {
                slot = 'materijal';
                bidId = parseInt(clickedBid, 10);
            } else {
                slot = 'puna';
                bidId = parseInt(clickedBid, 10);
            }

            // Offer pick only on positions matched to predmer; clearing selection always allowed.
            if (bidId !== null && tr.getAttribute('data-in-predmer') === '0' && !removeSelectedPriceButton) {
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
                    jc_role: jcRole || null,
                    use_izmena: useIzmena && bidId !== null,
                    izmena_text: (useIzmena && izmenaEl)
                        ? ((izmenaEl.querySelector('.js-oc-cell-note-text') || izmenaEl).textContent || '').trim()
                        : null,
                    remove_selected_price: !!removeSelectedPriceButton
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
                        materijal: data.selected_materijal_bid_id,
                        combined_ids: data.selected_bid_ids || [],
                        rad_ids: data.selected_rad_bid_ids || [],
                        materijal_ids: data.selected_materijal_bid_ids || [],
                        qty_short_bid_ids: data.qty_short_bid_ids || []
                    });
                    paintIzmena(tr, {
                        puna: data.izmena_puna,
                        rad: data.izmena_rad,
                        materijal: data.izmena_materijal
                    });
                    const pickBid = data.selected_bid_id || data.selected_rad_bid_id || data.selected_materijal_bid_id
                        || (Array.isArray(data.selected_bid_ids) && data.selected_bid_ids[0])
                        || (Array.isArray(data.selected_rad_bid_ids) && data.selected_rad_bid_ids[0])
                        || (Array.isArray(data.selected_materijal_bid_ids) && data.selected_materijal_bid_ids[0])
                        || null;
                    const composedPick = Object.assign({}, data.composed || {
                        cena: null,
                        ukupno: null
                    }, {
                        // Composer često vrati source_bid_id=null iako je red izabran — forsiraј ID iz selekcije.
                        source_bid_id: (data.composed && data.composed.source_bid_id) || pickBid,
                        source_bid_ids: (data.composed && data.composed.source_bid_ids)
                            || [pickBid].filter(Boolean),
                        jc_role: jcRole || (slot === 'rad' ? 'cena_rad' : (slot === 'materijal' ? 'cena_materijal' : 'cena')),
                        cena_rad: data.cena_rad != null ? data.cena_rad : (data.composed && data.composed.cena_rad),
                        cena_materijal: data.cena_materijal != null ? data.cena_materijal : (data.composed && data.composed.cena_materijal),
                        nulta_sa_fi: data.composed && data.composed.nulta_sa_fi != null
                            ? data.composed.nulta_sa_fi
                            : (data.composed && data.composed.cena != null ? data.composed.cena : null)
                    });
                    syncPredmerFromComposed(tr, composedPick);
                    if (data.removed_selected_price && data.predmer_after_removal) {
                        paintPredmerAfterRemoval(tr, data.predmer_after_removal);
                    }
                    const pickedNow = (Array.isArray(data.selected_bid_ids) && data.selected_bid_ids.length)
                        || (Array.isArray(data.selected_rad_bid_ids) && data.selected_rad_bid_ids.length)
                        || (Array.isArray(data.selected_materijal_bid_ids) && data.selected_materijal_bid_ids.length)
                        || data.selected_bid_id || data.selected_rad_bid_id || data.selected_materijal_bid_id;
                    if (data.fi_split && data.fi_split.rad && data.fi_split.mat) {
                        tr.setAttribute('data-fi-split', JSON.stringify(data.fi_split));
                    } else {
                        tr.removeAttribute('data-fi-split');
                    }
                    let fiNow = null;
                    if (pickedNow && data.composed && data.composed.margin_percent !== null && data.composed.margin_percent !== undefined && data.composed.margin_percent !== '') {
                        fiNow = data.composed.margin_percent;
                    } else if (pickedNow && marginDefined) {
                        fiNow = gridRoot.getAttribute('data-margin-percent') || 0;
                    }
                    paintFiBadges(tr, fiNow);
                    if (data.fi_split && data.fi_split.rad && data.fi_split.mat) {
                        const rawSum = Number(data.fi_split.rad.unit) + Number(data.fi_split.mat.unit);
                        if (Number.isFinite(rawSum) && rawSum > 0) {
                            tr.setAttribute('data-offer-unit', String(rawSum));
                        }
                    } else if (pickedNow && data.composed && data.composed.cena != null) {
                        const m = Number(fiNow);
                        const out = Number(data.composed.cena);
                        if (Number.isFinite(m) && Number.isFinite(out)) {
                            tr.setAttribute('data-offer-unit', String(out / (1 + (m / 100))));
                        }
                    }
                    if (Array.isArray(data.formula_cells) && data.formula_cells.length
                        && typeof window.ocPaintFormulaCells === 'function') {
                        window.ocPaintFormulaCells(data.formula_cells);
                    }
                    flashAutosave(data.removed_selected_price
                        ? 'Izabrana JC je uklonjena iz predmera'
                        : 'Nulta kalkulacija: izbor sačuvan');
                    if (data.formula_pending && typeof window.ocScheduleFormulaRefresh === 'function') {
                        window.ocScheduleFormulaRefresh({ label: 'Formule…', row: tr });
                    }
                    const pickedOffer = data.selected_bid_id || data.selected_rad_bid_id || data.selected_materijal_bid_id;
                    if (pickedOffer && data.composed && data.composed.ukupno !== null && data.composed.ukupno !== undefined && data.composed.ukupno !== '') {
                        tr.setAttribute('data-ukupno-marza', String(data.composed.ukupno));
                    } else {
                        tr.setAttribute('data-ukupno-marza', '');
                    }
                    recountFileFill();
                    const gapOn = !!data.fali_materijal || !!data.fali_izvodjenje || !!data.fali_kolicina;
                    setFaliMaterijal(tr, gapOn, faliReasonFromData(data));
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
                            ? 'ZIP: Excel + izabrana tenderska dokumentacija.'
                            : 'Dostupno kada je za svaku poziciju izabrana ponuda za rad i za materijal, ili jedna ponuda za rad i materijal.');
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
                            filterBtn.textContent = 'Fali rad, materijal ili količina (' + data.totals.missing_materijal_count + ')';
                        }
                    } else {
                        recountFali();
                    }
                })
                .catch(() => alert('Greška pri čuvanju izbora.'))
                .finally(() => {
                    tr.classList.remove('is-picking');
                    if (removeSelectedPriceButton) removeSelectedPriceButton.disabled = false;
                });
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
        const partnerSelect = document.getElementById('oc-manual-bid-partner');
        let partnersLoaded = !!(partnerSelect && partnerSelect.options.length > 1);
        async function loadPartnersOnce() {
            if (partnersLoaded || !partnerSelect) return;
            const url = partnerSelect.getAttribute('data-partners-url');
            if (!url) return;
            partnersLoaded = true;
            try {
                const response = await fetch(url, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin'
                });
                if (!response.ok) throw new Error('partners');
                const data = await response.json();
                const list = Array.isArray(data.partners) ? data.partners : [];
                const current = partnerSelect.value;
                partnerSelect.innerHTML = '<option value="">—</option>';
                list.forEach(function (p) {
                    const opt = document.createElement('option');
                    opt.value = String(p.id);
                    opt.textContent = p.naziv || ('#' + p.id);
                    partnerSelect.appendChild(opt);
                });
                if (current) partnerSelect.value = current;
            } catch (e) {
                partnersLoaded = false;
            }
        }
        if (modal) {
            modal.addEventListener('show.bs.modal', function () {
                if (!submitting) freshIdemp();
                loadPartnersOnce();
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
    const insertRoot = document.getElementById('oc-cmp-scroll');
    if (insertRoot) {
        insertRoot.addEventListener('click', function (e) {
            const btn = e.target.closest('.js-oc-insert-after');
            if (!btn || !insertRoot.contains(btn)) return;
            e.preventDefault();
            e.stopPropagation();
            openManualLineModal(btn.getAttribute('data-line-id') || '', btn);
        });
    }

    (function bindIncludeObrada() {
        const gridRoot = document.getElementById('oc-cmp-scroll');
        if (!gridRoot) return;
        const includeTpl = gridRoot.getAttribute('data-include-obrada-url') || '';
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        gridRoot.addEventListener('click', function (e) {
            const btn = e.target.closest('.js-oc-include-obrada');
            if (!btn || !gridRoot.contains(btn)) return;
            e.preventDefault();
            e.stopPropagation();
            const tr = btn.closest('tr.js-cmp-row');
            const lineId = btn.getAttribute('data-line-id') || (tr ? tr.getAttribute('data-line-id') : '');
            const sourceLineId = btn.getAttribute('data-source-line-id') || '';
            if (!lineId || !includeTpl) {
                window.alert('Akcija nije dostupna. Osveži stranicu.');
                return;
            }
            if (tr && tr.getAttribute('data-van-obrade') === '1') {
                window.alert('Sheet je van obrade. Prvo promeni oznaku sheeta.');
                return;
            }
            const url = includeTpl.replace('__LINE__', encodeURIComponent(lineId));
            const body = {};
            if (sourceLineId && sourceLineId !== lineId) body.source_line_id = parseInt(sourceLineId, 10);
            btn.disabled = true;
            fetch(url, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(body)
            })
                .then(function (res) {
                    return res.json().then(function (data) {
                        return { ok: res.ok, status: res.status, data: data || {} };
                    }).catch(function () {
                        return { ok: res.ok, status: res.status, data: {} };
                    });
                })
                .then(function (result) {
                    if (!result.ok) {
                        throw new Error((result.data && result.data.message) || 'Uključivanje nije uspelo.');
                    }
                    const targetId = String((result.data && result.data.line_id) || lineId);
                    const targetTr = gridRoot.querySelector('tr.js-cmp-row[data-line-id="' + targetId + '"]') || tr;
                    const obracunId = result.data && result.data.obracun_line_id
                        ? String(result.data.obracun_line_id)
                        : '';
                    const clearRow = function (row) {
                        if (!row) return;
                        if (typeof window.ocClearNijePozicijaUi === 'function') {
                            window.ocClearNijePozicijaUi(row);
                        } else {
                            row.setAttribute('data-nije-pozicija', '0');
                            row.querySelectorAll('.oc-include-obrada-wrap, .js-oc-nije-pozicija-badge, .js-oc-nije-pozicija-hint, .js-oc-include-obrada').forEach(function (el) {
                                el.remove();
                            });
                        }
                    };
                    clearRow(targetTr);
                    clearRow(tr);
                    if (obracunId) {
                        clearRow(gridRoot.querySelector('tr.js-cmp-row[data-line-id="' + obracunId + '"]'));
                    }
                    if (targetTr && result.data.jm) {
                        targetTr.querySelectorAll('[data-oc-predmer-kind="jm"]').forEach(function (el) {
                            el.textContent = String(result.data.jm);
                        });
                    }
                    if (targetTr && result.data.kolicina != null && result.data.kolicina !== '') {
                        const qtyN = Number(result.data.kolicina);
                        const qtyText = Number.isFinite(qtyN)
                            ? qtyN.toLocaleString('sr-RS', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
                            : String(result.data.kolicina);
                        targetTr.setAttribute('data-oc-kolicina', String(result.data.kolicina));
                        targetTr.querySelectorAll('[data-oc-predmer-kind="kolicina"]').forEach(function (el) {
                            el.textContent = qtyText;
                        });
                    }
                    if (typeof window.ocFlashAutosave === 'function') {
                        window.ocFlashAutosave(result.data.message || 'Pozicija je u obradi');
                    }
                })
                .catch(function (err) {
                    window.alert(err.message || 'Uključivanje nije uspelo.');
                    btn.disabled = false;
                });
        });

        const includeAllBtn = document.getElementById('oc-include-all-obrada');
        const includeAllUrl = gridRoot.getAttribute('data-include-all-obrada-url') || '';
        if (includeAllBtn && includeAllUrl) {
            includeAllBtn.addEventListener('click', function (e) {
                e.preventDefault();
                const block = document.querySelector('.js-oc-sheet-block:not(.oc-sheet-hidden)')
                    || document.querySelector('.js-oc-sheet-block');
                let sourceFile = block ? (block.getAttribute('data-file') || '') : '';
                let sourceSheet = block ? (block.getAttribute('data-sheet') || '') : '';
                if (!sourceSheet) {
                    const sampleTr = gridRoot.querySelector('tr.js-cmp-row[data-in-predmer="1"]');
                    if (sampleTr) {
                        sourceFile = sampleTr.getAttribute('data-predmer-file') || sourceFile;
                        sourceSheet = sampleTr.getAttribute('data-source-sheet') || sourceSheet;
                    }
                }
                const file = (sourceFile && sourceFile !== '__other__') ? sourceFile : '';
                if (!window.confirm('Uključiti sve neprepoznate pozicije sa JM/količinom iz Excela na ovom sheetu?')) {
                    return;
                }
                includeAllBtn.disabled = true;
                fetch(includeAllUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({
                        source_file: file || null,
                        source_sheet: sourceSheet || null
                    })
                })
                    .then(function (res) {
                        return res.json().then(function (data) {
                            return { ok: res.ok, data: data || {} };
                        }).catch(function () {
                            return { ok: res.ok, data: {} };
                        });
                    })
                    .then(function (result) {
                        if (!result.ok) {
                            throw new Error((result.data && result.data.message) || 'Uključivanje nije uspelo.');
                        }
                        const list = Array.isArray(result.data.included) ? result.data.included : [];
                        list.forEach(function (item) {
                            if (!item || !item.line_id) return;
                            const row = gridRoot.querySelector('tr.js-cmp-row[data-line-id="' + String(item.line_id) + '"]');
                            if (!row) return;
                            if (typeof window.ocClearNijePozicijaUi === 'function') {
                                window.ocClearNijePozicijaUi(row);
                            } else {
                                row.setAttribute('data-nije-pozicija', '0');
                                row.querySelectorAll('.oc-include-obrada-wrap, .js-oc-nije-pozicija-badge, .js-oc-nije-pozicija-hint, .js-oc-include-obrada').forEach(function (el) {
                                    el.remove();
                                });
                            }
                            if (item.jm) {
                                row.querySelectorAll('[data-oc-predmer-kind="jm"]').forEach(function (el) {
                                    el.textContent = String(item.jm);
                                });
                            }
                            if (item.kolicina != null && item.kolicina !== '') {
                                const qtyN = Number(item.kolicina);
                                const qtyText = Number.isFinite(qtyN)
                                    ? qtyN.toLocaleString('sr-RS', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
                                    : String(item.kolicina);
                                row.setAttribute('data-oc-kolicina', String(item.kolicina));
                                row.querySelectorAll('[data-oc-predmer-kind="kolicina"]').forEach(function (el) {
                                    el.textContent = qtyText;
                                });
                            }
                        });
                        if (typeof window.ocFlashAutosave === 'function') {
                            window.ocFlashAutosave(result.data.message || 'Pozicije uključene');
                        } else {
                            window.alert(result.data.message || 'Gotovo.');
                        }
                    })
                    .catch(function (err) {
                        window.alert(err.message || 'Uključivanje nije uspelo.');
                    })
                    .finally(function () {
                        includeAllBtn.disabled = false;
                    });
            });
        }
    })();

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

        let gapMode = false;

        function collectGapHits() {
            const out = [];
            grid.querySelectorAll('tr.js-cmp-row').forEach(function (tr) {
                const kinds = (tr.getAttribute('data-cmp-kinds') || '').split(/\s+/);
                const on = tr.getAttribute('data-fali-materijal') === '1'
                    || tr.classList.contains('oc-fali-materijal')
                    || kinds.indexOf('fali_materijal') >= 0;
                if (!on) return;
                // Ciljaj prvu ćeliju reda (badge / šifra) radi skrola.
                const td = tr.querySelector('td[data-oc-col], td');
                if (td) out.push(td);
            });
            return out;
        }

        function runGapFind(advance) {
            gapMode = true;
            lastQuery = '__oc_gap__';
            if (input) input.value = '';
            hits = collectGapHits();
            if (!hits.length) {
                hitIndex = -1;
                paintHits();
                setCount('Nema nepotpunih');
                return 0;
            }
            if (advance && hitIndex >= 0 && hits.length > 1) {
                hitIndex = (hitIndex + 1) % hits.length;
            } else if (hitIndex < 0 || hitIndex >= hits.length) {
                hitIndex = 0;
            }
            paintHits();
            return hits.length;
        }

        function step(delta) {
            if (gapMode && lastQuery === '__oc_gap__') {
                if (!hits.length) {
                    runGapFind(false);
                    return;
                }
                hitIndex = (hitIndex + delta + hits.length) % hits.length;
                paintHits();
                return;
            }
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

        window.ocNavigateGapRows = function () {
            // Ponovni klik = sledeći red; prvi klik = prvi pogodak.
            const already = gapMode && lastQuery === '__oc_gap__' && hits.length > 0;
            return runGapFind(already);
        };

        window.ocJumpToGapLine = function (lineId) {
            const id = String(lineId || '');
            if (!id) return false;
            gapMode = true;
            lastQuery = '__oc_gap__';
            hits = collectGapHits();
            let idx = hits.findIndex(function (td) {
                const tr = td.closest('tr.js-cmp-row');
                return tr && String(tr.getAttribute('data-line-id') || '') === id;
            });
            if (idx < 0) {
                const tr = grid.querySelector('tr.js-cmp-row[data-line-id="' + id.replace(/"/g, '') + '"]');
                const td = tr ? tr.querySelector('td[data-oc-col], td') : null;
                if (!td) return false;
                hits = [td];
                idx = 0;
            }
            hitIndex = idx;
            paintHits();
            return true;
        };

        const gapSummary = document.getElementById('oc-fali-materijal-summary');
        if (gapSummary) {
            gapSummary.addEventListener('click', async function (e) {
                const jump = e.target.closest('.js-oc-gap-jump');
                if (!jump || !gapSummary.contains(jump)) return;
                e.preventDefault();
                const lineId = jump.getAttribute('data-line-id') || '';
                if (!lineId) return;
                if (typeof window.ocEnsureAllGridRows === 'function' && window.ocGridHasMoreRows && window.ocGridHasMoreRows()) {
                    await window.ocEnsureAllGridRows('Učitavam redove…');
                }
                if (typeof window.ocJumpToGapLine === 'function') {
                    window.ocJumpToGapLine(lineId);
                }
            });
        }

        let debounce = null;
        input.addEventListener('input', function () {
            gapMode = false;
            if (debounce) clearTimeout(debounce);
            debounce = setTimeout(function () {
                runFind(input.value, false);
            }, 180);
        });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                gapMode = false;
                if (e.shiftKey) step(-1);
                else if (hits.length && normalizeText(input.value) === normalizeText(lastQuery)) step(1);
                else runFind(input.value, false);
            } else if (e.key === 'Escape') {
                input.value = '';
                lastQuery = '';
                gapMode = false;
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
                gapMode = false;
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
        scrollEl.addEventListener('click', function (e) {
            if (e.target.closest('[data-oc-sheet-tab]')) {
                requestAnimationFrame(function () {
                    updateScrollBtns();
                    setTimeout(updateScrollBtns, 50);
                });
            }
        });
        updateScrollBtns();
        setTimeout(updateScrollBtns, 300);
        setTimeout(updateScrollBtns, 1000);
    }
})();
</script>
<script>
(function () {
    var marked = [];
    var current = null;
    function colIndex(letters) {
        var n = 0;
        var s = String(letters || '').toUpperCase();
        for (var i = 0; i < s.length; i++) n = n * 26 + (s.charCodeAt(i) - 64);
        return n;
    }
    function rangesOf(text) {
        var out = [];
        var re = /([A-Z]{1,3})\s*(\d+)\s*(?::\s*([A-Z]{1,3})\s*(\d+))?/gi;
        var m;
        while ((m = re.exec(String(text || '')))) {
            var c1 = colIndex(m[1]);
            var r1 = parseInt(m[2], 10);
            var c2 = m[3] ? colIndex(m[3]) : c1;
            var r2 = m[4] ? parseInt(m[4], 10) : r1;
            if (!c1 || !r1 || !c2 || !r2) continue;
            out.push({ c1: Math.min(c1, c2), c2: Math.max(c1, c2), r1: Math.min(r1, r2), r2: Math.max(r1, r2) });
        }
        return out;
    }
    function clearMarks() {
        marked.forEach(function (el) { el.classList.remove('oc-sum-mark'); });
        marked = [];
        current = null;
    }
    document.addEventListener('mouseover', function (event) {
        var td = event.target.closest ? event.target.closest('td[data-oc-sum]') : null;
        if (!td || td === current) return;
        clearMarks();
        current = td;
        var raw = String(td.getAttribute('data-oc-sum') || '').replace(/"[^"]*"/g, '').replace(/(?:'[^']+'|[A-Za-z0-9_ ]+)!\$?[A-Z]{1,3}\$?\d+(?::\$?[A-Z]{1,3}\$?\d+)?/gi, '');
        var ranges = rangesOf(raw);
        var block = td.closest('.js-oc-sheet-block') || td.closest('table') || document;
        block.querySelectorAll('td[data-oc-addr]').forEach(function (el) {
            if (el === td) return;
            var addr = /^([A-Z]{1,3})(\d+)$/i.exec(String(el.getAttribute('data-oc-addr') || ''));
            if (!addr) return;
            var c = colIndex(addr[1]);
            var r = parseInt(addr[2], 10);
            for (var i = 0; i < ranges.length; i++) {
                var range = ranges[i];
                if (c >= range.c1 && c <= range.c2 && r >= range.r1 && r <= range.r2) {
                    el.classList.add('oc-sum-mark');
                    marked.push(el);
                    break;
                }
            }
        });
    });
    document.addEventListener('mouseout', function (event) {
        var td = event.target.closest ? event.target.closest('td[data-oc-sum]') : null;
        if (!td || td !== current) return;
        var next = event.relatedTarget;
        if (next && td.contains(next)) return;
        clearMarks();
    });
})();
</script>
@endpush
