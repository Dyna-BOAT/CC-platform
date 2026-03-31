@extends('layouts.app')
@include('layouts.navigation')
@section('content')
<div class="py-5">
    <div class="card shadow-sm">
        <div class="card-body">
            <h1 class="h3 mb-3">Politika korišćenja</h1>

            <p class="text-muted">Structura Portal predstavlja informacioni sistem i osnovno sredstvo za rad organizacije. Molimo vas da ga koristite odgovorno i dosledno.</p>

            <section class="row gy-3">
                <div class="col-12 col-md-6">
                    <h5>Svrha</h5>
                    <p>Ova politika definiše pravila korišćenja platforme, odgovornosti korisnika i osnovne smernice za čuvanje i razmenu podataka.</p>
                </div>
                <div class="col-12 col-md-6">
                    <h5>Dozvoljena upotreba</h5>
                    <p>Koristite servis za zakonite aktivnosti vezane za upravljanje projektima, dokumentacijom i komunikaciju sa poslovnim partnerima.</p>
                </div>

                <div class="col-12 col-md-6">
                    <h5>Registracija i nalog</h5>
                    <p>Korisnik je odgovoran za tačnost podataka pri registraciji i za bezbedno čuvanje pristupnih podataka. Deljenje naloga nije preporučeno.</p>
                </div>
                <div class="col-12 col-md-6">
                    <h5>Privatnost i podaci</h5>
                    <p>Podaci se obrađuju u skladu sa važećom Politikom privatnosti. Ne postavljajte poverljive podatke trećih lica bez njihove saglasnosti.</p>
                </div>

                <div class="col-12">
                    <h5>Sadržaj koji dodaje korisnik</h5>
                    <p>Korisnik zadržava prava nad svojim sadržajem, ali daje servisu neekskluzivnu licencu za prikaz i obradu tog sadržaja u okviru platforme.</p>

                    <h5>Zabranjeno ponašanje</h5>
                    <ul>
                        <li>Postavljanje nezakonitog, uvredljivog ili autorski zaštićenog sadržaja bez prava.</li>
                        <li>Ometanje rada servisa ili pokušaji neovlašćenog pristupa.</li>
                    </ul>
                </div>

                <div class="col-12 col-md-6">
                    <h5>Pristup dokumentima i metapodaci</h5>
                    <p>Dodavanje novih foldera i fajlova na servis treba da prate upustvo na platformi kako bi funkcije pregleda i preuzimanja radile ispravno.</p>
                </div>
                <div class="col-12 col-md-6">
                    <h5>Odobravanje i promene statusa</h5>
                    <p>Radnje kao što su „odobri ponudu“ ili „obriši stavku“ su auditarno zabeležene; pristup tim funkcijama može biti ograničen na određene uloge.</p>
                </div>

                <div class="col-12">
                    <h5>Kontakt</h5>
                    <p>Za pitanja ili prijavu sadržaja obratite se administratoru portala ili Vašem prvom nadređenom. Razvoj platforme je u toku. U vezi sa tim, molimo za razumevanje i saradnju.</p>
                </div>
            </section>
        </div>
    </div>
</div>
@endsection
