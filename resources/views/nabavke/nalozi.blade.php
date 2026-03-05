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
                </tr>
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
