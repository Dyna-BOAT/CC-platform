@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            <!-- Header -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1 class="h3 text-dark">
                    <i class="bi bi-file-earmark-excel"></i> Uputstvo - Importovanje dinamike izvođenja iz Excel-a
                </h1>
                <a href="{{ route('dashboard') }}" class="btn btn-secondary">
                    <i class="bi bi-arrow-left"></i> Nazad
                </a>
            </div>

            <!-- 1.0 Uvod -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning text-dark">
                    <h4 class="mb-0"><i class="bi bi-info-circle"></i> 1. Uvod</h4>
                </div>
                <div class="card-body">
                    <p class="lead">Dinamika izvođenja se može brzo i efikasno kreirati importovanjem Excel tabele sa aktivnostima projekta.</p>
                    <div class="alert alert-info">
                        <i class="bi bi-lightbulb"></i> <strong>Prednosti:</strong>
                        <ul class="mb-0 mt-2">
                            <li>Brzo kreiranje kompleksnih planova podugovaranja sa mnogo aktivnosti</li>
                            <li>Draft plana nabavke, grupisanih aktivnosti po grpi radova - u toku razvoja</li>
                            <li>Mogućnost prilagođavanja u Excel-u pre importa</li>
                            <li>Povezivanje grupa radova sa pod kategorijama radova radi brze pretrage dinamike i praćenja (šifre)</li>
                            <li>Import planiranog i realnog datuma, cena i napomena u jednom koraku</li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- 2.0 Struktura Excel tabele -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning">
                    <h4 class="mb-0"><i class="bi bi-table"></i> 2. Struktura Excel tabele</h4>
                </div>
                <div class="card-body">
                    <h5 class="text-dark mt-3"><i class="bi bi-columns-gap"></i> 2.1 Obavezne kolone</h5>
                    <p>Excel tabela <strong>mora</strong> da sadrži sledeće kolone <strong>tačno ovim redosledom</strong>. Na kraj su dodate i kolone za lokaciju na objektu:</p>
                    
                    <div class="table-responsive">
                        <table class="table table-bordered">
                            <thead class="table-success">
                                <tr>
                                    <th>#</th>
                                    <th>Naziv kolone</th>
                                    <th>Obavezna</th>
                                    <th>Opis</th>
                                    <th>Primer</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>1</td>
                                    <td><code>Šifra ugovaranja</code></td>
                                    <td><span class="badge bg-warning">Opciono</span></td>
                                    <td>Šifra za upis stavke na plan ugovranja ili mesta utroška</td>
                                    <td><code>1.1.0.</code></td>
                                </tr>
                                <tr>
                                    <td>2</td>
                                    <td><code>Šifra</code></td>
                                    <td><span class="badge bg-danger">Obavezna</span></td>
                                    <td>Šifra pozicije radova iz kategorizacije</td>
                                    <td><code>1.1.1.</code></td>
                                </tr>
                                <tr>
                                    <td>2a</td>
                                    <td><code>id</code></td>
                                    <td><span class="badge bg-warning">Opciono</span></td>
                                    <td>MS Project ID zadatka (redni broj / Task ID), nije Collision <code>sifra</code> ni interni ID. Aliasi: <code>msp_id</code>, <code>task_id</code>, <code>redni_broj</code>. Ako nedostaje, dodeljuje se redom; može i u napomenama kao <code>msp_id:12</code>.</td>
                                    <td><code>2</code></td>
                                </tr>
                                <tr>
                                    <td>3</td>
                                    <td><code>opis_aktivnosti</code></td>
                                    <td><span class="badge bg-warning">Opciono</span></td>
                                    <td>Opis aktivnosti/radova po kategoriji</td>
                                    <td><code>Snimanje građevinskih osa</code></td>
                                </tr>
                                <tr>
                                    <td>4</td>
                                    <td><code>kolicina</code></td>
                                    <td><span class="badge bg-warning">Opciono</span></td>
                                    <td>Količina</td>
                                    <td><code>100</code></td>
                                </tr>
                                <tr>
                                    <td>5</td>
                                    <td><code>jedinica mere</code></td>
                                    <td><span class="badge bg-warning">Jedinica mere</span></td>
                                    
                                </tr>
                                <tr>
                                    <td>6</td>
                                    <td><code>trajanje</code></td>
                                    <td><span class="badge bg-warning">Opciono</span></td>
                                    <td>Trajanje aktivnosti (tekst, npr. iz MS Project Duration). Alias: <code>duration</code>.</td>
                                    <td><code>7 days</code>, <code>10 days</code></td>
                                </tr>
                                <tr>
                                    <td>7</td>
                                    <td><code>planirani_pocetak</code></td>
                                    <td><span class="badge bg-warning">Opciono</span></td>
                                    <td>Planirani datum početka izvođenja radova</td>
                                    <td><code>1.5.2026</code> ili <code>45047</code></td>
                                </tr>
                                <tr>
                                    <td>8</td>
                                    <td><code>planirani_kraj</code></td>
                                    <td><span class="badge bg-warning">Opciono</span></td>
                                    <td>Planirani datum završetka izvođenja radova</td>
                                    <td><code>7.5.2026</code> ili <code>45053</code></td>
                                </tr>
                                <tr>
                                    <td>9</td>
                                    <td><code>prethodnici</code></td>
                                    <td><span class="badge bg-warning">Opciono</span></td>
                                    <td>Zavisnosti (prethodnici) u MS Project formatu. Aliasi: <code>prethodnik</code>, <code>predecessors</code>. Brojevi su MS Project ID (kolona <code>id</code>), ne šifra. Posle importa portal povezuje stavke u graf.</td>
                                    <td><code>2SS+10 days</code><br><code>6SS+72 days,5SS+10 days,8SS</code><br><code>24,30SS+10 days</code></td>
                                </tr>
                                <tr>
                                    <td>10</td>
                                    <td><code>naslednici</code></td>
                                    <td><span class="badge bg-warning">Opciono</span></td>
                                    <td>Zavisnosti (naslednici) u istom formatu. Aliasi: <code>naslednik</code>, <code>successors</code>.</td>
                                    <td><code>2SS+10 days</code></td>
                                </tr>
                                <tr>
                                    <td>11</td>
                                    <td><code>datum_ugovaranja</code></td>
                                    <td><span class="badge bg-warning">Opciono</span></td>
                                    <td>Datum potpisivanja ugovora</td>
                                    <td><code>15.4.2026</code> ili <code>45031</code></td>
                                </tr>
                                <tr>
                                    <td>12</td>
                                    <td><code>realni_pocetak</code></td>
                                    <td><span class="badge bg-warning">Opciono</span></td>
                                    <td>Realni datum početka radova (evidentira se u dinamici)</td>
                                    <td><code>20.4.2026</code> ili <code>45036</code></td>
                                </tr>
                                <tr>
                                    <td>13</td>
                                    <td><code>realni_kraj</code></td>
                                    <td><span class="badge bg-warning">Opciono</span></td>
                                    <td>Realni datum kraja radova (evidentira se u dinamici)</td>
                                    <td><code>10.5.2026</code> ili <code>45056</code></td>
                                </tr>
                                <tr>
                                    <td>14</td>
                                    <td><code>cena</code></td>
                                    <td><span class="badge bg-warning">Opciono</span></td>
                                    <td>Planirana cena radova iz tenderske ponude</td>
                                    <td><code>150000</code></td>
                                </tr>
                                <tr>
                                    <td>15</td>
                                    <td><code>napomene</code></td>
                                    <td><span class="badge bg-warning">Obavezno</span></td>
                                    <td>U slučaju da za istu kategoriju radova postoji više izvožača, faza ili objekata.</td>
                                    <td>PRIMER: <code>Objekat A</code><br><code>Od ose A-B</code><br><code>1 podizvođač</code><br><code>2 podizvođač</code></td>
                                </tr>
                                <tr>
                                    <td>16</td>
                                    <td><code>lokacija_na_objektu_opis</code></td>
                                    <td><span class="badge bg-warning">Opciono</span></td>
                                    <td>Opis lokacije na objektu (primarno polje za “token” lokacije/faze pri grupisanju).</td>
                                    <td><code>Ulaz A, etaža 2</code></td>
                                </tr>
                                <tr>
                                    <td>17</td>
                                    <td><code>lokacija_na_objektu_slika</code></td>
                                    <td><span class="badge bg-warning">Opciono</span></td>
                                    <td>Link ka planu/slikama (URL ili putanja).</td>
                                    <td><code>https://...</code></td>
                                </tr>
                                <tr>
                                    <td>18</td>
                                    <td><code>lokacija_pin_x</code></td>
                                    <td><span class="badge bg-warning">Opciono</span></td>
                                    <td>Pin X koordinata (procenti 0-100 ili dogovoreni format).</td>
                                    <td><code>34.1250</code></td>
                                </tr>
                                <tr>
                                    <td>19</td>
                                    <td><code>lokacija_pin_y</code></td>
                                    <td><span class="badge bg-warning">Opciono</span></td>
                                    <td>Pin Y koordinata (procenti 0-100 ili dogovoreni format).</td>
                                    <td><code>57.7800</code></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="alert alert-danger mt-3">
                        <i class="bi bi-exclamation-triangle"></i> <strong>Važno:</strong>
                        <ul class="mb-0">
                            <li>Prvi red <strong>MORA</strong> biti zaglavlje sa tačnim nazivima kolona</li>
                            <li>Kolona <code>sifra</code> je <strong>obavezna</strong> - bez nje red se ne importuje ni u Dinamiku ni na Plan Ugovaranja.</li>
                            <li>sifra_ugovaranja treba biti relevantna sifri radova</li>
                            <li>sifra_ugovaranja 1.0.0. treba biti relevantna šifri radova tj odgovarajućoj podkategoriji radova</li>
                            <li>Šifre moraju postojati u sistemu (kategorije radova)</li>
                            <li>Redosled kolona treba biti isti kao u tabeli iznad</li>
                        </ul>
                    </div>

                    <!-- Primer tabele -->
                    <h5 class="text-success mt-4"><i class="bi bi-example"></i> 2.2 Primer Excel tabele</h5>
                    <div class="card bg-light">
                        <div class="card-body">
                            <p class="mb-2"><strong>Primer tabela:</strong></p>
                            <div class="badge bg-danger">Unosi se sifra_ugovaranja koja odgovara grupi radova, ili nekog drugoj podkategoriji radova koja odgovara odobrenoj ponudi.</div>
                            <div class="badge bg-danger mt-2">Ažuriranje dokumenta za unos podataka treba da zadrži isti redosled, nove stavke se dodaju na kraju.</div>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered" style="font-size: 0.85em;">
                                    <thead class="table-secondary">
                                        <tr>
                                            <th>id</th>
                                            <th>sifra_ugovaranja</th>
                                            <th>sifra</th>
                                            <th>opis_aktivnosti</th>
                                            <th>kolicina</th>
                                            <th>jedinica mere</th>
                                            <th>trajanje</th>
                                            <th>planirani_pocetak</th>
                                            <th>planirani_kraj</th>
                                            <th>prethodnici</th>
                                            <th>naslednici</th>
                                            <th>datum_ugovaranja</th>
                                            <th>realni_pocetak</th>
                                            <th>realni_kraj</th>
                                            <th>cena</th>
                                            <th>napomene</th>
                                            <th>lokacija_na_objektu_opis</th>
                                            <th>lokacija_na_objektu_slika</th>
                                            <th>lokacija_pin_x</th>
                                            <th>lokacija_pin_y</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td>1</td>
                                            <td>1.0.0.</td>
                                            <td>1.0.0.</td>
                                            <td>Geodetski radovi</td>
                                            <td></td>
                                            <td></td>
                                            <td>7 days</td>
                                            <td>1.5.2026</td>
                                            <td>7.5.2026</td>
                                            <td></td>
                                            <td>2SS+10 days</td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td>50000</td>
                                            <td></td>
                                            <td>Ulaz A, etaža 2</td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                        </tr>
                                        <tr>
                                            <td>2</td>
                                            <td></td>
                                            <td>1.1.1.</td>
                                            <td>Snimanje građevinskih osa</td>
                                            <td></td>
                                            <td></td>
                                            <td>3 days</td>
                                            <td>2.5.2026</td>
                                            <td>4.5.2026</td>
                                            <td>1SS+10 days</td>
                                            <td>3FS</td>
                                            <td></td>
                                            <td>2.5.2026</td>
                                            <td>4.5.2026</td>
                                            <td>25000</td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                        </tr>
                                        <tr>
                                            <td>3</td>
                                            <td></td>
                                            <td>1.1.2.</td>
                                            <td>Elaborat</td>
                                            <td></td>
                                            <td></td>
                                            <td>4 days</td>
                                            <td>3.5.2026</td>
                                            <td>6.5.2026</td>
                                            <td>2FS</td>
                                            <td></td>
                                            <td></td>
                                            <td>3.5.2026</td>
                                            <td>6.5.2026</td>
                                            <td>25000</td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                        </tr>
                                        <tr>
                                            <td>4</td>
                                            <td>1.2.0.</td>
                                            <td>1.2.0.</td>
                                            <td>Formiranje gradilišta</td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td>5.5.2026</td>
                                            <td>10.5.2026</td>
                                            <td></td>
                                            <td></td>
                                            <td>1.5.2026</td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                        </tr>
                                        <tr>
                                            <td>5</td>
                                            <td>4.0.0.</td>
                                            <td>4.0.0.</td>
                                            <td>Suvomontažni radovi</td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td>5.5.2026</td>
                                            <td>10.5.2026</td>
                                            <td></td>
                                            <td></td>
                                            <td>1.5.2026</td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td>Objekat 1</td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                        </tr>
                                        <tr>
                                            <td>6</td>
                                            <td>4.0.0.</td>
                                            <td>4.0.0.</td>
                                            <td>Suvomontažni radovi</td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td>5.6.2026</td>
                                            <td>10.7.2026</td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td>Objekat 2</td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="alert alert-info mt-3">
                        <i class="bi bi-info-circle"></i>
                        <strong>Napomena:</strong> “Dokument izmene” se ne unosi kroz Excel, već se dodaje upload-om na izmeni stavke dinamike.
                    </div>

                    <h5 class="text-dark mt-4"><i class="bi bi-diagram-3"></i> 2.3 Trajanje, prethodnici i naslednici (MS Project)</h5>
                    <div class="alert alert-light border">
                        <p>Kolone <code>trajanje</code>, <code>prethodnici</code> i <code>naslednici</code> čuvaju se kao tekst u MS Project formatu. Brojevi u zavisnostima su <strong>MS Project ID</strong> (kolona <code>id</code> / Task ID), ne šifra i ne interni ID portala. Posle importa portal povezuje stavke iste verzije u graf i prikazuje veze na Gantt-u Plan ugovaranja (datumi se ne pomeraju automatski).</p>
                        <ul class="mb-2">
                            <li><strong>Tip veze:</strong> <code>FS</code> (Finish–Start, podrazumevano), <code>SS</code> (Start–Start), <code>FF</code> (Finish–Finish), <code>SF</code> (Start–Finish)</li>
                            <li><strong>Pomeraj:</strong> <code>+N days</code> ili <code>-N days</code> (npr. <code>2SS+10 days</code>)</li>
                            <li><strong>Više veza:</strong> razdvojene zarezom (npr. <code>6SS+72 days,5SS+10 days,8SS</code>)</li>
                            <li><strong>Samo ID:</strong> broj zadatka bez tipa = FS (npr. <code>24,30SS+10 days</code>)</li>
                            <li><strong>Prazna suprotna kolona:</strong> ako je npr. samo prethodnik popunjen, portal dopisuje naslednika na drugoj stavci (i obrnuto), bez prepisivanja postojećeg teksta</li>
                        </ul>
                        <p class="mb-0 small text-muted">Prihvaćeni engleski nazivi kolona: <code>ID</code>, <code>Duration</code>, <code>Predecessors</code>, <code>Successors</code> (case-insensitive). Za već uvezene verzije: <code>php artisan dinamika:link-zavisnosti</code>.</p>
                    </div>
                </div>
            </div>

            <!-- 3.0 Pravila i ograničenja -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning text-dark">
                    <h4 class="mb-0"><i class="bi bi-exclamation-triangle"></i> 3. Pravila i ograničenja</h4>
                </div>
                <div class="card-body">
                    <h5 class="text-dark mt-3"><i class="bi bi-hash"></i> 3.1 Šifre</h5>
                    <div class="alert alert-light border">
                        <ul class="mb-0">
                            <li><strong>sifra_ugovaranja</strong> - opciona, koristi se za Plan ugovaranja
                                <ul>
                                    <li>Ako je prazna, aktivnosti neće biti grupisane</li>
                                    <li>Primer: <code>1.1.0.</code>, <code>3.4.1.</code></li>
                                </ul>
                            </li>
                            <li><strong>sifra</strong> - obavezna, mora postojati u sistemu
                                <ul>
                                    <li>Mora odgovarati šifri iz kategorije radova (Grupa → Vrsta → Pozicija → Podpozicija)</li>
                                    <li>Ako šifra ne postoji, red se preskače tj. ne upisuje</li>
                                    <li>Primer grupa radova: <code>1.0.0.</code></li>
                                    <li>Primer vrsta radova: <code>4.2.0.</code></li>
                                    <li>Primer pozicija radova: <code>4.2.1.</code></li>
                                    <li>Primer podpozicija radova: <code>4.2.1.1.</code></li>
                                </ul>
                            </li>
                        </ul>
                    </div>

                    <div class="alert alert-primary mt-3">
                        <div class="d-flex align-items-center justify-content-between">
                            <div>
                                <i class="bi bi-info-circle-fill"></i> <strong>Pre importa, kategorije radova moraju biti kreirane u sistemu!</strong>
                                <p class="mb-0 mt-2 small">Šifre koje koristite u Excel tabeli moraju odgovarati postojećim kategorijama.</p>
                            </div>
                            <a href="{{ route('kategorije.index') }}" class="btn btn-light btn-sm ms-3" target="_blank">
                                <i class="bi bi-folder-plus"></i> Idi na kategorije radova <span style="font-size: 1em;"> ↗</span>
                            </a>
                        </div>
                    </div>

                    <h5 class="text-dark mt-4"><i class="bi bi-calendar"></i> 3.2 Datumi</h5>
                    <div class="alert alert-light border">
                        <p class="text-danger"><strong>Obavezno:</strong> Datum mora biti u jednom od podržanih formata (videti ispod). Ako koristite tekstualni format, striktno koristite <code>D.M.YYYY</code> (npr. <code>01.05.2026</code> ili <code>1.5.2026</code>). Neprepoznat format može prouzrokovati da datum ne bude uvezen.</p>
                        <hr>
                        <p><strong>Podržana dva formata:</strong></p>
                        <ol>
                            <li><strong>Tekstualni format:</strong> <code>D.M.YYYY</code>
                                <ul>
                                    <li>Primer: <code>1.5.2026</code>, <code>15.12.2026</code></li>
                                </ul>
                            </li>
                            <li><strong>Excel numerički format:</strong> broj dana od 1900-01-01
                                <ul>
                                    <li>Excel automatski pretvara datume u brojeve</li>
                                    <li>Primer: <code>45047</code> = 1.5.2026</li>
                                    <li>Sistem automatski prepoznaje i konvertuje</li>
                                </ul>
                            </li>
                        </ol>
                        <div class="alert alert-info mb-0">
                            <i class="bi bi-lightbulb"></i> Ako je ćelija prazna, datum se ne uvozi
                        </div>
                    </div>

                    <h5 class="text-dark mt-4"><i class="bi bi-currency-exchange"></i> 3.3 Cene i brojevi</h5>
                    <div class="alert alert-light border">
                        <ul class="mb-0">
                            <li>Kolona <code>cost</code> prima samo brojeve (bez valute)</li>
                            <li>Decimale nisu obavezne</li>
                            <li>Primer: <code>150000</code>, <code>50000.50</code></li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- 4.0 Proces importa -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning text-dark">
                    <h4 class="mb-0"><i class="bi bi-upload"></i> 4. Proces importa</h4>
                </div>
                <div class="card-body">
                    <h5 class="text-dark mt-3"><i class="bi bi-list-ol"></i> 4.1 Koraci za import</h5>
                    
                    <div class="row">
                        <div class="col-md-12">
                            <ol class="list-group list-group-numbered">
                                <li class="list-group-item">
                                    <strong>Pripremi Excel fajl</strong>
                                    <ul class="mt-2">
                                        <li>Preuzmi pripremljeni template Excel</li>
                                        <li>Kopirati cele kolone iz dinamike izvođenja</li>
                                        <li>Dopuniti podatke</li>
                                        <li>Sačuvaj kao <code>.xlsx</code> ili <code>.xls</code></li>
                                    </ul>
                                    <div class="mt-3">
                                        <a href="{{ route('dinamika.export-template') }}" class="btn btn-sm btn-success" target="_blank">
                                            <i class="bi bi-file-earmark-excel"></i> Preuzmi Excel Template
                                        </a>
                                    </div>
                                </li>
                                <li class="list-group-item">
                                    <strong>Otvori projekat u portalu</strong>
                                    <ul class="mt-2">
                                        <li>Prijavi se na portal</li>
                                        <li>Idi na željeni projekat</li>
                                        <li>Klikni na <span class="badge bg-primary">Plan (pod)ugovaranja</span></li>
                                        <li>Import dinamike se vrši sa strane plana jer ujedno generiše i dinamiku i plan ugovaranja</li>
                                    </ul>
                                </li>
                                <li class="list-group-item">
                                    <strong>Pokreni import</strong>
                                    <ul class="mt-2">
                                        <li>Na stranici plana ugovaranja, klikni na dugme <span class="badge bg-success">📥 Importuj Excel</span></li>
                                        <li>Izaberi pripremljeni Excel fajl</li>
                                        <li>Klikni <span class="badge bg-primary">Upload</span></li>
                                        <li>Sistem će automatski kreirati stavke u dinamici i planu ugovaranja</li>
                                    </ul>
                                </li>
                                <li class="list-group-item">
                                    <strong>Proveri rezultat</strong>
                                    <ul class="mt-2">
                                        <li>Sistem će prikazati poruku o uspehu/grešci</li>
                                        <li>Proveri uvezene aktivnosti u tabeli</li>
                                        <li>Proveri datume</li>
                                    </ul>
                                </li>
                            </ol>
                        </div>
                    </div>

                    <h5 class="text-dark mt-4"><i class="bi bi-check2-circle"></i> 4.2 Provera posle importa</h5>
                    <div class="alert alert-success">
                        <p class="mb-2"><strong>Uvek proveri:</strong></p>
                        <ul class="mb-0">
                            <li>Da li su sve aktivnosti uvežene</li>
                            <li>Da li su datumi ispravno interpretirani</li>
                            <li>Da li su šifre tačno povezane sa kategorijama</li>
                            <!-- <li>Da li je kolona <code>sifra_ugovaranja</code> ispravno povezala stavke</li> -->
                        </ul>
                    </div>
                </div>
            </div>

            <!-- 5.0 Česte greške -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning text-dark">
                    <h4 class="mb-0"><i class="bi bi-bug"></i> 5. Česte greške i rešenja</h4>
                </div>
                <div class="card-body">
                    <div class="accordion" id="errorsAccordion">
                        <!-- Greška 1 -->
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#error1">
                                    <i class="bi bi-x-circle text-danger me-2"></i> <strong>Red se preskače tokom importa</strong>
                                </button>
                            </h2>
                            <div id="error1" class="accordion-collapse collapse show" data-bs-parent="#errorsAccordion">
                                <div class="accordion-body">
                                    <p><strong>Uzrok:</strong> Kolona <code>sifra</code> je prazna ili šifra ne postoji u sistemu</p>
                                    <p><strong>Rešenje:</strong></p>
                                    <ul>
                                        <li>Proveri da li je polje <code>sifra</code> popunjeno</li>
                                        <li>Proveri da li šifra postoji u kategorijama radova</li>
                                        <li>Proveri da li je format šifre ispravan (npr. <code>1.1.1.</code>)</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <!-- Greška 2 -->
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#error2">
                                    <i class="bi bi-x-circle text-danger me-2"></i> <strong>Datumi se ne uvažavaju ispravno</strong>
                                </button>
                            </h2>
                            <div id="error2" class="accordion-collapse collapse" data-bs-parent="#errorsAccordion">
                                <div class="accordion-body">
                                    <p><strong>Uzrok:</strong> Neispravan format datuma</p>
                                    <p><strong>Rešenje:</strong></p>
                                    <ul>
                                        <li>Koristi format <code>D.M.YYYY</code> (npr. <code>1.5.2026</code>)</li>
                                        <li>Ili dozvoli Excel-u da automatski formatira kao broj</li>
                                        <li>Nemoj mešati formate u istoj koloni</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <!-- Greška 3 -->
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#error3">
                                    <i class="bi bi-x-circle text-danger me-2"></i> <strong>Nijedna aktivnost nije uvežena</strong>
                                </button>
                            </h2>
                            <div id="error3" class="accordion-collapse collapse" data-bs-parent="#errorsAccordion">
                                <div class="accordion-body">
                                    <p><strong>Uzrok:</strong> Neispravno zaglavlje ili redosled kolona</p>
                                    <p><strong>Rešenje:</strong></p>
                                    <ul>
                                        <li>Proveri da je prvi red zaglavlje sa tačnim nazivima</li>
                                        <li>Nazivi moraju biti tačno: <code>sifra_ugovaranja, sifra, opis_aktivnosti, planirani_pocetak, planirani_kraj, datum_ugovaranja, realni, datum_kraja_radova, cena, napomene</code></li>
                                        <li>Redosled mora biti isti kao u uputstvu</li>
                                        <li>Proveri da nema dodatnih razmaka u nazivima kolona</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <!-- Greška 4 -->
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#error4">
                                    <i class="bi bi-x-circle text-danger me-2"></i> <strong>Greška pri upload-u fajla</strong>
                                </button>
                            </h2>
                            <div id="error4" class="accordion-collapse collapse" data-bs-parent="#errorsAccordion">
                                <div class="accordion-body">
                                    <p><strong>Uzrok:</strong> Format fajla nije podržan ili je fajl oštećen</p>
                                    <p><strong>Rešenje:</strong></p>
                                    <ul>
                                        <li>Koristi samo <code>.xlsx</code> ili <code>.xls</code> format</li>
                                        <li>Proveri da fajl nije otvoren u drugom programu</li>
                                        <li>Sačuvaj ponovo fajl i pokušaj opet</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 6.0 Saveti -->
            <div class="card mb-4 shadow-sm border-warning">
                <div class="card-header bg-danger">
                    <h4 class="mb-0\"><i class="bi bi-lightbulb"></i> 6. Saveti za efikasan rad</h4>
                </div>
                <div class="card-body">
                    <ul class="list-group list-group-flush">
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Pripremi šifre unapred</strong> - pre izrade Excel tabele, proveri koje šifre ne/postoje u sistemu
                            <div class="mt-2">
                                <a href="{{ route('uputstvo.kreiranje-kategorija') }}" class="btn btn-sm btn-outline-primary" target="_blank">
                                    <i class="bi bi-book"></i> Pogledaj uputstvo za kreiranje kategorija <span style="font-size: 0.9em;"> ↗</span>
                                </a>
                            </div>
                        </li>
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Koristi template</strong> - preuzmi pripremljeni Excel template sa zaglavljem i koristi ga za sve projekte
                            <div class="mt-2">
                                <a href="{{ route('dinamika.export-template') }}" class="btn btn-sm btn-outline-success" target="_blank">
                                    <i class="bi bi-file-earmark-excel"></i> Preuzmi Excel Template <span style="font-size: 0.9em;"> ↗</span>
                                </a>
                                <a href="#preuzmiExcel" class="btn btn-sm btn-outline-secondary">
                                    <i class="bi bi-arrow-down"></i> Detalji o template-u
                                </a>
                            </div>
                        </li>
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Proveri pre upload-a</strong> - uvek proveri Excel tabelu pre upload-a da izbegneš greške
                        </li>
                        <!-- <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Sačuvaj backup</strong> - uvek čuvaj originalnu Excel tabelu kao backup
                        </li> -->
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Dodaj verziju</strong> - nakon uspešnog importa, sistem kreira verziju 1. Kasnije izmene prave nove verzije
                        </li>
                        <!-- <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Poveži sa planom ugovaranja</strong> - koristi <code>sifra_ugovaranja</code> za automatsko kreiranje plana nakon potvrde verzije
                        </li> -->
                    </ul>
                </div>
            </div>

            <!-- Download template -->
            <div id="preuzmiExcel" class="card border-primary shadow-sm">
                <div class="card-body text-center">
                    <h5 class="text-primary"><i class="bi bi-download"></i> Preuzmi Excel template</h5>
                    <p class="text-muted">Za lakši početak, preuzmite pripremljeni Excel template sa ispravnom strukturom kolona.</p>
                    <a href="{{ route('dinamika.export-template') }}" class="btn btn-primary" target="_blank">
                        <i class="bi bi-file-earmark-excel"></i> Preuzmi Template
                    </a>
                    <p class="text-muted mt-3 mb-0 small">Za dodatna pitanja, obratite se Koordinatoru projekta ili administratoru portala.</p>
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

    // Smooth scroll for anchor links
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            const targetId = this.getAttribute('href');
            if (targetId !== '#') {
                e.preventDefault();
                const targetElement = document.querySelector(targetId);
                if (targetElement) {
                    targetElement.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            }
        });
    });
</script>
@endpush
@endsection
