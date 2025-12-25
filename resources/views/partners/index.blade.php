@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <h1>Poslovni Partneri</h1>
    <a href="{{ route('partners.create') }}" class="btn btn-primary">Dodaj Novog Partnera</a>
    <table class="table table-striped">
        <thead>
            <tr>
                <th>Naziv</th>
                <th>Email</th>
                <th>PIB</th>
                <th>Tip</th>
                <th>Poslednja promena</th>
                <th>Akcije</th>
            </tr>
        </thead>
        <tbody>
            @foreach($partners as $partner)
            <tr>
                <td>{{ $partner->naziv }}</td>
                <td>{{ $partner->email }}</td>
                <td>{{ $partner->pib }}</td>
                <td>{{ ucfirst($partner->tip) }}</td>
                <td>{{ $partner->updatedBy ? $partner->updatedBy->name : 'N/A' }} ({{ $partner->updated_at ? $partner->updated_at->format('d.m.Y H:i') : 'N/A' }})</td>
                <td>
                    <a href="{{ route('poslovni-partner.panel', $partner) }}" class="btn btn-sm btn-info">Prikaži</a>
                    <a href="{{ route('partners.edit', $partner) }}" class="btn btn-sm btn-warning">Izmeni</a>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection