@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="row justify-content-center">
        <div class="col-lg-10">

            <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                <h1 class="h3 text-dark mb-0">
                    <i class="bi bi-receipt"></i> Uputstvo — pravljenje fakture (situacije)
                </h1>
                <a href="{{ route('uputstvo.index') }}" class="btn btn-secondary">
                    <i class="bi bi-arrow-left"></i> Sva uputstva
                </a>
            </div>

            {{-- 1. Uvod --}}
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning text-dark">
                    <h4 class="mb-0"><i class="bi bi-info-circle"></i> 1. O čemu je reč</h4>
                </div>
                <div class="card-body">
                    <p class="lead mb-3">
                        U Collision-u se fakture vode kao <strong>situacije</strong> — po jednom zapisu za svaki račun
                        (avans, privremena ili konačna). Postoje dva glavna toka:
                    </p>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="border rounded p-3 h-100 bg-light">
                                <h5 class="h6 fw-semibold"><i class="bi bi-box-arrow-up"></i> Izlazne situacije</h5>
                                <p class="small mb-2">Računi koje <strong>vi izdajete investitoru</strong> (naplata radova).</p>
                                <p class="small text-muted mb-0">Stranica: <em>Lista i unos izlaznih računa</em> na projektu.</p>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="border rounded p-3 h-100 bg-light">
                                <h5 class="h6 fw-semibold"><i class="bi bi-box-arrow-in-down"></i> Ulazne fakture</h5>
                                <p class="small mb-2">Računi koje <strong>kooperanti šalju vama</strong> (isplata podizvođačima).</p>
                                <p class="small text-muted mb-0">Stranica: <em>Lista i unos ulaznih faktura</em> na projektu.</p>
                            </div>
                        </div>
                    </div>
                    <div class="alert alert-info mt-3 mb-0">
                        <i class="bi bi-lightbulb"></i>
                        <strong>Praktično pravilo:</strong> iznos koji želite da naplatite ili platite unosite u polje
                        <strong>Vrednost situacije (bruto)</strong>. Procenat izvedenih radova je <strong>opcion</strong> —
                        koristi se kao predlog ili informativni kumulativ, ne mora biti jedini izvor iznosa.
                    </div>
                </div>
            </div>

            {{-- 2. Preduslovi --}}
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning text-dark">
                    <h4 class="mb-0"><i class="bi bi-check2-square"></i> 2. Preduslovi pre unosa</h4>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Šta</th>
                                    <th>Izlazna (investitor)</th>
                                    <th>Ulazna (kooperant)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><strong>Ugovor</strong></td>
                                    <td>Ugovor sa investitorom + aneksi (ugovorena vrednost, avans %, retencija, primopredaja)</td>
                                    <td>Ugovor sa podizvođačem na planu ugovaranja (+ aneks po potrebi)</td>
                                </tr>
                                <tr>
                                    <td><strong>Projekat</strong></td>
                                    <td colspan="2">Otvorite projekat → kartica <em>Izlazni računi</em> ili <em>Ulazne fakture</em></td>
                                </tr>
                                <tr>
                                    <td><strong>PSIT</strong></td>
                                    <td colspan="2">Opciono — dugme <span class="badge bg-primary">PSIT</span> učitava broj, datume i iznos iz knjigovodstva</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- 3. Tipovi --}}
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning text-dark">
                    <h4 class="mb-0"><i class="bi bi-diagram-3"></i> 3. Tipovi situacije</h4>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="border rounded p-3 h-100">
                                <h5 class="h6 text-primary">Avans</h5>
                                <ul class="small mb-0 ps-3">
                                    <li>Jedna avansna situacija po ugovoru</li>
                                    <li>Bruto = iznos avansa koji naplaćujete</li>
                                    <li>Na avansnom računu <strong>nema zadržavanja</strong> — za naplatu = bruto</li>
                                    <li>Opravđavanje avansa prati se u koloni <strong>Avans</strong></li>
                                </ul>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="border rounded p-3 h-100">
                                <h5 class="h6 text-success">Privremena</h5>
                                <ul class="small mb-0 ps-3">
                                    <li>Najčešći tip tokom izvođenja</li>
                                    <li>Unos: naziv, datumi i <strong>rekapitulacija</strong> — zbir je bruto ove situacije</li>
                                    <li>Za naplatu = bruto − odbitak avansa − depozit (kao u Excel-u)</li>
                                    <li>Procenat je opciono (kumulativ izvedenih radova)</li>
                                </ul>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="border rounded p-3 h-100">
                                <h5 class="h6 text-dark">Konačna</h5>
                                <ul class="small mb-0 ps-3">
                                    <li>Posle primopredaje (investitor) / završetka radova (podizvođač)</li>
                                    <li>Bruto = preostali radovi ili ručno unet iznos</li>
                                    <li>Oslobađa se retencija zadržana na avansu</li>
                                    <li>Za naplatu / isplatu = bruto + oslobođena retencija</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 4. Izlazna --}}
            <div class="card mb-4 shadow-sm border-primary">
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0"><i class="bi bi-box-arrow-up"></i> 4. Izlazna situacija — korak po korak</h4>
                </div>
                <div class="card-body">
                    <ol class="mb-4">
                        <li class="mb-2">Otvorite <strong>Lista i unos izlaznih računa</strong> na projektu.</li>
                        <li class="mb-2">Pregledajte tabelu <strong>Obračun i praćenje računa</strong> i karticu <strong>Excel obračun situacija (Structura)</strong>.</li>
                        <li class="mb-2">U formi <strong>Nova izlazna situacija</strong> izaberite <strong>Tip računa</strong>: Avans, Privremena ili Konačna.</li>
                        <li class="mb-2">Unesite <strong>Naziv</strong> (npr. <em>VII privremena situacija</em>), broj računa i datume.</li>
                        <li class="mb-2">Za <strong>privremenu / konačnu</strong>: popunite <strong>rekapitulaciju</strong> (naziv discipline + iznos ove situacije). Ne kucajte ručno vrednost — pri <em>Sačuvaj</em> zbir je bruto, formule računaju za naplatu.</li>
                        <li class="mb-2">Za <strong>avans na EUR ugovoru</strong>: unesite <strong>kurs NBS pri uplati</strong> — to je kurs avansa u Excel-u (N12).</li>
                        <li class="mb-2">Po želji unesite <strong>kumulativni % izvedenih radova</strong> (informativno).</li>
                        <li class="mb-2">Sačuvajte. Excel: <strong>Preuzmi Excel</strong> za ceo workbook; u polju kurs unesite kurs <em>ove</em> situacije (D49), kurs pri avansu ostaje N12.</li>
                    </ol>

                    <h5 class="h6 fw-semibold">Polja u formi</h5>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered">
                            <thead class="table-light">
                                <tr>
                                    <th>Polje</th>
                                    <th>Obavezno</th>
                                    <th>Napomena</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>Tip računa</td>
                                    <td><span class="badge bg-danger">Da</span> za obračun</td>
                                    <td>Avans / Privremena / Konačna aktiviraju automatski obračun</td>
                                </tr>
                                <tr>
                                    <td>Naziv</td>
                                    <td><span class="badge bg-danger">Da</span></td>
                                    <td>Koristi se i kao naziv sheet-a u Excel obračunu</td>
                                </tr>
                                <tr>
                                    <td>Rekapitulacija</td>
                                    <td><span class="badge bg-danger">Da</span> za privremenu</td>
                                    <td>Ukupno izvedeni (kumulativ). Bruto = zbir − prethodna; za naplatu = bruto − avans % − depozit %</td>
                                </tr>
                                <tr>
                                    <td>Vrednost (bruto)</td>
                                    <td><span class="badge bg-warning text-dark">Avans</span></td>
                                    <td>Za avans: predlog ugovoreno × avans %. Za privremenu se ne unosi ručno.</td>
                                </tr>
                                <tr>
                                    <td>% izvedenih radova</td>
                                    <td><span class="badge bg-secondary">Ne</span></td>
                                    <td>Informativni kumulativ; nije izvor bruta</td>
                                </tr>
                                <tr>
                                    <td>Kurs NBS (EUR→RSD)</td>
                                    <td><span class="badge bg-warning text-dark">Da</span> za avans na EUR ugovoru</td>
                                    <td>Kurs pri uplati avansa (Excel N12). Kurs situacije (D49) unosite pri Preuzmi Excel.</td>
                                </tr>
                                <tr>
                                    <td>Datumi, valuta, prilog</td>
                                    <td><span class="badge bg-secondary">Ne</span></td>
                                    <td>Preporučeno za evidenciju i PSIT</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- 5. Ulazna --}}
            <div class="card mb-4 shadow-sm border-success">
                <div class="card-header bg-success text-white">
                    <h4 class="mb-0"><i class="bi bi-box-arrow-in-down"></i> 5. Ulazna faktura — korak po korak</h4>
                </div>
                <div class="card-body">
                    <ol class="mb-4">
                        <li class="mb-2">Otvorite <strong>Lista i unos ulaznih faktura</strong> na projektu.</li>
                        <li class="mb-2">Izaberite <strong>kooperanta</strong> i <strong>ugovor / aneks</strong> (filter ili u formi).</li>
                        <li class="mb-2">Pregledajte tabelu obračuna za taj ugovor.</li>
                        <li class="mb-2">Izaberite tip: Avans, Privremena ili Konačna.</li>
                        <li class="mb-2">Unesite naziv, broj fakture i <strong>Vrednost situacije (bruto)</strong>.</li>
                        <li class="mb-2">Po potrebi povežite <strong>grupu / vrstu / poziciju radova</strong>.</li>
                        <li class="mb-2">Sačuvajte. Za Word predložak koristite <strong>Preuzmi Word</strong> kada je obračun validan.</li>
                    </ol>
                    <p class="small text-muted mb-0">
                        Logika obračuna za ulazne fakture je ista kao za izlazne: bruto je pun iznos fakture,
                        avans se ne odbija sa privremene, zadržavanje i opravdan avans prate se u koloni Avans.
                    </p>
                </div>
            </div>

            {{-- 6. Obračun --}}
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning text-dark">
                    <h4 class="mb-0"><i class="bi bi-calculator"></i> 6. Obračun u aplikaciji</h4>
                </div>
                <div class="card-body">
                    <h5 class="h6">Tabela „Obračun i praćenje računa”</h5>
                    <p class="small">Svaka kolona = jedna situacija. Redovi pokazuju:</p>
                    <ul class="small">
                        <li><strong>Bruto</strong> — vrednost ove situacije (zbir rekapitulacije)</li>
                        <li><strong>Avans</strong> — odbitak avansa (bruto × avans %); u Excel-u F35</li>
                        <li><strong>Za naplatu / isplatu</strong> — posle avansa i depozita (nije jednak bruto)</li>
                        <li><strong>Opis</strong> — tekstualno objašnjenje obračuna za tu situaciju</li>
                    </ul>

                    <h5 class="h6 mt-3">Kontrole sistema</h5>
                    <ul class="small mb-0">
                        <li><strong>Limit 90%</strong> — pre primopredaje zbir ne sme preći 90% ugovorene vrednosti</li>
                        <li><strong>Konačna</strong> — dozvoljena tek kada je uneta primopredaja (investitor) odnosno završetak radova (podizvođač)</li>
                        <li><strong>Prekoračenje ugovorene vrednosti</strong> — sistem upozorava ako bi ukupno fakturisano premašilo ugovor</li>
                    </ul>
                </div>
            </div>

            {{-- 7. Excel --}}
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning text-dark">
                    <h4 class="mb-0"><i class="bi bi-file-earmark-excel"></i> 7. Excel obračun (izlazne situacije)</h4>
                </div>
                <div class="card-body">
                    <p>Na stranici izlaznih računa, kartica <strong>Excel obračun situacija (Structura)</strong>:</p>
                    <ul class="small">
                        <li><strong>Preuzmi Excel</strong> — ceo workbook: <code>rekapitulacija</code> + po jedan sheet po situaciji</li>
                        <li>Dugme <em>Excel</em> u listi računa — samo ta privremena/konačna</li>
                        <li>F23 = zbir rekapitulacija (ukupno izvedeni), F27 = prethodna, F31 = ova situacija</li>
                        <li>Dva kursa: <strong>N12 kurs avansa</strong> (odbitak avansa u RSD), <strong>D49 kurs situacije</strong> (za uplatu F51 / D25)</li>
                        <li>List situacije ide odozdo: D25 = F51, D22 = F35 × N12, D20 = istorijski RSD prethodne (nije F27 × D49)</li>
                    </ul>
                    <p class="small text-muted mb-0">
                        Pri exportu: Kurs EUR→RSD = ova situacija (D49). Kurs pri avansu i uplaćen avans RSD se pune sa avansnog računa (N12 / M12).
                    </p>
                </div>
            </div>

            {{-- 8. PSIT --}}
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning text-dark">
                    <h4 class="mb-0"><i class="bi bi-cloud-download"></i> 8. Učitavanje iz PSIT-a</h4>
                </div>
                <div class="card-body">
                    <ol class="small mb-0">
                        <li>Unesite broj računa u polje <strong>Broj</strong>.</li>
                        <li>Kliknite <strong>PSIT</strong> (za ulaznu: prvo izaberite kooperanta).</li>
                        <li>Sistem popunjava naziv, datume, valutu i iznos — proverite i po potrebi ispravite <strong>bruto</strong>.</li>
                        <li>Ako je iznos iz PSIT-a tačan, ostaje kao ručno unet iznos pri čuvanju.</li>
                    </ol>
                </div>
            </div>

            {{-- 9. FAQ --}}
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning text-dark">
                    <h4 class="mb-0"><i class="bi bi-question-circle"></i> 9. Česta pitanja</h4>
                </div>
                <div class="card-body">
                    <dl class="mb-0">
                        <dt>Da li moram unositi procenat?</dt>
                        <dd class="mb-3">Ne. Za privremenu unesite rekapitulaciju. Procenat je samo informativni kumulativ.</dd>

                        <dt>Odakle dolazi bruto?</dt>
                        <dd class="mb-3">Sa <strong>rekapitulacije</strong> pri čuvanju. Ručna vrednost je za avans (predlog: ugovoreno × avans %).</dd>

                        <dt>Da li se avans odbija sa privremene?</dt>
                        <dd class="mb-3">Da. Za naplatu = bruto − avans % − depozit %. U Excel-u to su F35 i F43; u RSD avans ide po kursu avansa (N12).</dd>

                        <dt>Kako izmenim postojeću situaciju?</dt>
                        <dd class="mb-0">U listi <strong>Izmeni</strong>, korigujte rekapitulaciju i sačuvajte — bruto i za naplatu se ponovo računaju.</dd>
                    </dl>
                </div>
            </div>

            <div class="text-center text-muted small pb-4">
                <i class="bi bi-arrow-repeat"></i> Obračun se uvek potvrđuje na serveru pri čuvanju situacije.
            </div>

        </div>
    </div>
</div>
@endsection
