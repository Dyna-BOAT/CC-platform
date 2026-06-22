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
                    Za svaki projekat generiše se <strong>jedan workbook</strong> sa sheet-om
                    <code>rekapitulacija</code> i <strong>po jednim sheet-om po situaciji</strong>
                    (naziv sheet-a = naziv situacije iz Collision-a).
                </p>

                <h6 class="fw-semibold mt-3">1. Sheet <code>rekapitulacija</code></h6>
                <ul class="mb-2">
                    <li><strong>Discipline</strong> — grupe radova sa ugovora investitora; iznos tekuće situacije ravnomerno po grupama (F kolona, EUR).</li>
                    <li><strong>F23</strong> — kumulativ izvedenih radova do poslednje privremene situacije.</li>
                    <li><strong>F27</strong> — odbitak prethodne privremene (kumulativ N−1).</li>
                    <li><strong>F31</strong> = F23 − F27 — bruto tekuće privremene situacije.</li>
                    <li><strong>F35</strong> = F31 × avans% — odbitak uplaćenog avansa.</li>
                    <li><strong>F39</strong> = F31 − F35 — posle avansa.</li>
                    <li><strong>F43</strong> = F31 × retencija% — zadržavanje (garancija dobro izvršenje).</li>
                    <li><strong>F45</strong> = F39 − F43 — za uplatu u EUR.</li>
                    <li><strong>F51</strong> = F45 × kurs — za uplatu u RSD.</li>
                </ul>

                <h6 class="fw-semibold">2. Praćenje avansa (kolone I–N)</h6>
                <ul class="mb-2">
                    <li><strong>Uplaćen avans</strong> — RSD i EUR (kurs pri uplati avansa).</li>
                    <li><strong>Kolone po situacijama</strong> — I, II, III … za svaku privremenu: opravđen avans (= F35 te situacije).</li>
                    <li><strong>Ostatak avansa</strong> = uplaćeno − suma opravđenog po situacijama.</li>
                </ul>

                <h6 class="fw-semibold">3. Sheet po situaciji</h6>
                <p class="mb-2">
                    Za svaku evidentiranu situaciju (avans, privremene, konačna) kreira se poseban sheet.
                    Privremena situacija ima redove 1–7 kao na fakturi investitoru (kumulativ, odbitak prethodne, avans, retencija, za uplatu u RSD).
                </p>

                <h6 class="fw-semibold">4. Izvor podataka u Collision-u</h6>
                <ul class="mb-2">
                    <li>Bruto po situaciji — polje <code>vrednost</code> / <code>obracun_json.bruto</code>.</li>
                    <li>Avans % i retencija % — ugovor investitora.</li>
                    <li><strong>Kurs EUR→RSD</strong> — pri avansu: unos u formi situacije (NBS na datum profakture); pri privremenoj: unos pri Excel exportu.</li>
                    <li>Redosled situacija — datum izdavanja, zatim ID.</li>
                </ul>

                <h6 class="fw-semibold">5. Drive</h6>
                <p class="mb-0">
                    Dugme <strong>Ažuriraj na Drive-u</strong> prepisuje fajl na putanji iz konfiguracije
                    (<code>config/situacija-obracun.php</code>). Pri svakoj sinhronizaciji workbook se gradi iznova iz baze —
                    stari sheet-ovi situacija ostaju u fajlu samo ako se ponovo generišu s istim nazivom.
                </p>
            </div>
        </div>
    </div>
</div>
