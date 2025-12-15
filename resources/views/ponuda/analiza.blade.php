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
                    {{ $grupa ? $grupa->sifra.' - '.$grupa->naziv : '❗ Nema kategorije' }} — Analiza ponuda
                </strong>
            </div>

            <!-- Upload analiza -->
            <div class="card-body">
                <form action="{{ route('analiza.upload', [$tender->id, $grupa->id]) }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label">Odaberi fajlove (min 2, opcionalno)</label>
                        <input type="file" name="analiza_files[]" multiple class="form-control">
                    </div>
                    <button type="submit" class="btn btn-success mb-3">Upload i poveži fajlove</button>
                </form>

                @if($analize->count())
                    <h6>Već uploadovani fajlovi:</h6>
                    <ul class="list-group mb-3">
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

                <!-- Forma za odabir fajlova po ponudi -->
                <form action="{{ route('link.analiza.ponuda', [$tender->id, $grupa->id]) }}" method="POST">
                    @csrf
                    <table class="table table-bordered mb-3">
                        <thead class="table-secondary">
                            <tr>
                                <th>Ponudjač</th>
                                <th>Datum</th>
                                <th>Status</th>
                                <th>Dokumenti</th>
                                <th>Fajlovi za analizu</th>
                                <th>Odobrena</th>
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
                                                <li>{{ $doc->filename }}</li>
                                            @endforeach
                                        </ul>
                                    @else
                                        <span class="text-muted">Nema dokumenata</span>
                                    @endif
                                </td>
                                <td>
                                    @if($ponuda->documents->count())
                                        @foreach($ponuda->documents as $doc)
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox"
                                                    name="ponuda_files[{{ $ponuda->id }}][]"
                                                    value="{{ $doc->id }}"
                                                    @if($ponuda->analizaFiles && $ponuda->analizaFiles->pluck('id')->contains($doc->id)) checked @endif
                                                >
                                                <label class="form-check-label">{{ $doc->filename }}</label>
                                            </div>
                                        @endforeach
                                    @else
                                        <span class="text-muted">Nema fajlova</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox"
                                            name="odobrene_ponude[]"
                                            value="{{ $ponuda->id }}"
                                            @if($ponuda->finalna === 'da') checked @endif
                                        >
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <button type="submit" class="btn btn-primary">Sačuvaj odabrane fajlove i odobrene ponude</button>
                </form>

            </div>
        </div>
    @endforeach

</div>

<style>
td {
    padding: 0.5rem !important;
}
</style>
@endsection
