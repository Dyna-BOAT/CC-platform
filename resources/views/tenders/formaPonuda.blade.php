@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="continer m-3">
    <h5>Tender {{ $tender->name }}</h5>
</div>
<div class="continer m-3 row">
    <!-- dugme za upload ponude -->
    <!-- input za vrednost ponude -->
    <!-- pocetak radova iz dinamike -->
    <!-- Forma za upload ponude -->
    <div class="col-3">
        <form action="{{ route('tender-ponuda.upload') }}" method="POST" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="user_id" value="{{ auth()->id() }}" >
            <div class="mb-3">
                <label class="form-label small">Upload ponude (PDF, Word, Excel...) </label>
                <input type="file" name="files[]" multiple class="form-control p-0">
            </div>

            <!-- Vrednost ponude -->
            <div class="mb-3">
                <label class="form-label small">Vrednost ponude (RSD)</label>
                <input type="number" name="vrednost" class="form-control p-0 small" placeholder="Unesi iznos">
                <input type="hidden" name="tender_id" value="{{ $tender->id }}">
            </div>

            <!-- Početak radova -->
            <div class="mb-3">
                <label class="form-label small">Početak radova</label>
                <input type="date" name="pocetak_radova" class="form-control p-0">
            </div>

            <!-- Početak radova -->
            <div class="mb-3">
                <label class="form-label small">Datum predavanja</label>
                <input type="date" name="datum_predavanja" class="form-control p-0">
            </div>

            <button type="submit" class="btn btn-sm btn-warning btn-outline-dark"><small>Sačuvaj ponudu</small></button>
        </form>
    </div>
    <div class="col-6">
        <table class="table table-sm table-hover align-middle">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>Verzija</th>
                    <th>Vrednost</th>
                    <th>Datum sastanka sa Investitorom</th>
                    <th>Zapisnik sa stanka</th>
                    <th>Početak radova</th>
                    <th>Rok izvođenja</th>
                    <th>Datum predavanja</th>
                    <th>Vidi Ponudu</th>
                    <th>Napomene</th>
                </tr>
            </thead>

            <tbody>
                @forelse($tender->ponuda as $p)
                <tr>
                    <td>{{ $loop->iteration }}</td>

                    <td>
                        <span>
                            {{ $p->verzija_br }}
                        </span>
                    </td>

                    <td>
                        {{ number_format($p->vrednost, 2, ',', '.') }} RSD
                    </td>
                    <td></td>
                    <td></td>
                    <td>
                        {{ $p->pocetak_radova ? \Carbon\Carbon::parse($p->pocetak_radova)->format('d.m.Y') : '-' }}
                    </td>
                    <td></td>
                    <td>
                        {{ $p->datum_predavanja ? \Carbon\Carbon::parse($p->datum_predavanja)->format('d.m.Y') : '-' }}
                    </td>

                    <td>
                        @if($p->documents && $p->documents->count())
                        <a href="{{ $p->documents->first()->link }}" target="_blank"
                            class="btn btn-sm btn-outline-secondary">
                            Otvori
                        </a>
                        @else
                        -
                        @endif
                        <td></td>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="text-center text-muted py-3">
                        Nema unetih ponuda za ovaj tender.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>

    </div>
</div>

@endsection