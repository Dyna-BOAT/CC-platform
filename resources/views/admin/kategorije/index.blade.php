@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <h2 class="mb-4">Panel za Kategorije Radova</h2>

    <div class="row">

        {{-- Grupe radova --}}
        <div class="col-md-3 mb-4">
            <h5>Grupe radova</h5>
            @foreach($grupe as $g)
                <div class="d-flex align-items-center mb-1">
                    <span class="me-2">{{ $g->sifra }} - {{ $g->naziv }}</span>
                    <button class="btn btn-sm btn-outline-primary me-1" data-bs-toggle="collapse" data-bs-target="#editGrupa{{ $g->id }}">Edit</button>
                </div>
                <div class="collapse mb-2" id="editGrupa{{ $g->id }}">
                    <form method="POST" action="{{ route('kategorije.grupa.update', $g->id) }}">
                        @csrf
                        @method('PUT')
                        <div class="input-group input-group-sm">
                            <input type="text" name="sifra" class="form-control" value="{{ $g->sifra }}">
                            <input type="text" name="naziv" class="form-control" value="{{ $g->naziv }}">
                            <button class="btn btn-warning">Sačuvaj</button>
                        </div>
                    </form>
                </div>
            @endforeach
            <form method="POST" action="{{ route('kategorije.grupa.store') }}" class="mt-3">
                @csrf
                <input type="text" name="sifra" class="form-control mb-2" placeholder="Šifra nove grupe">
                <input type="text" name="naziv" class="form-control mb-2" placeholder="Naziv nove grupe">
                <button class="btn btn-warning btn-outline-dark btn-sm w-100"><small>Dodaj grupu</small></button>
            </form>
        </div>

        {{-- Vrste radova --}}
        <div class="col-md-3 mb-4">
            <h5>Vrste radova</h5>
            @foreach($vrste as $v)
                <div class="d-flex align-items-center mb-1">
                    <span class="me-2">{{ $v->sifra }} - {{ $v->naziv }} ({{ $v->grupaRadova->naziv ?? '' }})</span>
                    <button class="btn btn-sm btn-outline-primary me-1" data-bs-toggle="collapse" data-bs-target="#editVrsta{{ $v->id }}">Edit</button>
                </div>
                <div class="collapse mb-2" id="editVrsta{{ $v->id }}">
                    <form method="POST" action="{{ route('kategorije.vrsta.update', $v->id) }}">
                        @csrf
                        @method('PUT')
                        <div class="input-group input-group-sm">
                            <select name="grupa_radova_id" class="form-control">
                                @foreach($grupe as $g)
                                    <option value="{{ $g->id }}" {{ $v->grupa_radova_id == $g->id ? 'selected' : '' }}>{{ $g->sifra }} - {{ $g->naziv }}</option>
                                @endforeach
                            </select>
                            <input type="text" name="sifra" class="form-control" value="{{ $v->sifra }}">
                            <input type="text" name="naziv" class="form-control" value="{{ $v->naziv }}">
                            <button class="btn btn-warning">Sačuvaj</button>
                        </div>
                    </form>
                </div>
            @endforeach
            <form method="POST" action="{{ route('kategorije.vrsta.store') }}" class="mt-3">
                @csrf
                <select name="grupa_radova_id" id="vrstaGrupaId" class="form-control mb-2">
                    <option value="">Izaberi grupu</option>
                    @foreach($grupe as $g)
                        <option value="{{ $g->id }}">{{ $g->sifra }} - {{ $g->naziv }}</option>
                    @endforeach
                </select>
                <input type="text" name="sifra" class="form-control mb-2" placeholder="Šifra nove vrste">
                <input type="text" name="naziv" class="form-control mb-2" placeholder="Naziv nove vrste">
                <button class="btn btn-warning btn-outline-dark btn-sm w-100"><small>Dodaj vrstu</small></button>
            </form>
        </div>

        {{-- Pozicije radova --}}
        <div class="col-md-3 mb-4">
            <h5>Pozicije radova</h5>
            @foreach($pozicije as $p)
                <div class="d-flex align-items-center mb-1">
                    <span class="me-2">{{ $p->sifra }} - {{ $p->opis }} ({{ $p->vrstaRadova->naziv ?? '' }})</span>
                    <button class="btn btn-sm btn-outline-primary me-1" data-bs-toggle="collapse" data-bs-target="#editPozicija{{ $p->id }}">Edit</button>
                </div>
                <div class="collapse mb-2" id="editPozicija{{ $p->id }}">
                    <form method="POST" action="{{ route('kategorije.pozicija.update', $p->id) }}">
                        @csrf
                        @method('PUT')
                        <div class="input-group input-group-sm">
                            <select name="vrsta_radova_id" class="form-control">
                                @foreach($vrste as $v)
                                    <option value="{{ $v->id }}" {{ $p->vrsta_radova_id == $v->id ? 'selected' : '' }}>{{ $v->sifra }} - {{ $v->naziv }}</option>
                                @endforeach
                            </select>
                            <input type="text" name="sifra" class="form-control" value="{{ $p->sifra }}">
                            <input type="text" name="naziv" class="form-control" value="{{ $p->naziv }}">
                            <input type="text" name="opis" class="form-control" value="{{ $p->opis }}">
                            <button class="btn btn-warning">Sačuvaj</button>
                        </div>
                    </form>
                </div>
            @endforeach
            <form method="POST" action="{{ route('kategorije.pozicija.store') }}" class="mt-3">
                @csrf
                <select name="vrsta_radova_id" id="pozicijaVrstaId" class="form-control mb-2">
                    <option value="">Izaberi vrstu</option>
                    @foreach($vrste as $v)
                        <option value="{{ $v->id }}">{{ $v->sifra }} - {{ $v->naziv }}</option>
                    @endforeach
                </select>
                <input type="text" name="sifra" class="form-control mb-2" placeholder="Šifra nove pozicije">
                <input type="text" name="naziv" class="form-control mb-2" placeholder="Naziv nove pozicije">
                <input type="text" name="opis" class="form-control mb-2" placeholder="Opis nove pozicije">
                <button class="btn btn-warning btn-outline-dark btn-sm w-100"><small>Dodaj poziciju</small></button>
            </form>
        </div>

        {{-- Podpozicije radova --}}
        <div class="col-md-3 mb-4">
            <h5>Podpozicije radova</h5>
            @foreach($podpozicije as $pp)
                <div class="d-flex align-items-center mb-1">
                    <span class="me-2">{{ $pp->sifra }} - {{ $pp->naziv }} ({{ $pp->pozicijaRadova->opis ?? '' }})</span>
                    <button class="btn btn-sm btn-outline-primary me-1" data-bs-toggle="collapse" data-bs-target="#editPodpozicija{{ $pp->id }}">Edit</button>
                </div>
                <div class="collapse mb-2" id="editPodpozicija{{ $pp->id }}">
                    <form method="POST" action="{{ route('kategorije.podpozicija.update', $pp->id) }}">
                        @csrf
                        @method('PUT')
                        <div class="input-group input-group-sm">
                            <select name="pozicija_radova_id" class="form-control">
                                @foreach($pozicije as $p)
                                    <option value="{{ $p->id }}" {{ $pp->pozicija_radova_id == $p->id ? 'selected' : '' }}>{{ $p->sifra }} - {{ $p->opis }}</option>
                                @endforeach
                            </select>
                            <input type="text" name="sifra" class="form-control" value="{{ $pp->sifra }}">
                            <input type="text" name="naziv" class="form-control" value="{{ $pp->naziv }}">
                            <button class="btn btn-warning">Sačuvaj</button>
                        </div>
                    </form>
                </div>
            @endforeach
            <form method="POST" action="{{ route('kategorije.podpozicija.store') }}" class="mt-3">
                @csrf
                <select name="pozicija_radova_id" id="podpozicijaPozicijaId" class="form-control mb-2">
                    <option value="">Izaberi poziciju</option>
                    @foreach($pozicije as $p)
                        <option value="{{ $p->id }}">{{ $p->sifra }} - {{ $p->opis }}</option>
                    @endforeach
                </select>
                <input type="text" name="sifra" class="form-control mb-2" placeholder="Šifra nove podpozicije">
                <input type="text" name="naziv" class="form-control mb-2" placeholder="Naziv nove podpozicije">
                <button class="btn btn-warning btn-outline-dark btn-sm w-100"><small>Dodaj podpoziciju</small></button>
            </form>
        </div>

    </div>

    {{-- Hijerarhijski prikaz --}}
    <div class="mt-5">
        <h4>Hijerarhijski prikaz kategorija</h4>
        <ul>
            @foreach($grupe as $g)
                <li>{{ $g->sifra }} - {{ $g->naziv }}
                    <ul>
                        @foreach($vrste->where('grupa_radova_id', $g->id) as $v)
                            <li>{{ $v->sifra }} - {{ $v->naziv }}
                                <ul>
                                    @foreach($pozicije->where('vrsta_radova_id', $v->id) as $p)
                                        <li>{{ $p->sifra }} - {{ $p->opis }}
                                            <ul>
                                                @foreach($podpozicije->where('pozicija_radova_id', $p->id) as $pp)
                                                    <li>{{ $pp->sifra }} - {{ $pp->naziv }}</li>
                                                @endforeach
                                            </ul>
                                        </li>
                                    @endforeach
                                </ul>
                            </li>
                        @endforeach
                    </ul>
                </li>
            @endforeach
        </ul>
    </div>
</div>

<style>
.form-control { font-size: 0.8rem; }
.input-group-sm > .form-control { font-size: 0.8rem; }
</style>
@endsection
