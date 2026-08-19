@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="row justify-content-center">
        <div class="col-lg-11 col-xl-10">
            <div class="card shadow-sm">
                <div class="card-header bg-info text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h4 class="mb-0"><i class="bi bi-mic"></i> Uputstvo: Zapisnik sastanka u aplikaciji</h4>
                    <div class="d-flex gap-2">
                        <a href="{{ route('meeting.zapisnik.index') }}" class="btn btn-sm btn-light">Otvori zapisnike</a>
                        <a href="{{ route('uputstvo.index') }}" class="btn btn-sm btn-light">← Sva uputstva</a>
                    </div>
                </div>
                <div class="card-body">
                    <p class="lead mb-3">
                        Zapisnik se radi <strong>u Collision-u</strong>: snimanje na stranici (mikrofon ili online sastanak),
                        transkript preko <strong>Whisper</strong>, zatim AI obrada i Word (obrazac DI.OB.01 za koordinacioni sastanak).
                    </p>
                    <div class="alert alert-warning py-2 mb-4">
                        <strong>Važno:</strong> audio se <strong>ne čuva na serveru</strong>. Posle snimanja obavezno
                        <strong>Zaustavi i preuzmi</strong> (fajl ide u Downloads). Ako zatvorite tab pre preuzimanja, snimak se gubi.
                        Zatim taj fajl pošaljite na Whisper.
                    </div>

                    <div class="accordion" id="zapisnikAppAccordion">

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="za-h-pristup">
                                <button class="accordion-button" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#za-c-pristup" aria-expanded="true" aria-controls="za-c-pristup">
                                    1) Odakle se pokreće snimanje
                                </button>
                            </h2>
                            <div id="za-c-pristup" class="accordion-collapse collapse show"
                                 aria-labelledby="za-h-pristup" data-bs-parent="#zapisnikAppAccordion">
                                <div class="accordion-body">
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Dugme</th>
                                                    <th>Gde</th>
                                                    <th>Šta radi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td><code>Snimi sastanak</code></td>
                                                    <td>Kontrolni panel, iznad liste tendera</td>
                                                    <td>Novi koordinacioni zapisnik + snimanje <strong>mikrofona</strong> (uživo, ista prostorija)</td>
                                                </tr>
                                                <tr>
                                                    <td><code>Snimi online sastanak</code></td>
                                                    <td>Kontrolni panel, iznad liste tendera</td>
                                                    <td>Novi koordinacioni zapisnik + snimanje <strong>mikrofona i zvuka taba</strong> (Teams / Meet / Zoom u Chrome-u)</td>
                                                </tr>
                                                <tr>
                                                    <td><code>Zapisnik Sastanka</code></td>
                                                    <td>Kontrolni panel, ili pregled projekta → kartica Zapisnik</td>
                                                    <td>Lista svih zapisnika, filter po projektu i datumu, ručni upload Word-a, ili <code>Novi zapisnik</code> sa izborom tipa sastanka</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <p class="mt-3 mb-0 small text-muted">
                                        Snimanje sa kontrolnog panela kreira zapisnik tipa <strong>koordinacioni sastanak</strong>.
                                        Tip možete promeniti na stranici zapisnika pre AI obrade.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="za-h-snimanje">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#za-c-snimanje" aria-expanded="false" aria-controls="za-c-snimanje">
                                    2) Snimanje uživo (mikrofon)
                                </button>
                            </h2>
                            <div id="za-c-snimanje" class="accordion-collapse collapse"
                                 aria-labelledby="za-h-snimanje" data-bs-parent="#zapisnikAppAccordion">
                                <div class="accordion-body">
                                    <ol class="mb-3">
                                        <li>Otvorite zapisnik (dugme sa panela ili <code>Novi zapisnik</code>).</li>
                                        <li>U koraku <strong>1. Audio → transkript</strong> kliknite <code>Snimaj mikrofon</code>
                                            (ili <code>Počni snimanje</code> ako ste došli sa panela).</li>
                                        <li>Chrome će zatražiti dozvolu za mikrofon — dozvolite.</li>
                                        <li>Telefon / laptop stavite bliže govornicima. Ne zatvarajte ovaj tab tokom snimanja.</li>
                                        <li>Na kraju kliknite <code>Zaustavi i preuzmi</code>. Fajl se preuzima na računar (obično <em>Downloads</em>).</li>
                                        <li>Ispod, u polju audio fajla, izaberite preuzeti snimak i kliknite <code>Pošalji na Whisper</code>.</li>
                                    </ol>
                                    <div class="alert alert-light border mb-0 small">
                                        Preporuka: govoriti razgovetno, bez preklapanja; slušalice ako ima zvučnika.
                                        Status <strong>Whisper Online</strong> treba da bude zelen pre slanja.
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="za-h-online">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#za-c-online" aria-expanded="false" aria-controls="za-c-online">
                                    3) Snimanje online sastanka (Teams / Meet / Zoom)
                                </button>
                            </h2>
                            <div id="za-c-online" class="accordion-collapse collapse"
                                 aria-labelledby="za-h-online" data-bs-parent="#zapisnikAppAccordion">
                                <div class="accordion-body">
                                    <p>Koristite <strong>Chrome</strong> ili Edge. Sastanak otvorite u <strong>posebnom tabu</strong>.</p>
                                    <ol>
                                        <li>Kliknite <code>Snimi online sastanak</code> na kontrolnom panelu
                                            (ili na zapisniku <code>Snimaj mikrofon + drugi tab</code>).</li>
                                        <li>U Chrome prozoru izaberite baš <strong>Chrome Tab</strong> u kome je sastanak
                                            (ne ceo ekran, ako možete da izbegnete).</li>
                                        <li>Obavezno uključite <strong>Share tab audio</strong>. Bez toga se čuje samo vaš mikrofon.</li>
                                        <li>Dozvolite i mikrofon. Stavite <strong>slušalice</strong> da ne bude eho.</li>
                                        <li>Kad sastanak završi: <code>Zaustavi i preuzmi</code>, pa isti fajl pošaljite na Whisper.</li>
                                    </ol>
                                    <div class="alert alert-danger py-2 mb-0 small">
                                        Ako zaboravite <strong>Share tab audio</strong>, transkript će imati samo vas, bez ostalih učesnika.
                                        Zaustavite, ponovite izbor taba i uključite audio.
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="za-h-whisper">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#za-c-whisper" aria-expanded="false" aria-controls="za-c-whisper">
                                    4) Transkript (Whisper)
                                </button>
                            </h2>
                            <div id="za-c-whisper" class="accordion-collapse collapse"
                                 aria-labelledby="za-h-whisper" data-bs-parent="#zapisnikAppAccordion">
                                <div class="accordion-body">
                                    <ol class="mb-3">
                                        <li>Izaberite audio fajl (mp3, wav, m4a, webm…) i kliknite <code>Pošalji na Whisper</code>.</li>
                                        <li>Status posla se vidi na bedžu <code>Whisper job</code> (queued → processing → done).</li>
                                        <li>Sirovi tekst se pojavljuje u polju <strong>Sirovi transkript</strong>. Taj tekst se <strong>ne briše</strong> kasnijom AI obradom.</li>
                                    </ol>
                                    <p class="mb-2">Ako je Whisper <strong>zauzet</strong>, snimak ulazi u red — ostavite stranicu otvorenu ili osvežite kasnije.</p>
                                    <p class="mb-0 small text-muted">
                                        Korak 1 je samo prepoznavanje govora. Sređivanje u zapisnik je korak 2.
                                        Možete i da otpremite snimak snimljen telefonom (nije obavezno snimati u browseru).
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="za-h-ai">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#za-c-ai" aria-expanded="false" aria-controls="za-c-ai">
                                    5) AI obrada i Word
                                </button>
                            </h2>
                            <div id="za-c-ai" class="accordion-collapse collapse"
                                 aria-labelledby="za-h-ai" data-bs-parent="#zapisnikAppAccordion">
                                <div class="accordion-body">
                                    <ol>
                                        <li>Kad postoji transkript, u koraku <strong>2. AI obrada</strong> izaberite tip sastanka
                                            (koordinacioni, kooperanti, interni, investitori). Za kooperante izaberite i grupu radova.</li>
                                        <li>Pokrenite AI obradu. Stranica sama proverava status; može potrajati nekoliko minuta.</li>
                                        <li>Pregledajte teme, zaključke i akcije. Ispravite imena i rokove ručno ako treba.</li>
                                        <li>Sačuvajte format, po potrebi dodajte priloge, pa preuzmite <strong>Word</strong>.</li>
                                    </ol>
                                    <p class="mb-2">
                                        Za <strong>koordinacioni</strong> sastanak izvoz je obrazac <strong>DI.OB.01</strong>
                                        (prisutni, odsutni, teme: BZR, kvalitet, dinamika, kašnjenje, finansije, nabavka, novi projekat, razno).
                                    </p>
                                    <p class="mb-0 small text-muted">
                                        AI ne šalje audio ponovo na Whisper. Radi samo nad sirovim transkriptom.
                                        Menjati i brisati zapisnik može autor ili admin.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="za-h-word">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#za-c-word" aria-expanded="false" aria-controls="za-c-word">
                                    6) Gotov Word bez snimanja
                                </button>
                            </h2>
                            <div id="za-c-word" class="accordion-collapse collapse"
                                 aria-labelledby="za-h-word" data-bs-parent="#zapisnikAppAccordion">
                                <div class="accordion-body">
                                    <p class="mb-0">
                                        Na listi zapisnika postoji <code>Dodaj već gotov Word zapisnik</code>.
                                        Otpremite <code>.docx</code> (do 20 MB), izaberite projekat, tip i datum.
                                        Fajl je dostupan svim prijavljenim korisnicima za preuzimanje.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="alert alert-light border mt-4 mb-0">
                        Alternativa (telefon + TurboScribe + ChatGPT):
                        <a href="{{ route('uputstvo.zapisnik-sastanka') }}">starije uputstvo za snimanje van aplikacije</a>.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
