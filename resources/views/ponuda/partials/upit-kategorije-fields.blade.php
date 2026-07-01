@php
    $projectIdForMaterijal = $project->id ?? (request('project_id') ?? request('project'));
@endphp

<div id="upitRadoviBlock" class="upit-kategorije-block col-12 d-none">
    <div class="col-md-12 position-relative mb-3">
        <label>Grupa radova</label>
        <input type="text" id="grupaRadovaSearch" class="form-control" autocomplete="off">
        <ul id="grupaRadovaResults" class="list-group position-absolute mt-1 w-50"></ul>
        <div id="selectedGrupe" class="mt-2"></div>
    </div>
    <div class="col-md-12 position-relative mb-3">
        <label>Vrsta radova</label>
        <input type="text" id="vrstaRadovaSearch" class="form-control" autocomplete="off" disabled>
        <ul id="vrstaRadovaResults" class="list-group position-absolute mt-1 w-50"></ul>
        <div id="selectedVrste" class="mt-2"></div>
        <div id="vrstaHiddenWrapper"></div>
    </div>
    <div class="col-md-12 position-relative mb-3">
        <label>Pozicija radova</label>
        <input type="text" id="pozicijaRadovaSearch" class="form-control" autocomplete="off" disabled>
        <ul id="pozicijaRadovaResults" class="list-group position-absolute mt-1 w-50"></ul>
        <div id="selectedPozicije" class="mt-2"></div>
        <div id="pozicijaHiddenWrapper"></div>
    </div>
</div>

<div id="upitMaterijaliBlock" class="upit-kategorije-block col-12 d-none" data-project-id="{{ $projectIdForMaterijal }}">
    <div class="col-md-12 position-relative mb-3">
        <label for="materijalSearch">Materijal (pretraga po nazivu)</label>
        <input type="text" id="materijalSearch" class="form-control" placeholder="Unesite naziv materijala..." autocomplete="off">
        <ul id="materijalResults" class="list-group position-absolute mt-1 w-100" style="z-index: 2000; max-height: 260px; overflow-y: auto;"></ul>
        <div class="form-text">Pretraga po planu nabavke projekta i ranije unetim materijalima. Enter dodaje slobodan naziv.</div>
        <div id="selectedMaterijali" class="mt-2 d-flex flex-wrap gap-2"></div>
        <div id="materijaliHiddenWrapper"></div>
    </div>
</div>
