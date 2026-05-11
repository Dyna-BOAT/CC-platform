@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <h6>Dodaj Novog Poslovnog Partnera</h6>

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('partners.store') }}">
        @csrf
        <div class="form-group">
            <label for="naziv">Naziv</label>
            <input type="text" class="form-control @error('naziv') is-invalid @enderror" id="naziv" name="naziv" value="{{ old('naziv') }}" required>
            @error('naziv') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="form-group">
            <label for="email">Email</label>
            <input type="email" class="form-control @error('email') is-invalid @enderror" id="email" name="email" value="{{ old('email') }}">
            @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="form-group">
            <label for="pib">PIB</label>
            <input type="text" class="form-control @error('pib') is-invalid @enderror" id="pib" name="pib" value="{{ old('pib') }}">
            @error('pib') <div class="invalid-feedback">{{ $message }}</div> @enderror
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
            <label for="broj_dana_placanja">Broj dana plaćanja</label>
            <input type="number" class="form-control" id="broj_dana_placanja" name="broj_dana_placanja" min="0" max="365">
        </div>
        <div class="form-group">
            <label for="datum_placanja">Datum plaćanja</label>
            <input type="date" class="form-control" id="datum_placanja" name="datum_placanja">
        </div>
        <div class="form-group">
            <label for="tip">Tip</label>
            <select class="form-control" id="tip" name="tip" required>
                <option value="">Izaberite tip</option>
                <option value="investitor">Investitor</option>
                <option value="podizvodjac">Podizvođač</option>
                <option value="dobavljac">Dobavljač</option>
                <option value="projektant">Projektant</option>
            </select>
        </div>
        <div class="form-group">
            <label for="subcategory_id">Potkategorija</label>
            <select class="form-control" id="subcategory_id" name="subcategory_id">
                <option value="">Izaberi potkategoriju</option>
                @foreach($subcategories as $sub)
                    <option value="{{ $sub->id }}">{{ $sub->naziv }}</option>
                @endforeach
            </select>
        </div>
        <div id="podizvodjac-meta" style="display:none;">
            <div class="form-group">
                <label for="kadrovski_potencijal">Kadrovski potencijal</label>
                <select class="form-control" id="kadrovski_potencijal" name="kadrovski_potencijal">
                    <option value="">Izaberi opciju</option>
                    <option value="Visok">Visok</option>
                    <option value="Srednji">Srednji</option>
                    <option value="Nizak">Nizak</option>
                </select>
            </div>
            <div class="form-group">
                <label for="inostranstvo">Inostranstvo</label>
                <select class="form-control" id="inostranstvo" name="inostranstvo">
                    <option value="">Izaberi opciju</option>
                    <option value="Da">Da</option>
                    <option value="Ne">Ne</option>
                </select>
            </div>
            <div class="form-group">
                <label for="fleksibilnost_placanja">Fleksibilnost u plaćanju</label>
                <select class="form-control" id="fleksibilnost_placanja" name="fleksibilnost_placanja">
                    <option value="">Izaberi opciju</option>
                    <option value="Visoka">Visoka</option>
                    <option value="Srednja">Srednja</option>
                    <option value="Niska">Niska</option>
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
                        ['kadrovski_potencijal','inostranstvo','fleksibilnost_placanja'].forEach(id => {
                            const el = document.getElementById(id);
                            if (el) el.value = '';
                        });
                    }
                }
                tipEl.addEventListener('change', toggleMeta);
                toggleMeta();
            });
        </script>

        <hr class="my-4">
        <h6>Kategorije radova</h6>
        <div id="kategorije-container">
            <div class="kategorija-row mb-3 p-3 border rounded">
                <div class="row">
                    <div class="col-md-3">
                        <label>Grupa radova</label>
                        <select class="form-control grupa-select" name="kategorije_radova[0][grupa_id]">
                            <option value="">Izaberi grupu</option>
                            @foreach($grupe as $grupa)
                                <option value="{{ $grupa->id }}">{{ $grupa->sifra }} - {{ $grupa->naziv }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label>Vrsta radova</label>
                        <select class="form-control vrsta-select" name="kategorije_radova[0][vrsta_id]" disabled>
                            <option value="">Prvo izaberi grupu</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label>Pozicija radova</label>
                        <select class="form-control pozicija-select" name="kategorije_radova[0][pozicija_id]" disabled>
                            <option value="">Prvo izaberi vrstu</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label>Podpozicija radova</label>
                        <select class="form-control podpozicija-select" name="kategorije_radova[0][podpozicija_id]" disabled>
                            <option value="">Prvo izaberi poziciju</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>
        <button type="button" class="btn btn-sm btn-secondary mb-3" id="add-kategorija">+ Dodaj još kategorija</button>

        <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
        <script>
        let kategorijaIndex = 1;

        $('#add-kategorija').click(function() {
            const newRow = `
                <div class="kategorija-row mb-3 p-3 border rounded">
                    <div class="row">
                        <div class="col-md-3">
                            <label>Grupa radova</label>
                            <select class="form-control grupa-select" name="kategorije_radova[${kategorijaIndex}][grupa_id]">
                                <option value="">Izaberi grupu</option>
                                @foreach($grupe as $grupa)
                                    <option value="{{ $grupa->id }}">{{ $grupa->sifra }} - {{ $grupa->naziv }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label>Vrsta radova</label>
                            <select class="form-control vrsta-select" name="kategorije_radova[${kategorijaIndex}][vrsta_id]" disabled>
                                <option value="">Prvo izaberi grupu</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label>Pozicija radova</label>
                            <select class="form-control pozicija-select" name="kategorije_radova[${kategorijaIndex}][pozicija_id]" disabled>
                                <option value="">Prvo izaberi vrstu</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label>Podpozicija radova</label>
                            <select class="form-control podpozicija-select" name="kategorije_radova[${kategorijaIndex}][podpozicija_id]" disabled>
                                <option value="">Prvo izaberi poziciju</option>
                            </select>
                        </div>
                    </div>
                    <button type="button" class="btn btn-sm btn-danger mt-2 remove-kategorija">Ukloni</button>
                </div>
            `;
            $('#kategorije-container').append(newRow);
            kategorijaIndex++;
        });

        $(document).on('click', '.remove-kategorija', function() {
            $(this).closest('.kategorija-row').remove();
        });

        // Cascading dropdowns
        $(document).on('change', '.grupa-select', function() {
            const grupaId = $(this).val();
            const row = $(this).closest('.kategorija-row');
            const vrstaSelect = row.find('.vrsta-select');
            
            vrstaSelect.prop('disabled', true).html('<option value="">Učitavanje...</option>');
            row.find('.pozicija-select').prop('disabled', true).html('<option value="">Prvo izaberi vrstu</option>');
            row.find('.podpozicija-select').prop('disabled', true).html('<option value="">Prvo izaberi poziciju</option>');

            if (grupaId) {
                $.get(`/ajax/vrste-radova/${grupaId}`, function(data) {
                    let options = '<option value="">Izaberi vrstu</option>';
                    data.forEach(function(vrsta) {
                        options += `<option value="${vrsta.id}">${vrsta.naziv}</option>`;
                    });
                    vrstaSelect.html(options).prop('disabled', false);
                }).fail(function() {
                    vrstaSelect.html('<option value="">Greška pri učitavanju</option>');
                });
            } else {
                vrstaSelect.html('<option value="">Prvo izaberi grupu</option>');
            }
        });

        $(document).on('change', '.vrsta-select', function() {
            const vrstaId = $(this).val();
            const row = $(this).closest('.kategorija-row');
            const pozicijaSelect = row.find('.pozicija-select');
            
            pozicijaSelect.prop('disabled', true).html('<option value="">Učitavanje...</option>');
            row.find('.podpozicija-select').prop('disabled', true).html('<option value="">Prvo izaberi poziciju</option>');

            if (vrstaId) {
                $.get(`/ajax/pozicije-radova/${vrstaId}`, function(data) {
                    let options = '<option value="">Izaberi poziciju</option>';
                    data.forEach(function(pozicija) {
                        options += `<option value="${pozicija.id}">${pozicija.naziv}</option>`;
                    });
                    pozicijaSelect.html(options).prop('disabled', false);
                }).fail(function() {
                    pozicijaSelect.html('<option value="">Greška pri učitavanju</option>');
                });
            } else {
                pozicijaSelect.html('<option value="">Prvo izaberi vrstu</option>');
            }
        });

        $(document).on('change', '.pozicija-select', function() {
            const pozicijaId = $(this).val();
            const row = $(this).closest('.kategorija-row');
            const podpozicijaSelect = row.find('.podpozicija-select');
            
            podpozicijaSelect.prop('disabled', true).html('<option value="">Učitavanje...</option>');

            if (pozicijaId) {
                $.get(`/ajax/podpozicije-radova/${pozicijaId}`, function(data) {
                    let options = '<option value="">Izaberi podpoziciju</option>';
                    data.forEach(function(podpozicija) {
                        options += `<option value="${podpozicija.id}">${podpozicija.naziv}</option>`;
                    });
                    podpozicijaSelect.html(options).prop('disabled', false);
                }).fail(function() {
                    podpozicijaSelect.html('<option value="">Greška pri učitavanju</option>');
                });
            } else {
                podpozicijaSelect.html('<option value="">Prvo izaberi poziciju</option>');
            }
        });
        </script>

        <button type="submit" class="btn btn-warning mt-1 w-100"><small>Sačuvaj</small></button>
    </form>
</div>
@endsection