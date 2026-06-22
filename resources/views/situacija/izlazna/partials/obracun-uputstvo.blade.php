@php
    use App\Support\SituacijaObracunHelper;

    $saldo = $obracunSaldo ?? null;
    $ug = $ugovor ?? null;
    $valutaUputstvo = $saldo['valuta'] ?? ($ug?->valutaKod() ?? 'RSD');
    $fmt = fn ($n) => SituacijaObracunHelper::formatIznos((float) $n);
    $fmtValuta = fn ($n) => SituacijaObracunHelper::formatIznosValuta((float) $n, $valutaUputstvo);
@endphp

<div class="accordion mb-3" id="obracunUputstvoAccordion">
    <div class="accordion-item">
        <h2 class="accordion-header">
            <button class="accordion-button collapsed py-2" type="button" data-bs-toggle="collapse" data-bs-target="#obracunUputstvoBody" aria-expanded="false">
                Kratko: pravila obračuna
            </button>
        </h2>
        <div id="obracunUputstvoBody" class="accordion-collapse collapse" data-bs-parent="#obracunUputstvoAccordion">
            <div class="accordion-body small">
                <p class="mb-2">
                    <a href="{{ route('uputstvo.pravljenje-fakture') }}" class="btn btn-sm btn-outline-primary" target="_blank">
                        <i class="bi bi-journal-text"></i> Puno uputstvo — pravljenje fakture
                    </a>
                </p>
                <p class="mb-2">
                    Obračun važi za tipove <strong>Avans</strong>, <strong>Privremena</strong> i <strong>Konačna</strong> situacija
                    prema investitoru. Osnova je <strong>ugovorena vrednost</strong> (osnovni ugovor + aneksi), bez PDV-a.
                    @if($saldo)
                        Za ovaj projekat: <strong>{{ $fmtValuta($saldo['ugovoreno'] ?? 0) }}</strong>.
                    @endif
                </p>

                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="border rounded p-2 h-100 bg-white">
                            <div class="fw-semibold mb-1">1. Avans</div>
                            <ul class="mb-0 ps-3">
                                <li>Bruto = ugovoreno × (avans % ÷ 100) — u valuti ugovora (npr. EUR)</li>
                                <li>Na <strong>EUR ugovoru</strong> pri avansnoj profakturi unesite <strong>kurs NBS</strong> — bruto se čuva u EUR, a u RSD za Excel (bruto × kurs)</li>
                                <li>Avans % uzima se sa ugovora investitora ili se unosi ručno</li>
                                <li><strong>Na avansnom računu nema zadržavanja</strong> — za naplatu = bruto avansa</li>
                                <li><strong>Opravđen avans</strong> u koloni = ukupan avans × kumulativni % izvršenja</li>
                                <li>Dozvoljena je jedna avansna situacija po ugovoru</li>
                            </ul>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="border rounded p-2 h-100 bg-white">
                            <div class="fw-semibold mb-1">2. Privremena situacija</div>
                            <ul class="mb-0 ps-3">
                                <li><strong>Unesite bruto</strong> — iznos situacije (izvor istine)</li>
                                <li>Kumulativni % je <strong>opcion</strong> (predlog: ugovoreno × delta %)</li>
                                <li><strong>Vrednost situacije (bruto)</strong> — puna vrednost; avans se <strong>ne odbija</strong></li>
                                <li>Opravđen avans i zadržavanje ostalo — samo u <strong>koloni Avans</strong> (opravđen avans po kumulativnom % izvršenja)</li>
                                <li><strong>Za naplatu = bruto</strong></li>
                            </ul>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="border rounded p-2 h-100 bg-white">
                            <div class="fw-semibold mb-1">3. Konačna situacija</div>
                            <ul class="mb-0 ps-3">
                                <li>Moguća tek posle <strong>primopredaje</strong> objekta</li>
                                <li>Bruto = preostali radovi (ugovoreno − fakturisano po privremenim)</li>
                                <li>Opravđen avans iznos = preostali nezatvoreni avans (evidencija zatvaranja)</li>
                                <li>Oslobađa se retencija zadržana na <strong>privremenim situacijama</strong> (ako je ugovorena)</li>
                                <li><strong>Za naplatu = bruto + oslobođena retencija</strong></li>
                            </ul>
                        </div>
                    </div>
                </div>

                <div class="mt-3 p-2 border rounded bg-light">
                    <div class="fw-semibold mb-1">Kontrole i parametri na ugovoru</div>
                    <ul class="mb-0 ps-3">
                        <li>
                            <strong>Limit 90%</strong> — pre primopredaje zbir (za naplatu + retencija) ne sme preći 90% ugovorene vrednosti.
                            @if($saldo)
                                Limit: {{ $fmtValuta($saldo['limit_90'] ?? 0) }}.
                            @endif
                        </li>
                        <li>
                            <strong>Retencija</strong> —
                            @if($ug && $ug->garancija_dobro_izvrsenje_posla)
                                uključena, {{ SituacijaObracunHelper::formatProcenat((float) ($saldo['retencija_procenat'] ?? ($ug->retencija_dobro_izvrsenje_procenat ?? 10))) }}%
                                (podrazumevano 10% ako nije drugačije uneto na ugovoru).
                            @else
                                nije uključena (garancija dobro izvršenje nije označena na ugovoru).
                            @endif
                        </li>
                        <li>
                            <strong>Primopredaja</strong> —
                            @if($saldo && ($saldo['primopredaja'] ?? false))
                                evidentirana
                                @if($ug?->primopredaja_datum)
                                    ({{ $ug->primopredaja_datum->format('d.m.Y') }})
                                @endif
                                — konačna situacija je dozvoljena.
                            @else
                                nije uneta — konačna situacija nije dozvoljena dok se ne unese datum primopredaje na ugovoru investitora.
                            @endif
                        </li>
                        <li>
                            <strong>Avans na ugovoru</strong> —
                            @if($saldo && ($saldo['avans_procenat'] ?? 0) > 0)
                                {{ SituacijaObracunHelper::formatProcenat((float) $saldo['avans_procenat']) }}% ({{ $fmtValuta($saldo['avans_iznos'] ?? 0) }}).
                            @else
                                nije definisan — pri avansnoj situaciji unesite procenat ručno.
                            @endif
                        </li>
                    </ul>
                </div>

                <p class="text-muted mb-0 mt-2">
                    Pri čuvanju situacije obračun se ponovo izvršava na serveru; <strong>vrednost situacije</strong> je bruto, a opravđen avans i iznos za naplatu su u <code>obracun_json</code>.
                    Pregled ispod tabele prikazuje tačan opis za svaku evidentiranu situaciju.
                </p>
            </div>
        </div>
    </div>
</div>
