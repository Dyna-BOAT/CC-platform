@php
    // Jedinstveni prefix za ID-jeve input polja (kod dodavanja koristimo "new_", kod editovanja se prosleđuje $stavka_id)
    $stavka_id = $stavka_id ?? 'new_';
    $hasWbsKodColumn = $hasWbsKodColumn ?? false;
    $canSeeWbs = $canSeeWbs ?? false;
@endphp

<div class="row g-3">
    {{--
    <div class="col-md-6">
        <label for="{{ $stavka_id }}sifra_ugovaranja" class="form-label">Šifra ugovaranja</label>
        <input type="text" 
               class="form-control" 
               id="{{ $stavka_id }}sifra_ugovaranja" 
               name="sifra_ugovaranja">
    </div>
    --}}

    @if($hasWbsKodColumn && $canSeeWbs)
    <div class="col-md-6">
        <label for="{{ $stavka_id }}wbs_kod" class="form-label">WBS kod</label>
        <input type="text"
               class="form-control"
               id="{{ $stavka_id }}wbs_kod"
               name="wbs_kod"
               placeholder="npr. 1.2.3">
    </div>
    @endif

    <div class="col-md-6">
        <label for="{{ $stavka_id }}status_aktivnosti" class="form-label">Status aktivnosti</label>
        <select class="form-select" id="{{ $stavka_id }}status_aktivnosti" name="status_aktivnosti">
            @php
                $formStatus = strtolower(trim((string) (isset($stavka) ? ($stavka->status_aktivnosti ?? '') : '')));
                if ($formStatus === '') {
                    $formStatus = 'planirano';
                }
            @endphp
            <option value="planirano" @selected($formStatus === 'planirano')>Planirano</option>
            <option value="u_toku" @selected($formStatus === 'u_toku')>U toku</option>
            <option value="zavrseno" @selected($formStatus === 'zavrseno')>Završeno</option>
            <option value="odlozeno" @selected($formStatus === 'odlozeno')>Odloženo</option>
        </select>
    </div>

    <div class="col-12 position-relative">
        <label for="{{ $stavka_id }}kategorija_search" class="form-label">Napredna pretraga kategorija</label>
        <input type="text"
               class="form-control dinamika-kategorija-search"
               id="{{ $stavka_id }}kategorija_search"
               data-prefix="{{ $stavka_id }}"
               autocomplete="off"
               placeholder="Unesite šifru ili naziv (grupa, vrsta, pozicija, podpozicija)...">
        <ul id="{{ $stavka_id }}kategorija_results"
            class="list-group position-absolute mt-1 w-100 dinamika-kategorija-results"
            style="z-index: 1060; max-height: 280px; overflow-y: auto;"></ul>
        <div class="form-text">Izaberite rezultat da se automatski popune kategorije ispod.</div>
    </div>

    <div class="col-md-6">
        <label for="{{ $stavka_id }}grupa_radova_id" class="form-label">Grupa radova <span class="text-danger">*</span></label>
        <select class="form-select din-cat-grupa"
                id="{{ $stavka_id }}grupa_radova_id"
                name="grupa_radova_id"
                data-din-prefix="{{ $stavka_id }}"
                required>
            <option value="">Izaberi grupu...</option>
            @foreach($grupe as $grupa)
                <option value="{{ $grupa->id }}" data-sifra="{{ $grupa->sifra }}">{{ $grupa->sifra }} - {{ $grupa->naziv }}</option>
            @endforeach
        </select>
    </div>

    <div class="col-md-6">
        <label for="{{ $stavka_id }}vrsta_radova_id" class="form-label">Vrsta radova</label>
        <select class="form-select din-cat-vrsta"
                id="{{ $stavka_id }}vrsta_radova_id"
                name="vrsta_radova_id"
                data-din-prefix="{{ $stavka_id }}"
                disabled>
            <option value="">Izaberi vrstu...</option>
        </select>
    </div>

    <div class="col-md-6">
        <label for="{{ $stavka_id }}pozicija_radova_id" class="form-label">Pozicija radova</label>
        <select class="form-select din-cat-pozicija"
                id="{{ $stavka_id }}pozicija_radova_id"
                name="pozicija_radova_id"
                data-din-prefix="{{ $stavka_id }}"
                disabled>
            <option value="">Izaberi poziciju...</option>
        </select>
    </div>

    <div class="col-md-6">
        <label for="{{ $stavka_id }}podpozicija_radova_id" class="form-label">Podpozicija radova</label>
        <select class="form-select din-cat-podpozicija"
                id="{{ $stavka_id }}podpozicija_radova_id"
                name="podpozicija_radova_id"
                data-din-prefix="{{ $stavka_id }}"
                disabled>
            <option value="">Izaberi podpoziciju...</option>
        </select>
    </div>

    <div class="col-12">
        <label for="{{ $stavka_id }}opis_radova" class="form-label">Opis radova</label>
        <textarea class="form-control" 
                  id="{{ $stavka_id }}opis_radova" 
                  name="opis_radova" 
                  rows="3"></textarea>
    </div>

    <div class="col-12">
        <label for="{{ $stavka_id }}napomene" class="form-label">Napomena</label>
        <textarea class="form-control" 
                  id="{{ $stavka_id }}napomene" 
                  name="napomene" 
                  rows="2"></textarea>
    </div>

    <div class="col-md-6">
        <label for="{{ $stavka_id }}pocetak_ir" class="form-label">Početak IR</label>
        <input type="date" 
               class="form-control" 
               id="{{ $stavka_id }}pocetak_ir" 
               name="pocetak_ir">
    </div>

    <div class="col-md-6">
        <label for="{{ $stavka_id }}kraj_ir" class="form-label">Kraj IR</label>
        <input type="date" 
               class="form-control" 
               id="{{ $stavka_id }}kraj_ir" 
               name="kraj_ir">
    </div>

    <div class="col-md-4">
        <label for="{{ $stavka_id }}trajanje" class="form-label">Trajanje</label>
        <input type="text"
               class="form-control"
               id="{{ $stavka_id }}trajanje"
               name="trajanje"
               placeholder="npr. 7 days"
               value="{{ isset($stavka) ? ($stavka->trajanje ?? '') : '' }}">
    </div>

    <div class="col-md-2">
        <label for="{{ $stavka_id }}msp_id" class="form-label">MS Project ID</label>
        <input type="number"
               class="form-control"
               id="{{ $stavka_id }}msp_id"
               name="msp_id"
               min="1"
               placeholder="npr. 2"
               value="{{ isset($stavka) ? ($stavka->msp_id ?? '') : '' }}">
        <div class="form-text">Broj zadatka iz MS Project-a (kolona ID), ne šifra.</div>
    </div>

    <div class="col-md-3">
        <label for="{{ $stavka_id }}prethodnici" class="form-label">Prethodnici</label>
        <input type="text"
               class="form-control"
               id="{{ $stavka_id }}prethodnici"
               name="prethodnici"
               placeholder="npr. 2SS+10 days"
               value="{{ isset($stavka) ? ($stavka->prethodnici ?? '') : '' }}">
        @if(isset($stavka) && method_exists($stavka, 'predecessorDisplayLines'))
            @php $predLines = $stavka->predecessorDisplayLines(); @endphp
            @if(!empty($predLines))
                <div class="form-text">{{ implode(' · ', $predLines) }}</div>
            @endif
        @endif
    </div>

    <div class="col-md-3">
        <label for="{{ $stavka_id }}naslednici" class="form-label">Naslednici</label>
        <input type="text"
               class="form-control"
               id="{{ $stavka_id }}naslednici"
               name="naslednici"
               placeholder="npr. 6SS+72 days,8SS"
               value="{{ isset($stavka) ? ($stavka->naslednici ?? '') : '' }}">
        @if(isset($stavka) && method_exists($stavka, 'successorDisplayLines'))
            @php $succLines = $stavka->successorDisplayLines(); @endphp
            @if(!empty($succLines))
                <div class="form-text">{{ implode(' · ', $succLines) }}</div>
            @endif
        @endif
    </div>

    <div class="col-md-6">
        <label for="{{ $stavka_id }}realni_pocetak" class="form-label">Realni početak</label>
        <input type="date" 
               class="form-control" 
               id="{{ $stavka_id }}realni_pocetak" 
               name="realni_pocetak">
        <div class="form-text">Za dopunsku ponudu: planirani datumi se pomeraju prema ovom datumu (Δ = realni − planirani početak).</div>
    </div>

    <div class="col-md-6">
        <label for="{{ $stavka_id }}realni_kraj" class="form-label">Realni kraj</label>
        <input type="date" 
               class="form-control" 
               id="{{ $stavka_id }}realni_kraj" 
               name="realni_kraj">
    </div>

    <div class="col-md-6">
        <label for="{{ $stavka_id }}jedinica_mere" class="form-label">Jedinica mere</label>
        <input type="text"
               class="form-control"
               id="{{ $stavka_id }}jedinica_mere"
               name="jedinica_mere"
               placeholder="npr. m2, m3, kom"
               value="{{ isset($stavka) ? ($stavka->jedinica_mere ?? '') : '' }}">
    </div>

    <div class="col-md-6">
        <label for="{{ $stavka_id }}kolicina" class="form-label">Količina</label>
        <input type="text"
               inputmode="decimal"
               class="form-control"
               id="{{ $stavka_id }}kolicina"
               name="kolicina"
               placeholder="npr. 12,5"
               value="{{ isset($stavka) && $stavka->kolicina !== null && $stavka->kolicina !== '' ? rtrim(rtrim(number_format((float) $stavka->kolicina, 3, ',', '.'), '0'), ',') : '' }}">
    </div>

    <div class="col-md-12">
        <label for="{{ $stavka_id }}planirana_vrednost_radova" class="form-label">Planirana vrednost radova</label>
        <input type="text"
               inputmode="decimal"
               class="form-control localized-number"
               id="{{ $stavka_id }}planirana_vrednost_radova"
               name="planirana_vrednost_radova">
    </div>

    <div class="col-md-12">
        <input type="hidden" name="dopunska_ponuda" value="0">
        <div class="form-check border rounded p-3 bg-warning-subtle">
            <input type="checkbox"
                   class="form-check-input"
                   id="{{ $stavka_id }}dopunska_ponuda"
                   name="dopunska_ponuda"
                   value="1">
            <label class="form-check-label fw-semibold" for="{{ $stavka_id }}dopunska_ponuda">
                Dopunska ponuda
            </label>
            <div class="form-text">
                Označi ako je nova stavka dodatni/dopunski rad i treba pokrenuti slanje ponude investitoru.
                Realni početak tada postaje sidro: planirani datumi se pomeraju za Δ dana.
            </div>
        </div>
    </div>

    {{-- Lokacija na objektu (sakriveno sa prikaza) --}}
</div>
