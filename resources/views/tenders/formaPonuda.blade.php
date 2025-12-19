@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container my-3">
    <h5>Tender: {{ $tender->name }}</h5>
</div>

<div class="container my-3 row">
    <!-- Forma za upload ponude -->
    <div class="col-3">
        <form action="{{ route('tender-ponuda.upload') }}" method="POST" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="tender_id" value="{{ $tender->id }}">

            <div class="mb-3">
                <label class="form-label small">Upload ponude (PDF, Word, Excel...)</label>
                <input type="file" name="files[]" multiple class="form-control form-control-sm">
            </div>

            <div class="mb-3">
                <label class="form-label small">Vrednost ponude (RSD)</label>
                <input type="number" name="vrednost" class="form-control form-control-sm" placeholder="Unesi iznos">
            </div>

            <div class="mb-3">
                <label class="form-label small">Početak radova</label>
                <input type="date" name="pocetak_radova" class="form-control form-control-sm">
            </div>

            <div class="mb-3">
                <label class="form-label small">Datum predavanja</label>
                <input type="date" name="datum_predavanja" class="form-control form-control-sm">
            </div>

            <div class="mb-3">
                <label class="form-label small">Zapisnik sastanka</label>
                <input type="file" name="zapisnik_sastanka" class="form-control form-control-sm">
            </div>

            <button type="submit" class="btn btn-sm btn-warning w-100">Sačuvaj ponudu</button>
        </form>
    </div>

    <!-- Tabela ponuda -->
    <div class="col-9">
        <table class="table table-sm table-hover align-middle">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>Verzija</th>
                    <th>Vrednost</th>
                    <th>Početak radova</th>
                    <th>Datum predavanja</th>
                    <th>Zapisnik</th>
                    <th>Fajlovi ponude</th>
                </tr>
            </thead>
            <tbody>
                @forelse($tender->ponuda as $p)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $p->verzija_br }}</td>
                    <td>{{ number_format($p->vrednost, 2, ',', '.') }} RSD</td>
                    <td>{{ $p->pocetak_radova ? \Carbon\Carbon::parse($p->pocetak_radova)->format('d.m.Y') : '-' }}</td>
                    <td>{{ $p->datum_predavanja ? \Carbon\Carbon::parse($p->datum_predavanja)->format('d.m.Y') : '-' }}</td>

                    <!-- Zapisnik -->
                    <td>
                        @if($p->zapisnik_sastanka_google_id)
                        <a href="https://drive.google.com/file/d/{{ $p->zapisnik_sastanka_google_id }}/view"
                           target="_blank" class="btn btn-sm btn-outline-secondary">Otvori</a>
                        @else
                        -
                        @endif
                    </td>

                    <!-- Fajlovi ponude -->
                    <td>
                        @if($p->documents && $p->documents->count())
                            <ul class="list-unstyled mb-0">
                                @foreach($p->documents as $doc)
                                    <li>
                                        <a href="{{ $doc->link }}" target="_blank" class="small text-decoration-none">
                                            📄 {{ $doc->name }}
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            -
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" class="text-center text-muted py-3">
                        Nema unetih ponuda za ovaj tender.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
