@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            <!-- Header -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1 class="h3 text-dark">
                    <i class="bi bi-folder-gear"></i> Uputstvo - Kreiranje kategorija radova
                </h1>
                <a href="{{ route('dashboard') }}" class="btn btn-secondary">
                    <i class="bi bi-arrow-left"></i> Nazad
                </a>
            </div>

            <!-- 1.0 Uvod -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning">
                    <h4 class="mb-0"><i class="bi bi-info-circle"></i> 1. Šta su kategorije radova?</h4>
                </div>
                <div class="card-body">
                    <p class="lead">Kategorije radova predstavljaju hijerarhijsku strukturu za organizaciju i klasifikaciju svih vrsta radova na građevinskim projektima.</p>
                    
                    <div class="alert alert-info">
                        <i class="bi bi-diagram-3"></i> <strong>Hijerarhijska struktura:</strong>
                        <div class="mt-3">
                            <ol class="mb-0">
                                <li><strong>Grupa radova</strong> - Najviši nivo, šifra formata <code>X.0.0.</code> (npr. <code>1.0.0.</code> "Geodetski radovi")</li>
                                <li><strong>Vrsta radova</strong> - Podkategorija grupe, šifra formata <code>X.Y.0.</code> (npr. <code>1.1.0.</code> "Snimanje terena")</li>
                                <li><strong>Pozicija radova</strong> - Podkategorija vrste, šifra formata <code>X.Y.Z.</code> (npr. <code>1.1.1.</code> "Snimanje građevinskih osa")</li>
                                <li><strong>Podpozicija radova</strong> - Opciono, najdetaljniji nivo, šifra formata <code>X.Y.Z.W.</code> (npr. <code>1.1.1.1.</code> "Osnovno snimanje")</li>
                            </ol>
                        </div>
                    </div>

                    <div class="alert alert-warning mt-3">
                        <i class="bi bi-exclamation-triangle"></i> <strong>Važno:</strong> Svaka kategorija ima jedinstvenu šifru od najmanje tri cifre odvojene tačkama koja se koristi za identifikaciju u dinamikama, planovima i tenderima.
                    </div>
                </div>
            </div>

            <!-- 2.0 Pristup kategorijama -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning">
                    <h4 class="mb-0"><i class="bi bi-box-arrow-in-right"></i> 2. Pristup stranici kategorija</h4>
                </div>
                <div class="card-body">
                    <h5 class="text-dark mt-3"><i class="bi bi-list-ol"></i> 2.1 Kako pristupiti</h5>
                    <ol class="list-group list-group-numbered">
                        <li class="list-group-item">Prijavite se na portal</li>
                        <li class="list-group-item">Sa Dashboard-a kliknite na dugme <span class="badge bg-dark">📁 Kategorije radova</span></li>
                        <li class="list-group-item">Ili direktno pristupite <a href="{{ route('kategorije.index') }}" target="_blank">ovde <i class="bi bi-box-arrow-up-right"></i></a></li>
                    </ol>

                    <div class="alert alert-primary mt-3">
                        <i class="bi bi-shield-lock"></i> <strong>Napomena:</strong> Kreiranje i izmena kategorija dostupni su samo administratorima.
                    </div>
                </div>
            </div>

            <!-- 3.0 Kreiranje grupa radova -->
            <div class="card mb-4 shadow-sm border-warning">
                <div class="card-header bg-warning">
                    <h4 class="mb-0"><i class="bi bi-1-circle"></i> 3. Kreiranje grupe radova</h4>
                </div>
                <div class="card-body">
                    <p class="lead">Grupa je najviši nivo u hijerarhiji i predstavlja opštu kategoriju radova.</p>

                    <h5 class="text-primary mt-3"><i class="bi bi-list-check"></i> Koraci:</h5>
                    <ol class="mb-3">
                        <li>Na stranici kategorija, pronaći sekciju <strong>"➕ Dodaj Nove Kategorije"</strong></li>
                        <li>U kartici <span class="badge bg-primary">Grupa Radova</span> popuniti polja:
                            <ul class="mt-2">
                                <li><strong>Šifra:</strong> Jedinstveni kod formata <code>X.0.0.</code> (npr. <code>1.0.0.</code>, <code>2.0.0.</code>, <code>3.0.0.</code>)</li>
                                <li><strong>Naziv:</strong> Opisni naziv grupe (npr. "Geodetski radovi", "Zemljani radovi")</li>
                            </ul>
                        </li>
                        <li>Kliknuti dugme <span class="badge bg-primary">Sačuvaj grupu</span></li>
                    </ol>

                    <div class="card bg-light mb-3">
                        <div class="card-header"><strong>Primer:</strong></div>
                        <div class="card-body">
                            <table class="table table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th>Šifra</th>
                                        <th>Naziv</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td><code>1.0.0.</code></td>
                                        <td>Geodetski radovi</td>
                                    </tr>
                                    <tr>
                                        <td><code>2.0.0.</code></td>
                                        <td>Zemljani radovi</td>
                                    </tr>
                                    <tr>
                                        <td><code>3.0.0.</code></td>
                                        <td>Betonski radovi</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="alert alert-warning">
                        <i class="bi bi-exclamation-circle"></i> <strong>Pravilo:</strong> Šifra grupe mora biti jedinstvena u formatu <code>X.0.0.</code> gde je X broj grupe (mora imati bar tri cifre odvojene tačkama).
                    </div>
                </div>
            </div>

            <!-- 4.0 Kreiranje vrste radova -->
            <div class="card mb-4 shadow-sm border-warning">
                <div class="card-header bg-warning">
                    <h4 class="mb-0"><i class="bi bi-2-circle"></i> 4. Kreiranje vrste radova</h4>
                </div>
                <div class="card-body">
                    <p class="lead">Vrsta je drugi nivo i mora pripadati postojećoj grupi radova.</p>

                    <h5 class="text-dark mt-3"><i class="bi bi-list-check"></i> Koraci:</h5>
                    <ol class="mb-3">
                        <li>U sekciji <strong>"➕ Dodaj Nove Kategorije"</strong> otvoriti karticu <span class="badge bg-info">Vrsta Radova</span></li>
                        <li>Popuniti polja:
                            <ul class="mt-2">
                                <li><strong>Grupa radova:</strong> Izabrati postojeću grupu iz padajućeg menija</li>
                                <li><strong>Šifra:</strong> Kod formata <code>X.Y.0.</code> (npr. <code>1.1.0.</code>, <code>1.2.0.</code>)</li>
                                <li><strong>Naziv:</strong> Opisni naziv vrste (npr. "Snimanje terena", "Iskolčenje")</li>
                            </ul>
                        </li>
                        <li>Kliknuti dugme <span class="badge bg-info">Sačuvaj vrstu</span></li>
                    </ol>

                    <div class="card bg-light mb-3">
                        <div class="card-header"><strong>Primer:</strong></div>
                        <div class="card-body">
                            <p class="mb-2"><strong>Za grupu "1.0.0. Geodetski radovi":</strong></p>
                            <table class="table table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th>Grupa</th>
                                        <th>Šifra vrste</th>
                                        <th>Naziv vrste</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td>1.0.0. Geodetski radovi</td>
                                        <td><code>1.1.0.</code></td>
                                        <td>Snimanje terena</td>
                                    </tr>
                                    <tr>
                                        <td>1.0.0. Geodetski radovi</td>
                                        <td><code>1.2.0.</code></td>
                                        <td>Iskolčenje</td>
                                    </tr>
                                    <tr>
                                        <td>1.0.0. Geodetski radovi</td>
                                        <td><code>1.3.0.</code></td>
                                        <td>Kontrolno snimanje</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="alert alert-info">
                        <i class="bi bi-lightbulb"></i> <strong>Saveti:</strong>
                        <ul class="mb-0 mt-2">
                            <li>Šifra vrste mora biti u formatu <code>X.Y.0.</code> gde X odgovara broju grupe, a Y je redni broj vrste</li>
                            <li>Mora imati tačno tri cifre odvojene tačkama</li>
                            <li>Druga cifra može biti višecifrena broj (npr. <code>1.10.0.</code>, <code>1.11.0.</code>)</li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- 5.0 Kreiranje pozicije radova -->
            <div class="card mb-4 shadow-sm border-warning">
                <div class="card-header bg-warning text-dark">
                    <h4 class="mb-0"><i class="bi bi-3-circle"></i> 5. Kreiranje pozicije radova</h4>
                </div>
                <div class="card-body">
                    <p class="lead">Pozicija je treći nivo i predstavlja konkretnu stavku radova unutar vrste.</p>

                    <h5 class="text-warning mt-3"><i class="bi bi-list-check"></i> Koraci:</h5>
                    <ol class="mb-3">
                        <li>Otvoriti karticu <span class="badge bg-warning">Pozicija Radova</span></li>
                        <li>Popuniti polja:
                            <ul class="mt-2">
                                <li><strong>Grupa radova:</strong> Izabrati grupu</li>
                                <li><strong>Vrsta radova:</strong> Izabrati vrstu (lista se filtrira prema grupi)</li>
                                <li><strong>Šifra:</strong> Kod formata <code>X.Y.Z.</code> (npr. <code>1.1.1.</code>, <code>1.1.2.</code>, <code>1.1.3.</code>)</li>
                                <li><strong>Naziv:</strong> Detaljan naziv pozicije</li>
                                <li><strong>JM (Jedinica mere):</strong> Opciono (m, m², m³, kg, kom, itd.)</li>
                            </ul>
                        </li>
                        <li>Kliknuti dugme <span class="badge bg-warning">Sačuvaj poziciju</span></li>
                    </ol>

                    <div class="card bg-light mb-3">
                        <div class="card-header"><strong>Primer:</strong></div>
                        <div class="card-body">
                            <p class="mb-2"><strong>Za vrstu "1.1.0. Snimanje terena":</strong></p>
                            <table class="table table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th>Vrsta</th>
                                        <th>Šifra pozicije</th>
                                        <th>Naziv pozicije</th>
                                        <th>JM</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td>1.1.0. Snimanje terena</td>
                                        <td><code>1.1.1.</code></td>
                                        <td>Snimanje građevinskih osa</td>
                                        <td>m²</td>
                                    </tr>
                                    <tr>
                                        <td>1.1.0. Snimanje terena</td>
                                        <td><code>1.1.2.</code></td>
                                        <td>Izrada katastarskog plana</td>
                                        <td>kom</td>
                                    </tr>
                                    <tr>
                                        <td>1.1.0. Snimanje terena</td>
                                        <td><code>1.1.3.</code></td>
                                        <td>Nivelacija terena</td>
                                        <td>m²</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="alert alert-success">
                        <i class="bi bi-check-circle"></i> <strong>Ovo je najčešće korišćen nivo!</strong> Većina stavki u dinamikama i tenderima koristi pozicije radova.
                    </div>
                </div>
            </div>

            <!-- 6.0 Kreiranje podpozicije radova -->
            <div class="card mb-4 shadow-sm border-warning">
                <div class="card-header bg-warning">
                    <h4 class="mb-0"><i class="bi bi-4-circle"></i> 6. Kreiranje podpozicije radova (Opciono)</h4>
                </div>
                <div class="card-body">
                    <p class="lead">Podpozicija je najdetaljniji, opcioni nivo za dodatnu podelu pozicija.</p>

                    <h5 class="text-dark mt-3"><i class="bi bi-list-check"></i> Koraci:</h5>
                    <ol class="mb-3">
                        <li>Otvoriti karticu <span class="badge bg-secondary">Podpozicija Radova</span></li>
                        <li>Popuniti polja:
                            <ul class="mt-2">
                                <li><strong>Grupa, Vrsta, Pozicija:</strong> Izabrati hijerarhiju</li>
                                <li><strong>Šifra:</strong> Kod formata <code>X.Y.Z.W.</code> (npr. <code>1.1.1.1.</code>, <code>1.1.1.2.</code>)</li>
                                <li><strong>Naziv:</strong> Najdetaljniji opis</li>
                                <li><strong>JM:</strong> Opciono</li>
                            </ul>
                        </li>
                        <li>Kliknuti dugme <span class="badge bg-secondary">Sačuvaj podpoziciju</span></li>
                    </ol>

                    <div class="card bg-light mb-3">
                        <div class="card-header"><strong>Primer:</strong></div>
                        <div class="card-body">
                            <p class="mb-2"><strong>Za poziciju "1.1.1. Snimanje građevinskih osa":</strong></p>
                            <table class="table table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th>Pozicija</th>
                                        <th>Šifra podpozicije</th>
                                        <th>Naziv podpozicije</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td>1.1.1. Snimanje građevinskih osa</td>
                                        <td><code>1.1.1.1.</code></td>
                                        <td>Osnovno snimanje</td>
                                    </tr>
                                    <tr>
                                        <td>1.1.1. Snimanje građevinskih osa</td>
                                        <td><code>1.1.1.2.</code></td>
                                        <td>Kontrolno snimanje</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="alert alert-info">
                        <i class="bi bi-info-circle"></i> Podpozicije se retko koriste, samo kada je potreban izuzetno visok nivo detaljnosti. Šifra mora imati četiri cifre odvojene tačkama formata <code>X.Y.Z.W.</code>
                    </div>
                </div>
            </div>

            <!-- 7.0 Izmena i brisanje -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-warning text-dark">
                    <h4 class="mb-0"><i class="bi bi-pencil-square"></i> 7. Izmena i brisanje kategorija</h4>
                </div>
                <div class="card-body">
                    <h5 class="text-warning mt-3"><i class="bi bi-pencil"></i> 7.1 Izmena postojeće kategorije</h5>
                    <ol class="mb-3">
                        <li>Pronaći željenu kategoriju u tabeli</li>
                        <li>Kliknuti na dugme <span class="badge bg-primary">✏️ Izmeni</span></li>
                        <li>U modalnom prozoru izmeniti potrebne podatke</li>
                        <li>Kliknuti <span class="badge bg-success">Sačuvaj izmene</span></li>
                    </ol>

                    <h5 class="text-danger mt-4"><i class="bi bi-trash"></i> 7.2 Brisanje kategorije</h5>
                    <div class="alert alert-danger">
                        <i class="bi bi-exclamation-triangle-fill"></i> <strong>UPOZORENJE:</strong> Brisanje kategorije je trajno i može uticati na postojeće podatke!
                    </div>
                    <ol class="mb-0">
                        <li>Pronaći željenu kategoriju u tabeli</li>
                        <li>Kliknuti na dugme <span class="badge bg-danger">🗑️ Obriši</span></li>
                        <li>Potvrditi brisanje u dijalogu</li>
                    </ol>

                    <div class="alert alert-warning mt-3">
                        <i class="bi bi-shield-exclamation"></i> <strong>Ograničenja brisanja:</strong>
                        <ul class="mb-0 mt-2">
                            <li>Grupa se ne može obrisati ako ima vrste radova</li>
                            <li>Vrsta se ne može obrisati ako ima pozicije radova</li>
                            <li>Pozicija se ne može obrisati ako ima podpozicije ili je korišćena u projektima</li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- 8.0 Korišćenje kategorija -->
            <div class="card mb-4 shadow-sm border-warning">
                <div class="card-header bg-warning">
                    <h4 class="mb-0"><i class="bi bi-check-circle"></i> 8. Kako se koriste kategorije</h4>
                </div>
                <div class="card-body">
                    <p class="lead">Nakon kreiranja, kategorije se automatski koriste širom sistema:</p>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <div class="card h-100">
                                <div class="card-header bg-warning">
                                    <strong><i class="bi bi-calendar-check"></i> Dinamika izvođenja</strong>
                                </div>
                                <div class="card-body">
                                    <ul class="mb-0">
                                        <li>Svaka aktivnost mora imati šifru iz kategorija</li>
                                        <li>Šifre se koriste za filtriranje i grupisanje</li>
                                        <li>Import iz Excel-a zahteva validne šifre</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <div class="card h-100">
                                <div class="card-header bg-warning">
                                    <strong><i class="bi bi-clipboard-check"></i> Plan ugovaranja</strong>
                                </div>
                                <div class="card-body">
                                    <ul class="mb-0">
                                        <li>Stavke plana povezane sa kategorijama</li>
                                        <li>Automatsko grupisanje po šiframa</li>
                                        <li>Lakše praćenje budžeta po kategorijama</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <div class="card h-100">
                                <div class="card-header bg-warning text-dark">
                                    <strong><i class="bi bi-file-earmark-text"></i> Tenderi</strong>
                                </div>
                                <div class="card-body">
                                    <ul class="mb-0">
                                        <li>Filtriranje ponuđača po kategorijama</li>
                                        <li>Povezivanje sa kompetencijama partnera</li>
                                        <li>Analiza ponuda po vrstama radova</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <div class="card h-100">
                                <div class="card-header bg-warning">
                                    <strong><i class="bi bi-building"></i> Kooperanti</strong>
                                </div>
                                <div class="card-body">
                                    <ul class="mb-0">
                                        <li>Definisanje oblasti rada partnera</li>
                                        <li>Povezivanje sa stručnostima</li>
                                        <li>Automatski predlozi za tendere</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 9.0 Najbolje prakse -->
            <div class="card mb-4 shadow-sm border-warning">
                <div class="card-header bg-warning">
                    <h4 class="mb-0"><i class="bi bi-star"></i> 9. Najbolje prakse</h4>
                </div>
                <div class="card-body">
                    <ul class="list-group list-group-flush">
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Planirajte strukturu unapred</strong> - Pre kreiranja, nacrtajte kompletnu hijerarhiju
                        </li>
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Budite konzistentni sa šiframa</strong> - Koristite standardni format: grupa <code>X.0.0.</code>, vrsta <code>X.Y.0.</code>, pozicija <code>X.Y.Z.</code>, podpozicija <code>X.Y.Z.W.</code> (sve šifre moraju imati bar tri cifre odvojene tačkama)
                        </li>
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Koristite jasne nazive</strong> - Izbegavajte skraćenice, budite deskriptivni
                        </li>
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Dodajte jedinice mere</strong> - Olakšava kasnije izračune i praćenje količina
                        </li>
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Kreirajte samo potrebne nivoe</strong> - Većina projekata ne zahteva podpozicije
                        </li>
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Dokumentujte strukturu</strong> - Napravite spisak svih kategorija za budućnost
                        </li>
                        <li class="list-group-item">
                            <i class="bi bi-check-circle text-success"></i> <strong>Testirajte pre masovnog kreiranja</strong> - Kreirajte nekoliko primera i proverite u projektima
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Quick access button -->
            <div class="card border-primary shadow-sm">
                <div class="card-body text-center">
                    <h5 class="text-primary"><i class="bi bi-box-arrow-up-right"></i> Pristupite kategorijama radova</h5>
                    <p class="text-muted">Kreirajte i upravljajte kategorijama za vaše projekte</p>
                    <a href="{{ route('kategorije.index') }}" class="btn btn-primary btn-lg" target="_blank">
                        <i class="bi bi-folder-gear"></i> Idi na Kategorije radova <span style="font-size: 1em;"> ↗</span>
                    </a>
                    <p class="text-muted mt-3 mb-0 small">Za dodatna pitanja, obratite se administratoru sistema.</p>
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
