@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4" style="max-width: 860px;">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h4 mb-0">Čuvanje slika albuma</h1>
        <a href="{{ route('dashboard') }}" class="btn btn-outline-secondary btn-sm">Kontrolni panel</a>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <p class="mb-2">Slike za pregled albuma stoje na serveru aplikacije. Google link traje kratko, pa se fajl preuzme čim korisnik završi izbor u Google Photos.</p>
            <p class="mb-0">Fajlovi nisu javni. Otvaraju se samo kroz prijavu u aplikaciju.</p>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header fw-semibold">Gde je fajl</div>
        <div class="card-body">
            <p class="mb-2">Privatni disk aplikacije, folder:</p>
            <p class="mb-2"><code>storage/app/private/user-photos/{korisnik}/{album}/</code></p>
            <p class="mb-0">Slika je JPG ili PNG. Ime fajla je skraćeni otisak Google identifikatora, ne originalni naziv sa telefona.</p>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header fw-semibold">Šta piše u bazi</div>
        <div class="card-body">
            <ul class="mb-0">
                <li><code>user_photo_albums</code> — naziv albuma i korisnik koji ga je napravio.</li>
                <li><code>user_photos</code> — ime fajla, putanja, datum snimanja i veza ka fajlu.</li>
                <li><code>report_photo_attachments</code> — ista putanja, plus projekat i nedelja izveštaja, kad je slika označena kao prilog.</li>
            </ul>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header fw-semibold">Brisanje</div>
        <div class="card-body">
            <p class="mb-0">Brisanje albuma skida njegove fajlove. Ako je slika već prilog izveštaja, fajl ostaje da fotodokumentacija i Word izveštaj i dalje mogu da je prikažu.</p>
        </div>
    </div>
</div>
@endsection
