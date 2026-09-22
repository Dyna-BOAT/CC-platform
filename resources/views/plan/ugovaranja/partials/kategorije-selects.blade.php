@php
    $prefix = $prefix ?? '';
    $selectedGrupa = $selectedGrupa ?? null;
    $selectedVrsta = $selectedVrsta ?? null;
    $selectedPozicija = $selectedPozicija ?? null;
    $selectedPodpozicija = $selectedPodpozicija ?? null;
    $grupaRequired = $grupaRequired ?? true;
@endphp
<div class="row g-2">
    <div class="col-12 position-relative">
        <label class="form-label small mb-1" for="{{ $prefix }}kategorija_search">Napredna pretraga kategorija</label>
        <input type="text"
               class="form-control form-control-sm js-cat-kategorija-search"
               id="{{ $prefix }}kategorija_search"
               data-prefix="{{ $prefix }}"
               autocomplete="off"
               placeholder="Unesite šifru ili naziv (grupa, vrsta, pozicija, podpozicija)...">
        <ul id="{{ $prefix }}kategorija_results"
            class="list-group position-absolute mt-1 w-100 js-cat-kategorija-results"
            style="z-index: 1080; max-height: 280px; overflow-y: auto;"></ul>
        <div class="form-text">Izaberite rezultat da se automatski popune kategorije ispod.</div>
    </div>
    <div class="col-md-6">
        <label class="form-label small mb-1" for="{{ $prefix }}grupa_radova_id">Grupa radova @if($grupaRequired)<span class="text-danger">*</span>@endif</label>
        <select class="form-select form-select-sm js-cat-grupa"
                id="{{ $prefix }}grupa_radova_id"
                name="grupa_radova_id"
                data-prefix="{{ $prefix }}"
                @if($grupaRequired) required @endif>
            <option value="">— Izaberi grupu —</option>
            @foreach($grupe as $g)
                <option value="{{ $g->id }}" @selected((int) $selectedGrupa === (int) $g->id)>
                    {{ $g->sifra }} {{ $g->naziv }}
                </option>
            @endforeach
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label small mb-1" for="{{ $prefix }}vrsta_radova_id">Vrsta radova</label>
        <select class="form-select form-select-sm js-cat-vrsta"
                id="{{ $prefix }}vrsta_radova_id"
                name="vrsta_radova_id"
                data-prefix="{{ $prefix }}">
            <option value="">— Izaberi vrstu —</option>
            @foreach($vrste as $v)
                @if((int) $v->grupa_radova_id === (int) $selectedGrupa)
                    <option value="{{ $v->id }}" @selected((int) $selectedVrsta === (int) $v->id)>
                        {{ $v->sifra }} {{ $v->naziv }}
                    </option>
                @endif
            @endforeach
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label small mb-1" for="{{ $prefix }}pozicija_radova_id">Pozicija radova</label>
        <select class="form-select form-select-sm js-cat-pozicija"
                id="{{ $prefix }}pozicija_radova_id"
                name="pozicija_radova_id"
                data-prefix="{{ $prefix }}">
            <option value="">— Izaberi poziciju —</option>
            @foreach($pozicije as $p)
                @if((int) $p->vrsta_radova_id === (int) $selectedVrsta)
                    <option value="{{ $p->id }}" @selected((int) $selectedPozicija === (int) $p->id)>
                        {{ $p->sifra }} {{ $p->naziv }}
                    </option>
                @endif
            @endforeach
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label small mb-1" for="{{ $prefix }}podpozicija_radova_id">Podpozicija radova</label>
        <select class="form-select form-select-sm js-cat-podpozicija"
                id="{{ $prefix }}podpozicija_radova_id"
                name="podpozicija_radova_id"
                data-prefix="{{ $prefix }}">
            <option value="">— Izaberi podpoziciju —</option>
            @foreach($podpozicije as $pp)
                @if((int) $pp->pozicija_radova_id === (int) $selectedPozicija)
                    <option value="{{ $pp->id }}" @selected((int) $selectedPodpozicija === (int) $pp->id)>
                        {{ $pp->sifra ? ($pp->sifra . ' ') : '' }}{{ $pp->naziv }}
                    </option>
                @endif
            @endforeach
        </select>
    </div>
</div>
