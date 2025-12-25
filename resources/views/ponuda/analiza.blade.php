@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">

    <!-- Filter Forma -->
    <div class="card">
        <div class="p-2">
            <form method="GET" action="{{ route('analiza.ponuda', $tender->id) }}" class="row g-3">
                <div class="col-md-10">
                    <label for="grupa" class="form-label">Filtriraj po grupi radova</label>
                    <select name="grupa" id="grupa" class="form-select">
                        <option value="">Sve grupe</option>
                        <option value="null" {{ request('grupa') == 'null' ? 'selected' : '' }}>Nema kategorije</option>
                        @foreach($grupeRadova as $grupa)
                            <option value="{{ $grupa->id }}" {{ request('grupa') == $grupa->id ? 'selected' : '' }}>{{ $grupa->sifra }} - {{ $grupa->naziv }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" class="col-md-12 btn btn-outline-dark">Filtriraj</button>
                </div>
            </form>
        </div>
    </div>

    @if($ponude->isEmpty())
        <div class="alert alert-info">
            Nema ponuda za izabranu grupu radova.
        </div>
    @else
    <!-- GRUPISANE PONUDE PO GRUPAMA RADOVA -->
    @foreach($ponude->groupBy('grupa_radova_id') as $grupaId => $grupaPonude)
        @php
            $grupa = $grupeRadova->firstWhere('id', $grupaId);
            $grupaAnaliza = $analizaFiles[$grupaId] ?? collect();
            $planItem = $planItems->firstWhere('grupa_radova_id', $grupaId);
            $currentOdobrena = $planItem ? $planItem->odobrena_document_id : null;
        @endphp

        <div class="card mb-4 shadow-sm">
            <div class="card-header bg-dark text-white">
                <strong>
                    @if($grupa)
                        {{ $grupa->sifra }} - {{ $grupa->naziv }} - {{ $grupa->vrsta}}
                    @else
                        ❗ Nema kategorije
                    @endif
                    — Analiza i odobrenje Ponude
                </strong>
            </div>

            <div class="card-body p-0">
                <!-- Forma za submit odobrenih fajlova -->
                <form method="POST" action="{{ route('link.analiza.ponuda', [$tender->id, $grupaId ?? null]) }}">
                    @csrf
                    <table class="table table-bordered m-0">
                        <thead class="table-secondary">
                            <tr>
                                <th>Ponudjač</th>
                                <th>Datum</th>
                                <th>Fajlovi (checkbox levo = analiza, desno = odobrena)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($grupaPonude as $ponuda)
                            <tr>
                                <td>{{ $ponuda->poslovniPartner?->naziv ?: $ponuda->naziv_ponudjaca ?: $ponuda->poslovni_partner_name ?: '-' }}</td>
                                <td>{{ $ponuda->created_at->format('d.m.Y') }}</td>
                                <td>
                                    @if($ponuda->documents->count())
                                        <ul class="list-unstyled m-0 p-0">
                                            @foreach($ponuda->documents as $doc)
                                            <li class="d-flex justify-content-between align-items-center mb-1 {{ $ponuda->analizaFiles->isNotEmpty() ? 'analyzed' : '' }} {{ $ponuda->finalna === 'yes' ? 'approved' : '' }}">
                                                <div class="d-flex align-items-center gap-2">
                                                    <!-- Checkbox za analizu -->
                                                    <input type="checkbox" class="form-check-input analiza-checkbox" 
                                                           name="analiza_files[]" value="{{ $doc->id }}"
                                                           data-ponuda="{{ $ponuda->id }}">

                                                    <!-- Naziv fajla sa linkom -->
                                                    <a href="https://drive.google.com/file/d/{{ $doc->google_file_id }}/view" target="_blank">
                                                        {{ $doc->filename }}
                                                    </a>
                                                    @if($grupaAnaliza->isNotEmpty())
                                                        <span class="badge bg-info">Analiziran</span>
                                                    @endif
                                                    @if($doc->approved)
                                                        <span class="badge bg-success">Odobren</span>
                                                    @endif
                                                </div>

                                                <!-- Checkbox za odobrenje -->
                                                <input type="radio" class="form-check-input odobrena-checkbox"
                                                       name="odobrena_document" value="{{ $doc->id }}"
                                                       {{ $currentOdobrena == $doc->id ? 'checked' : '' }}>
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


                    <!-- <div class="mt-3">
                        <label>
                            <input type="radio" name="odobrena_document" value="0" {{ !$currentOdobrena ? 'checked' : '' }}>
                            Ne odobri nijednu ponudu
                        </label>
                    </div> -->

                    <table class="table table-borderless mt-3">
                        <tr>
                            @if($grupaAnaliza->isNotEmpty())
                            <td colspan="2" class="text-center">
                                <strong>Postojeći analiza fajlovi:</strong>
                                <ul class="list-unstyled d-inline-block text-start">
                                    @foreach($grupaAnaliza as $analiza)
                                    <li>
                                        <a href="https://drive.google.com/file/d/{{ $analiza->google_file_id }}/view" target="_blank">
                                            {{ $analiza->filename }}
                                        </a>
                                    </li>
                                    @endforeach
                                </ul>
                            </td>
                            @else
                            <td colspan="2"></td>
                            @endif
                            <td class="text-end">
                                <div class="d-flex justify-content-end gap-2">
                                    @if($grupa)
                                    <button type="button" class="btn btn-sm btn-outline-dark" data-bs-toggle="modal" data-bs-target="#uploadAnalizaModal{{ $grupaId }}">
                                        Upload analiza
                                    </button>
                                    @endif
                                    <button type="submit" class="btn btn-sm btn-success">
                                        Sačuvaj odobrenu ponudu
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </table>
                </form>
            </div>
        </div>

        <!-- Modal za upload analiza za ovu grupu -->
        <div class="modal fade" id="uploadAnalizaModal{{ $grupaId }}" tabindex="-1" aria-labelledby="uploadAnalizaLabel{{ $grupaId }}" aria-hidden="true">
            <div class="modal-dialog">
                <form action="{{ route('analiza.upload', [$tender->id, $grupaId ?? 0]) }}" method="POST" enctype="multipart/form-data" class="modal-content">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title" id="uploadAnalizaLabel{{ $grupaId }}">Upload analiza fajlova</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Izaberi fajlove</label>
                            <input type="file" name="analiza_files[]" multiple class="form-control">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-success btn-sm">Upload</button>
                        <button type="button" class="btn btn-outline-dark btn-sm" data-bs-dismiss="modal">Otkaži</button>
                    </div>
                </form>
            </div>
        </div>
    @endforeach
    @endif

</div>

<style>
    td, th { vertical-align: middle; }
    .analiza-checkbox, .odobrena-checkbox {
        transform: scale(1);
        margin: 0 2px;
        accent-color: #0dcaf0;
        border: 1px solid grey;
    }
    .analiza-checkbox:checked {
        accent-color: #0dcaf0;
    }
    .odobrena-checkbox:checked {
        accent-color: grey;
    }
</style>
@endsection
