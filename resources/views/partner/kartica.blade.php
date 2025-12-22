@extends('layouts.app')
@include('layouts.navigation')
@section('content')
<div class="container p-5">
    <h3>Poslovni partner: {{ $partner->naziv }}</h3>
    <p>Email: {{ $partner->email }}</p>
    <p>Mesto: {{ $partner->mesto }}, {{ $partner->drzava }}</p>
    <hr>

    <h5>Statistika ponuda</h5>
    <ul>
        <li>Ukupno ponuda: {{ $ponudeStats['total'] }}</li>
        <li>Odobrene ponude: {{ $ponudeStats['approved'] }}</li>
        <li>Vrednost odobrenih ponuda: {{ number_format($ponudeStats['odobrene_vrednost'], 2) }}</li>
    </ul>

    <h5>Ugovoreni period radova</h5>
    <p>
        @if($ugovoreniPeriod['start'] && $ugovoreniPeriod['end'])
            {{ \Carbon\Carbon::parse($ugovoreniPeriod['start'])->format('d.m.Y') }} —
            {{ \Carbon\Carbon::parse($ugovoreniPeriod['end'])->format('d.m.Y') }}
        @else
            Nema planiranih radova
        @endif
    </p>

    <h5>Ugovori kooperanta</h5>
    <table class="table table-sm">
        <thead>
            <tr>
                <th>ID ugovora</th>
                <th>Projekat</th>
                <th>Pocetak radova</th>
                <th>Kraj radova</th>
                <th>Vrednost ugovora</th>
            </tr>
        </thead>
        <tbody>
            @foreach($ugovoriKooperanta as $ugovor)
            <tr>
                <td>{{ $ugovor->id }}</td>
                <td>{{ $ugovor->planUgovaranja->project->name ?? 'N/A' }}</td>
                <td>{{ $ugovor->planUgovaranja->pocetak_ir ?? '-' }}</td>
                <td>{{ $ugovor->planUgovaranja->kraj_ir ?? '-' }}</td>
                <td>{{ number_format($ugovor->vrednost, 2) }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
