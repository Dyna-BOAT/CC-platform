@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="row justify-content-center">
        <div class="col-lg-11 col-xl-10">
            <div class="card shadow-sm">
                <div class="card-header bg-info text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h4 class="mb-0"><i class="bi bi-rulers"></i> Uputstvo: Praćenje količina po odobrenoj ponudi (Gantt)</h4>
                    <div class="d-flex gap-2 flex-wrap">
                        <a href="{{ route('projects.index') }}" class="btn btn-sm btn-light">Lista projekata</a>
                        <a href="{{ route('uputstvo.index') }}" class="btn btn-sm btn-light">← Sva uputstva</a>
                    </div>
                </div>
                <div class="card-body">
                    <p class="lead mb-3">
                        Sa <strong>Gantt prikaza</strong> se prate količine iz <strong>Excel odobrene ponude kooperanta</strong>:
                        ugovoreno (predmer), realizovano po mesecu, preostalo, zatvaranje pozicije i višak.
                        Zelena linija na Ganttu pokazuje <strong>broj zatvorenih pozicija predmera kroz ukupan broj</strong>
                        (npr. <code>3 / 12 poz.</code>), ne zbir količina.
                        Dok sve pozicije nisu zatvorene količinama, ta linija i traka vremena su <strong>crvene</strong>.
                        Kad je zatvoreno jednako ukupnom broju, linija je zelena.
                        To je <strong>građevinska knjiga količina</strong> — nije situacija i nije PSIT isplata.
                    </p>

                    <div class="alert alert-warning py-2 mb-4">
                        <strong>Preduslov:</strong> na stavci plana postoji <strong>ugovor podizvođača</strong>
                        i <strong>odobrena ponuda u Excelu</strong> (<code>.xlsx</code> / <code>.xls</code>),
                        sa kolonama opis, jedinica mere i količina.
                        PDF se ne uvozi. Ponuda se veže na
                        <a href="{{ route('uputstvo.plan-ugovaranja') }}">planu ugovaranja</a>
                        (ažuriranje odobrene ponude).
                    </div>

                    <div class="accordion" id="gkKolicineAccordion">

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="gk-h-pristup">
                                <button class="accordion-button" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#gk-c-pristup" aria-expanded="true" aria-controls="gk-c-pristup">
                                    1) Odakle se otvara i ko unosi
                                </button>
                            </h2>
                            <div id="gk-c-pristup" class="accordion-collapse collapse show"
                                 aria-labelledby="gk-h-pristup" data-bs-parent="#gkKolicineAccordion">
                                <div class="accordion-body">
                                    <ol>
                                        <li>Na projektu otvorite <strong>Gantt</strong>
                                            (kartica projekta ili lista projekata → <code>Gantt prikaz</code>).</li>
                                        <li>U redu stavke plana kliknite <strong>ime kooperanta</strong>
                                            (podvučeni link). Otvara se modal
                                            <em>PSIT isplata / situacije / GK</em>.</li>
                                        <li>Skrolujte do bloka <strong>Predmer iz odobrene ponude</strong>
                                            (ispod situacija, ako ih vidite).</li>
                                    </ol>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Ko</th>
                                                    <th>Šta sme</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td>Koordinator*, rukovodilac radova AG, menadžer gradilišne dokumentacije, finansijske uloge (admin, direktor…)</td>
                                                    <td>Uvoz predmera, unos realizacije po mesecu, zatvaranje pozicije, brisanje stavke</td>
                                                </tr>
                                                <tr>
                                                    <td>Ostali koji vide Gantt, ali nemaju pravo unosa</td>
                                                    <td>Pregled tabele i mesečnih količina (dugme <code>Pregled</code>)</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <p class="small text-muted mt-3 mb-0">
                                        Ako ime kooperanta nije klikabilno, nemate pravo na ovaj modal.
                                        Ako jeste, ali nema ugovora na stavci, uvoz neće raditi —
                                        prvo zavesti ugovor podizvođača na planu.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="gk-h-uvoz">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#gk-c-uvoz" aria-expanded="false" aria-controls="gk-c-uvoz">
                                    2) Uvoz predmera iz odobrene ponude
                                </button>
                            </h2>
                            <div id="gk-c-uvoz" class="accordion-collapse collapse"
                                 aria-labelledby="gk-h-uvoz" data-bs-parent="#gkKolicineAccordion">
                                <div class="accordion-body">
                                    <p>
                                        Zelena traka iznad tabele kaže da je Excel pronađen i spreman.
                                        Kliknite <code>Uvezi iz odobrene ponude</code> i potvrdite.
                                    </p>
                                    <ul>
                                        <li>Uvoze se šifra, opis, jedinica i <strong>ugovorena količina</strong>.</li>
                                        <li>Ponovni uvoz <strong>zamenjuje</strong> prethodne stavke iz ponude
                                            (<span class="badge bg-light text-dark border">odobrene pozicije</span>).
                                            Ručni unos ostaje.</li>
                                        <li>Kategorija se popunjava ako su Excel pozicije već vezane posle odobrenja
                                            (predmer → kategorije). Inače stoji
                                            <em>sa liste kad se učitaju Excel pozicije</em>.</li>
                                    </ul>
                                    <div class="alert alert-light border py-2 small mb-0">
                                        Ako traka nije zelena: nema fajla, nije Excel (npr. PDF), fajl je oštećen
                                        ili nema kolona opis / JM / količina. Link
                                        <em>Otvori stranicu odobrene ponude</em> vodi na vezivanje fajla.
                                    </div>
                                    <p class="small mt-3 mb-0">
                                        Na Ganttu i na <em>Analizi pokrivanja</em> stoji kartica
                                        <strong>Predmer u dinamici — nije ugovoreno</strong>:
                                        količine iz dinamike koje nemaju par u Excelu odobrene ponude
                                        (šifra / POZ / opis), grupisane po grupi radova ili po listu predmera.
                                    </p>
                                    @include('uputstvo.partials.slika-instrukcija', [
                                        'folder' => 'pracenje-kolicina',
                                        'filename' => 'kolicine-kooperanta-01.png',
                                        'alt' => 'Predmer iz odobrene ponude: uvezen Excel, ugovorene količine, Realizovano još 0',
                                        'caption' => 'Posle uvoza: šifra, opis, JM, Ugovoreno. Realizovano je 0 dok ne unesete mesece. Dugme Unesi otvara unos po mesecu. Zatvaranje pozicije je na tom unosu, ne na listi.',
                                    ])
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="gk-h-unos">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#gk-c-unos" aria-expanded="false" aria-controls="gk-c-unos">
                                    3) Unos realizovanih količina i zatvaranje pozicije
                                </button>
                            </h2>
                            <div id="gk-c-unos" class="accordion-collapse collapse"
                                 aria-labelledby="gk-h-unos" data-bs-parent="#gkKolicineAccordion">
                                <div class="accordion-body">
                                    <ol>
                                        <li>Kliknite red pozicije ili dugme <code>Unesi</code>.</li>
                                        <li>Otvori se prozor sa ugovorenim, zbirom realizovanog i preostalim.</li>
                                        <li>Upišite količinu u mesec (npr. <code>300</code> ili <code>300,5</code>).</li>
                                        <li>Čuva se čim izađete iz polja ili pritisnete Enter
                                            (polje nakratko postane zeleno).</li>
                                        <li>Ako meseca nema na listi: <code>Dodaj mesec</code> (polje tipa mesec), pa unos.</li>
                                        <li>Kad je posao na toj stavci predmera završen, ispod tabele meseci
                                            kliknite <strong>jedno</strong> dugme <code>Zatvori poziciju</code>
                                            (zatvara se cela pozicija, ne mesec).</li>
                                    </ol>
                                    <div class="alert alert-info py-2 small mb-2">
                                        Zbir meseci = <strong>Realizovano</strong>.
                                        <strong>Preostalo</strong> = ugovoreno − realizovano.
                                        Prazno polje briše unos za taj mesec.
                                        Ovo <strong>nije</strong> vezano za situacije ni PSIT.
                                    </div>
                                    <div class="alert alert-light border py-2 small mb-0">
                                        <strong>Zatvori poziciju</strong> postoji samo na ovom unosu, jednom ispod meseci —
                                        nije pored svakog polja i nije na listi predmera.
                                        Ako je pozicija već zatvorena, isto dugme postaje <code>Otvori poziciju</code>
                                        (polja meseci su tada zaključana dok je ne otvorite ponovo).
                                        Linija na Ganttu broji zatvorene pozicije, ne zbir količina. Crvena je dok nisu sve zatvorene.
                                    </div>
                                    @include('uputstvo.partials.slika-instrukcija', [
                                        'folder' => 'pracenje-kolicina',
                                        'filename' => 'unos-kolicina.png',
                                        'alt' => 'Unos realizovanih količina po mesecu za poziciju predmera',
                                        'caption' => 'Unos po mesecu. Ispod tabele je jedno dugme Zatvori poziciju. Primer: jun 300 + jul 350 + avgust 250 = 900 (ugovoreno). Čuva se odmah.',
                                    ])
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="gk-h-preostalo">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#gk-c-preostalo" aria-expanded="false" aria-controls="gk-c-preostalo">
                                    4) Pregled ugovoreno / realizovano / preostalo i višak
                                </button>
                            </h2>
                            <div id="gk-c-preostalo" class="accordion-collapse collapse"
                                 aria-labelledby="gk-h-preostalo" data-bs-parent="#gkKolicineAccordion">
                                <div class="accordion-body">
                                    <p>
                                        Posle unosa, tabela predmera odmah pokazuje zbir.
                                        Kad je realizovano jednako ugovorenom, <strong>Preostalo</strong> je 0.
                                    </p>
                                    <ul>
                                        <li>Ako realizovano <strong>prelazi</strong> odobrenu količinu, pozicija se označava
                                            bedžom <span class="badge bg-warning text-dark">Višak</span>
                                            (red je narandžast).</li>
                                        <li>Ako je višak <strong>veći od 20%</strong> odobrene količine, bedž je
                                            <span class="badge bg-danger">Višak &gt;20%</span>
                                            (red je crven).</li>
                                        <li>Zatvorena pozicija ima bedž <span class="badge bg-secondary">Zatvorena</span>.</li>
                                    </ul>
                                    <p class="mb-0">
                                        Linija na Ganttu (iznad roka stavke) posle uvoza iz odobrene ponude
                                        piše <strong>zatvorene / ukupno pozicija</strong>
                                        (npr. <code>3 / 12 poz.</code>). Crvena je dok zatvoreno nije jednako ukupnom broju, zelena kad jeste.
                                        To <strong>nije</strong> zbir ugovorenih i realizovanih količina.
                                        Dok uvoz iz ponude još nije urađen, linija može privremeno da pokaže količine
                                        iz dinamike ili plana.
                                    </p>
                                    @include('uputstvo.partials.slika-instrukcija', [
                                        'folder' => 'pracenje-kolicina',
                                        'filename' => 'prikaz-preostalh-kolicina.png',
                                        'alt' => 'Tabela predmera: ugovoreno, realizovano i preostalo posle unosa',
                                        'caption' => 'U tabeli: ugovoreno, realizovano, preostalo. Višak se vidi na poziciji. Na Gantt liniji broj zatvorenih pozicija kroz ukupno, npr. 3 / 12 poz.',
                                    ])
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="gk-h-visak">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#gk-c-visak" aria-expanded="false" aria-controls="gk-c-visak">
                                    5) Višak veći od 20% — napomene za izmene na Ganttu
                                </button>
                            </h2>
                            <div id="gk-c-visak" class="accordion-collapse collapse"
                                 aria-labelledby="gk-h-visak" data-bs-parent="#gkKolicineAccordion">
                                <div class="accordion-body">
                                    <p>
                                        Višak se računa u odnosu na <strong>prethodno odobrenu količinu</strong> te pozicije
                                        (ugovoreno iz odobrene ponude), ne u odnosu na zbir svih stavki.
                                    </p>
                                    <ul>
                                        <li>Realizovano malo iznad odobrenog → samo oznaka <strong>Višak</strong> na poziciji
                                            (narandžasta linija / bedž).</li>
                                        <li>Višak <strong>&gt; 20%</strong> odobrene količine:
                                            <ul>
                                                <li>jednom se upisuje u napomenu te pozicije predmera;</li>
                                                <li>na Gantt redu se pojavljuje bedž <span class="badge bg-danger">Višak &gt;20%</span>;</li>
                                                <li>isti tekst stoji u prozoru odstupanja, u bloku
                                                    <strong>Napomene za izmene — višak količine</strong>
                                                    (klik na bedž ili na postojeće odstupanje na početku).</li>
                                            </ul>
                                        </li>
                                    </ul>
                                    <p class="small text-muted mb-0">
                                        Primer: odobreno 10, realizovano 13 → višak 30% → ide u napomene za izmene.
                                        Odobreno 10, realizovano 11 → višak 10% → samo oznaka Višak, bez te napomene.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="gk-h-greske">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#gk-c-greske" aria-expanded="false" aria-controls="gk-c-greske">
                                    6) Najčešće poruke
                                </button>
                            </h2>
                            <div id="gk-c-greske" class="accordion-collapse collapse"
                                 aria-labelledby="gk-h-greske" data-bs-parent="#gkKolicineAccordion">
                                <div class="accordion-body">
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Poruka</th>
                                                    <th>Šta uraditi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td>Nema odobrene ponude</td>
                                                    <td>Na planu podugovaranja / ažuriranju odobrene ponude povežite Excel (.xlsx) sa stavkom.</td>
                                                </tr>
                                                <tr>
                                                    <td>Odobrena ponuda nije Excel</td>
                                                    <td>Zamenite PDF (ili drugi format) Excelom sa kolonama opis / JM / količina.</td>
                                                </tr>
                                                <tr>
                                                    <td>Excel je pronađen, ali nema stavki sa količinom</td>
                                                    <td>Proverite zaglavlja kolona i da količine nisu prazne.</td>
                                                </tr>
                                                <tr>
                                                    <td>Excel je oštećen</td>
                                                    <td>Otvorite fajl lokalno, sačuvajte ponovo kao .xlsx i zamenite na planu.</td>
                                                </tr>
                                                <tr>
                                                    <td>Za unos količina potreban je ugovor podizvođača</td>
                                                    <td>Na stavci plana mora postojati ugovor — modal se otvara preko ugovora, ne samo preko imena na planu.</td>
                                                </tr>
                                                <tr>
                                                    <td>Pokreni migracije za zatvaranje pozicije</td>
                                                    <td>Administrator treba da pokrene <code>php artisan migrate</code> (kolona zatvorena na predmeru).</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="alert alert-light border mt-4 mb-0">
                        Povezano:
                        <a href="{{ route('uputstvo.plan-ugovaranja') }}">Plan ugovaranja</a>,
                        <a href="{{ route('uputstvo.pracenje-ponuda') }}">Praćenje ponuda i saglasnosti</a>
                        (odobrenje dokumenta pre ovog koraka).
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
