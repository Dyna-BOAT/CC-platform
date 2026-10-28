@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="row justify-content-center">
        <div class="col-lg-11 col-xl-10">
            <div class="card shadow-sm">
                <div class="card-header bg-info text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h4 class="mb-0"><i class="bi bi-search"></i> Uputstvo: Praćenje ponuda i saglasnosti</h4>
                    <div class="d-flex gap-2 flex-wrap">
                        <a href="{{ route('saglasnosti.ponude.index') }}" class="btn btn-sm btn-light">Strana za direktore</a>
                        <a href="{{ route('projects.index') }}" class="btn btn-sm btn-light">Lista projekata</a>
                        <a href="{{ route('uputstvo.index') }}" class="btn btn-sm btn-light">← Sva uputstva</a>
                    </div>
                </div>
                <div class="card-body">
                    <p class="lead mb-3">
                        Praćenje ponuda i saglasnosti je <strong>podeljeno na dva toka</strong>:
                        <strong>referenti</strong> rade po projektu (analiza),
                        a <strong>direktori / lica koja odobravaju</strong> imaju zasebnu stranu za pregled
                        svih pristiglih dokumenata.
                        Na obe strane važi isto pravilo: <strong>obrada ide po fajlu</strong>.
                    </p>

                    <div class="table-responsive mb-4">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th></th>
                                    <th>Referenti</th>
                                    <th>Direktori / lica koja odobravaju</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="fw-semibold">Strana</td>
                                    <td>
                                        <strong>Analiza ponuda</strong> (saglasnosti po projektu)<br>
                                        <code>/analiza-ponuda/{tender}</code>
                                    </td>
                                    <td>
                                        <strong>Saglasnosti na ponude</strong><br>
                                        <a href="{{ route('saglasnosti.ponude.index') }}">/saglasnosti-na-ponude</a>
                                        (kontrolni panel)
                                    </td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold">Kako se vidi ponuda</td>
                                    <td>Jedan red = partner / ponuda. Fajlovi su u koloni <em>Fajlovi</em>.</td>
                                    <td>Jedan red = <strong>jedan dokument</strong>. Više fajlova iste ponude = više redova.</td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold">Ko koristi</td>
                                    <td>Referent tehničke pripreme, referent nabavke, rukovodilac TP, koordinator…</td>
                                    <td>Direktor, izvršni / tehnički / zamenik, finansijski direktor, admin</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    {{-- GLAVNO PRAVILO --}}
                    <div class="border rounded-3 p-3 p-md-4 mb-4" style="background:#f6fafc;border-color:#d5e4ee!important;">
                        <h2 class="h5 fw-bold mb-3"><i class="bi bi-file-earmark-check me-2"></i>Obrada dokumenata ponude — po fajlu</h2>
                        <p class="mb-3">
                            Jedan partner može da pošalje <strong>jedan ili više fajlova</strong> (PDF, Excel, slika…).
                            Svaki fajl je poseban dokument ponude. Saglasnost, napomena, odobrenje i anotacija
                            <strong>nikad ne važe „za celu ponudu odjednom”</strong> — rade se za <strong>taj fajl</strong>.
                        </p>

                        <h3 class="h6 fw-semibold text-secondary">1) Više fajlova — da li je višak?</h3>
                        <ul class="mb-3">
                            <li>Ako je neki fajl slučajno dodat, dupliran ili nije ponuda
                                (npr. propratni mail, stara verzija) — <strong>obrišite ga</strong>.
                                Dugme <code>Obriši</code> postoji samo dok ima više dokumenata.
                                Poslednji fajl se ne briše ovde: briše se cela stavka sa liste upita.</li>
                            <li>Ako su svi fajlovi potrebni (npr. predmer, rekapitulacija, prateći obrazac) —
                                <strong>nemojte brisati</strong>. Svaki se dalje obrađuje posebno.</li>
                        </ul>

                        <h3 class="h6 fw-semibold text-secondary">2) Šta je po fajlu, a šta za celu ponudu</h3>
                        <div class="table-responsive mb-3">
                            <table class="table table-sm table-bordered align-middle mb-0 bg-white">
                                <thead class="table-light">
                                    <tr>
                                        <th>Po fajlu</th>
                                        <th>Za celu ponudu (sve fajlove tog partnera)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td>
                                            Saglasnost (upload ili potpis)<br>
                                            Napomena i status obrade (saglasan / revizija / odbija)<br>
                                            Odobrenje (<em>Odobrena</em>, ko je odobrio)<br>
                                            Anotacija, revizija dokumenta, odbijanje tog fajla<br>
                                            Uračunato, <em>Nastavi obradu</em>
                                        </td>
                                        <td>
                                            Vraćeno na reviziju (komentar)<br>
                                            Odustali (partner odustao)<br>
                                            Vrednost, tip angažovanja, kategorije radova
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p class="small text-muted mb-0">
                            Odbijanje jednog fajla <strong>ne odbija ostale</strong> na istoj ponudi.
                            Revidovanje i odustajanje označavaju celu ponudu — na strani za direktore
                            stoji oznaka <em>Revidovanje (cela ponuda)</em> kada ima više dokumenata.
                        </p>
                    </div>

                    <div class="accordion" id="pracenjePonudaAccordion">

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="pp-h-tok">
                                <button class="accordion-button" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#pp-c-tok" aria-expanded="true" aria-controls="pp-c-tok">
                                    Redosled obrade jednog dokumenta
                                </button>
                            </h2>
                            <div id="pp-c-tok" class="accordion-collapse collapse show"
                                 aria-labelledby="pp-h-tok" data-bs-parent="#pracenjePonudaAccordion">
                                <div class="accordion-body">
                                    <ol class="mb-3">
                                        <li><strong>Dokument stigne</strong> — referent ga doda na listu upita
                                            (upload ili Gmail prilog). Ako stigne više priloga, ostavite samo one koji su ponuda;
                                            višak obrišite.</li>
                                        <li><strong>Pregled</strong> — otvorite fajl. Na strani za direktore svako ko obrađuje
                                            ostavlja <em>svoju napomenu i status</em> (saglasan / za reviziju / odbija).
                                            Potpis još uvek ne ide.</li>
                                        <li><strong>Odluka na tom fajlu</strong>
                                            <ul class="mt-1 mb-1">
                                                <li>Saglasnost — upload gotovog fajla (analiza) ili anotacija / potpis.</li>
                                                <li>Revizija — vraća se partneru; na fajlu ostaje dokument za reviziju.</li>
                                                <li>Odbijanje — samo taj fajl. Ostali dokumenti iste ponude ostaju u obradi.</li>
                                            </ul>
                                        </li>
                                        <li><strong>Potpis tek na kraju</strong> — kad su napomene unete:
                                            <code>Potpiši saglasnost</code> / reviziju / odbijenu.
                                            Ako saglasnost već postoji: <code>Nastavi saglasnost</code> (sledeći potpis na istom fajlu).</li>
                                        <li><strong>Odobrenje</strong> — kućica <em>Odobrena</em> na tom dokumentu,
                                            izbor ko odobrava, pa na analizi <code>Sačuvaj odobrenu ponudu</code>.</li>
                                        <li><strong>Nastavi obradu</strong> (referent, posle odobrenja) — Excel stavke
                                            <strong>tog dokumenta</strong> vežu se na šifarnik (grupa, vrsta, pozicija, podpozicija).
                                            Pretraga po šifri/nazivu, predlog kategorije kao na importu predmera.
                                            POZ i šifra se čuvaju odvojeno radi uparivanja sa predmerom.</li>
                                    </ol>
                                    <div class="alert alert-light border mb-0 small">
                                        Ako ista ponuda ima tri fajla, ovaj tok se ponovi <strong>tri puta</strong> —
                                        jednom za svaki dokument. Ne čeka se da svi fajlovi budu u istom statusu.
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- REFERENTI --}}
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="pp-h-ref-ulaz">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#pp-c-ref-ulaz" aria-expanded="false" aria-controls="pp-c-ref-ulaz">
                                    A) Referenti — analiza po projektu
                                </button>
                            </h2>
                            <div id="pp-c-ref-ulaz" class="accordion-collapse collapse"
                                 aria-labelledby="pp-h-ref-ulaz" data-bs-parent="#pracenjePonudaAccordion">
                                <div class="accordion-body">
                                    <p class="mb-2">Ulaz:</p>
                                    <ol class="mb-3">
                                        <li>Otvorite <a href="{{ route('projects.index') }}">listu projekata</a>.</li>
                                        <li>Na projektu kliknite <code>Saglasnosti na ponude</code>
                                            — otvara se analiza tog tendera (<code>/analiza-ponuda/…</code>).</li>
                                        <li>Isti ekran je i sa <code>Lista upita za ponudu</code> → gore desno
                                            <code>Saglasnosti na ponude</code>.</li>
                                    </ol>
                                    <p class="mb-3">
                                        Ponude su grupisane po <strong>grupi radova</strong>.
                                        Filterom birate grupu ili <em>Nema kategorije</em>, pa <code>Filtriraj</code>.
                                    </p>
                                    <p class="mb-2">U koloni <strong>Fajlovi</strong>, uz svaki dokument:</p>
                                    <p class="mb-3">
                                        Poređenje predmera i Excel ponuda (FI, formula, izbor cene, pretraga, digitron, kopiranje ćelija)
                                        opisano je posebno:
                                        <a href="{{ route('uputstvo.analiza-ponuda-poredjenje') }}">Analiza ponuda — poređenje Excela</a>.
                                    </p>
                                    <ol class="mb-3">
                                        <li><strong>Upload saglasnosti</strong> — gotov fajl saglasnosti uz taj dokument.
                                            Kad postoji, umesto dugmeta je link <code>Saglasnost</code>.</li>
                                        <li><strong>Odobrena</strong> — kućica na tom fajlu. Prozor
                                            <em>Ko odobrava ponudu</em>: izaberite lice i potvrdite.</li>
                                        <li><strong>Uračunato</strong> — ovaj fajl ulazi u izlaznu ponudu ka investitoru.</li>
                                        <li><code>Anotiraj dokument</code> / <code>Nastavi saglasnost</code> — beleške i potpis na PDF/slici;
                                            Excel/tekst se kopira na Drive za izmenu.</li>
                                        <li><code>Obriši</code> — samo ako ima više dokumenata (višak). Vidi vlasnik unosa, ko je postavio fajl, ili admin.</li>
                                        <li><code>Nastavi obradu</code> / <code>Obrada</code> — posle odobrenja, veza
                                            <strong>svakog Excel fajla</strong> po stavci sa šifarnikom
                                            (grupa → vrsta → pozicija → podpozicija). POZ i šifra ostaju odvojena polja
                                            da se predmer lakše upari sa odobrenom ponudom. Stavke ostaju u MySQL tabelama
                                            predmera, ne u posebnoj bazi.</li>
                                    </ol>
                                    <p class="mb-2">Jednom za celog partnera (levo u redu):</p>
                                    <ul class="mb-3">
                                        <li><strong>Vraćeno na reviziju</strong> — sa komentarom.</li>
                                        <li><strong>Odustali</strong> — partner odustao (uz komentar, ako imate pravo).</li>
                                        <li>Vrednost i tip angažovanja (Rad / Materijal / Rad i materijal).</li>
                                        <li>Kategorije radova, <code>Upload analiza</code> za grupu.</li>
                                    </ul>
                                    <p class="mb-3">
                                        Na dnu tabele grupe: <code>Sačuvaj odobrenu ponudu</code>.
                                        Na dokumentu ostaje <em>Odobrio: ime · datum</em>.
                                    </p>
                                    <div class="alert alert-light border mb-3 small">
                                        Referent sme da čekira <em>Odobrena</em> na dokumentima koje je sam uneo / vezane liste,
                                        i da u popup-u navede <strong>ko je odobrio</strong>.
                                        Direktori i rukovodioci TP mogu da odobravaju sve dokumente.
                                    </div>
                                    @include('uputstvo.partials.slika-instrukcija', [
                                        'filename' => 'proces-ponuda-referent-evidencija.png',
                                        'alt' => 'Evidencija referenta: saglasnosti, revizija, odustajanje i anotacija na analizi ponuda',
                                        'caption' => 'Strana referenta (analiza ponuda po projektu). Brojevi na slici:',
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

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="pp-h-ref-lista">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#pp-c-ref-lista" aria-expanded="false" aria-controls="pp-c-ref-lista">
                                    A) Referenti — lista upita (email i dokumenti)
                                </button>
                            </h2>
                            <div id="pp-c-ref-lista" class="accordion-collapse collapse"
                                 aria-labelledby="pp-h-ref-lista" data-bs-parent="#pracenjePonudaAccordion">
                                <div class="accordion-body">
                                    <p>
                                        <code>Lista upita za ponudu</code> služi za slanje upita, status emaila
                                        i dodavanje fajlova kad ponuda stigne. Nije zamena za analizu saglasnosti.
                                    </p>
                                    <ul class="mb-3">
                                        <li><code>Dodaj ponudu</code> — upload jednog ili više dokumenata i vrednosti.</li>
                                        <li><code>Vidi dokumente</code> — pregled fajlova, izmena, i
                                            <strong>brisanje viška</strong> (ostaje bar jedan dokument).</li>
                                        <li><code>Izmeni</code> — evidencija na listi (odbijena / finalna / razlog).</li>
                                        <li><code>Prikaži odgovore</code> — Gmail inbox korisnika koji je poslao upit.
                                            Dugme vide taj korisnik i administrator.
                                            Dostupno za uspešno i delimično poslate email upite.</li>
                                        <li><code>Unesi odgovor</code> — ručni tekst kada upit nije slat iz aplikacije,
                                            nego je dodat na listu preko forme. Može se uneti odmah na formi ili kasnije na listi.</li>
                                        <li><code>Prosledi na obradu</code> — obaveštenje referentu tehničke pripreme
                                            sa linkom koji otvara taj odgovor na listi upita.</li>
                                        <li>Na prosleđenom zahtevu referent unosi <strong>prilagođenu ponudu</strong>
                                            i bira <code>Prosledi na saglasnost investitoru</code>.</li>
                                        <li>Investitor na istom zahtevu ostavlja <strong>Saglasnost</strong> ili <strong>Komentar</strong>.</li>
                                        <li>Posle saglasnosti, <code>Potraži ponudu iz nabavke</code> šalje obaveštenje referentu nabavke.</li>
                                    </ul>

                                    <figure class="mb-4">
                                        <img src="{{ asset('uputstvo/odogovr-na-upit/Odogovor na upit za ponudu 1.png') }}"
                                             alt="Lista upita za ponudu sa dugmetom Prikaži odgovore"
                                             class="img-fluid rounded border shadow-sm"
                                             style="max-width:100%;">
                                        <figcaption class="text-muted small mt-2">
                                            U koloni <strong>Odgovori</strong> kliknite <code>Prikaži odgovore</code> za željeni upit.
                                        </figcaption>
                                    </figure>

                                    <h5 class="h6 text-secondary">Gmail prilozi kao dokumenti ponude</h5>
                                    <ol class="mb-3">
                                        <li><strong>Preuzmi / otvori</strong> — provera priloga. Ne čuva se na Drive-u.</li>
                                        <li><strong>Dodaj kao dokument ponude</strong> — čekirajte samo priloge koji jesu ponuda.</li>
                                        <li><strong>Otvori odgovor u Gmailu</strong> — cela prepiska u novom tabu.</li>
                                        <li><strong>Dodaj označene dokumente</strong> — tek tada se čuvaju na Drive i na stavci ponude.
                                            Svaki prilog postaje poseban dokument za kasniju saglasnost.</li>
                                    </ol>
                                    <div class="alert alert-info py-2 small">
                                        Za projekat u toku fajl ide na projektni Drive
                                        (<code>1.10.2 Ulazne ponude / Podizvođači</code>);
                                        za tender ili neaktivan projekat u folder tog tendera
                                        (<code>Tenderi / naziv tendera / Ulazne ponude</code>).
                                    </div>
                                    <figure class="mb-0">
                                        <img src="{{ asset('uputstvo/odogovr-na-upit/Odgovor na email upit za ponudu 2.png') }}"
                                             alt="Gmail odgovor sa prilogom i označenim koracima za pregled i dodavanje dokumenta ponude"
                                             class="img-fluid rounded border shadow-sm"
                                             style="max-width:100%;">
                                        <figcaption class="text-muted small mt-2 mb-0">
                                            Gmail odgovor i prilog: brojevi 1–4 odgovaraju redosledu iznad.
                                            Na Drive se ništa ne čuva dok ne označite prilog i ne potvrdite dodavanje.
                                        </figcaption>
                                    </figure>
                                </div>
                            </div>
                        </div>

                        {{-- DIREKTORI --}}
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="pp-h-dir">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#pp-c-dir" aria-expanded="false" aria-controls="pp-c-dir">
                                    B) Direktori — saglasnosti na pristigle dokumente
                                </button>
                            </h2>
                            <div id="pp-c-dir" class="accordion-collapse collapse"
                                 aria-labelledby="pp-h-dir" data-bs-parent="#pracenjePonudaAccordion">
                                <div class="accordion-body">
                                    <p>
                                        Strana:
                                        <a href="{{ route('saglasnosti.ponude.index') }}"><strong>Saglasnosti na ponude</strong></a>
                                        (<code>/saglasnosti-na-ponude</code>).
                                        Ulaz: kontrolni panel → <code>Saglasnosti na ponude</code>.
                                    </p>
                                    <p>
                                        Lista je <strong>po dokumentu</strong>, ne po partneru.
                                        Ako kooperant pošalje tri fajla, videćete tri reda — svaki sa svojom saglasnošću.
                                        Ispod naziva fajla tada stoji napomena koliko dokumenata ima ista ponuda.
                                    </p>
                                    <ol class="mb-3">
                                        <li>Filter <strong>Projekat</strong> i/ili <strong>Poslovni partner</strong>, opciono tender, pa <code>Filtriraj</code>.</li>
                                        <li><code>Unesi napomenu i status</code> — vaša napomena na <strong>tom fajlu</strong>
                                            (saglasan / za reviziju / odbija). Vidi se ko je šta uneo.</li>
                                        <li><code>Anotiraj dokument</code> — pregled i beleške na tom fajlu.
                                            <strong>Potpis tek na kraju</strong> (Potpiši saglasnost / reviziju / odbijenu).</li>
                                        <li><em>Odobrena</em> — kućica na tom dokumentu.</li>
                                        <li>Naziv tendera vodi na analizu projekta (ista strana kao kod referenta),
                                            ako treba detalj po grupi radova ili upload saglasnosti.</li>
                                        <li><code>Obriši dokument</code> — samo višak, i samo ako ste vlasnik unosa,
                                            ko je postavio fajl, ili admin. Inače višak čisti referent na analizi / listi upita.</li>
                                    </ol>
                                    <p class="mb-2">Bedževi uz taj dokument:</p>
                                    <ul class="mb-3">
                                        <li><span class="badge bg-darkblue">Odobrena</span> — ovaj fajl je odobren</li>
                                        <li><span class="badge bg-info text-dark">Saglasnost dodata</span> — postoji fajl saglasnosti za ovaj dokument</li>
                                        <li><span class="badge bg-warning text-dark">Za reviziju</span></li>
                                        <li><span class="badge bg-danger">Odbijena</span> — odbijen je ovaj fajl (ne nužno cela ponuda)</li>
                                        <li><span class="badge bg-secondary">Čeka saglasnost</span></li>
                                        <li><strong>Odustali</strong> / <em>Revidovanje (cela ponuda)</em> — važe za sve fajlove tog partnera</li>
                                    </ul>
                                    <div class="alert alert-warning py-2 mb-3 small">
                                        Na ovoj strani se <strong>pregleda, beleži i potpisuje po fajlu</strong>.
                                        Upload gotove saglasnosti i čuvanje odobrenja po grupi radova ostaju na
                                        <strong>analizi po projektu</strong> (<code>/analiza-ponuda/…</code>).
                                    </div>
                                    @include('uputstvo.partials.slika-instrukcija', [
                                        'filename' => 'proces-ponuda-01.png',
                                        'alt' => 'Saglasnosti na ponude: pretraga po projektu, tenderu i poslovnom partneru',
                                        'caption' => 'Strana za direktore: filter Projekat / Tender / Poslovni partner, zatim Filtriraj.',
                                    ])
                                    @include('uputstvo.partials.slika-instrukcija', [
                                        'filename' => 'proces-ponuda-02.png',
                                        'alt' => 'Lista pristiglih ponuda sa statusom Čeka saglasnost i dugmetom Anotiraj dokument',
                                        'caption' => 'Svaki red je jedan dokument: napomena, status i Anotiraj dokument.',
                                    ])
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="alert alert-light border mt-4 mb-0">
                        Povezano:
                        <a href="{{ route('uputstvo.slanje-upita-ponudu') }}">Slanje upita za ponudu</a>,
                        <a href="{{ route('uputstvo.tenderski-proces') }}">Tenderski proces</a>.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
