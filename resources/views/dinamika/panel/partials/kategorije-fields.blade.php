@php
    $stavka_id = $stavka_id ?? 'new_';
    $compact = !empty($compact);
    $canCreateKategorija = $canCreateKategorija ?? false;
    $labelClass = $compact ? 'form-label small mb-1' : 'form-label';
    $controlClass = $compact ? 'form-control form-control-sm' : 'form-control';
    $selectClass = $compact ? 'form-select form-select-sm' : 'form-select';
    $stavka = $stavka ?? null;
@endphp

<div class="col-12 position-relative">
    <label for="{{ $stavka_id }}kategorija_search" class="{{ $labelClass }}">Napredna pretraga kategorija</label>
    <input type="text"
           class="{{ $controlClass }} dinamika-kategorija-search"
           id="{{ $stavka_id }}kategorija_search"
           data-prefix="{{ $stavka_id }}"
           autocomplete="off"
           @if(($stavka_id ?? '') === 'new_') name="kategorija_q" @endif
           placeholder="Unesite šifru ili naziv (grupa, vrsta, pozicija, podpozicija)...">
    <ul id="{{ $stavka_id }}kategorija_results"
        class="list-group position-absolute mt-1 w-100 dinamika-kategorija-results"
        style="z-index: 1080; max-height: 280px; overflow-y: auto;"></ul>
    <div class="form-text">Bira šifru kategorije. Naziv stavke se upisuje u Opis radova, pa Sačuvaj.</div>
    @if($canCreateKategorija)
        <button type="button"
                class="btn btn-link btn-sm px-0 dinamika-nova-kategorija-toggle"
                data-prefix="{{ $stavka_id }}">
            + Nova kategorija
        </button>
        <div class="border rounded p-2 mt-1 d-none dinamika-nova-kategorija-panel" id="{{ $stavka_id }}nova_kategorija_panel" data-prefix="{{ $stavka_id }}">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-3">
                    <label class="form-label small mb-1" for="{{ $stavka_id }}nova_kat_nivo">Nivo</label>
                    <select class="form-select form-select-sm" id="{{ $stavka_id }}nova_kat_nivo">
                        <option value="grupa">Grupa</option>
                        <option value="vrsta">Vrsta</option>
                        <option value="pozicija">Pozicija</option>
                        <option value="podpozicija">Podpozicija</option>
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label small mb-1" for="{{ $stavka_id }}nova_kat_sifra">Šifra</label>
                    <input type="text" class="form-control form-control-sm" id="{{ $stavka_id }}nova_kat_sifra" placeholder="prva slobodna šifra">
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label small mb-1" for="{{ $stavka_id }}nova_kat_naziv">Naziv</label>
                    <input type="text" class="form-control form-control-sm" id="{{ $stavka_id }}nova_kat_naziv" placeholder="Naziv kategorije">
                </div>
                <div class="col-12 col-md-2">
                    <button type="button" class="btn btn-sm btn-outline-primary w-100 dinamika-nova-kategorija-save" data-prefix="{{ $stavka_id }}">
                        Kreiraj
                    </button>
                </div>
            </div>
            <div class="small text-muted mt-1 dinamika-nova-kategorija-hint" id="{{ $stavka_id }}nova_kat_hint">
                Roditelj se uzima iz trenutno izabranih padajućih lista (grupa → vrsta → pozicija).
                Šifra se predlaže kao prva slobodna na tom nivou.
            </div>
            <div class="small text-danger mt-1 d-none dinamika-nova-kategorija-error" id="{{ $stavka_id }}nova_kat_error"></div>
        </div>
    @endif
</div>

<div class="col-12 {{ $compact ? 'col-md-6' : 'col-md-6' }}">
    <label for="{{ $stavka_id }}grupa_radova_id" class="{{ $labelClass }}">Grupa radova <span class="text-danger">*</span></label>
    <select class="{{ $selectClass }} din-cat-grupa"
            id="{{ $stavka_id }}grupa_radova_id"
            name="grupa_radova_id"
            data-din-prefix="{{ $stavka_id }}"
            required>
        @php
            $selectedGrupaId = ($stavka && $stavka->grupa_radova_id) ? (int) $stavka->grupa_radova_id : null;
            if (($stavka_id ?? '') === 'new_' && old('dinamika_form') === 'add' && old('grupa_radova_id')) {
                $selectedGrupaId = (int) old('grupa_radova_id');
            }
        @endphp
        <option value="">Izaberi grupu...</option>
        @foreach($grupe as $grupa)
            <option value="{{ $grupa->id }}"
                    data-sifra="{{ $grupa->sifra }}"
                    @selected($selectedGrupaId !== null && $selectedGrupaId === (int) $grupa->id)>
                {{ $grupa->sifra }} - {{ $grupa->naziv }}
            </option>
        @endforeach
    </select>
</div>

<div class="col-12 col-md-6">
    <label for="{{ $stavka_id }}vrsta_radova_id" class="{{ $labelClass }}">Vrsta radova</label>
    <select class="{{ $selectClass }} din-cat-vrsta"
            id="{{ $stavka_id }}vrsta_radova_id"
            name="vrsta_radova_id"
            data-din-prefix="{{ $stavka_id }}"
            @disabled(!$stavka || empty($stavka->grupa_radova_id))>
        <option value="">Izaberi vrstu...</option>
        @if($stavka)
            @foreach($vrste as $vrsta)
                @if((int) $vrsta->grupa_radova_id === (int) $stavka->grupa_radova_id)
                    <option value="{{ $vrsta->id }}" @selected((int) $stavka->vrsta_radova_id === (int) $vrsta->id)>
                        {{ $vrsta->sifra }} - {{ $vrsta->naziv }}
                    </option>
                @endif
            @endforeach
        @endif
    </select>
</div>

<div class="col-12 col-md-6">
    <label for="{{ $stavka_id }}pozicija_radova_id" class="{{ $labelClass }}">Pozicija radova</label>
    <select class="{{ $selectClass }} din-cat-pozicija"
            id="{{ $stavka_id }}pozicija_radova_id"
            name="pozicija_radova_id"
            data-din-prefix="{{ $stavka_id }}"
            @disabled(!$stavka || empty($stavka->vrsta_radova_id))>
        <option value="">Izaberi poziciju...</option>
        @if($stavka)
            @foreach($pozicije as $pozicija)
                @if((int) $pozicija->vrsta_radova_id === (int) $stavka->vrsta_radova_id)
                    <option value="{{ $pozicija->id }}" @selected((int) $stavka->pozicija_radova_id === (int) $pozicija->id)>
                        {{ $pozicija->sifra }} - {{ $pozicija->naziv }}
                    </option>
                @endif
            @endforeach
        @endif
    </select>
</div>

<div class="col-12 col-md-6">
    <label for="{{ $stavka_id }}podpozicija_radova_id" class="{{ $labelClass }}">Podpozicija radova</label>
    <select class="{{ $selectClass }} din-cat-podpozicija"
            id="{{ $stavka_id }}podpozicija_radova_id"
            name="podpozicija_radova_id"
            data-din-prefix="{{ $stavka_id }}"
            @disabled(!$stavka || empty($stavka->pozicija_radova_id))>
        <option value="">Izaberi podpoziciju...</option>
        @if($stavka)
            @foreach($podpozicije as $podpozicija)
                @if((int) $podpozicija->pozicija_radova_id === (int) $stavka->pozicija_radova_id)
                    <option value="{{ $podpozicija->id }}" @selected((int) $stavka->podpozicija_radova_id === (int) $podpozicija->id)>
                        {{ $podpozicija->sifra ? ($podpozicija->sifra . ' - ') : '' }}{{ $podpozicija->naziv }}
                    </option>
                @endif
            @endforeach
        @endif
    </select>
</div>
