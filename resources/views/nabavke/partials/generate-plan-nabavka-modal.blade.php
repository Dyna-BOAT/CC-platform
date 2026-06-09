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

                <p class="mb-2"><strong>Iz kog izvora?</strong></p>
                <ul class="small mb-3">
                    <li>Izabrana <strong>verzija dinamike izvođenja</strong> (podrazumevano poslednja potvrđena).</li>
                    <li>Opciono: <strong>Excel predmer</strong> za količine koje nisu u dinamici (ili umesto predmera sa Drive-a).</li>
                </ul>

                <p class="mb-2"><strong>Koje stavke dinamike ulaze?</strong></p>
                <ul class="small mb-3">
                    <li>Stavka mora imati <strong>Početak IR</strong> i <strong>količinu</strong> (u dinamici ili predmeru).</li>
                    <li><strong>Nije obavezno</strong> da stavka već bude na planu podugovaranja — ulazi u plan nabavke i bez toga.</li>
                    <li>Ako na planu podugovaranja nije dodeljena i za <strong>rad</strong> i za <strong>materijal</strong>
                        sa statusom <strong>Ugovoreno</strong> / <strong>U toku ugovaranja</strong> (ili ugovorom),
                        stavka plana nabavke dobija status <strong>Nije još ubacena na plan ugovaranja</strong>.</li>
                    <li>Kada su rad i materijal na planu u navedenom statusu, status je <strong>Planirano</strong>.</li>
                </ul>

                <p class="mb-2"><strong>Datumi u planu nabavke</strong></p>
                <ul class="small mb-3">
                    <li><strong>Datum isporuke</strong> = Početak IR minus broj dana za isporuku (podrazumevano 14).</li>
                    <li><strong>Datum ugovaranja</strong> = Početak IR minus broj dana za ugovor (podrazumevano 21).</li>
                </ul>

                <p class="mb-2"><strong>Veza sa dinamikom</strong></p>
                <p class="small text-muted mb-0">
                    Svaka kreirana stavka plana nabavke ostaje povezana sa odgovarajućom stavkom dinamike,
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
