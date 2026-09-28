@extends('layouts.app')
@include('layouts.navigation')

@section('content')
@php
    $bids = $comparison->bids;
    $rows = $diff['rows'] ?? [];
    $counts = $diff['counts'] ?? [];
    $fmt = fn ($n) => $n === null || $n === '' ? '—' : number_format((float) $n, 2, ',', '.');
    $composed = $composed ?? ['total' => 0, 'selected_count' => 0, 'line_count' => count($rows), 'included_count' => 0];
    $selectUrlTpl = url('/poredjenje-ponuda/'.$comparison->id.'/linija/__LINE__/izbor');
@endphp
<style>
    .oc-cell-ok { background: #ffffff; }
    .oc-cell-changed { background: #ffe0b2; }
    .oc-cell-missing { background: #ffcdd2; }
    .oc-cell-added { background: #bbdefb; }
    .oc-cell-opis { background: #ffebee; }
    .oc-table th, .oc-table td { font-size: 0.82rem; vertical-align: top; }
    .oc-sticky { position: sticky; left: 0; background: #f8f9fa; z-index: 2; }
    .oc-table del { text-decoration: line-through; }
    .js-oc-pick { cursor: pointer; }
    .js-oc-pick:hover { filter: brightness(0.96); }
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
            @if($comparison->predmer_name || $comparison->predmer_url)
                <div class="small mt-1">
                    Predmer investitora:
                    @if($comparison->predmer_url)
                        <a href="{{ $comparison->predmer_url }}" target="_blank" rel="noopener">{{ $comparison->predmer_name ?: 'Drive' }}</a>
                    @else
                        {{ $comparison->predmer_name }}
                    @endif
                    · klikni na cenu da je izabereš za izlaznu / osnovni predmer
                </div>
            @endif
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('offer-comparison.index', array_filter(['tender_id' => $comparison->tender_id, 'project_id' => $comparison->project_id])) }}"
               class="btn btn-outline-secondary btn-sm">← Lista</a>
            @if($comparison->tender_id)
                <a href="{{ route('analiza.ponuda', $comparison->tender_id) }}" class="btn btn-outline-secondary btn-sm">Saglasnosti na ponude</a>
            @endif
            <form method="POST" action="{{ route('offer-comparison.rerun', $comparison) }}">
                @csrf
                <button type="submit" class="btn btn-outline-primary btn-sm"
                        onclick="return confirm('Ponovo izračunati poređenje (isti fajlovi sa Drive)? Izbor cena se resetuje.');">
                    Ponovo izračunaj
                </button>
            </form>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if($comparison->error_message)
        <div class="alert alert-danger">{{ $comparison->error_message }}</div>
    @endif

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
            <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3 py-3">
                <div>
                    <div class="text-muted small">Naša vrednost (količine investitora × izabrane jc)</div>
                    <div class="fs-4 fw-bold" id="oc-total">{{ $fmt($composed['total'] ?? 0) }}</div>
                    <div class="small text-muted">
                        Izabrano <span id="oc-selected-count">{{ (int) ($composed['selected_count'] ?? 0) }}</span>
                        od <span id="oc-line-count">{{ (int) ($composed['line_count'] ?? count($rows)) }}</span> pozicija.
                        Bez klika ostaje cena iz predmera investitora.
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('offer-comparison.izlazna-draft.save', $comparison) }}">
                        @csrf
                        <button type="submit" class="btn btn-success">
                            Sačuvaj draft predmer + predračun
                        </button>
                    </form>
                    @if($comparison->tender_id)
                        <form method="POST" action="{{ route('offer-comparison.form-izlazna', $comparison) }}">
                            @csrf
                            <button type="submit" class="btn btn-outline-primary"
                                    onclick="return confirm('Formirati novu izlaznu ponudu odmah (bez drafta)?');">
                                Formiraj izlaznu odmah
                            </button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('offer-comparison.form-osnovni-predmer', $comparison) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-primary">
                            Formiraj osnovni predmer
                        </button>
                    </form>
                </div>
            </div>
        </div>

        @php
            $predmerAvail = $availableSheets['predmer'] ?? [];
            $bidAvail = $availableSheets['bids'] ?? [];
            $predmerSelected = $comparison->predmerSheets() ?? $predmerAvail;
            $sheetStatusMap = $sheetStatusMap ?? [];
            $sheetReadyUrl = route('offer-comparison.sheet-ready', $comparison);
        @endphp
        @if(!empty($predmerAvail) || collect($bidAvail)->flatten()->isNotEmpty())
        <div class="card mb-3 border-secondary">
            <div class="card-header py-2 small fw-semibold d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span>Sheet filter + spremnost (svako označi svoj sheet)</span>
                @php
                    $allSheetKeys = collect($predmerAvail)->map(fn ($s) => \App\Models\OfferComparisonSheetStatus::lookupKey('predmer', $s));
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
            <div class="card-body py-2 small">
                <form method="POST" action="{{ route('offer-comparison.sheets', $comparison) }}" id="oc-sheet-filter-form">
                    @csrf
                </form>

                @if(!empty($predmerAvail))
                    <div class="mb-3">
                        <div class="fw-semibold mb-2">Predmer — sheet-ovi</div>
                        <div class="d-flex flex-column gap-2">
                            @foreach($predmerAvail as $sheet)
                                @php
                                    $stKey = \App\Models\OfferComparisonSheetStatus::lookupKey('predmer', $sheet);
                                    $st = $sheetStatusMap[$stKey] ?? null;
                                    $isReady = (bool) ($st?->is_ready);
                                @endphp
                                <div class="d-flex flex-wrap align-items-center gap-2 border rounded px-2 py-1 {{ $isReady ? 'border-success bg-success-subtle' : '' }}">
                                    <label class="form-check mb-0">
                                        <input form="oc-sheet-filter-form" class="form-check-input" type="checkbox" name="predmer_sheets[]" value="{{ $sheet }}"
                                               @checked(in_array($sheet, $predmerSelected, true))>
                                        <span class="form-check-label">{{ $sheet }}</span>
                                    </label>
                                    <form method="POST" action="{{ $sheetReadyUrl }}" class="ms-auto">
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
                                            {{ $st?->readyByUser?->name ?? '—' }}
                                            @if($st?->ready_at) · {{ $st->ready_at->format('d.m. H:i') }}@endif
                                        </span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                @foreach($comparison->bids as $bid)
                    @php $sheets = $bidAvail[(string) $bid->id] ?? []; @endphp
                    @continue(empty($sheets))
                    <div class="mb-3">
                        <div class="fw-semibold mb-2">{{ $bid->displayLabel() }} — sheet-ovi</div>
                        <div class="d-flex flex-column gap-2">
                            @foreach($sheets as $sheet)
                                @php
                                    $stKey = \App\Models\OfferComparisonSheetStatus::lookupKey(\App\Models\OfferComparisonSheetStatus::bidKey($bid->id), $sheet);
                                    $st = $sheetStatusMap[$stKey] ?? null;
                                    $isReady = (bool) ($st?->is_ready);
                                @endphp
                                <div class="d-flex flex-wrap align-items-center gap-2 border rounded px-2 py-1 {{ $isReady ? 'border-success bg-success-subtle' : '' }}">
                                    <label class="form-check mb-0">
                                        <input form="oc-sheet-filter-form" class="form-check-input" type="checkbox" name="bid_sheets[{{ $bid->id }}][]" value="{{ $sheet }}"
                                               @checked(is_array($bid->selected_sheets) ? in_array($sheet, $bid->selected_sheets, true) : true)>
                                        <span class="form-check-label">{{ $sheet }}</span>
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
                                            {{ $st?->readyByUser?->name ?? '—' }}
                                            @if($st?->ready_at) · {{ $st->ready_at->format('d.m. H:i') }}@endif
                                        </span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach

                <button form="oc-sheet-filter-form" type="submit" class="btn btn-sm btn-outline-dark"
                        onclick="return confirm('Primeniti sheet filter i ponovo uporediti? Izbor cena se resetuje.');">
                    Primeni sheet-ove i ponovo uporedi
                </button>
            </div>
        </div>
        @endif

        @if(($izlaznaDrafts ?? collect())->isNotEmpty())
        <div class="card mb-3">
            <div class="card-header py-2 small fw-semibold">Draft verzije izlazne (predmer + predračun)</div>
            <div class="card-body py-2">
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <thead>
                            <tr>
                                <th>Verzija</th>
                                <th>Status</th>
                                <th>Ukupno</th>
                                <th>Datum</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($izlaznaDrafts as $draft)
                                <tr>
                                    <td>v{{ $draft->version_no }}</td>
                                    <td><span class="badge text-bg-secondary">{{ $draft->status }}</span></td>
                                    <td>{{ $fmt($draft->total) }}</td>
                                    <td class="small">{{ optional($draft->created_at)->format('d.m.Y H:i') }}</td>
                                    <td class="text-end">
                                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('offer-comparison.izlazna-draft.download', [$comparison, $draft, 'predmer']) }}">Predmer</a>
                                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('offer-comparison.izlazna-draft.download', [$comparison, $draft, 'predracun']) }}">Predračun</a>
                                        @if($comparison->tender_id && ! $draft->isPublished())
                                            <form method="POST" class="d-inline" action="{{ route('offer-comparison.izlazna-draft.publish', [$comparison, $draft]) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-primary"
                                                        onclick="return confirm('Objaviti draft v{{ $draft->version_no }} kao izlaznu ponudu?');">
                                                    Objavi
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        @endif

        <div class="d-flex flex-wrap gap-1 mb-3" id="cmp-filters">
            <button type="button" class="btn btn-sm btn-dark" data-cmp-filter="all">Sve ({{ (int) ($counts['total'] ?? count($rows)) }})</button>
            <button type="button" class="btn btn-sm btn-outline-success" data-cmp-filter="unique_b">Nove ({{ (int) ($counts['unique_b'] ?? 0) }})</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-cmp-filter="unique_a">Samo u predmeru ({{ (int) ($counts['unique_a'] ?? 0) }})</button>
            <button type="button" class="btn btn-sm btn-outline-danger" data-cmp-filter="opis">Izmenjen opis ({{ (int) ($counts['opis_changed'] ?? 0) }})</button>
            <button type="button" class="btn btn-sm btn-outline-warning" data-cmp-filter="cena">Δ cena ({{ (int) ($counts['cena_diff'] ?? 0) }})</button>
            <button type="button" class="btn btn-sm btn-outline-info" data-cmp-filter="isporuka">Δ isporuka ({{ (int) ($counts['isporuka_diff'] ?? 0) }})</button>
        </div>
        <div class="table-responsive border rounded">
            <table class="table table-bordered table-sm oc-table mb-0" id="cmp-table"
                   data-select-url="{{ $selectUrlTpl }}">
                <thead class="table-light">
                    <tr>
                        <th>Oznaka</th>
                        <th class="oc-sticky">Šifra / rb</th>
                        <th>Opis predmer</th>
                        <th>JM</th>
                        <th>Predmer kol.</th>
                        <th>Predmer jc</th>
                        <th>Predmer uk.</th>
                        <th>Isporuka predmer</th>
                        @foreach($bids as $bid)
                            <th colspan="5" class="text-center">{{ $bid->displayLabel() }}</th>
                        @endforeach
                    </tr>
                    <tr>
                        <th></th>
                        <th class="oc-sticky"></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        @foreach($bids as $bid)
                            <th>opis</th>
                            <th>kol.</th>
                            <th>jc</th>
                            <th>uk.</th>
                            <th>isporuka</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $row)
                        @php
                            $kind = $row['kind'] ?? 'ok';
                            $badge = match ($kind) {
                                'unique_b' => 'bg-success',
                                'unique_a' => 'bg-secondary',
                                'opis_changed' => 'bg-danger',
                                'cena_diff' => 'bg-warning text-dark',
                                'isporuka_diff' => 'bg-info text-dark',
                                'qty_diff' => 'bg-warning text-dark',
                                default => 'bg-light text-dark',
                            };
                            $lineId = (int) ($row['line_id'] ?? 0);
                            $selectedBid = $row['selected_bid_id'] ?? null;
                            $predmerPicked = $selectedBid === null;
                        @endphp
                        <tr class="js-cmp-row"
                            data-cmp-kinds="{{ implode(' ', $row['filters'] ?? [$kind]) }}"
                            data-line-id="{{ $lineId }}"
                            data-selected-bid="{{ $selectedBid ?? '' }}">
                            <td>
                                <span class="badge {{ $badge }}">{{ $row['label'] ?? $kind }}</span>
                                @if(! empty($row['unique_b']) && $kind !== 'unique_b')
                                    <div><span class="badge bg-success">novo</span></div>
                                @endif
                                @if(! empty($row['opis_changed']) && $kind !== 'opis_changed')
                                    <div><span class="badge bg-danger">opis</span></div>
                                @endif
                                @if(! empty($row['cena_diff']) && $kind !== 'cena_diff')
                                    <div><span class="badge bg-warning text-dark">cena</span></div>
                                @endif
                                @if(! empty($row['isporuka_diff']) && $kind !== 'isporuka_diff')
                                    <div><span class="badge bg-info text-dark">isporuka</span></div>
                                @endif
                            </td>
                            <td class="oc-sticky">
                                <div class="fw-semibold">{{ $row['sifra'] ?: '—' }}</div>
                                @if(! empty($row['redni_broj']))
                                    <div class="text-muted">rb {{ $row['redni_broj'] }}</div>
                                @endif
                            </td>
                            <td style="min-width:180px;max-width:320px;">{!! $row['opis_html'] !!}</td>
                            <td>{{ $row['jm'] ?: '—' }}</td>
                            <td>{{ $fmt($row['predmer_kolicina'] ?? null) }}</td>
                            <td class="js-oc-pick oc-pick-predmer {{ $predmerPicked ? 'oc-picked-predmer' : '' }}"
                                data-bid-id=""
                                title="Zadrži cenu iz predmera investitora">
                                {{ $fmt($row['predmer_cena'] ?? null) }}
                            </td>
                            <td class="js-oc-pick oc-pick-predmer {{ $predmerPicked ? 'oc-picked-predmer' : '' }}"
                                data-bid-id=""
                                title="Zadrži cenu iz predmera investitora">
                                {{ $fmt($row['predmer_ukupno'] ?? null) }}
                            </td>
                            <td>{{ ($row['predmer_isporuka'] ?? '') !== '' ? $row['predmer_isporuka'] : '—' }}</td>
                            @foreach($bids as $bid)
                                @php $v = $row['bids'][(int) $bid->id] ?? null; @endphp
                                @if(! $v)
                                    <td class="oc-cell-missing" colspan="5">—</td>
                                @else
                                    @php
                                        $canPick = empty($v['missing']);
                                        $picked = $canPick && (int) $selectedBid === (int) $bid->id;
                                        $pickClass = $canPick ? 'js-oc-pick' : '';
                                        $pickedClass = $picked ? 'oc-picked' : '';
                                    @endphp
                                    <td class="{{ $v['css'] }} {{ $pickClass }} {{ $pickedClass }}"
                                        @if($canPick) data-bid-id="{{ $bid->id }}" title="Izaberi cenu: {{ $bid->displayLabel() }}" @endif
                                        style="min-width:160px;max-width:280px;">
                                        @if($v['missing'])
                                            <span class="small">nema</span>
                                        @elseif($v['added'])
                                            {!! $v['opis_html'] !!}
                                        @elseif($v['opis_changed'])
                                            {!! $v['opis_html'] !!}
                                        @else
                                            <span class="text-muted">isto</span>
                                        @endif
                                    </td>
                                    <td class="{{ $v['css'] }} {{ ! empty($v['qty_diff']) ? 'fw-semibold' : '' }} {{ $pickClass }} {{ $pickedClass }}"
                                        @if($canPick) data-bid-id="{{ $bid->id }}" title="Izaberi cenu: {{ $bid->displayLabel() }}" @endif>
                                        {{ $fmt($v['kolicina'] ?? null) }}
                                    </td>
                                    <td class="{{ $v['css'] }} {{ $pickClass }} {{ $pickedClass }}"
                                        @if($canPick) data-bid-id="{{ $bid->id }}" title="Izaberi cenu: {{ $bid->displayLabel() }}" @endif>
                                        <span class="{{ ! empty($v['cena_diff']) ? 'text-danger fw-semibold' : '' }}">
                                            {{ $fmt($v['cena'] ?? null) }}
                                        </span>
                                    </td>
                                    <td class="{{ $v['css'] }} {{ $pickClass }} {{ $pickedClass }}"
                                        @if($canPick) data-bid-id="{{ $bid->id }}" title="Izaberi cenu: {{ $bid->displayLabel() }}" @endif>
                                        <span class="{{ ! empty($v['cena_diff']) ? 'text-danger fw-semibold' : '' }}">
                                            {{ $fmt($v['ukupno'] ?? null) }}
                                        </span>
                                    </td>
                                    <td class="{{ $v['css'] }} {{ ! empty($v['isporuka_diff']) ? 'text-danger' : '' }} {{ $pickClass }} {{ $pickedClass }}"
                                        @if($canPick) data-bid-id="{{ $bid->id }}" title="Izaberi cenu: {{ $bid->displayLabel() }}" @endif>
                                        @if($v['missing'])
                                            —
                                        @elseif(! empty($v['isporuka_diff']))
                                            <div class="small"><del>{{ ($row['predmer_isporuka'] ?? '') !== '' ? $row['predmer_isporuka'] : '—' }}</del></div>
                                            <div>{{ ($v['isporuka'] ?? '') !== '' ? $v['isporuka'] : '—' }}</div>
                                        @else
                                            {{ ($v['isporuka'] ?? '') !== '' ? $v['isporuka'] : '—' }}
                                        @endif
                                    </td>
                                @endif
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="small text-muted mt-2">
            {{ count($rows) }} stavki · {{ $bids->count() }} ponuda.
            Klik na jc/uk. ponude bira tu cenu za poziciju; klik na predmer jc/uk. vraća cenu investitora.
            Izmenjen opis: crveni tekst je nov/izmenjen, precrtano je uklonjeno.
        </div>
    @elseif($comparison->status === 'processing')
        <div class="alert alert-warning">Obrada u toku — osveži stranicu za trenutak.</div>
    @else
        <div class="alert alert-secondary">Nema rezultata.</div>
    @endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    const table = document.getElementById('cmp-table');
    const filters = document.getElementById('cmp-filters');
    if (!table || !filters) return;
    filters.querySelectorAll('[data-cmp-filter]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const f = btn.getAttribute('data-cmp-filter');
            filters.querySelectorAll('button').forEach((b) => {
                b.classList.remove('btn-dark');
                if (!b.classList.contains('btn-outline-success')
                    && !b.classList.contains('btn-outline-secondary')
                    && !b.classList.contains('btn-outline-danger')
                    && !b.classList.contains('btn-outline-warning')
                    && !b.classList.contains('btn-outline-info')) {
                    b.classList.add('btn-outline-dark');
                }
            });
            btn.classList.remove('btn-outline-dark', 'btn-outline-success', 'btn-outline-secondary', 'btn-outline-danger', 'btn-outline-warning', 'btn-outline-info');
            btn.classList.add('btn-dark');
            table.querySelectorAll('.js-cmp-row').forEach((tr) => {
                const kinds = (tr.getAttribute('data-cmp-kinds') || '').split(/\s+/);
                tr.style.display = (f === 'all' || kinds.includes(f)) ? '' : 'none';
            });
        });
    });

    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const urlTpl = table.getAttribute('data-select-url') || '';
    const totalEl = document.getElementById('oc-total');
    const selectedEl = document.getElementById('oc-selected-count');

    function fmt(n) {
        if (n === null || n === undefined || n === '') return '—';
        return Number(n).toLocaleString('sr-RS', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function paintRow(tr, selectedBidId) {
        const selected = selectedBidId === null || selectedBidId === '' || selectedBidId === undefined
            ? ''
            : String(selectedBidId);
        tr.setAttribute('data-selected-bid', selected);
        tr.querySelectorAll('.js-oc-pick').forEach((td) => {
            td.classList.remove('oc-picked', 'oc-picked-predmer');
            const bid = td.getAttribute('data-bid-id') ?? '';
            if (selected === '' && bid === '') {
                td.classList.add('oc-picked-predmer');
            } else if (selected !== '' && bid === selected) {
                td.classList.add('oc-picked');
            }
        });
    }

    table.addEventListener('click', function (e) {
        const cell = e.target.closest('.js-oc-pick');
        if (!cell || !table.contains(cell)) return;
        const tr = cell.closest('.js-cmp-row');
        if (!tr) return;
        const lineId = tr.getAttribute('data-line-id');
        if (!lineId) return;
        const rawBid = cell.getAttribute('data-bid-id');
        const bidId = rawBid === null || rawBid === '' ? null : parseInt(rawBid, 10);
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
            body: JSON.stringify({ bid_id: bidId })
        }).then((res) => res.json().then((data) => ({ ok: res.ok, data })))
            .then(({ ok, data }) => {
                if (!ok) {
                    alert(data.message || 'Izbor nije sačuvan.');
                    return;
                }
                paintRow(tr, data.selected_bid_id);
                if (totalEl && data.totals) {
                    totalEl.textContent = fmt(data.totals.ukupno);
                }
                if (selectedEl && data.totals) {
                    selectedEl.textContent = String(data.totals.selected_count ?? 0);
                }
            })
            .catch(() => alert('Greška pri čuvanju izbora.'))
            .finally(() => tr.classList.remove('is-picking'));
    });
})();
</script>
@endpush
