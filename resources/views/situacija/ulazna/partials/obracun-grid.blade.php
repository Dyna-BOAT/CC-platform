@php
    $saldo = $obracunSaldo ?? null;
    $ug = $ugovorPodizvodjac ?? null;
    $cols = $saldo['columns'] ?? [];
    $sums = $saldo['sums'] ?? [];
    $valuta = $saldo['valuta'] ?? 'RSD';
    $fmt = fn ($n) => $n === null || $n === '' ? '—' : number_format((float) $n, 2, ',', '.');
@endphp

@if($saldo)
<div class="card mb-4">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <h5 class="mb-0">Obračun ulaznih faktura (podizvođač)</h5>
            <div class="small text-muted text-end">
                Ugovoreno: <strong>{{ $fmt($saldo['ugovoreno'] ?? 0) }} {{ $valuta }}</strong>
                @if(!empty($saldo['avans_procenat']))
                    · Avans: {{ number_format((float) $saldo['avans_procenat'], 2, ',', '.') }}%
                    ({{ $fmt($saldo['avans_iznos'] ?? 0) }})
                @endif
                @if(($saldo['retencija_procenat'] ?? 0) > 0)
                    · Zadržavanje: {{ number_format((float) $saldo['retencija_procenat'], 2, ',', '.') }}%
                @endif
            </div>
        </div>

        <div class="row g-2 mb-3 small">
            <div class="col-md-3">
                <span class="text-muted">Limit 90% pre završetka:</span>
                <strong>{{ $fmt($saldo['limit_90'] ?? 0) }}</strong>
            </div>
            <div class="col-md-3">
                <span class="text-muted">Iskorišćeno (za isplatu + zadržavanje):</span>
                <strong>{{ $fmt($saldo['iskorisceno_do_zavrsetka'] ?? 0) }}</strong>
            </div>
            <div class="col-md-3">
                <span class="text-muted">Preostalo do limita:</span>
                <strong class="{{ ($saldo['preostalo_do_limita_90'] ?? 0) <= 0 ? 'text-danger' : 'text-success' }}">
                    {{ $fmt($saldo['preostalo_do_limita_90'] ?? 0) }}
                </strong>
            </div>
            <div class="col-md-3">
                <span class="text-muted">Preostalo za konačnu:</span>
                <strong class="text-primary">{{ $fmt($saldo['preostalo_za_konacnu'] ?? 0) }}</strong>
            </div>
            <div class="col-md-3">
                <span class="text-muted">Završetak radova:</span>
                <strong>{{ ($saldo['zavrsetak_radova'] ?? false) ? ('Da' . (!empty($saldo['zavrsetak_datum']) ? ' (' . $saldo['zavrsetak_datum'] . ')' : '')) : 'Ne' }}</strong>
            </div>
            <div class="col-md-3">
                <span class="text-muted">Zatvoren avans:</span>
                <strong>{{ $fmt($saldo['zatvoren_avans'] ?? 0) }}</strong>
            </div>
            <div class="col-md-3">
                <span class="text-muted">Ukupno zadržavanje:</span>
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
                            </th>
                        @endforeach
                        <th class="table-secondary">Ukupno</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach([
                        ['label' => 'Bruto (vrednost situacije)', 'key' => 'bruto'],
                        ['label' => 'Opravđen avans iznos', 'key' => 'opravdan_avans_iznos', 'tips' => ['privremena', 'konacna']],
                        ['label' => 'Odbitak avansa', 'key' => 'odbitak_avans', 'tips' => ['avans']],
                        ['label' => 'Zadržavanje', 'key' => 'retencija', 'tips' => ['avans']],
                        ['label' => 'Oslobođeno zadržavanje', 'key' => 'oslobodjena_retencija', 'tips' => ['konacna']],
                        ['label' => 'Za isplatu', 'key' => 'za_isplatu', 'bold' => true],
                    ] as $row)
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

        <h6 class="mb-2">Šta je obračunato — po fakturi</h6>
        <div class="list-group list-group-flush border rounded">
            @foreach($cols as $col)
                <div class="list-group-item py-2 small">
                    <div class="fw-semibold mb-1">{{ ucfirst($col['tip'] ?? '') }}: {{ $col['naziv'] ?? '—' }}</div>
                    <p class="text-muted mb-0">{{ $col['opis'] ?? '—' }}</p>
                </div>
            @endforeach
        </div>
        @else
            <p class="text-muted mb-0">Nema evidentiranih avansnih, privremenih ili konačnih faktura za ovaj ugovor.</p>
        @endif
    </div>
</div>
@endif
