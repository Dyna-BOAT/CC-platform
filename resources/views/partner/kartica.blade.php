@extends('layouts.app')
@include('layouts.navigation')
@section('content')
<div class="container p-5">
    <h3>Poslovni partner: {{ $partner->naziv }}</h3>
    <p>Email: {{ $partner->email }}</p>
    <hr>

    <!-- Dugme za modal -->
    <button type="button" class="btn btn-primary btn-sm mb-3" data-bs-toggle="modal" data-bs-target="#kontaktModal">
        Dodaj kontakt osobu
    </button>

    <!-- Modal -->
    <div class="modal fade" id="kontaktModal" tabindex="-1" aria-labelledby="kontaktModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" action="{{ route('partner.kontakt.store', $partner->id) }}">
                @csrf
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="kontaktModalLabel">Dodaj kontakt osobu</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-2">
                            <label>Ime</label>
                            <input type="text" name="ime" class="form-control" required>
                        </div>
                        <div class="mb-2">
                            <label>Prezime</label>
                            <input type="text" name="prezime" class="form-control" required>
                        </div>
                        <div class="mb-2">
                            <label>Email</label>
                            <input type="email" name="email" class="form-control">
                        </div>
                        <div class="mb-2">
                            <label>Telefon</label>
                            <input type="text" name="telefon" class="form-control">
                        </div>
                        <div class="mb-2">
                            <label>Pozicija</label>
                            <input type="text" name="pozicija" class="form-control">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-success btn-sm">Sačuvaj</button>
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Zatvori</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Tabela kontakata -->
    <h5>Kontakt osobe</h5>
    <table class="table table-bordered table-sm">
        <thead>
            <tr>
                <th>Ime</th>
                <th>Prezime</th>
                <th>Email</th>
                <th>Telefon</th>
                <th>Pozicija</th>
            </tr>
        </thead>
        <tbody>
            @forelse($partner->kontakti as $kontakt)
            <tr>
                <td>{{ $kontakt->ime }}</td>
                <td>{{ $kontakt->prezime }}</td>
                <td>{{ $kontakt->email }}</td>
                <td>{{ $kontakt->telefon }}</td>
                <td>{{ $kontakt->pozicija }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="5" class="text-center">Nema dodatih kontakata</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
