@php
    use App\Support\SituacijaObracunHelper;

    $saldo = $obracunSaldo ?? null;
    $cols = $saldo['columns'] ?? [];
    $sums = $saldo['sums'] ?? [];
    $valuta = $saldo['valuta'] ?? 'RSD';
    $fmt = fn ($n) => $n === null || $n === '' ? '—' : SituacijaObracunHelper::formatIznos((float) $n);
    $fmtValuta = fn ($n) => $n === null || $n === '' ? '—' : SituacijaObracunHelper::formatIznosValuta((float) $n, $valuta);
    $fmtPct = fn ($n) => SituacijaObracunHelper::formatProcenat((float) $n) . '%';
@endphp

@if($saldo)
@include('situacija.izlazna.partials.obracun-excel-export', [
    'project' => $project ?? null,
    'ugovor' => $ugovor ?? null,
    'avansExcelDefaults' => $avansExcelDefaults ?? null,
    'obracunSaldo' => $saldo,
    'ugovorGrupeRadova' => $ugovorGrupeRadova ?? collect(),
])
<div class="card mb-4">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <h5 class="mb-0">Obračun i praćenje računa <span class="small fw-normal text-muted">({{ $valuta }})</span></h5>
            <div class="small text-muted text-end">
                Ugovoreno: <strong>{{ $fmtValuta($saldo['ugovoreno'] ?? 0) }}</strong>
                @if(!empty($saldo['avans_procenat']))
                    · Avans: {{ $fmtPct($saldo['avans_procenat']) }}
                    ({{ $fmt($saldo['avans_iznos'] ?? 0) }} {{ $valuta }})
                @endif
                @if(($saldo['retencija_procenat'] ?? 0) > 0)
                    · Depozit: {{ $fmtPct($saldo['retencija_procenat']) }}
                @endif
            </div>
        </div>

        @include('situacija.izlazna.partials.obracun-uputstvo', ['obracunUputstvoAccordionId' => 'obracunUputstvoAccordionTabela'])

        <div class="accordion mb-3" id="obracunKpiAccordion">
            <div class="accordion-item">
                <h2 class="accordion-header">
                    <button class="accordion-button collapsed py-2" type="button" data-bs-toggle="collapse"
                            data-bs-target="#obracunKpiBody" aria-expanded="false">
                        Detalji limita i avansa
                    </button>
                </h2>
                <div id="obracunKpiBody" class="accordion-collapse collapse" data-bs-parent="#obracunKpiAccordion">
                    <div class="accordion-body">
                        <div class="row g-2 small">
                            <div class="col-md-3">
                                <span class="text-muted">Limit 90% pre primopredaje:</span>
                                <strong>{{ $fmtValuta($saldo['limit_90'] ?? 0) }}</strong>
                            </div>
                            <div class="col-md-3">
                                <span class="text-muted">Iskorišćeno (za naplatu + retencija):</span>
                                <strong>{{ $fmtValuta($saldo['iskorisceno_do_primopredaje'] ?? 0) }}</strong>
                            </div>
                            <div class="col-md-3">
                                <span class="text-muted">Preostalo do limita:</span>
                                <strong class="{{ ($saldo['preostalo_do_limita_90'] ?? 0) <= 0 ? 'text-danger' : 'text-success' }}">
                                    {{ $fmtValuta($saldo['preostalo_do_limita_90'] ?? 0) }}
                                </strong>
                            </div>
                            <div class="col-md-3">
                                <span class="text-muted">Primopredaja:</span>
                                <strong>{{ ($saldo['primopredaja'] ?? false) ? 'Da' : 'Ne' }}</strong>
                            </div>
                            <div class="col-md-3">
                                <span class="text-muted">Opravdan avans:</span>
                                <strong>{{ $fmtValuta($saldo['zatvoren_avans'] ?? 0) }}</strong>
                            </div>
                            <div class="col-md-3">
                                <span class="text-muted">Preostali avans:</span>
                                <strong>{{ $fmtValuta($saldo['preostali_avans'] ?? 0) }}</strong>
                            </div>
                            <div class="col-md-3">
                                <span class="text-muted">Ukupno retencija:</span>
                                <strong>{{ $fmtValuta($saldo['ukupno_retencija'] ?? 0) }}</strong>
                            </div>
                            <div class="col-md-3">
                                <span class="text-muted">Kumulativni % radova:</span>
                                <strong>{{ $fmtPct($saldo['kumulativni_procenat'] ?? 0) }}</strong>
                            </div>
                            @if(($saldo['valuta'] ?? 'RSD') !== 'RSD')
                                <div class="col-12 text-muted">
                                    Ugovor u {{ $saldo['valuta'] }} — kurs avansa (N12) pri avansnoj profakturi; kurs situacije (D49) pri Preuzmi Excel.
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @if(count($cols) > 0)
        <div class="table-responsive mb-3">
            <table class="table table-sm table-bordered text-center mb-0" style="font-size: 0.85rem;">
                <thead class="table-light">
                    <tr>
                        <th class="text-start" style="min-width: 160px;">Stavka</th>
                        @foreach($cols as $col)
                            <th style="min-width: 110px;">
                                <div class="fw-semibold">{{ ucfirst($col['tip'] ?? '') }}</div>
                                <div class="small text-muted">{{ $col['naziv'] ?? ($col['bar'] ?? '') }}</div>
                                @if(!empty($col['datum']))
                                    <div class="small">{{ $col['datum'] }}</div>
                                @endif
                                @if(isset($col['kumulativni_procenat']) && $col['kumulativni_procenat'] !== null && in_array($col['tip'] ?? '', ['privremena', 'konacna'], true))
                                    <div class="small">kum. {{ SituacijaObracunHelper::formatProcenat((float) $col['kumulativni_procenat']) }}%</div>
                                @elseif(($col['tip'] ?? '') === 'avans' && isset($col['kumulativni_procenat']))
                                    <div class="small">avans {{ SituacijaObracunHelper::formatProcenat((float) $col['kumulativni_procenat']) }}%</div>
                                @endif
                            </th>
                        @endforeach
                        <th class="table-secondary" style="min-width: 110px;">Ukupno</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $rows = [
                            ['label' => 'Vrednost situacije', 'key' => 'bruto'],
                            ['label' => 'Opravdan avans (zbir period × avans %)', 'key' => 'opravdan_avans', 'tips' => ['avans']],
                            ['label' => 'Odbitak avansa', 'key' => 'odbitak_avans_iznos', 'tips' => ['privremena', 'konacna']],
                            ['label' => 'Oslobođena retencija', 'key' => 'oslobodjena_retencija', 'tips' => ['konacna']],
                            ['label' => 'Za naplatu', 'key' => 'za_naplatu', 'bold' => true],
                        ];
                    @endphp
                    @foreach($rows as $row)
                        <tr @if(!empty($row['bold'])) class="table-warning" @endif>
                            <td class="text-start fw-semibold">{{ $row['label'] }}</td>
                            @foreach($cols as $col)
                                @php
                                    $tipKolone = (string) ($col['tip'] ?? '');
                                    $prikazi = empty($row['tips']) || in_array($tipKolone, $row['tips'], true);
                                @endphp
                                <td>{{ $prikazi ? $fmtValuta($col[$row['key']] ?? null) : '—' }}</td>
                            @endforeach
                            <td class="table-secondary fw-semibold">
                                @if($row['key'] === 'oslobodjena_retencija')
                                    {{ $fmtValuta(collect($cols)->sum(fn ($c) => (float) ($c['oslobodjena_retencija'] ?? 0))) }}
                                @else
                                    {{ $fmtValuta($sums[$row['key']] ?? null) }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="accordion mb-0" id="obracunOpisiAccordion">
            <div class="accordion-item">
                <h2 class="accordion-header">
                    <button class="accordion-button collapsed py-2" type="button" data-bs-toggle="collapse"
                            data-bs-target="#obracunOpisiBody" aria-expanded="false">
                        Šta je obračunato — po situaciji
                    </button>
                </h2>
                <div id="obracunOpisiBody" class="accordion-collapse collapse" data-bs-parent="#obracunOpisiAccordion">
                    <div class="accordion-body p-0">
                        <div class="list-group list-group-flush">
                            @foreach($cols as $col)
                                <div class="list-group-item py-2">
                                    <div class="d-flex flex-wrap justify-content-between gap-1 mb-1">
                                        <span class="fw-semibold">
                                            {{ ucfirst($col['tip'] ?? '') }}:
                                            {{ $col['naziv'] ?? '—' }}
                                            @if(!empty($col['bar']))
                                                <span class="text-muted">({{ $col['bar'] }})</span>
                                            @endif
                                        </span>
                                        <span class="small text-muted">
                                            Za naplatu: <strong>{{ $fmtValuta($col['za_naplatu'] ?? null) }}</strong>
                                        </span>
                                    </div>
                                    <p class="small text-muted mb-0">
                                        {{ $col['opis'] ?? 'Nema sačuvanog opisa obračuna — situacija je uneta pre uvođenja automatskog obračuna ili ručno.' }}
                                    </p>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>
        @else
            <p class="text-muted mb-0">Nema evidentiranih avansnih, privremenih ili konačnih situacija za ovaj ugovor.</p>
        @endif
    </div>
</div>
@elseif($ugovor ?? null)
@include('situacija.izlazna.partials.obracun-excel-export', [
    'project' => $project ?? null,
    'ugovor' => $ugovor ?? null,
    'avansExcelDefaults' => $avansExcelDefaults ?? null,
    'obracunSaldo' => $saldo,
    'ugovorGrupeRadova' => $ugovorGrupeRadova ?? collect(),
])
<div class="card mb-4 border-secondary">
    <div class="card-body">
        <h5 class="mb-2">Obračun izlaznih situacija</h5>
        @include('situacija.izlazna.partials.obracun-uputstvo', ['obracunUputstvoAccordionId' => 'obracunUputstvoAccordionPrazno'])
        <p class="text-muted small mb-0">Evidentirajte prvu avansnu, privremenu ili konačnu situaciju da bi se ovde prikazala tabela i opis obračuna.</p>
    </div>
</div>
@endif
