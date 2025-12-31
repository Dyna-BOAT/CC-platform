@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">

    <h3 class="mb-4">
        Lista Situacije – Ulazne  
        <small class="text-muted">({{ $project->naziv }})</small>
    </h3>

    {{-- FLASH --}}
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    {{-- ================= FILTERI ================= --}}
    <form method="GET" class="card card-body mb-4">
        <h6 class="mb-3">Filter situacija</h6>

        <div class="row g-2">
            <div class="col-md-2">
                <select name="grupa" id="filterGrupa" class="form-control">
                    <option value="">Grupa radova</option>
                    @foreach($grupe as $g)
                        <option value="{{ $g->id }}" @selected(request('grupa')==$g->id)>
                            {{ $g->sifra }} - {{ $g->naziv }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-2">
                <select name="vrsta" id="filterVrsta" class="form-control">
                    <option value="">Vrsta radova</option>
                    @foreach($vrste as $v)
                        <option value="{{ $v->id }}"
                            data-grupa="{{ $v->grupa_radova_id }}"
                            @selected(request('vrsta')==$v->id)>
                            {{ $v->sifra }} - {{ $v->naziv }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-2">
                <select name="pozicija" id="filterPozicija" class="form-control">
                    <option value="">Pozicija</option>
                    @foreach($pozicije as $p)
                        <option value="{{ $p->id }}"
                            data-vrsta="{{ $p->vrsta_radova_id }}"
                            @selected(request('pozicija')==$p->id)>
                            {{ $p->sifra }} - {{ $p->opis }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-2">
                <select name="kooperant" class="form-control">
                    <option value="">Kooperant</option>
                    @foreach($kooperanti as $k)
                        <option value="{{ $k->id }}" @selected(request('kooperant')==$k->id)>
                            {{ $k->naziv }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-2">
                <input type="date" name="datum" value="{{ request('datum') }}" class="form-control">
            </div>

            <div class="col-md-2 d-flex gap-2">
                <button class="btn btn-primary btn-sm w-100">Filtriraj</button>
                <a href="{{ route('situacija-ulazna.index', $project) }}"
                   class="btn btn-outline-secondary btn-sm w-100">
                    Reset
                </a>
            </div>
        </div>
    </form>

    {{-- ================= UNOS SITUACIJE ================= --}}
    <div class="card card-body mb-5">
        <h5 class="mb-3">Nova ulazna situacija</h5>

        @if($kooperanti->isEmpty())
            <div class="alert alert-warning">
                Nema nominovanih kooperanata u planu ugovaranja za ovaj projekat.
            </div>
        @else
        <form method="POST"
              action="{{ route('situacija-ulazna.store', $project) }}"
              enctype="multipart/form-data">

            @csrf

            <div class="row g-3">

                <div class="col-md-4">
                    <input type="text" name="naziv" class="form-control"
                           placeholder="Naziv situacije" required>
                </div>

                <div class="col-md-2">
                    <input type="text" name="bar" class="form-control"
                           placeholder="BAR / broj">
                </div>

                <div class="col-md-2">
                    <input type="date" name="datum" class="form-control">
                </div>

                <div class="col-md-4">
                    <select name="kooperant_id" class="form-control" required>
                        <option value="">Kooperant (iz plana ugovaranja)</option>
                        @foreach($kooperanti as $k)
                            <option value="{{ $k->id }}">{{ $k->naziv }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <select name="grupa_radova_id" id="unosGrupa" class="form-control">
                        <option value="">Grupa radova</option>
                        @foreach($grupe as $g)
                            <option value="{{ $g->id }}">
                                {{ $g->sifra }} - {{ $g->naziv }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <select name="vrsta_radova_id" id="unosVrsta" class="form-control">
                        <option value="">Vrsta radova</option>
                        @foreach($vrste as $v)
                            <option value="{{ $v->id }}" data-grupa="{{ $v->grupa_radova_id }}">
                                {{ $v->sifra }} - {{ $v->naziv }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <select name="pozicija_radova_id" id="unosPozicija" class="form-control">
                        <option value="">Pozicija</option>
                        @foreach($pozicije as $p)
                            <option value="{{ $p->id }}" data-vrsta="{{ $p->vrsta_radova_id }}">
                                {{ $p->sifra }} - {{ $p->opis }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-8">
                    <textarea name="opis" rows="2" class="form-control"
                              placeholder="Opis situacije"></textarea>
                </div>

                <div class="col-md-4">
                    <input type="file" name="file" class="form-control">
                </div>

                <div class="col-md-12 text-end">
                    <button class="btn btn-success">
                        Sačuvaj situaciju
                    </button>
                </div>

            </div>
        </form>
        @endif
    </div>

    {{-- ================= LISTA ================= --}}
    <h5 class="mb-3">Postojeće situacije</h5>

    <table class="table table-sm table-bordered">
        <thead class="table-light">
            <tr>
                <th>Datum</th>
                <th>Naziv</th>
                <th>Kooperant</th>
                <th>Kategorija</th>
                <th>Dokument</th>
            </tr>
        </thead>
        <tbody>
        @forelse($situacije as $s)
            <tr>
                <td>{{ $s->datum }}</td>
                <td>{{ $s->naziv }}</td>
                <td>{{ $s->kooperant?->naziv }}</td>
                <td>
                    {{ $s->grupaRadova?->naziv }}
                    / {{ $s->vrstaRadova?->naziv }}
                    / {{ $s->pozicijaRadova?->opis }}
                </td>
                <td>
                    @if($s->file_path)
                        <a href="{{ asset('storage/'.$s->file_path) }}" target="_blank">
                            Dokument
                        </a>
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="5" class="text-center text-muted">
                    Nema situacija
                </td>
            </tr>
        @endforelse
        </tbody>
    </table>

</div>

{{-- ================= JS FILTER ================= --}}
<script>
function chainSelect(parent, child, attr) {
    const p = document.getElementById(parent);
    const c = document.getElementById(child);

    function filter() {
        const val = p.value;
        Array.from(c.options).forEach(o => {
            if (!o.value) return;
            o.style.display = (!val || o.dataset[attr] == val) ? '' : 'none';
        });
    }

    p.addEventListener('change', filter);
    filter();
}

chainSelect('filterGrupa','filterVrsta','grupa');
chainSelect('filterVrsta','filterPozicija','vrsta');
chainSelect('unosGrupa','unosVrsta','grupa');
chainSelect('unosVrsta','unosPozicija','vrsta');
</script>

@endsection
