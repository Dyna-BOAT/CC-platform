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
                        Zapisnik se radi <strong>u Collision-u</strong>, u pet koraka na stranici zapisnika:
                        <strong>1.</strong> audio → transkript,
                        <strong>2.</strong> AI obrada,
                        <strong>3.</strong> pregled i izmena (učesnici, dnevni red, zaključci),
                        <strong>4.</strong> prilozi,
                        <strong>5.</strong> označi dokument spremnim — Word ide na Drive projekta, a učesnici odmah dobijaju
                        <strong>mejl i zvono</strong> sa linkom ka dokumentu.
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
                                    <p class="mt-3 mb-2">
                                        Na listi: <code>Otvori</code> vidi samo <strong>autor</strong> (i admin) — to je radna stranica sa svim koracima.
                                        Ostali prijavljeni korisnici vide dugme <code>Dokument</code>: samo Word / Drive, bez izmene.
                                    </p>
                                    <p class="mb-2">
                                        Ako se sastanak odnosi na konkretan projekat, pri kreiranju <strong>izaberite taj projekat</strong>
                                        (na listi filter <code>Projekat</code>, pa <code>Novi zapisnik</code>).
                                        Projekat <strong>nije obavezan za sve tipove</strong> — npr. interni sastanak može i bez njega.
                                        Kad je projekat izabran, Word kasnije ide na Drive tog projekta; bez projekta ostaje u aplikaciji.
                                        Ako ste krenuli sa kontrolnog panela, projekat možete dodati u koraku 3
                                        (<code>Pregled / izmena</code>) i sačuvati format.
                                    </p>
                                    <p class="mb-0 small text-muted">
                                        Snimanje sa kontrolnog panela kreira zapisnik tipa <strong>koordinacioni sastanak</strong>.
                                        Tip možete promeniti na stranici zapisnika pre AI obrade.
                                        Tipovi: koordinacioni, kooperanti (uz grupu radova), interni, investitori.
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
                                        <li><strong>Prvi put</strong> (i posle svakog novog izbora prozora): posle izbora taba
                                            <strong>vratite se na tab Collision-a</strong>. Chrome tada pita za mikrofon —
                                            kliknite <strong>Allow / Dozvoli</strong>. Ako ostanete na Teams/Meet tabu,
                                            dozvola se ne vidi i snimanje ne krene.</li>
                                        <li>Stavite <strong>slušalice</strong> da ne bude eho.</li>
                                        <li>Kad sastanak završi: <code>Zaustavi i preuzmi</code>, pa isti fajl pošaljite na Whisper.</li>
                                    </ol>
                                    <div class="alert alert-danger py-2 mb-0 small">
                                        Ako zaboravite <strong>Share tab audio</strong>, transkript će imati samo vas, bez ostalih učesnika.
                                        Zaustavite, ponovite izbor taba i uključite audio.
                                        Ako posle izbora prozora ništa se ne dešava, Collision tab je u pozadini —
                                        vratite se na njega i dozvolite mikrofon.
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
                                    5) AI obrada
                                </button>
                            </h2>
                            <div id="za-c-ai" class="accordion-collapse collapse"
                                 aria-labelledby="za-h-ai" data-bs-parent="#zapisnikAppAccordion">
                                <div class="accordion-body">
                                    <ol>
                                        <li>Kad postoji transkript, u koraku <strong>2. AI obrada</strong> izaberite tip sastanka
                                            (koordinacioni, kooperanti, interni, investitori). Za kooperante izaberite i grupu radova.</li>
                                        <li>Kliknite <code>Pokreni AI obradu (Ollama)</code>. Stranica sama proverava status; može potrajati nekoliko minuta.
                                            Ako je AI zauzet drugim zapisnikom, sačekajte i osvežite stranicu.</li>
                                        <li>Rezultat ide u korak 3 (dnevni red, tok, zaključci, zadaci). Sirovi Whisper tekst u koraku 1 ostaje netaknut.</li>
                                    </ol>
                                    <p class="mb-0 small text-muted">
                                        AI ne šalje audio ponovo na Whisper. Radi samo nad sirovim transkriptom.
                                        Menjati i brisati zapisnik može autor ili admin.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="za-h-pregled">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#za-c-pregled" aria-expanded="false" aria-controls="za-c-pregled">
                                    6) Pregled, učesnici i izmena
                                </button>
                            </h2>
                            <div id="za-c-pregled" class="accordion-collapse collapse"
                                 aria-labelledby="za-h-pregled" data-bs-parent="#zapisnikAppAccordion">
                                <div class="accordion-body">
                                    <p>
                                        Korak <strong>3. Pregled / izmena</strong> je mesto gde se zapisnik čita i ispravlja
                                        pre Word-a i slanja. Obavezno <code>Sačuvaj format</code> posle izmena.
                                    </p>
                                    <ul>
                                        <li>Projekat (ako se sastanak odnosi na projekat; nije obavezan za sve tipove),
                                            naslov, tip sastanka, broj, datum, mesto, vreme (za koordinacioni).</li>
                                        <li>Izlazni format: <strong>Word (.docx)</strong> ili PDF (štampa iz pregledača).</li>
                                        <li><strong>Ko je prisustvovao</strong> — od ovoga zavise obaveštenja (vidi ispod).</li>
                                        <li>Za koordinacioni sastanak: ko je odsustvovao.</li>
                                        <li>Dnevni red, tok sastanka, zaključci, aktivnosti / zadaci, ko je vodio zapisnik, kome se dostavlja.</li>
                                    </ul>
                                    <div class="alert alert-info py-2">
                                        <strong>Učesnici:</strong> u polje kucajte email. Prikazuju se korisnici iz sistema —
                                        izaberite osobu da postane „čip“. Ako osobe nema u Collision-u, upišite mejl i kliknite
                                        <code>Dodaj email</code> (ili Enter). Format u dokumentu je <code>Ime &lt;email&gt;</code>.
                                    </div>
                                    <ul class="small mb-0">
                                        <li>Bez email adresa u učesnicima, pri označavanju spremnim <strong>nema kome da se pošalje</strong> obaveštenje.</li>
                                        <li>Ko ima nalog sa tim mejlom, dobija i zvono u aplikaciji. Ostali dobijaju samo mejl (ako je Gmail povezan).</li>
                                        <li>Ako vidite poruku <em>Samo pregled</em>, niste autor — možete čitati i preuzeti Word, ali ne menjati.</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="za-h-prilozi">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#za-c-prilozi" aria-expanded="false" aria-controls="za-c-prilozi">
                                    7) Prilozi (slike u Word)
                                </button>
                            </h2>
                            <div id="za-c-prilozi" class="accordion-collapse collapse"
                                 aria-labelledby="za-h-prilozi" data-bs-parent="#zapisnikAppAccordion">
                                <div class="accordion-body">
                                    <p class="mb-2">
                                        U koraku <strong>4. Prilozi</strong> dodajte slike (više odjednom). Ulaze u Word dokument.
                                    </p>
                                    <p class="mb-0 small text-muted">
                                        Posle dodavanja ili uklanjanja priloga, ako je zapisnik već bio označen spremnim,
                                        oznaka se skida — treba ponovo <code>Označi spreman</code> (obaveštenja idu ponovo).
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="za-h-export-word">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#za-c-export-word" aria-expanded="false" aria-controls="za-c-export-word">
                                    8) Preuzimanje Word-a
                                </button>
                            </h2>
                            <div id="za-c-export-word" class="accordion-collapse collapse"
                                 aria-labelledby="za-h-export-word" data-bs-parent="#zapisnikAppAccordion">
                                <div class="accordion-body">
                                    <p>Posle sačuvanog formata preuzmite dokument sa liste ili sa stranice zapisnika.</p>
                                    <ul>
                                        <li>Na listi: dugme <code>Word</code> (ili <code>Preuzmi Word</code> ako je ručno otpremljen fajl).</li>
                                        <li>Na stranici zapisnika: veliko dugme <code>Preuzmi Word (.docx)</code> na dnu
                                            (ili <code>Otvori PDF pregled</code> ako je izlazni format PDF).</li>
                                    </ul>
                                    <p class="mb-2">
                                        Za <strong>koordinacioni</strong> sastanak izvoz je obrazac <strong>DI.OB.01</strong>
                                        (zaglavlje: broj, datum, mesto, prisutni, odsutni; tabela: tema, konstatacije, akcija, odgovoran, rok —
                                        BZR, kvalitet, dinamika, kašnjenje, finansije, nabavka, novi projekat, razno).
                                    </p>
                                    <p class="mb-2">
                                        Ostali tipovi sastanaka dobijaju jednostavniji Word (agenda, tok, zaključci, zadaci).
                                    </p>
                                    <div class="alert alert-light border mb-0 small">
                                        Ovo je samo preuzimanje za proveru. Slanje učesnicima ide tek kad u koraku 5
                                        označite dokument spremnim. Ako Word ne može da se otvori ili fali sadržaj,
                                        sačuvajte format ponovo pa preuzmite još jednom.
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="za-h-ready">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#za-c-ready" aria-expanded="false" aria-controls="za-c-ready">
                                    9) Označi da je dokument spreman
                                </button>
                            </h2>
                            <div id="za-c-ready" class="accordion-collapse collapse"
                                 aria-labelledby="za-h-ready" data-bs-parent="#zapisnikAppAccordion">
                                <div class="accordion-body">
                                    <p>
                                        Posle čitanja i izmena, u koraku <strong>5. Označi da je dokument spreman</strong>
                                        potvrdite da je zapisnik tačan. <strong>Obaveštenja učesnicima šalju se odmah</strong>
                                        (mejl sa vašeg Gmail-a i zvono u aplikaciji).
                                    </p>
                                    <ol>
                                        <li>Pročitajte dnevni red, tok, zaključke i zadatke. Ispravite greške i sačuvajte format.</li>
                                        <li>Proverite da učesnici imaju email (korak 3) — bez adresa nema slanja.</li>
                                        <li>Po želji otpremite gotov <code>.docx</code> umesto Word-a iz aplikacije
                                            (<code>Gotov Word umesto generisanog</code>).</li>
                                        <li>Štiklirajte potvrdu i kliknite <code>Označi spreman i pošalji obaveštenja</code>.</li>
                                    </ol>
                                    <ul class="small mb-3">
                                        <li>Ako je zapisnik vezan za projekat, Word ide na Drive u folder
                                            <code>2.0 Komunikacija / 2.03 Protokol sa sastanka ( MoM )</code>
                                            (za sastanak sa investitorima: <code>2.03.1 Sastanak-Investitora</code>).
                                            Na stranici se pojavljuje link ka tom fajlu.</li>
                                        <li>Bez projekta ili bez Drive foldera, dokument ostaje u aplikaciji — slanje i dalje radi.</li>
                                        <li>Ako Gmail nije povezan: zvono u aplikaciji i dalje ide korisnicima sa nalogom,
                                            a mejl pošaljite kad povežete nalog (Profil → Poveži Gmail), preko <code>Pošalji ponovo</code>.</li>
                                        <li>Ako posle toga menjate format ili priloge, oznaka se skida — treba ponovo označiti
                                            (dugme tada piše <code>Sačuvaj ponovo i pošalji obaveštenja</code>).</li>
                                    </ul>
                                    <p class="mb-0 small text-muted">
                                        Dok dokument nije spreman, dugme <code>Pošalji ponovo</code> na listi je sivo
                                        (<code>Nije spreman</code>).
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="za-h-mail">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#za-c-mail" aria-expanded="false" aria-controls="za-c-mail">
                                    10) Šta primalac vidi i ponovno slanje
                                </button>
                            </h2>
                            <div id="za-c-mail" class="accordion-collapse collapse"
                                 aria-labelledby="za-h-mail" data-bs-parent="#zapisnikAppAccordion">
                                <div class="accordion-body">
                                    <p class="mb-3">
                                        U mejlu i u zvonu primalac dobija <strong>link ka dokumentu</strong>, ne celu radnu stranicu zapisnika.
                                        Otvara se kratka stranica: <code>Otvori dokument</code> (Drive, ako postoji) i
                                        <code>Preuzmi Word</code>. Autor i dalje može <code>Otvori zapisnik</code> za izmene.
                                    </p>
                                    <p class="mb-3">
                                        Obaveštenja odlaze pri označavanju da je dokument spreman.
                                        Dugme <code>Pošalji ponovo</code> (kad je već spreman) služi ako treba dodati adrese
                                        ili ponovo poslati mejl — npr. kad Gmail nije bio povezan.
                                    </p>
                                    <ol>
                                        <li>Na listi ili na stranici zapisnika kliknite <code>Pošalji ponovo</code>
                                            (ako je već slato: <code>Obaveštenje poslato — pošalji ponovo</code>).</li>
                                        <li>Otvori se forma: tip <strong>Zapisnik sastanka</strong>, primaoci, naslov i poruka.</li>
                                        <li>Primaoci se unapred popune iz polja učesnika (<code>Ime &lt;email&gt;</code>). Možete dodati ili skinuti adrese.</li>
                                        <li>Poruka već sadrži naslov, datum, projekat i link. Po potrebi je dopunite, pa <code>Pošalji email</code>.</li>
                                    </ol>
                                    <div class="alert alert-warning py-2 small">
                                        Mejl ide sa <strong>vašeg Gmail naloga</strong>. Ako nije povezan:
                                        Profil → <strong>Poveži Gmail nalog</strong>, pa pokušajte ponovo.
                                    </div>
                                    <ul class="small">
                                        <li>Prva adresa je <strong>To</strong>, ostale <strong>CC</strong>.</li>
                                        <li>Posle slanja dugme postaje sivo, ali i dalje možete poslati ponovo.</li>
                                    </ul>
                                    @php
                                        $mailShotPath = 'media/zapisnik-sastanka/email-obavestenje.png';
                                        $mailShotExists = file_exists(public_path($mailShotPath));
                                    @endphp
                                    @if($mailShotExists)
                                        <figure class="mb-0 mt-3">
                                            <img src="{{ asset($mailShotPath) }}"
                                                 alt="Primer mejla: Zapisnik sastanka sa linkom za pregled u aplikaciji"
                                                 class="img-fluid rounded border shadow-sm"
                                                 style="max-width: 100%;">
                                            <figcaption class="text-muted small mt-2 mb-0">
                                                Primer mejla koji primalac vidi: naslov, datum i link ka dokumentu.
                                            </figcaption>
                                        </figure>
                                    @else
                                        <div class="alert alert-secondary border small mb-0 mt-3">
                                            Snimak ekrana primera mejla još nije u
                                            <code>public/{{ $mailShotPath }}</code>.
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="za-h-word">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#za-c-word" aria-expanded="false" aria-controls="za-c-word">
                                    11) Gotov Word bez snimanja
                                </button>
                            </h2>
                            <div id="za-c-word" class="accordion-collapse collapse"
                                 aria-labelledby="za-h-word" data-bs-parent="#zapisnikAppAccordion">
                                <div class="accordion-body">
                                    <p class="mb-0">
                                        Na listi zapisnika postoji <code>Dodaj već gotov Word zapisnik</code>.
                                        Otpremite <code>.docx</code> (do 20 MB), izaberite projekat, tip i datum.
                                        Fajl je dostupan svim prijavljenim korisnicima za preuzimanje.
                                        I ovaj zapisnik treba označiti spremnim (korak 5) pre slanja obaveštenja —
                                        tada ide na Drive projekta, ako projekat ima folder.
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
