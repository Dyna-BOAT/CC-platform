@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid px-4 py-4 uputstvo-tender">
    <div class="row justify-content-center">
        <div class="col-lg-11 col-xl-10">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <a href="{{ route('uputstvo.index') }}" class="btn btn-sm btn-outline-secondary">← Sva uputstva</a>
                <div class="d-flex gap-2">
                    <a href="{{ route('tenders.index') }}" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-clipboard-data"></i> Otvori Listu tendera
                    </a>
                    <button type="button" class="btn btn-sm btn-outline-dark" onclick="window.print()">
                        <i class="bi bi-printer"></i> Štampa
                    </button>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header bg-info text-white">
                    <h4 class="mb-0">
                        <i class="bi bi-clipboard-check"></i>
                        Uputstvo: Evidencija i upravljanje listom tendera
                    </h4>
                </div>
                <div class="card-body">
                    <p class="mb-2">
                        Ovo uputstvo je namenjeno službi <strong>Tehničke pripreme</strong>: kako da uvede novi tender u
                        sistem, dodeli tim, organizuje tendersku dokumentaciju, vodi listu upita/ponuda i pravilno menja
                        status tendera dok ne pređe u aktivan projekat.
                    </p>

                    <div class="alert alert-light border py-2 mb-4">
                        <strong>Preporučen tok:</strong>
                        Lista tendera → <em>+ Upiši tender</em> → <em>Tim za pripremu dokumentacije</em> →
                        <em>Tenderska dokumentacija</em> (Drive) → <em>Pošalji upite</em> →
                        <em>Lista upita i ponuda</em> → <em>Ažuriraj statuse ponuda</em> →
                        <em>Dodaj na listu aktivnih projekata</em>.
                    </div>

                    <div class="accordion" id="tenderEvidencijaAccordion">
                        {{-- 1) Pristup i prava --}}
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ev-h-pristup">
                                <button class="accordion-button" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#ev-c-pristup" aria-expanded="true" aria-controls="ev-c-pristup">
                                    1) Pristup strani „Lista tendera” i prava
                                </button>
                            </h2>
                            <div id="ev-c-pristup" class="accordion-collapse collapse show"
                                 aria-labelledby="ev-h-pristup" data-bs-parent="#tenderEvidencijaAccordion">
                                <div class="accordion-body">
                                    <p class="mb-2">
                                        Strana se otvara iz <strong>Kontrol panela</strong> → <em>Lista tendera</em>
                                        ili direktnim linkom <code>/lista-tendera</code>.
                                    </p>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th style="width: 35%">Akcija</th>
                                                    <th>Ko može da uradi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td>Pregled liste tendera</td>
                                                    <td>Svi koji imaju pristup modulu (svi članovi tima, koordinatori).</td>
                                                </tr>
                                                <tr>
                                                    <td><code>+ Upiši tender</code> i izmena tendera</td>
                                                    <td>
                                                        Admin / Superadmin, Direktor, Tehnički direktor, Operativni,
                                                        Rukovodilac službe tehničke pripreme, Referent tehničke
                                                        pripreme, Rukovodilac službe nabavke,
                                                        Rukovodilac projektnog biroa, Rukovodilac sektora projektovanja,
                                                        Rukovodilac pravne službe, Istraživanje i razvoj.
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td>Tim za pripremu dokumentacije, Tenderska dokumentacija,
                                                        Pošalji upite, Lista upita i ponuda, Ponuda za tender</td>
                                                    <td>
                                                        Admin, Tehnički direktor, Tehnička priprema (rukovodilac/referent),
                                                        Nabavka (rukovodilac/menadžer), Koordinator projekta.
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td><code>Dodaj na listu aktivnih projekata</code></td>
                                                    <td>
                                                        Pomenute uloge sa pravom izmene tendera. Prebacivanje u aktivni
                                                        projekat se radi tek kad je donesena odluka o ulasku u izvođenje.
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <div class="alert alert-warning mt-3 mb-0 py-2">
                                        Ako neko ima ulogu, a ne vidi dugme — proveriti da li mu je tačno dodeljena
                                        rola u admin panelu (npr. „Referent tehnicke pripreme”).
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- 2) Evidencija novog tendera --}}
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ev-h-unos">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#ev-c-unos" aria-expanded="false" aria-controls="ev-c-unos">
                                    2) Evidencija novog tendera (forma „+ Upiši tender”)
                                </button>
                            </h2>
                            <div id="ev-c-unos" class="accordion-collapse collapse"
                                 aria-labelledby="ev-h-unos" data-bs-parent="#tenderEvidencijaAccordion">
                                <div class="accordion-body">
                                    <p class="mb-2">
                                        Klikom na <code>+ Upiši tender</code> otvara se modal sa svim poljima evidencije.
                                        Polja označena <span class="text-danger">*</span> su obavezna.
                                    </p>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th style="width: 25%">Polje</th>
                                                    <th>Šta se upisuje / smernica</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td>Naziv tendera <span class="text-danger">*</span></td>
                                                    <td>Pun naziv investicije, isti kao u tenderskoj dokumentaciji
                                                        (kasnije se preuzima u naziv projekta).</td>
                                                </tr>
                                                <tr>
                                                    <td>Investitor <span class="text-danger">*</span></td>
                                                    <td>Naziv investitora (firme/lica). Investitora kao poslovnog
                                                        partnera ranije zavesti na <em>Dodaj poslovnog partnera</em>
                                                        (Kontrol panel) da bi mogao da se koristi i za kasnije ugovore.</td>
                                                </tr>
                                                <tr>
                                                    <td>Projektant <span class="text-danger">*</span></td>
                                                    <td>Glavni projektant naveden u dokumentaciji.</td>
                                                </tr>
                                                <tr>
                                                    <td>Vrsta projekta <span class="text-danger">*</span></td>
                                                    <td>Kratko (npr. „Stambeni”, „Industrijski”, „Infrastruktura”).</td>
                                                </tr>
                                                <tr>
                                                    <td>Prioritet tendera</td>
                                                    <td><strong>Nizak / Srednji / Visok</strong>. Visok = bedž crvene boje
                                                        u listi; signal timu da ima prednost u radu.</td>
                                                </tr>
                                                <tr>
                                                    <td>Tip objekta</td>
                                                    <td>Konkretizacija (npr. „Stambeno-poslovni objekat”, „Hala”).</td>
                                                </tr>
                                                <tr>
                                                    <td>Država, Grad, Adresa</td>
                                                    <td>Koristi se za filtriranje i kasnije za podatke o gradilištu.</td>
                                                </tr>
                                                <tr>
                                                    <td>Način tenderisanja</td>
                                                    <td><code>Build</code> (samo izvođenje) ili <code>Build Design</code>
                                                        (projektovanje + izvođenje).</td>
                                                </tr>
                                                <tr>
                                                    <td>Način obračuna</td>
                                                    <td><code>jedinica mere</code>, <code>ključ u ruke</code>,
                                                        <code>open book</code>. Bira se prema tenderskim uslovima.</td>
                                                </tr>
                                                <tr>
                                                    <td>Rok za predaju</td>
                                                    <td>Datum do kada se predaje izlazna ponuda investitoru.
                                                        Bitno za podsetnike i sortiranje.</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <div class="alert alert-secondary mt-3 mb-0 py-2 small">
                                        <strong>Pravilo:</strong> ne menjati naziv tendera nakon početka rada na ponudi
                                        — preimenovanje izaziva dupliranje foldera u Drive strukturi.
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- 3) Tim za pripremu --}}
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ev-h-tim">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#ev-c-tim" aria-expanded="false" aria-controls="ev-c-tim">
                                    3) Tim za pripremu dokumentacije (matrica komunikacije)
                                </button>
                            </h2>
                            <div id="ev-c-tim" class="accordion-collapse collapse"
                                 aria-labelledby="ev-h-tim" data-bs-parent="#tenderEvidencijaAccordion">
                                <div class="accordion-body">
                                    <p class="mb-2">
                                        Na kartici tendera klikni <code>Tim za pripremu dokumentacije</code>.
                                        Tu se dodeljuju ljudi koji rade na ponudi (TP, projektovanje, nabavka, pravna).
                                    </p>
                                    <ul class="mb-2">
                                        <li>U polju za pretragu kucati ime; lista predlaže korisnike sistema.</li>
                                        <li>Klikom se osoba dodaje kao tag iznad polja; <code>×</code> uklanja iz tima.</li>
                                        <li>Iste osobe su kasnije osnov <strong>Matrice komunikacije</strong> projekta —
                                            koristiće se za slanje i evidenciju mejlova
                                            (RFI, RFC, MS, MTS, TRM, TD, Dopisi, Obaveštenja).</li>
                                    </ul>
                                    <div class="alert alert-info py-2 mb-0">
                                        <strong>Savet:</strong> uvek dodeliti najmanje:
                                        Rukovodioca tehničke pripreme, Referenta TP-a koji vodi tender,
                                        i nadležnu osobu iz Nabavke. Pravnik se dodaje kad se priprema ugovorna faza.
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- 4) Tenderska dokumentacija (Drive) --}}
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ev-h-drive">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#ev-c-drive" aria-expanded="false" aria-controls="ev-c-drive">
                                    4) Tenderska dokumentacija na Google Drive
                                </button>
                            </h2>
                            <div id="ev-c-drive" class="accordion-collapse collapse"
                                 aria-labelledby="ev-h-drive" data-bs-parent="#tenderEvidencijaAccordion">
                                <div class="accordion-body">
                                    <p class="mb-2">
                                        Klikom na <code>Tenderska dokumentacija</code> otvara se folder tendera na Drive-u
                                        (root <code>Tenderi/&lt;Naziv tendera&gt;</code>).
                                    </p>
                                    <ul class="mb-2">
                                        <li><strong>Ulazna dokumentacija</strong> (od investitora) ide u podfolder
                                            <em>tenderske dokumentacije</em>. Sve verzije se čuvaju —
                                            <em>ne brisati stare verzije</em>, već dodavati nove sa sufiksom verzije.</li>
                                        <li><strong>Unutrašnji radni materijali</strong> (analize, kalkulacije, beleške)
                                            ide u poseban podfolder pripreme.</li>
                                        <li><strong>Pristigle ponude i upiti</strong> idu kroz forme u aplikaciji,
                                            a ne ručno u Drive — aplikacija automatski upisuje u
                                            <code>Tenderi/&lt;tender&gt;/TenderskePonude</code>.</li>
                                        <li>Linkovi koji se šalju iz aplikacije (npr. u upitima za ponudu) automatski
                                            dobijaju permission „Anyone with the link – Viewer”, da ih primaoci mogu
                                            otvoriti bez dodatnog deljenja.</li>
                                    </ul>
                                    <div class="alert alert-warning py-2 mb-0">
                                        Pre prvog tendera se zavodi root folder <em>Tenderi</em>.
                                        Ako neki tender nema Drive folder, javiti administratoru da poveže
                                        <code>google_folder_id</code>.
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- 5) Lista upita i ponuda --}}
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ev-h-upiti">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#ev-c-upiti" aria-expanded="false" aria-controls="ev-c-upiti">
                                    5) Pošalji upite i Lista upita / ponuda
                                </button>
                            </h2>
                            <div id="ev-c-upiti" class="accordion-collapse collapse"
                                 aria-labelledby="ev-h-upiti" data-bs-parent="#tenderEvidencijaAccordion">
                                <div class="accordion-body">
                                    <p class="mb-2">
                                        Sa kartice tendera koriste se dva dugmeta:
                                        <code>Pošalji upite</code> i <code>Lista upita i ponuda</code>.
                                    </p>
                                    <h6 class="mt-2">Pošalji upite</h6>
                                    <ul>
                                        <li>Bira se grupa radova → predlažu se kooperanti iz baze poslovnih partnera.</li>
                                        <li>Dodaju se eventualni dodatni primaoci, predmet i tekst poruke
                                            (potpis se uzima iz korisničkog profila).</li>
                                        <li>Prilozi sa Drive-a se kače kao linkovi i automatski dobijaju
                                            javni „view” pristup.</li>
                                        <li>Slanje ide preko Gmail naloga ulogovanog korisnika
                                            (potreban povezan Gmail u profilu).</li>
                                    </ul>
                                    <h6 class="mt-2">Lista upita i ponuda</h6>
                                    <ul class="mb-0">
                                        <li><code>+ Dodaj ponudu na listu</code> — ručni unos pristigle ponude
                                            (kooperant, grupa/vrsta/pozicija, vrednost, valuta, tip angažovanja,
                                            dokument).</li>
                                        <li><code>+ Novi upit</code> — slanje dodatnog upita pojedinim partnerima.</li>
                                        <li>Filteri: kooperant, kategorija radova, status, tip angažovanja, period.</li>
                                        <li><code>Izmeni</code> tipa angažovanja: Rad / Materijal / Rad i Materijal.</li>
                                        <li><code>Dodaj ponudu</code> u redu: upload novih verzija ili dopuna ponude.</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        {{-- 5b) Mapa: Lista upita vs. Ažuriranje ponuda --}}
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ev-h-mapa">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#ev-c-mapa" aria-expanded="false" aria-controls="ev-c-mapa">
                                    5.1) Gde se šta radi (Lista upita i ponuda · Ažuriranje ponuda)
                                </button>
                            </h2>
                            <div id="ev-c-mapa" class="accordion-collapse collapse"
                                 aria-labelledby="ev-h-mapa" data-bs-parent="#tenderEvidencijaAccordion">
                                <div class="accordion-body">
                                    <p class="mb-2">
                                        Akcije nad ponudama su podeljene između dve strane. Ova mapa pomaže timu
                                        da odmah zna gde da klikne.
                                    </p>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th style="width: 45%">Šta želiš da uradiš</th>
                                                    <th>Strana / dugme</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td>Dodaj pristiglu ponudu kooperanta</td>
                                                    <td><strong>Lista upita i ponuda</strong> →
                                                        <code>+ Dodaj ponudu na listu</code></td>
                                                </tr>
                                                <tr>
                                                    <td>Pošalji upit kooperantima (email)</td>
                                                    <td>kartica tendera → <code>Pošalji upite</code>, ili
                                                        <strong>Lista upita i ponuda</strong> → <code>+ Novi upit</code></td>
                                                </tr>
                                                <tr>
                                                    <td>Izmena grupe / vrste / pozicije radova na ponudi</td>
                                                    <td><strong>Lista upita i ponuda</strong> →
                                                        <code>Dodaj/Izmeni kategorije</code></td>
                                                </tr>
                                                <tr>
                                                    <td>Tip angažovanja (Rad / Materijal / Rad i Materijal)</td>
                                                    <td><strong>Lista upita i ponuda</strong> →
                                                        <code>Izmeni</code> u redu ponude</td>
                                                </tr>
                                                <tr>
                                                    <td>Vrednost ponude · valuta · upload nove verzije fajla</td>
                                                    <td><strong>Lista upita i ponuda</strong> → inline u redu /
                                                        <code>Dodaj ponudu</code></td>
                                                </tr>
                                                <tr>
                                                    <td>„Vraćena na reviziju” (revidovanje)</td>
                                                    <td><strong>Lista upita i ponuda</strong> → toggle u redu
                                                        <span class="text-muted">(vidljivo kad je puštena migracija
                                                        za kolonu <code>revidovanje</code>)</span></td>
                                                </tr>
                                                <tr>
                                                    <td>Brisanje ponude</td>
                                                    <td><strong>Lista upita i ponuda</strong> → ikona / dugme
                                                        <code>Obriši</code></td>
                                                </tr>
                                                <tr>
                                                    <td>Označi ponude koje ulaze u izlaznu ponudu</td>
                                                    <td><strong>Ažuriraj statuse ponuda</strong> →
                                                        <code>Uračunato</code> + <code>Sačuvaj</code></td>
                                                </tr>
                                                <tr>
                                                    <td>Odobri jednu ponudu po grupi radova (1:1)</td>
                                                    <td><strong>Ažuriraj statuse ponuda</strong> →
                                                        <code>Odobrena</code> + <code>Sačuvaj odobrenu ponudu</code></td>
                                                </tr>
                                                <tr>
                                                    <td>Skini odobrenje (vrati u „planirano”)</td>
                                                    <td><strong>Ažuriraj statuse ponuda</strong> → izaberi
                                                        prazno u <code>Odobrena</code> + <code>Sačuvaj</code></td>
                                                </tr>
                                                <tr>
                                                    <td>Dodaj saglasnost uz odobrenu ponudu</td>
                                                    <td><strong>Ažuriraj statuse ponuda</strong> → uz odobreni
                                                        dokument <em>(saglasnost se prikazuje kao posebno dugme)</em></td>
                                                </tr>
                                                <tr>
                                                    <td>Upload analiza po grupi radova</td>
                                                    <td><strong>Ažuriraj statuse ponuda</strong> → po grupi
                                                        <code>Upload analiza</code></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <div class="alert alert-info py-2 mb-0 mt-3">
                                        <strong>Pravilo razdvajanja:</strong>
                                        Sve što se tiče <em>podataka same ponude</em> (kategorije, vrednost, tip,
                                        revizija, dokumenti) radi se na <strong>Listi upita i ponuda</strong>.
                                        Sve što se tiče <em>statusa ponude unutar tendera</em> (uračunato u izlaznu
                                        ponudu, odobrena ponuda po grupi, saglasnost) radi se na
                                        <strong>Ažuriraj statuse ponuda</strong>.
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- 6) Ažuriranje ponuda --}}
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ev-h-azur">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#ev-c-azur" aria-expanded="false" aria-controls="ev-c-azur">
                                    6) Ažuriranje statusa ponuda i analiza po grupama radova
                                </button>
                            </h2>
                            <div id="ev-c-azur" class="accordion-collapse collapse"
                                 aria-labelledby="ev-h-azur" data-bs-parent="#tenderEvidencijaAccordion">
                                <div class="accordion-body">
                                    <p class="mb-2">
                                        Strana <em>Ažuriraj statuse ponuda</em> (analiza ponuda) služi da se pristigle
                                        ponude obrade i pripreme za izlaznu ponudu investitoru.
                                    </p>
                                    <ul>
                                        <li><code>Upload analiza</code> — prilaganje analiza po grupi radova.</li>
                                        <li><code>Dodaj/Izmeni kategorije</code> — dovezivanje ponuda na tačne
                                            grupe / vrste / pozicije radova.</li>
                                        <li><code>Uračunato</code> — označiti ponude koje ulaze u izlaznu ponudu.</li>
                                        <li><code>Odobrena</code> — izabrati 1 odobreni dokument po grupi radova
                                            (postaje osnov za ugovor podizvođača kasnije).</li>
                                        <li><code>Sačuvaj odobrenu ponudu</code> — fiksira odobrenje za grupu i prebacuje
                                            stavku u plan ugovaranja kada se tender prevede u projekat.</li>
                                    </ul>
                                    <div class="alert alert-info py-2 mb-3">
                                        Veza je <strong>1:1</strong> — jedna odobrena ponuda može da bude vezana samo za
                                        jedan ugovor podizvođača; aplikacija će sprečiti dvostruko vezivanje.
                                    </div>
                                    @include('uputstvo.partials.slika-instrukcija', [
                                        'filename' => 'proces-ponuda-referent-evidencija.png',
                                        'alt' => 'Evidencija referenta: saglasnosti, revizija, odustajanje i anotacija na analizi ponuda',
                                        'caption' => 'Ulaz sa liste projekata → Ažuriraj statuse ponuda. Brojevi na slici:',
                                        'legend' => [
                                            'Tip angažovanja (Rad / Materijal / Rad i materijal)',
                                            'Vraćeno na reviziju',
                                            'Odustali',
                                            'Kategorije radova',
                                            'Uračunato (ulazi u izlaznu ponudu)',
                                            'Fajl ponude',
                                            'Odobrena',
                                            'Anotiraj dokument',
                                        ],
                                    ])
                                </div>
                            </div>
                        </div>

                        {{-- 7) Statusi tendera --}}
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ev-h-status">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#ev-c-status" aria-expanded="false" aria-controls="ev-c-status">
                                    7) Statusi tendera — kada koji koristiti
                                </button>
                            </h2>
                            <div id="ev-c-status" class="accordion-collapse collapse"
                                 aria-labelledby="ev-h-status" data-bs-parent="#tenderEvidencijaAccordion">
                                <div class="accordion-body">
                                    <p class="mb-2">
                                        Filter <em>Status</em> u gornjem desnom uglu liste tendera koristi sledeće vrednosti:
                                    </p>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th style="width: 20%">Status</th>
                                                    <th>Značenje / kada se postavlja</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td><span class="badge bg-primary">Aktivan</span></td>
                                                    <td>Tender je u radu — tim sastavlja ponudu, prikupljaju se ponude
                                                        kooperanata i šalju upiti.</td>
                                                </tr>
                                                <tr>
                                                    <td><span class="badge bg-secondary">Odustali</span></td>
                                                    <td>Doneta interna odluka da se ne ulazi u tender (poslovni razlozi,
                                                        kapacitet, profil posla i sl.).</td>
                                                </tr>
                                                <tr>
                                                    <td><span class="badge bg-success">Dobijen</span></td>
                                                    <td>Investitor je dodelio posao. Sledi prevođenje u aktivni projekat.</td>
                                                </tr>
                                                <tr>
                                                    <td><span class="badge bg-danger">Odbijen</span></td>
                                                    <td>Investitor je odbio ponudu / izabrao drugog izvođača.</td>
                                                </tr>
                                                <tr>
                                                    <td><span class="badge bg-warning text-dark">Otkazan</span></td>
                                                    <td>Investitor je u potpunosti otkazao tender.</td>
                                                </tr>
                                                <tr>
                                                    <td><span class="badge bg-dark">Zamrznut</span></td>
                                                    <td>Tender je trenutno na pauzi (čeka se odluka, izmena dokumentacije,
                                                        novi rok). Ne briše se — vraća se u <em>Aktivan</em> kad se nastavi.</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- 8) Prevođenje u projekat --}}
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ev-h-projekat">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#ev-c-projekat" aria-expanded="false" aria-controls="ev-c-projekat">
                                    8) Prevođenje tendera u aktivni projekat
                                </button>
                            </h2>
                            <div id="ev-c-projekat" class="accordion-collapse collapse"
                                 aria-labelledby="ev-h-projekat" data-bs-parent="#tenderEvidencijaAccordion">
                                <div class="accordion-body">
                                    <ol class="mb-2">
                                        <li>Promeniti status tendera u <strong>Dobijen</strong>.</li>
                                        <li>Klik na <code>Dodaj na listu aktivnih projekata</code> na kartici tendera.</li>
                                        <li>Upisati <strong>zavodni broj</strong> projekta (interni broj kompanije).
                                            Posle ovog koraka tender više ne prikazuje dugme za dodavanje;
                                            umesto toga ima link <code>Pogledaj na listi aktivnih projekata</code>.</li>
                                        <li>Sva polja tendera (investitor, projektant, vrsta, prioritet, tip objekta,
                                            adresa) automatski se kopiraju u novi projekat.</li>
                                    </ol>
                                    <div class="alert alert-secondary py-2 mb-0 small">
                                        Posle prevođenja, dalji rad ide kroz module:
                                        <em>Plan ugovaranja</em>, <em>Ažuriranje ugovaranja</em>,
                                        <em>Komunikacija</em> i <em>Dinamika izvođenja</em>.
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- 9) Najčešće greške --}}
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ev-h-greske">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#ev-c-greske" aria-expanded="false" aria-controls="ev-c-greske">
                                    9) Najčešće greške i preporuke
                                </button>
                            </h2>
                            <div id="ev-c-greske" class="accordion-collapse collapse"
                                 aria-labelledby="ev-h-greske" data-bs-parent="#tenderEvidencijaAccordion">
                                <div class="accordion-body">
                                    <ul class="mb-0">
                                        <li><strong>Nedosledni nazivi tendera</strong> — dogovoriti šablon
                                            (npr. „Investitor — Lokacija — Kratak opis”) i držati se njega.</li>
                                        <li><strong>Investitor unet samo kao tekst</strong> — uvek prvo zavesti
                                            poslovnog partnera; tako se podaci kasnije koriste i u ugovorima.</li>
                                        <li><strong>Pristigle ponude se kače u Drive ručno</strong> — uvek koristiti
                                            forme u aplikaciji (Lista upita i ponuda / Ažuriranje ponuda),
                                            inače se ne vide u listi.</li>
                                        <li><strong>Više „odobrenih” po grupi</strong> — odobrava se samo jedna
                                            (1:1 sa ugovorom). Ostale ostaju u istoriji ponuda.</li>
                                        <li><strong>Tim nije popunjen</strong> — bez tima ne radi matrica komunikacije
                                            kasnije na projektu; uvek dodeliti TP, Nabavku, i Koordinatora projekta.</li>
                                        <li><strong>Nije postavljen rok</strong> — bez roka tender ne ulazi u
                                            podsetnike i može da promakne.</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="alert alert-light border mt-4 mb-0">
                        Više detalja o samom tenderskom procesu (rad sa ponudama i analiza) postoji u uputstvu
                        <a href="{{ route('uputstvo.tenderski-proces') }}">Tenderski proces</a>.
                        Za kasnije faze pogledati <a href="{{ route('uputstvo.plan-ugovaranja') }}">Plan ugovaranja</a> i
                        <a href="{{ route('uputstvo.organizacija-dokumentacije') }}">Organizaciju dokumentacije</a>.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .uputstvo-tender h6 { color: #495057; }
    .uputstvo-tender code { background: #f8f9fa; padding: 1px 4px; border-radius: 3px; }
    @media print {
        .accordion-collapse { display: block !important; height: auto !important; }
        .accordion-button::after { display: none !important; }
        .btn, button { display: none !important; }
    }
</style>
@endsection
