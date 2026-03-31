@extends('layouts.app')
@section('content')
<div class="py-5">
    <div class="card shadow-sm">
        <div class="card-body">
            <h1 class="h3 mb-3">Uslovi korišćenja</h1>

            <p class="text-muted">Ovi uslovi korišćenja definišu pravila i uslove pod kojima je dozvoljeno korišćenje platforme.</p>

            <section class="row gy-3">
                <div class="col-12">
                    <h5>Prihvatanje uslova</h5>
                    <p>Korišćenjem servisa prihvatate ove uslove. Ako se ne slažete, nemojte koristiti platformu.</p>
                </div>

                <div class="col-12 col-md-6">
                    <h5>Korišćenje servisa</h5>
                    <p>Korisnik se obavezuje da neće koristiti servis za nezakonite aktivnosti ili štetu trećim licima.</p>
                </div>

                <div class="col-12 col-md-6">
                    <h5>Prava intelektualne svojine</h5>
                    <p>Sadržaj servisa i interfejs zaštićeni su autorskim pravima i drugim pravima intelektualne svojine.</p>
                </div>

                <div class="col-12">
                    <h5>Ograničenje odgovornosti</h5>
                    <p>Servis se pruža "kao što jeste"; ne odgovaramo za indirektnu štetu ili gubitak podataka nastao korišćenjem servisa.</p>
                </div>

                <div class="col-12 col-md-6">
                    <h5>Prekid i suspenzija</h5>
                    <p>Zadržavamo pravo suspenzije ili prekida pristupa korisnicima koji krše uslove.</p>
                </div>

                <div class="col-12 col-md-6">
                    <h5>Promene uslova</h5>
                    <p>Možemo izmeniti uslove; bitne promene ćemo objaviti na platformi i po potrebi obavestiti korisnike.</p>
                </div>

                <div class="col-12">
                    <h5>Kontakt</h5>
                    <p>Za pitanja u vezi uslova obratite se administratoru sistema.</p>
                </div>
            </section>
        </div>
    </div>
</div>
@endsection
