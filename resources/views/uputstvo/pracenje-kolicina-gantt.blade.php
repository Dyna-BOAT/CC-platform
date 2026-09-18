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
                        ugovoreno (predmer), realizovano po mesecu i preostalo.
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
                                                    <td>Uvoz predmera, unos realizacije po mesecu, brisanje stavke</td>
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
                                            (<span class="badge bg-light text-dark">odobrena_ponuda</span>).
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
                                        'caption' => 'Posle uvoza: šifra, opis, JM, Ugovoreno. Realizovano je 0 dok ne unesete mesece. Dugme Unesi otvara unos po mesecu.',
                                    ])
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="gk-h-unos">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#gk-c-unos" aria-expanded="false" aria-controls="gk-c-unos">
                                    3) Unos realizovanih količina po mesecu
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
                                    </ol>
                                    <div class="alert alert-info py-2 small mb-0">
                                        Zbir meseci = <strong>Realizovano</strong>.
                                        <strong>Preostalo</strong> = ugovoreno − realizovano.
                                        Prazno polje briše unos za taj mesec.
                                        Ovo <strong>nije</strong> vezano za situacije ni PSIT.
                                    </div>
                                    @include('uputstvo.partials.slika-instrukcija', [
                                        'folder' => 'pracenje-kolicina',
                                        'filename' => 'unos-kolicina.png',
                                        'alt' => 'Unos realizovanih količina po mesecu za poziciju predmera',
                                        'caption' => 'Primer: jun 300 + jul 350 + avgust 250 = 900 (ugovoreno). Septembar prazan. Čuva se odmah.',
                                    ])
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="gk-h-preostalo">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#gk-c-preostalo" aria-expanded="false" aria-controls="gk-c-preostalo">
                                    4) Pregled ugovoreno / realizovano / preostalo
                                </button>
                            </h2>
                            <div id="gk-c-preostalo" class="accordion-collapse collapse"
                                 aria-labelledby="gk-h-preostalo" data-bs-parent="#gkKolicineAccordion">
                                <div class="accordion-body">
                                    <p>
                                        Posle unosa, tabela predmera odmah pokazuje zbir.
                                        Kad je realizovano jednako ugovorenom, <strong>Preostalo</strong> je 0.
                                    </p>
                                    <p class="mb-0">
                                        Na Gantt traci (zelena linija iznad roka) puna širina je količina iz
                                        odobrene/ugovorene ponude, a tamnije zeleno je realizacija uneta ovde.
                                    </p>
                                    @include('uputstvo.partials.slika-instrukcija', [
                                        'folder' => 'pracenje-kolicina',
                                        'filename' => 'prikaz-preostalh-kolicina.png',
                                        'alt' => 'Tabela predmera: ugovoreno, realizovano i preostalo posle unosa',
                                        'caption' => 'Pozicija 1.3.1: ugovoreno 900, realizovano 900, preostalo 0. Ostale stavke još čekaju unos.',
                                    ])
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="gk-h-greske">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#gk-c-greske" aria-expanded="false" aria-controls="gk-c-greske">
                                    5) Najčešće poruke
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
