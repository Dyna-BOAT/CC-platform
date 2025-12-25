@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <h1>Izmeni Poslovnog Partnera</h1>
    <form method="POST" action="{{ route('partners.update', $partner) }}">
        @csrf
        @method('PUT')
        <div class="form-group">
            <label for="naziv">Naziv</label>
            <input type="text" class="form-control" id="naziv" name="naziv" value="{{ old('naziv', $partner->naziv) }}" required>
        </div>
        <div class="form-group">
            <label for="email">Email</label>
            <input type="email" class="form-control" id="email" name="email" value="{{ old('email', $partner->email) }}">
        </div>
        <div class="form-group">
            <label for="pib">PIB</label>
            <input type="text" class="form-control" id="pib" name="pib" value="{{ old('pib', $partner->pib) }}">
        </div>
        <div class="form-group">
            <label for="identifikacioni_broj">Identifikacioni Broj</label>
            <input type="text" class="form-control" id="identifikacioni_broj" name="identifikacioni_broj" value="{{ old('identifikacioni_broj', $partner->identifikacioni_broj) }}">
        </div>
        <div class="form-group">
            <label for="mesto">Mesto</label>
            <input type="text" class="form-control" id="mesto" name="mesto" value="{{ old('mesto', $partner->mesto) }}">
        </div>
        <div class="form-group">
            <label for="drzava">Država</label>
            <input type="text" class="form-control" id="drzava" name="drzava" value="{{ old('drzava', $partner->drzava) }}">
        </div>
        <div class="form-group">
            <label for="tip">Tip</label>
            <select class="form-control" id="tip" name="tip" required>
                <option value="">Izaberite tip</option>
                <option value="investitor" {{ old('tip', $partner->tip) == 'investitor' ? 'selected' : '' }}>Investitor</option>
                <option value="podizvodjac" {{ old('tip', $partner->tip) == 'podizvodjac' ? 'selected' : '' }}>Podizvođač</option>
                <option value="dobavljac" {{ old('tip', $partner->tip) == 'dobavljac' ? 'selected' : '' }}>Dobavljač</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Ažuriraj</button>
    </form>
</div>
@endsection