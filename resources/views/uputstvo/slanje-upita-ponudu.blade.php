@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="row justify-content-center">
        <div class="col-lg-11 col-xl-10">
            <div class="card shadow-sm">
                <div class="card-header bg-info text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h4 class="mb-0"><i class="bi bi-envelope-plus"></i> Uputstvo: Slanje upita za ponudu</h4>
                    <a href="{{ route('uputstvo.index') }}" class="btn btn-sm btn-light">← Sva uputstva</a>
                </div>
                <div class="card-body">
                    <p class="lead mb-3">
                        Ovo uputstvo opisuje kako se u aplikaciji šalju <strong>upiti za ponudu</strong> kooperantima
                        (poslovnim partnerima) putem e-maila. Upit se evidentira u <strong>Listi upita i ponuda</strong>
                        za odgovarajući tender i projekat.
                    </p>

                    <div class="alert alert-warning py-2 mb-4">
                        <strong>Preduslov:</strong> u korisničkom profilu mora biti povezan <strong>Gmail nalog</strong>
                        (OAuth). Slanje ide preko naloga ulogovanog korisnika. Potpis i aktivan kompanijski šablon
                        dodaju se automatski u telo poruke.
                    </div>

                    <div class="accordion" id="slanjeUpitaAccordion">

                        {{-- 1) Tri načina pristupa --}}
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="su-h-pristup">
                                <button class="accordion-button" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#su-c-pristup" aria-expanded="true" aria-controls="su-c-pristup">
                                    1) Odakle se otvara forma za slanje upita
                                </button>
                            </h2>
                            <div id="su-c-pristup" class="accordion-collapse collapse show"
                                 aria-labelledby="su-h-pristup" data-bs-parent="#slanjeUpitaAccordion">
                                <div class="accordion-body">
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Način</th>
                                                    <th>Gde</th>
                                                    <th>Ko ima pristup</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td><strong>Globalna forma</strong></td>
                                                    <td>
                                                        <a href="{{ route('upit-ponuda.global') }}">Kontrolni panel</a>
                                                        → dugme <code>Slanje upita za ponudu</code>
                                                        <br><span class="text-muted small">URL: <code>/posalji-upit-ponudu</code></span>
                                                    </td>
                                                    <td>Admin, superadmin i direktori (izvršni, tehnički, operativni, zamenik i sl.)</td>
                                                </tr>
                                                <tr>
                                                    <td><strong>Po projektu</strong></td>
                                                    <td>
                                                        <a href="{{ route('projects.index') }}">Lista projekata</a>
                                                        → dugme <code>Slanje upita za ponudu</code> na kartici projekta
                                                    </td>
                                                    <td>Korisnici koji imaju pristup listi projekata i tenderu vezanom za projekat</td>
                                                </tr>
                                                <tr>
                                                    <td><strong>Po tenderu</strong></td>
                                                    <td>
                                                        <a href="{{ route('tenders.index') }}">Lista tendera</a>
                                                        → <code>Pošalji upite</code> na kartici tendera
                                                        <br>ili <strong>Lista upita i ponuda</strong> → <code>+ Novi upit</code>
                                                    </td>
                                                    <td>Tim koji radi na tenderu (vidi i
                                                        <a href="{{ route('uputstvo.tender-evidencija') }}">Evidencija tendera</a>)
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <p class="mt-3 mb-0 text-muted small">
                                        Globalna i forma po projektu koriste <strong>istu sadržinu forme</strong> (tip upita, kategorije, partneri, mejl).
                                        Razlika je u tome kako birate projekat/tender.
                                    </p>
                                </div>
                            </div>
                        </div>

                        {{-- 2) Globalna forma --}}
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="su-h-global">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#su-c-global" aria-expanded="false" aria-controls="su-c-global">
                                    2) Globalna forma (svi aktivni projekti)
                                </button>
                            </h2>
                            <div id="su-c-global" class="accordion-collapse collapse"
                                 aria-labelledby="su-h-global" data-bs-parent="#slanjeUpitaAccordion">
                                <div class="accordion-body">
                                    <ol class="mb-3">
                                        <li>Otvorite <a href="{{ route('upit-ponuda.global') }}">Slanje upita za ponudu</a> sa kontrolnog panela.</li>
                                        <li>U padajućoj listi <strong>Aktivan projekat</strong> izaberite projekat.
                                            Prikazuju se samo projekti sa statusom <em>aktivan</em> i povezanim tenderom.</li>
                                        <li>Forma se učitava za taj projekat (tender, tenderska dokumentacija, <code>project_id</code>).</li>
                                        <li>Popunite formu (vidi sekciju 4) i kliknite <code>Pošalji upite</code>.</li>
                                    </ol>
                                    <h6 class="mt-3">Pretraga svih upita i ponuda</h6>
                                    <p class="mb-0">
                                        Ispod forme nalazi se kartica <strong>Pretraga svih upita i ponuda</strong> sa filterima
                                        po projektu, kooperantu, kategoriji radova, statusu, tipu angažovanja, pošiljaocu i datumu.
                                        Korisno za pregled istorije na nivou cele kompanije, ne samo jednog tendera.
                                    </p>
                                </div>
                            </div>
                        </div>

                        {{-- 3) Forma po projektu --}}
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="su-h-projekat">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#su-c-projekat" aria-expanded="false" aria-controls="su-c-projekat">
                                    3) Slanje upita po projektu
                                </button>
                            </h2>
                            <div id="su-c-projekat" class="accordion-collapse collapse"
                                 aria-labelledby="su-h-projekat" data-bs-parent="#slanjeUpitaAccordion">
                                <div class="accordion-body">
                                    <ol class="mb-3">
                                        <li>Idite na <a href="{{ route('projects.index') }}">Listu projekata</a>.</li>
                                        <li>Na kartici projekta koji ima povezan tender kliknite
                                            <code>Slanje upita za ponudu</code>.</li>
                                        <li>Otvara se forma za tender tog projekta; <code>project_id</code> se automatski vezuje
                                            za izabrani projekat (fajlovi upita idu u odgovarajući folder na Drive-u).</li>
                                        <li>Popunite formu i pošaljite upite.</li>
                                    </ol>
                                    <p class="mb-0">
                                        Ovaj put koriste referenti i ostali članovi tima koji rade na konkretnom projektu,
                                        bez potrebe za globalnim pristupom sa kontrolnog panela.
                                    </p>
                                </div>
                            </div>
                        </div>

                        {{-- 4) Popunjavanje forme --}}
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="su-h-forma">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#su-c-forma" aria-expanded="false" aria-controls="su-c-forma">
                                    4) Popunjavanje forme — korak po korak
                                </button>
                            </h2>
                            <div id="su-c-forma" class="accordion-collapse collapse"
                                 aria-labelledby="su-h-forma" data-bs-parent="#slanjeUpitaAccordion">
                                <div class="accordion-body">
                                    <h6 class="text-primary">4.1 Tip upita (obavezno — tačno jedna opcija)</h6>
                                    <div class="table-responsive mb-3">
                                        <table class="table table-sm table-bordered align-middle">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Opcija</th>
                                                    <th>Šta se prikazuje u formi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td><strong>Materijal</strong></td>
                                                    <td>Pretraga i izbor materijala (plan nabavke projekta + raniji unosi; Enter za slobodan naziv)</td>
                                                </tr>
                                                <tr>
                                                    <td><strong>Rad i materijal</strong></td>
                                                    <td>Materijal <em>i</em> grupa / vrsta / pozicija radova</td>
                                                </tr>
                                                <tr>
                                                    <td><strong>Samo rad</strong></td>
                                                    <td>Grupa, vrsta i pozicija radova (autocomplete iz kategorija radova)</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>

                                    <h6 class="text-primary">4.2 Kooperanti</h6>
                                    <ul>
                                        <li>Pretražite poslovnog partnera (min. 2 karaktera).</li>
                                        <li>Izaberite jednog ili više partnera; za svakog označite e-mail adrese i glavnog primaoca (TO).</li>
                                        <li>Ostali čekirani mejlovi idu kao CC.</li>
                                    </ul>

                                    <h6 class="text-primary">4.3 Poruka</h6>
                                    <ul>
                                        <li><strong>Predmet</strong> — prazno polje sa primerom „Structura Concept - Upit za ponudu”; obavezno uneti naslov pre slanja (placeholder se ne šalje).</li>
                                        <li><strong>Tekst</strong> — slobodan sadržaj u editoru; pozdrav, potpis i šablon firme dodaju se automatski.</li>
                                    </ul>

                                    <h6 class="text-primary">4.4 Prilozi</h6>
                                    <ul class="mb-0">
                                        <li><strong>Tenderska dokumentacija</strong> — iz modala dodajte linkove ka fajlovima sa Drive-a u telo poruke.</li>
                                        <li><strong>Dodaj fajl</strong> — upload priloga uz upit; čuva se u folderu tendera / projekta na Drive-u.</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        {{-- 5) Posle slanja --}}
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="su-h-posle">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#su-c-posle" aria-expanded="false" aria-controls="su-c-posle">
                                    5) Šta se dešava posle slanja
                                </button>
                            </h2>
                            <div id="su-c-posle" class="accordion-collapse collapse"
                                 aria-labelledby="su-h-posle" data-bs-parent="#slanjeUpitaAccordion">
                                <div class="accordion-body">
                                    <ul class="mb-0">
                                        <li>Za svakog izabranog partnera šalje se e-mail (Gmail ulogovanog korisnika).</li>
                                        <li>U bazi se kreira zapis na <strong>Listi upita i ponuda</strong> sa tenderom, projektom (ako postoji), tipom angažovanja i kategorijama.</li>
                                        <li>Izabrani materijali se čuvaju uz zapis ponude/upita.</li>
                                        <li>Kategorije radova se po potrebi vezuju za partnera u bazi kooperanata.</li>
                                        <li>Pregled i dalji rad: <code>Lista upita i ponuda</code> na tenderu ili globalna pretraga na stranici <code>/posalji-upit-ponudu</code>.</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        {{-- 6) Povezana uputstva --}}
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="su-h-veze">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#su-c-veze" aria-expanded="false" aria-controls="su-c-veze">
                                    6) Povezana uputstva
                                </button>
                            </h2>
                            <div id="su-c-veze" class="accordion-collapse collapse"
                                 aria-labelledby="su-h-veze" data-bs-parent="#slanjeUpitaAccordion">
                                <div class="accordion-body mb-0">
                                    <ul class="mb-0">
                                        <li><a href="{{ route('partners.create') }}">Dodaj kontakt na Poslovnom partneru i Dodaj poslovnog partnera</a> — ovde se unose kooperanti i njihovi kontakti za slanje upita</li>
                                        <li><a href="{{ route('uputstvo.pracenje-ponuda') }}">Praćenje ponuda i saglasnosti</a> — referenti po projektu, direktori na filteru pristiglih</li>
                                        <li><a href="{{ route('uputstvo.tenderski-proces') }}">Tenderski proces</a> — analiza i odobravanje ponuda</li>
                                        <li><a href="{{ route('uputstvo.kreiranje-kategorija') }}">Kreiranje kategorija radova</a> — grupe, vrste i pozicije u formi upita</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
