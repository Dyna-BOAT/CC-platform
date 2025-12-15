@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4">

    <!-- GRUPISANE PONUDE PO GRUPAMA RADOVA -->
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
                    — Analiza fajlova i odobrenja
                </strong>
            </div>

            <div class="card-body p-0">
                <table class="table table-bordered m-0">
                    <thead class="table-secondary">
                        <tr>
                            <th>Ponudjač</th>
                            <th>Datum</th>
                            <th>Status</th>
                            <th>Fajlovi (checkbox levo = analiza, desno = odobrena)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($grupaPonude as $ponuda)
                        <tr>
                            <td>{{ $ponuda->poslovniPartner?->naziv ?? '-' }}</td>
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
                                    <ul class="list-unstyled m-0 p-0">
                                        @foreach($ponuda->documents as $doc)
                                        <li class="d-flex justify-content-between align-items-center mb-1">
                                            <div class="d-flex align-items-center gap-2">
                                                <!-- Checkbox za analizu -->
                                                <input type="checkbox" class="form-check-input analiza-checkbox" 
                                                       name="analiza_files[]" value="{{ $doc->id }}"
                                                       data-ponuda="{{ $ponuda->id }}">

                                                <!-- Naziv fajla sa linkom -->
                                                <a href="https://drive.google.com/file/d/{{ $doc->google_file_id }}/view" target="_blank">
                                                    {{ $doc->filename }}
                                                </a>
                                            </div>

                                            <!-- Checkbox za odobrenje -->
                                            <input type="checkbox" class="form-check-input odobrena-checkbox"
                                                   name="odobrene_files[]" value="{{ $doc->id }}"
                                                   @if($ponuda->finalna === 'da') checked @endif>
                                        </li>
                                        @endforeach
                                    </ul>
                                @else
                                    <span class="text-muted">Nema fajlova</span>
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
    td, th {
        vertical-align: middle;
    }
</style>
@endsection
