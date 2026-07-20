@php
    $partner = $partner ?? null;
    $existingKategorije = $partner?->kategorijeRadova ?? collect();
@endphp

<hr class="my-4">
<h6>Kategorije radova</h6>
<div id="kategorije-container">
    @forelse($existingKategorije as $index => $kategorija)
        <div class="kategorija-row mb-3 p-3 border rounded">
            <div class="row">
                <div class="col-md-3">
                    <label>Grupa radova</label>
                    <select class="form-control grupa-select" name="kategorije_radova[{{ $index }}][grupa_id]">
                        <option value="">Izaberi grupu</option>
                        @foreach($grupe as $grupa)
                            <option value="{{ $grupa->id }}" @selected($kategorija->grupa_radova_id == $grupa->id)>{{ $grupa->sifra }} - {{ $grupa->naziv }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label>Vrsta radova</label>
                    <select class="form-control vrsta-select" name="kategorije_radova[{{ $index }}][vrsta_id]">
                        <option value="">Izaberi vrstu</option>
                        @foreach($vrste->where('grupa_radova_id', $kategorija->grupa_radova_id) as $vrsta)
                            <option value="{{ $vrsta->id }}" @selected($kategorija->vrsta_radova_id == $vrsta->id)>{{ $vrsta->naziv }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label>Pozicija radova</label>
                    <select class="form-control pozicija-select" name="kategorije_radova[{{ $index }}][pozicija_id]">
                        <option value="">Izaberi poziciju</option>
                        @foreach($pozicije->where('vrsta_radova_id', $kategorija->vrsta_radova_id) as $pozicija)
                            <option value="{{ $pozicija->id }}" @selected($kategorija->pozicija_radova_id == $pozicija->id)>{{ $pozicija->naziv }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label>Podpozicija radova</label>
                    <select class="form-control podpozicija-select" name="kategorije_radova[{{ $index }}][podpozicija_id]">
                        <option value="">Izaberi podpoziciju</option>
                        @foreach($podpozicije->where('pozicija_radova_id', $kategorija->pozicija_radova_id) as $podpozicija)
                            <option value="{{ $podpozicija->id }}" @selected($kategorija->podpozicija_radova_id == $podpozicija->id)>{{ $podpozicija->naziv }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <button type="button" class="btn btn-sm btn-danger mt-2 remove-kategorija">Ukloni</button>
        </div>
    @empty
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
    @endforelse
</div>
<button type="button" class="btn btn-sm btn-secondary mb-3" id="add-kategorija">+ Dodaj još kategorija</button>

@once
@push('scripts')
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
(function () {
    let kategorijaIndex = {{ (int) ($existingKategorije->count() ?: 1) }};

    $('#add-kategorija').on('click', function () {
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

    $(document).on('click', '.remove-kategorija', function () {
        $(this).closest('.kategorija-row').remove();
    });

    $(document).on('change', '.grupa-select', function () {
        const grupaId = $(this).val();
        const row = $(this).closest('.kategorija-row');
        const vrstaSelect = row.find('.vrsta-select');

        vrstaSelect.prop('disabled', true).html('<option value="">Učitavanje...</option>');
        row.find('.pozicija-select').prop('disabled', true).html('<option value="">Prvo izaberi vrstu</option>');
        row.find('.podpozicija-select').prop('disabled', true).html('<option value="">Prvo izaberi poziciju</option>');

        if (grupaId) {
            $.get('/ajax/vrste-radova/' + grupaId, function (data) {
                let options = '<option value="">Izaberi vrstu</option>';
                data.forEach(function (vrsta) {
                    options += '<option value="' + vrsta.id + '">' + vrsta.naziv + '</option>';
                });
                vrstaSelect.html(options).prop('disabled', false);
            }).fail(function () {
                vrstaSelect.html('<option value="">Greška pri učitavanju</option>');
            });
        } else {
            vrstaSelect.html('<option value="">Prvo izaberi grupu</option>');
        }
    });

    $(document).on('change', '.vrsta-select', function () {
        const vrstaId = $(this).val();
        const row = $(this).closest('.kategorija-row');
        const pozicijaSelect = row.find('.pozicija-select');

        pozicijaSelect.prop('disabled', true).html('<option value="">Učitavanje...</option>');
        row.find('.podpozicija-select').prop('disabled', true).html('<option value="">Prvo izaberi poziciju</option>');

        if (vrstaId) {
            $.get('/ajax/pozicije-radova/' + vrstaId, function (data) {
                let options = '<option value="">Izaberi poziciju</option>';
                data.forEach(function (pozicija) {
                    options += '<option value="' + pozicija.id + '">' + pozicija.naziv + '</option>';
                });
                pozicijaSelect.html(options).prop('disabled', false);
            }).fail(function () {
                pozicijaSelect.html('<option value="">Greška pri učitavanju</option>');
            });
        } else {
            pozicijaSelect.html('<option value="">Prvo izaberi vrstu</option>');
        }
    });

    $(document).on('change', '.pozicija-select', function () {
        const pozicijaId = $(this).val();
        const row = $(this).closest('.kategorija-row');
        const podpozicijaSelect = row.find('.podpozicija-select');

        podpozicijaSelect.prop('disabled', true).html('<option value="">Učitavanje...</option>');

        if (pozicijaId) {
            $.get('/ajax/podpozicije-radova/' + pozicijaId, function (data) {
                let options = '<option value="">Izaberi podpoziciju</option>';
                data.forEach(function (podpozicija) {
                    options += '<option value="' + podpozicija.id + '">' + podpozicija.naziv + '</option>';
                });
                podpozicijaSelect.html(options).prop('disabled', false);
            }).fail(function () {
                podpozicijaSelect.html('<option value="">Greška pri učitavanju</option>');
            });
        } else {
            podpozicijaSelect.html('<option value="">Prvo izaberi poziciju</option>');
        }
    });
})();
</script>
@endpush
@endonce
