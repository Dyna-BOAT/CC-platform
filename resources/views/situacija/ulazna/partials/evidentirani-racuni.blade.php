<div class="card card-body mb-4" id="evidentiraniRacuniCard" style="display:none;">
    <h6 class="mb-2">Evidentirani računi za izabrani ugovor</h6>
    <p class="text-muted small mb-2" id="evidentiraniRacuniSubtitle"></p>

    <div id="ugovorUsloviPanel" class="row g-2 mb-3" style="display:none;">
        <div class="col-md-6">
            <div class="border rounded p-2 h-100 bg-light">
                <div class="fw-semibold small mb-1">Avans (ugovor)</div>
                <div id="ugovorUsloviAvans" class="small"></div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="border rounded p-2 h-100 bg-light">
                <div class="fw-semibold small mb-1">Zadržavanje — dobro izvršenje posla</div>
                <div id="ugovorUsloviZadrzavanje" class="small"></div>
            </div>
        </div>
    </div>

    <div id="evidentiraniRacuniEmpty" class="alert alert-secondary mb-0" style="display:none;">
        Za ovaj ugovor/aneks još nema unetih faktura u portalu.
    </div>
    <div class="table-responsive" id="evidentiraniRacuniTableWrap" style="display:none;">
        <table class="table table-sm table-bordered mb-0">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>Tip</th>
                    <th>Broj</th>
                    <th>Naziv</th>
                    <th>Datum</th>
                    <th class="text-end">Iznos</th>
                </tr>
            </thead>
            <tbody id="evidentiraniRacuniTbody"></tbody>
        </table>
    </div>
</div>
