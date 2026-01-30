@extends('layouts.app')
@section('content')
<div class="py-5">
    <div class="card shadow-sm">
        <div class="card-body">
            <h1 class="h3 mb-3">Politika privatnosti</h1>

            <p class="text-muted">Vaša privatnost nam je važna. Ova politika objašnjava koje podatke prikupljamo, zašto ih koristimo i kako ih štitimo.</p>

            <section class="row gy-3">
                <div class="col-12">
                    <h5>Koje informacije prikupljamo</h5>
                    <p>Prikupljamo informacije koje nam dobrovoljno dostavite (npr. ime, email), kao i tehničke podatke o korišćenju servisa (IP adresa, logovi, kolačići).</p>
                </div>

                <div class="col-12 col-md-6">
                    <h5>Kako koristimo podatke</h5>
                    <p>Podatke koristimo za pružanje usluge, komunikaciju, sigurnost platforme, i za ispunjavanje zakonskih obaveza.</p>
                </div>

                <div class="col-12 col-md-6">
                    <h5>Deljenje podataka</h5>
                    <p>Ne delimo podatke sa trećim stranama osim kada je to neophodno za rad servisa, u skladu sa ugovorima ili zakonom.</p>
                </div>

                <div class="col-12">
                    <h5>Bezbednost</h5>
                    <p>Primеnjujemo standardne tehničke i organizacione mere za zaštitu podataka. Međutim, nijedan sistem nije potpuno bezbedan.</p>
                </div>

                <div class="col-12 col-md-6">
                    <h5>Vaša prava</h5>
                    <p>Imate pravo na pristup, ispravku, brisanje i prigovor obrade podataka; za zahteve koristite kontakt adresu administracije.</p>
                </div>

                <div class="col-12 col-md-6">
                    <h5>Kontakt</h5>
                    <p>Za pitanja o privatnosti kontaktirajte administratora sistema.</p>
                </div>

                <div class="col-12">
                    <h5>Korišćenje poslovnog Google naloga i integracije</h5>
                    <p>Platforma podržava integraciju sa Google nalogom preduzeća (Drive, Gmail i drugi Google servisi) kako bi se omogućio pristup i upravljanje dokumentima i fajlovima vezanim za projekte.</p>
                    <p>Pristup i autorizacija se obavljaju putem Google OAuth protokola koristeći poslovne (organizacione) naloge. Administratori organizacije mogu imati pristup metapodacima i autorizacionim informacijama radi održavanja i bezbednosti.</p>
                    <p>Podaci koji se prenose ili skladište kroz Google servise podležu Google-ovim politikama privatnosti i bezbednosti, kao i internim pravilima vaše organizacije. Molimo vas da ne postavljate poverljive informacije bez prethodne saglasnosti i da pratite interne smernice za deljenje podataka.</p>
                    <p>Ako želite da opozovete pristup Google integracijama ili imate pitanja o načinu obrade podataka kroz Google servise, kontaktirajte administratora sistema.</p>
                </div>
            </section>
        </div>
    </div>
</div>
@endsection
