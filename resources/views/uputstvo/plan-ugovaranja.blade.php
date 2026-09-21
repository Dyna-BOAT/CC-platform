@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            <!-- Header -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1 class="h3 text-dark">
                    <i class="bi bi-file-earmark-check"></i> Uputstvo - Plan Ugovaranja
                </h1>
                <a href="{{ route('dashboard') }}" class="btn btn-secondary">
                    <i class="bi bi-arrow-left"></i> Nazad
                </a>
            </div>

            <!-- 1.0 Uvod -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning">
                    <h4 class="mb-0"><i class="bi bi-info-circle"></i> 1. Šta je Plan Ugovaranja?</h4>
                </div>
                <div class="card-body">
                    <p class="lead">Plan Ugovaranja je centralni dokument za planiranje, praćenje i upravljanje svim ugovorima sa kooperantima na projektu.</p>
                    
                    <div class="alert alert-info">
                        <i class="bi bi-diagram-3"></i> <strong>Osnovna svrha:</strong>
                        <ul class="mb-0 mt-2">
                            <li>Planiranje potrebnih radova i ugovora (troškova) sa kooperantima</li>
                            <li>Ažuriranja i praćenje rokova izvođenja radova (planirani vs. realni). Importovanjem verzije dinamike.</li>  
                            <li>Evidencija ponuda, prihvaćene ponude, analize i ugovorenih vrednosti</li>
                            <li>Vizualizacija dinamike kroz Gantt dijagram</li>
                            <li>Analiza pokrivenosti plana radova ugovorima</li>
                        </ul>
                    </div>

                    <div class="alert alert-warning mt-3">
                        <i class="bi bi-link-45deg"></i> <strong>Povezanost:</strong> Plan Ugovaranja je povezan sa Dinamikom izvođenja, Tenderima, Ponudama i Dokumentacijom projekta.
                        <i class="bi bi-link-45deg"></i> <strong>Povezanost preko kategorija radova:</strong> Plan Ugovaranja je povezan sa Dinamikom izvođenja, Poslovnim Partnerima, Ulznim računima, Izlaznim računima.
                    </div>
                </div>
            </div>

            <!-- 2.0 Pristup i navigacija -->
            <!-- <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning">
                    <h4 class="mb-0"><i class="bi bi-box-arrow-in-right"></i> 2. Pristup Planu Ugovaranja</h4>
                </div>
                <div class="card-body">
                    <h5 class="text-success mt-3"><i class="bi bi-list-ol"></i> 2.1 Kako pristupiti</h5>
                    <ol class="list-group list-group-numbered">
                        <li class="list-group-item">Na Dashboard-u izaberite željeni projekat</li>
                        <li class="list-group-item">Kliknite na karticu <span class="badge bg-primary">Plan Ugovaranja</span></li>
                        <li class="list-group-item">Otvaraju se 4 glavna pogleda (tabove):
                            <ul class="mt-2">
                                <li><strong>Plan</strong> - tabelarni pregled svih stavki</li>
                                <li><strong>Gantt</strong> - vizuelni prikaz vremenskih linija</li>
                                <li><strong>Analiza</strong> - pokrivenost plana ugovorima</li>
                                <li><strong>Dokumenta</strong> - priloženi fajlovi</li>
                            </ul>
                        </li>
                    </ol>

                    <div class="alert alert-primary mt-3">
                        <i class="bi bi-shield-lock"></i> <strong>Pristup po ulogama:</strong>
                        <ul class="mb-0 mt-2">
                            <li><strong>Admin/Superadmin:</strong> Pun pristup (kreiranje, izmena, brisanje)</li>
                            <li><strong>Koordinator projekta:</strong> Pun pristup</li>
                            <li><strong>Direktor/Izvršni direktor:</strong> Pregled i odobravanje</li>
                            <li><strong>Rukovodilac službe nabavke:</strong> Kreiranje, izmena, praćenje</li>
                            <li><strong>Ostali:</strong> Samo pregled</li>
                        </ul>
                    </div>
                </div>
            </div> -->

            <!-- 3.0 Kreiranje stavke plana -->
            <div class="card mb-4 shadow-sm border-warning">
                <div class="card-header bg-warning">
                    <h4 class="mb-0"><i class="bi bi-plus-circle"></i> 3. Kreiranje stavke Plana Ugovaranja</h4>
                </div>
                <div class="card-body">
                    <p class="lead">Stavka plana predstavlja jedan ugovor ili grupu radova koji se planira ugovoriti sa kooperantom.</p>

                    <h5 class="text-dark mt-3"><i class="bi bi-list-check"></i> 3.1 Koraci:</h5>
                    <ol class="mb-3">
                        <li>Kliknite dugme <span class="badge bg-success">+ Dodaj stavku</span></li>
                        <li>Popunite osnovne podatke:
                            <div class="table-responsive mt-2">
                                <table class="table table-sm table-bordered">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Polje</th>
                                            <th>Obavezno</th>
                                            <th>Opis</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td><strong>Šifra</strong></td>
                                            <td><span class="badge bg-danger">Da</span></td>
                                            <td>Jedinstvena šifra stavke (npr. PU-001)</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Grupa radova</strong></td>
                                            <td><span class="badge bg-danger">Da</span></td>
                                            <td>Izabrati iz kategorija radova</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Vrsta radova</strong></td>
                                            <td><span class="badge bg-warning">Opciono</span></td>
                                            <td>Detaljnija klasifikacija</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Pozicija radova</strong></td>
                                            <td><span class="badge bg-warning">Opciono</span></td>
                                            <td>Detaljniji nivo klasifikacije</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Podpozicija radova</strong></td>
                                            <td><span class="badge bg-warning">Opciono</span></td>
                                            <td>Najdetaljniji nivo klasifikacije</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Vrednost radova</strong></td>
                                            <td><span class="badge bg-warning">Opciono</span></td>
                                            <td>Planirana vrednost u RSD</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Datum početka IR</strong></td>
                                            <td><span class="badge bg-warning">Opciono</span></td>
                                            <td>Planirani početak izvođenja radova</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Datum završetka IR</strong></td>
                                            <td><span class="badge bg-warning">Opciono</span></td>
                                            <td>Planirani završetak izvođenja radova</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Napomene</strong></td>
                                            <td><span class="badge bg-warning">Opciono</span></td>
                                            <td>Dodatne informacije</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </li>
                        <li>Kliknite <span class="badge bg-primary">Sačuvaj</span></li>
                    </ol>

                    <div class="alert alert-info">
                        <i class="bi bi-lightbulb"></i> <strong>Automatsko kreiranje:</strong> Stavke plana mogu biti automatski kreirane iz Dinamike izvođenja kada potvrdite verziju dinamike!
                    </div>
                </div>
            </div>

            <!-- 4.0 Uloge i njihove nadležnosti -->
            <div class="card mb-4 shadow-sm border-warning">
                <div class="card-header bg-warning text-dark">
                    <h4 class="mb-0"><i class="bi bi-people"></i> 4. Uloge i nadležnosti</h4>
                </div>
                <div class="card-body">
                    <div class="accordion" id="rolesAccordion">
                        <!-- Admin/Superadmin -->
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#role1">
                                    <i class="bi bi-shield-fill-check text-danger me-2"></i> <strong>Admin / Superadmin</strong>
                                </button>
                            </h2>
                            <div id="role1" class="accordion-collapse collapse show" data-bs-parent="#rolesAccordion">
                                <div class="accordion-body">
                                    <h6 class="text-primary">Nadležnosti:</h6>
                                    <ul>
                                        <li>✅ Kreiranje novih stavki plana</li>
                                        <li>✅ Izmena svih podataka</li>
                                        <li>✅ Brisanje stavki</li>
                                        <li>✅ Upload dokumenata</li>
                                        <li>✅ Povezivanje sa tenderima</li>
                                        <li>✅ Odobravanje ponuda</li>
                                        <li>✅ Izvoz u Excel/PDF</li>
                                        <li>✅ Pregled Gantt dijagrama</li>
                                        <li>✅ Analiza pokrivenosti</li>
                                    </ul>
                                    <div class="alert alert-info mb-0">
                                        <i class="bi bi-info-circle"></i> Ima potpunu kontrolu nad svim funkcijama sistema
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Koordinator projekta -->
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#role2">
                                    <i class="bi bi-person-badge text-primary me-2"></i> <strong>Koordinator projekta</strong>
                                </button>
                            </h2>
                            <div id="role2" class="accordion-collapse collapse" data-bs-parent="#rolesAccordion">
                                <div class="accordion-body">
                                    <h6 class="text-primary">Nadležnosti:</h6>
                                    <ul>
                                        <li>✅ Kreiranje novih stavki plana</li>
                                        <li>✅ Izmena svih podataka</li>
                                        <li>✅ Brisanje stavki</li>
                                        <li>✅ Upload dokumenata</li>
                                        <li>✅ Povezivanje sa ponudama</li>
                                        <li>✅ Praćenje realizacije</li>
                                        <li>✅ Gantt i analiza</li>
                                    </ul>
                                    <h6 class="text-success mt-3">Tipični zadaci:</h6>
                                    <ol>
                                        <li>Kreiranje inicijalnog plana ugovaranja</li>
                                        <li>Praćenje rokova i realizacije</li>
                                        <li>Koordinacija sa službom nabavke</li>
                                        <li>Ažuriranje realnih datuma</li>
                                    </ol>
                                </div>
                            </div>
                        </div>

                        <!-- Rukovodilac službe nabavke -->
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#role3">
                                    <i class="bi bi-cart-check text-success me-2"></i> <strong>Rukovodilac službe nabavke</strong>
                                </button>
                            </h2>
                            <div id="role3" class="accordion-collapse collapse" data-bs-parent="#rolesAccordion">
                                <div class="accordion-body">
                                    <h6 class="text-primary">Nadležnosti:</h6>
                                    <ul>
                                        <li>✅ Kreiranje stavki plana</li>
                                        <li>✅ Izmena podataka</li>
                                        <li>✅ Povezivanje sa tenderima</li>
                                        <li>✅ Upload ponuda i analiza</li>
                                        <li>✅ Praćenje statusa ugovaranja</li>
                                        <li>✅ Pregled i izvoz</li>
                                    </ul>
                                    <h6 class="text-success mt-3">Tipični zadaci:</h6>
                                    <ol>
                                        <li>Priprema tendera na osnovu plana</li>
                                        <li>Prijem i analiza ponuda</li>
                                        <li>Upload odobrenih ponuda</li>
                                        <li>Praćenje zaključenja ugovora</li>
                                        <li>Ažuriranje vrednosti ugovorenih radova</li>
                                    </ol>
                                </div>
                            </div>
                        </div>

                        <!-- Direktor -->
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#role4">
                                    <i class="bi bi-building text-warning me-2"></i> <strong>Direktor / Izvršni direktor</strong>
                                </button>
                            </h2>
                            <div id="role4" class="accordion-collapse collapse" data-bs-parent="#rolesAccordion">
                                <div class="accordion-body">
                                    <h6 class="text-primary">Nadležnosti:</h6>
                                    <ul>
                                        <li>✅ Pregled celog plana</li>
                                        <li>✅ Gantt dijagram</li>
                                        <li>✅ Analiza pokrivenosti</li>
                                        <li>✅ Izvoz izveštaja</li>
                                        <li>✅ Odobravanje ponuda (na zahtev)</li>
                                    </ul>
                                    <h6 class="text-success mt-3">Tipični zadaci:</h6>
                                    <ol>
                                        <li>Nadzor nad procesom ugovaranja</li>
                                        <li>Analiza budžeta projekta</li>
                                        <li>Odobravanje kritičnih ponuda</li>
                                        <li>Praćenje ukupne realizacije</li>
                                    </ol>
                                </div>
                            </div>
                        </div>

                        <!-- Ostale uloge -->
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#role5">
                                    <i class="bi bi-eye text-secondary me-2"></i> <strong>Ostale uloge (Pregled)</strong>
                                </button>
                            </h2>
                            <div id="role5" class="accordion-collapse collapse" data-bs-parent="#rolesAccordion">
                                <div class="accordion-body">
                                    <h6 class="text-primary">Nadležnosti:</h6>
                                    <ul>
                                        <li>👁️ Pregled plana ugovaranja</li>
                                        <li>👁️ Pregled Gantt dijagrama</li>
                                        <li>👁️ Pregled dokumenata</li>
                                        <li>❌ Bez prava izmene</li>
                                    </ul>
                                    <p class="mb-0"><strong>Uloge:</strong> Projektant, Inženjer, Tehnički direktor, Project Manager, itd.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 5.0 Radni tok -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-info text-white">
                    <h4 class="mb-0"><i class="bi bi-arrow-repeat"></i> 5. Tipičan radni tok</h4>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-12">
                            <ol class="list-group list-group-numbered">
                                <li class="list-group-item d-flex align-items-start">
                                    <div class="ms-2 me-auto">
                                        <div class="fw-bold">Kreiranje dinamike izvođenja</div>
                                        <small class="text-muted">Koordinator projekta kreira dinamiku sa detaljnim aktivnostima</small>
                                    </div>
                                    <span class="badge bg-primary rounded-pill">Koordinator</span>
                                </li>
                                <li class="list-group-item d-flex align-items-start">
                                    <div class="ms-2 me-auto">
                                        <div class="fw-bold">Potvrda verzije dinamike</div>
                                        <small class="text-muted">Sistem automatski kreira stavke plana ugovaranja grupisane po šifri</small>
                                    </div>
                                    <span class="badge bg-success rounded-pill">Automatski</span>
                                </li>
                                <li class="list-group-item d-flex align-items-start">
                                    <div class="ms-2 me-auto">
                                        <div class="fw-bold">Dopuna plana</div>
                                        <small class="text-muted">Ručno dodavanje dodatnih stavki ili izmena postojećih</small>
                                    </div>
                                    <span class="badge bg-primary rounded-pill">Koordinator</span>
                                </li>
                                <li class="list-group-item d-flex align-items-start">
                                    <div class="ms-2 me-auto">
                                        <div class="fw-bold">Kreiranje tendera</div>
                                        <small class="text-muted">Služba nabavke pravi tender za određene stavke plana</small>
                                    </div>
                                    <span class="badge bg-warning text-dark rounded-pill">Nabavka</span>
                                </li>
                                <li class="list-group-item d-flex align-items-start">
                                    <div class="ms-2 me-auto">
                                        <div class="fw-bold">Prijem ponuda</div>
                                        <small class="text-muted">Kooperanti dostavljaju ponude kroz sistem</small>
                                    </div>
                                    <span class="badge bg-secondary rounded-pill">Kooperanti</span>
                                </li>
                                <li class="list-group-item d-flex align-items-start">
                                    <div class="ms-2 me-auto">
                                        <div class="fw-bold">Analiza i upload dokumenata</div>
                                        <small class="text-muted">Upload odobrene ponude i analize u plan ugovaranja</small>
                                    </div>
                                    <span class="badge bg-warning text-dark rounded-pill">Nabavka</span>
                                </li>
                                <li class="list-group-item d-flex align-items-start">
                                    <div class="ms-2 me-auto">
                                        <div class="fw-bold">Zaključenje ugovora</div>
                                        <small class="text-muted">Ažuriranje statusa i ugovorenih vrednosti</small>
                                    </div>
                                    <span class="badge bg-warning text-dark rounded-pill">Nabavka</span>
                                </li>
                                <li class="list-group-item d-flex align-items-start">
                                    <div class="ms-2 me-auto">
                                        <div class="fw-bold">Praćenje realizacije</div>
                                        <small class="text-muted">Ažuriranje realnih datuma početka i završetka radova</small>
                                    </div>
                                    <span class="badge bg-primary rounded-pill">Koordinator</span>
                                </li>
                            </ol>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 6.0 Gantt dijagram -->
            <div class="card mb-4 shadow-sm border-success">
                <div class="card-header bg-success text-white">
                    <h4 class="mb-0"><i class="bi bi-bar-chart-line"></i> 6. Gantt dijagram</h4>
                </div>
                <div class="card-body">
                    <p class="lead">Gantt prikaz omogućava vizualizaciju vremenske dinamike svih stavki plana.</p>

                    <h5 class="text-success mt-3"><i class="bi bi-eye"></i> Šta prikazuje:</h5>
                    <ul class="mb-3">
                        <li><strong>Planirani rokovi</strong> - bela linija (baseline)</li>
                        <li><strong>Realni rokovi</strong> - obojene trake sa statusom</li>
                        <li><strong>Cene</strong> - ugovorena i realizovana vrednost</li>
                        <li><strong>Status</strong> - vizuelne oznake (planirano, u toku, završeno)</li>
                        <li><strong>Istorija pomeranja</strong> - prikaz prethodnih verzija datuma</li>
                    </ul>

                    <h5 class="text-success mt-3"><i class="bi bi-palette"></i> Boje statusa:</h5>
                    <div class="row">
                        <div class="col-md-6">
                            <ul class="list-group">
                                <li class="list-group-item d-flex align-items-center">
                                    <span class="badge bg-secondary me-2" style="width: 60px;">Planirano</span>
                                    Još nije počelo
                                </li>
                                <li class="list-group-item d-flex align-items-center">
                                    <span class="badge bg-warning text-dark me-2" style="width: 60px;">U toku</span>
                                    Aktivno izvođenje
                                </li>
                                <li class="list-group-item d-flex align-items-center">
                                    <span class="badge bg-success me-2" style="width: 60px;">Završeno</span>
                                    Radovi završeni
                                </li>
                            </ul>
                        </div>
                    </div>

                    <div class="alert alert-info mt-3 mb-0">
                        <i class="bi bi-lightbulb"></i> <strong>Preporuka:</strong> Redovno ažurirajte realne datume kako bi Gantt dijagram bio što precizniji.
                        Praćenje količina iz odobrene ponude kooperanta (uvoz Excela, unos po mesecu,
                        zatvaranje pozicija, višak na Ganttu):
                        <a href="{{ route('uputstvo.pracenje-kolicina-gantt') }}">Uputstvo — Gantt količine</a>.
                    </div>
                </div>
            </div>

            <!-- 7.0 Analiza pokrivenosti -->
            <div class="card mb-4 shadow-sm border-warning">
                <div class="card-header bg-warning text-dark">
                    <h4 class="mb-0"><i class="bi bi-pie-chart"></i> 7. Analiza pokrivenosti plana</h4>
                </div>
                <div class="card-body">
                    <p class="lead">Alat za analizu pokazuje koliko je dinamika izvođenja pokrivena planom ugovaranja.</p>

                    <h5 class="text-warning mt-3"><i class="bi bi-check2-all"></i> Šta analizira:</h5>
                    <ul class="mb-3">
                        <li>Aktivnosti iz dinamike koje <strong>imaju</strong> odgovarajuću stavku u planu</li>
                        <li>Aktivnosti koje <strong>nemaju</strong> pokrivenost (crvena boja)</li>
                        <li>Procenat pokrivenosti po grupama radova</li>
                        <li>Ukupan broj pokrivenih vs. nepokrivenih stavki</li>
                    </ul>

                    <h5 class="text-warning mt-3"><i class="bi bi-exclamation-triangle"></i> Kako koristiti:</h5>
                    <ol class="mb-0">
                        <li>Idi na tab <span class="badge bg-warning">Analiza</span></li>
                        <li>Sistem prikazuje sve stavke sa statusom pokrivenosti</li>
                        <li>Crvene stavke = nedostaju u planu ugovaranja</li>
                        <li>Zelene stavke = pokrivene planom</li>
                        <li>Klikni na nepokrivenu stavku da je dodaš u plan</li>
                    </ol>
                </div>
            </div>

            <!-- 8.0 Dokumenta -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-secondary text-white">
                    <h4 class="mb-0"><i class="bi bi-paperclip"></i> 8. Upload dokumenata</h4>
                </div>
                <div class="card-body">
                    <p>Za svaku stavku plana možete priložiti dokumente:</p>

                    <div class="table-responsive">
                        <table class="table table-bordered">
                            <thead class="table-light">
                                <tr>
                                    <th>Tip dokumenta</th>
                                    <th>Opis</th>
                                    <th>Kada se dodaje</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><strong>Odobrena ponuda</strong></td>
                                    <td>Skenirana ponuda kooperanta koja je izabrana</td>
                                    <td>Nakon analize ponuda i izbora</td>
                                </tr>
                                <tr>
                                    <td><strong>Analiza ponuda</strong></td>
                                    <td>Excel ili dokument sa upoređenjem ponuda</td>
                                    <td>Pre odluke o izboru kooperanta</td>
                                </tr>
                                <tr>
                                    <td><strong>Ugovor</strong></td>
                                    <td>Potpisan ugovor sa kooperantom</td>
                                    <td>Nakon zaključenja ugovora</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="alert alert-success">
                        <i class="bi bi-cloud-upload"></i> <strong>Automatsko skladištenje:</strong> Svi fajlovi se čuvaju na Google Drive-u projekta u strukturi foldera "Administracija → Ponude"
                    </div>
                </div>
            </div>

            <!-- 9.0 Najbolje prakse -->
            <div class="card mb-4 shadow-sm border-primary">
                <div class="card-header bg-light">
                    <h4 class="mb-0 text-primary"><i class="bi bi-star"></i> 9. Najbolje prakse</h4>
                </div>
                <div class="card-body">
                    <ul class="list-group list-group-flush">
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Redovno ažurirajte plan</strong> - što pre ažurirate realne datume, to je praćenje preciznije
                        </li>
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Koristite automatsko kreiranje</strong> - potvrdom verzije dinamike automatski se kreira plan
                        </li>
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Dokumentujte ponude</strong> - uvek priložite odobrenu ponudu i analizu
                        </li>
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Pratite Gantt</strong> - redovno proveravajte vizuelni prikaz za lakše uočavanje zakašnjenja
                        </li>
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Analizirajte pokrivenost</strong> - pre kreiranja tendera proverite analizu pokrivenosti
                        </li>
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Jasne šifre</strong> - koristite logične šifre koje odgovaraju kategorijama radova
                        </li>
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Koordinacija</strong> - koordinator i služba nabavke treba da blisko sarađuju
                        </li>
                    </ul>
                </div>
            </div>

            <!-- 10.0 Česte greške -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-danger text-white">
                    <h4 class="mb-0"><i class="bi bi-x-octagon"></i> 10. Česte greške</h4>
                </div>
                <div class="card-body">
                    <div class="accordion" id="errorsAccordion">
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#error1">
                                    <i class="bi bi-exclamation-circle text-danger me-2"></i> Ne ažuriraju se realni datumi
                                </button>
                            </h2>
                            <div id="error1" class="accordion-collapse collapse show" data-bs-parent="#errorsAccordion">
                                <div class="accordion-body">
                                    <p><strong>Problem:</strong> Gantt dijagram ne prikazuje tačno stanje jer realni datumi nisu ažurirani</p>
                                    <p><strong>Rešenje:</strong> Redovno (nedeljno) ažurirajte realne datume početka i kraja radova</p>
                                </div>
                            </div>
                        </div>
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#error2">
                                    <i class="bi bi-exclamation-circle text-danger me-2"></i> Duplikati stavki
                                </button>
                            </h2>
                            <div id="error2" class="accordion-collapse collapse" data-bs-parent="#errorsAccordion">
                                <div class="accordion-body">
                                    <p><strong>Problem:</strong> Iste stavke su kreirane i ručno i iz dinamike</p>
                                    <p><strong>Rešenje:</strong> Pre ručnog dodavanja proverite da li stavka već postoji. Koristite jedinstvene šifre.</p>
                                </div>
                            </div>
                        </div>
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#error3">
                                    <i class="bi bi-exclamation-circle text-danger me-2"></i> Nedostaju dokumenta
                                </button>
                            </h2>
                            <div id="error3" class="accordion-collapse collapse" data-bs-parent="#errorsAccordion">
                                <div class="accordion-body">
                                    <p><strong>Problem:</strong> Ponude i analize nisu priložene uz stavke</p>
                                    <p><strong>Rešenje:</strong> Odmah nakon izbora ponude uploadujte je u plan. Ne čekajte da se svi ugovori završe.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick links -->
            <div class="card border-primary shadow-sm">
                <div class="card-body text-center">
                    <h5 class="text-primary"><i class="bi bi-link-45deg"></i> Korisni linkovi</h5>
                    <div class="row mt-3">
                        <div class="col-md-4 mb-2">
                            <a href="{{ route('uputstvo.import-dinamike') }}" class="btn btn-sm btn-warning btn-outline-dark w-100" target="_blank">
                                <i class="bi bi-file-excel"></i> Uputstvo za Dinamiku
                            </a>
                        </div>
                        <div class="col-md-4 mb-2">
                            <a href="{{ route('uputstvo.kreiranje-kategorija') }}" class="btn btn-sm btn-warning btn-outline-dark w-100" target="_blank">
                                <i class="bi bi-folder-gear"></i> Kreiranje Kategorija
                            </a>
                        </div>
                        <div class="col-md-4 mb-2">
                            <a href="{{ route('dashboard') }}" class="btn btn-sm btn-warning btn-outline-dark w-100">
                                <i class="bi bi-house"></i> Dashboard
                            </a>
                        </div>
                    </div>
                    <p class="text-muted mt-3 mb-0 small">Za dodatna pitanja, obratite se koordinatoru projekta ili administratoru.</p>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    // Enable tooltips
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl)
    })
</script>
@endpush
@endsection
