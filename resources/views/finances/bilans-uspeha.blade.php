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

    <div class="alert alert-light border small mb-3" role="note">
        <div class="fw-semibold mb-1">Kako se računa i prikazuje</div>
        <ul class="mb-0 ps-3">
            <li>Podaci se agregiraju iz knjiženja (duguje / potražuje) po kontima koji ulaze u grupu u koloni „Grupa računa“, za svaku godinu perioda A–D, uz opcioni prozor <em>mesec–dan</em> iz filtera.</li>
            <li><strong>Redovne stavke</strong> u tabeli prikazuju zbir odgovarajuće strane knjiženja: za <strong>prihode</strong> ukupno <strong>potražuje</strong>, a za <strong>rashode</strong> ukupno <strong>duguje</strong>.</li>
            <li><strong>Žuti redovi</strong> (dobici / gubici): za svaku komponentu formule prvo se odredi <em>potpisani saldo</em> (prihod: potražuje − duguje; rashod: duguje − potražuje), zatim se primeni formula sa zagradama i minusima. Gubitak se u periodima prikazuje sa znakom <strong>−</strong>.</li>
            <li>Redovi <strong>L.</strong> i <strong>Lj.</strong> (ukupni prihodi / ukupni rashodi) i dalje prikazuju bruto zbir odgovarajuće strane knjiženja, kao i ranije.</li>
            <li>U koloni grupe, formule sa oduzimanjem imaju zagrade, npr. <code>(prihodi)−(rashodi)</code>. Kasnije je planiran panel za izmenu grupa računa i jednostavnih operacija (+, −, zagrade).</li>
        </ul>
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
                <label class="form-label small text-muted mb-1" title="Mesec i dan se primenjuju za svaki Period u njegovoj godini.">Datum od</label>
                <input type="date" name="datum_od" value="{{ $filters['datum_od'] ?? '' }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1" title="Mesec i dan se primenjuju za svaki Period u njegovoj godini.">Datum do</label>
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
                <label class="form-label small text-muted mb-1">PIB / OIB</label>
                <input name="pib" value="{{ $filters['pib'] ?? '' }}" class="form-control form-control-sm" placeholder="PIB ili OIB">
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
            Kolone su saldo <strong>duguje − potražuje</strong> po godinama (Period A–D). Iz <em>Datum od</em> i <em>Datum do</em> uzimaju se samo mesec i dan i taj prozor se primenjuje u godini svakog perioda (npr. <strong>01.05 – 31.10</strong> daje 2026‑05‑01..2026‑10‑31 za Period A, 2025‑05‑01..2025‑10‑31 za Period B, itd.).
        </div>
    </form>

    <div class="table-responsive border rounded">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="max-width: 150px; font-size: 0.7rem;">Grupa računa / račun</th>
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
                        $canLink = !$isSection && !$isCalc && !empty($r->group) && (auth()->user()?->canSearchFinanceByAccount() || ! auth()->user()?->hasAnyRole(\App\Support\UserRoleAccess::RESEARCH_DIRECTOR_ROLES));
                        $defaultYear = (int) ($years[0] ?? 0);
                        $groupPeriodDateFrom = !empty($filters['datum_od'])
                            ? ($defaultYear > 0 ? ($defaultYear . '-' . \Carbon\Carbon::parse($filters['datum_od'])->format('m-d')) : null)
                            : ($defaultYear > 0 ? ($defaultYear . '-01-01') : null);
                        $groupPeriodDateTo = !empty($filters['datum_do'])
                            ? ($defaultYear > 0 ? ($defaultYear . '-' . \Carbon\Carbon::parse($filters['datum_do'])->format('m-d')) : null)
                            : ($defaultYear > 0 ? ($defaultYear . '-12-31') : null);
                        $groupDetailQuery = array_filter(array_merge(($filters ?? []), [
                            'view' => 'detaljno',
                            'konta' => (string) ($r->konta_link ?? $r->group ?? ''),
                            'datum_od' => $groupPeriodDateFrom,
                            'datum_do' => $groupPeriodDateTo,
                            'from_bilans' => 1,
                            'bilans_pos' => (string) ($r->pos ?? ''),
                            'bilans_kind' => (string) ($r->kind ?? ''),
                        ]));
                        $formulaText = (string) ($r->group_label ?? $r->group ?? '');
                        $groupTdStyle = $isCalc
                            ? 'min-width: 260px; max-width: 480px; font-size: 0.65rem; word-break: break-all; white-space: normal;'
                            : 'max-width: 150px; font-size: 0.7rem; word-break: break-word; white-space: normal;';
                    @endphp
                    <tr class="{{ $cls }}">
                        <td class="{{ $isSection ? 'fw-semibold' : '' }}" style="{{ $groupTdStyle }}" @if($formulaText !== '') title="{{ $formulaText }}" @endif>
                            @if($canLink)
                                <a href="{{ route('finances.kontoStavke', $groupDetailQuery) }}" class="text-decoration-none" @if($formulaText !== '') title="{{ $formulaText }}" @endif>
                                    {{ $formulaText }}
                                </a>
                            @else
                                {{ $formulaText !== '' ? $formulaText : '—' }}
                            @endif
                        </td>
                        <td class="{{ $isSection ? 'fw-semibold' : '' }}">{{ $r->pos }}</td>
                        @foreach($years as $y)
                            @php
                                $dug = (float)($r->duguje[$y] ?? 0);
                                $pot = (float)($r->potrazuje[$y] ?? 0);
                                // Display rule:
                                // - prihod / pasiva : show potrazuje
                                // - rashod / aktiva : show duguje
                                // - calc : potpisani rezultat formule (moze biti negativan)
                                $displayKind = (string)($r->kind ?? ($isCalc ? 'calc' : 'calc'));
                                $displayVal = in_array($displayKind, ['prihod', 'pasiva'], true)
                                    ? $pot
                                    : (in_array($displayKind, ['rashod', 'aktiva'], true)
                                        ? $dug
                                        : (float) ($r->saldo[$y] ?? ($pot - $dug)));
                                $canOpenKonto = auth()->user()?->canSearchFinanceByAccount() || ! auth()->user()?->hasAnyRole(\App\Support\UserRoleAccess::RESEARCH_DIRECTOR_ROLES);
                                $canModal = !$isSection && !empty($r->group);
                                $periodDateFrom = !empty($filters['datum_od'])
                                    ? ((int) $y . '-' . \Carbon\Carbon::parse($filters['datum_od'])->format('m-d'))
                                    : ((int) $y . '-01-01');
                                $periodDateTo = !empty($filters['datum_do'])
                                    ? ((int) $y . '-' . \Carbon\Carbon::parse($filters['datum_do'])->format('m-d'))
                                    : ((int) $y . '-12-31');
                                $detailQuery = array_filter(array_merge(($filters ?? []), [
                                    'view' => 'detaljno',
                                    'konta' => (string) ($r->konta_link ?? $r->group ?? ''),
                                    'datum_od' => $periodDateFrom,
                                    'datum_do' => $periodDateTo,
                                    'from_bilans' => 1,
                                    'bilans_pos' => (string) ($r->pos ?? ''),
                                    'bilans_kind' => $displayKind,
                                ]));
                            @endphp
                            <td class="text-end">
                                @if($canModal)
                                    <button type="button"
                                        class="btn btn-link btn-sm p-0 js-bilans-cell"
                                        data-bs-toggle="modal"
                                        data-bs-target="#bilansCellModal"
                                        data-year="{{ (int)$y }}"
                                        data-pos="{{ e($r->pos) }}"
                                        data-group="{{ e((string)($r->group ?? '')) }}"
                                        data-kind="{{ e($displayKind) }}"
                                        data-dug="{{ $dug }}"
                                        data-pot="{{ $pot }}"
                                        @if($canOpenKonto) data-detail-url="{{ route('finances.kontoStavke', $detailQuery) }}" @endif>
                                        {{ number_format((float)$displayVal, 2, ',', '.') }}
                                    </button>
                                @else
                                    {{ number_format((float)$displayVal, 2, ',', '.') }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: show duguje/potražuje behind saldo -->
<div class="modal fade" id="bilansCellModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Detalj salda</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="small text-muted mb-2" id="bilansCellMeta"></div>
                <div class="alert alert-light border small py-2 mb-3" id="bilansCellRule">
                    Prikazano u tabeli: —
                </div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <tbody>
                            <tr>
                                <th style="width: 40%;">Duguje</th>
                                <td class="text-end font-monospace" id="bilansCellDug">0,00</td>
                            </tr>
                            <tr>
                                <th>Potražuje</th>
                                <td class="text-end font-monospace" id="bilansCellPot">0,00</td>
                            </tr>
                            <tr class="table-light">
                                <th>Vrednost (prihod/pasiva: potražuje · rashod/aktiva: duguje · calc: rezultat formule)</th>
                                <td class="text-end font-monospace" id="bilansCellSaldo">0,00</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <a href="#" class="btn btn-primary d-none" id="bilansCellDetailsLink">Otvori stavke za ovaj period</a>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    function formatRsNumber(n) {
        try {
            const x = Number(n);
            if (Number.isNaN(x)) return '0,00';
            return x.toLocaleString('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        } catch (e) {
            return '0,00';
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        const metaEl = document.getElementById('bilansCellMeta');
        const ruleEl = document.getElementById('bilansCellRule');
        const dugEl = document.getElementById('bilansCellDug');
        const potEl = document.getElementById('bilansCellPot');
        const saldoEl = document.getElementById('bilansCellSaldo');
        const detailsLinkEl = document.getElementById('bilansCellDetailsLink');

        document.querySelectorAll('.js-bilans-cell').forEach(btn => {
            btn.addEventListener('click', function () {
                const year = btn.getAttribute('data-year') || '';
                const pos = btn.getAttribute('data-pos') || '';
                const group = btn.getAttribute('data-group') || '';
                const kind = btn.getAttribute('data-kind') || '';
                const dug = Number(btn.getAttribute('data-dug') || 0);
                const pot = Number(btn.getAttribute('data-pot') || 0);
                const detailUrl = btn.getAttribute('data-detail-url') || '';
                const saldoAbs = Math.abs(dug - pot);
                const shown = (kind === 'prihod' || kind === 'pasiva')
                    ? pot
                    : ((kind === 'rashod' || kind === 'aktiva') ? dug : (pot - dug));
                const shownRule = (kind === 'prihod' || kind === 'pasiva')
                    ? 'Prikazano u tabeli: ukupno potražuje.'
                    : ((kind === 'rashod' || kind === 'aktiva')
                        ? 'Prikazano u tabeli: ukupno duguje.'
                        : 'Prikazano u tabeli: rezultat formule za ovu poziciju.');

                if (metaEl) metaEl.textContent = `${pos} · Period: ${year} · Grupa: ${group}`;
                if (ruleEl) ruleEl.textContent = shownRule;
                if (dugEl) dugEl.textContent = formatRsNumber(dug);
                if (potEl) potEl.textContent = formatRsNumber(pot);
                if (saldoEl) saldoEl.textContent = formatRsNumber(shown);
                if (detailsLinkEl) {
                    if (detailUrl) {
                        detailsLinkEl.href = detailUrl;
                        detailsLinkEl.classList.remove('d-none');
                    } else {
                        detailsLinkEl.href = '#';
                        detailsLinkEl.classList.add('d-none');
                    }
                }
            });
        });
    });
</script>
@endpush
@endsection
