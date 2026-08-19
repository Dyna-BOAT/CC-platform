@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="row justify-content-center">
        <div class="col-lg-11 col-xl-10">
            <div class="card shadow-sm">
                <div class="card-header bg-info text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h4 class="mb-0"><i class="bi bi-search"></i> Uputstvo: Praćenje ponuda i ažuriranje statusa</h4>
                    <div class="d-flex gap-2">
                        <a href="{{ route('upit-ponuda.global', ['pretraga' => 1]) }}" class="btn btn-sm btn-light">Glavna pretraga</a>
                        <a href="{{ route('uputstvo.index') }}" class="btn btn-sm btn-light">← Sva uputstva</a>
                    </div>
                </div>
                <div class="card-body">
                    <p class="lead mb-3">
                        Ponude se prate na <strong>listi upita za ponudu po projektu / tenderu</strong>
                        i na <strong>glavnoj pretrazi</strong> (svi tenderi). Status (prihvaćen / odbijen / N/A)
                        menjate na listi tendera, preko dugmeta <code>Izmeni</code>.
                    </p>
                    <div class="alert alert-warning py-2 mb-4">
                        Glavna pretraga služi da <strong>nađete</strong> upit na bilo kom projektu.
                        Izmenu statusa, vrednosti i dokumenata radite na listi tog tendera
                        (dugme <code>Na tenderu</code> u rezultatu pretrage).
                    </div>

                    <div class="accordion" id="pracenjePonudaAccordion">

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="pp-h-gde">
                                <button class="accordion-button" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#pp-c-gde" aria-expanded="true" aria-controls="pp-c-gde">
                                    1) Dva mesta za praćenje
                                </button>
                            </h2>
                            <div id="pp-c-gde" class="accordion-collapse collapse show"
                                 aria-labelledby="pp-h-gde" data-bs-parent="#pracenjePonudaAccordion">
                                <div class="accordion-body">
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th></th>
                                                    <th>Po projektu / tenderu</th>
                                                    <th>Glavna pretraga</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td class="fw-semibold">Ulaz</td>
                                                    <td>
                                                        <a href="{{ route('projects.index') }}">Lista projekata</a>
                                                        → <code>Lista upita za ponudu</code>
                                                        <br>ili <a href="{{ route('tenders.index') }}">Lista tendera</a>
                                                        → <code>Lista upita i ponuda</code>
                                                    </td>
                                                    <td>
                                                        Kontrolni panel →
                                                        <a href="{{ route('upit-ponuda.global', ['pretraga' => 1]) }}">Slanje upita za ponudu</a>
                                                        → kartica <strong>Pretraga svih upita i ponuda</strong>
                                                        (kliknite <code>Prikaži sve</code> ili <code>Filtriraj</code>)
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td class="fw-semibold">Obuhvat</td>
                                                    <td>Samo jedan tender / projekat</td>
                                                    <td>Svi tenderi i projekti kojima imate pristup</td>
                                                </tr>
                                                <tr>
                                                    <td class="fw-semibold">Ažuriranje statusa</td>
                                                    <td>Direktno: <code>Izmeni</code> na redu, ili saglasnosti</td>
                                                    <td>Pronađite red → <code>Na tenderu</code> → zatim <code>Izmeni</code></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <p class="mt-3 mb-0 small text-muted">
                                        Slanje novog upita je opisano u
                                        <a href="{{ route('uputstvo.slanje-upita-ponudu') }}">Uputstvu za slanje upita</a>.
                                        Ovo uputstvo je za <strong>praćenje i status</strong> već evidentiranih ponuda.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="pp-h-projekat">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#pp-c-projekat" aria-expanded="false" aria-controls="pp-c-projekat">
                                    2) Lista po projektu — filteri i pregled
                                </button>
                            </h2>
                            <div id="pp-c-projekat" class="accordion-collapse collapse"
                                 aria-labelledby="pp-h-projekat" data-bs-parent="#pracenjePonudaAccordion">
                                <div class="accordion-body">
                                    <ol class="mb-3">
                                        <li>Otvorite <a href="{{ route('projects.index') }}">listu projekata</a> i na željenom projektu kliknite <code>Lista upita za ponudu</code>.</li>
                                        <li>Vidi se tabela: kooperant, datum, ko je poslao, <strong>status ponude</strong>, email, tip angažovanja, kategorija, dokumenti.</li>
                                        <li>Filterima suzite listu, pa <code>Filtriraj</code>. <code>Očisti filtere</code> vraća punu listu tendera.</li>
                                    </ol>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered mb-0">
                                            <thead class="table-light">
                                                <tr><th>Filter</th><th>Čemu služi</th></tr>
                                            </thead>
                                            <tbody>
                                                <tr><td>Kooperant</td><td>Naziv poslovnog partnera (autocomplete)</td></tr>
                                                <tr><td>Grupa / vrsta / pozicija radova</td><td>Kategorija za koju je slat upit</td></tr>
                                                <tr><td>Status</td><td><code>Prihvaćen</code> ili <code>Odbijen</code> (prazno = svi, uključujući N/A)</td></tr>
                                                <tr><td>Email status</td><td>Da li je upit stvarno otišao mailom (nije poslat, delimično, poslato…)</td></tr>
                                                <tr><td>Vrsta</td><td>Materijal / rad / rad i materijal</td></tr>
                                                <tr><td>Pošiljalac</td><td>Ko je kreirao / poslao upit</td></tr>
                                                <tr><td>Datum od–do</td><td>Period slanja upita</td></tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <p class="mt-3 mb-0">
                                        Žuti alert na vrhu liste pokazuje koliko upita <strong>nema uspešan email</strong>.
                                        Dugme <code>Prikaži „Email nije poslat”</code> odmah filtrira te redove.
                                        Autor ili admin može <code>Pošalji ponovo</code>.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="pp-h-status">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#pp-c-status" aria-expanded="false" aria-controls="pp-c-status">
                                    3) Ažuriranje statusa na listi projekta
                                </button>
                            </h2>
                            <div id="pp-c-status" class="accordion-collapse collapse"
                                 aria-labelledby="pp-h-status" data-bs-parent="#pracenjePonudaAccordion">
                                <div class="accordion-body">
                                    <p class="fw-semibold mb-2">Šta znači bedž u koloni Status</p>
                                    <ul>
                                        <li><span class="badge bg-success">Prihvaćen</span> — finalna ponuda (<code>Finalna = Yes</code>) ili nije odbijena.</li>
                                        <li><span class="badge bg-danger">Odbijen</span> — polje <code>Ponuda odbijena = Da</code>.</li>
                                        <li><span class="badge bg-secondary">N/A</span> — još nije odlučeno.</li>
                                    </ul>
                                    <p class="fw-semibold mb-2">Kako promeniti</p>
                                    <ol>
                                        <li>Na redu ponude kliknite <code>Izmeni</code>.</li>
                                        <li>Podesite:
                                            <ul>
                                                <li><strong>Ponuda odbijena</strong> — Da / Ne</li>
                                                <li><strong>Finalna ponuda</strong> — Yes ako je to odabrana / prihvaćena ponuda</li>
                                                <li><strong>Razlog odbijanja</strong> — obavezno kada odbijate</li>
                                                <li>po potrebi vrednost, valutu, datum ponude, dinamiku plaćanja</li>
                                            </ul>
                                        </li>
                                        <li>Sačuvajte. Bedž u tabeli se odmah ažurira.</li>
                                    </ol>
                                    <p class="mb-2">Ostale brze izmene na istom redu:</p>
                                    <ul>
                                        <li><strong>Tip angažovanja</strong> (Rad / Materijal / Rad i materijal) — padajuća lista + <code>Izmeni</code>.</li>
                                        <li><code>Dodaj ponudu</code> — upload dokumenta i vrednosti kad stigne fajl od kooperanta.</li>
                                        <li><code>Vidi dokumente</code> — pregled otpremljenih fajlova.</li>
                                    </ul>
                                    <p class="mb-0 small text-muted">
                                        Za odobrenje kroz analizu po grupama radova koristite
                                        <code>Saglasnosti na ponude</code> (ista lista, gore desno) — tu se označava odobreni dokument
                                        i to se preliva na status <em>prihvaćen</em>. Detaljnije:
                                        <a href="{{ route('uputstvo.tenderski-proces') }}">Tenderski proces</a>.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="pp-h-global">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#pp-c-global" aria-expanded="false" aria-controls="pp-c-global">
                                    4) Glavna pretraga (svi projekti)
                                </button>
                            </h2>
                            <div id="pp-c-global" class="accordion-collapse collapse"
                                 aria-labelledby="pp-h-global" data-bs-parent="#pracenjePonudaAccordion">
                                <div class="accordion-body">
                                    <ol class="mb-3">
                                        <li>Sa kontrolnog panela otvorite <a href="{{ route('upit-ponuda.global', ['pretraga' => 1]) }}">Slanje upita za ponudu</a>.</li>
                                        <li>Ispod forme (ili odmah ako nema izabranog projekta) je kartica
                                            <strong>Pretraga svih upita i ponuda</strong>.</li>
                                        <li>Kliknite <code>Prikaži sve</code> za celu listu, ili postavite filtere i <code>Filtriraj</code>.</li>
                                    </ol>
                                    <p>Filteri su isti kao na listi projekta, plus:</p>
                                    <ul>
                                        <li><strong>Tender</strong> / <strong>Projekat</strong> — sužavanje na jedan, ili ostavite „svi“.</li>
                                        <li>Kolone <strong>Projekat</strong> i <strong>Tender</strong> pokazuju gde upit pripada.</li>
                                    </ul>
                                    <p class="fw-semibold mb-2">Tok ažuriranja sa glavne pretrage</p>
                                    <ol class="mb-3">
                                        <li>Nađite red (npr. kooperant + status N/A + projekat).</li>
                                        <li>Kliknite <code>Na tenderu</code> — otvara se lista upita tog tendera.</li>
                                        <li>Na tom redu kliknite <code>Izmeni</code> i sačuvajte status (odbijena / finalna / razlog).</li>
                                    </ol>
                                    <div class="alert alert-light border mb-0 small">
                                        Status na glavnoj pretrazi je <strong>pregled</strong> (Prihvaćen / Odbijen / N/A).
                                        Ne menja se u samoj tabeli pretrage — uvek preko liste tendera.
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="pp-h-saveti">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#pp-c-saveti" aria-expanded="false" aria-controls="pp-c-saveti">
                                    5) Preporučen redosled
                                </button>
                            </h2>
                            <div id="pp-c-saveti" class="accordion-collapse collapse"
                                 aria-labelledby="pp-h-saveti" data-bs-parent="#pracenjePonudaAccordion">
                                <div class="accordion-body">
                                    <ol class="mb-0">
                                        <li>Pošaljite upit (forma po projektu ili globalna).</li>
                                        <li>Kad stigne ponuda: na listi tog projekta <code>Dodaj ponudu</code> (dokument + vrednost).</li>
                                        <li>Ažurirajte status: odbijena + razlog, ili finalna / saglasnost.</li>
                                        <li>Kad tražite ponudu „negde u firmi“: glavna pretraga → <code>Na tenderu</code> → izmena.</li>
                                    </ol>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="alert alert-light border mt-4 mb-0">
                        Povezano:
                        <a href="{{ route('uputstvo.slanje-upita-ponudu') }}">Slanje upita za ponudu</a>,
                        <a href="{{ route('uputstvo.tenderski-proces') }}">Tenderski proces</a>
                        (saglasnosti / odobrenje).
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
