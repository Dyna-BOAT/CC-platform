@php
    // Jedinstveni prefix za ID-jeve input polja (kod dodavanja koristimo "new_", kod editovanja se prosleđuje $stavka_id)
    $stavka_id = $stavka_id ?? 'new_';
    $hasWbsKodColumn = $hasWbsKodColumn ?? false;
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

    @if($hasWbsKodColumn)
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
        <select class="form-select dinamika-kategorija-select"
                id="{{ $stavka_id }}grupa_radova_id"
                name="grupa_radova_id"
                data-prefix="{{ $stavka_id }}"
                data-kategorija-level="grupa"
                required>
            <option value="">Izaberi grupu...</option>
            @foreach($grupe as $grupa)
                <option value="{{ $grupa->id }}" @selected(isset($stavka) && (int) ($stavka->grupa_radova_id ?? 0) === (int) $grupa->id)>
                    {{ $grupa->sifra }} - {{ $grupa->naziv }}
                </option>
            @endforeach
        </select>
    </div>

    <div class="col-md-6">
        <label for="{{ $stavka_id }}vrsta_radova_id" class="form-label">Vrsta radova</label>
        <select class="form-select dinamika-kategorija-select"
                id="{{ $stavka_id }}vrsta_radova_id"
                name="vrsta_radova_id"
                data-prefix="{{ $stavka_id }}"
                data-kategorija-level="vrsta"
                @disabled(!isset($stavka) || empty($stavka->grupa_radova_id))>
            <option value="">Izaberi vrstu...</option>
            @if(isset($stavka) && !empty($stavka->grupa_radova_id))
                @foreach($vrste as $vrsta)
                    @if((int) $vrsta->grupa_radova_id === (int) $stavka->grupa_radova_id)
                        <option value="{{ $vrsta->id }}" @selected((int) ($stavka->vrsta_radova_id ?? 0) === (int) $vrsta->id)>
                            {{ $vrsta->sifra }} - {{ $vrsta->naziv }}
                        </option>
                    @endif
                @endforeach
            @endif
        </select>
    </div>

    <div class="col-md-6">
        <label for="{{ $stavka_id }}pozicija_radova_id" class="form-label">Pozicija radova</label>
        <select class="form-select dinamika-kategorija-select"
                id="{{ $stavka_id }}pozicija_radova_id"
                name="pozicija_radova_id"
                data-prefix="{{ $stavka_id }}"
                data-kategorija-level="pozicija"
                @disabled(!isset($stavka) || empty($stavka->vrsta_radova_id))>
            <option value="">Izaberi poziciju...</option>
            @if(isset($stavka) && !empty($stavka->vrsta_radova_id))
                @foreach($pozicije as $pozicija)
                    @if((int) $pozicija->vrsta_radova_id === (int) $stavka->vrsta_radova_id)
                        <option value="{{ $pozicija->id }}" @selected((int) ($stavka->pozicija_radova_id ?? 0) === (int) $pozicija->id)>
                            {{ $pozicija->sifra }} - {{ $pozicija->naziv }}
                        </option>
                    @endif
                @endforeach
            @endif
        </select>
    </div>

    <div class="col-md-6">
        <label for="{{ $stavka_id }}podpozicija_radova_id" class="form-label">Podpozicija radova</label>
        <select class="form-select dinamika-kategorija-select"
                id="{{ $stavka_id }}podpozicija_radova_id"
                name="podpozicija_radova_id"
                data-prefix="{{ $stavka_id }}"
                data-kategorija-level="podpozicija"
                @disabled(!isset($stavka) || empty($stavka->pozicija_radova_id))>
            <option value="">Izaberi podpoziciju...</option>
            @if(isset($stavka) && !empty($stavka->pozicija_radova_id))
                @foreach($podpozicije as $podpozicija)
                    @if((int) $podpozicija->pozicija_radova_id === (int) $stavka->pozicija_radova_id)
                        <option value="{{ $podpozicija->id }}" @selected((int) ($stavka->podpozicija_radova_id ?? 0) === (int) $podpozicija->id)>
                            {{ $podpozicija->sifra ? ($podpozicija->sifra . ' - ') : '' }}{{ $podpozicija->naziv }}
                        </option>
                    @endif
                @endforeach
            @endif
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

    <div class="col-md-6">
        <label for="{{ $stavka_id }}realni_pocetak" class="form-label">Realni početak</label>
        <input type="date" 
               class="form-control" 
               id="{{ $stavka_id }}realni_pocetak" 
               name="realni_pocetak">
    </div>

    <div class="col-md-6">
        <label for="{{ $stavka_id }}realni_kraj" class="form-label">Realni kraj</label>
        <input type="date" 
               class="form-control" 
               id="{{ $stavka_id }}realni_kraj" 
               name="realni_kraj">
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
            </div>
        </div>
    </div>

    <div class="col-12">
        <label for="{{ $stavka_id }}lokacija_na_objektu_opis" class="form-label">Lokacija na objektu - opis</label>
        <textarea class="form-control"
                  id="{{ $stavka_id }}lokacija_na_objektu_opis"
                  name="lokacija_na_objektu_opis"
                  rows="2"></textarea>
    </div>

    <div class="col-md-12">
        <label for="{{ $stavka_id }}lokacija_na_objektu_slika" class="form-label">Lokacija na objektu - slika/planski link</label>
        <input type="text"
               class="form-control"
               id="{{ $stavka_id }}lokacija_na_objektu_slika"
               name="lokacija_na_objektu_slika"
               placeholder="URL ili putanja do slike/plana">
        @isset($project)
            <div class="form-text">
                Ako nemaš link, dodaj fajl na strani
                <a href="{{ route('dinamika.plan-files', ['project' => $project->id]) }}" target="_blank">Planovi objekta (PDF/JPG)</a>.
            </div>
        @endisset
    </div>

    <div class="col-md-12">
        <label for="{{ $stavka_id }}lokacija_plan_file" class="form-label">Upload plana (PDF/JPG/PNG, opciono)</label>
        <input type="file"
               class="form-control"
               id="{{ $stavka_id }}lokacija_plan_file"
               name="lokacija_plan_file"
               accept=".pdf,.jpg,.jpeg,.png">
    </div>

    <div class="col-md-6">
        <label for="{{ $stavka_id }}lokacija_pin_x" class="form-label">Pin koordinata X (opciono)</label>
        <input type="number"
               step="0.0001"
               class="form-control"
               id="{{ $stavka_id }}lokacija_pin_x"
               name="lokacija_pin_x">
    </div>

    <div class="col-md-6">
        <label for="{{ $stavka_id }}lokacija_pin_y" class="form-label">Pin koordinata Y (opciono)</label>
        <input type="number"
               step="0.0001"
               class="form-control"
               id="{{ $stavka_id }}lokacija_pin_y"
               name="lokacija_pin_y">
    </div>

