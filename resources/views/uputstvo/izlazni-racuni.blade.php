@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="row justify-content-center">
        <div class="col-lg-10">

            <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                <h1 class="h3 text-dark mb-0">
                    <i class="bi bi-receipt"></i> Uputstvo — Izlazni računi
                </h1>
                <div class="d-flex gap-2 flex-wrap">
                    <a href="{{ route('uputstvo.pravljenje-fakture') }}" class="btn btn-outline-secondary btn-sm">
                        Detaljno (izlazne + ulazne)
                    </a>
                    <a href="{{ route('uputstvo.index') }}" class="btn btn-secondary btn-sm">
                        <i class="bi bi-arrow-left"></i> Sva uputstva
                    </a>
                </div>
            </div>

            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-primary text-white py-2">
                    <h4 class="mb-0 small fw-semibold"><i class="bi bi-info-circle"></i> O čemu je reč</h4>
                </div>
                <div class="card-body py-2 small">
                    <p class="mb-2">
                        <strong>Izlazni računi</strong> su računi koje <strong>vi izdajete investitoru</strong>
                        (avans, privremena ili konačna situacija).
                    </p>
                    <div class="alert alert-warning mb-0 py-2 small">
                        <strong>Preduslov:</strong> na projektu mora postojati
                        <strong>ugovor sa investitorom</strong> (vrednost, valuta, avans %).
                        Bez toga PSIT i obračun ne rade kako treba.
                    </div>
                </div>
            </div>

            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-primary text-white py-2">
                    <h4 class="mb-0 small fw-semibold">1. Gde kliknuti da otvorite stranu</h4>
                </div>
                <div class="card-body py-2 small">
                    <ol class="mb-0">
                        <li class="mb-2">Uđite u <strong>Projekte</strong> i otvorite željeni projekat.</li>
                        <li class="mb-2">U meniju projekta kliknite <strong>Izlazni računi</strong>
                            (ili padajući meni → <em>Izlazni računi</em>).</li>
                        <li class="mb-0">Otvara se stranica <strong>Izlazni računi</strong> za taj projekat.</li>
                    </ol>
                </div>
            </div>

            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-primary text-white py-2">
                    <h4 class="mb-0 small fw-semibold">2. Pregled pre unosa</h4>
                </div>
                <div class="card-body py-2 small">
                    <ul class="mb-0">
                        <li class="mb-2">Na vrhu vidite tabelu <strong>Obračun i praćenje računa</strong> i KPI:
                            Ugovoreno / Fakturisano / Ostalo za naplatu.</li>
                        <li class="mb-0">Ako ima više ugovora: u polju
                            <strong>Ugovor investitora (za obračun)</strong> izaberite pravi ugovor.</li>
                    </ul>
                </div>
            </div>

            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-primary text-white py-2">
                    <h4 class="mb-0 small fw-semibold">3. Nova izlazna situacija — šta uneti</h4>
                </div>
                <div class="card-body py-2 small">
                    <p class="mb-2">Idite na formu <strong>Nova izlazna situacija</strong> i popunite redom:</p>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-3">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:3rem;">#</th>
                                    <th>Polje</th>
                                    <th>Šta uraditi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>1</td>
                                    <td><strong>Tip računa</strong></td>
                                    <td>Izaberite <em>Avans</em>, <em>Privremena</em> ili <em>Konačna</em> (najčešće Privremena).</td>
                                </tr>
                                <tr>
                                    <td>2</td>
                                    <td><strong>Naziv računa</strong></td>
                                    <td>Obavezno — npr. <code>VII privremena situacija</code>.</td>
                                </tr>
                                <tr>
                                    <td>3</td>
                                    <td><strong>Broj računa</strong></td>
                                    <td>Unesite broj kao u knjigovodstvu. Opciono kliknite <strong>PSIT</strong> da povučete podatke.</td>
                                </tr>
                                <tr>
                                    <td>4</td>
                                    <td><strong>Datum situacije / izdavanja / prometa</strong></td>
                                    <td>Unesite datume koje imate.</td>
                                </tr>
                                <tr>
                                    <td>5</td>
                                    <td><strong>Valuta</strong></td>
                                    <td>Samo se prikazuje sa ugovora — ne menjate je.</td>
                                </tr>
                                <tr>
                                    <td>6</td>
                                    <td><strong>% izvedenih radova</strong></td>
                                    <td>Opciono (informativno).</td>
                                </tr>
                                <tr>
                                    <td>7</td>
                                    <td><strong>Tip obligacije</strong></td>
                                    <td>Izaberite <em>Ugovor</em>, <em>Aneks</em> ili <em>Dopunska ponuda</em>, pa odgovarajuću stavku.</td>
                                </tr>
                                <tr>
                                    <td>8</td>
                                    <td><strong>Napomena / Datoteka</strong></td>
                                    <td>Po potrebi (prilog max 100 MB).</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <h5 class="small fw-semibold mb-2">Rekapitulacija (Privremena / Konačna)</h5>
                    <ol class="mb-3">
                        <li>U bloku <strong>Rekapitulacija radova</strong> za svaku disciplinu unesite
                            <strong>iznos (ukupno izvedeno do sada)</strong>.</li>
                        <li>Po želji kliknite <strong>Uvezi nazive iz grupa radova</strong>.</li>
                        <li><strong>Ne kucajte ručno bruto</strong> — sistem računa:
                            zbir − prethodna situacija = bruto, pa odbitak avansa/depozita = za naplatu.</li>
                    </ol>

                    <h5 class="small fw-semibold mb-2">Avans — posebno</h5>
                    <ol class="mb-3">
                        <li>Tip računa = <strong>Avans</strong>.</li>
                        <li>Unesite <strong>Vrednost situacije</strong> (iznos avansa).</li>
                        <li>Ako je ugovor u EUR: unesite <strong>Kurs NBS (EUR→RSD)</strong>.</li>
                    </ol>

                    <p class="mb-0">
                        Na kraju kliknite zeleno dugme
                        <strong>Sačuvaj račun i obračun</strong>.
                        Račun se pojavi u tabeli <em>Postojeći izlazni računi</em>.
                    </p>
                </div>
            </div>

            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-primary text-white py-2">
                    <h4 class="mb-0 small fw-semibold">4. Brzi tok za tipičnu privremenu</h4>
                </div>
                <div class="card-body py-2 small">
                    <ol class="mb-0">
                        <li>Projekat → <strong>Izlazni računi</strong></li>
                        <li>Tip = <strong>Privremena</strong></li>
                        <li>Naziv + broj + datumi</li>
                        <li>Tip obligacije = <strong>Ugovor</strong></li>
                        <li>Popunite <strong>rekapitulaciju</strong> (kumulativni iznosi)</li>
                        <li><strong>Sačuvaj račun i obračun</strong></li>
                    </ol>
                </div>
            </div>

            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-primary text-white py-2">
                    <h4 class="mb-0 small fw-semibold">5. Excel (opciono)</h4>
                </div>
                <div class="card-body py-2 small">
                    <p class="mb-0">
                        Na kartici <strong>Excel obračun situacija (Structura)</strong>:
                        unesite kurs ove situacije ako treba, zatim kliknite
                        <strong>Preuzmi Excel</strong>.
                    </p>
                </div>
            </div>

            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-primary text-white py-2">
                    <h4 class="mb-0 small fw-semibold">PSIT — učitavanje broja računa</h4>
                </div>
                <div class="card-body py-2 small">
                    <ol class="mb-0">
                        <li>Unesite broj u polje <strong>Broj računa</strong>.</li>
                        <li>Kliknite <strong>PSIT</strong>.</li>
                        <li>Proverite popunjene podatke i po potrebi ispravite pre čuvanja.</li>
                    </ol>
                </div>
            </div>

        </div>
    </div>
</div>
@endsection
