@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="row justify-content-center">
        <div class="col-lg-11 col-xl-10">
            <div class="card shadow-sm">
                <div class="card-header bg-info text-white">
                    <h4 class="mb-0"><i class="bi bi-diagram-3"></i> Uputstvo: Tenderski proces</h4>
                </div>
                <div class="card-body">
                    <p class="mb-3">
                        Ovo uputstvo opisuje kompletan tok rada kroz tender: od liste tendera, preko rada sa ponudama,
                        do ažuriranja statusa i odobrenja.
                    </p>

                    <div class="accordion" id="tenderskiProcesAccordion">
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="headingTenderi">
                                <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#collapseTenderi" aria-expanded="true" aria-controls="collapseTenderi">
                                    1) Lista tendera
                                </button>
                            </h2>
                            <div id="collapseTenderi" class="accordion-collapse collapse show" aria-labelledby="headingTenderi" data-bs-parent="#tenderskiProcesAccordion">
                                <div class="accordion-body">
                                    <p class="mb-2"><strong>Strana:</strong> <code>Lista tendera</code></p>
                                    <p class="mb-2"><strong>Namena:</strong> pregled svih tendera i pristup ključnim akcijama.</p>
                                    <div class="alert alert-secondary py-2">
                                        <div class="fw-semibold mb-1">LISTA TENDERA</div>
                                        <ul class="mb-0">
                                            <li><strong><code>+ Upiši tender</code>:</strong> unos novog tendera (potrebno je dodati i polje <strong>tip objekta</strong> u formu ako nedostaje).</li>
                                            <li><strong>INVESTITOR:</strong> upisuje se na strani <code>Dodaj poslovnog partnera</code>, kojoj se pristupa sa Kontrol panela.</li>
                                            <li><strong>TENDERSKA DOKUMENTACIJA:</strong> ulazna dokumentacija od investitora; upload dokumentacije je korak pre stavljanja na listu tendera i donošenja odluke za ulazak u tenderski proces. Sve verzije tendera se čuvaju.</li>
                                            <li><strong>TenderskePonude:</strong> uploadovana dokumenta preko formi <code>Lista upita i ponuda</code> i <code>Ponuda za tender</code>.</li>
                                        </ul>
                                    </div>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Dugme / akcija</th>
                                                    <th>Objašnjenje</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td><code>Dodaj novi projekat</code></td>
                                                    <td>Kreira novi tender sa osnovnim podacima (naziv, način tenderisanja, prioritet, adresa, itd.).</td>
                                                </tr>
                                                <tr>
                                                    <td><code>Tim za pripremu dokumentacije</code></td>
                                                    <td>Dodela članova tima koji rade na pripremi dokumentacije za tender.</td>
                                                </tr>
                                                <tr>
                                                    <td><code>Izmeni tender</code></td>
                                                    <td>Izmena postojećih podataka tendera (npr. prioritet, tip objekta, obračun i sl.).</td>
                                                </tr>
                                                <tr>
                                                    <td><code>Dodaj na listu aktivnih projekata</code></td>
                                                    <td>Povezuje tender sa aktivnim projektima i prebacuje ga u operativan tok rada.</td>
                                                </tr>
                                                <tr>
                                                    <td><code>Lista upita i ponuda</code></td>
                                                    <td>Otvara stranu za rad sa upitima i pristiglim ponudama za izabrani tender.</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <div class="mt-3 p-3 border rounded bg-light">
                                        <div class="fw-semibold mb-1">Slika 1: Lista tendera</div>
                                        <div class="small text-muted">Ovde ubaciti screenshot glavne strane "Lista tendera".</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="headingPonude">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapsePonude" aria-expanded="false" aria-controls="collapsePonude">
                                    2) Lista ponuda
                                </button>
                            </h2>
                            <div id="collapsePonude" class="accordion-collapse collapse" aria-labelledby="headingPonude" data-bs-parent="#tenderskiProcesAccordion">
                                <div class="accordion-body">
                                    <p class="mb-2"><strong>Strana:</strong> <code>Lista upita i ponuda</code></p>
                                    <p class="mb-2"><strong>Namena:</strong> unos, pretraga i dopuna ponuda i upita po tenderu.</p>
                                    <ul class="mb-0">
                                        <li><strong><code>+ Dodaj ponudu na listu</code>:</strong> ručni unos ponude sa grupom radova, kooperantom, vrednošću, valutom, tipom angažovanja i dokumentom.</li>
                                        <li><strong><code>+ Novi upit</code>:</strong> slanje novih upita partnerima (email tok).</li>
                                        <li><strong>Filteri:</strong> kooperant, grupa/vrsta/pozicija radova, status, tip angažovanja i period datuma.</li>
                                        <li><strong><code>Izmeni</code> (tip angažovanja):</strong> brzo ažuriranje da li je ponuda <code>Rad</code>, <code>Materijal</code> ili <code>Rad i Materijal</code>.</li>
                                        <li><strong><code>Dodaj ponudu</code> (po redu):</strong> upload dodatnih dokumenata i unos vrednosti za konkretnu ponudu.</li>
                                    </ul>
                                    <div class="mt-3 p-3 border rounded bg-light">
                                        <div class="fw-semibold mb-1">Slika 2: Lista ponuda</div>
                                        <div class="small text-muted">Ovde ubaciti screenshot strane "Lista upita i ponuda".</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="headingAzuriranje">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseAzuriranje" aria-expanded="false" aria-controls="collapseAzuriranje">
                                    3) Ažuriranje ponuda
                                </button>
                            </h2>
                            <div id="collapseAzuriranje" class="accordion-collapse collapse" aria-labelledby="headingAzuriranje" data-bs-parent="#tenderskiProcesAccordion">
                                <div class="accordion-body">
                                    <p class="mb-2"><strong>Strana:</strong> <code>Ažuriraj statuse ponuda</code> (analiza ponuda po grupama radova)</p>
                                    <p class="mb-2"><strong>Namena:</strong> analiza, kategorizacija i odobravanje ponuda.</p>
                                    <ul class="mb-0">
                                        <li><strong><code>Upload analiza</code>:</strong> dodavanje fajlova analiza po grupi radova.</li>
                                        <li><strong><code>Dodaj/Izmeni kategorije</code>:</strong> vezivanje ponude za odgovarajuće grupe/vrste/pozicije.</li>
                                        <li><strong><code>Uracunato</code>:</strong> obeležavanje dokumenata koji ulaze u izlaznu ponudu ka investitoru.</li>
                                        <li><strong><code>Odobrena</code>:</strong> izbor odobrenog dokumenta ponude za grupu.</li>
                                        <li><strong><code>Sacuvaj odobrenu ponudu</code>:</strong> čuva status i vezu odobrenja za dalji proces ugovaranja.</li>
                                    </ul>
                                    @include('uputstvo.partials.slika-instrukcija', [
                                        'filename' => 'proces-ponuda-referent-evidencija.png',
                                        'alt' => 'Ažuriraj statuse ponuda: saglasnosti, revizija, odustajanje i anotacija',
                                        'caption' => 'Slika 3: Ažuriranje ponuda (analiza po projektu). Brojevi na slici:',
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
                    </div>

                    <div class="alert alert-light border mt-4 mb-0">
                        Preporučen redosled rada: <strong>Lista tendera</strong> -> <strong>Lista ponuda</strong> -> <strong>Ažuriranje ponuda</strong>.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
