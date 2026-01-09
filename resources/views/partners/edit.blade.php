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
        <div class="form-group">
            <label for="subcategory_id">Potkategorija</label>
            <select class="form-control" id="subcategory_id" name="subcategory_id">
                <option value="">Izaberi potkategoriju</option>
                @foreach($subcategories as $sub)
                    <option value="{{ $sub->id }}" {{ (string) old('subcategory_id', (string) $partner->subcategory_id) === (string) $sub->id ? 'selected' : '' }}>{{ $sub->naziv }}</option>
                @endforeach
            </select>
        </div>
        <div id="podizvodjac-meta" style="display:none;">
            <div class="form-group">
                <label for="kadrovski_potencijal_id">Kadrovski potencijal</label>
                <select class="form-control" id="kadrovski_potencijal_id" name="kadrovski_potencijal_id">
                    <option value="">Izaberi opciju</option>
                    @foreach($kadrovski as $opt)
                        <option value="{{ $opt->id }}" {{ (string) old('kadrovski_potencijal_id', (string) $partner->kadrovski_potencijal_id) === (string) $opt->id ? 'selected' : '' }}>{{ $opt->naziv }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="inostranstvo_opcija_id">Inostranstvo</label>
                <select class="form-control" id="inostranstvo_opcija_id" name="inostranstvo_opcija_id">
                    <option value="">Izaberi opciju</option>
                    @foreach($inostranstvo as $opt)
                        <option value="{{ $opt->id }}" {{ (string) old('inostranstvo_opcija_id', (string) $partner->inostranstvo_opcija_id) === (string) $opt->id ? 'selected' : '' }}>{{ $opt->naziv }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="fleksibilnost_placanja_opcija_id">Fleksibilnost u plaćanju</label>
                <select class="form-control" id="fleksibilnost_placanja_opcija_id" name="fleksibilnost_placanja_opcija_id">
                    <option value="">Izaberi opciju</option>
                    @foreach($fleksibilnost as $opt)
                        <option value="{{ $opt->id }}" {{ (string) old('fleksibilnost_placanja_opcija_id', (string) $partner->fleksibilnost_placanja_opcija_id) === (string) $opt->id ? 'selected' : '' }}>{{ $opt->naziv }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const tipEl = document.getElementById('tip');
                const metaEl = document.getElementById('podizvodjac-meta');
                function toggleMeta() {
                    if (tipEl.value === 'podizvodjac') {
                        metaEl.style.display = '';
                    } else {
                        metaEl.style.display = 'none';
                        // reset values when hidden
                        ['kadrovski_potencijal_id','inostranstvo_opcija_id','fleksibilnost_placanja_opcija_id'].forEach(id => {
                            const el = document.getElementById(id);
                            if (el) el.value = '';
                        });
                    }
                }
                tipEl.addEventListener('change', toggleMeta);
                toggleMeta();
            });
        </script>
        <button type="submit" class="btn btn-primary">Ažuriraj</button>
    </form>
</div>
@endsection