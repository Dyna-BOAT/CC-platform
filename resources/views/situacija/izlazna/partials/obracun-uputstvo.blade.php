@php
    use App\Support\SituacijaObracunHelper;

    $saldo = $obracunSaldo ?? null;
    $ug = $ugovor ?? null;
    $valutaUputstvo = $saldo['valuta'] ?? ($ug?->valutaKod() ?? 'RSD');
    $fmtValuta = fn ($n) => SituacijaObracunHelper::formatIznosValuta((float) $n, $valutaUputstvo);
    $depozitProc = (float) ($saldo['depozit_procenat'] ?? $saldo['retencija_procenat'] ?? 0);
    $accordionId = $obracunUputstvoAccordionId ?? 'obracunUputstvoAccordion';
@endphp

<div class="accordion mb-3" id="{{ $accordionId }}">
    <div class="accordion-item">
        <h2 class="accordion-header">
            <button class="accordion-button collapsed py-2" type="button" data-bs-toggle="collapse" data-bs-target="#{{ $accordionId }}Body" aria-expanded="false">
                Pomoć: pravila obračuna
            </button>
        </h2>
        <div id="{{ $accordionId }}Body" class="accordion-collapse collapse" data-bs-parent="#{{ $accordionId }}">
            <div class="accordion-body small">
                <p class="mb-2">
                    <a href="{{ route('uputstvo.pravljenje-fakture') }}" class="btn btn-sm btn-outline-primary" target="_blank">
                        <i class="bi bi-journal-text"></i> Puno uputstvo — pravljenje fakture
                    </a>
                </p>

                <p class="mb-2">
                    Obračun važi za <strong>Avans</strong>, <strong>Privremenu</strong> i <strong>Konačnu</strong> situaciju
                    prema investitoru. Osnova je <strong>ugovorena vrednost</strong> (ugovor + aneksi), bez PDV-a.
                    @if($saldo)
                        Za ovaj ugovor: <strong>{{ $fmtValuta($saldo['ugovoreno'] ?? 0) }}</strong>.
                    @endif
                    Valuta = valuta ugovora
                    @if($ug)
                        (<strong>{{ $valutaUputstvo }}</strong>).
                    @endif
                </p>

                <div class="p-2 border rounded bg-white mb-3">
                    <div class="fw-semibold mb-1">Kako unositi (privremena / konačna)</div>
                    <ol class="mb-0 ps-3">
                        <li>Tip računa, naziv, datumi.</li>
                        <li><strong>Rekapitulacija</strong> — nazivi disciplina i <strong>ukupno izvedeni iznosi</strong> (kumulativ do ove situacije).</li>
                        <li><strong>Sačuvaj</strong> — od zbira se odbija prethodna situacija (bruto = F31); avans i depozit daju <strong>za naplatu</strong>.</li>
                        <li>Vrednost se ne kuca ručno za privremenu. Procenat je opciono.</li>
                        <li><strong>PSIT</strong> — bez broja prikaže listu izlaznih faktura za investitora; sa brojem traži tačan unos. Popunjava naziv, datume i iznos (za avans). Za privremenu iznose i dalje unosite u rekapitulaciju.</li>
                    </ol>
                </div>

                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="border rounded p-2 h-100 bg-white">
                            <div class="fw-semibold mb-1">1. Avans</div>
                            <ul class="mb-0 ps-3">
                                <li>Bruto se predlaže: ugovoreno × avans % (možete korigovati)</li>
                                <li>Na <strong>EUR/USD</strong> unesite <strong>kurs NBS pri uplati</strong> — to je kurs avansa u Excel-u (N12)</li>
                                <li>Bez depozita na avansnom računu — za naplatu = bruto</li>
                                <li>Jedna avansna situacija po ugovoru</li>
                            </ul>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="border rounded p-2 h-100 bg-white">
                            <div class="fw-semibold mb-1">2. Privremena situacija</div>
                            <ul class="mb-0 ps-3">
                                <li><strong>Bruto</strong> = zbir rekapitulacije (ukupno izvedeni) − prethodna situacija</li>
                                <li>Odbitak avansa = bruto × avans %</li>
                                <li>Depozit = bruto × depozit %</li>
                                <li><strong>Za naplatu = bruto − avans − depozit</strong></li>
                                <li>U Excel-u je to F31 → F35 → F43 → F45; F23 je ukupno izvedeni, F27 je ukupno sa poslednje prethodne situacije (ne zbir svih ranijih)</li>
                            </ul>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="border rounded p-2 h-100 bg-white">
                            <div class="fw-semibold mb-1">3. Konačna situacija</div>
                            <ul class="mb-0 ps-3">
                                <li>Samo posle datuma <strong>primopredaje</strong> na ugovoru</li>
                                <li>Bruto = preostali radovi (ugovoreno − zbir bruta privremenih), ili rekapitulacija</li>
                                <li><strong>Oslobođen depozit</strong> — zbir zadržanog na privremenim</li>
                                <li><strong>Za naplatu = bruto + oslobođen depozit</strong></li>
                            </ul>
                        </div>
                    </div>
                </div>

                <div class="mt-3 p-2 border rounded bg-white">
                    <div class="fw-semibold mb-1">Formula privremene (isto kao Excel F31–F45)</div>
                    <p class="mb-1 text-muted">Za bruto ove situacije <em>B</em>, avans % <em>A</em> i depozit % <em>D</em>:</p>
                    <ol class="mb-2 ps-3">
                        <li>Odbitak avansa = <code>B × A / 100</code></li>
                        <li>Posle avansa = <code>B − odbitak avansa</code></li>
                        <li>Zadržani depozit = <code>B × D / 100</code></li>
                        <li><strong>Za naplatu ({{ $valutaUputstvo }})</strong> = <code>posle avansa − depozit</code></li>
                    </ol>
                    <p class="mb-0 text-muted">
                        Na ovoj strani i u rekapitulaciji su iznosi u <strong>{{ $valutaUputstvo }}</strong>.
                        U RSD (samo posle kursa): za uplatu = za naplatu × <strong>kurs situacije (D49)</strong>.
                        Odbitak avansa u RSD ide po <strong>kursu avansa (N12)</strong>, ne po D49.
                        @if($depozitProc > 0 || ($saldo['avans_procenat'] ?? 0) > 0)
                            Za ovaj ugovor:
                            @if(($saldo['avans_procenat'] ?? 0) > 0)
                                avans {{ SituacijaObracunHelper::formatProcenat((float) $saldo['avans_procenat']) }}%,
                            @endif
                            @if($depozitProc > 0)
                                depozit {{ SituacijaObracunHelper::formatProcenat($depozitProc) }}%.
                            @endif
                        @endif
                    </p>
                </div>

                <div class="mt-3 p-2 border rounded bg-light">
                    <div class="fw-semibold mb-1">Parametri na ugovoru investitora</div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0 bg-white">
                            <thead class="table-light">
                                <tr>
                                    <th>Polje na ugovoru</th>
                                    <th>Gde se koristi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><em>Avans (%)</em></td>
                                    <td>Predlog avansnog bruta; odbitak na privremenim; Excel J6 / F35; faktura</td>
                                </tr>
                                <tr>
                                    <td><em>Depozit (%)</em></td>
                                    <td>Zadržavanje na privremenim; Excel J7 / F43; faktura. Ako nije unet — rezervno <em>retencija dobro izvršenje</em> (10%)</td>
                                </tr>
                                <tr>
                                    <td>Garancija dobro izvršenje / depozit</td>
                                    <td>Uključuje zadržavanje; bez oznake depozit se ne primenjuje</td>
                                </tr>
                                <tr>
                                    <td><em>Rok plaćanja (za datum prometa)</em></td>
                                    <td>Datum valute na fakturi = datum prometa + N dana</td>
                                </tr>
                                <tr>
                                    <td>Datum primopredaje</td>
                                    <td>Uslov za konačnu; skida limit 90%</td>
                                </tr>
                                <tr>
                                    <td>Ugovorena vrednost + aneksi</td>
                                    <td>Osnova za avans, KPI, limit 90%</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="mt-3 p-2 border rounded bg-light">
                    <div class="fw-semibold mb-1">Kontrole i trenutno stanje</div>
                    <ul class="mb-0 ps-3">
                        <li>
                            <strong>Limit 90%</strong> — pre primopredaje zbir
                            (za naplatu + zadržani depozit + odbitak avansa na novoj privremenoj) ne sme preći 90% ugovorene vrednosti.
                            @if($saldo)
                                Limit: {{ $fmtValuta($saldo['limit_90'] ?? 0) }} ·
                                iskorišćeno: {{ $fmtValuta($saldo['iskorisceno_do_primopredaje'] ?? 0) }} ·
                                preostalo: {{ $fmtValuta($saldo['preostalo_do_limita_90'] ?? 0) }}.
                            @endif
                        </li>
                        <li>
                            <strong>Depozit</strong> —
                            @if($ug && $depozitProc > 0)
                                {{ SituacijaObracunHelper::formatProcenat($depozitProc) }}%
                                @if($ug->depozit !== null && (float) $ug->depozit > 0)
                                    iz polja <em>Depozit %</em>.
                                @elseif($ug->retencija_dobro_izvrsenje_procenat)
                                    (rezervno: retencija dobro izvršenje).
                                @else
                                    (podrazumevano 10%).
                                @endif
                                @if($saldo && ($saldo['ukupno_depozit'] ?? $saldo['ukupno_retencija'] ?? 0) > 0)
                                    Ukupno zadržano: {{ $fmtValuta($saldo['ukupno_depozit'] ?? $saldo['ukupno_retencija']) }}.
                                @endif
                            @else
                                nije aktivan — unesite <em>Depozit %</em> i označite garanciju.
                            @endif
                        </li>
                        <li>
                            <strong>Avans</strong> —
                            @if($saldo && ($saldo['avans_procenat'] ?? 0) > 0)
                                {{ SituacijaObracunHelper::formatProcenat((float) $saldo['avans_procenat']) }}%
                                ({{ $fmtValuta($saldo['avans_iznos'] ?? 0) }}).
                                Opravdano: {{ $fmtValuta($saldo['zatvoren_avans'] ?? 0) }} ·
                                preostalo: {{ $fmtValuta($saldo['preostali_avans'] ?? 0) }}.
                            @else
                                nije na ugovoru — unesite procenat pri avansnoj situaciji.
                            @endif
                        </li>
                        <li>
                            <strong>Primopredaja</strong> —
                            @if($saldo && ($saldo['primopredaja'] ?? false))
                                evidentirana
                                @if($ug?->primopredaja_datum)
                                    ({{ $ug->primopredaja_datum->format('d.m.Y') }})
                                @endif
                            @else
                                nije uneta — konačna situacija nije dozvoljena.
                            @endif
                        </li>
                    </ul>
                </div>

                <div class="mt-3 p-2 border rounded bg-white">
                    <div class="fw-semibold mb-1">Rekapitulacija — dva nivoa</div>
                    <ul class="mb-0 ps-3">
                        <li><strong>Na situaciji</strong> (forma Nova / Izmeni) — ukupno izvedeni iznosi (kumulativ). Zbir = F23; bruto = zbir − prethodna (F31).</li>
                        <li><strong>Po projektu</strong> (kartica Excel, forma <em>Redovi rekapitulacije</em>) — samo nazivi i redosled disciplina. Ne unosite iznose tamo.</li>
                        <li>F23 = ukupno izvedeni na ovoj. F27 = ukupno sa poslednje prethodne. F31 = ova situacija (F23 − F27).</li>
                        <li>Detaljnije formule: uputstvo <em>Kako je napravljen Excel obračun</em> u kartici iznad.</li>
                    </ul>
                </div>

                <div class="mt-3 p-2 border rounded bg-white">
                    <div class="fw-semibold mb-1">Tabela „Obračun i praćenje računa”</div>
                    <ul class="mb-0 ps-3">
                        <li><strong>Bruto</strong> — ova situacija (zbir rekapitulacije), u {{ $valutaUputstvo }} kao i rekapitulacija.</li>
                        <li><strong>Avans</strong> — praćenje opravdanog avansa (F35 u Excel-u = bruto × avans %).</li>
                        <li><strong>Oslobođena retencija</strong> — samo na konačnoj.</li>
                        <li><strong>Za naplatu</strong> — posle odbitka avansa i depozita (F45 / F51).</li>
                    </ul>
                </div>

                <div class="mt-3 p-2 border rounded bg-white">
                    <div class="fw-semibold mb-1">Faktura (DOCX) i datumi</div>
                    <ul class="mb-0 ps-3">
                        <li>Generisanje koristi sačuvani obračun: bruto, odbitak avansa, depozit, za naplatu.</li>
                        <li><strong>Datum prometa</strong> — na situaciji, inače datum izdavanja.</li>
                        <li><strong>Datum valute</strong> — datum prometa + rok sa ugovora.</li>
                        <li>PDV: izlazne situacije investitora bez PDV-a (čl. 10 st. 2 tač. 3 ZPDV).</li>
                    </ul>
                </div>

                <div class="mt-3 p-2 border border-warning rounded bg-warning-subtle">
                    <div class="fw-semibold mb-1">Važno</div>
                    <ul class="mb-0 ps-3">
                        <li>Obračun se <strong>ponovo računa na serveru</strong> pri svakom čuvanju.</li>
                        <li>Posle izmene avans % ili depozit % na ugovoru, <strong>ponovo sačuvajte</strong> privremene da se usklade iznosi, faktura i Excel.</li>
                        <li>Za Excel uvek unesite <strong>kurs situacije</strong> i proverite da <em>kurs pri avansu</em> ostane kurs avansne profakture.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>
