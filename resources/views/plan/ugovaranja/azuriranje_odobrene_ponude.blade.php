@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4>Ažuriranje odobrene ponude — uparivanje sa stavkom plana — {{ $project->name }}</h4>
        <div class="d-flex gap-2">
            <a href="{{ route('dinamika.manage', $project->id) }}" class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener noreferrer">Dinamika izvođenja (dodaj stavke)</a>
            {{-- <a href="{{ route('projects.show', $project->id) }}" class="btn btn-sm btn-secondary">Nazad na projekat</a> --}}
        </div>
    </div>
    <p class="text-muted small mb-3">
        Ugovaranje: izaberite <strong>odobrenu ponudu</strong> i <strong>stavku plana</strong> na koju je želite da vežete.
        Saglasnost na analizi nije obavezna da bi se dokument video ovde.
    </p>
    @if(($odobrenePonudeSaSaglasnoscu ?? collect())->filter(fn ($d) => $d->approved && $d->ponuda)->isNotEmpty())
        <div class="card border-secondary mb-3">
            <div class="card-body py-3">
                <h6 class="card-title mb-1">Priprema za izvođenje</h6>
                <p class="small text-muted mb-2 mb-md-1">
                    Odvojeno od odobrenja: Excel pozicije odobrene ponude vežu se na kategorije (grupa → vrsta → pozicija), pa kasnije ulaze u građevinsku knjigu.
                    Predmer iz tenderske dokumentacije (dinamika) je druga priprema — ovde je predmer iz <strong>ugovorene ponude podizvođača</strong>.
                </p>
                <div class="d-flex flex-wrap gap-2">
                    @foreach($odobrenePonudeSaSaglasnoscu->filter(fn ($d) => $d->approved && $d->ponuda) as $doc)
                        <a href="{{ route('plan.odobrena-ponuda.predmer-kategorije', [$project, $doc->ponuda]) }}" class="btn btn-sm btn-outline-primary">
                            {{ $doc->ponuda->poslovniPartner?->naziv ?? $doc->filename }} — predmer → kategorije
                        </a>
                    @endforeach
                    <a href="{{ route('dinamika.predmer-prepare', $project) }}" class="btn btn-sm btn-outline-secondary">Priprema predmera (dinamika)</a>
                </div>
            </div>
        </div>
    @endif

    <div class="row">
        <div class="col-lg-5">
            <div class="card mb-4">
                <div class="card-body">
                    <h5 class="card-title">Upari odobrenu ponudu sa stavkom plana</h5>
                    <form id="uploadOdobrenaForm" action="{{ route('plan.odobrena-ponuda.link', $project->id) }}" method="post">
                        @csrf
                        <input type="hidden" name="ponuda_dokument_id" id="hidPonudaDokumentId" value="">
                        <input type="hidden" name="plan_odobrena_file_id" id="hidPlanOdobrenaFileId" value="">
                        <div class="mb-3">
                            <label class="form-label">Stavka plana ugovaranja <span class="text-danger">*</span></label>
                            <select name="plan_id" id="planSelectTarget" class="form-select" required>
                                <option value="">— Izaberite stavku plana —</option>
                                @foreach(($planStavke ?? collect()) as $plan)
                                    @php
                                        $kat = implode(' / ', array_filter([
                                            $plan->grupaRadova ? trim(($plan->grupaRadova->sifra ?? '') . ' ' . ($plan->grupaRadova->naziv ?? '')) : null,
                                            $plan->vrstaRadova ? trim(($plan->vrstaRadova->sifra ?? '') . ' ' . ($plan->vrstaRadova->naziv ?? '')) : null,
                                            $plan->pozicijaRadova ? trim(($plan->pozicijaRadova->sifra ?? '') . ' ' . ($plan->pozicijaRadova->naziv ?? '')) : null,
                                            $plan->podpozicijaRadova ? trim(($plan->podpozicijaRadova->sifra ?? '') . ' ' . ($plan->podpozicijaRadova->naziv ?? '')) : null,
                                        ]));
                                    @endphp
                                    <option value="{{ $plan->id }}">
                                        {{ $plan->sifra_ugovaranja ?: ('Plan #' . $plan->id) }} — {{ $kat ?: ($plan->opis ?: 'Bez opisa') }}
                                    </option>
                                @endforeach
                            </select>
                            <p class="small text-muted mt-1 mb-0">
                                Ovde birate stavku plana na koju želite da vežete odobrenu ponudu i izabrane stavke dinamike.
                            </p>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Odobrena ponuda <span class="text-danger">*</span></label>
                            <select id="odobrenaDocSelect" class="form-select" required>
                                <option value="">— Izaberite dokument —</option>
                                @if($odobrenePonudeSaSaglasnoscu->count())
                                    <optgroup label="Ponude sa dokumentom (analiza / lista)">
                                        @foreach($odobrenePonudeSaSaglasnoscu as $doc)
                                            @php
                                                $partner = $doc->ponuda?->poslovniPartner?->naziv ?? $doc->ponuda?->naziv_ponudjaca ?? $doc->poslovni_partner_name ?? '';
                                                $vred = $doc->ponuda?->vrednost_radova;
                                                $grupe = $doc->ponuda?->grupeRadova?->pluck('naziv')?->filter()?->values()?->all() ?? [];
                                                if (empty($grupe) && $doc->ponuda?->grupaRadova) {
                                                    $grupe = [$doc->ponuda->grupaRadova->naziv];
                                                }
                                                $vrste = $doc->ponuda?->vrstaRadova?->pluck('naziv')?->filter()?->values()?->all() ?? [];
                                                $poz = $doc->ponuda?->pozicijaRadova?->pluck('naziv')?->filter()?->values()?->all() ?? [];
                                                $kat = implode(' | ', array_filter([
                                                    !empty($grupe) ? ('Grupa: ' . implode(', ', $grupe)) : null,
                                                    !empty($vrste) ? ('Vrsta: ' . implode(', ', $vrste)) : null,
                                                    !empty($poz) ? ('Pozicija: ' . implode(', ', $poz)) : null,
                                                ]));
                                                $statusBits = [];
                                                if ($doc->approved) {
                                                    $statusBits[] = 'odobrena';
                                                }
                                                if (!empty($doc->saglasnost_google_file_id)) {
                                                    $statusBits[] = 'saglasnost';
                                                }
                                                $statusLabel = $statusBits ? (' — ' . implode(', ', $statusBits)) : ' — sa dokumentom';
                                            @endphp
                                            <option value="pd:{{ $doc->id }}">
                                                PD #{{ $doc->id }} — {{ $partner ?: 'Partner N/A' }}
                                                @if($vred) — {{ number_format($vred, 2, ',', '.') }} @endif
                                                @if($kat) — {{ \Illuminate\Support\Str::limit($kat, 120) }} @endif
                                                {{ $statusLabel }}
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endif
                                @if(isset($odobrenePonudeSaPlana) && $odobrenePonudeSaPlana->count())
                                    <optgroup label="Plan podugovaranja / lokalni ili Drive upload">
                                        @foreach($odobrenePonudeSaPlana as $pf)
                                            @php
                                                $pl = $pf->plan;
                                                $katP = $pl
                                                    ? implode(' / ', array_filter([
                                                        $pl->grupaRadova ? trim($pl->grupaRadova->sifra . ' ' . $pl->grupaRadova->naziv) : null,
                                                        $pl->vrstaRadova ? trim($pl->vrstaRadova->sifra . ' ' . $pl->vrstaRadova->naziv) : null,
                                                        $pl->pozicijaRadova ? trim($pl->pozicijaRadova->sifra . ' ' . $pl->pozicijaRadova->naziv) : null,
                                                    ]))
                                                    : '';
                                                $fLabel = !empty($pf->google_file_id)
                                                    ? ('Drive — ' . ($pf->filename ?: 'fajl'))
                                                    : ('Lokalno — ' . ($pf->filename ? basename(str_replace('\\', '/', $pf->filename)) : 'fajl'));
                                                $partnerP = $pl?->poslovniPartner?->naziv ?? $pl?->kooperant;
                                            @endphp
                                            <option value="pf:{{ $pf->id }}">
                                                PF #{{ $pf->id }} | Plan #{{ $pl?->id ?? '?' }} | {{ $fLabel }}
                                                @if($partnerP) — {{ $partnerP }} @endif
                                                @if($pf->value) — {{ number_format($pf->value, 2, ',', '.') }} @endif
                                                @if($katP) — {{ \Illuminate\Support\Str::limit(trim($katP), 80) }} @endif
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            </select>
                            <p class="small text-muted mt-1 mb-0">„PD“ = ponuda iz analize; „Plan #…“ = fajl vezan za postojeću stavku plana.</p>
                        </div>
                        {{-- Dinamika uparivanje je isključeno na ovoj strani (samo odobrena ponuda ↔ plan).
                        <div class="mb-3">
                            <label class="form-label">Stavke iz dinamike izvođenja <span class="text-danger">*</span></label>
                            ...
                        </div>
                        --}}
                        <button type="submit" id="submitBtn" class="btn btn-primary" disabled>Upari na stavku plana</button>
                        <span id="uploadMsg" class="ms-2 text-muted small"></span>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title">Postojeća grupisanja (odobrena ponuda → plan)</h5>
                    @if($grupisaneStavkePlana->count())
                        <ul class="list-group list-group-flush">
                            @foreach($grupisaneStavkePlana as $p)
                                <li class="list-group-item">
                                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                                        <div class="flex-grow-1">
                                            @php
                                                $partnerFallback = $p->odobrenaPonuda?->ponuda?->poslovniPartner?->naziv
                                                    ?? $p->odobrenaPonuda?->ponuda?->naziv_ponudjaca
                                                    ?? null;
                                                $vredFallback = $p->odobrenaPonuda?->ponuda?->vrednost_radova ?? null;
                                                $grupeF = $p->odobrenaPonuda?->ponuda?->grupeRadova?->pluck('naziv')?->filter()?->values()?->all() ?? [];
                                                if (empty($grupeF) && $p->odobrenaPonuda?->ponuda?->grupaRadova) {
                                                    $grupeF = [$p->odobrenaPonuda->ponuda->grupaRadova->naziv];
                                                }
                                                $vrsteF = $p->odobrenaPonuda?->ponuda?->vrstaRadova?->pluck('naziv')?->filter()?->values()?->all() ?? [];
                                                $pozF = $p->odobrenaPonuda?->ponuda?->pozicijaRadova?->pluck('naziv')?->filter()?->values()?->all() ?? [];
                                                $katF = implode(' | ', array_filter([
                                                    !empty($grupeF) ? ('Grupa: ' . implode(', ', $grupeF)) : null,
                                                    !empty($vrsteF) ? ('Vrsta: ' . implode(', ', $vrsteF)) : null,
                                                    !empty($pozF) ? ('Pozicija: ' . implode(', ', $pozF)) : null,
                                                ]));
                                                $katPlan = implode(' / ', array_filter([
                                                    optional($p->grupaRadova)->naziv,
                                                    optional($p->vrstaRadova)->naziv,
                                                    optional($p->pozicijaRadova)->naziv,
                                                    optional($p->podpozicijaRadova)->naziv,
                                                ]));
                                                $partner = $p->odobrenaListaPonuda?->poslovniPartner?->naziv
                                                    ?? $p->odobrenaListaPonuda?->naziv_ponudjaca
                                                    ?? $partnerFallback
                                                    ?? 'N/A';
                                                $planOdobrenaDrive = $p->files?->first();
                                                $vred = $p->vrednost_radova ?? $vredFallback;
                                                $valuta = $p->valuta ?? $planOdobrenaDrive?->currency ?? null;
                                                $dinCount = $p->dinamike?->count() ?? 0;
                                            @endphp
                                            <strong>Plan #{{ $p->id }}</strong>
                                            — {{ $partner }}
                                            @if($vred) — {{ number_format($vred, 2, ',', '.') }}{{ $valuta ? (' ' . $valuta) : '' }} @endif
                                            @if($katPlan || $katF)
                                                <br><small class="text-muted">{{ $katPlan ?: $katF }}</small>
                                            @endif
                                            <br><small class="text-muted">{{ $dinCount }} stavki dinamike</small>
                                        </div>
                                        <div class="d-flex gap-1 flex-wrap">
                                            @if($p->odobrenaPonuda?->google_file_id)
                                                <a href="https://drive.google.com/file/d/{{ $p->odobrenaPonuda->google_file_id }}/view" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary">Ponuda (Drive)</a>
                                            @elseif($planOdobrenaDrive?->google_file_id)
                                                <a href="https://drive.google.com/file/d/{{ $planOdobrenaDrive->google_file_id }}/view" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary">Odobrena (plan, Drive)</a>
                                            @elseif($planOdobrenaDrive?->filename)
                                                @php
                                                    try {
                                                        $localOdobrenaUrl = \Illuminate\Support\Facades\Storage::disk('public')->url($planOdobrenaDrive->filename);
                                                    } catch (\Throwable $e) {
                                                        $localOdobrenaUrl = null;
                                                    }
                                                @endphp
                                                @if($localOdobrenaUrl)
                                                    <a href="{{ $localOdobrenaUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary">Odobrena (lokalno)</a>
                                                @endif
                                            @endif
                                            @if($p->odobrenaPonuda?->saglasnost_google_file_id)
                                                <a href="https://drive.google.com/file/d/{{ $p->odobrenaPonuda->saglasnost_google_file_id }}/view" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary">Saglasnost (Drive)</a>
                                            @endif
                                            @if($dinCount === 0)
                                                <button type="button" class="btn btn-sm btn-outline-danger btn-delete-empty-plan" data-plan-id="{{ $p->id }}">Obriši prazno</button>
                                            @endif
                                            @php
                                                $currentPfId = $planOdobrenaDrive?->id;
                                                $currentPdId = $p->odobrena_document_id;
                                            @endphp
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-primary btn-edit-pairing"
                                                data-plan-id="{{ $p->id }}"
                                                data-current-pd-id="{{ $currentPdId ?: '' }}"
                                                data-current-pf-id="{{ $currentPfId ?: '' }}"
                                            >
                                                Izmeni uparivanje
                                            </button>
                                        </div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="text-muted mb-0">Nema uparenih odobrenih ponuda. Izaberite ponudu levo i uparite sa stavkama dinamike.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Izmeni uparivanje (odobrena ponuda ↔ plan) -->
<div class="modal fade" id="editPairingModal" tabindex="-1" aria-labelledby="editPairingModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form id="editPairingForm" action="{{ route('plan.odobrena-ponuda.link', $project->id) }}" method="post" class="modal-content">
            @csrf
            <input type="hidden" name="ponuda_dokument_id" id="editHidPonudaDokumentId" value="">
            <input type="hidden" name="plan_odobrena_file_id" id="editHidPlanOdobrenaFileId" value="">
            <div class="modal-header">
                <h5 class="modal-title" id="editPairingModalLabel">Izmeni uparivanje (ponuda ↔ plan)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2" id="editPairingPlanLabel">—</p>

                <div class="mb-3">
                    <label class="form-label">Stavka plana ugovaranja <span class="text-danger">*</span></label>
                    <select name="plan_id" id="editPairingPlanSelect" class="form-select" required>
                        <option value="">— Izaberite stavku plana —</option>
                        @foreach(($planStavke ?? collect()) as $plan)
                            @php
                                $kat = implode(' / ', array_filter([
                                    $plan->grupaRadova ? trim(($plan->grupaRadova->sifra ?? '') . ' ' . ($plan->grupaRadova->naziv ?? '')) : null,
                                    $plan->vrstaRadova ? trim(($plan->vrstaRadova->sifra ?? '') . ' ' . ($plan->vrstaRadova->naziv ?? '')) : null,
                                    $plan->pozicijaRadova ? trim(($plan->pozicijaRadova->sifra ?? '') . ' ' . ($plan->pozicijaRadova->naziv ?? '')) : null,
                                    $plan->podpozicijaRadova ? trim(($plan->podpozicijaRadova->sifra ?? '') . ' ' . ($plan->podpozicijaRadova->naziv ?? '')) : null,
                                ]));
                            @endphp
                            <option value="{{ $plan->id }}">
                                {{ $plan->sifra_ugovaranja ?: ('Plan #' . $plan->id) }} — {{ $kat ?: ($plan->opis ?: 'Bez opisa') }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label">Odobrena ponuda <span class="text-danger">*</span></label>
                    <select id="editPairingDocSelect" class="form-select" required>
                        <option value="">— Izaberite dokument —</option>
                        @if($odobrenePonudeSaSaglasnoscu->count())
                            <optgroup label="Saglasnosti na ponude">
                                @foreach($odobrenePonudeSaSaglasnoscu as $doc)
                                    @php
                                        $partner = $doc->ponuda?->poslovniPartner?->naziv ?? $doc->ponuda?->naziv_ponudjaca ?? $doc->poslovni_partner_name ?? '';
                                        $vred = $doc->ponuda?->vrednost_radova;
                                    @endphp
                                    <option value="pd:{{ $doc->id }}">
                                        PD #{{ $doc->id }} — {{ $partner ?: 'Partner N/A' }}
                                        @if($vred) — {{ number_format($vred, 2, ',', '.') }} @endif
                                    </option>
                                @endforeach
                            </optgroup>
                        @endif
                        @if(isset($odobrenePonudeSaPlana) && $odobrenePonudeSaPlana->count())
                            <optgroup label="Plan podugovaranja / lokalni ili Drive upload">
                                @foreach($odobrenePonudeSaPlana as $pf)
                                    @php
                                        $pl = $pf->plan;
                                        $fLabel = !empty($pf->google_file_id)
                                            ? ('Drive — ' . ($pf->filename ?: 'fajl'))
                                            : ('Lokalno — ' . ($pf->filename ? basename(str_replace('\\', '/', $pf->filename)) : 'fajl'));
                                    @endphp
                                    <option value="pf:{{ $pf->id }}">
                                        PF #{{ $pf->id }} | Plan #{{ $pl?->id ?? '?' }} | {{ $fLabel }}
                                    </option>
                                @endforeach
                            </optgroup>
                        @endif
                    </select>
                    <p class="small text-muted mt-1 mb-0">„PD“ = ponuda iz analize; „Plan #…“ = fajl vezan za postojeću stavku plana.</p>
                </div>

                <div class="alert alert-light border mb-0">
                    Ovaj modal menja samo uparivanje <strong>odobrene ponude</strong> sa izabranom <strong>stavkom plana</strong>.
                </div>
            </div>
            <div class="modal-footer">
                <span class="text-muted small me-auto" id="editPairingMsg"></span>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                <button type="submit" class="btn btn-primary" id="editPairingSaveBtn" disabled>Sačuvaj</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function(){
    var form = document.getElementById('uploadOdobrenaForm');
    var submitBtn = document.getElementById('submitBtn');
    // Dinamika uparivanje je isključeno na ovoj strani (samo odobrena ponuda ↔ plan).
    // var countEl = document.getElementById('dinamikaCount');
    // var checkboxes = document.querySelectorAll('.dinamika-cb');
    var docSelect = document.getElementById('odobrenaDocSelect');
    var hidPd = document.getElementById('hidPonudaDokumentId');
    var hidPf = document.getElementById('hidPlanOdobrenaFileId');
    var planTarget = document.getElementById('planSelectTarget');

    function syncHiddenDocs(){
        if (!hidPd || !hidPf || !docSelect) return;
        hidPd.value = '';
        hidPf.value = '';
        var v = docSelect.value || '';
        if (v.indexOf('pd:') === 0) hidPd.value = v.slice(3);
        else if (v.indexOf('pf:') === 0) hidPf.value = v.slice(3);
    }

    function updateCount(){
        // var n = document.querySelectorAll('.dinamika-cb:checked').length;
        // if (countEl) countEl.textContent = 'Izabrano: ' + n + ' stavki' + (n < 1 ? ' (potrebna bar 1)' : '');
        var hasDoc = docSelect && docSelect.value;
        var hasPlan = planTarget && planTarget.value;
        if (submitBtn) submitBtn.disabled = !hasDoc || !hasPlan;
    }
    // checkboxes.forEach(function(cb){ cb.addEventListener('change', updateCount); });
    if (docSelect) docSelect.addEventListener('change', function(){ syncHiddenDocs(); updateCount(); });
    if (planTarget) planTarget.addEventListener('change', updateCount);
    syncHiddenDocs();
    updateCount();

    // document.getElementById('dinamikaSearch').addEventListener('input', function(){
    //     var q = this.value.trim().toLowerCase();
    //     document.querySelectorAll('.dinamika-row').forEach(function(r){
    //         var s = (r.dataset.s || '');
    //         var o = (r.dataset.o || '');
    //         var n = (r.dataset.n || '');
    //         var k = (r.dataset.k || '');
    //         r.style.display = (!q || s.indexOf(q) !== -1 || o.indexOf(q) !== -1 || n.indexOf(q) !== -1 || k.indexOf(q) !== -1) ? '' : 'none';
    //     });
    // });

    form.addEventListener('submit', function(e){
        e.preventDefault();
        syncHiddenDocs();
        if (!hidPd.value && !hidPf.value) {
            alert('Izaberite odobrenu ponudu (analiza ili fajl sa plana).');
            return;
        }
        if (!planTarget || !planTarget.value) {
            alert('Izaberite stavku plana ugovaranja.');
            return;
        }
        var fd = new FormData(form);
        var msg = document.getElementById('uploadMsg');
        if (msg) msg.textContent = 'Uparivanje...';
        if (submitBtn) submitBtn.disabled = true;
        fetch(form.action, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r){
                return r.text().then(function(t){
                    var j = null;
                    try { j = t ? JSON.parse(t) : null; } catch(e) {}
                    return { ok: r.ok, status: r.status, text: t, json: j };
                });
            })
            .then(function(res){
                if (!res.ok) {
                    var serverMsg =
                        (res.json && (res.json.error || res.json.message)) ||
                        (res.json && res.json.errors ? Object.values(res.json.errors).flat().join(' ') : null) ||
                        null;
                    throw new Error(serverMsg || ('HTTP ' + res.status));
                }
                if (msg) msg.textContent = 'Uspešno.';
                window.location.reload();
            })
            .catch(function(err){
                console.error(err);
                if (msg) msg.textContent = 'Greška: ' + (err && err.message ? err.message : 'nepoznato');
                if (submitBtn) submitBtn.disabled = false;
                syncHiddenDocs();
                updateCount();
            });
    });

    // ===== Modal: Izmeni uparivanje (ponuda ↔ plan) =====
    var pairingModalEl = document.getElementById('editPairingModal');
    var pairingForm = document.getElementById('editPairingForm');
    var pairingPlanLabel = document.getElementById('editPairingPlanLabel');
    var pairingPlanSelect = document.getElementById('editPairingPlanSelect');
    var pairingDocSelect = document.getElementById('editPairingDocSelect');
    var pairingHidPd = document.getElementById('editHidPonudaDokumentId');
    var pairingHidPf = document.getElementById('editHidPlanOdobrenaFileId');
    var pairingSaveBtn = document.getElementById('editPairingSaveBtn');
    var pairingMsg = document.getElementById('editPairingMsg');

    function pairingSyncHiddenDocs() {
        if (!pairingHidPd || !pairingHidPf || !pairingDocSelect) return;
        pairingHidPd.value = '';
        pairingHidPf.value = '';
        var v = pairingDocSelect.value || '';
        if (v.indexOf('pd:') === 0) pairingHidPd.value = v.slice(3);
        else if (v.indexOf('pf:') === 0) pairingHidPf.value = v.slice(3);
    }
    function pairingUpdateState() {
        var hasPlan = pairingPlanSelect && pairingPlanSelect.value;
        var hasDoc = pairingDocSelect && pairingDocSelect.value;
        if (pairingSaveBtn) pairingSaveBtn.disabled = !hasPlan || !hasDoc;
    }

    document.querySelectorAll('.btn-edit-pairing').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var planId = this.getAttribute('data-plan-id') || '';
            var currentPdId = this.getAttribute('data-current-pd-id') || '';
            var currentPfId = this.getAttribute('data-current-pf-id') || '';

            if (pairingPlanLabel) pairingPlanLabel.textContent = planId ? ('Plan #' + planId) : '—';
            if (pairingPlanSelect) pairingPlanSelect.value = planId;

            // prefer PD if exists, otherwise PF
            if (pairingDocSelect) {
                if (currentPdId) pairingDocSelect.value = 'pd:' + currentPdId;
                else if (currentPfId) pairingDocSelect.value = 'pf:' + currentPfId;
                else pairingDocSelect.value = '';
            }

            if (pairingMsg) pairingMsg.textContent = '';
            pairingSyncHiddenDocs();
            pairingUpdateState();

            if (pairingModalEl && window.bootstrap && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(pairingModalEl).show();
            }
        });
    });

    if (pairingDocSelect) pairingDocSelect.addEventListener('change', function() {
        pairingSyncHiddenDocs();
        pairingUpdateState();
    });
    if (pairingPlanSelect) pairingPlanSelect.addEventListener('change', pairingUpdateState);

    if (pairingForm) {
        pairingForm.addEventListener('submit', function(e) {
            e.preventDefault();
            pairingSyncHiddenDocs();
            pairingUpdateState();
            if (pairingSaveBtn) pairingSaveBtn.disabled = true;
            if (pairingMsg) pairingMsg.textContent = 'Čuvanje...';

            var fd = new FormData(pairingForm);
            fetch(pairingForm.action, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r){
                    return r.text().then(function(t){
                        var j = null;
                        try { j = t ? JSON.parse(t) : null; } catch(e) {}
                        return { ok: r.ok, status: r.status, json: j };
                    });
                })
                .then(function(res){
                    if (!res.ok) {
                        throw new Error((res.json && (res.json.error || res.json.message)) || ('HTTP ' + res.status));
                    }
                    window.location.reload();
                })
                .catch(function(err){
                    if (pairingMsg) pairingMsg.textContent = 'Greška: ' + (err && err.message ? err.message : 'nepoznato');
                    if (pairingSaveBtn) pairingSaveBtn.disabled = false;
                    pairingUpdateState();
                });
        });
    }

    // cleanup: obriši prazna grupisanja (0 stavki dinamike)
    document.querySelectorAll('.btn-delete-empty-plan').forEach(function(btn){
        btn.addEventListener('click', function(){
            var planId = this.getAttribute('data-plan-id');
            if (!planId) return;
            if (!confirm('Obrisati prazno grupisanje Plan #' + planId + '?')) return;
            var fd = new FormData();
            fd.append('_token', document.querySelector('input[name="_token"]').value);
            fd.append('plan_id', planId);
            fetch('{{ route("plan.odobrena-ponuda.delete-empty-plan", $project->id) }}', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r){ return r.json().then(function(j){ return { ok: r.ok, j: j }; }); })
                .then(function(res){ if (!res.ok) throw new Error(res.j && res.j.error ? res.j.error : 'Greška'); window.location.reload(); })
                .catch(function(err){ alert(err.message || 'Greška'); });
        });
    });

    /*
      modal: izmeni/dodaj dinamiku na postojeći plan (isključeno)
    */
});
</script>
@endpush
@endsection
