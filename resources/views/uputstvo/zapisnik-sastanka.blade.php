@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                <h1 class="h3 text-dark mb-0">
                    <i class="bi bi-journal-check"></i> Uputstvo: Kreiranje zapisnika sa sastanka
                </h1>
                <div class="d-flex gap-2">
                    <a href="{{ route('uputstvo.index') }}" class="btn btn-sm btn-outline-secondary">Sva uputstva</a>
                    <a href="{{ route('dashboard') }}" class="btn btn-sm btn-secondary">Nazad</a>
                </div>
            </div>

            <div class="card mb-4 shadow-sm border-info">
                <div class="card-header bg-info text-white">
                    <h4 class="mb-0">Pregled postupka</h4>
                </div>
                <div class="card-body">
                    <p class="lead mb-3">
                        Zapisnik sa sastanka priprema se u tri koraka: <strong>snimanje audio zapisa</strong> na telefonu,
                        <strong>automatska transkripcija</strong> putem TurboScribe platforme i
                        <strong>izrada zapisnika</strong> u ChatGPT-u na osnovu transkripta.
                    </p>
                    <ol class="mb-0">
                        <li>Snimite sastanak aplikacijom Voice Recorder (Samsung).</li>
                        <li>Po potrebi skratite snimak na delove do 30 minuta.</li>
                        <li>Pošaljite audio na TurboScribe i preuzmite transkript.</li>
                        <li>U ChatGPT-u pripremite profesionalan zapisnik sa zaključcima i aktivnostima.</li>
                    </ol>
                </div>
            </div>

            {{-- VIDEO DEMONSTRACIJE --}}
            <div class="card mb-4 shadow-sm border-success">
                <div class="card-header bg-success text-white">
                    <h4 class="mb-0"><i class="bi bi-camera-video"></i> Video demonstracije</h4>
                    <div class="small fw-normal mt-1 opacity-75">
                        Snimanje, trimovanje i slanje audio zapisa na transkripciju
                    </div>
                </div>
                <div class="card-body">
                    <p class="text-muted small mb-4">
                        Kratki video snimci ekrana telefona pokazuju korake u aplikaciji Voice Recorder.
                        Tekstualno uputstvo je u nastavku stranice.
                    </p>

                    @include('uputstvo.partials.video-instrukcija', [
                        'title' => '1. Snimanje audio zapisa',
                        'filename' => '01-snimanje-audia.mp4',
                        'anchor' => 'snimanje',
                        'caption' => 'Pokretanje snimanja, postavljanje telefona i čuvanje snimka sa nazivom sastanka.',
                    ])

                    @include('uputstvo.partials.video-instrukcija', [
                        'title' => '2. Trimovanje (skraćivanje) snimka',
                        'filename' => '02-trimovanje-audia.mp4',
                        'anchor' => 'trimovanje',
                        'caption' => 'Deljenje dužeg sastanka na delove do 30 minuta pomoću opcije Edit / Trim.',
                    ])

                    @include('uputstvo.partials.video-instrukcija', [
                        'title' => '3. Slanje na transkripciju',
                        'filename' => '03-slanje-na-transkript.mp4',
                        'anchor' => 'transkript',
                        'caption' => 'Deljenje audio fajla i upload na TurboScribe radi automatske transkripcije.',
                    ])
                </div>
            </div>

            {{-- VOICE RECORDER --}}
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-dark text-white">
                    <h4 class="mb-0">Snimanje audio zapisa sastanka</h4>
                    <div class="small fw-normal mt-1 opacity-75">
                        Uputstvo za snimanje i isecanje audio snimaka u aplikaciji Voice Recorder (Samsung)
                    </div>
                </div>
                <div class="card-body">
                    <p>
                        Ovo uputstvo opisuje postupak snimanja sastanaka i skraćivanja audio zapisa u aplikaciji
                        <strong>Voice Recorder</strong> na Samsung mobilnim telefonima, radi lakše pripreme transkripta
                        i zapisnika sa sastanka.
                    </p>

                    <h5 class="h6 text-secondary fw-semibold mt-4">
                        1. Snimanje novog sastanka
                        <a href="#video-snimanje" class="small text-decoration-none fw-normal">(video)</a>
                    </h5>
                    <ol>
                        <li>Otvoriti aplikaciju <strong>Voice Recorder</strong>.</li>
                        <li>Pritisnuti dugme <strong>Record</strong> (●).</li>
                        <li>Telefon postaviti što bliže učesnicima sastanka ili na sredinu stola radi kvalitetnijeg snimka.</li>
                        <li>Tokom sastanka nije potrebno prekidati snimanje.</li>
                        <li>Po završetku sastanka pritisnuti dugme <strong>Stop</strong> (■).</li>
                        <li>Uneti naziv snimka (poželjno u formatu):<br>
                            <span class="text-muted">Primer: <em>OTP Banka - 14.05.2026 - Prvi deo</em></span>
                        </li>
                        <li>Sačuvati snimak.</li>
                    </ol>

                    <h5 class="h6 text-secondary fw-semibold mt-4">2. Otvaranje postojećeg snimka</h5>
                    <ol>
                        <li>Pokrenuti aplikaciju Voice Recorder.</li>
                        <li>Izabrati željeni audio snimak sa liste.</li>
                        <li>Pokrenuti reprodukciju kako bi se proverilo da li je snimak ispravan.</li>
                    </ol>

                    <h5 class="h6 text-secondary fw-semibold mt-4">
                        3. Skraćivanje (Trim) audio snimka
                        <a href="#video-trimovanje" class="small text-decoration-none fw-normal">(video)</a>
                    </h5>
                    <p>Ukoliko je snimak veći od 30 minuta, potrebno ga je podeliti na kraće delove:</p>
                    <ol>
                        <li>Otvoriti željeni snimak.</li>
                        <li>Izabrati opciju <strong>Edit</strong> (ikona olovke), ukoliko je dostupna na uređaju.</li>
                        <li>Pomeriti markere na početak i kraj dela koji želite da zadržite.</li>
                        <li>Izabrati opciju <strong>Trim</strong> ili <strong>Scissors</strong>.</li>
                        <li>Potvrditi brisanje neželjenog dela snimka.</li>
                        <li>Sačuvati izmenjeni snimak kao:
                            <ul>
                                <li><strong>Save as new recording</strong> (preporučeno), ili</li>
                                <li><strong>Replace original</strong>, ukoliko želite da zamenite originalni fajl.</li>
                            </ul>
                        </li>
                    </ol>

                    <h5 class="h6 text-secondary fw-semibold mt-4">4. Preporuka za dužinu snimka</h5>
                    <p>Za obradu putem AI alata preporučuje se da jedan audio zapis traje:</p>
                    <ul>
                        <li><strong>do 30 minuta</strong>,</li>
                        <li>odnosno da duži sastanci budu podeljeni na više kraćih snimaka.</li>
                    </ul>
                    <p class="mb-0">Na taj način obrada transkripta je brža i preglednija.</p>

                    <h5 class="h6 text-secondary fw-semibold mt-4">
                        5. Slanje na transkripciju
                        <a href="#video-transkript" class="small text-decoration-none fw-normal">(video)</a>
                    </h5>
                    <p>Nakon skraćivanja:</p>
                    <ol>
                        <li>Podeliti (<strong>Share</strong>) audio fajl.</li>
                        <li>Poslati ga na odabranu platformu za transkripciju (npr. TurboScribe).</li>
                        <li>Po prijemu transkripta, isti proslediti u ChatGPT radi:
                            <ul>
                                <li>lekture,</li>
                                <li>formatiranja,</li>
                                <li>izrade zapisnika,</li>
                                <li>izdvajanja zaključaka,</li>
                                <li>definisanja aktivnosti i odgovornih lica.</li>
                            </ul>
                        </li>
                    </ol>

                    <div class="alert alert-light border mt-4 mb-0">
                        <div class="fw-semibold mb-2">Preporuke za kvalitet snimka</div>
                        <ul class="mb-0">
                            <li>Telefon postaviti na sredinu stola.</li>
                            <li>Izbegavati pomeranje telefona tokom sastanka.</li>
                            <li>Govoriti razgovetno i bez istovremenog pričanja više učesnika.</li>
                            <li>Po mogućstvu zatvoriti prozore i smanjiti pozadinsku buku.</li>
                            <li>Voditi računa da baterija telefona bude dovoljno napunjena pre početka sastanka.</li>
                        </ul>
                    </div>
                </div>
            </div>

            {{-- TURBOSCRIBE --}}
            <div class="card mb-4 shadow-sm border-primary">
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0">Transkript — TurboScribe AI</h4>
                    <div class="small fw-normal mt-1 opacity-75">
                        Uputstvo za korišćenje TurboScribe za transkripciju sastanaka
                    </div>
                </div>
                <div class="card-body">
                    <p class="mb-4">
                        <strong>Svrha:</strong> Ovo uputstvo opisuje postupak korišćenja platforme TurboScribe za automatsku
                        transkripciju audio snimaka sastanaka i pripremu teksta za izradu zapisnika.
                    </p>

                    <h5 class="h6 text-secondary fw-semibold">1. Pristup platformi</h5>
                    <ol>
                        <li>Otvoriti internet pregledač.</li>
                        <li>Posetiti platformu <a href="https://turboscribe.ai" target="_blank" rel="noopener">TurboScribe</a>.</li>
                        <li>Prijaviti se na korisnički nalog.</li>
                    </ol>
                    <p class="text-muted small">Napomena: Besplatna verzija omogućava obradu do 3 audio ili video snimka dnevno.</p>

                    <h5 class="h6 text-secondary fw-semibold mt-4">2. Dodavanje audio snimka</h5>
                    <ol>
                        <li>Kliknuti na dugme <strong>Upload Files</strong>.</li>
                        <li>Izabrati audio snimak sa telefona ili računara.</li>
                        <li>Sačekati da se fajl učita.</li>
                    </ol>

                    <h5 class="h6 text-secondary fw-semibold mt-4">3. Podešavanje transkripcije</h5>
                    <p>Prilikom pokretanja transkripcije izabrati:</p>
                    <ul>
                        <li><strong>Language:</strong> Serbian</li>
                        <li><strong>Speaker Recognition (Speaker Identification):</strong> uključiti ukoliko sastanak ima više učesnika.</li>
                        <li><strong>Transcription Mode:</strong> Default ili Highest Accuracy (ukoliko je dostupno).</li>
                    </ul>
                    <p>Nakon podešavanja kliknuti na <strong>Transcribe</strong>.</p>

                    <h5 class="h6 text-secondary fw-semibold mt-4">4. Obrada transkripta</h5>
                    <ul>
                        <li>Sačekati da TurboScribe završi obradu audio snimka.</li>
                        <li>Vreme obrade zavisi od dužine snimka, ali je najčešće nekoliko minuta.</li>
                        <li>Po završetku biće prikazan kompletan transkript sastanka.</li>
                    </ul>

                    <h5 class="h6 text-secondary fw-semibold mt-4">5. Pregled i preuzimanje transkripta</h5>
                    <p>
                        Kontrolna tabla:
                        <a href="https://turboscribe.ai/dashboard" target="_blank" rel="noopener">turboscribe.ai/dashboard</a>
                    </p>
                    <p>Po završetku transkripcije moguće je:</p>
                    <ul>
                        <li>kopirati kompletan tekst,</li>
                        <li>preuzeti TXT dokument,</li>
                        <li>preuzeti DOCX dokument,</li>
                        <li>preuzeti PDF dokument (ukoliko je dostupno).</li>
                    </ul>
                    <p>Za dalju obradu preporučuje se <strong>TXT</strong> ili <strong>DOCX</strong> format.</p>
                    <p class="mb-0">
                        Dodavanje novog audio zapisa: klikom na dugme <strong>TRANSCRIBE FILES</strong> dodajemo nove audio snimke.
                    </p>

                    <h5 class="h6 text-secondary fw-semibold mt-4">6. Dalja obrada u ChatGPT</h5>
                    <ol>
                        <li>Kopirati kompletan transkript ili učitati preuzeti dokument u ChatGPT.</li>
                        <li>Zatražiti izradu zapisnika u zavisnosti od tipa sastanka, na primer:
                            <ul class="mt-2">
                                <li>Izradi profesionalan zapisnik sa sastanka.</li>
                                <li>Grupiši informacije po projektima.</li>
                                <li>Izdvoji zaključke.</li>
                                <li>Izdvoji dogovorene aktivnosti.</li>
                                <li>Navedi odgovorna lica.</li>
                                <li>Navedi rokove.</li>
                                <li>Prikaži otvorena pitanja.</li>
                                <li>Ukloni vremenske oznake.</li>
                                <li>Jezik pisma: srpski latinica.</li>
                                <li>Pripremi zapisnik u Word formatu.</li>
                            </ul>
                        </li>
                    </ol>

                    <h5 class="h6 text-secondary fw-semibold mt-4">7. Preporuke</h5>
                    <ul>
                        <li>Audio snimak treba da traje najviše 30 minuta radi brže obrade.</li>
                        <li>Za duže sastanke preporučuje se podela na više audio fajlova.</li>
                        <li>Koristiti kvalitetan audio snimak bez velike pozadinske buke.</li>
                        <li>Po završetku proveriti da li je TurboScribe pravilno prepoznao stručne nazive, imena projekata i nazive firmi.</li>
                    </ul>

                    <div class="alert alert-success border-0 mt-4 mb-0">
                        <div class="fw-semibold mb-2">Prednosti ovakvog načina rada</div>
                        <ul class="mb-0">
                            <li>Nema potrebe za ručnim vođenjem beleški tokom sastanka.</li>
                            <li>Automatski se dobija kompletan transkript razgovora.</li>
                            <li>Zapisnik se može pripremiti za svega nekoliko minuta.</li>
                            <li>Lakše je pratiti zaključke, aktivnosti, odgovorna lica i rokove.</li>
                            <li>Omogućava standardizovan način izrade zapisnika za sve projekte i koordinacione sastanke.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
