@php
    $projectIdForMaterijal = $project->id ?? (request('project_id') ?? request('project'));
    $resendLista = $resendLista ?? null;
    $prefillMaterijali = $prefillMaterijali ?? [];
    if ((! is_array($prefillMaterijali) || $prefillMaterijali === []) && $resendLista && $resendLista->materijali?->count()) {
        $prefillMaterijali = $resendLista->materijali->map(fn ($mat) => [
            'naziv' => (string) $mat->naziv,
            'plan_nabavka_id' => $mat->plan_nabavka_id,
        ])->all();
    }
@endphp

<div id="upitRadoviBlock" class="upit-kategorije-block col-12 d-none">
    <div class="col-md-12 position-relative mb-3">
        <label for="upitKategorijaSearch">Napredna pretraga kategorija</label>
        <input type="text" id="upitKategorijaSearch" class="form-control" autocomplete="off"
               placeholder="Unesite šifru ili naziv (grupa, vrsta, pozicija, podpozicija)...">
        <ul id="upitKategorijaResults" class="list-group position-absolute mt-1 w-100 shadow-sm"
            style="z-index: 1080; max-height: 280px; overflow-y: auto;"></ul>
        <div class="form-text">Izaberite rezultat da se automatski popune grupa, vrsta i pozicija ispod.</div>
    </div>
    <div class="col-md-12 position-relative mb-3">
        <label>Grupa radova</label>
        <input type="text" id="grupaRadovaSearch" class="form-control" autocomplete="off">
        <ul id="grupaRadovaResults" class="list-group position-absolute mt-1 w-50"></ul>
        <div id="selectedGrupe" class="mt-2">
            @if($resendLista || !empty($prefillGrupa))
                @php
                    $prefillGrupa = $resendLista
                        ? ($resendLista->grupeRadova?->first() ?? $resendLista->grupaRadova)
                        : $prefillGrupa;
                @endphp
                @if($prefillGrupa)
                    <div class="btn btn-sm btn-secondary d-flex justify-content-between align-items-center">
                        {{ trim(($prefillGrupa->sifra ?? '') . ' - ' . ($prefillGrupa->naziv ?? '')) }}
                        <button type="button" class="btn-close btn-close-white btn-sm ms-1"></button>
                        <input type="hidden" name="grupa_radova_id" value="{{ $prefillGrupa->id }}">
                    </div>
                @endif
            @endif
        </div>
    </div>
    <div class="col-md-12 position-relative mb-3">
        <label>Vrsta radova</label>
        <input type="text" id="vrstaRadovaSearch" class="form-control" autocomplete="off" @disabled(!(($resendLista && ($resendLista->grupeRadova?->first() || $resendLista->grupaRadova)) || !empty($prefillGrupa)))>
        <ul id="vrstaRadovaResults" class="list-group position-absolute mt-1 w-50"></ul>
        <div id="selectedVrste" class="mt-2">
            @if($resendLista && $resendLista->vrstaRadova?->count())
                @foreach($resendLista->vrstaRadova as $vrsta)
                    <div class="btn btn-sm btn-secondary d-flex justify-content-between align-items-center mb-1">
                        {{ trim(($vrsta->sifra ?? '') . ' - ' . ($vrsta->naziv ?? '')) }}
                        <button type="button" class="btn-close btn-close-white btn-sm ms-1"></button>
                        <input type="hidden" name="vrste_radova_id[]" value="{{ $vrsta->id }}">
                    </div>
                @endforeach
            @endif
        </div>
        <div id="vrstaHiddenWrapper"></div>
    </div>
    <div class="col-md-12 position-relative mb-3">
        <label>Pozicija radova</label>
        <input type="text" id="pozicijaRadovaSearch" class="form-control" autocomplete="off" @disabled(!($resendLista && $resendLista->vrstaRadova?->count()))>
        <ul id="pozicijaRadovaResults" class="list-group position-absolute mt-1 w-50"></ul>
        <div id="selectedPozicije" class="mt-2">
            @if($resendLista && $resendLista->pozicijaRadova?->count())
                @foreach($resendLista->pozicijaRadova as $pozicija)
                    <div class="btn btn-sm btn-secondary d-flex justify-content-between align-items-center mb-1">
                        {{ trim(($pozicija->sifra ?? '') . ' - ' . ($pozicija->naziv ?? '')) }}
                        <button type="button" class="btn-close btn-close-white btn-sm ms-1"></button>
                        <input type="hidden" name="pozicije_radova_id[]" value="{{ $pozicija->id }}">
                    </div>
                @endforeach
            @endif
        </div>
        <div id="pozicijaHiddenWrapper"></div>
    </div>
</div>

<div id="upitMaterijaliBlock" class="upit-kategorije-block col-12 d-none" data-project-id="{{ $projectIdForMaterijal }}">
    <div class="col-md-12 position-relative mb-3">
        <label for="materijalSearch">Materijal (pretraga po nazivu)</label>
        <input type="text" id="materijalSearch" class="form-control" placeholder="Unesite naziv materijala..." autocomplete="off">
        <ul id="materijalResults" class="list-group position-absolute mt-1 w-100" style="z-index: 2000; max-height: 260px; overflow-y: auto;"></ul>
        <div class="form-text">Pretraga po planu nabavke projekta i ranije unetim materijalima. Enter dodaje slobodan naziv.</div>
        <div id="selectedMaterijali" class="mt-2 d-flex flex-wrap gap-2">
            @foreach($prefillMaterijali as $mat)
                @php
                    $matNaziv = is_array($mat) ? (string) ($mat['naziv'] ?? '') : (string) ($mat->naziv ?? '');
                    $matPlanId = is_array($mat) ? ($mat['plan_nabavka_id'] ?? '') : ($mat->plan_nabavka_id ?? '');
                @endphp
                @if($matNaziv !== '')
                    <span class="badge bg-info text-dark d-inline-flex align-items-center gap-1 js-resend-materijal"
                          data-naziv="{{ $matNaziv }}">
                        {{ $matNaziv }}
                        <button type="button" class="btn-close btn-close-white btn-sm" aria-label="Ukloni"></button>
                    </span>
                @endif
            @endforeach
        </div>
        <div id="materijaliHiddenWrapper">
            @foreach($prefillMaterijali as $mat)
                @php
                    $matNaziv = is_array($mat) ? (string) ($mat['naziv'] ?? '') : (string) ($mat->naziv ?? '');
                    $matPlanId = is_array($mat) ? ($mat['plan_nabavka_id'] ?? '') : ($mat->plan_nabavka_id ?? '');
                @endphp
                @if($matNaziv !== '')
                    <input type="hidden" name="materijali_nazivi[]" value="{{ $matNaziv }}" data-naziv="{{ $matNaziv }}">
                    <input type="hidden" name="materijali_plan_nabavka_id[]" value="{{ $matPlanId }}" data-naziv="{{ $matNaziv }}">
                @endif
            @endforeach
        </div>
    </div>
</div>
