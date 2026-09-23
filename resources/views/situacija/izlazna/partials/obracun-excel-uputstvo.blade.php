<div class="accordion mb-2" id="obracunExcelUputstvoAccordion">
    <div class="accordion-item">
        <h2 class="accordion-header">
            <button class="accordion-button collapsed py-2" type="button" data-bs-toggle="collapse" data-bs-target="#obracunExcelUputstvoBody" aria-expanded="false">
                Pomoć: Excel (Structura)
            </button>
        </h2>
        <div id="obracunExcelUputstvoBody" class="accordion-collapse collapse" data-bs-parent="#obracunExcelUputstvoAccordion">
            <div class="accordion-body small">
                <p class="mb-2">
                    Workbook je u <strong>Structura</strong> formatu: sheet <code>rekapitulacija</code>
                    i <strong>po jedan sheet po situaciji</strong> (naziv sheet-a = naziv računa).
                    Formule na rekapitulaciji su u EUR; list situacije pretvara u RSD sa <strong>dva kursa</strong>.
                </p>

                <h6 class="fw-semibold">Koje dugme šta radi</h6>
                <ul class="mb-2">
                    <li><strong>Preuzmi Excel</strong> (ova kartica) — ceo workbook: rekapitulacija + avans + sve privremene + konačna.</li>
                    <li><strong>Excel</strong> u redu liste računa — samo ta privremena/konačna + rekapitulacija do nje.</li>
                    <li><strong>Ažuriraj na Drive-u</strong> — isti ceo workbook, upis na Google Drive projekta.</li>
                </ul>

                <h6 class="fw-semibold">Šta uneti pre exporta</h6>
                <ol class="mb-2 ps-3">
                    <li>Avansna situacija sa <strong>kursom NBS pri uplati</strong> (to je kurs avansa, ćelija <code>N12</code>).</li>
                    <li>Svaka privremena: tip, naziv, datumi i <strong>rekapitulacija (naziv + iznos)</strong>. Pri <em>Sačuvaj</em> zbir je bruto; formule računaju za naplatu.</li>
                    <li>Pri preuzimanju: <strong>Kurs EUR→RSD</strong> = kurs <em>ove</em> situacije (<code>D49</code>). <strong>Kurs pri avansu</strong> ostaje onaj sa avansnog računa (<code>N12</code>).</li>
                </ol>

                <h6 class="fw-semibold">1. Sheet <code>rekapitulacija</code> (EUR)</h6>
                <p class="mb-1 text-muted">
                    Kolona F su <strong>ukupno izvedeni iznosi</strong> uneti na tekućoj privremenoj (kumulativ, ne zbir perioda).
                    Forma <em>Redovi rekapitulacije</em> ispod zadaje samo <strong>nazive i redosled</strong> disciplina; iznosi ne stoje u toj formi.
                </p>
                <ul class="mb-2">
                    <li><strong>J6 / J7</strong> — Avans % i Depozit % sa ugovora. Izmena menja F35, F43 i list situacije.</li>
                    <li><strong>F21</strong> = <code>SUM(F10:Fn)</code> — UKUPNO RADOVI.</li>
                    <li><strong>F23</strong> = F21 — UKUPNO IZVEDENI BEZ PDV (isti zbir). <strong>F25</strong> = F23 + PDV 0.</li>
                    <li><strong>F27</strong> — ukupno na <em>poslednjoj prethodnoj</em> situaciji (njen F23). Ne sabiraju se sve ranije situacije.</li>
                    <li><strong>F31</strong> = F23 − F27 — bruto <em>ove</em> privremene.</li>
                    <li><strong>F35</strong> = F31 × J6/100 — odbitak avansa.</li>
                    <li><strong>F39</strong> = F31 − F35 — posle avansa.</li>
                    <li><strong>F43</strong> = F31 × J7/100 — depozit (garancija).</li>
                    <li><strong>F45</strong> = F39 − F43 — <strong>za uplatu u EUR</strong>.</li>
                    <li><strong>D49</strong> — kurs NBS <em>ove situacije</em> (polje „Kurs EUR→RSD“).</li>
                    <li><strong>F51</strong> = F45 × D49 — <strong>za uplatu u RSD</strong> (isti iznos kao D25 na listu situacije).</li>
                </ul>

                <h6 class="fw-semibold">2. Dva kursa (važno za RSD)</h6>
                <ul class="mb-2">
                    <li><strong>N12 — kurs avansa</strong> — srednji kurs NBS na dan avansne profakture. Uplaćen avans: <code>L12 = M12 / N12</code>.</li>
                    <li><strong>D49 — kurs situacije</strong> — kurs na dan ove privremene. Depozit i za uplatu u RSD idu po njemu.</li>
                    <li>Ova dva kursa <strong>nisu isti</strong> ako je avans plaćen ranije. Ne množite prethodnu situaciju tekućim D49.</li>
                </ul>

                <h6 class="fw-semibold">3. Praćenje avansa (kolone I–N)</h6>
                <ul class="mb-2">
                    <li>Rekapitulacija za potpis (kolona <strong>F</strong>) je u <strong>EUR</strong>. RSD je samo F51 (Din.) posle kursa D49.</li>
                    <li><strong>L = EUR</strong>, <strong>M = RSD</strong> (zaglavlje iznad uplaćenog avansa). <strong>N12</strong> = kurs avansa.</li>
                    <li><strong>Uplaćen avans</strong> — L12 EUR sa avansne situacije, N12 kurs avansa, M12 = L12 × N12. Ne množi se kursom situacije (D49).</li>
                    <li>Redovi I, II, III… — opravdan avans po privremenoj (= F35 te situacije). M = L × <strong>N12</strong>.</li>
                    <li>Tekuća privremena: <code>L = F35</code>. Ostatak = uplaćeno − zbir opravdanog. Red ispod ostatka = opravdan avans (L12−L13).</li>
                </ul>

                <h6 class="fw-semibold">4. Sheet privremene situacije (redovi 1–7) — odozdo nagore</h6>
                <p class="mb-1">Kao u Structura Excel-u, donji redovi grade gornje (<code>SUM</code> narednih ćelija):</p>
                <ol class="mb-2 ps-3">
                    <li>D25 Ukupno za uplatu = <code>rekapitulacija!F51</code></li>
                    <li>D24 Depozit = <code>F43 × D49</code> (kurs situacije)</li>
                    <li>D23 Preostalo posle avansa = <code>SUM(D24:E25)</code> = D24 + D25</li>
                    <li>D22 Odbitak avansa = <code>F35 × N12</code> (kurs avansa)</li>
                    <li>D21 Ukupno po ovoj situaciji = <code>SUM(D22:E23)</code> = D22 + D23</li>
                    <li>D20 Prethodna situacija — <strong>sačuvani istorijski RSD</strong> (nije F27 × D49)</li>
                    <li>D19 Ukupno izvedeni = <code>SUM(D20:E21)</code> = D20 + D21</li>
                </ol>
                <p class="mb-2 text-muted">
                    Izmena J6/J7, N12 ili D49 menja redove 3–7 tekuće situacije. D20 ostaje RSD prethodnih računa
                    (avansni deo po N12, ostalo po kursu tadašnje situacije).
                </p>

                <h6 class="fw-semibold">5. Izvor podataka</h6>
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
                                <td>Bruto / za naplatu</td>
                                <td>Pri čuvanju: zbir rekapitulacije situacije → bruto; avans % i depozit % sa ugovora → za naplatu</td>
                            </tr>
                            <tr>
                                <td>Kolona F (discipline)</td>
                                <td>Kumulativ iznosa sa rekapitulacija privremenih (ista imena se sabiraju)</td>
                            </tr>
                            <tr>
                                <td>Nazivi disciplina</td>
                                <td>Forma <em>Redovi rekapitulacije</em> po projektu; rezervno grupe radova sa ugovora</td>
                            </tr>
                            <tr>
                                <td>Avans % / Depozit %</td>
                                <td>Ugovor investitora (J6 / J7)</td>
                            </tr>
                            <tr>
                                <td>Kurs avansa N12</td>
                                <td>Avansna situacija, ili polje <em>Kurs pri avansu</em> pri exportu</td>
                            </tr>
                            <tr>
                                <td>Kurs situacije D49</td>
                                <td>Polje <em>Kurs EUR→RSD</em> pri exportu</td>
                            </tr>
                            <tr>
                                <td>Redosled situacija</td>
                                <td>Avans → privremena → konačna, zatim datum izdavanja, zatim ID</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <h6 class="fw-semibold">6. Drive</h6>
                <ul class="mb-2">
                    <li>Workbook se pri svakom exportu <strong>gradi iznova iz baze</strong> — ručne izmene u Excel-u nisu izvor istine.</li>
                    <li>Podrazumevana putanja: <code>4.0 Finansije/Obračun situacija.xlsx</code> u folderu projekta.</li>
                    <li>Projekat mora imati Google Drive autorizaciju za <em>Ažuriraj na Drive-u</em>.</li>
                </ul>

                <div class="p-2 border border-info rounded bg-info-subtle mb-0">
                    <strong>Provera:</strong> F23 mora biti zbir rekapitulacije (ne samo ova situacija).
                    F51 (RSD) treba da se poklopi sa D25. D22 mora ići po kursu avansa, ne po D49.
                </div>
            </div>
        </div>
    </div>
</div>
