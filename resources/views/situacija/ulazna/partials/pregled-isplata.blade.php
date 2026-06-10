@php
    use App\Support\SrAmountFormat;

    $rows = $pregledIsplata['rows'] ?? [];
    $bezUgovora = $pregledIsplata['bez_ugovora'] ?? [];
@endphp

<div class="card card-body mb-4">
    <h5 class="mb-2">Pregled avansa i situacija</h5>
    <p class="text-muted small mb-3">
        Jedna lista po ugovoru: <strong>avans</strong> → <strong>privremene</strong> (1, 2, …) → <strong>konačna</strong>.
        Avans i privremene ukupno do <strong>90%</strong> ugovorene vrednosti; konačna situacija koristi <strong>preostalo od ugovora</strong>.
    </p>

    @if($rows === [])
        <div class="alert alert-warning mb-0">
            Nema ugovora podizvođača za ovaj projekat{{ request('kooperant') || request('kooperant_id') ? ' (za izabranog kooperanta)' : '' }}.
            Ugovore dodajte na <a href="{{ route('plan.podugovaranja.index', $project->id) }}">Plan podugovaranja</a>.
        </div>
    @else
        @foreach($rows as $row)
            <div class="border rounded p-3 mb-3">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                    <div>
                        <strong>Ugovor #{{ $row['ugovor_id'] }}</strong>
                        @if(!empty($row['anex_label']))
                            <span class="badge bg-info text-dark ms-1">{{ $row['anex_label'] }}</span>
                        @endif
                        <div class="small text-muted">
                            {{ $row['partner_naziv'] }} · {{ $row['stavka_label'] }}<br>
                            {{ SrAmountFormat::format($row['ugovor_vrednost']) }} {{ $row['ugovor_valuta'] }}
                            · {{ $row['ugovor_period'] }}
                        </div>
                    </div>
                    <div class="small">
                        @if(!empty($row['dobro_izvrsenje_posla']))
                            <span class="badge bg-info text-dark">
                                Zadrž. {{ number_format($row['zadrzavanje_procenat'] ?? 10, 0, ',', '.') }}%
                                @if(!empty($row['zadrzavanje_iznos']))
                                    ({{ SrAmountFormat::format($row['zadrzavanje_iznos']) }} {{ $row['ugovor_valuta'] }})
                                @endif
                            </span>
                        @else
                            <span class="badge bg-secondary">Bez zadržavanja</span>
                        @endif
                        @if(!empty($row['avans']['ocekivan']))
                            <span class="badge bg-light text-dark border ms-1">
                                Avans {{ rtrim(rtrim(number_format((float) ($row['avans']['procenat'] ?? 0), 2, ',', '.'), '0'), ',') }}%
                                ({{ SrAmountFormat::format($row['avans']['iznos_ugovor'] ?? 0) }} {{ $row['ugovor_valuta'] }})
                            </span>
                        @endif
                    </div>
                </div>

                @include('situacija.ulazna.partials.saldo-ugovor', ['saldo' => $row['saldo'] ?? null])

                @include('situacija.ulazna.partials.stavke-lista-table', ['stavke' => $row['lista_stavki'] ?? []])
            </div>
        @endforeach
    @endif

    @if($bezUgovora !== [])
        <div class="alert alert-warning mt-3 mb-0">
            <strong>Fakture bez veze na ugovor</strong> — povežite ih pri unosu.
            @foreach($bezUgovora as $grupa)
                <div class="mt-2"><strong>{{ $grupa['partner_naziv'] }}</strong></div>
            @endforeach
        </div>
    @endif
</div>
