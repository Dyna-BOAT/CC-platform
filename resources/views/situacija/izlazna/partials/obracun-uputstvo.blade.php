@php

    use App\Support\SituacijaObracunHelper;



    $saldo = $obracunSaldo ?? null;

    $ug = $ugovor ?? null;

    $valutaUputstvo = $saldo['valuta'] ?? ($ug?->valutaKod() ?? 'RSD');

    $fmt = fn ($n) => SituacijaObracunHelper::formatIznos((float) $n);

    $fmtValuta = fn ($n) => SituacijaObracunHelper::formatIznosValuta((float) $n, $valutaUputstvo);

    $depozitProc = (float) ($saldo['depozit_procenat'] ?? $saldo['retencija_procenat'] ?? 0);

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

                        Za ovaj ugovor: <strong>{{ $fmtValuta($saldo['ugovoreno'] ?? 0) }}</strong>.

                    @endif

                    Valuta obračuna = valuta ugovora

                    @if($ug)

                        (<strong>{{ $valutaUputstvo }}</strong>).

                    @endif

                </p>



                <div class="row g-3">

                    <div class="col-md-4">

                        <div class="border rounded p-2 h-100 bg-white">

                            <div class="fw-semibold mb-1">1. Avans</div>

                            <ul class="mb-0 ps-3">

                                <li>Bruto = ugovoreno × (avans % ÷ 100), ili ručno unet iznos</li>

                                <li>Avans % — polje <em>Avans</em> na ugovoru investitora (predlozi ili ručni unos 0–100)</li>

                                <li>Na <strong>EUR/USD ugovoru</strong> pri avansnoj profakturi unesite <strong>kurs NBS</strong> — bruto ostaje u valuti ugovora, RSD = bruto × kurs</li>

                                <li><strong>Bez zadržavanja (depozita)</strong> na samom avansnom računu — za naplatu = bruto avansa</li>

                                <li>U tabeli ispod, kolona <strong>Avans</strong> prati <em>opravđen avans</em> = ukupan avans × kumulativni % izvršenja</li>

                                <li>Jedna avansna situacija po ugovoru</li>

                            </ul>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <div class="border rounded p-2 h-100 bg-white">

                            <div class="fw-semibold mb-1">2. Privremena situacija</div>

                            <ul class="mb-0 ps-3">

                                <li><strong>Bruto</strong> — iznos tekuće situacije (ručni unos ili iz kumulativnog %)</li>

                                <li>Kumulativni % izvršenja — opciono; mora biti veći od prethodnog</li>

                                <li>Odbitak avansa = bruto × avans % (sa ugovora)</li>

                                <li>Zadržava se depozit = bruto × depozit % (sa ugovora)</li>

                                <li><strong>Za naplatu = bruto − odbitak avansa − depozit</strong></li>

                                <li>Opravđen avans u koloni <strong>Avans</strong> — informativno praćenje zatvaranja avansa po % izvršenja (ne menja bruto)</li>

                            </ul>

                        </div>

                    </div>

                    <div class="col-md-4">

                        <div class="border rounded p-2 h-100 bg-white">

                            <div class="fw-semibold mb-1">3. Konačna situacija</div>

                            <ul class="mb-0 ps-3">

                                <li>Samo posle unetog datuma <strong>primopredaje</strong> na ugovoru</li>

                                <li>Bruto = preostali radovi (ugovoreno − zbir bruta privremenih)</li>

                                <li><strong>Oslobođen depozit</strong> — zbir depozita zadržanih na privremenim situacijama</li>

                                <li><strong>Za naplatu = bruto + oslobođen depozit</strong></li>

                                <li>Kumulativni % mora biti 100% (zatvoren avans u koloni Avans)</li>

                            </ul>

                        </div>

                    </div>

                </div>



                <div class="mt-3 p-2 border rounded bg-white">

                    <div class="fw-semibold mb-1">Formula privremene situacije (usklađeno sa Excel-om)</div>

                    <p class="mb-1 text-muted">Za tekući bruto <em>B</em>, avans % <em>A</em> i depozit % <em>D</em> sa ugovora investitora:</p>

                    <ol class="mb-0 ps-3">

                        <li>Odbitak avansa = <code>B × A / 100</code></li>

                        <li>Posle avansa = <code>B − odbitak avansa</code></li>

                        <li>Zadržani depozit = <code>B × D / 100</code></li>

                        <li><strong>Za naplatu</strong> = <code>posle avansa − zadržani depozit</code></li>

                    </ol>

                    @if($depozitProc > 0 || ($saldo['avans_procenat'] ?? 0) > 0)

                        <p class="mb-0 mt-2 text-muted">

                            Za ovaj ugovor:

                            @if(($saldo['avans_procenat'] ?? 0) > 0)

                                avans {{ SituacijaObracunHelper::formatProcenat((float) $saldo['avans_procenat']) }}%,

                            @endif

                            @if($depozitProc > 0)

                                depozit {{ SituacijaObracunHelper::formatProcenat($depozitProc) }}%.

                            @endif

                        </p>

                    @endif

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

                                    <td>Bruto avansne situacije; odbitak avansa na privremenim; Excel F35; faktura</td>

                                </tr>

                                <tr>

                                    <td><em>Depozit (%)</em></td>

                                    <td>Zadržavanje na privremenim; Excel F43; faktura; ako nije unet — rezervno <em>retencija dobro izvršenje</em> (podrazumevano 10%)</td>

                                </tr>

                                <tr>

                                    <td>Garancija dobro izvršenje / garancija depozit</td>

                                    <td>Uključuje zadržavanje depozita; bez označene garancije depozit % se ne primenjuje</td>

                                </tr>

                                <tr>

                                    <td><em>Rok plaćanja (dana od datuma prometa)</em></td>

                                    <td>Datum valute na izlaznoj fakturi = datum prometa + N dana</td>

                                </tr>

                                <tr>

                                    <td>Datum primopredaje</td>

                                    <td>Uslov za konačnu situaciju; uklanja limit 90%</td>

                                </tr>

                                <tr>

                                    <td>Ugovorena vrednost + aneksi</td>

                                    <td>Osnova za bruto, KPI „Ugovoreno”, limit 90%</td>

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

                            <strong>Depozit (zadržavanje)</strong> —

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

                                    Ukupno zadržano do sada: {{ $fmtValuta($saldo['ukupno_depozit'] ?? $saldo['ukupno_retencija']) }}.

                                @endif

                            @else

                                nije aktivan — unesite <em>Depozit %</em> i označite garanciju dobro izvršenje ili garanciju depozit.

                            @endif

                        </li>

                        <li>

                            <strong>Avans</strong> —

                            @if($saldo && ($saldo['avans_procenat'] ?? 0) > 0)

                                {{ SituacijaObracunHelper::formatProcenat((float) $saldo['avans_procenat']) }}%

                                ({{ $fmtValuta($saldo['avans_iznos'] ?? 0) }}).

                                Opravđeno: {{ $fmtValuta($saldo['zatvoren_avans'] ?? 0) }} ·

                                preostalo: {{ $fmtValuta($saldo['preostali_avans'] ?? 0) }}.

                            @else

                                nije na ugovoru — unesite procenat ručno pri avansnoj situaciji.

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

                    <div class="fw-semibold mb-1">Redovi rekapitulacije (Excel — discipline)</div>

                    <p class="mb-2 text-muted">
                        U kartici <strong>Excel obračun situacija (Structura)</strong>, iznad dugmeta za preuzimanje,
                        forma <strong>Redovi rekapitulacije</strong> definiše stavke koje se upisuju u sheet
                        <code>rekapitulacija</code> (kolone A, B, F). Podešava se po projektu — ne po pojedinačnoj situaciji.
                    </p>

                    <ul class="mb-0 ps-3">

                        <li>Svaki red: <strong>naziv discipline</strong> + <strong>procenat</strong> učešća u brutu tekuće privremene situacije.</li>

                        <li>Iznos reda u Excel-u = bruto tekuće privremene × procenat ÷ 100 (zbir redova = bruto privremene).</li>

                        <li><strong>Sačuvaj redove</strong> — obavezno pre exporta ako želite prilagođenu podelu (ne automatsku iz ugovora).</li>

                        <li><strong>Uvezi iz ugovora</strong> — brzi start iz grupa radova na ugovoru investitora (ravnomerna podela %).</li>

                        <li>Ako nema sačuvanih redova, Excel koristi grupe radova sa ugovora kao rezervu.</li>

                        <li>Detaljnije: otvorite uputstvo <em>Kako je napravljen Excel obračun</em> u istoj kartici.</li>

                    </ul>

                </div>



                <div class="mt-3 p-2 border rounded bg-white">

                    <div class="fw-semibold mb-1">Tabela „Obračun i praćenje računa”</div>

                    <ul class="mb-0 ps-3">

                        <li><strong>Bruto</strong> — puna vrednost situacije u valuti ugovora (<code>vrednost</code> / <code>obracun_json.bruto</code>).</li>

                        <li><strong>Opravđen avans</strong> — samo u koloni tipa <em>Avans</em>; raste sa kumulativnim % izvršenja.</li>

                        <li><strong>Oslobođena retencija</strong> — samo na konačnoj (oslobođen depozit).</li>

                        <li><strong>Za naplatu</strong> — iznos za fakturisanje nakon odbitaka (vidi formulu iznad).</li>

                        <li>Ispod tabele: tekstualni opis obračuna za svaku sačuvanu situaciju.</li>

                    </ul>

                </div>



                <div class="mt-3 p-2 border rounded bg-white">

                    <div class="fw-semibold mb-1">Faktura (DOCX) i datumi</div>

                    <ul class="mb-0 ps-3">

                        <li>Generisanje iz situacije koristi <code>obracun_json</code> — stavke: bruto, odbitak avansa, zadržava se depozit, ukupno za naplatu.</li>

                        <li><strong>Datum prometa</strong> — na situaciji ili podrazumevano datum izdavanja.</li>

                        <li><strong>Datum valute plaćanja</strong> — datum prometa + broj dana sa ugovora (<em>Rok plaćanja</em>).</li>

                        <li>PDV na izlaznim situacijama investitora: obračun bez PDV-a (čl. 10 st. 2 tač. 3 ZPDV) — kao u Excel sheet-u po situaciji.</li>

                    </ul>

                </div>



                <div class="mt-3 p-2 border border-warning rounded bg-warning-subtle">

                    <div class="fw-semibold mb-1">Važno</div>

                    <ul class="mb-0 ps-3">

                        <li>Obračun se <strong>ponovo računa na serveru</strong> pri svakom čuvanju situacije.</li>

                        <li>Ako ste menjali <em>Avans %</em> ili <em>Depozit %</em> na ugovoru, <strong>otvorite i ponovo sačuvajte</strong> postojeće privremene situacije da bi se ažurirali iznosi, faktura i Excel.</li>

                        <li>Stare situacije bez <code>obracun_json</code> mogu imati nepotpun opis — izmena i čuvanje popravlja zapis.</li>

                    </ul>

                </div>

            </div>

        </div>

    </div>

</div>


