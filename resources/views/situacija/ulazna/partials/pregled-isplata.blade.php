@php
    $rows = $pregledIsplata['rows'] ?? [];
    $bezUgovora = $pregledIsplata['bez_ugovora'] ?? [];
@endphp

<div class="card card-body mb-4">
    <h5 class="mb-2">Pregled isplata po ugovoru i kooperantu</h5>
    <p class="text-muted small mb-3">
        Za svaki ugovor podizvođača: da li je evidentiran <strong>avans</strong> (ako je predviđen ugovorom),
        <strong>privremene</strong> fakture redom (1., 2., …) i <strong>konačna</strong>.
        Evidentirano = uneta ulazna faktura u portalu sa tipom i vezom na ugovor.
    </p>

    @if($rows === [])
        <div class="alert alert-warning mb-0">
            Nema ugovora podizvođača za ovaj projekat{{ request('kooperant') || request('kooperant_id') ? ' (za izabranog kooperanta)' : '' }}.
            Ugovore dodajte na <a href="{{ route('plan.podugovaranja.index', $project->id) }}">Plan podugovaranja</a>.
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Ugovor</th>
                        <th>Kooperant</th>
                        <th>Stavka PU</th>
                        <th>Avans</th>
                        <th>Zadrž. 10%</th>
                        <th>Privremene</th>
                        <th>Konačna</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $row)
                    <tr>
                        <td class="text-nowrap">
                            <strong>#{{ $row['ugovor_id'] }}</strong>
                            @if(!empty($row['anex_label']))
                                <br><span class="badge bg-info text-dark">{{ $row['anex_label'] }}</span>
                            @endif
                            <br>
                            <small class="text-muted">
                                {{ number_format($row['ugovor_vrednost'], 2, ',', '.') }} {{ $row['ugovor_valuta'] }}<br>
                                {{ $row['ugovor_period'] }}
                            </small>
                        </td>
                        <td>{{ $row['partner_naziv'] }}</td>
                        <td><small>{{ $row['stavka_label'] }}</small></td>
                        <td>
                            @php $av = $row['avans']; @endphp
                            @if($av['status'] === 'nije_predvidjen')
                                <span class="badge bg-secondary">Nije u ugovoru</span>
                            @elseif($av['status'] === 'nije_placen')
                                <span class="badge bg-danger">Nije evidentirano</span>
                                <div class="small text-muted mt-1">
                                    Očekivano: {{ number_format($av['iznos_ugovor'], 2, ',', '.') }} {{ $row['ugovor_valuta'] }}
                                </div>
                            @else
                                <span class="badge bg-success">Evidentirano</span>
                                @foreach($av['situacije'] as $sit)
                                    <div class="small mt-1">
                                        {{ $sit['bar'] ?: '—' }}
                                        @if($sit['datum']) · {{ $sit['datum'] }} @endif
                                        · {{ number_format($sit['vrednost'], 2, ',', '.') }} {{ $sit['valuta'] }}
                                    </div>
                                @endforeach
                                @if($av['iznos_ugovor'] > 0 && abs($av['iznos_evidentirano'] - $av['iznos_ugovor']) > 0.01)
                                    <div class="small text-warning">Ugovor avans: {{ number_format($av['iznos_ugovor'], 2, ',', '.') }}</div>
                                @endif
                            @endif
                        </td>
                        <td>
                            @if(!empty($row['dobro_izvrsenje_posla']))
                                <span class="badge bg-info text-dark">Da — {{ number_format($row['zadrzavanje_procenat'] ?? 10, 0) }}%</span>
                                <div class="small text-muted mt-1">Zadržava se pri privremenim fakturama</div>
                            @else
                                <span class="badge bg-secondary">Ne</span>
                            @endif
                        </td>
                        <td>
                            @if(($row['privremene_broj'] ?? 0) === 0)
                                <span class="badge bg-secondary">Nema privremene</span>
                            @else
                                @foreach($row['privremene'] as $pr)
                                    <div class="mb-1">
                                        <span class="badge bg-success">{{ $pr['redni_broj'] }}. privremena</span>
                                        @php $sit = $pr['situacija']; @endphp
                                        <span class="small d-block">
                                            {{ $sit['naziv'] }}
                                            @if($sit['bar']) · {{ $sit['bar'] }} @endif
                                            @if($sit['datum']) · {{ $sit['datum'] }} @endif
                                            · {{ number_format($sit['vrednost'], 2, ',', '.') }} {{ $sit['valuta'] }}
                                            @if($sit['procenat'] !== null) · {{ $sit['procenat'] }}% @endif
                                        </span>
                                    </div>
                                @endforeach
                            @endif
                        </td>
                        <td>
                            @php $kon = $row['konacna']; @endphp
                            @if($kon['status'] === 'evidentirano')
                                <span class="badge bg-success">Evidentirano</span>
                                @foreach($kon['situacije'] as $sit)
                                    <div class="small mt-1">
                                        {{ $sit['bar'] ?: '—' }}
                                        @if($sit['datum']) · {{ $sit['datum'] }} @endif
                                        · {{ number_format($sit['vrednost'], 2, ',', '.') }} {{ $sit['valuta'] }}
                                    </div>
                                @endforeach
                            @else
                                <span class="badge bg-secondary">Nije evidentirano</span>
                            @endif
                            @if(!empty($row['ostalo']))
                                <div class="small text-muted mt-2">Ostalo (bez tipa):</div>
                                @foreach($row['ostalo'] as $sit)
                                    <div class="small">{{ $sit['naziv'] }} · {{ $sit['tip'] ?: '?' }}</div>
                                @endforeach
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if($bezUgovora !== [])
        <div class="alert alert-warning mt-3 mb-0">
            <strong>Fakture bez veze na ugovor</strong> — ne ulaze u pregled po ugovoru dok ne izaberete ugovor pri unosu.
            @foreach($bezUgovora as $grupa)
                <div class="mt-2">
                    <strong>{{ $grupa['partner_naziv'] }}</strong>
                    @if(!empty($grupa['avans']))
                        <span class="ms-2">Avans: {{ count($grupa['avans']) }}×</span>
                    @endif
                    @if(!empty($grupa['privremene']))
                        <span class="ms-2">Privremene: {{ count($grupa['privremene']) }}×</span>
                    @endif
                    @if(!empty($grupa['konacna']))
                        <span class="ms-2">Konačna: {{ count($grupa['konacna']) }}×</span>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
