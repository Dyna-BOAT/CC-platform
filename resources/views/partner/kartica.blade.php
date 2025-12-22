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
    <h4 class="mt-4">Statistika ponuda</h4>
    @if($partner->ponudeKooperant->count() > 0)
    @php
    $totalPonude = $partner->ponudeKooperant->count();
    $odobrenePonude = $partner->ponudeKooperant->where('approved', true);
    $brojOdobrenih = $odobrenePonude->count();
    $ukupnaVrednost = $odobrenePonude->sum('vrednost'); // ako postoji polje vrednost
    @endphp
    <ul>
        <li>Ukupno ponuda: {{ $totalPonude }}</li>
        <li>Odobrene ponude: {{ $brojOdobrenih }}</li>
        <li>Ukupna vrednost odobrenih ponuda: {{ number_format($ukupnaVrednost, 2, ',', '.') }} RSD</li>
    </ul>
    @else
    <p>Ovaj partner još nema ponuda.</p>
    @endif

</div>
@endsection