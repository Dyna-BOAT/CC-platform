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
                        {{ $grupa->sifra }} - {{ $grupa->naziv }} — Analiza ponuda
                    @else
                        ❗ Nema kategorije
                    @endif
                </strong>
            </div>

            @if($grupa)
            <div class="card-body">
                <!-- Upload analiza -->
                <h5>Upload analiza za: {{ $grupa->sifra }} - {{ $grupa->naziv }}</h5>
                <form action="{{ route('analiza.upload', [$tender->id, $grupa->id]) }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label">Odaberi fajlove (min 2)</label>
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
            </div>
            @endif

            <!-- Tabela ponuda -->
            <div class="card-body p-0">
                <form action="{{ route('ponude.odobri', [$tender->id, $grupa->id]) }}" method="POST">
                    @csrf
                    <table class="table table-bordered m-0">
                        <thead class="table-secondary">
                            <tr>
                                <th>Ponudjač</th>
                                <th>Datum</th>
                                <th>Status</th>
                                <th>Dokumenti</th>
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
                                            <li class="d-flex align-items-center">
                                                <input type="checkbox" name="ponuda_files[{{ $ponuda->id }}][]" value="{{ $doc->id }}"
                                                    @if(collect($ponuda->analizaFiles ?? [])->pluck('id')->contains($doc->id)) checked @endif
                                                    class="me-2">
                                                <a href="https://drive.google.com/file/d/{{ $doc->google_file_id }}/view" target="_blank">
                                                    📄 {{ $doc->filename }}
                                                </a>
                                            </li>
                                            @endforeach
                                        </ul>
                                    @else
                                        <span class="text-muted">Nema fajlova</span>
                                    @endif
                                </td>
                                <td class="text-center">
                                    <input type="checkbox" name="odobrene_ponude[]" value="{{ $ponuda->id }}"
                                        @if($ponuda->finalna === 'da') checked @endif>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <div class="mt-2 text-end">
                        <button type="submit" class="btn btn-primary">Odobri selektovane ponude</button>
                    </div>
                </form>
            </div>
        </div>
    @endforeach

</div>

<style>
    td {
        padding: 0.5rem !important;
    }
    ul.list-group li {
        padding-left: 0 !important;
    }
</style>
@endsection
