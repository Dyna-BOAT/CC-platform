@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <h6>Dodaj Novog Poslovnog Partnera</h6>
    <form method="POST" action="{{ route('partners.store') }}">
        @csrf
        <div class="form-group">
            <label for="naziv">Naziv</label>
            <input type="text" class="form-control" id="naziv" name="naziv" required>
        </div>
        <div class="form-group">
            <label for="email">Email</label>
            <input type="email" class="form-control" id="email" name="email">
        </div>
        <div class="form-group">
            <label for="pib">PIB</label>
            <input type="text" class="form-control" id="pib" name="pib">
        </div>
        <div class="form-group">
            <label for="identifikacioni_broj">Identifikacioni Broj</label>
            <input type="text" class="form-control" id="identifikacioni_broj" name="identifikacioni_broj">
        </div>
        <div class="form-group">
            <label for="mesto">Mesto</label>
            <input type="text" class="form-control" id="mesto" name="mesto">
        </div>
        <div class="form-group">
            <label for="drzava">Država</label>
            <input type="text" class="form-control" id="drzava" name="drzava">
        </div>
        <div class="form-group">
            <label for="tip">Tip</label>
            <select class="form-control" id="tip" name="tip" required>
                <option value="">Izaberite tip</option>
                <option value="investitor">Investitor</option>
                <option value="podizvodjac">Podizvođač</option>
                <option value="dobavljac">Dobavljač</option>
            </select>
        </div>
        <button type="submit" class="btn btn-outline-dark mt-1"><small>Sačuvaj</small></button>
    </form>
</div>
@endsection