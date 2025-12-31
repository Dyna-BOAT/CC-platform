@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">

    <h3 class="mb-3">
        Situacije – {{ $project->name }}
    </h3>

    {{-- FILTERI --}}
    <form method="GET" class="card mb-4">
        <div class="card-body">
            <div class="row g-2">

                <div class="col-md-2">
                    <select name="grupa" id="filterGrupa" class="form-control">
                        <option value="">Grupa radova</option>
                        @foreach($grupe as $g)
                            <option value="{{ $g->id }}" @selected(request('grupa') == $g->id)>
                                {{ $g->naziv }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-2">
                    <select name="vrsta" id="filterVrsta" class="form-control">
                        <option value="">Vrsta radova</option>
                        @foreach($vrste as $v)
                            <option value="{{ $v->id }}" data-grupa="{{ $v->grupa_radova_id }}"
                                @selected(request('vrsta') == $v->id)>
                                {{ $v->naziv }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-2">
                    <select name="pozicija" id="filterPozicija" class="form-control">
                        <option value="">Pozicija</option>
                        @foreach($pozicije as $p)
                            <option value="{{ $p->id }}" data-vrsta="{{ $p->vrsta_radova_id }}"
                                @selected(request('pozicija') == $p->id)>
                                {{ $p->opis }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-2">
                    <select name="kooperant" class="form-control">
                        <option value="">Kooperant</option>
                        @foreach($kooperanti as $k)
                            <option value="{{ $k->id }}" @selected(request('kooperant') == $k->id)>
                                {{ $k->naziv }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-2">
                    <input type="date" name="datum" value="{{ request('datum') }}" class="form-control">
                </div>

                <div class="col-md-2">
                    <button class="btn btn-warning w-100">Filtriraj</button>
                </div>

            </div>
        </div>
    </form>

    {{-- NOVA SITUACIJA --}}
    <form method="POST"
          action="{{ route('situacija-ulazna.store', $project) }}"
          enctype="multipart/form-data"
          class="card mb-4">
        @csrf

        <div class="card-header bg-light fw-bold">
            Nova situacija
        </div>

        <div class="card-body">
            <div class="row g-2">

                <div class="col-md-3">
                    <input type="text" name="naziv" class="form-control" placeholder="Naziv" required>
                </div>

                <div class="col-md-3">
                    <input type="text" name="bar" class="form-control" placeholder="BAR / broj">
                </div>

                <div class="col-md-3">
                    <input type="date" name="datum" class="form-control">
                </div>

                <div class="col-md-3">
                    <select name="kooperant_id" class="form-control">
                        <option value="">Kooperant</option>
                        @foreach($kooperanti as $k)
                            <option value="{{ $k->id }}">{{ $k->naziv }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <select name="grupa_radova_id" id="createGrupa" class="form-control">
                        <option value="">Grupa radova</option>
                        @foreach($grupe as $g)
                            <option value="{{ $g->id }}">{{ $g->naziv }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <select name="vrsta_radova_id" id="createVrsta" class="form-control">
                        <option value="">Vrsta radova</option>
                        @foreach($vrste as $v)
                            <option value="{{ $v->id }}" data-grupa="{{ $v->grupa_radova_id }}">
                                {{ $v->naziv }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <select name="pozicija_radova_id" id="createPozicija" class="form-control">
                        <option value="">Pozicija</option>
                        @foreach($pozicije as $p)
                            <option value="{{ $p->id }}" data-vrsta="{{ $p->vrsta_radova_id }}">
                                {{ $p->opis }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-8">
                    <textarea name="opis" class="form-control" placeholder="Opis"></textarea>
                </div>

                <div class="col-md-4">
                    <input type="file" name="file" class="form-control">
                </div>

            </div>
        </div>

        <div class="card-footer text-end">
            <button class="btn btn-success">Sačuvaj situaciju</button>
        </div>
    </form>

    {{-- LISTA --}}
    <table class="table table-bordered align-middle">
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
                    <td>{{ $s->datum?->format('d.m.Y') }}</td>
                    <td>{{ $s->naziv }}</td>
                    <td>{{ $s->kooperant?->naziv }}</td>
                    <td>
                        {{ $s->grupaRadova?->naziv }} /
                        {{ $s->vrstaRadova?->naziv }} /
                        {{ $s->pozicijaRadova?->opis }}
                    </td>
                    <td>
                        @if($s->file_path)
                            <a href="{{ asset('storage/'.$s->file_path) }}" target="_blank">
                                Dokument
                            </a>
                        @else
                            —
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

{{-- KASKADNI DROPDOWN --}}
<script>
function cascade(grupa, vrsta, pozicija) {
    const g = document.getElementById(grupa);
    const v = document.getElementById(vrsta);
    const p = document.getElementById(pozicija);

    g.addEventListener('change', () => {
        [...v.options].forEach(o =>
            o.style.display = !o.dataset.grupa || o.dataset.grupa === g.value ? '' : 'none'
        );
        v.value = '';
        p.value = '';
    });

    v.addEventListener('change', () => {
        [...p.options].forEach(o =>
            o.style.display = !o.dataset.vrsta || o.dataset.vrsta === v.value ? '' : 'none'
        );
        p.value = '';
    });
}

cascade('filterGrupa','filterVrsta','filterPozicija');
cascade('createGrupa','createVrsta','createPozicija');
</script>
@endsection
