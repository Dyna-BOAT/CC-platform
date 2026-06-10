@php
    $projectRef = $project ?? null;
    $projectKey = is_object($projectRef) ? ($projectRef->id ?? null) : ($projectRef ?? null);
@endphp

<div class="modal fade" id="generatePlanNabavkaModal" tabindex="-1" aria-labelledby="generatePlanNabavkaModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="generatePlanNabavkaModalLabel">
                    <i class="bi bi-lightning-charge"></i> Generisanje plana nabavke
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info mb-3" role="alert">
                    <strong>Kreira se nova DRAFT verzija</strong> plana nabavke materijala.
                    Postojeće potvrđene verzije se ne menjaju.
                </div>

                <p class="mb-2"><strong>Šta dolazi iz dinamike izvođenja?</strong></p>
                <ul class="small mb-3">
                    <li><strong>Početak IR</strong> — osnova za datum isporuke i datum ugovaranja.</li>
                    <li><strong>Šifra pozicije, opis radova, grupa radova</strong> — identifikacija stavke.</li>
                    <li><strong>Količina</strong> — prvo iz dinamike; predmer (Excel ili Drive) samo ako u dinamici nema količine.</li>
                    <li>Verzija dinamike: podrazumevano <strong>poslednja potvrđena</strong> (ako postoji).</li>
                </ul>

                <p class="mb-2"><strong>Šta ne dolazi iz dinamike?</strong></p>
                <ul class="small mb-3">
                    <li><strong>Status stavke</strong> u planu nabavke — iz plana podugovaranja (rad + materijal).</li>
                    <li>Excel predmer — samo dopuna količina, ne menja datume iz dinamike.</li>
                </ul>

                <p class="mb-2"><strong>Koje stavke ulaze?</strong></p>
                <ul class="small mb-3">
                    <li>Mora postojati <strong>Početak IR</strong> i <strong>količina</strong> (dinamika ili predmer).</li>
                    <li>Stavka ulazi i bez plana podugovaranja; tada status je
                        <strong>Nije još ubacena na plan ugovaranja</strong>.</li>
                    <li>Status <strong>Planirano</strong> — kada su na planu podugovaranja i <strong>rad</strong> i
                        <strong>materijal</strong> u statusu <strong>Ugovoreno</strong> / <strong>U toku ugovaranja</strong>
                        (ili imaju ugovor).</li>
                </ul>

                <p class="mb-2"><strong>Datumi (računaju se od Početka IR u dinamici)</strong></p>
                <ul class="small mb-3">
                    <li><strong>Datum isporuke</strong> = Početak IR − broj dana za isporuku (podrazumevano 14).</li>
                    <li><strong>Datum ugovaranja</strong> = Početak IR − broj dana za ugovor (podrazumevano 21).</li>
                </ul>

                <p class="small text-muted mb-0">
                    Svaka stavka plana nabavke ostaje povezana sa odgovarajućom stavkom dinamike
                    radi praćenja i kasnijih izmena.
                </p>

                @if($projectKey)
                <p class="small mt-3 mb-0">
                    <a href="{{ route('plan.podugovaranja.plan', $projectKey) }}" target="_blank" rel="noopener">
                        Otvori plan podugovaranja po fazama →
                    </a>
                </p>
                @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                <button type="button" class="btn btn-primary" id="generatePlanNabavkaConfirmBtn">
                    <i class="bi bi-lightning"></i> Nastavi
                </button>
            </div>
        </div>
    </div>
</div>

@once
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('generatePlanNabavkaModal');
    if (!modalEl) return;

    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    const confirmBtn = document.getElementById('generatePlanNabavkaConfirmBtn');
    let pendingForm = null;

    document.querySelectorAll('.js-generate-plan-nabavka-form').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            pendingForm = form;
            modal.show();
        });
    });

    confirmBtn?.addEventListener('click', function () {
        if (!pendingForm) return;
        modal.hide();
        pendingForm.submit();
        pendingForm = null;
    });

    modalEl.addEventListener('hidden.bs.modal', function () {
        if (document.activeElement && modalEl.contains(document.activeElement)) {
            pendingForm?.querySelector('button[type="submit"], .js-generate-plan-trigger')?.focus();
        }
    });
});
</script>
@endpush
@endonce
