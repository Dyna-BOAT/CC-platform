@extends('layouts.app')
@include('layouts.navigation')

@section('content')

<div class="container mt-4">

    <!-- FILTERI -->
    <form method="GET" action="{{ route('lista-upita-ponuda', $tender->id) }}" class="mb-4">
        <div class="row g-2">

            <!-- Pretraga po partneru -->
            <!-- <div class="col-md-4">
                <input type="text"
                       name="partner"
                       value="{{ request('partner') }}"
                       class="form-control"
                       placeholder="Pretraži po poslovnom partneru...">
            </div> -->

            <!-- Pretraga po grupi radova -->
            <div class="col-md-4">
                <select name="grupa_radova" class="form-select">
                    <option value="">Sve grupe radova</option>

                    @foreach($grupeRadova as $grupa)
                    <option value="{{ $grupa->id }}"
                        @selected(request('grupa_radova')==$grupa->id)>
                        {{ $grupa->sifra }} - {{ $grupa->naziv }}
                    </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <select name="grupa_radova" class="form-select">
                    <option value="">---</option>

                    @foreach($vrstaRadova as $vrsta)
                    <option value="{{ $vrsta->id }}"
                        @selected(request('vrsta_radova')==$vrsta->id)>
                        {{ $vrsta->sifra }} - {{ $vrsta->naziv }}
                    </option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-4">
                <button class="btn btn-warning btn-outline-dark w-100"><small>Pretraži</small></button>
            </div>

        </div>
    </form>

    <!-- GRUPISANE PONUDE (UPPOREDNA ANALIZA) -->
    @foreach($ponude->groupBy('grupa_radova_id') as $grupaId => $grupaPonude)
    @php
    $grupa = $grupeRadova->firstWhere('id', $grupaId);
    @endphp

    <div class="card mb-4 shadow-sm">
        <div class="card-header bg-dark text-white">
            <strong>
                @if($grupa)
                {{ $grupa->sifra }} - {{ $grupa->naziv }}
                @else
                ❗ Nema kategorije
                @endif

                — Dodaj uporednu analizu
            </strong>
        </div>
        <div class="container mt-4">
            <h4>Upload analiza za:  
                @if($grupa)
                {{ $grupa->sifra }} - {{ $grupa->naziv }}
                @else
                ❗ Nema kategorije
                @endif</h4>

            <form action="{{ route('analiza.upload', [$tender->id, $grupa->id]) }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="mb-3">
                    <label class="form-label">Odaberi fajlove (min 2)</label>
                    <input type="file" name="analiza_files[]" multiple required class="form-control">
                </div>
                <button type="submit" class="btn btn-success">Upload</button>
            </form>
        </div>
        <div class="card-body p-0">
            <table class="table table-bordered m-0">
                <thead class="table-secondary">
                    <tr>
                        <th>Ponudjač</th>
                        <th>Datum</th>
                        <th>Status</th>
                        <th>Dokumenti</th>
                    </tr>
                </thead>

                <tbody>
                    @foreach($ponude as $ponuda)
                    <tr>
                        <td>{{ $ponuda->poslovniPartner?->naziv }}</td>
                        <td>{{ $ponuda->created_at->format('d.m.Y') }}</td>
                        <td>

                            @if($ponuda->ponuda_odbijena == 'da')
                            <span class="badge bg-danger">Odbijena</span>
                            @else
                            <span class="badge bg-success">Razmatra se</span>
                            @endif
                        </td>

                        <!-- LISTA DOKUMENATA SA LINKOVIMA -->
                        <td>
                            @if($ponuda->documents->count())
                            <ul class="m-0 p-0" style="list-style:none;">
                                @foreach($ponuda->documents as $doc)
                                <li>
                                    <a href="https://drive.google.com/file/d/{{ $doc->google_file_id }}/view"
                                        target="_blank"
                                        class="text-primary">
                                        📄 {{ $doc->filename }}
                                    </a>
                                </li>
                                @endforeach
                            </ul>
                            @else
                            <span class="text-muted">Nema dokumenata</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>

            </table>
        </div>
    </div>

    @endforeach

    {{ $ponude->links('pagination.custom') }}

</div>
<style>
td {
    padding: 0 !important;
}
</style>
@endsection