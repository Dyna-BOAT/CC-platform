@extends('layouts.app')
@include('layouts.navigation')

@section('content')

<div class="container mt-4">

    @foreach($ponude->groupBy('grupa_radova_id') as $grupaId => $grupaPonude)
        @php
            $grupa = $grupeRadova->firstWhere('id', $grupaId);
            $analize = $analizeGrupa[$grupaId] ?? collect();
        @endphp

        <div class="card mb-4 shadow-sm">
            <div class="card-header bg-dark text-white">
                <strong>
                    @if($grupa)
                        {{ $grupa->sifra }} - {{ $grupa->naziv }}
                    @else
                        ❗ Nema kategorije
                    @endif
                    — Analiza ponuda
                </strong>
            </div>

            <!-- Upload analiza (neobavezno) -->
            @if($grupa)
            <div class="card-body mb-3">
                <h5>Upload analiza za: {{ $grupa->sifra }} - {{ $grupa->naziv }}</h5>
                <form action="{{ route('analiza.upload', [$tender->id, $grupa->id]) }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label">Odaberi fajlove (neobavezno)</label>
                        <input type="file" name="analiza_files[]" multiple class="form-control">
                    </div>
                    <button type="submit" class="btn btn-success">Upload fajlova</button>
                </form>

                @if($analize->count())
                    <h6 class="mt-3">Već uploadovani fajlovi:</h6>
                    <ul class="list-group">
                        @foreach($analize as $file)
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <a href="https://drive.google.com/file/d/{{ $file->google_file_id }}/view" target="_blank">
                                📄 {{ $file->filename }}
                            </a>
                            <span class="badge bg-success">✅ Uploadovan</span>
                        </li>
                        @endforeach
                    </ul>
                @endif
            </div>
            @endif

            <!-- Tabela ponuda -->
            <table class="table table-bordered m-0">
                <thead class="table-secondary">
                    <tr>
                        <th>Ponudjač</th>
                        <th>Datum</th>
                        <th>Status</th>
                        <th>Dokumenti</th>
                        <th>Analiza fajlovi</th>
                        <th>Odobrena ponuda</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($grupaPonude as $ponuda)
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
                        <td>
                            @if($ponuda->documents->count())
                                <ul class="m-0 p-0" style="list-style:none;">
                                    @foreach($ponuda->documents as $doc)
                                    <li>
                                        <a href="https://drive.google.com/file/d/{{ $doc->google_file_id }}/view" target="_blank" class="text-primary">
                                            📄 {{ $doc->filename }}
                                        </a>
                                    </li>
                                    @endforeach
                                </ul>
                            @else
                                <span class="text-muted">Nema dokumenata</span>
                            @endif
                        </td>

                        <!-- Checkboxovi za fajlove (posebna forma za svaki ponudu) -->
                        <td>
                            <form action="{{ route('link.analiza.ponuda', [$tender->id, $grupa->id]) }}" method="POST">
                                @csrf
                                @foreach($ponuda->documents as $doc)
                                <div>
                                    <input type="checkbox" name="ponuda_files[{{ $ponuda->id }}][]" value="{{ $doc->id }}"
                                        @if(isset($ponuda->analizaFiles) && collect($ponuda->analizaFiles)->pluck('id')->contains($doc->id)) checked @endif>
                                    {{ $doc->filename }}
                                </div>
                                @endforeach
                                <button type="submit" class="btn btn-sm btn-success mt-1">Sačuvaj fajlove</button>
                            </form>
                        </td>

                        <!-- Checkbox za odobrenu ponudu (odvojena forma) -->
                        <td>
                            <form action="{{ route('ponude.odobri', [$tender->id, $grupa->id]) }}" method="POST">
                                @csrf
                                <input type="checkbox" name="finalna" value="da" @if($ponuda->finalna === 'da') checked @endif>
                                <button type="submit" class="btn btn-sm btn-primary mt-1">Odobri</button>
                            </form>
                        </td>

                    </tr>
                    @endforeach
                </tbody>
            </table>

        </div>
    @endforeach

</div>

<style>
td {
    padding: 0.3rem !important;
}
</style>
@endsection
