@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4">
    @php
        $isFromBilans = !empty($fromBilans ?? false);
        $bilansKind = (string) ($filters['bilans_kind'] ?? request('bilans_kind', ''));
    @endphp
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div>
            <h1 class="h5 mb-0">
                @if($isFromBilans)
                    Pregled stavki – {{ $bilansPos ?? '' }}
                @else
                    Finansije – stavke naloga (filter po kontu)
                @endif
            </h1>
            @if($isFromBilans)
                <div class="small text-muted">
                    Konta: <code>{{ $filters['konta'] ?? '' }}</code>
                    @if(!empty($filters['datum_od']) || !empty($filters['datum_do']))
                        · Period:
                        {{ !empty($filters['datum_od']) ? \Carbon\Carbon::parse($filters['datum_od'])->format('d.m.Y') : '—' }}
                        –
                        {{ !empty($filters['datum_do']) ? \Carbon\Carbon::parse($filters['datum_do'])->format('d.m.Y') : '—' }}
                    @endif
                </div>
            @endif
        </div>
        <div class="d-flex gap-2">
            @if($isFromBilans)
                <a href="{{ route('finances.bilans-uspeha') }}" class="btn btn-sm btn-outline-secondary">← Bilans uspeha</a>
                <a href="{{ route('finances.bilans-stanja') }}" class="btn btn-sm btn-outline-secondary">← Bilans stanja</a>
            @else
                <a href="{{ route('finances.finansije') }}" class="btn btn-sm btn-outline-secondary">← Nazad na Finansijski pregled</a>
            @endif
        </div>
    </div>

    @if(!empty($error))
        <div class="alert alert-danger">
            Greška pri čitanju iz FIN baze: {{ $error }}
        </div>
    @endif

    @if(!empty($defaultDateRangeApplied))
        <div class="alert alert-info py-2 small">
            Prikaz je automatski ograničen na tekuću godinu radi bržeg učitavanja. Proširite period pomoću filtera <strong>Datum od / do</strong>.
        </div>
    @endif

    @unless($isFromBilans)
    <form method="GET" action="{{ route('finances.kontoStavke') }}" class="card card-body mb-3">
        <div class="row g-2">
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Prikaz</label>
                <select name="view" class="form-select form-select-sm">
                    <option value="detaljno" @selected(($viewMode ?? 'detaljno') === 'detaljno')>Detaljno</option>
                    <option value="grupisano_konto" @selected(($viewMode ?? 'detaljno') === 'grupisano_konto')>Grupisano (broj konta)</option>
                    <option value="grupisano_nalog" @selected(($viewMode ?? 'detaljno') === 'grupisano_nalog')>Grupisano (broj naloga)</option>
                    <option value="grupisano_grupa" @selected(($viewMode ?? 'detaljno') === 'grupisano_grupa')>Grupisano (grupa računa)</option>
                </select>
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" value="1" id="compare_years" name="compare_years"
                        @checked((bool)($compareYears ?? false))>
                    <label class="form-check-label small text-muted" for="compare_years">
                        Uporedno po godinama
                    </label>
                </div>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Konto</label>
                <input name="konto" value="{{ $filters['konto'] ?? '' }}" class="form-control form-control-sm" placeholder="npr. 450">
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
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Broj naloga</label>
                <input name="broj_naloga" value="{{ $filters['broj_naloga'] ?? '' }}" class="form-control form-control-sm" placeholder="npr. 2026/">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Vrsta analitike</label>
                <input name="vrsta_analitike" value="{{ $filters['vrsta_analitike'] ?? '' }}" class="form-control form-control-sm" placeholder="npr. projekat">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Subanalitika</label>
                <input name="subanalitika" value="{{ $filters['subanalitika'] ?? '' }}" class="form-control form-control-sm" placeholder="šifra vrednosti">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Šifra artikla</label>
                <input name="sifra_artikla" value="{{ $filters['sifra_artikla'] ?? '' }}" class="form-control form-control-sm" placeholder="npr. MAT089">
            </div>
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">Naziv artikla</label>
                <input name="naziv_artikla" value="{{ $filters['naziv_artikla'] ?? '' }}" class="form-control form-control-sm" placeholder="npr. PREVOZ MIKSEROM">
            </div>
            <div class="col-md-1">
                <label class="form-label small text-muted mb-1">JM</label>
                <input name="jedinica_mere" value="{{ $filters['jedinica_mere'] ?? '' }}" class="form-control form-control-sm" placeholder="m3">
            </div>
            <div class="col-md-1">
                <label class="form-label small text-muted mb-1">Kol.</label>
                <input type="number" step="0.01" name="kolicina" value="{{ $filters['kolicina'] ?? '' }}" class="form-control form-control-sm" placeholder="12">
            </div>
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">Opis (opšte)</label>
                <input name="opis" value="{{ $filters['opis'] ?? '' }}" class="form-control form-control-sm" placeholder="bilo koji deo opisa">
            </div>

            <div class="col-md-4">
                <label class="form-label small text-muted mb-1">Partner</label>
                <input name="partner" value="{{ $filters['partner'] ?? '' }}" class="form-control form-control-sm" placeholder="naziv partnera">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Projekat (OJ)</label>
                <input name="oj" value="{{ $filters['oj'] ?? '' }}" class="form-control form-control-sm" placeholder="npr. 114-23-316">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">PIB / OIB</label>
                <input name="pib" value="{{ $filters['pib'] ?? '' }}" class="form-control form-control-sm" placeholder="PIB ili OIB">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Po strani</label>
                <select name="per_page" class="form-select form-select-sm">
                    @foreach([25,50,100,200] as $pp)
                        <option value="{{ $pp }}" @selected(($filters['per_page'] ?? 50) == $pp)>{{ $pp }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4 d-flex align-items-end gap-2">
                <button class="btn btn-sm btn-primary" type="submit">Primeni filter</button>
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('finances.kontoStavke') }}">Poništi filtere</a>
            </div>
        </div>
        <div class="small text-muted mt-2">
            Artikal, JM i količina se povlače iz <code>fd_ir_stavka</code> / <code>fd_ur_stavka</code> preko
            <code>broj_dokumenta</code> + partnera. Rezervno: <code>subanalitika</code> i <code>opis</code> sa stavke knjiženja.
            Za pretragu po analitici projekta unesite <strong>Vrsta analitike = projekat</strong> i
            <strong>Subanalitika = puna vrednost analitike projekta</strong>; taj slučaj koristi ubrzani filter.
        </div>
    </form>
    @endunless

    <div class="table-responsive border rounded">
        @if(in_array(($viewMode ?? 'detaljno'), ['grupisano_konto','grupisano_nalog','grupisano_grupa'], true))
            @php
                $yearCols = [];
                if (!empty($compareYears)) {
                    $items = method_exists($rows, 'items') ? $rows->items() : $rows;
                    foreach ($items as $rr) {
                        if (!is_object($rr)) continue;
                        foreach (get_object_vars($rr) as $k => $v) {
                            if (preg_match('/^(duguje|potrazuje)_(\\d{4})$/', (string) $k, $m)) {
                                $yearCols[(int) $m[2]] = true;
                            }
                        }
                    }
                    $yearCols = array_keys($yearCols);
                    sort($yearCols);
                }
            @endphp
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>
                            @if(($viewMode ?? 'detaljno') === 'grupisano_konto')
                                Konto
                            @elseif(($viewMode ?? 'detaljno') === 'grupisano_nalog')
                                Broj naloga
                            @else
                                Grupa računa
                            @endif
                        </th>
                        <th>
                            @if(($viewMode ?? 'detaljno') === 'grupisano_nalog')
                                (konto: naziv – informativno)
                            @else
                                Naziv konta
                            @endif
                        </th>
                        <th class="text-end">Stavki</th>
                        <th class="text-end">Duguje</th>
                        <th class="text-end">Potražuje</th>
                        <th class="text-end">Saldo</th>
                        @foreach($yearCols as $y)
                            <th class="text-end">Saldo {{ $y }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $r)
                        @php
                            $dug = (float) ($r->duguje ?? 0);
                            $pot = (float) ($r->potrazuje ?? 0);
                            $saldo = $dug - $pot;
                        @endphp
                        <tr>
                            <td class="fw-semibold">
                                @if(($viewMode ?? 'detaljno') === 'grupisano_konto')
                                    {{ $r->konto_broj ?? '—' }}
                                @elseif(($viewMode ?? 'detaljno') === 'grupisano_nalog')
                                    {{ $r->broj_naloga ?? '—' }}
                                @else
                                    {{ $r->grupa_racuna ?? '—' }}
                                @endif
                            </td>
                            <td class="small text-muted">{{ $r->konto_naziv ?? '—' }}</td>
                            <td class="text-end font-monospace">{{ (int) ($r->stavki ?? 0) }}</td>
                            <td class="text-end font-monospace">{{ number_format($dug, 2, ',', '.') }}</td>
                            <td class="text-end font-monospace">{{ number_format($pot, 2, ',', '.') }}</td>
                            <td class="text-end font-monospace">{{ number_format(abs($saldo), 2, ',', '.') }}</td>
                            @foreach($yearCols as $y)
                                @php
                                    $dy = (float) ($r->{'duguje_'.$y} ?? 0);
                                    $py = (float) ($r->{'potrazuje_'.$y} ?? 0);
                                    $sy = $dy - $py;
                                @endphp
                                <td class="text-end font-monospace">{{ number_format(abs($sy), 2, ',', '.') }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ 6 + count($yearCols) }}" class="text-center text-muted p-4">Nema rezultata za izabrane filtere.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        @else
            @php
                $items = method_exists($rows, 'items') ? collect($rows->items()) : collect($rows);
                $byKonto = $items->groupBy(fn ($r) => (string)($r->konto_broj ?? '—'));
                $showBilansPotrazuje = $isFromBilans && in_array($bilansKind, ['prihod', 'pasiva'], true);
                $showBilansDuguje = $isFromBilans && in_array($bilansKind, ['rashod', 'aktiva'], true);
            @endphp

            @if($items->isEmpty())
                <div class="text-center text-muted p-4">Nema rezultata za izabrane filtere.</div>
            @else
                <div class="accordion" id="kontoDetaljnoAccordion">
                    @foreach($byKonto as $kontoBroj => $group)
                        @php
                            $first = $group->first();
                            $kontoNaziv = $first->konto_naziv ?? '';
                            $dug = (float) $group->sum(fn ($r) => (float)($r->duguje ?? 0));
                            $pot = (float) $group->sum(fn ($r) => (float)($r->potrazuje ?? 0));
                            $saldo = $dug - $pot;
                            $saldoLabel = $showBilansPotrazuje
                                ? 'Ukupno potražuje'
                                : ($showBilansDuguje ? 'Ukupno duguje' : 'Saldo');
                            $saldoDisplay = $showBilansPotrazuje
                                ? $pot
                                : ($showBilansDuguje ? $dug : abs($saldo));
                            $idx = $loop->index;
                        @endphp
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="heading-konto-{{ $idx }}">
                                <button class="accordion-button {{ $idx > 0 ? 'collapsed' : '' }}" type="button"
                                    data-bs-toggle="collapse" data-bs-target="#collapse-konto-{{ $idx }}"
                                    aria-expanded="{{ $idx === 0 ? 'true' : 'false' }}"
                                    aria-controls="collapse-konto-{{ $idx }}">
                                    <span class="fw-semibold">{{ $kontoBroj }}</span>
                                    <span class="text-muted ms-2 small">{{ $kontoNaziv }}</span>
                                    <span class="badge bg-secondary ms-2">{{ $group->count() }} stav.</span>
                                    <span class="badge bg-light text-dark border ms-2">{{ $saldoLabel }}: {{ number_format($saldoDisplay, 2, ',', '.') }}</span>
                                </button>
                            </h2>
                            <div id="collapse-konto-{{ $idx }}" class="accordion-collapse collapse {{ $idx === 0 ? 'show' : '' }}"
                                aria-labelledby="heading-konto-{{ $idx }}" data-bs-parent="#kontoDetaljnoAccordion">
                                <div class="accordion-body p-0">
                                    <div class="table-responsive">
                                        @php
                                            $byPartner = collect($group)->groupBy(function ($r) {
                                                // group by PIB if present, otherwise by name
                                                $pib = trim((string) ($r->pib ?? ''));
                                                if ($pib !== '') return 'pib:' . $pib;
                                                $name = trim((string) ($r->partner_naziv ?? ''));
                                                return $name !== '' ? ('name:' . $name) : 'unknown';
                                            });
                                        @endphp

                                        <table class="table table-sm table-striped align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Poslovni partner</th>
                                                    <th class="text-end">Stavki</th>
                                                    <th class="text-end">Duguje (SUM)</th>
                                                    <th class="text-end">Potražuje (SUM)</th>
                                                    <th class="text-end">{{ $saldoLabel }} (SUM)</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($byPartner as $pk => $items)
                                                    @php
                                                        $f = $items->first();
                                                        $dugSum = (float) $items->sum(fn ($x) => (float) ($x->duguje ?? 0));
                                                        $potSum = (float) $items->sum(fn ($x) => (float) ($x->potrazuje ?? 0));
                                                        $saldoSum = $dugSum - $potSum;
                                                        $saldoPartnerDisplay = $showBilansPotrazuje
                                                            ? $potSum
                                                            : ($showBilansDuguje ? $dugSum : abs($saldoSum));
                                                    @endphp
                                                    <tr>
                                                        <td>
                                                            <div class="fw-semibold">{{ $f->partner_naziv ?? '—' }}</div>
                                                            @if(!empty($f->pib) || !empty($f->mesto))
                                                                <div class="small text-muted">{{ $f->pib ?? '' }}{{ (!empty($f->pib) && !empty($f->mesto)) ? ' · ' : '' }}{{ $f->mesto ?? '' }}</div>
                                                            @endif
                                                        </td>
                                                        <td class="text-end font-monospace">{{ $items->count() }}</td>
                                                        <td class="text-end font-monospace">{{ number_format($dugSum, 2, ',', '.') }}</td>
                                                        <td class="text-end font-monospace">{{ number_format($potSum, 2, ',', '.') }}</td>
                                                        <td class="text-end font-monospace">{{ number_format($saldoPartnerDisplay, 2, ',', '.') }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>

                                        <div class="border-top my-2"></div>
                                        <table class="table table-sm table-hover align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Datum</th>
                                                    <th>Broj naloga</th>
                                                    <th>Status</th>
                                                    <th>Tip</th>
                                                    <th>RB</th>
                                                    <th>Konto</th>
                                                    <th>Opis računa</th>
                                                    <th>Vrsta anal.</th>
                                                    <th>Vrednost</th>
                                                    <th>Naziv anal.</th>
                                                    <th>Šifra art.</th>
                                                    <th>Naziv artikla</th>
                                                    <th>JM</th>
                                                    <th class="text-end">Kol.</th>
                                                    <th>Br. dok.</th>
                                                    <th>Partner</th>
                                                    <th>Projekat (OJ)</th>
                                                    <th class="text-end">Duguje</th>
                                                    <th class="text-end">Potražuje</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($group as $r)
                                                    @php
                                                        $opisRaw = trim((string) ($r->opis ?? ''));
                                                        $jmParsed = null;
                                                        if ($opisRaw !== '' && preg_match('/\/([^\/]+)\//u', $opisRaw, $jmMatch)) {
                                                            $jmParsed = strtoupper(trim($jmMatch[1]));
                                                        }
                                                        $nazivFallback = $opisRaw !== ''
                                                            ? trim((string) preg_replace('/\s*\/[^\/]+\/\s*$/u', '', $opisRaw))
                                                            : '';
                                                        $sifraArt = trim((string) ($r->subanalitika ?? ''));
                                                        if ($sifraArt === '' && !empty($r->artikal_id)) {
                                                            $sifraArt = (string) $r->artikal_id;
                                                        }
                                                        $nazivArt = trim((string) ($r->naziv_artikla_psit ?? '')) ?: $nazivFallback;
                                                        $jm = trim((string) ($r->jedinica_mere_psit ?? '')) ?: $jmParsed;
                                                        $kolicina = $r->kolicina_psit ?? null;
                                                    @endphp
                                                    <tr>
                                                        <td class="text-nowrap">{{ $r->datum ? \Carbon\Carbon::parse($r->datum)->format('d.m.Y') : '' }}</td>
                                                        <td class="text-nowrap">{{ $r->broj_naloga }}</td>
                                                        <td class="text-nowrap">{{ $r->status }}</td>
                                                        <td class="text-nowrap">{{ $r->tip }}</td>
                                                        <td class="text-nowrap">{{ $r->rb }}</td>
                                                        <td class="text-nowrap">
                                                            <div class="fw-semibold">{{ $r->konto_broj }}</div>
                                                        </td>
                                                        <td style="max-width:250px; white-space:normal;">{{ $r->konto_naziv }}</td>
                                                        <td class="text-nowrap">{{ $r->vrsta_analitike ?? '—' }}</td>
                                                        <td class="text-nowrap">{{ $r->vrednost_analitike ?? ($r->subanalitika ?? '—') }}</td>
                                                        <td style="min-width:140px; white-space:normal;">
                                                            {{ $r->opis_analitike ?? '—' }}
                                                        </td>
                                                        <td class="text-nowrap">{{ $sifraArt !== '' ? $sifraArt : '—' }}</td>
                                                        <td style="min-width:180px; white-space:normal;">{{ $nazivArt !== '' ? $nazivArt : '—' }}</td>
                                                        <td class="text-nowrap">{{ $jm ?: '—' }}</td>
                                                        <td class="text-end font-monospace">{{ $kolicina !== null && $kolicina !== '' ? number_format((float) $kolicina, 2, ',', '.') : '—' }}</td>
                                                        <td class="text-nowrap">{{ $r->broj_dokumenta ?? '—' }}</td>
                                                        <td class="text-nowrap">
                                                            <div class="fw-semibold">{{ $r->partner_naziv ?? '—' }}</div>
                                                            @if(!empty($r->pib) || !empty($r->mesto))
                                                                <div class="small text-muted">{{ $r->pib ?? '' }}{{ (!empty($r->pib) && !empty($r->mesto)) ? ' · ' : '' }}{{ $r->mesto ?? '' }}</div>
                                                            @endif
                                                        </td>
                                                        <td style="min-width:160px; white-space:normal;">{{ $r->projekat ?? ($r->organizaciona_jedinica ?? '—') }}</td>
                                                        <td class="text-end font-monospace">{{ number_format((float)$r->duguje, 2, ',', '.') }}</td>
                                                        <td class="text-end font-monospace">{{ number_format((float)$r->potrazuje, 2, ',', '.') }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        @endif
    </div>

    @if(method_exists($rows, 'links'))
        <div class="mt-3">
            {!! $rows->links('pagination.custom') !!}
        </div>
    @endif
</div>
@endsection

