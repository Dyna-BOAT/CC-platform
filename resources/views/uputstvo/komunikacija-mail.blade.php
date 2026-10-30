@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                <h1 class="h3 text-dark mb-0">
                    <i class="bi bi-envelope"></i> Uputstvo: Komunikacija (mail)
                </h1>
                <div class="d-flex gap-2">
                    <a href="{{ route('uputstvo.index') }}" class="btn btn-sm btn-outline-secondary">Sva uputstva</a>
                    <a href="{{ route('dashboard') }}" class="btn btn-sm btn-secondary">Nazad</a>
                </div>
            </div>

            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-info text-white">
                    <h4 class="mb-0">1. Šta je stranica „Komunikacija (mail)”?</h4>
                </div>
                <div class="card-body">
                    <p class="lead mb-3">Na projektu, ova stranica služi za slanje e-mailova osobama koje su unete u <strong>matricu komunikacije</strong> i za vođenje evidencije poruka u listama (RFI, RFC, MS, MTS, TRM, obaveštenja, dopisi, TD, dopunske ponude).</p>
                    <ul class="mb-0">
                        <li><strong>Primaoci i CC biraju se isključivo iz matrice komunikacije za taj projekat.</strong>
                            Pretraga je po <strong>imenu</strong> ili <strong>ulozi na projektu</strong>.</li>
                        <li>Slanje ide preko Gmail naloga korisnika koji je povezan u profilu (refresh token).</li>
                        <li>Možete dodati lokalne priloge i/ili linkove na dokumenta iz Google Drive foldera projekta.</li>
                        <li>Na samoj stranici komunikacije uvek je dostupno dugme <strong>Uputstvo</strong> koje vodi na ovu stranicu.</li>
                    </ul>
                </div>
            </div>

            <div class="card mb-4 shadow-sm border-primary">
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0">2. Prosleđivanje sa dinamike izvođenja</h4>
                </div>
                <div class="card-body">
                    <h5 class="h6 text-secondary">2.1 Dugme „Upit” (po redu)</h5>
                    <p>Dugme <strong>Upit</strong> u koloni akcija otvara stranicu komunikacije sa pred popunjenim predmetom i tekstom. Ako u <strong>prvoj koloni</strong> tabele ima označenih stavki (checkbox), u mail se prosleđuju <strong>sve označene</strong> stavke — nije bitno na kom redu kliknete „Upit”. Ako <strong>ništa nije označeno</strong>, u poruku ide samo stavka onog reda na kome ste kliknuli „Upit”. U formi se prikazuje sklopivi blok <strong>Veza sa stavkama dinamike</strong>.</p>
                    <div class="alert alert-info py-2">
                        <strong>Veza sa dinamikom nije obavezna.</strong> Predmet i tekst možete koristiti i menjati nezavisno od stavki.
                        Samo čekirane stavke upisuju se u evidenciju poruke (<code>meta.dinamika_ids</code>); ako nijedna nije
                        čekirana, email se normalno šalje bez veze sa dinamikom.
                    </div>

                    <h5 class="h6 text-secondary mt-4">2.2 Više stavki — dugme „Mail (izabrane)”</h5>
                    <ol>
                        <li>U prvoj koloni označite stavke.</li>
                        <li>Kliknite <strong>Mail (izabrane)</strong> (pored „Preuzmi Excel”) — mora biti bar jedna oznaka.</li>
                        <li>Isto ponašanje kao kod „Upit” kada su stavke već označene; dugme je zgodno kada ne želite da tražite „Upit” po redu.</li>
                        <li>U bloku veze na stranici maila možete skinuti neku stavku ako je ne želite u evidenciji te poruke.</li>
                    </ol>
                    <h5 class="h6 text-secondary mt-4">2.3 Parametri u URL-u (bookmark, link iz drugog modula)</h5>
                    <p>Sistem učitava stavke dinamike za vezu i predmet/telo poruke na osnovu ID-jeva u upitu. Sve navedene stavke moraju pripadati <strong>istom projektu</strong> kao stranica komunikacije.</p>
                    <ul class="mb-2">
                        <li><code>dinamika_ids</code> — jedan string sa ID-jevima odvojenim zarezom, tačkom-zarezom ili razmakom, npr. <code>?dinamika_ids=12,34,56</code>. Isti ključ može i kao niz u query-ju (<code>dinamika_ids[]=12&amp;dinamika_ids[]=34</code>); parsiranje podržava i ugnježđene nizove da se ne izgube vrednosti.</li>
                        <li><code>dinamika_id</code> — jedan ID (dodaje se uz ostale iz <code>dinamika_ids</code>, ako su oba prisutna).</li>
                    </ul>
                    <p class="text-muted small mb-0">Ako otvorite stranicu bez ovih parametara, a zatim iz Dinamike kliknete „Upit” ili „Mail (izabrane)”, ID-jevi se i dalje prosleđuju kroz formu pri slanju.</p>
                </div>
            </div>

            <div class="card mb-4 shadow-sm border-warning">
                <div class="card-header bg-warning text-dark">
                    <h4 class="mb-0">3. Dopunske ponude (poseban režim)</h4>
                </div>
                <div class="card-body">
                    <p>Na <a href="{{ route('uputstvo.import-dinamike') }}">Dinamici izvođenja</a>, stavka može biti označena kao <strong>Dopunska ponuda</strong> (bedž sa zvezdicama u tabeli i u povezanim prikazima). Uz odgovarajuću ulogu, u koloni akcija postoji dugme <strong>Ponuda investitoru</strong> — otvara Komunikaciju sa <code>dopunska_ponuda=1</code> i opciono unapred označenom stavkom (<code>dinamika_ids[]</code> ili CSV kao u tački 2.3).</p>
                    <ul class="mb-2">
                        <li>Prikazuje se poseban upozoravajući blok i tabela <strong>svih</strong> dopunskih stavki dinamike na projektu; čekiranjem birate koje stavke idu uz <em>ovu</em> poruku.</li>
                        <li>Predmet i tekst poruke bivaju pred popunjeni za slanje investitoru; slobodno ih izmenite pre slanja.</li>
                        <li>Pri slanju se u meta polju evidentira da je reč o dopunskoj ponudi, a poruka se upisuje i u listu <strong>Dopunske ponude</strong> (čekiranje liste „Dopunske ponude” u formi je u tom režimu predviđeno automatski).</li>
                        <li>U tabelama na ovoj stranici dopunske stavke imaju isti vizuelni bedž kao u Dinamici radi brzog prepoznavanja.</li>
                    </ul>
                    <p class="mb-0 text-muted small">Ako na projektu nema nijedne stavke sa oznakom „Dopunska ponuda”, u režimu dopunske ponude videće se uputstvo da prvo označite stavke u Dinamici.</p>
                </div>
            </div>

            <div class="card mb-4 shadow-sm border-success">
                <div class="card-header bg-success text-white">
                    <h4 class="mb-0">4. Primaoci: pretraga matrice i „Uključi u slanje”</h4>
                </div>
                <div class="card-body">
                    <p>
                        <strong>Primaoci i CC biraju se iz matrice komunikacije</strong> za taj projekat
                        (dugme <strong>Matrica</strong> vodi na uređivanje te liste).
                        Pored toga možete <strong>ručno dodati</strong> To/CC email adrese van matrice
                        (sekcija <em>Ručni primaoci</em> ispod liste matrice).
                    </p>
                    <ul class="mb-2">
                        <li>Polje <strong>Pretraga</strong> je po <strong>imenu</strong> ili <strong>ulozi na projektu</strong>
                            (neosetljivo na velika/mala slova). Kucajte npr. ime osobe ili ulogu (koordinator, investitor…).</li>
                        <li>Kada je pretraga <strong>upisana</strong>, kartice primalaca prelaze u naglašen prikaz (žuti okvir) radi lakšeg skeniranja rezultata.</li>
                        <li>Pojavljuje se opcija <strong>Uključi u slanje</strong>: ako je isključite za osobu, njena polja To/CC se onemogućavaju i ta osoba ne ulazi u poruku, iako je i dalje vidljiva u filtriranom prikazu.</li>
                        <li>Za slanje mora biti označen najmanje jedan primalac pod <strong>To</strong>. Samo označen <strong>CC</strong> nije dovoljan.</li>
                        <li>Možete označiti više <strong>To</strong> i <strong>CC</strong> primalaca. Izbor ostaje sačuvan i kada pretražujete ili filtrirate matricu.</li>
                        <li>Ako niko ne odgovara filteru, prikazuje se poruka da nema pogodaka.</li>
                    </ul>
                    <p class="mb-0 small text-muted">Bez validne e-mail adrese u matrici, osoba ne može primiti poruku (Gmail šalje samo na izabrane To/CC sa adresom).</p>
                </div>
            </div>

            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-light">
                    <h4 class="mb-0">5. Forma nove poruke: predmet, liste, prilozi</h4>
                </div>
                <div class="card-body">
                    <ul class="mb-2">
                        <li><strong>Veza sa stavkama dinamike izvođenja</strong> (van režima dopunske ponude) — kada ste došli sa Dinamike ili ručno označili stavke, ovde možete skinuti pojedinačne čekbokseve ako ne želite da neka stavka bude u evidenciji te poruke. Ako <strong>skinite sve</strong> oznake, poruka se i dalje šalje, ali zapis u evidenciji <strong>neće</strong> sadržati ID-jeve dinamike.</li>
                        <li><strong>Evidencija (lista)</strong> — čekiranjem birate u koje interne liste (RFI, RFC, MS, MTS, TRM, Obaveštenja, Dopisi, TD, Dopunske ponude) se upisuje poslata poruka. Ako <strong>ništa</strong> ne označite, sistem podrazumevano upisuje u <strong>RFI</strong>.</li>
                        <li><strong>MS — grupa radova</strong> — kada čekirate listu <strong>MS</strong> (Podnesci materijala), pojaviće se padajuća lista za izbor grupe radova: <strong>AG / TS / EE / TT / VIK</strong>. Ovaj izbor je obavezan za MS i koristi se za automatsko generisanje sekcije <strong>STATUS NABAVKE MATERIJALA</strong> u pripremljenom nedeljnom/dvonedeljnom izveštaju (DI.OB.49).</li>
                        <li><strong>Status</strong> i <strong>Podsetnik (datum)</strong> — inicijalno stanje poruke i opcioni datum za kasniji podsetnik (ako je funkcionalnost aktivna u bazi).</li>
                        <li><strong>Prilozi</strong> — lokalni fajlovi (maks. <strong>20 MB</strong> po fajlu, ukupno do 20 MB)
                            i/ili izbor sa <strong>Google Drive</strong> foldera projekta:
                            <code>Dodaj sa Drive</code> → označite fajlove → <code>Dodaj u poruku</code>
                            (linkovi idu u tekst <em>pre potpisa</em>).</li>
                        <li><strong>Čuvanje lokalnog priloga na Drive</strong> — pri dodavanju fajla sa računara
                            možete ga <strong>odmah sačuvati na Drive dokumentaciju projekta</strong> za ponovnu upotrebu.
                            Kliknite <code>Izaberi folder</code>: otvara se dijalog <strong>Folder za čuvanje priloga</strong>
                            (nivoi foldera, putanja, po potrebi <code>Kreiraj folder</code>, pa <code>Koristi ovaj folder</code>).
                            Pri slanju fajl ide u taj folder. Sledeći put ga dodajete preko <code>Dodaj sa Drive</code>,
                            bez ponovnog upload-a sa računara.
                            Ako folder ne izaberete, koristi se struktura komunikacije po listi evidencije
                            (<code>2.0 Komunikacija / …</code>).</li>
                    </ul>
                    <div class="alert alert-success py-2 mb-3">
                        <strong>Više primalaca ne pravi više kopija priloga.</strong> Lokalni prilog se pri slanju prvo
                        sačuva jednom na Drive, a zatim se ista datoteka šalje svim označenim <strong>To</strong> primaocima.
                        Ako Drive čuvanje ne uspe, nakon slanja prikazuje se upozorenje sa nazivom fajla i razlogom greške.
                    </div>
                    <p class="mb-3">Slanje obavlja Gmail nalog korisnika koji je povezan u profilu (OAuth); bez povezanog naloga slanje nije moguće.</p>
                    @php
                        $prilogShotCandidates = [
                            'uputstvo/prilozi-maila/cuvanje-priloga-na-drive-projekta.png',
                            'uputstvo/prilozi-maila/cuvanje priloga na drive projekta.png',
                            'uputstvo/zapisnik-sastanka/cuvanje priloga na drive projekta.png',
                        ];
                        $prilogShotPath = null;
                        foreach ($prilogShotCandidates as $candidate) {
                            if (file_exists(public_path($candidate))) {
                                $prilogShotPath = $candidate;
                                break;
                            }
                        }
                    @endphp
                    @if($prilogShotPath)
                        <figure class="mb-0">
                            <img src="{{ asset($prilogShotPath) }}"
                                 alt="Dijalog Folder za čuvanje priloga: izbor Drive foldera projekta za lokalne priloge"
                                 class="img-fluid rounded border shadow-sm"
                                 style="max-width: 100%;">
                            <figcaption class="text-muted small mt-2 mb-0">
                                Dijalog <strong>Folder za čuvanje priloga</strong>: lokalni prilog se arhivira na Drive
                                izabranog projekta i kasnije se može ponovo dodati u poruku preko <code>Dodaj sa Drive</code>.
                            </figcaption>
                        </figure>
                    @else
                        <div class="alert alert-secondary border small mb-0">
                            Snimak dijaloga stavite u
                            <code>public/uputstvo/prilozi-maila/cuvanje-priloga-na-drive-projekta.png</code>
                            (ili isto ime sa razmacima).
                        </div>
                    @endif
                </div>
            </div>

            <div class="card mb-4 shadow-sm border-secondary">
                <div class="card-header bg-secondary text-white">
                    <h4 class="mb-0">5b. Ručni unos u evidenciju (bez slanja)</h4>
                </div>
                <div class="card-body">
                    <p class="mb-2">Ako je komunikacija urađena van portala (telefon, sastanak, spoljni mail), možete je <strong>ručno upisati</strong> u liste evidencije bez Gmail slanja.</p>
                    <ul class="mb-0">
                        <li>Za <strong>svaku stavku</strong> unesite email, opciono ime i poziciju, zatim predmet, status i listu (RFI/RFC/…).</li>
                        <li>Dugme <strong>Sačuvaj u evidenciju</strong> kreira redove u izabranim listama; u istoriji se vode kao ručni unos.</li>
                    </ul>
                </div>
            </div>

            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-light">
                    <h4 class="mb-0">6. Istorija: tabovi, status, prilozi</h4>
                </div>
                <div class="card-body">
                    <p>Ispod forme nalaze se tabovi po tipu liste (RFI, RFC, …). U svakom redu istorije možete promeniti <strong>status</strong> (Poslato / U toku / Potvrđeno), podesiti <strong>podsetnik</strong> i pregledati skraćeni tekst poruke, primaoce i priloge. Kod priloga u istoriji mogu se razlikovati oznake tipa dokumenta (npr. pitanje / odgovor / izveštaj), gde je to unešeno pri arhiviranju.</p>
                </div>
            </div>

            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-light">
                    <h4 class="mb-0">7. Pristup i matrica</h4>
                </div>
                <div class="card-body">
                    <p>Komunikacija (mail) je dostupna korisnicima koji su na matrici komunikacije za projekat (ili administratorima / rukovodiocima prema pravilima sistema). Ako nemate pristup, potrebno je da vas neko sa ovlašćenjem doda u <strong>matricu komunikacije</strong> tog projekta.</p>
                    <p class="mb-0">Povezana uputstva: <a href="{{ route('uputstvo.import-dinamike') }}">Import dinamike</a>, <a href="{{ route('uputstvo.obavestenja') }}">Obaveštenja</a>, <a href="{{ route('uputstvo.organizacija-dokumentacije') }}">Organizacija dokumentacije</a> (folder 2.0 Komunikacija).</p>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
