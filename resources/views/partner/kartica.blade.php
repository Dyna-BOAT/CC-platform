@extends('layouts.app')
@section('content')
<div class="container py-5">

    <h3>{{ $partner->naziv }}</h3>
    <p>
        Email: {{ $partner->email ?? '-' }} <br>
        PIB: {{ $partner->pib ?? '-' }} <br>
        Mesto: {{ $partner->mesto ?? '-' }}, Država: {{ $partner->drzava ?? '-' }}
    </p>

    <hr>

    <!-- Ugovori kao Investitor -->
    <h5>Ugovori kao Investitor</h5>
    @if($partner->ugovoriInvestitora->count())
    <table class="table table-sm table-bordered">
        <thead>
            <tr>
                <th>ID</th>
                <th>Projekt</th>
                <th>Početak radova</th>
                <th>Kraj radova</th>
                <th>Vrednost radova</th>
            </tr>
        </thead>
        <tbody>
            @foreach($partner->ugovoriInvestitora as $ugovor)
            <tr>
                <td>{{ $ugovor->id }}</td>
                <td>{{ $ugovor->project->name ?? '-' }}</td>
                <td>{{ $ugovor->pocetak_radova ?? '-' }}</td>
                <td>{{ $ugovor->kraj_radova ?? '-' }}</td>
                <td>{{ number_format($ugovor->vrednost_radova ?? 0, 2, ',', '.') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @else
    <p>Nema ugovora kao investitor.</p>
    @endif

    <hr>

    <!-- Ugovori kao Kooperant -->
    <h5>Ugovori kao Kooperant</h5>
    @if($partner->ugovoriKooperant->count())
    <table class="table table-sm table-bordered">
        <thead>
            <tr>
                <th>ID</th>
                <th>Projekt</th>
                <th>Početak radova</th>
                <th>Kraj radova</th>
                <th>Vrednost radova</th>
            </tr>
        </thead>
        <tbody>
            @foreach($partner->ugovoriKooperant as $plan)
            <tr>
                <td>{{ $plan->id }}</td>
                <td>{{ $plan->project->name ?? '-' }}</td>
                <td>{{ $plan->pocetak_ir ?? '-' }}</td>
                <td>{{ $plan->kraj_ir ?? '-' }}</td>
                <td>{{ number_format($plan->vrednost_radova ?? 0, 2, ',', '.') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @else
    <p>Nema ugovora kao kooperant.</p>
    @endif

    <hr>

    <!-- Statistika ponuda -->
    <h4 class="mt-4">Statistika ponuda</h4>
    @if($partner->ponudeKooperant->count() > 0)
    @php
        $totalPonude = $partner->ponudeKooperant->count();
        $odobrenePonude = $partner->ponudeKooperant->where('approved', true);
        $brojOdobrenih = $odobrenePonude->count();
        $ukupnaVrednost = $odobrenePonude->sum('vrednost');
    @endphp
    <ul>
        <li>Ukupno ponuda: {{ $totalPonude }}</li>
        <li>Odobrene ponude: {{ $brojOdobrenih }}</li>
        <li>Ukupna vrednost odobrenih ponuda: {{ number_format($ukupnaVrednost, 2, ',', '.') }} RSD</li>
    </ul>
    @else
    <p>Ovaj partner još nema ponuda.</p>
    @endif

    <hr>

    <!-- Dugme za modal kontakt osoba -->
    <button type="button" class="btn btn-primary btn-sm mb-3" data-bs-toggle="modal" data-bs-target="#kontaktModal">
        Dodaj kontakt osobu
    </button>

    <!-- Modal kontakt osoba -->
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
                <td>{{ $kontakt->email ?? '-' }}</td>
                <td>{{ $kontakt->telefon ?? '-' }}</td>
                <td>{{ $kontakt->pozicija ?? '-' }}</td>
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
