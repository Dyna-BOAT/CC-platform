@php
    // allow callers to pass a custom prefix (e.g. 'edit_12_')
    $prefix = isset($prefix) ? $prefix : ((isset($edit) && $edit) ? 'edit_' : '');
    // avoid referencing possibly-undefined $stavka directly
    $stavkaLocal = isset($stavka) ? $stavka : null;

    $get = function($key, $default = '') use ($prefix, $stavkaLocal) {
        $full = $prefix . $key;
        $old = old($full);
        if ($old !== null) return $old;
        if (!empty($stavkaLocal) && isset($stavkaLocal->{$key})) return $stavkaLocal->{$key};
        return $default;
    };

    $sel = function($key, $value) use ($get) {
        return (string) $get($key, '') === (string) $value ? 'selected' : '';
    };
endphp

<div class="row g-3">
    <div class="col-md-6">
        <label for="{{ $prefix }}sifra_ugovaranja" class="form-label">Šifra ugovaranja</label>
        <input type="text" 
               class="form-control" 
               id="{{ $prefix }}sifra_ugovaranja" 
               name="sifra_ugovaranja"
               value="{{ $get('sifra_ugovaranja') }}">
    </div>

    <div class="col-md-6">
        <label for="{{ $prefix }}status_aktivnosti" class="form-label">Status aktivnosti</label>
        <select class="form-select" id="{{ $prefix }}status_aktivnosti" name="status_aktivnosti">
            <option value="">Izaberi...</option>
            <option value="planirano" {{ (string)$get('status_aktivnosti')==='planirano' ? 'selected' : '' }}>Planirano</option>
            <option value="u_toku" {{ (string)$get('status_aktivnosti')==='u_toku' ? 'selected' : '' }}>U toku</option>
            <option value="zavrseno" {{ (string)$get('status_aktivnosti')==='zavrseno' ? 'selected' : '' }}>Završeno</option>
            <option value="odlozeno" {{ (string)$get('status_aktivnosti')==='odlozeno' ? 'selected' : '' }}>Odloženo</option>
        </select>
    </div>

    <div class="col-md-6">
        <label for="{{ $prefix }}jedinica_mere" class="form-label">Jedinica mere</label>
        <input type="text"
               class="form-control"
               id="{{ $prefix }}jedinica_mere"
               name="jedinica_mere"
               placeholder="npr. m, m2, m3, kom"
               value="{{ $get('jedinica_mere') }}">
    </div>

    <div class="col-md-6">
        <label for="{{ $prefix }}kolicina" class="form-label">Količina</label>
        <input type="text"
               inputmode="decimal"
               class="form-control localized-number"
               id="{{ $prefix }}kolicina"
               name="kolicina"
               value="{{ $get('kolicina') }}">
    </div>
    <div class="col-md-6">
        <label for="{{ $prefix }}grupa_radova_id" class="form-label">Grupa radova <span class="text-danger">*</span></label>
        <select class="form-select" id="{{ $prefix }}grupa_radova_id" name="grupa_radova_id" required>
            <option value="">Izaberi grupu...</option>
            @foreach($grupe as $grupa)
                <option value="{{ $grupa->id }}" {{ $sel('grupa_radova_id', $grupa->id) }}>{{ $grupa->sifra }} - {{ $grupa->naziv }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-6">
        <label for="{{ $prefix }}vrsta_radova_id" class="form-label">Vrsta radova</label>
        <select class="form-select" id="{{ $prefix }}vrsta_radova_id" name="vrsta_radova_id">
            <option value="">Izaberi vrstu...</option>
            @foreach($vrste as $vrsta)
                <option value="{{ $vrsta->id }}" {{ $sel('vrsta_radova_id', $vrsta->id) }}>{{ $vrsta->sifra }} - {{ $vrsta->naziv }}</option>
            @endforeach
        </select>
    </div>

    <div class="col-md-6">
        <label for="{{ $prefix }}pozicija_radova_id" class="form-label">Pozicija radova</label>
        <select class="form-select" id="{{ $prefix }}pozicija_radova_id" name="pozicija_radova_id">
            <option value="">Izaberi poziciju...</option>
            @foreach($pozicije as $pozicija)
                <option value="{{ $pozicija->id }}" {{ $sel('pozicija_radova_id', $pozicija->id) }}>{{ $pozicija->sifra }} - {{ $pozicija->naziv }}</option>
            @endforeach
        </select>
    </div>

    <div class="col-md-6">
        <label for="{{ $prefix }}podpozicija_radova_id" class="form-label">Podpozicija radova</label>
        <select class="form-select" id="{{ $prefix }}podpozicija_radova_id" name="podpozicija_radova_id" readonly>
            <option value="">Izaberi podpoziciju...</option>
            @foreach($podpozicije as $podpozicija)
                <option value="{{ $podpozicija->id }}" {{ $sel('podpozicija_radova_id', $podpozicija->id) }}>{{ $podpozicija->naziv }}</option>
            @endforeach
        </select>
    </div>

    <div class="col-12">
        <label for="{{ $prefix }}opis_radova" class="form-label">Opis radova</label>
        <textarea class="form-control" 
                  id="{{ $prefix }}opis_radova" 
                  name="opis_radova" 
                  rows="3">{{ $get('opis_radova') }}</textarea>
    </div>

    <div class="col-12">
        <label for="{{ $prefix }}napomene" class="form-label">Napomene</label>
        <textarea class="form-control" 
                  id="{{ $prefix }}napomene" 
                  name="napomene" 
                  rows="2">{{ $get('napomene') }}</textarea>
    </div>

    <div class="col-md-6">
        <label for="{{ $prefix }}pocetak_ir" class="form-label">Početak IR</label>
        <input type="date" 
               class="form-control" 
               id="{{ $prefix }}pocetak_ir" 
               name="pocetak_ir"
               value="{{ $get('pocetak_ir') }}">
    </div>

    <div class="col-md-6">
        <label for="{{ $prefix }}kraj_ir" class="form-label">Kraj IR</label>
        <input type="date" 
               class="form-control" 
               id="{{ $prefix }}kraj_ir" 
               name="kraj_ir"
               value="{{ $get('kraj_ir') }}">
    </div>

    <div class="col-md-6">
        <label for="{{ $prefix }}realni_pocetak" class="form-label">Realni početak</label>
        <input type="date" 
               class="form-control" 
               id="{{ $prefix }}realni_pocetak" 
               name="realni_pocetak"
               value="{{ $get('realni_pocetak') }}">
    </div>

    <div class="col-md-6">
        <label for="{{ $prefix }}realni_kraj" class="form-label">Realni kraj</label>
        <input type="date" 
               class="form-control" 
               id="{{ $prefix }}realni_kraj" 
               name="realni_kraj"
               value="{{ $get('realni_kraj') }}">
    </div>

    <!-- <div class="col-md-12">
        <label for="{{ $prefix }}planirana_vrednost_radova" class="form-label">Planirana vrednost radova</label>
        <input type="text"
               inputmode="decimal"
               class="form-control localized-number"
               id="{{ $prefix }}planirana_vrednost_radova"
               name="planirana_vrednost_radova">
    </div> -->
</div>
