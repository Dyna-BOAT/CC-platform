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
                        <strong>referenti</strong> rade po projektu (analiza i odobrenje dokumenta),
                        a <strong>direktori / lica koja odobravaju</strong> imaju zasebnu stranu za pregled
                        svih pristiglih ponuda sa filterom po projektu i kooperantu.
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
                                        <strong>Saglasnosti na ponude po projektu</strong><br>
                                        <code>/analiza-ponuda/{tender}</code>
                                        (npr. sa liste projekata → <code>Saglasnosti na ponude</code>)
                                    </td>
                                    <td>
                                        <strong>Saglasnosti na ponude — filter pristiglih</strong><br>
                                        <a href="{{ route('saglasnosti.ponude.index') }}">/saglasnosti-na-ponude</a>
                                        (kontrolni panel → isto dugme)
                                    </td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold">Namena</td>
                                    <td>
                                        Evidencija i obrada ponuda <strong>jednog projekta / tendera</strong>:
                                        upload saglasnosti, ko je odobrio, uračunato, revizija, odustajanje.
                                    </td>
                                    <td>
                                        Pregled <strong>svih pristiglih dokumenata</strong> sa filterom po
                                        <strong>projektu</strong> i <strong>nazivu kooperanta</strong> (i tenderu).
                                    </td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold">Ko koristi</td>
                                    <td>Referent tehničke pripreme, referent nabavke, rukovodilac TP, koordinator…</td>
                                    <td>Direktor, izvršni / tehnički / zamenik, finansijski direktor, admin</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="accordion" id="pracenjePonudaAccordion">

                        {{-- REFERENTI --}}
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="pp-h-ref-ulaz">
                                <button class="accordion-button" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#pp-c-ref-ulaz" aria-expanded="true" aria-controls="pp-c-ref-ulaz">
                                    A) Referenti — ulaz po projektu
                                </button>
                            </h2>
                            <div id="pp-c-ref-ulaz" class="accordion-collapse collapse show"
                                 aria-labelledby="pp-h-ref-ulaz" data-bs-parent="#pracenjePonudaAccordion">
                                <div class="accordion-body">
                                    <ol class="mb-3">
                                        <li>Otvorite <a href="{{ route('projects.index') }}">listu projekata</a>.</li>
                                        <li>Na željenom projektu kliknite <code>Saglasnosti na ponude</code>
                                            — otvara se analiza tog tendera (<code>/analiza-ponuda/…</code>).</li>
                                        <li>Isti ekran je i sa <code>Lista upita za ponudu</code> → gore desno
                                            <code>Saglasnosti na ponude</code>.</li>
                                    </ol>
                                    <p class="mb-0">
                                        Ponude su grupisane po <strong>grupi radova</strong>.
                                        Filterom na vrhu birate grupu ili <em>Nema kategorije</em>, pa <code>Filtriraj</code>.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="pp-h-ref-saglasnost">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#pp-c-ref-saglasnost" aria-expanded="false" aria-controls="pp-c-ref-saglasnost">
                                    A) Referenti — saglasnost i ko je odobrio
                                </button>
                            </h2>
                            <div id="pp-c-ref-saglasnost" class="accordion-collapse collapse"
                                 aria-labelledby="pp-h-ref-saglasnost" data-bs-parent="#pracenjePonudaAccordion">
                                <div class="accordion-body">
                                    <p>U koloni fajlova, za svaki dokument referent može sam da postavi saglasnost i odobrenje:</p>
                                    <ol>
                                        <li><strong>Upload saglasnosti</strong> — otpremite fajl saglasnosti uz taj dokument.
                                            Kad postoji, umesto dugmeta stoji link <code>Saglasnost</code>.</li>
                                        <li><strong>Odobrena</strong> — čekirajte kućicu. Otvara se prozor
                                            <em>Ko odobrava ponudu</em>: izaberite lice (direktor / ovlašćeni odobravalac) i potvrdite.</li>
                                        <li>Po potrebi označite <strong>Uračunato</strong> (ulazi u izlaznu ponudu ka investitoru).</li>
                                        <li>Kliknite <code>Sacuvaj odobrenu ponudu</code> na dnu tabele grupe.
                                            Na dokumentu ostaje <em>Odobrio: ime · datum</em>.</li>
                                    </ol>
                                    <p class="mb-2">Ostalo na istoj strani:</p>
                                    <ul class="mb-3">
                                        <li><code>Anotiraj dokument</code> — beleške na PDF/slici; čuva se kao saglasnost, revizija ili odbijena. Ako saglasnost već postoji: <code>Nastavi saglasnost</code>.</li>
                                        <li><code>Nastavi obradu</code> — posle odobrenja: Excel pozicije ponude vežu se na kategorije radova (posao referenta, nije anotacija).</li>
                                        <li><strong>Vraćeno na reviziju</strong> — sa komentarom.</li>
                                        <li><strong>Odustali</strong> — partner odustao (uz komentar, ako imate pravo).</li>
                                        <li>Vrednost i tip angažovanja (Rad / Materijal / Rad i materijal) — olovka pored polja.</li>
                                        <li><code>Upload analiza</code> — prateći fajlovi analize za tu grupu radova.</li>
                                    </ul>
                                    <div class="alert alert-light border mb-3 small">
                                        Referent sme da čekira <em>Odobrena</em> na dokumentima koje je sam uneo / vezane liste,
                                        i da u popup-u navede <strong>ko je odobrio</strong>.
                                        Direktori i rukovodioci TP mogu da odobravaju sve dokumente.
                                    </div>
                                    @include('uputstvo.partials.slika-instrukcija', [
                                        'filename' => 'proces-ponuda-referent-evidencija.png',
                                        'alt' => 'Evidencija referenta: saglasnosti, revizija, odustajanje i anotacija na analizi ponuda',
                                        'caption' => 'Strana referenta (Saglasnosti na ponude po projektu). Brojevi na slici:',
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
                                        <code>Lista upita za ponudu</code> na projektu služi za slanje upita, status emaila
                                        i dodavanje fajla kad ponuda stigne. Nije zamena za analizu saglasnosti.
                                    </p>
                                    <ul class="mb-3">
                                        <li><code>Dodaj ponudu</code> — upload dokumenta i vrednosti.</li>
                                        <li><code>Izmeni</code> — odbijena / finalna / razlog (evidencija na listi).</li>
                                        <li>Filteri: kooperant, grupa radova, status, email status, period.</li>
                                        <li><code>Prikaži odgovore</code> — učitava odgovore iz Gmail inboxa korisnika koji je poslao upit.
                                            Dugme je dostupno za uspešno i delimično poslate email upite.</li>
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

                                    <h5 class="h6 text-secondary">Pregled odgovora i dodavanje Gmail priloga</h5>
                                    <ol class="mb-3">
                                        <li><strong>Preuzmi / otvori</strong> — otvara prilog radi provere. Ova radnja ga ne čuva na Drive-u.</li>
                                        <li><strong>Dodaj kao dokument ponude</strong> — čekirajte samo priloge koje želite da sačuvate.</li>
                                        <li><strong>Otvori odgovor u Gmailu</strong> — otvara celu email prepisku u novom tabu.</li>
                                        <li><strong>Dodaj označene dokumente</strong> — tek tada se čekirani prilozi čuvaju kao dokumenti ponude.</li>
                                    </ol>
                                    <div class="alert alert-info py-2 small">
                                        Checkbox je uvek dostupan. Sistem u prozoru prikazuje i odredište:
                                        za projekat koji je u toku koristi se projektni Drive
                                        (<code>1.10.2 Ulazne ponude / Podizvođači</code>), a za ponudu vezanu samo za tender
                                        ili neaktivan projekat koristi se folder tog tendera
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
                                    B) Direktori — filter pristiglih ponuda
                                </button>
                            </h2>
                            <div id="pp-c-dir" class="accordion-collapse collapse"
                                 aria-labelledby="pp-h-dir" data-bs-parent="#pracenjePonudaAccordion">
                                <div class="accordion-body">
                                    <p>
                                        Posebna strana:
                                        <a href="{{ route('saglasnosti.ponude.index') }}"><strong>Saglasnosti na ponude</strong></a>
                                        (<code>/saglasnosti-na-ponude</code>).
                                        Ulaz: kontrolni panel → <code>Saglasnosti na ponude</code>.
                                    </p>
                                    <ol>
                                        <li>Postavite filter <strong>Projekat</strong> i/ili <strong>Poslovni partner</strong>
                                            (kooperant), opciono i tender.</li>
                                        <li>Kliknite <code>Filtriraj</code>. Lista pokazuje pristigle <strong>dokumente ponuda</strong>
                                            (naziv fajla, projekat, tender, partner, status).</li>
                                        <li>Naziv tendera vodi na analizu tog projekta (ista strana koju koriste referenti),
                                            ako treba detalj po grupi radova.</li>
                                        <li><code>Anotiraj dokument</code> — pregled i beleške na dokumentu.</li>
                                        <li><code>Unesi napomenu i status</code> — svako ko obrađuje dokument ostavlja
                                            svoju napomenu (saglasan / za reviziju / odbija). Vidi se ko je šta uneo.
                                            <strong>Potpis se dodaje tek na kraju</strong> (dugmad Potpiši saglasnost / reviziju / odbijenu).</li>
                                    </ol>
                                    <p class="mb-2">Bedževi u koloni statusa:</p>
                                    <ul>
                                        <li><span class="badge bg-darkblue">Odobrena</span> — dokument je odobren</li>
                                        <li><span class="badge bg-warning text-dark">Saglasan</span></li>
                                        <li><span class="badge bg-info text-dark">Saglasnost dodata</span></li>
                                        <li><span class="badge bg-warning text-dark">Za reviziju</span></li>
                                        <li><span class="badge bg-danger">Odbijena</span> / <strong>Odustali</strong></li>
                                        <li><span class="badge bg-secondary">Čeka saglasnost</span></li>
                                    </ul>
                                    <div class="alert alert-warning py-2 mb-3 small">
                                        Ova strana je <strong>pregled i filter svih pristiglih ponuda</strong>.
                                        Postavljanje saglasnosti fajla i izbor <em>ko je odobrio</em> radi se na
                                        <strong>analizi po projektu</strong> (<code>/analiza-ponuda/…</code>),
                                        gde referent (ili direktor) čuva odobrenje po grupi radova.
                                    </div>
                                    @include('uputstvo.partials.slika-instrukcija', [
                                        'filename' => 'proces-ponuda-01.png',
                                        'alt' => 'Saglasnosti na ponude: pretraga po projektu, tenderu i poslovnom partneru',
                                        'caption' => 'Strana za direktore: filter Projekat / Tender / Poslovni partner, zatim Filtriraj.',
                                    ])
                                    @include('uputstvo.partials.slika-instrukcija', [
                                        'filename' => 'proces-ponuda-02.png',
                                        'alt' => 'Lista pristiglih ponuda sa statusom Čeka saglasnost i dugmetom Anotiraj dokument',
                                        'caption' => 'Rezultat pretrage: dokument, projekat, partner, status i Anotiraj dokument.',
                                    ])
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="pp-h-redosled">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#pp-c-redosled" aria-expanded="false" aria-controls="pp-c-redosled">
                                    Redosled rada
                                </button>
                            </h2>
                            <div id="pp-c-redosled" class="accordion-collapse collapse"
                                 aria-labelledby="pp-h-redosled" data-bs-parent="#pracenjePonudaAccordion">
                                <div class="accordion-body">
                                    <ol class="mb-0">
                                        <li>Referent pošalje upit i, kad stigne ponuda, doda dokument na listu upita.</li>
                                        <li>Na <strong>Saglasnosti po projektu</strong> otpremi saglasnost, čekira
                                            <em>Odobrena</em>, izabere ko je odobrio, sačuva.</li>
                                        <li>Direktor na <strong>/saglasnosti-na-ponude</strong> filtrira po projektu i kooperantu
                                            i vidi šta čeka, šta je odobreno, šta je na reviziji.</li>
                                    </ol>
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
