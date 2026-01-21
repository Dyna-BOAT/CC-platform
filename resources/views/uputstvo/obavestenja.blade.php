@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            <!-- Header -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1 class="h3 text-dark">
                    <i class="bi bi-bell"></i> Uputstvo - Sistem obaveštenja
                </h1>
                <a href="{{ route('dashboard') }}" class="btn btn-secondary">
                    <i class="bi bi-arrow-left"></i> Nazad
                </a>
            </div>

            <!-- 1.0 Uvod -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning">
                    <h4 class="mb-0"><i class="bi bi-info-circle"></i> 1. Šta su obaveštenja?</h4>
                </div>
                <div class="card-body">
                    <p class="lead">Sistem obaveštenja omogućava korisnicima da u realnom vremenu dobijaju informacije o važnim događajima na projektima.</p>
                    
                    <div class="">
                        <i class="bi bi-diagram-3"></i> <strong>Osnovne karakteristike:</strong>
                        <ul class="mb-0 mt-2">
                            <li>Automatsko obaveštavanje o važnim promenama na projektima</li>
                            <li>Notifikacije se čuvaju u bazi i mogu se pregledati naknadno</li>
                            <li>Svaki korisnik vidi samo svoje notifikacije</li>
                            <li>Podela na pročitane i nepročitane notifikacije</li>
                            <li>Opciono slanje email obaveštenja (kada je konfigurisano)</li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- 2.0 Vrste obaveštenja -->
            <div class="card mb-4 shadow-sm border-primary">
                <div class="card-header bg-warning">
                    <h4 class="mb-0"><i class="bi bi-list-check"></i> 2. Vrste obaveštenja</h4>
                </div>
                <div class="card-body">
                    <h5 class="text-dark mt-3"><i class="bi bi-calendar-check"></i> 2.1 Dinamika izvođenja</h5>
                    <div class="table-responsive">
                        <table class="table table-bordered">
                            <thead class="table-light">
                                <tr>
                                    <th>Događaj</th>
                                    <th>Ko prima</th>
                                    <th>Sadržaj</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><strong>Potvrđena verzija dinamike</strong></td>
                                    <td>
                                        <ul class="mb-0">
                                            <li>Koordinator projekta</li>
                                            <li>Planer</li>
                                            <li>Admin/Superadmin</li>
                                        </ul>
                                    </td>
                                    <td>
                                        <ul class="mb-0">
                                            <li>Naziv projekta</li>
                                            <li>Broj verzije</li>
                                            <li>Broj stavki</li>
                                            <li>Ko je potvrdio</li>
                                            <li>Datum i vreme</li>
                                            <li>Link ka dinamici</li>
                                        </ul>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <h5 class="text-dark mt-4"><i class="bi bi-file-text"></i> 2.2 Tenderi i ponude</h5>
                    <div class="alert alert-secondary">
                        <i class="bi bi-info-circle"></i> <em>Obaveštenja za tendere i ponude će biti dostupna uskoro.</em>
                    </div>

                    <h5 class="text-dark mt-4"><i class="bi bi-cash-stack"></i> 2.3 Računi</h5>
                    <div class="alert alert-secondary">
                        <i class="bi bi-info-circle"></i> <em>Obaveštenja za ulazne i izlazne račune će biti dostupna uskoro.</em>
                    </div>

                    <h5 class="text-dark mt-4"><i class="bi bi-cash-stack"></i> 2.4 Nabavka</h5>
                    <div class="alert alert-secondary">
                        <i class="bi bi-info-circle"></i> <em>Obaveštenja za nabavke materijala će biti dostupna uskoro.</em>
                    </div>
                </div>
            </div>

            <!-- 3.0 Kako primati obaveštenja -->
            <div class="card mb-4 shadow-sm border-success">
                <div class="card-header bg-success text-white">
                    <h4 class="mb-0"><i class="bi bi-person-check"></i> 3. Ko prima obaveštenja?</h4>
                </div>
                <div class="card-body">
                    <p class="lead">Obaveštenja se šalju automatski korisnicima prema njihovoj ulozi i poziciji na projektu.</p>

                    <h5 class="text-success mt-3"><i class="bi bi-diagram-3"></i> 3.1 Matrica komunikacije</h5>
                    <p>Većina obaveštenja se bazira na <strong>Matrici komunikacije projekta</strong>:</p>
                    <ul>
                        <li><strong>Koordinator projekta</strong> - prima sva važna obaveštenja o dinamici, planu ugovaranja, tenderima</li>
                        <li><strong>Planer</strong> - prima obaveštenja o dinamici izvođenja i planu ugovaranja</li>
                        <li><strong>Služba nabavke</strong> - prima obaveštenja o tenderima i ponudama</li>
                    </ul>

                    <div class="alert alert-warning mt-3">
                        <i class="bi bi-exclamation-triangle"></i> <strong>Važno:</strong> Da biste primali obaveštenja za određeni projekat, morate biti upisani u Matricu komunikacije tog projekta sa odgovarajućom ulogom!
                    </div>

                    <h5 class="text-success mt-4"><i class="bi bi-shield-check"></i> 3.2 Admin i Superadmin</h5>
                    <p>Korisnici sa ulogom <strong>Admin</strong> ili <strong>Superadmin</strong> automatski primaju sva obaveštenja za sve projekte, bez obzira na Matricu komunikacije.</p>
                </div>
            </div>

            <!-- 4.0 Kako pregledati obaveštenja -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning">
                    <h4 class="mb-0"><i class="bi bi-eye"></i> 4. Pregled obaveštenja</h4>
                </div>
                <div class="card-body">
                    <h5 class="text-dark mt-3"><i class="bi bi-bell-fill"></i> 4.1 Ikonica za obaveštenja</h5>
                    <p>U gornjem desnom uglu navigacije nalazi se ikonica zvona <i class="bi bi-bell"></i> koja prikazuje:</p>
                    <ul>
                        <li><span class="badge bg-danger">Broj</span> - Crveni badge sa brojem nepročitanih obaveštenja</li>
                        <li>Klikom na ikonicu otvara se dropdown sa poslednjim obaveštenjima</li>
                    </ul>

                    <h5 class="text-dark mt-4"><i class="bi bi-list-ul"></i> 4.2 Lista obaveštenja</h5>
                    <ol>
                        <li>Kliknite na ikonicu zvona <i class="bi bi-bell"></i> u navigaciji</li>
                        <li>Videćete listu poslednjih obaveštenja</li>
                        <li>Nepročitana obaveštenja su <strong>boldirana</strong></li>
                        <li>Kliknite na obaveštenje da ga pročitate i otvorite povezani link</li>
                        <li>Kliknite "Vidi sva obaveštenja" za kompletan prikaz</li>
                    </ol>

                    <h5 class="text-dark mt-4"><i class="bi bi-check2-all"></i> 4.3 Označavanje kao pročitano</h5>
                    <p>Obaveštenje se automatski označava kao pročitano kada:</p>
                    <ul>
                        <li>Kliknete na njega u dropdown listi</li>
                        <li>Otvorite povezani link</li>
                    </ul>

                    <div class="alert alert-info mt-3">
                        <i class="bi bi-lightbulb"></i> <strong>Savet:</strong> Možete označiti sva obaveštenja kao pročitana klikom na dugme "Označi sve kao pročitano" u dropdown listi.
                    </div>
                </div>
            </div>

            <!-- 5.0 Email obaveštenja -->
            <div class="card mb-4 shadow-sm border-warning">
                <div class="card-header bg-warning">
                    <h4 class="mb-0"><i class="bi bi-envelope"></i> 5. Email obaveštenja</h4>
                </div>
                <div class="card-body">
                    <p class="lead">Pored obaveštenja u sistemu, možete primati i email obaveštenja na vašu email adresu.</p>

                    <div class="alert alert-secondary">
                        <i class="bi bi-info-circle"></i> <strong>Status:</strong> Email obaveštenja su trenutno onemogućena. Kada administrator konfiguriše mail server, biće automatski aktivirana.
                    </div>

                    <h5 class="text-dark mt-3"><i class="bi bi-gear"></i> 5.1 Podešavanje email obaveštenja</h5>
                    <p>Kada email obaveštenja budu aktivna, moći ćete:</p>
                    <ul>
                        <li>Uključiti/isključiti email obaveštenja u postavkama profila</li>
                        <li>Odabrati koje vrste događaja želite da primite na email</li>
                        <li>Podesiti koliko često želite da primite zbirna obaveštenja</li>
                    </ul>

                    <h5 class="text-dark mt-4"><i class="bi bi-envelope-check"></i> 5.2 Sadržaj email obaveštenja</h5>
                    <p>Email obaveštenja sadrže:</p>
                    <ul>
                        <li>Naziv projekta i događaja</li>
                        <li>Ključne informacije o događaju</li>
                        <li>Direktan link ka relevantnoj stranici u sistemu</li>
                        <li>Datum i vreme događaja</li>
                        <li>Ko je pokrenuo događaj</li>
                    </ul>
                </div>
            </div>

            <!-- 6.0 Primeri obaveštenja -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-secondary text-white">
                    <h4 class="mb-0"><i class="bi bi-card-text"></i> 6. Primeri obaveštenja</h4>
                </div>
                <div class="card-body">
                    <h5 class="text-secondary mt-3"><i class="bi bi-1-circle"></i> Primer 1: Potvrđena verzija dinamike</h5>
                    <div class="card border-primary">
                        <div class="card-body">
                            <h6 class="card-title"><i class="bi bi-calendar-check text-dark"></i> Potvrđena verzija 2 dinamike izvođenja - Projekat ABC</h6>
                            <p class="card-text mb-1"><strong>Verzija:</strong> 2</p>
                            <p class="card-text mb-1"><strong>Broj stavki:</strong> 45</p>
                            <p class="card-text mb-1"><strong>Potvrdio:</strong> Marko Marković</p>
                            <p class="card-text mb-1"><strong>Datum:</strong> 21.01.2026 14:30</p>
                            <a href="#" class="btn btn-sm btn-primary mt-2">Pogledaj dinamiku</a>
                        </div>
                        <div class="card-footer text-muted">
                            <small><i class="bi bi-clock"></i> Prije 5 minuta</small>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 7.0 Najbolje prakse -->
            <div class="card mb-4 shadow-sm border-primary">
                <div class="card-header bg-warning">
                    <h4 class="mb-0 text-dark"><i class="bi bi-star"></i> 7. Najbolje prakse</h4>
                </div>
                <div class="card-body">
                    <ul class="list-group list-group-flush">
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Redovno proveravajte obaveštenja</strong> - pregledajte obaveštenja nekoliko puta dnevno
                        </li>
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Reagujte brzo</strong> - kada primite obaveštenje o potvrđenoj dinamici, odmah pregledajte izmene
                        </li>
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Označavajte kao pročitano</strong> - da bi lista bila pregledna i znali šta ste već videli
                        </li>
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Ažurirajte Matricu komunikacije</strong> - uvek ažurirajte matricu kada se menjaju odgovornosti na projektu
                        </li>
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Proverite email adresu</strong> - osigurajte da je vaša email adresa tačna u profilu
                        </li>
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Ne ignorišite obaveštenja</strong> - svako obaveštenje označava važan događaj koji zahteva vašu pažnju
                        </li>
                    </ul>
                </div>
            </div>

            <!-- 8.0 Česta pitanja -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning">
                    <h4 class="mb-0"><i class="bi bi-question-circle"></i> 8. Česta pitanja (FAQ)</h4>
                </div>
                <div class="card-body">
                    <div class="accordion" id="faqAccordion">
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#faq1">
                                    Zašto ne primam obaveštenja?
                                </button>
                            </h2>
                            <div id="faq1" class="accordion-collapse collapse show" data-bs-parent="#faqAccordion">
                                <div class="accordion-body">
                                    <p><strong>Mogući razlozi:</strong></p>
                                    <ul>
                                        <li>Niste upisani u Matricu komunikacije projekta</li>
                                        <li>Vaša uloga u Matrici komunikacije nije tačna</li>
                                        <li>Nemate povezan korisnički nalog (user_id) u Matrici komunikacije</li>
                                        <li>Nemate odgovarajuće dozvole u sistemu</li>
                                    </ul>
                                    <p><strong>Rešenje:</strong> Kontaktirajte koordinatora projekta ili administratora da vas dodaju u Matricu komunikacije sa odgovarajućom ulogom.</p>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq2">
                                    Kako da obrišem obaveštenja?
                                </button>
                            </h2>
                            <div id="faq2" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                                <div class="accordion-body">
                                    <p>Trenutno nije moguće ručno brisati pojedinačna obaveštenja. Sva obaveštenja se čuvaju u sistemu radi evidencije.</p>
                                    <p>Možete ih označiti kao pročitana da bi nestala iz liste nepročitanih.</p>
                                    <p><em>Funkcionalnost brisanja obaveštenja će biti dodata u budućim verzijama.</em></p>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq3">
                                    Mogu li isključiti obaveštenja?
                                </button>
                            </h2>
                            <div id="faq3" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                                <div class="accordion-body">
                                    <p>U sistemu obaveštenja ne mogu se potpuno isključiti jer su kritična za komunikaciju na projektu.</p>
                                    <p>Kada budu aktivna email obaveštenja, moći ćete isključiti samo email notifikacije, ali obaveštenja u sistemu će i dalje biti prisutna.</p>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq4">
                                    Koliko dugo se čuvaju obaveštenja?
                                </button>
                            </h2>
                            <div id="faq4" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                                <div class="accordion-body">
                                    <p>Obaveštenja se čuvaju trajno u bazi podataka.</p>
                                    <p>Možete pregledati sva prethodna obaveštenja u bilo kom trenutku kroz stranicu "Sva obaveštenja".</p>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq5">
                                    Šta ako ne vidim novo obaveštenje?
                                </button>
                            </h2>
                            <div id="faq5" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                                <div class="accordion-body">
                                    <p>Pokušajte sledeće:</p>
                                    <ol>
                                        <li>Osvežite stranicu (F5)</li>
                                        <li>Proverite da li ste prijavljeni kao ispravan korisnik</li>
                                        <li>Proverite Matricu komunikacije projekta</li>
                                        <li>Kontaktirajte administratora ako problem traje</li>
                                    </ol>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick links -->
            <div class="card border-dark shadow-sm">
                <div class="card-body text-center">
                    <h5 class="text-dark">Korisni linkovi</h5>
                    <div class="row mt-3">
                        <div class="col-md-4 mb-2">
                            <a href="{{ route('uputstvo.import-dinamike') }}" class="btn btn-sm btn-warning btn-outline-dark w-100" target="_blank">
                                <i class="bi bi-file-excel"></i> Uputstvo za Dinamiku
                            </a>
                        </div>
                        <div class="col-md-4 mb-2">
                            <a href="{{ route('uputstvo.plan-ugovaranja') }}" class="btn btn-sm btn-warning btn-outline-dark w-100" target="_blank">
                                <i class="bi bi-file-earmark-check"></i> Plan Ugovaranja
                            </a>
                        </div>
                        <div class="col-md-4 mb-2">
                            <a href="{{ route('dashboard') }}" class="btn btn-sm btn-warning btn-outline-dark w-100">
                                <i class="bi bi-house"></i> Dashboard
                            </a>
                        </div>
                    </div>
                    <p class="text-muted mt-3 mb-0 small">Za dodatna pitanja o obaveštenjima, obratite se administratoru sistema.</p>
                </div>
            </div>

            <!-- Korisni linkovi -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning">
                    <h4 class="mb-0"><i class="bi bi-link-45deg"></i> Korisni linkovi</h4>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <div class="card h-100 border-warning">
                                <div class="card-body">
                                    <h5 class="card-title"><i class="bi bi-bell-fill text-warning"></i> Obaveštenja</h5>
                                    <p class="card-text small">Pregledajte sva primljena obaveštenja i upravljajte njihovim statusom.</p>
                                    <a href="{{ route('notifications.index') }}" class="btn btn-sm btn-warning">
                                        <i class="bi bi-arrow-right-circle"></i> Idi na obaveštenja
                                    </a>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <div class="card h-100 border-primary">
                                <div class="card-body">
                                    <h5 class="card-title"><i class="bi bi-file-earmark-check text-primary"></i> Plan Ugovaranja</h5>
                                    <p class="card-text small">Pristupite glavnom modulu za upravljanje planom ugovaranja.</p>
                                    <a href="{{ route('uputstvo.plan-ugovaranja') }}" class="btn btn-sm btn-primary">
                                        <i class="bi bi-arrow-right-circle"></i> Uputstvo za Plan
                                    </a>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <div class="card h-100 border-success">
                                <div class="card-body">
                                    <h5 class="card-title"><i class="bi bi-calendar-event text-success"></i> Dinamika izvođenja</h5>
                                    <p class="card-text small">Upravljajte dinamikom izvođenja radova i verzijama.</p>
                                    <a href="{{ route('dashboard') }}" class="btn btn-sm btn-success">
                                        <i class="bi bi-arrow-right-circle"></i> Projekti
                                    </a>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <div class="card h-100 border-info">
                                <div class="card-body">
                                    <h5 class="card-title"><i class="bi bi-people-fill text-info"></i> Matrica komunikacije</h5>
                                    <p class="card-text small">Podešavanje ko prima obaveštenja za svaki projekat.</p>
                                    <a href="{{ route('dashboard') }}" class="btn btn-sm btn-info">
                                        <i class="bi bi-arrow-right-circle"></i> Dashboard
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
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
