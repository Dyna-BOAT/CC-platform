@php
    $saldo = $obracunSaldo ?? null;
    $cols = $saldo['columns'] ?? [];
    $sums = $saldo['sums'] ?? [];
    $valuta = $saldo['valuta'] ?? 'RSD';
    $fmt = fn ($n) => $n === null || $n === '' ? '—' : number_format((float) $n, 2, ',', '.');
@endphp

@if($saldo)
@include('situacija.izlazna.partials.obracun-excel-export', [
    'project' => $project ?? null,
    'ugovor' => $ugovor ?? null,
    'avansExcelDefaults' => $avansExcelDefaults ?? null,
])
<div class="card mb-4">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <h5 class="mb-0">Obračun i praćenje računa</h5>
            <div class="small text-muted text-end">
                Ugovoreno: <strong>{{ $fmt($saldo['ugovoreno'] ?? 0) }} {{ $valuta }}</strong>
                @if(!empty($saldo['avans_procenat']))
                    · Avans: {{ number_format((float) $saldo['avans_procenat'], 2, ',', '.') }}%
                    ({{ $fmt($saldo['avans_iznos'] ?? 0) }})
                @endif
                @if(($saldo['retencija_procenat'] ?? 0) > 0)
                    · Retencija: {{ number_format((float) $saldo['retencija_procenat'], 2, ',', '.') }}%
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
                <strong>{{ $fmt($saldo['limit_90'] ?? 0) }}</strong>
            </div>
            <div class="col-md-3">
                <span class="text-muted">Iskorišćeno (za naplatu + retencija):</span>
                <strong>{{ $fmt($saldo['iskorisceno_do_primopredaje'] ?? 0) }}</strong>
            </div>
            <div class="col-md-3">
                <span class="text-muted">Preostalo do limita:</span>
                <strong class="{{ ($saldo['preostalo_do_limita_90'] ?? 0) <= 0 ? 'text-danger' : 'text-success' }}">
                    {{ $fmt($saldo['preostalo_do_limita_90'] ?? 0) }}
                </strong>
            </div>
            <div class="col-md-3">
                <span class="text-muted">Primopredaja:</span>
                <strong>{{ ($saldo['primopredaja'] ?? false) ? 'Da' : 'Ne' }}</strong>
            </div>
            <div class="col-md-3">
                <span class="text-muted">Opravđen avans:</span>
                <strong>{{ $fmt($saldo['zatvoren_avans'] ?? 0) }}</strong>
            </div>
            <div class="col-md-3">
                <span class="text-muted">Preostali avans:</span>
                <strong>{{ $fmt($saldo['preostali_avans'] ?? 0) }}</strong>
            </div>
            <div class="col-md-3">
                <span class="text-muted">Ukupno retencija:</span>
                <strong>{{ $fmt($saldo['ukupno_retencija'] ?? 0) }}</strong>
            </div>
            <div class="col-md-3">
                <span class="text-muted">Kumulativni % radova:</span>
                <strong>{{ number_format((float) ($saldo['kumulativni_procenat'] ?? 0), 2, ',', '.') }}%</strong>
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
                                    <div class="small">kum. {{ number_format((float) $col['kumulativni_procenat'], 2, ',', '.') }}%</div>
                                @elseif(($col['tip'] ?? '') === 'avans' && isset($col['kumulativni_procenat']))
                                    <div class="small">avans {{ number_format((float) $col['kumulativni_procenat'], 2, ',', '.') }}%</div>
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
                            ['label' => 'Zadržavanje ostalo na avansu', 'key' => 'retencija', 'tips' => ['avans']],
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
                            Za naplatu: <strong>{{ $fmt($col['za_naplatu'] ?? null) }} {{ $valuta }}</strong>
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
])
<div class="card mb-4 border-secondary">
    <div class="card-body">
        <h5 class="mb-2">Obračun izlaznih situacija</h5>
        @include('situacija.izlazna.partials.obracun-uputstvo')
        <p class="text-muted small mb-0">Evidentirajte prvu avansnu, privremenu ili konačnu situaciju da bi se ovde prikazala tabela i opis obračuna.</p>
    </div>
</div>
@endif
