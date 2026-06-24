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
            <h5 class="mb-0">Obračun i praćenje računa</h5>
            <div class="small text-muted text-end">
                Ugovoreno: <strong>{{ $fmtValuta($saldo['ugovoreno'] ?? 0) }}</strong>
                @if(!empty($saldo['avans_procenat']))
                    · Avans: {{ $fmtPct($saldo['avans_procenat']) }}
                    ({{ $fmt($saldo['avans_iznos'] ?? 0) }} {{ $valuta }})
                @endif
                @if(($saldo['retencija_procenat'] ?? 0) > 0)
                    · Retencija: {{ $fmtPct($saldo['retencija_procenat']) }}
                @endif
                @if(($saldo['valuta'] ?? 'RSD') !== 'RSD')
                    <br><span class="text-muted">Ugovor u {{ $saldo['valuta'] }} — za Excel unesite kurs NBS pri avansnoj profakturi i pri exportu privremene situacije.</span>
                @endif
            </div>
        </div>

        @include('situacija.izlazna.partials.obracun-uputstvo')

        <div class="row g-2 mb-3 small">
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
                <span class="text-muted">Opravđen avans:</span>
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
                            ['label' => 'Bruto (vrednost situacije)', 'key' => 'bruto'],
                            ['label' => 'Opravđen avans (po % izvršenja)', 'key' => 'opravdan_avans', 'tips' => ['avans']],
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
                                <td>{{ $prikazi ? $fmt($col[$row['key']] ?? null) : '—' }}</td>
                            @endforeach
                            <td class="table-secondary fw-semibold">
                                @if($row['key'] === 'oslobodjena_retencija')
                                    {{ $fmt(collect($cols)->sum(fn ($c) => (float) ($c['oslobodjena_retencija'] ?? 0))) }}
                                @else
                                    {{ $fmt($sums[$row['key']] ?? null) }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <h6 class="mb-2">Šta je obračunato — po situaciji</h6>
        <div class="list-group list-group-flush border rounded mb-0">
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
        @include('situacija.izlazna.partials.obracun-uputstvo')
        <p class="text-muted small mb-0">Evidentirajte prvu avansnu, privremenu ili konačnu situaciju da bi se ovde prikazala tabela i opis obračuna.</p>
    </div>
</div>
@endif
