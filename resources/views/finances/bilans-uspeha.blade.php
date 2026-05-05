@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h2 class="h4 mb-1">Bilans uspeha</h2>
            <p class="text-muted small mb-0">Tabela: Grupa računa/račun · Pozicija · Period A/B/C (A = {{ (int)($years[0] ?? 0) }}).</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('finances.bilans-stanja') }}" class="btn btn-sm btn-outline-primary">Bilans stanja</a>
            <a href="{{ route('finances.finansije') }}" class="btn btn-sm btn-outline-secondary">← Finansijski pregled</a>
        </div>
    </div>

    @if(!empty($error))
        <div class="alert alert-danger">
            Greška pri čitanju iz FIN baze: {{ $error }}
        </div>
    @endif

    <form method="GET" action="{{ route('finances.bilans-uspeha') }}" class="card card-body mb-3">
        <div class="row g-2">
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Period A (godina)</label>
                <input name="period_a" value="{{ $years[0] ?? '' }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Period B (godina)</label>
                <input name="period_b" value="{{ $years[1] ?? '' }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Period C (godina)</label>
                <input name="period_c" value="{{ $years[2] ?? '' }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Period D (godina)</label>
                <input name="period_d" value="{{ $years[3] ?? '' }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Datum od</label>
                <input type="date" name="datum_od" value="{{ $filters['datum_od'] ?? '' }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Datum do</label>
                <input type="date" name="datum_do" value="{{ $filters['datum_do'] ?? '' }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Status</label>
                <input name="status" value="{{ $filters['status'] ?? '' }}" class="form-control form-control-sm" placeholder="npr. KNJ">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Tip</label>
                <input name="tip" value="{{ $filters['tip'] ?? '' }}" class="form-control form-control-sm" placeholder="npr. UR">
            </div>
            <div class="col-md-4">
                <label class="form-label small text-muted mb-1">Opis</label>
                <input name="opis" value="{{ $filters['opis'] ?? '' }}" class="form-control form-control-sm" placeholder="pretraga po opisu">
            </div>
            <div class="col-md-4">
                <label class="form-label small text-muted mb-1">Partner</label>
                <input name="partner" value="{{ $filters['partner'] ?? '' }}" class="form-control form-control-sm" placeholder="naziv partnera">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">OJ</label>
                <input name="oj" value="{{ $filters['oj'] ?? '' }}" class="form-control form-control-sm" placeholder="organizaciona jedinica">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">PIB</label>
                <input name="pib" value="{{ $filters['pib'] ?? '' }}" class="form-control form-control-sm" placeholder="PIB">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Broj naloga</label>
                <input name="broj_naloga" value="{{ $filters['broj_naloga'] ?? '' }}" class="form-control form-control-sm" placeholder="npr. 2026/">
            </div>

            <div class="col-md-4 d-flex align-items-end gap-2">
                <button class="btn btn-sm btn-primary" type="submit">Primeni filter</button>
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('finances.bilans-uspeha') }}">Poništi filtere</a>
            </div>
        </div>
        <div class="small text-muted mt-2">
            Kolone su saldo <strong>duguje − potražuje</strong> po godinama (Period A–D). Filteri (partner/opis/oj…) se primenjuju na FIN podatke.
        </div>
    </form>

    <div class="table-responsive border rounded">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="min-width: 220px;">Grupa računa / račun</th>
                    <th style="min-width: 320px;">Pozicija</th>
                    <th class="text-end">Period A ({{ (int)($years[0] ?? 0) }})</th>
                    <th class="text-end">Period B ({{ (int)($years[1] ?? 0) }})</th>
                    <th class="text-end">Period C ({{ (int)($years[2] ?? 0) }})</th>
                    <th class="text-end">Period D ({{ (int)($years[3] ?? 0) }})</th>
                </tr>
            </thead>
            <tbody>
                @foreach(($rows ?? collect()) as $r)
                    @php
                        $isSection = ($r->type ?? '') === 'section';
                        $isCalc = ($r->type ?? '') === 'calc';
                        $cls = $isSection ? 'table-secondary' : ($isCalc ? 'table-warning' : '');
                        $canLink = !$isSection && !$isCalc && !empty($r->group);
                        $detailQuery = array_filter(array_merge(($filters ?? []), [
                            'view' => 'detaljno',
                            // prefiksi konta / formula string (controller extracts digits)
                            'konta' => (string) ($r->group ?? ''),
                            // default: otvori detalje za Period A godinu
                            'datum_od' => !empty($years[0]) ? ((int)$years[0] . '-01-01') : null,
                            'datum_do' => !empty($years[0]) ? ((int)$years[0] . '-12-31') : null,
                        ]));
                    @endphp
                    <tr class="{{ $cls }}">
                        <td class="{{ $isSection ? 'fw-semibold' : '' }}">
                            @if($canLink)
                                <a href="{{ route('finances.kontoStavke', $detailQuery) }}" class="text-decoration-none">
                                    {{ $r->group }}
                                </a>
                            @else
                                {{ $r->group ?: '—' }}
                            @endif
                        </td>
                        <td class="{{ $isSection ? 'fw-semibold' : '' }}">{{ $r->pos }}</td>
                        <td class="text-end">{{ number_format((float)($r->values[$years[0]] ?? 0), 2, ',', '.') }}</td>
                        <td class="text-end">{{ number_format((float)($r->values[$years[1]] ?? 0), 2, ',', '.') }}</td>
                        <td class="text-end">{{ number_format((float)($r->values[$years[2]] ?? 0), 2, ',', '.') }}</td>
                        <td class="text-end">{{ number_format((float)($r->values[$years[3]] ?? 0), 2, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
