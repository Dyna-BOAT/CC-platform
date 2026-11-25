@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-info text-white">
                    <h4 class="mb-0"><i class="bi bi-journal-text"></i> Uputstva</h4>
                </div>
                <div class="card-body">
                    <p class="lead">Ova stranica sadrži linkove ka uputstvima za korišćenje sistema:</p>
                    <ul class="list-group list-group-flush">
                        <li class="list-group-item"><a href="{{ route('uputstvo.tenderski-proces') }}" class="text-primary">Tenderski proces</a></li>
                        <li class="list-group-item"><a href="{{ route('uputstvo.slanje-upita-ponudu') }}" class="text-primary">Slanje upita za ponudu (globalna forma i po projektu)</a></li>
                        <li class="list-group-item"><a href="{{ route('uputstvo.analiza-ponuda-stampa') }}" class="text-primary">Analiza ponuda — detaljno po stavkama i dugmadima (za štampu)</a></li>
                        <li class="list-group-item"><a href="{{ route('uputstvo.pracenje-ponuda') }}" class="text-primary">Praćenje ponuda i saglasnosti (obrada dokumenata po fajlu — referenti i direktori)</a></li>
                        <li class="list-group-item"><a href="{{ route('uputstvo.analiza-ponuda-poredjenje') }}" class="text-primary">Analiza ponuda — poređenje Excela (funkcija po funkcija)</a></li>
                        <li class="list-group-item"><a href="{{ route('uputstvo.tender-evidencija') }}" class="text-primary">Evidencija i upravljanje listom tendera</a></li>
                        <li class="list-group-item"><a href="{{ route('uputstvo.plan-ugovaranja') }}" class="text-primary">Plan ugovaranja</a></li>
                        <li class="list-group-item"><a href="{{ route('uputstvo.realizacija-predmer-analiza-ugovor') }}" class="text-primary">Predmer, analiza ponuda i predlog na saglasnost</a></li>
                        <li class="list-group-item"><a href="{{ route('uputstvo.pracenje-kolicina-gantt') }}" class="text-primary">Praćenje količina po odobrenoj ponudi (Gantt)</a></li>
                        <li class="list-group-item"><a href="{{ route('uputstvo.izlazni-racuni') }}" class="text-primary">Izlazni računi (korak po korak)</a></li>
                        <li class="list-group-item"><a href="{{ route('uputstvo.pravljenje-fakture') }}" class="text-primary">Pravljenje fakture (izlazne i ulazne situacije)</a></li>
                        <li class="list-group-item"><a href="{{ route('uputstvo.import-dinamike') }}" class="text-primary">Priprema i import dinamike izvođenja za potrebe praćenja projekta</a></li>
                        <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <a href="{{ route('uputstvo.import-poslovnih-partnera') }}" class="text-primary">Import poslovnog partnera i kontakata (Excel)</a>
                            <a href="{{ route('partners.export-template') }}" class="btn btn-sm btn-outline-success" target="_blank">
                                <i class="bi bi-file-earmark-excel"></i> Preuzmi template
                            </a>
                        </li>
                        <li class="list-group-item"><a href="{{ route('uputstvo.kreiranje-kategorija') }}" class="text-primary">Kreiranje kategorija radova</a></li>
                        <li class="list-group-item"><a href="{{ route('uputstvo.organizacija-dokumentacije') }}" class="text-primary">Dokumentacija</a></li>
                        <li class="list-group-item"><a href="{{ route('uputstvo.obavestenja') }}" class="text-primary">Obaveštenja</a></li>
                        <li class="list-group-item"><a href="{{ route('uputstvo.komunikacija-mail') }}" class="text-primary">Komunikacija (mail) i veza sa dinamikom izvođenja</a></li>
                        <li class="list-group-item"><a href="{{ route('uputstvo.zapisnik-sastanka-aplikacija') }}" class="text-primary">Zapisnik sastanka u aplikaciji (snimanje, Word, Drive i obaveštenja)</a></li>
                        <li class="list-group-item"><a href="{{ route('uputstvo.zapisnik-sastanka') }}" class="text-primary">Kreiranje zapisnika sa sastanka (telefon, TurboScribe, ChatGPT)</a></li>
                        <!-- Dodajte još uputstava po potrebi -->
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

@endsection
