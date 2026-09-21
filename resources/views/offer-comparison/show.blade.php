@extends('layouts.app')
@include('layouts.navigation')

@section('content')
@php
    $bids = $comparison->bids;
    $rows = $diff['rows'] ?? [];
    $counts = $diff['counts'] ?? [];
    $fmt = fn ($n) => $n === null || $n === '' ? '—' : number_format((float) $n, 2, ',', '.');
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
                    Predmer:
                    @if($comparison->predmer_url)
                        <a href="{{ $comparison->predmer_url }}" target="_blank" rel="noopener">{{ $comparison->predmer_name ?: 'Drive' }}</a>
                    @else
                        {{ $comparison->predmer_name }}
                    @endif
                    · uparivanje po opisu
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
                        onclick="return confirm('Ponovo izračunati poređenje (isti fajlovi sa Drive)?');">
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

    @if($comparison->status === 'ready' || $comparison->lines->isNotEmpty())
        <div class="d-flex flex-wrap gap-1 mb-3" id="cmp-filters">
            <button type="button" class="btn btn-sm btn-dark" data-cmp-filter="all">Sve ({{ (int) ($counts['total'] ?? count($rows)) }})</button>
            <button type="button" class="btn btn-sm btn-outline-success" data-cmp-filter="unique_b">Nove ({{ (int) ($counts['unique_b'] ?? 0) }})</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-cmp-filter="unique_a">Samo u predmeru ({{ (int) ($counts['unique_a'] ?? 0) }})</button>
            <button type="button" class="btn btn-sm btn-outline-danger" data-cmp-filter="opis">Izmenjen opis ({{ (int) ($counts['opis_changed'] ?? 0) }})</button>
            <button type="button" class="btn btn-sm btn-outline-warning" data-cmp-filter="cena">Δ cena ({{ (int) ($counts['cena_diff'] ?? 0) }})</button>
            <button type="button" class="btn btn-sm btn-outline-info" data-cmp-filter="isporuka">Δ isporuka ({{ (int) ($counts['isporuka_diff'] ?? 0) }})</button>
        </div>
        <div class="table-responsive border rounded">
            <table class="table table-bordered table-sm oc-table mb-0" id="cmp-table">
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
                        @endphp
                        <tr class="js-cmp-row" data-cmp-kinds="{{ implode(' ', $row['filters'] ?? [$kind]) }}">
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
                            <td>{{ $fmt($row['predmer_cena'] ?? null) }}</td>
                            <td>{{ $fmt($row['predmer_ukupno'] ?? null) }}</td>
                            <td>{{ ($row['predmer_isporuka'] ?? '') !== '' ? $row['predmer_isporuka'] : '—' }}</td>
                            @foreach($bids as $bid)
                                @php $v = $row['bids'][(int) $bid->id] ?? null; @endphp
                                @if(! $v)
                                    <td class="oc-cell-missing" colspan="5">—</td>
                                @else
                                    <td class="{{ $v['css'] }}" style="min-width:160px;max-width:280px;">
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
                                    <td class="{{ $v['css'] }} {{ ! empty($v['qty_diff']) ? 'fw-semibold' : '' }}">
                                        {{ $fmt($v['kolicina'] ?? null) }}
                                    </td>
                                    <td class="{{ $v['css'] }}">
                                        <span class="{{ ! empty($v['cena_diff']) ? 'text-danger fw-semibold' : '' }}">
                                            {{ $fmt($v['cena'] ?? null) }}
                                        </span>
                                    </td>
                                    <td class="{{ $v['css'] }}">
                                        <span class="{{ ! empty($v['cena_diff']) ? 'text-danger fw-semibold' : '' }}">
                                            {{ $fmt($v['ukupno'] ?? null) }}
                                        </span>
                                    </td>
                                    <td class="{{ $v['css'] }} {{ ! empty($v['isporuka_diff']) ? 'text-danger' : '' }}">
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
            Izmenjen opis: crveni tekst je nov/izmenjen, precrtano je uklonjeno. Nove pozicije su samo u ponudi. Δ cena i Δ isporuka su odvojene od opisa.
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
})();
</script>
@endpush
