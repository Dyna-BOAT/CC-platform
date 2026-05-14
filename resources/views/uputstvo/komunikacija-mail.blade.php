@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                <h1 class="h3 text-dark mb-0">
                    <i class="bi bi-envelope"></i> Uputstvo: Komunikacija (mail)
                </h1>
                <div class="d-flex gap-2">
                    <a href="{{ route('uputstvo.index') }}" class="btn btn-sm btn-outline-secondary">Sva uputstva</a>
                    <a href="{{ route('dashboard') }}" class="btn btn-sm btn-secondary">Nazad</a>
                </div>
            </div>

            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-info text-white">
                    <h4 class="mb-0">1. Šta je stranica „Komunikacija (mail)”?</h4>
                </div>
                <div class="card-body">
                    <p class="lead mb-3">Na projektu, ova stranica služi za slanje e-mailova osobama koje su unete u <strong>matricu komunikacije</strong> i za vođenje evidencije poruka u listama (RFI, RFC, MS, MTS, TRM, obaveštenja, dopisi, TD, dopunske ponude).</p>
                    <ul class="mb-0">
                        <li>Primaoci i CC biraju se isključivo iz matrice komunikacije za taj projekat.</li>
                        <li>Slanje ide preko Gmail naloga korisnika koji je povezan u profilu (refresh token).</li>
                        <li>Možete dodati lokalne priloge i/ili linkove na dokumenta iz Google Drive foldera projekta.</li>
                    </ul>
                </div>
            </div>

            <div class="card mb-4 shadow-sm border-primary">
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0">2. Prosleđivanje sa dinamike izvođenja</h4>
                </div>
                <div class="card-body">
                    <h5 class="h6 text-secondary">2.1 Dugme „Upit” (po redu)</h5>
                    <p>Dugme <strong>Upit</strong> u koloni akcija otvara stranicu komunikacije sa pred popunjenim predmetom i tekstom. Ako u <strong>prvoj koloni</strong> tabele ima označenih stavki (checkbox), u mail se prosleđuju <strong>sve označene</strong> stavke — nije bitno na kom redu kliknete „Upit”. Ako <strong>ništa nije označeno</strong>, u poruku ide samo stavka onog reda na kome ste kliknuli „Upit”. U formi se prikazuje blok <strong>Veza sa stavkama dinamike</strong> za te stavke; pri slanju se ID-jevi upisuju u evidenciju (<code>meta.dinamika_ids</code>).</p>

                    <h5 class="h6 text-secondary mt-4">2.2 Više stavki — dugme „Mail (izabrane)”</h5>
                    <ol>
                        <li>U prvoj koloni označite stavke.</li>
                        <li>Kliknite <strong>Mail (izabrane)</strong> (pored „Preuzmi Excel”) — mora biti bar jedna oznaka.</li>
                        <li>Isto ponašanje kao kod „Upit” kada su stavke već označene; dugme je zgodno kada ne želite da tražite „Upit” po redu.</li>
                        <li>U bloku veze na stranici maila možete skinuti neku stavku ako je ne želite u evidenciji te poruke.</li>
                    </ol>
                    <p class="text-muted small mb-0">U adresnoj liniji možete proslediti više ID-jeva kao jedan parametar, npr. <code>?dinamika_ids=12,34,56</code> (stavke moraju pripadati istom projektu). Podržan je i stari oblik sa više <code>dinamika_ids[]</code> vrednosti.</p>
                </div>
            </div>

            <div class="card mb-4 shadow-sm border-warning">
                <div class="card-header bg-warning text-dark">
                    <h4 class="mb-0">3. Dopunske ponude (poseban režim)</h4>
                </div>
                <div class="card-body">
                    <p>Za stavke označene kao <strong>Dopunska ponuda</strong>, uz odgovarajuću ulogu prikazuje se dugme <strong>Ponuda investitoru</strong>. Ono otvara istu stranicu komunikacije u režimu dopunske ponude: lista svih dopunskih stavki sa checkbox-ima i posebnim tekstom ponude. Evidencija se automatski upisuje i u listu <strong>Dopunske ponude</strong>.</p>
                </div>
            </div>

            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-light">
                    <h4 class="mb-0">4. Pristup i matrica</h4>
                </div>
                <div class="card-body">
                    <p>Komunikacija (mail) je dostupna korisnicima koji su na matrici komunikacije za projekat (ili administratorima / rukovodiocima prema pravilima sistema). Ako nemate pristup, potrebno je da vas neko sa ovlašćenjem doda u <strong>matricu komunikacije</strong> tog projekta.</p>
                    <p class="mb-0">Povezana uputstva: <a href="{{ route('uputstvo.import-dinamike') }}">Import dinamike</a>, <a href="{{ route('uputstvo.obavestenja') }}">Obaveštenja</a>.</p>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
