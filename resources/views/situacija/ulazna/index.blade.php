@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">

    <h3 class="mb-4">Nova ulazna situacija – projekat {{ $project->name }}</h3>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    {{-- Kooperant --}}
    <div class="card card-body mb-4">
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

                <div class="col-md-4">
                    <label>Datum</label>
                    <input type="date" name="datum" class="form-control">
                </div>

                <div class="col-md-4">
                    <label>BAR / broj</label>
                    <input type="text" name="bar" class="form-control">
                </div>

                <div class="col-md-12">
                    <label>Opis situacije</label>
                    <textarea name="opis" rows="2" class="form-control"></textarea>
                </div>

                <div class="col-md-4">
                    <label>Dokument</label>
                    <input type="file" name="file" class="form-control">
                </div>

                {{-- Multi-select kategorija (sakriven dok se ne izabere kooperant) --}}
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
    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const kooperantSelect = document.getElementById('kooperantSelect');
    const kategorijeContainer = document.getElementById('kategorijeContainer');
    const multiGrupa = document.getElementById('multiGrupa');
    const multiVrsta = document.getElementById('multiVrsta');
    const multiPozicija = document.getElementById('multiPozicija');
    const projectId = {{ $project->id }};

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
});
</script>
@endsection
