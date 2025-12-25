@include('layouts.navigation')
<x-app-layout>
    <x-slot name="header">
        <!-- <p class="text-muted">Uspešno ste prijavljeni.</p> -->
        @if (Auth::user()->hasRole('superadmin'))
        <a href="{{ route('admin.users.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
            Upravljaj korisnicima
        </a><br />
        <a href="{{ route('structure') }}" class="btn btn-outline-dark mb-2 col-md-6">
            Sistemska obavestenja
        </a><br />
        <a href="{{ route('kategorije.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
            <i class="bi bi-folder-gear"></i> Kategorije radova
        </a>
        @endif
        @if(Auth::check())
        @if (Auth::user()->hasRole(['superadmin', 'admin', 'izvrsni', 'menadžer službe nabavke', 'menadzer tehnicke pripreme', 'tehnicki']))
        <a href="{{ route('tenders.index') }}" class="btn btn-warning btn-outline-dark mb-2 col-md-6">
            Lista tendera
        </a><br />
        @endif
        @if (Auth::user()->hasRole(['superadmin', 'admin', 'izvrsni', 'menadžer službe nabavke', 'menadzer tehnicke pripreme', 'tehnicki']))
        <a href="{{ route('nabavke.index') }}" class="btn btn-warning btn-outline-dark mb-2 col-md-6">
            Nabavke
        </a><br />
        @endif
        <a href="{{ route('projects.index') }}" class="btn btn-warning btn-outline-dark mb-2 col-md-6">
            Lista projekata
        </a>
        @endif
        @if (Auth::user()->hasRole(['superadmin', 'admin']))
        <a href="{{ route('partners.create') }}" class="btn btn-outline-dark mb-2 col-md-6">
            Dodavanje Poslovnog Partnera
        </a><br />
        @endif
        @if (Auth::user()->hasRole(['superadmin', 'admin', 'izvrsni']))
        <a href="{{ route('finances.finansije') }}" class="btn btn-warning btn-outline-dark mb-2 col-md-6">
            Finansijski pregled
        </a><br />
        <a href="{{ route('kontos.import') }}" class="btn btn-outline-dark mb-2 col-md-6">
            Import konta
        </a><br />
        @endif
    </x-slot>

    <div class="container py-5">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card shadow-sm">
                    <div class="card-body">
                        <h5 class="card-title">{{ __("You're logged in!") }}</h5>
                        <p class="card-text">Ovo je tvoj board.</p>
                        @if (Auth::user()->hasRole(['superadmin', 'admin']))
                        <a href="{{ route('partners.create') }}" class="btn btn-primary">Dodaj Novog Poslovnog Partnera</a>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>