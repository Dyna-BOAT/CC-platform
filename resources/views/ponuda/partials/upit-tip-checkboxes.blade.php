@php
    $resendLista = $resendLista ?? null;
    $prefillMaterijali = $prefillMaterijali ?? [];
    $prefillFromPlan = empty($resendLista) && is_array($prefillMaterijali) && count($prefillMaterijali) > 0;
@endphp
<div class="mb-3 upit-tip-checkboxes">
    <label class="form-label fw-semibold mb-2">Tip upita <span class="text-danger">*</span></label>
    <div class="row g-2">
        <div class="col-md-4">
            <label class="d-flex align-items-center justify-content-center gap-2 border rounded p-2 h-100 upit-tip-option" style="background-color: #f0f0f0; cursor: pointer;">
                <input type="checkbox" name="materijal" class="upit-tip-materijal form-check-input m-0" value="1"
                    @checked(($resendLista && $resendLista->materijal) || $prefillFromPlan) />
                <span>Materijal</span>
            </label>
        </div>
        <div class="col-md-4">
            <label class="d-flex align-items-center justify-content-center gap-2 border rounded p-2 h-100 upit-tip-option" style="background-color: #f0f0f0; cursor: pointer;">
                <input type="checkbox" name="radimaterijal" class="upit-tip-radimaterijal form-check-input m-0" value="1"
                    @checked($resendLista && $resendLista->radimaterijal) />
                <span>Rad i materijal</span>
            </label>
        </div>
        <div class="col-md-4">
            <label class="d-flex align-items-center justify-content-center gap-2 border rounded p-2 h-100 upit-tip-option" style="background-color: #f0f0f0; cursor: pointer;">
                <input type="checkbox" name="rad" class="upit-tip-rad form-check-input m-0" value="1"
                    @checked(!empty($prefillRad) || ($resendLista && ($resendLista->rad || (! $resendLista->materijal && ! $resendLista->radimaterijal)))) />
                <span>Samo rad</span>
            </label>
        </div>
    </div>
    <div class="form-text">Izaberite jednu opciju — prikazaće se polja za materijal i/ili radove.</div>
    <div id="upitTipError" class="text-danger small mt-1 d-none">Izaberite tip upita pre slanja.</div>
</div>
