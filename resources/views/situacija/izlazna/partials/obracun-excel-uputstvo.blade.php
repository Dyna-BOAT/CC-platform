<div class="accordion mb-2" id="obracunExcelUputstvoAccordion">
    <div class="accordion-item">
        <h2 class="accordion-header">
            <button class="accordion-button collapsed py-2" type="button" data-bs-toggle="collapse" data-bs-target="#obracunExcelUputstvoBody" aria-expanded="false">
                Kako je napravljen Excel obračun (uputstvo)
            </button>
        </h2>
        <div id="obracunExcelUputstvoBody" class="accordion-collapse collapse" data-bs-parent="#obracunExcelUputstvoAccordion">
            <div class="accordion-body small">
                <p class="mb-2">
                    Za svaki projekat generiše se <strong>jedan workbook</strong> (.xlsx) sa sheet-om
                    <code>rekapitulacija</code> i <strong>po jednim sheet-om po situaciji</strong>
                    (naziv sheet-a = naziv situacije iz Collision-a). Logika je ista kao u tabeli obračuna na ovoj stranici.
                </p>

                <h6 class="fw-semibold mt-3">1. Sheet <code>rekapitulacija</code></h6>
                <p class="mb-1 text-muted">Redovi discipline (A = rimski broj, B = naziv, F = iznos) definišu se u formi <strong>Redovi rekapitulacije</strong> na ovoj stranici — po projektu. Ako nisu sačuvani, koriste se grupe radova sa ugovora (ravnomerno).</p>

                <h6 class="fw-semibold mt-2 mb-1">Forma „Redovi rekapitulacije”</h6>
                <p class="mb-1 text-muted">Forma se nalazi iznad dugmeta <em>Preuzmi Excel</em>, u istoj kartici. Podešava se <strong>jednom po projektu</strong> i važi za svaki naredni Excel export.</p>
                <ul class="mb-2">
                    <li><strong>Naziv discipline</strong> — tekst u koloni B na sheet-u <code>rekapitulacija</code> (npr. ARHITEKTONSKI RADOVI, ELEKTROINSTALATERSKI RADOVI).</li>
                    <li><strong># (rimski broj)</strong> — automatski I, II, III… — upisuje se u kolonu A pri exportu.</li>
                    <li><strong>Iznos (kolona F)</strong> — kumulativ izvedenih radova (zbir svih privremenih do tekuće); zbir = UKUPNO IZVEDENI RADOVI.</li>
                    <li><strong>Sačuvaj redove</strong> — čuva konfiguraciju u bazi za taj projekat. Bez čuvanja Excel koristi grupe radova sa ugovora.</li>
                    <li><strong>Uvezi iz ugovora</strong> — popunjava redove nazivima grupa radova sa ugovora investitora.</li>
                    <li><strong>Dodaj / ukloni red</strong> — proizvoljan broj stavki; redosled u tabeli = redosled u Excel-u.</li>
                    <li><strong>Pregled iznosa</strong> — kolona desno pokazuje informativni iznos po redu na osnovu bruta poslednje privremene situacije.</li>
                </ul>

                <ul class="mb-2">
                    <li><strong>J6 / J7</strong> — Avans % i Depozit % (ulaz za formule). Izmena ovih ćelija menja F35, F43 i sheet privremene.</li>
                    <li><strong>Discipline (redovi A–F)</strong> — kumulativ izvedenih radova (zbir rekapitulacija svih privremenih do tekuće). Zbir kolone F = UKUPNO RADOVI = UKUPNO IZVEDENI BEZ PDV = SA PDV (PDV 0).</li>
                    <li><strong>F23</strong> = UKUPNO RADOVI — ukupno izvedeni radovi bez PDV-a (isti zbir kao rekapitulacija).</li>
                    <li><strong>F27</strong> — odbitak poslednje sačuvane privremene (kumulativ N−1).</li>
                    <li><strong>F31</strong> = F23 − F27 — bruto tekuće privremene situacije.</li>
                    <li><strong>F35</strong> = F31 × <code>J6</code>/100 — odbitak avansa (Avans % iz ćelije J6, sa ugovora).</li>
                    <li><strong>F39</strong> = F31 − F35 — iznos posle odbitka avansa.</li>
                    <li><strong>F43</strong> = F31 × <code>J7</code>/100 — zadržava se depozit (Depozit % iz ćelije J7).</li>
                    <li><strong>F45</strong> = F39 − F43 — <strong>za uplatu u EUR</strong> (valuta ugovora).</li>
                    <li><strong>F49 / D49</strong> — kurs NBS (unos pri exportu ili sa avansne situacije).</li>
                    <li><strong>F51</strong> = F45 × kurs — <strong>za uplatu u RSD</strong>.</li>
                </ul>

                <h6 class="fw-semibold">2. Praćenje avansa (kolone I–N na rekapitulaciji)</h6>
                <ul class="mb-2">
                    <li><strong>Uplaćen avans</strong> — L12 = M12/N12 (RSD / kurs pri uplati avansa).</li>
                    <li><strong>Kolone I, II, III …</strong> — po svakoj privremenoj: opravđen avans (= F35 te situacije); RSD preko kursa avansa N12.</li>
                    <li><strong>Ostatak avansa</strong> = uplaćeno − suma opravđenog po situacijama.</li>
                    <li>Polje <em>Uplaćen avans (RSD)</em> u formi iznad automatski se puni iz avansne situacije (bruto × kurs NBS); ručno samo za ispravku.</li>
                </ul>

                <h6 class="fw-semibold">3. Sheet po privremenoj situaciji (redovi 1–7)</h6>
                <p class="mb-1">Svaki sheet odgovara jednoj situaciji iz Collision-a. Privremena situacija:</p>
                <ol class="mb-2 ps-3">
                    <li>Ukupna vrednost izvedenih radova — <code>SUM(D20:E21)</code> = prethodna + tekuća</li>
                    <li>Odbija se vrednost prethodne privremene — sačuvani RSD (istorijski kurs), nije F27 × tekući kurs</li>
                    <li>Ukupno po tekućoj privremenoj — <code>SUM(D22:E23)</code> = avans + preostalo</li>
                    <li>Odbija se uplaćen avans — <code>rekapitulacija!F35 × N12</code> (kurs avansa, ne kurs situacije)</li>
                    <li>Preostalo posle avansa — <code>SUM(D24:E25)</code> = depozit + za uplatu</li>
                    <li>Zadržava se depozit % — <code>rekapitulacija!F43 × D49</code> (kurs situacije)</li>
                    <li><strong>Ukupno za uplatu</strong> — <code>rekapitulacija!F51</code></li>
                </ol>
                <p class="mb-2 text-muted">Sheet privremene ide odozdo kao kod Structura: D25 = F51, D24 = F43×D49, D23 = D24+D25, D22 = F35×kurs avansa (N12), D21 = D22+D23, D20 = RSD prethodne situacije, D19 = D20+D21. Izmena J6/J7, N12 ili D49 na rekapitulaciji menja tekuće redove 3–7.</p>

                <h6 class="fw-semibold">4. Izvor podataka u Collision-u</h6>
                <div class="table-responsive mb-2">
                    <table class="table table-sm table-bordered mb-0 bg-white">
                        <thead class="table-light">
                            <tr>
                                <th>Podatak</th>
                                <th>Izvor</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Bruto po situaciji</td>
                                <td>Zbir iznosa u rekapitulaciji situacije (pri čuvanju → bruto i za naplatu)</td>
                            </tr>
                            <tr>
                                <td>Avans %</td>
                                <td>Ugovor investitora → <em>Avans (%)</em></td>
                            </tr>
                            <tr>
                                <td>Depozit %</td>
                                <td>Ugovor investitora → <em>Depozit (%)</em>; aktivno ako je označena garancija dobro izvršenje ili depozit</td>
                            </tr>
                            <tr>
                                <td>Kurs EUR→RSD</td>
                                <td>Avansna situacija (unos pri čuvanju) ili polje pri Excel exportu</td>
                            </tr>
                            <tr>
                                <td>Redovi discipline (rekapitulacija)</td>
                                <td>Forma <em>Redovi rekapitulacije</em> na stranici izlaznih situacija (po projektu)</td>
                            </tr>
                            <tr>
                                <td>Grupe radova (rezervno)</td>
                                <td>Ugovor investitora — ako nema sačuvanih redova</td>
                            </tr>
                            <tr>
                                <td>Redosled situacija</td>
                                <td>Tip (avans → privremena → konačna), zatim datum izdavanja, zatim ID</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <h6 class="fw-semibold">5. Preuzimanje i Google Drive</h6>
                <ul class="mb-2">
                    <li><strong>Preuzmi Excel</strong> — generiše fajl u pregledaču (bez upisa na Drive).</li>
                    <li><strong>Ažuriraj na Drive-u</strong> — prepisuje workbook na putanji iz <code>config/situacija-obracun.php</code>
                        (podrazumevano <code>4.0 Finansije/Obračun situacija.xlsx</code> u folderu projekta).</li>
                    <li>Pri svakoj sinhronizaciji workbook se gradi <strong>iznova iz baze</strong> — nije ručna izmena ćelija u Excel-u izvor istine.</li>
                    <li>Projekat mora imati Google Drive autorizaciju za sinhronizaciju.</li>
                </ul>

                <h6 class="fw-semibold">6. Usklađenost sa fakturom</h6>
                <p class="mb-2">
                    Isti procenati (avans, depozit) i bruto iz situacije koriste se i pri generisanju izlazne fakture (DOCX).
                    Ako se iznosi ne poklapaju, proverite ugovor investitora i <strong>ponovo sačuvajte</strong> situaciju da se osveži <code>obracun_json</code>.
                </p>

                <div class="p-2 border border-info rounded bg-info-subtle mb-0">
                    <strong>Savet:</strong> pre prvog exporta podesite <strong>redove rekapitulacije</strong> (ili uvezite iz ugovora), unesite avansnu situaciju sa kursom NBS, zatim privremene sa ispravnim brutom.
                    Pri svakoj novoj privremenoj proverite kurs u formi za Excel i uporedite F51 (RSD) sa očekivanim iznosom fakture.
                </div>
            </div>
        </div>
    </div>
</div>
