@extends('layouts.app')
@include('layouts.navigation')

@section('content')

<div class="container mt-4">

    <!-- GRUPISANE PONUDE -->
    @foreach($ponude->groupBy('grupa_radova_id') as $grupaId => $grupaPonude)
        @php
            $grupa = $grupeRadova->firstWhere('id', $grupaId);
            // Postojeće analize za grupu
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

            <!-- Upload analiza -->
            @if($grupa)
            <div class="card-body">
                <h5>Upload analiza za: {{ $grupa->sifra }} - {{ $grupa->naziv }}</h5>
                <form action="{{ route('analiza.upload', [$tender->id, $grupa->id]) }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label">Odaberi fajlove (min 2)</label>
                        <input type="file" name="analiza_files[]" multiple required class="form-control">
                    </div>

                    @if($analize->count())
                        <h6 class="mt-3">Već uploadovani fajlovi (čekiraj za povezivanje):</h6>
                        <ul class="list-group">
                            @foreach($analize as $file)
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <input type="checkbox" name="checked_files[]" value="{{ $file->id }}" checked>
                                    <a href="https://drive.google.com/file/d/{{ $file->google_file_id }}/view" target="_blank">
                                        📄 {{ $file->filename }}
                                    </a>
                                </div>
                                <span class="badge bg-success">✅ Uploadovan</span>
                            </li>
                            @endforeach
                        </ul>
                    @endif

                    <button type="submit" class="btn btn-success mt-3">Upload / Sačuvaj selektovane</button>
                </form>
            </div>
            @endif

            <!-- Ponude -->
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
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

        </div>
    @endforeach

</div>
<style>
td {
    padding: 0 !important;
}
</style>
@endsection
