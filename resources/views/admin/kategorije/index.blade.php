@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <h2 class="mb-4">Panel za Kategorije Radova</h2>

    <div class="row">

        {{-- Grupa radova --}}
        <div class="col-md-3 mb-4">
            <h5>Grupe radova</h5>
            <select id="grupaSelect" class="form-control mb-2">
                <option value="">Izaberi grupu</option>
                @foreach($grupe as $g)
                    <option value="{{ $g->id }}">{{ $g->sifra }} - {{ $g->naziv }}</option>
                @endforeach
            </select>
            <form method="POST" action="{{ route('kategorije.grupa.store') }}">
                @csrf
                <input type="text" name="sifra" class="form-control mb-2" placeholder="Šifra nove grupe">
                <input type="text" name="naziv" class="form-control mb-2" placeholder="Naziv nove grupe">
                <button class="btn  btn-warning btn-outline-dark btn-sm w-100"><small>Dodaj grupu</small></button>
            </form>
        </div>

        {{-- Vrsta radova --}}
        <div class="col-md-3 mb-4">
            <h5>Vrste radova</h5>
            <select id="vrstaSelect" class="form-control mb-2">
                <option value="">Izaberi vrstu</option>
                @foreach($vrste as $v)
                    <option value="{{ $v->id }}" data-grupa="{{ $v->grupa_radova_id }}">
                        {{ $v->sifra }} - {{ $v->naziv }}
                    </option>
                @endforeach
            </select>
            <form method="POST" action="{{ route('kategorije.vrsta.store') }}">
                @csrf
                <input type="hidden" name="grupa_radova_id" id="vrstaGrupaId">
                <input type="text" name="sifra" class="form-control mb-2" placeholder="Šifra nove vrste">
                <input type="text" name="naziv" class="form-control mb-2" placeholder="Naziv nove vrste">
                <button class="btn  btn-warning btn-outline-dark btn-sm w-100"><small>Dodaj vrstu</small></button>
            </form>
        </div>

        {{-- Pozicija radova --}}
        <div class="col-md-3 mb-4">
            <h5>Pozicije radova</h5>
            <select id="pozicijaSelect" class="form-control mb-2">
                <option value="">Izaberi poziciju</option>
                @foreach($pozicije as $p)
                    <option value="{{ $p->id }}" data-vrsta="{{ $p->vrsta_radova_id }}">
                        {{ $p->sifra }} - {{ $p->opis }}
                    </option>
                @endforeach
            </select>
            <form method="POST" action="{{ route('kategorije.pozicija.store') }}">
                @csrf
                <input type="hidden" name="vrsta_radova_id" id="pozicijaVrstaId">
                <input type="text" name="sifra" class="form-control mb-2" placeholder="Šifra nove pozicije">
                <input type="text" name="naziv" class="form-control mb-2" placeholder="Naziv nove pozicije">
                <input type="text" name="opis" class="form-control mb-2" placeholder="Opis nove pozicije">
                <button class="btn btn-warning btn-outline-dark btn-sm w-100"><small>Dodaj poziciju</small></button>
            </form>
        </div>

        {{-- Podpozicija radova --}}
        <div class="col-md-3 mb-4">
            <h5>Podpozicije radova</h5>
            <select id="podpozicijaSelect" class="form-control mb-2">
                <option value="">Izaberi podpoziciju</option>
                @foreach($podpozicije as $pp)
                    <option value="{{ $pp->id }}" data-pozicija="{{ $pp->pozicija_radova_id }}">
                        {{ $pp->sifra }} - {{ $pp->naziv }}
                    </option>
                @endforeach
            </select>
            <form method="POST" action="{{ route('kategorije.podpozicija.store') }}">
                @csrf
                <input type="hidden" name="pozicija_radova_id" id="podpozicijaPozicijaId">
                <input type="text" name="sifra" class="form-control mb-2" placeholder="Šifra nove podpozicije">
                <input type="text" name="naziv" class="form-control mb-2" placeholder="Naziv nove podpozicije">
                <button class="btn  btn-warning btn-outline-dark btn-sm w-100"><small>Dodaj podpoziciju</small></button>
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

<script>
document.addEventListener('DOMContentLoaded', function() {
    const grupaSelect = document.getElementById('grupaSelect');
    const vrstaSelect = document.getElementById('vrstaSelect');
    const pozicijaSelect = document.getElementById('pozicijaSelect');
    const podpozicijaSelect = document.getElementById('podpozicijaSelect');

    const vrstaGrupaId = document.getElementById('vrstaGrupaId');
    const pozicijaVrstaId = document.getElementById('pozicijaVrstaId');
    const podpozicijaPozicijaId = document.getElementById('podpozicijaPozicijaId');

    function filterVrste() {
        const g = grupaSelect.value;
        vrstaGrupaId.value = g;
        Array.from(vrstaSelect.options).forEach(opt => {
            opt.style.display = (opt.dataset.grupa === g || opt.value === "") ? "" : "none";
        });
        filterPozicije();
    }

    function filterPozicije() {
        const v = vrstaSelect.value;
        pozicijaVrstaId.value = v;
        Array.from(pozicijaSelect.options).forEach(opt => {
            opt.style.display = (opt.dataset.vrsta === v || opt.value === "") ? "" : "none";
        });
        filterPodpozicije();
    }

    function filterPodpozicije() {
        const p = pozicijaSelect.value;
        podpozicijaPozicijaId.value = p;
        Array.from(podpozicijaSelect.options).forEach(opt => {
            opt.style.display = (opt.dataset.pozicija === p || opt.value === "") ? "" : "none";
        });
    }

    grupaSelect.addEventListener('change', filterVrste);
    vrstaSelect.addEventListener('change', filterPozicije);
    pozicijaSelect.addEventListener('change', filterPodpozicije);

    filterVrste(); // inicijalno filtriranje
});
</script>
<style>
.form-control {
    font-size: 0.7rem;
    line-height: 1;
}

</style>
@endsection
