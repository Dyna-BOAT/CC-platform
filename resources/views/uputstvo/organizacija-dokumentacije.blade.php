@extends('layouts.app')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            <!-- Header -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1 class="h3 text-dark">
                    <i class="bi bi-book"></i> Uputstvo - Organizacija projektne dokumentacije
                </h1>
            </div>

            <!-- 1.0 Objašnjenje procedure -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning text-dark">
                    <h4 class="mb-0"><i class="bi bi-folder2-open"></i> 1. Objašnjenje procedure – struktura foldera</h4>
                </div>
                <div class="card-body">
                    <!-- 1.1 Svrha strukture -->
                    <h5 class="text-dark mt-3"><i class="bi bi-diagram-3"></i> 1.1 Svrha strukture</h5>
                    <p>Struktura foldera služi za:</p>
                    <ul class="list-group list-group-flush mb-3">
                        <li class="list-group-item"><i class="bi bi-check-circle text-dark"></i> Jasno razdvajanje dokumentacije po fazama projekta</li>
                        <li class="list-group-item"><i class="bi bi-check-circle text-dark"></i> Lakše upravljanje, kontrolu i pronalaženje dokumenata</li>
                        <li class="list-group-item"><i class="bi bi-check-circle text-dark"></i> Obezbeđivanje sledljivosti tokom celog životnog ciklusa projekta</li>
                    </ul>
                    <div class="alert alert-warning">
                        <i class="bi bi-exclamation-triangle"></i> <strong>Napomena:</strong> Struktura je obavezna za sve projekte i učesnike.
                    </div>

                    <!-- 1.2 Opšta pravila -->
                    <h5 class="text-dark mt-4"><i class="bi bi-list-check"></i> 1.2 Opšta pravila korišćenja strukture</h5>
                    <div class="alert alert-info">
                        <ul class="mb-0">
                            <li>Dokument se smešta <strong>isključivo</strong> u folder koji odgovara njegovoj nameni i fazi</li>
                            <li>Jedan dokument pripada <strong>jednom folderu</strong></li>
                            <li><strong>Nije dozvoljeno</strong> menjanje naziva, redosleda i numeracije foldera</li>
                            <li>Podfolderi se koriste samo ako su definisani ovom strukturom</li>
                        </ul>
                    </div>

                    <!-- 1.3 Objašnjenje po glavnim celinama -->
                    <h5 class="text-dark mt-4"><i class="bi bi-folder-fill"></i> 1.3 Objašnjenje po glavnim celinama</h5>

                    <div class="accordion" id="folderStructure">
                        <!-- 1.0 Administracija -->
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#admin">
                                    <i class="bi bi-folder text-dark me-2"></i> <strong>1.0 Administracija</strong>
                                </button>
                            </h2>
                            <div id="admin" class="accordion-collapse collapse show" data-bs-parent="#folderStructure">
                                <div class="accordion-body">
                                    <p><strong>Folder za svu opštu, ugovornu, pravnu i finansijsku dokumentaciju projekta.</strong></p>
                                    <p class="text-muted">Obuhvata dokumenta koja važe tokom celog projekta, nezavisno od faze izvođenja.</p>

                                    <ul>
                                        <li>1.01 Prijave</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>1.02 Rešenja</li>
                                        <ul>
                                            <li>1.02.1 Rešenja OIR</li>
                                            <li>1.02.2 Rešenja OP</li>
                                        </ul>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>1.03 Imenovanja</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>1.04 Ugovori</li>
                                        <ul>
                                            <li>1.04.1 Dobavljači</li>
                                            <li>1.04.2 Investitor</li>
                                            <li>1.04.3 Konsultanti</li>
                                            <li>1.04.4 Porizvođači</li>
                                        </ul>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>1.05 Primopredaja</li>
                                        <ul>
                                            <li>1.05.1 Geodestka primopredaja</li>
                                            <li>1.05.2 Zapisnik o primopredaji</li>
                                            <li>1.05.3 Zapisnik o stanju radova</li>
                                            <li>1.05.4 Primopredaja radova</li>
                                        </ul>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>1.06 Dozvole</li>
                                        <ul>
                                            <li>1.06.1 Građevinska dozvola</li>
                                            <li>1.06.2 Katastar vodovoda</li>
                                            <li>1.06.3 KTP katastar crteži</li>
                                        </ul>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>1.07 QMS</li>
                                        <ul>
                                            <li>1.07.1 QMS-Prilozi</li>
                                            <li>1.07.2 Radno</li>
                                        </ul>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>1.08 OLGK</li>
                                        <ul>
                                            <li>1.08.1 2025. godina</li>
                                            <li> 1.08.2 2026. godina</li>
                                        </ul>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <p><b>Napomena:</b>Rukovodioci radova na gradilištu da najkasnije do 25. u mesecu, za tekući mesec, postave Građevinske knjige na SC portal.</p>
                                        <p>U okviru portala otvoriti putanju:</p>
                                        <p>1.0 Administracija / 1.08 OLGK</p>
                                        <p>U tom folderu napraviti novi folder sa nazivom tekućeg meseca</p>
                                        <p>(primer: 1.0 Administracija / 1.08 OLGK / Februar)</p>
                                        <p>Klikom na dugme „Dodaj dokument“ izvršiti upload Građevinskih knjiga.</p>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>1.09 Situacije</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>1.10 Ponude</li>
                                        <ul>
                                            <li>1.10.1 Odobrene ponude</li>
                                            <li>1.10.2 Ulazne ponude</li>
                                            <li>1.10.3 Analiza ponude</li>
                                        </ul>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>1.11 Otpremnice materijala _ Prebaciti iz Administracije u Nabavke</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>1.12 Računi</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>1.13 Set optštih dokumenata</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <!-- 2.0 Komunikacija -->
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#komunikacija">
                                    <i class="bi bi-folder text-dark me-2"></i> <strong>2.0 Komunikacija</strong>
                                </button>
                            </h2>
                            <div id="komunikacija" class="accordion-collapse collapse" data-bs-parent="#folderStructure">
                                <div class="accordion-body">
                                    <p><strong>Folder za kompletnu zvaničnu komunikaciju vezanu za projekat.</strong></p>
                                    <ul>
                                        2.01 Izlaz – sva dokumenta poslata sa projekta ka trećim stranama
                                        <ul>
                                            <li>2.01.1 Obaveštenja – zvanična obaveštenja</li>
                                            <li>2.01.2 Podnesci materijala (MS) – dostava materijala na odobrenje</li>
                                            <li>2.01.3 Metodologija radova (MTS) – tehnologije i postupci</li>
                                            <li>2.01.4 Upit za informacija ( RFI ) – upiti za informaciju</li>
                                            <li>2.01.5 Zahtev za izmenu ( RFC ) – zahtevi za izmenu</li>
                                            <li>2.01.6 Transmitali ( TRM ) – transmitali</li>
                                            <li>2.01.7 Dopisi – ostala korespondencija</li>
                                            <li>2.01.8 Tehnička dokumentacija( TD )</li>
                                        </ul>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>2.02 ULAZ – sva dokumenta primljena na projekat</li>
                                        <ul>
                                            <li>2.02.1 Obaveštenja</li>
                                            <li>2.02.2 Odgovori</li>
                                            <li>2.02.3 Dopisi</li>
                                            <li>2.02.4 Nalozi</li>
                                        </ul>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>2.03 Protokol sa sastanka ( MoM )</li>
                                        <ul>
                                            <li>2.03.1 Sastanak-Investitora</li>
                                        </ul>
                                    </ul>
                                    <ul>
                                        <li>2.04 Matrica Komunikacije</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>2.05 Organigram</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>2.06 Podizvođači</li>
                                    </ul>
                                    <p class="text-muted">Služi za dokazivanje toka komunikacije i sledljivosti odluka.</p>

                                    <!-- Šabloni i obrasci za preuzimanje (komunikacija) -->


                                </div>
                            </div>
                        </div>

                        <!-- 3.0 Projektovanje -->
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#projektovanje">
                                    <i class="bi bi-folder text-dark me-2"></i> <strong>3.0 Projektovanje</strong>
                                </button>
                            </h2>
                            <div id="projektovanje" class="accordion-collapse collapse" data-bs-parent="#folderStructure">
                                <div class="accordion-body">
                                    <p><strong>Folder za projektnu dokumentaciju po fazama razvoja projekta.</strong></p>
                                    <p>Od idejnog rešenja do izvedenog stanja.</p>
                                    <p class="text-muted">Svaka faza ima jasno definisan podfolder radi kontrole verzija i izmena.</p>

                                    <ul>
                                        <li>3.01 PGD</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>3.02 Tender</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>3.03 Tehnička dok</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>3.04 PZI</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>3.05 Izvođenje</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>3.06 Izmene</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>3.07 PIO</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>3.08 Elaborati</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>3.09 3D modeli</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>3.10 IDP</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>3.11 Uslovi javnih institucija</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <!-- 4.0 Izvođenje -->
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#izvodjenje">
                                    <i class="bi bi-folder text-dark me-2"></i> <strong>4.0 Izvođenje</strong>
                                </button>
                            </h2>
                            <div id="izvodjenje" class="accordion-collapse collapse" data-bs-parent="#folderStructure">
                                <div class="accordion-body">
                                    <p><strong>Folder za dokumentaciju nastalu tokom realizacije radova na gradilištu.</strong></p>
                                    <p class="text-muted">Obuhvata tehničku, organizacionu, finansijsku i izveštajnu dokumentaciju izvođenja.</p>

                                    <ul>
                                        <li>4.01 OLGK kooperanata</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>4.02 Računi kooperanata</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>4.03 Situacije kooperanata</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>4.04 Upravljanje otpadom</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>4.05 Upravljanje kvalitetom</li>
                                        <ul>
                                            <li>4.05.1 Ček lista</li>
                                            <li>4.05.2 NCR</li>
                                            <li>4.05.3 Ispitivanje</li>
                                        </ul>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>4.06 Nabavka</li>
                                        <ul>
                                            <li>4.06.1 Plan nabavke</li>
                                            <li>4.06.2 Nalozi</li>
                                            <li>4.06.3 Otpremince</li>
                                            <li>4.06.4 Računi</li>
                                        </ul>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>4.07 Dinamički planovi</li>
                                        <ul>
                                            <li>4.07.1 Dvonedeljni</li>
                                            <li>4.07.2 Mesečni</li>
                                            <li>4.07.3 Importi za plan ugovaranja</li>
                                            <li>4.07.4 Ažuriranje progresa  radova na projektu</li>
                                        </ul>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>4.08 Izveštavanje</li>
                                        <ul>
                                            <li>4.08.1 Dnevni izveštaji</li>
                                            <li>4.08.2 Nedeljni izveštaji</li>
                                            <li>4.08.3 Mesečni izveštaji</li>
                                        </ul>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>4.09 Fotodokumentacija</li>
                                    </ul>

                                    <!-- Šabloni i obrasci za preuzimanje (izvođenje) -->
                                    <div class="mt-4">
                                        <h6 class="mb-2"><i class="bi bi-download"></i> Šabloni i obrasci</h6>
                                        <ul class="list-group">
                                            <li class="list-group-item">
                                                <a href="{{ asset('sabloniIzvodjenje/' . rawurlencode('Propratno pismo primer.docx')) }}" download class="text-decoration-none">
                                                    <i class="bi bi-file-earmark-arrow-down me-2"></i> Preuzmi dokument — Propratno pismo primer.docx
                                                </a>
                                            </li>
                                            <li class="list-group-item">
                                                <a href="{{ asset('sabloniIzvodjenje/' . rawurlencode('Zahtev za odobrenje materijala MAR obrazac.xlsx')) }}" download class="text-decoration-none">
                                                    <i class="bi bi-file-earmark-arrow-down me-2"></i> Preuzmi dokument — Zahtev za odobrenje materijala MAR obrazac
                                                </a>
                                            </li>

                                            <!-- Izveštaji -->
                                            <li class="list-group-item">
                                                <a href="{{ asset('sabloniIzvodjenje/' . rawurlencode('Procenat izvrsenja prilog izvestajima.xlsx')) }}" download class="text-decoration-none">
                                                    <i class="bi bi-file-earmark-arrow-down me-2"></i> Preuzmi dokument — Procenat izvrsenja prilog izvestajima
                                                </a>
                                            </li>
                                            <li class="list-group-item">
                                                <a href="{{ asset('sabloniIzvodjenje/izvestaji/' . rawurlencode('Prilog 07_DI.OB.48 Dnevni izvestaj.docx')) }}" download class="text-decoration-none">
                                                    <i class="bi bi-file-earmark-arrow-down me-2"></i> Preuzmi dokument — Prilog 07 Dnevni izveštaj
                                                </a>
                                            </li>
                                            <li class="list-group-item">
                                                <a href="{{ asset('sabloniIzvodjenje/izvestaji/' . rawurlencode('Prilog 08 _DI.OB.49 Nedeljni izvestaj.docx')) }}" download class="text-decoration-none">
                                                    <i class="bi bi-file-earmark-arrow-down me-2"></i> Preuzmi dokument — Prilog 08 Nedeljni izveštaj
                                                </a>
                                            </li>
                                            <li class="list-group-item">
                                                <a href="{{ asset('sabloniIzvodjenje/izvestaji/' . rawurlencode('Prilog 09_DI.OB.50 MESECNI IZVESTAJ_model.docx')) }}" download class="text-decoration-none">
                                                    <i class="bi bi-file-earmark-arrow-down me-2"></i> Preuzmi dokument — Prilog 09 Mesečni izveštaj
                                                </a>
                                            </li>

                                            <!-- Ček liste -->
                                            <li class="list-group-item">
                                                <a href="{{ asset('sabloniIzvodjenje/cekListaGradilista/' . rawurlencode('Prilog 18_DI.OB.59 Check lista SC gradilista.xlsx')) }}" download class="text-decoration-none">
                                                    <i class="bi bi-file-earmark-arrow-down me-2"></i> Preuzmi dokument — Prilog 18 Check lista gradilišta
                                                </a>
                                            </li>

                                            <!-- Kontrola kvaliteta -->
                                            <li class="list-group-item">
                                                <a href="{{ asset('sabloniIzvodjenje/kontrolaKvaliteta/' . rawurlencode('DI.OB.07 Kontrola kvaliteta celicne konstrukcije rev03.doc')) }}" download class="text-decoration-none">
                                                    <i class="bi bi-file-earmark-arrow-down me-2"></i> Preuzmi dokument — DI.OB.07 Kontrola kvaliteta čelične konstrukcije
                                                </a>
                                            </li>
                                            <li class="list-group-item">
                                                <a href="{{ asset('sabloniIzvodjenje/kontrolaKvaliteta/' . rawurlencode('DI.OB.08 Kontrola kvaliteta betonske konstrukcije.doc')) }}" download class="text-decoration-none">
                                                    <i class="bi bi-file-earmark-arrow-down me-2"></i> Preuzmi dokument — DI.OB.08 Kontrola kvaliteta betonske konstrukcije
                                                </a>
                                            </li>
                                            <li class="list-group-item">
                                                <a href="{{ asset('sabloniIzvodjenje/kontrolaKvaliteta/' . rawurlencode('DI.OB.09 Kontrola kvaliteta spoljne instalacije vodovoda.doc')) }}" download class="text-decoration-none">
                                                    <i class="bi bi-file-earmark-arrow-down me-2"></i> Preuzmi dokument — DI.OB.09 Kontrola kvaliteta vodovod
                                                </a>
                                            </li>
                                            <li class="list-group-item">
                                                <a href="{{ asset('sabloniIzvodjenje/kontrolaKvaliteta/' . rawurlencode('DI.OB.10 Kontrola kvaliteta spoljne instalacije kanalizacije.doc')) }}" download class="text-decoration-none">
                                                    <i class="bi bi-file-earmark-arrow-down me-2"></i> Preuzmi dokument — DI.OB.10 Kontrola kvaliteta kanalizacija
                                                </a>
                                            </li>
                                            <li class="list-group-item">
                                                <a href="{{ asset('sabloniIzvodjenje/kontrolaKvaliteta/' . rawurlencode('DI.OB.11 Kontrola kvaliteta energetske  instalacije_osvetljenje.docx')) }}" download class="text-decoration-none">
                                                    <i class="bi bi-file-earmark-arrow-down me-2"></i> Preuzmi dokument — DI.OB.11 Kontrola kvaliteta energetske instalacije
                                                </a>
                                            </li>
                                            <li class="list-group-item">
                                                <a href="{{ asset('sabloniIzvodjenje/kontrolaKvaliteta/' . rawurlencode('DI.OB.12 Kontrola kvaliteta elektricne instalacije_Strukturni kablovski sistem i optika.docx')) }}" download class="text-decoration-none">
                                                    <i class="bi bi-file-earmark-arrow-down me-2"></i> Preuzmi dokument — DI.OB.12 Kontrola kvaliteta električne instalacije
                                                </a>
                                            </li>
                                            <li class="list-group-item">
                                                <a href="{{ asset('sabloniIzvodjenje/kontrolaKvaliteta/' . rawurlencode('DI.OB.13 Kontrola kvaliteta elektricne instalacije_Kontrola pristupa, cctv, protivprovala ozvučenje.docx')) }}" download class="text-decoration-none">
                                                    <i class="bi bi-file-earmark-arrow-down me-2"></i> Preuzmi dokument — DI.OB.13 Kontrola kvaliteta električne instalacije (pristup/CCTV)
                                                </a>
                                            </li>
                                            <li class="list-group-item">
                                                <a href="{{ asset('sabloniIzvodjenje/kontrolaKvaliteta/' . rawurlencode('DI.OB.14 Kontrola kvaliteta elektricne instalacije_dojava požara dojava gasa.docx')) }}" download class="text-decoration-none">
                                                    <i class="bi bi-file-earmark-arrow-down me-2"></i> Preuzmi dokument — DI.OB.14 Kontrola kvaliteta (dojava požara/gasa)
                                                </a>
                                            </li>
                                            <li class="list-group-item">
                                                <a href="{{ asset('sabloniIzvodjenje/kontrolaKvaliteta/' . rawurlencode('DI.OB.15 Kontrola kvaliteta termotehnickeinstalacije_pumpe, bojleri, klimatizacija visokogradnja.docx')) }}" download class="text-decoration-none">
                                                    <i class="bi bi-file-earmark-arrow-down me-2"></i> Preuzmi dokument — DI.OB.15 Kontrola kvaliteta termotehničke instalacije
                                                </a>
                                            </li>
                                            <li class="list-group-item">
                                                <a href="{{ asset('sabloniIzvodjenje/kontrolaKvaliteta/' . rawurlencode('DI.OB.16 Zapisnik o kontrolisanju skrivenih radova_Temelji.doc')) }}" download class="text-decoration-none">
                                                    <i class="bi bi-file-earmark-arrow-down me-2"></i> Preuzmi dokument — DI.OB.16 Zapisnik (temelji)
                                                </a>
                                            </li>
                                            <li class="list-group-item">
                                                <a href="{{ asset('sabloniIzvodjenje/kontrolaKvaliteta/' . rawurlencode('DI.OB.17 Zapisnik o kontrolisanju skrivenih radova_Vodovodne instalacije.doc')) }}" download class="text-decoration-none">
                                                    <i class="bi bi-file-earmark-arrow-down me-2"></i> Preuzmi dokument — DI.OB.17 Zapisnik (vodovodne instalacije)
                                                </a>
                                            </li>
                                            <li class="list-group-item">
                                                <a href="{{ asset('sabloniIzvodjenje/kontrolaKvaliteta/' . rawurlencode('DI.OB.18 Zapisnik o kontrolisanju skrivenih radova_Kanalizacione instalacije.doc')) }}" download class="text-decoration-none">
                                                    <i class="bi bi-file-earmark-arrow-down me-2"></i> Preuzmi dokument — DI.OB.18 Zapisnik (kanalizacione instalacije)
                                                </a>
                                            </li>
                                            <li class="list-group-item">
                                                <a href="{{ asset('sabloniIzvodjenje/kontrolaKvaliteta/' . rawurlencode('DI.OB.54 Kontrola kvaliteta za zemljane radove.doc')) }}" download class="text-decoration-none">
                                                    <i class="bi bi-file-earmark-arrow-down me-2"></i> Preuzmi dokument — DI.OB.54 Kontrola kvaliteta zemljani radovi
                                                </a>
                                            </li>
                                            <li class="list-group-item">
                                                <a href="{{ asset('sabloniIzvodjenje/' . rawurlencode('Preispitivanje izmena u procesu izgradnje objekta.docx')) }}" download class="text-decoration-none">
                                                    <i class="bi bi-file-earmark-arrow-down me-2"></i> Preuzmi dokument — Preispitivanje izmena u procesu izgradnje objekta
                                                </a>
                                            </li>
                                        </ul>
                                    <hr>
                                    <ul>
                                        <li>4.10 Građevinski dnevnik</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>4.11 Karneti</li>
                                    </ul>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- 5.0 BZnR -->
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#bznr">
                                    <i class="bi bi-folder text-dark me-2"></i> <strong>5.0 BZnR</strong>
                                </button>
                            </h2>
                            <div id="bznr" class="accordion-collapse collapse" data-bs-parent="#folderStructure">
                                <div class="accordion-body">
                                    <p><strong>Folder za dokumentaciju iz oblasti bezbednosti i zdravlja na radu.</strong></p>
                                    <p class="text-muted">Sadrži planove, prijave, izveštaje, nalaze i zapisnike inspekcija.</p>

                                    <ul>
                                        <li>5.01 PPM</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>5.02 Elaborat</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>5.03 Prijava radova</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>5.04 Stručni nalazi</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>5.05 SC Dokumentacija</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>5.06 Plan BZnR</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>5.07 Izveštaji</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>5.08 Inspekcijski nadzor</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>5.09 Podizvođači</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>5.10 Nedeljni izveštaj</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <!-- 6.0 Tehnički prijem -->
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#prijem">
                                    <i class="bi bi-folder text-dark me-2"></i> <strong>6.0 Tehnički prijem</strong>
                                </button>
                            </h2>
                            <div id="prijem" class="accordion-collapse collapse" data-bs-parent="#folderStructure">
                                <div class="accordion-body">
                                    <p><strong>Folder za dokumentaciju potrebnu za tehnički pregled.</strong></p>
                                    <p class="text-muted">Uključuje upotrebnu dozvolu i zvanični završetak projekta.</p>
                                    <ul>
                                        <li>6.01 Astetno-tehnička dokumentacija</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>6.02 Građevinski dnevnik</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>6.03 Građevinske knjige</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>6.04 Geodetski elaborati</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>6.05 Izjave OIR</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>6.06 Opšta dokumentacija</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>6.07 Rešenje nadzor</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>6.08 Rešenje OIR</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>6.09 Primopredajni zapisnici</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>6.10 Lista primedbi</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>6.11 Glavni zapisnik o primopredaji objekta</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>6.12 Ugledni primeri dokumentacije</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>6.13 Ugovori Kooperanata</li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li>6.14 Odgovori o rezultatima inspekcijskog nadzora</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <!-- 7.0 Primopredaja -->
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#primopredaja">
                                    <i class="bi bi-folder text-dark me-2"></i> <strong>7.0 Primopredaja radova</strong>
                                </button>
                            </h2>
                            <div id="primopredaja" class="accordion-collapse collapse" data-bs-parent="#folderStructure">
                                <div class="accordion-body">
                                    <p><strong>Folder za dokumentaciju vezanu za kontrolu izvedenih radova.</strong></p>
                                    <p class="text-muted">Sadrži dokumenta za zvaničnu primopredaju objekta.</p>
                                    <ul>
                                        <li><strong>7.01 Zapsinici o kontroli izvedenih radova</strong></li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li><strong>7.02 Liste primedbi (Snag)</strong></li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li><strong>7.03 Zapisnici otklanjanje primedbi (Desnag)</strong></li>
                                    </ul>
                                    <hr>
                                    <ul>
                                        <li><strong>7.04 Primoprodajni zapisnici</strong></li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <!-- 8.0 Razno -->
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#razno">
                                    <i class="bi bi-folder text-muted me-2"></i> <strong>8.0 Razno</strong>
                                </button>
                            </h2>
                            <div id="razno" class="accordion-collapse collapse" data-bs-parent="#folderStructure">
                                <div class="accordion-body">
                                    <p><strong>Privremeni folder za dokumenta koja nisu trenutno klasifikovana.</strong></p>
                                    <div class="alert alert-warning mb-0">
                                        <i class="bi bi-exclamation-triangle"></i> Dokumenti se iz ovog foldera <strong>moraju naknadno razvrstati</strong> u odgovarajuće celine.
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2.0 Nomenklatura dokumenata -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning text-dark">
                    <h4 class="mb-0"><i class="bi bi-file-text"></i> 2. Nomenklatura dokumenata</h4>
                </div>
                <div class="card-body">
                    <!-- 2.1 Format naziva -->
                    <h5 class="text-dark mt-3"><i class="bi bi-tag"></i> 2.1 Format naziva dokumenta</h5>
                    <p>Svi dokumenti se čuvaju pod standardizovanim nazivom:</p>
                    <div class="alert alert-dark">
                        <code style="font-size: 1.1em;">[Oznaka projekta]_[Oznaka dokumenta]_[Kratak opis]_[Datum]_v[Verzija]</code>
                    </div>

                    <div class="card bg-light">
                        <div class="card-body">
                            <h6 class="text-dark"><i class="bi bi-example"></i> Primer:</h6>
                            <code class="text-dark" style="font-size: 1.2em;">PRJ-01_RFI_Temelji_2026-01-18_v01.pdf</code>
                        </div>
                    </div>

                    <!-- 2.2 Pravila imenovanja -->
                    <h5 class="text-dark mt-4"><i class="bi bi-pencil-square"></i> 2.2 Pravila imenovanja</h5>
                    <table class="table table-bordered">
                        <thead class="table-light">
                            <tr>
                                <th>Pravilo</th>
                                <th>Opis</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><strong>Format datuma</strong></td>
                                <td><code>YYYY-MM-DD</code> (npr. 2026-01-18)</td>
                            </tr>
                            <tr>
                                <td><strong>Verzije</strong></td>
                                <td>Počinju od <code>v01</code></td>
                            </tr>
                            <tr>
                                <td><strong>Dozvoljeni karakteri</strong></td>
                                <td>Slova, brojevi, <code>-</code> i <code>_</code></td>
                            </tr>
                            <tr>
                                <td><strong>Zabranjeno</strong></td>
                                <td>Razmaci i specijalni karakteri (!, @, #, $, %, itd.)</td>
                            </tr>
                            <tr>
                                <td><strong>Jezik</strong></td>
                                <td>Srpski (latinica)</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 3.0 Verzije dokumenata -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning text-dark">
                    <h4 class="mb-0"><i class="bi bi-arrow-repeat"></i> 3. Verzije dokumenata</h4>
                </div>
                <div class="card-body">
                    <!-- 3.1 Pravilo verziranja -->
                    <h5 class="text-dark mt-3"><i class="bi bi-list-ol"></i> 3.1 Pravilo verziranja</h5>
                    <ul class="list-group mb-3">
                        <li class="list-group-item">
                            <i class="bi bi-arrow-right-circle text-warning"></i> Svaka izmena dokumenta <strong>zahteva novu verziju</strong>
                        </li>
                        <li class="list-group-item">
                            <i class="bi bi-arrow-right-circle text-warning"></i> Verzije se numerišu uzastopno: <code>v01</code>, <code>v02</code>, <code>v03</code>…
                        </li>
                    </ul>

                    <!-- 3.2 Datum u nazivu -->
                    <h5 class="text-dark mt-4"><i class="bi bi-calendar-check"></i> 3.2 Datum u nazivu</h5>
                    <div class="alert alert-light border">
                        <p class="mb-2"><strong>Datum označava dan izrade ili izmene dokumenta</strong></p>
                        <p class="mb-0">Izmena dokumenta podrazumeva promenu:</p>
                        <ul class="mb-0">
                            <li>Datuma</li>
                            <li>Verzije</li>
                        </ul>
                    </div>

                    <!-- 3.3 Arhiviranje -->
                    <h5 class="text-dark mt-4"><i class="bi bi-archive"></i> 3.3 Arhiviranje</h5>
                    <div class="alert alert-danger">
                        <i class="bi bi-x-circle"></i> <strong>Prethodne verzije se NE brišu!</strong>
                    </div>
                    <div class="alert alert-success">
                        <i class="bi bi-check-circle"></i> Sve verzije ostaju u <strong>istom folderu</strong> radi sledljivosti.
                    </div>

                    <!-- Primer verziranja -->
                    <div class="card bg-light mt-4">
                        <div class="card-header">
                            <h6 class="mb-0"><i class="bi bi-example"></i> Primer verziranja:</h6>
                        </div>
                        <div class="card-body">
                            <ul class="list-unstyled mb-0">
                                <li class="mb-2"><i class="bi bi-file-earmark-pdf text-danger"></i> <code>PRJ-01_Plan_Radova_2026-01-10_v01.pdf</code> <span class="badge bg-secondary">Originalna verzija</span></li>
                                <li class="mb-2"><i class="bi bi-file-earmark-pdf text-danger"></i> <code>PRJ-01_Plan_Radova_2026-01-15_v02.pdf</code> <span class="badge bg-info">Prva izmena</span></li>
                                <li class="mb-2"><i class="bi bi-file-earmark-pdf text-danger"></i> <code>PRJ-01_Plan_Radova_2026-01-18_v03.pdf</code> <span class="badge bg-success">Trenutna verzija</span></li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Download section -->
            <div class="card border-primary shadow-sm">
                <div class="card-body text-center">
                    <h5 class="text-dark"><i class="bi bi-info-circle"></i> Dodatne informacije</h5>
                    <p class="text-muted mb-0">Za detaljnija pitanja o organizaciji dokumentacije, obratite se rukovodiocu projekta ili administratoru portala.</p>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    // Enable tooltips
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
    var tooltipList = tooltipTriggerList.map(function(tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl)
    })
</script>
@endpush
@endsection