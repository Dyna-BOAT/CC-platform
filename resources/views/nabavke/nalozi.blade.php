@extends('layouts.app')
@include('layouts.navigation')
@section('content')
<div class="container">
    <h3 class="mb-3">Pretraga naloga</h3>

    <form method="GET" action="{{ route('nabavke.nalozi') }}" class="row g-2 mb-3">
        <div class="col-md-4">
            <input type="search" name="q" value="{{ old('q', $q ?? '') }}" class="form-control" placeholder="Pretraga po nalogu, dokumentu, partneru...">
        </div>
        <div class="col-md-2">
            <input type="date" name="from" value="{{ $from ?? '' }}" class="form-control" placeholder="Od">
        </div>
        <div class="col-md-2">
            <input type="date" name="to" value="{{ $to ?? '' }}" class="form-control" placeholder="Do">
        </div>
        <div class="col-md-2">
            <button class="btn btn-primary">Traži</button>
            <a href="{{ route('nabavke.nalozi') }}" class="btn btn-secondary ms-1">Reset</a>
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-striped table-sm">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Nalog</th>
                    <th>Datum naloga</th>
                    <th>Dokument</th>
                    <th>Opis</th>
                    <th>Naziv konta</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($results as $row)
                <tr>
                    <td>{{ $loop->iteration + (($results->currentPage()-1) * $results->perPage()) }}</td>
                    <td>{{ $row->nalog }}</td>
                    <td>{{ optional($row->datum_naloga)->format('d.m.Y') }}</td>
                    <td>{{ $row->dokument }}</td>
                    <td>{{ \Illuminate\Support\Str::limit($row->opis ?? '', 100) }}</td>
                    <td>{{ $row->naziv_konta }}</td>
                    <td>{{ $row->status }}</td>
                                        <td class="d-flex gap-2">
                                            <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#racunModal{{ $row->id }}">Dodaj račun</button>
                                            <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#statusModal{{ $row->id }}">Promeni status</button>
                                        </td>
                </tr>
                                <!-- Racun modal -->
                                <div class="modal fade" id="racunModal{{ $row->id }}" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title">Dodaj račun za nalog {{ $row->nalog }}</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <!-- Status modal -->
                                            <div class="modal fade" id="statusModal{{ $row->id }}" tabindex="-1" aria-hidden="true">
                                                <div class="modal-dialog">
                                                    <div class="modal-content">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title">Promeni status za nalog {{ $row->nalog }}</h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                        </div>
                                                        <form method="POST" action="{{ route('nabavke.nalog.status.update', $row->id) }}">
                                                            @csrf
                                                            @method('PATCH')
                                                            <div class="modal-body">
                                                                <div class="mb-2">
                                                                    <label class="form-label">Status</label>
                                                                    <select name="status" class="form-select">
                                                                        <option value="Poruceno" {{ $row->status == 'Poruceno' ? 'selected' : '' }}>Poručeno</option>
                                                                        <option value="U toku" {{ $row->status == 'U toku' ? 'selected' : '' }}>U toku</option>
                                                                        <option value="Isporuceno" {{ $row->status == 'Isporuceno' ? 'selected' : '' }}>Isporučeno</option>
                                                                        <option value="Otkazano" {{ $row->status == 'Otkazano' ? 'selected' : '' }}>Otkažano</option>
                                                                    </select>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                                                                <button type="submit" class="btn btn-primary">Sačuvaj status</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                            <form method="POST" action="{{ route('nabavke.nalog.racun.store', $row->id) }}">
                                                @csrf
                                                <div class="modal-body">
                                                    <div class="mb-2">
                                                        <label class="form-label">Broj računa</label>
                                                        <input type="text" name="broj_racuna" class="form-control" required>
                                                    </div>
                                                    <div class="mb-2">
                                                        <label class="form-label">Datum računa</label>
                                                        <input type="date" name="datum_racuna" class="form-control">
                                                    </div>
                                                    <div class="mb-2">
                                                        <label class="form-label">Iznos</label>
                                                        <input type="number" step="0.01" name="iznos" class="form-control">
                                                    </div>
                                                    <div class="mb-2">
                                                        <label class="form-label">Dobavljač</label>
                                                        <input type="text" name="dobavljac" class="form-control">
                                                    </div>
                                                    <div class="mb-2">
                                                        <label class="form-label">Status</label>
                                                        <select name="status" class="form-select">
                                                            <option value="Poruceno">Poručeno</option>
                                                            <option value="U toku">U toku</option>
                                                            <option value="Isporuceno">Isporučeno</option>
                                                            <option value="Otkazano">Otkazano</option>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                                                    <button type="submit" class="btn btn-primary">Sačuvaj račun</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                @empty
                <tr><td colspan="6">Nema rezultata.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="d-flex justify-content-center">
        {{ $results->links() }}
    </div>
</div>
@endsection
