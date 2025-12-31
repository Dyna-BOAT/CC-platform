@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">

    <h3 class="mb-4">
        Lista i unos ulaznih situacija – projekat {{ $project->name }}
    </h3>

    {{-- FLASH poruke --}}
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    {{-- ================== FILTERI ================== --}}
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
                        <option value="{{ $v->id }}" data-grupa="{{ $v->grupa_radova_id }}" @selected(request('vrsta')==$v->id)>
                            {{ $v->sifra }} - {{ $v->naziv }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="pozicija" id="filterPozicija" class="form-control">
                    <option value="">Pozicija</option>
                    @foreach($pozicije as $p)
                        <option value="{{ $p->id }}" data-vrsta="{{ $p->vrsta_radova_id }}" @selected(request('pozicija')==$p->id)>
                            {{ $p->sifra }} - {{ $p->naziv }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="kooperant" id="filterKooperant" class="form-control">
                    <option value="">Kooperant</option>
                    @foreach($kooperanti as $k)
                        <option value="{{ $k->id }}" @selected(request('kooperant')==$k->id)>{{ $k->naziv }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <input type="date" name="datum" value="{{ request('datum') }}" class="form-control">
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button class="btn btn-primary btn-sm w-100">Filtriraj</button>
                <a href="{{ route('lista-situacija-ulazna', $project) }}" class="btn btn-outline-secondary btn-sm w-100">Reset</a>
            </div>
        </div>
    </form>

    {{-- ================== UNOS SITUACIJE ================== --}}
    <div class="card card-body mb-5">
        <h5 class="mb-3">Nova ulazna situacija</h5>

        @if($kooperanti->isEmpty())
            <div class="alert alert-warning">
                Nema nominovanih kooperanata u planu ugovaranja za ovaj projekat.
            </div>
        @else
        <form method="POST" action="{{ route('situacija-ulazna.store', $project) }}" enctype="multipart/form-data">
            @csrf
            <div class="row g-3">

                <div class="col-md-4">
                    <label>Kooperant</label>
                    <select name="kooperant_id" id="kooperantSelect" class="form-control" required>
                        <option value="">Izaberi kooperanta</option>
                        @foreach($kooperanti as $k)
                            <option value="{{ $k->id }}">{{ $k->naziv }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <label>Naziv situacije</label>
                    <input type="text" name="naziv" class="form-control" placeholder="Naziv" required>
                </div>

                <div class="col-md-2">
                    <label>BAR / broj</label>
                    <input type="text" name="bar" class="form-control">
                </div>

                <div class="col-md-2">
                    <label>Datum</label>
                    <input type="date" name="datum" class="form-control">
                </div>

                <div class="col-md-12">
                    <label>Opis situacije</label>
                    <textarea name="opis" rows="2" class="form-control"></textarea>
                </div>

                <div class="col-md-4">
                    <label>Dokument</label>
                    <input type="file" name="file" class="form-control">
                </div>

                {{-- Dinamički multi-select kategorija --}}
                <div class="row g-3 mt-3" id="kategorijeContainer" style="display:none;">
                    <div class="col-md-4">
                        <label>Grupa radova</label>
                        <select id="multiGrupa" name="grupa_radova_id[]" class="form-control" multiple></select>
                    </div>

                    <div class="col-md-4">
                        <label>Vrsta radova</label>
                        <select id="multiVrsta" name="vrsta_radova_id[]" class="form-control" multiple></select>
                    </div>

                    <div class="col-md-4">
                        <label>Pozicija radova</label>
                        <select id="multiPozicija" name="pozicija_radova_id[]" class="form-control" multiple></select>
                    </div>
                </div>

                <div class="col-md-12 text-end mt-3">
                    <button class="btn btn-success">Sačuvaj situaciju</button>
                </div>

            </div>
        </form>
        @endif
    </div>

    {{-- ================== LISTA SITUACIJA ================== --}}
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
                    {{ $s->grupaRadova?->naziv ?? '' }}
                    / {{ $s->vrstaRadova?->naziv ?? '' }}
                    / {{ $s->pozicijaRadova?->opis ?? '' }}
                </td>
                <td>
                    @if($s->file_path)
                        <a href="{{ asset('storage/'.$s->file_path) }}" target="_blank">Dokument</a>
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="5" class="text-center text-muted">Nema situacija</td>
            </tr>
        @endforelse
        </tbody>
    </table>

</div>

{{-- ================== JS FILTER I DYNAMIC MULTI-SELECT ================== --}}
<script>
document.addEventListener('DOMContentLoaded', function() {
    const projectId = {{ $project->id }};
    const kooperantSelect = document.getElementById('kooperantSelect');
    const kategorijeContainer = document.getElementById('kategorijeContainer');
    const multiGrupa = document.getElementById('multiGrupa');
    const multiVrsta = document.getElementById('multiVrsta');
    const multiPozicija = document.getElementById('multiPozicija');

    kooperantSelect.addEventListener('change', function() {
        const kooperantId = this.value;

        if (!kooperantId) {
            kategorijeContainer.style.display = 'none';
            multiGrupa.innerHTML = '';
            multiVrsta.innerHTML = '';
            multiPozicija.innerHTML = '';
            return;
        }

        fetch(`/projekti/${projectId}/kooperant/${kooperantId}/kategorije`)
            .then(res => res.json())
            .then(data => {
                kategorijeContainer.style.display = 'flex';

                multiGrupa.innerHTML = '';
                data.grupe.forEach(g => {
                    const opt = document.createElement('option');
                    opt.value = g.id;
                    opt.textContent = g.sifra + ' - ' + g.naziv;
                    multiGrupa.appendChild(opt);
                });

                multiVrsta.innerHTML = '';
                data.vrste.forEach(v => {
                    const opt = document.createElement('option');
                    opt.value = v.id;
                    opt.textContent = v.sifra + ' - ' + v.naziv;
                    multiVrsta.appendChild(opt);
                });

                multiPozicija.innerHTML = '';
                data.pozicije.forEach(p => {
                    const opt = document.createElement('option');
                    opt.value = p.id;
                    opt.textContent = p.sifra + ' - ' + p.opis;
                    multiPozicija.appendChild(opt);
                });
            });
    });

    // Chain filter za dropdown filtere
    function chainSelect(parentId, childId, attr) {
        const parent = document.getElementById(parentId);
        const child = document.getElementById(childId);

        function filter() {
            const val = parent.value;
            Array.from(child.options).forEach(o => {
                if (!o.value) return;
                o.style.display = (!val || o.dataset[attr] == val) ? '' : 'none';
            });
        }

        parent.addEventListener('change', filter);
        filter();
    }

    chainSelect('filterGrupa','filterVrsta','grupa');
    chainSelect('filterVrsta','filterPozicija','vrsta');
});
</script>

@endsection
