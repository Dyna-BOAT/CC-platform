@php
    $dinamikaCtx = $dinamikaGenerateContext ?? ['versions' => [], 'poslednja_potvrdjena' => null];
    $dinamikaVersionsList = $dinamikaCtx['versions'] ?? [];
    $poslednjaPotvrdjena = $dinamikaCtx['poslednja_potvrdjena'] ?? null;
    $compact = !empty($compact);
    $hasTenderRef = !empty($hasTender);
@endphp

<div class="{{ $compact ? 'd-grid gap-2' : 'row g-2 align-items-start' }}">
    <div class="{{ $compact ? '' : 'col-lg-4' }}">
        <label for="dinamika_verzija_plan_nabavke" class="form-label small mb-0 fw-semibold">
            Verzija dinamike izvođenja
        </label>
        <select id="dinamika_verzija_plan_nabavke"
                name="dinamika_verzija"
                class="form-select form-select-sm"
                aria-describedby="dinamika_verzija_help">
            <option value="">
                @if($poslednjaPotvrdjena)
                    Poslednja potvrđena (v{{ $poslednjaPotvrdjena }}) — podrazumevano
                @else
                    Najnovija verzija — podrazumevano (nema potvrđene)
                @endif
            </option>
            @foreach($dinamikaVersionsList as $dv)
                @php
                    $vb = (int) ($dv['verzija_br'] ?? 0);
                    $st = (string) ($dv['status_verzije'] ?? 'draft');
                    $stLabel = $st === 'confirmed' ? 'potvrđena' : 'nacrt';
                @endphp
                <option value="{{ $vb }}">
                    v{{ $vb }} ({{ $stLabel }})
                </option>
            @endforeach
        </select>
        <div id="dinamika_verzija_help" class="form-text">
            <strong>Iz dinamike:</strong> Početak IR (datumi), šifra pozicije, <code>pozicija_predmera</code> (POZ. iz predmera), opis radova.
            Količina prvo iz dinamike; predmer samo ako u dinamici nema količine.
        </div>
    </div>

    <div class="{{ $compact ? '' : 'col-lg-3' }}">
        <label class="form-label small mb-0 fw-semibold">
            Excel predmer <span class="text-muted fw-normal">(opciono)</span>
        </label>
        <input type="file"
               name="predmer_files[]"
               class="form-control form-control-sm"
               multiple
               accept=".xlsx,.xls,.csv,.zip"
               aria-describedby="predmer_files_help">
        <div id="predmer_files_help" class="form-text">
            <strong>Dopuna količina</strong> (ne uvozi poseban predmer u aplikaciju): čita sve sheet-ove
            (Enterijer, Krov, Fasada…). Očekuje kolone <em>POZ.</em>, <em>OPIS RADOVA</em>, <em>Jed. mere</em>, <em>Količina</em>.
            Uparivanje sa dinamikom po poziciji (<code>1</code>, <code>1.1</code>, <code>7,1</code>…).
            @if($hasTenderRef)
                Ako ne izaberete fajl, koristi se predmer sa Drive ponude.
            @endif
        </div>
    </div>

    <div class="{{ $compact ? '' : 'col-lg-2' }}">
        <label for="lead_isporuka_dana" class="form-label small mb-0 fw-semibold">
            Dana isporuke
        </label>
        <div class="input-group input-group-sm">
            <input type="number"
                   id="lead_isporuka_dana"
                   name="lead_isporuka_dana"
                   class="form-control"
                   value="14"
                   min="0"
                   max="365"
                   aria-describedby="lead_isporuka_help">
            <span class="input-group-text">dana</span>
        </div>
        <div id="lead_isporuka_help" class="form-text">
            <strong>Računa se od dinamike:</strong> datum isporuke = Početak IR − ovaj broj.
        </div>
    </div>

    <div class="{{ $compact ? '' : 'col-lg-2' }}">
        <label for="lead_ugovaranje_dana" class="form-label small mb-0 fw-semibold">
            Dana ugovaranja
        </label>
        <div class="input-group input-group-sm">
            <input type="number"
                   id="lead_ugovaranje_dana"
                   name="lead_ugovaranje_dana"
                   class="form-control"
                   value="21"
                   min="0"
                   max="365"
                   aria-describedby="lead_ugovaranje_help">
            <span class="input-group-text">dana</span>
        </div>
        <div id="lead_ugovaranje_help" class="form-text">
            <strong>Računa se od dinamike:</strong> datum ugovaranja = Početak IR − ovaj broj.
        </div>
    </div>

    @unless($compact)
        <div class="col-lg-1 d-flex align-items-end">
            <button type="submit" class="btn btn-sm btn-primary w-100 js-generate-plan-trigger">
                <i class="bi bi-lightning"></i> Generiši
            </button>
        </div>
    @endunless
</div>

<p class="form-text {{ $compact ? 'mb-0' : 'mb-0 mt-1' }}">
    <strong>Status stavke</strong> (Planirano / Nije još ubacena na plan ugovaranja) dolazi iz
    <em>plana podugovaranja</em>, ne iz dinamike: potrebni su rad i materijal sa statusom
    Ugovoreno ili U toku ugovaranja (ili sa ugovorom).
</p>
