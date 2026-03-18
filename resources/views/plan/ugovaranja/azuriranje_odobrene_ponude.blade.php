@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4>Ažuriranje odobrene ponude i dinamike izvođenja — {{ $project->name }}</h4>
        <div class="d-flex gap-2">
            <a href="{{ route('dinamika.manage', $project->id) }}" class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener noreferrer">Dinamika izvođenja (dodaj stavke)</a>
            <a href="{{ route('projects.show', $project->id) }}" class="btn btn-sm btn-secondary">Nazad na projekat</a>
        </div>
    </div>
    <p class="text-muted small mb-3">
        Odobrena ponuda se bira na <strong>analiza-ponuda</strong> i mora imati uploadovanu <strong>saglasnost</strong>.
        Ovde uparujete takvu odobrenu ponudu sa stavkama iz dinamike — tim uparivanjem se kreira jedna stavka plana ugovaranja (status: <strong>u toku ugovaranja</strong>).
    </p>

    <div class="row">
        <div class="col-lg-5">
            <div class="card mb-4">
                <div class="card-body">
                    <h5 class="card-title">Upari odobrenu ponudu sa dinamikom</h5>
                    <form id="uploadOdobrenaForm" action="{{ route('plan.odobrena-ponuda.link', $project->id) }}" method="post">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label">Odobrena ponuda (sa saglasnošću) <span class="text-danger">*</span></label>
                            <select name="ponuda_dokument_id" id="ponuda_dokument_id" class="form-select" required>
                                <option value="">— Izaberite ponudu —</option>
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
                                    @endphp
                                    <option value="{{ $doc->id }}">
                                        #{{ $doc->id }} — {{ $partner ?: 'Partner N/A' }}
                                        @if($vred) — {{ number_format($vred, 2, ',', '.') }} @endif
                                        @if($kat) — {{ \Illuminate\Support\Str::limit($kat, 120) }} @endif
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Stavke iz dinamike izvođenja <span class="text-danger">*</span></label>
                            <p class="small text-muted">Obavezno izaberite bar jednu stavku. Izabrane stavke će biti grupisane pod novu stavku plana ugovaranja.</p>
                            <input type="text" id="dinamikaSearch" class="form-control form-control-sm mb-2" placeholder="Pretraži po šifri ili opisu..." />
                            <div style="max-height:320px; overflow:auto; border:1px solid #dee2e6; padding:8px; border-radius:6px;">
                                @foreach($dinamikaStavke as $ds)
                                    @php
                                        $nap = trim((string) ($ds->napomene ?? ''));
                                        $napToken = $nap !== '' ? trim(explode(',', $nap, 2)[0]) : '';
                                    @endphp
                                    <div class="form-check dinamika-row"
                                         data-s="{{ strtolower($ds->sifra_ugovaranja ?? $ds->sifra ?? '') }}"
                                         data-o="{{ strtolower($ds->opis_radova ?? '') }}"
                                         data-n="{{ strtolower($napToken) }}"
                                         data-k="{{ strtolower(implode(' / ', array_filter([
                                            $ds->grupaRadova ? ($ds->grupaRadova->sifra . ' ' . $ds->grupaRadova->naziv) : null,
                                            $ds->vrstaRadova ? ($ds->vrstaRadova->sifra . ' ' . $ds->vrstaRadova->naziv) : null,
                                            $ds->pozicijaRadova ? ($ds->pozicijaRadova->sifra . ' ' . $ds->pozicijaRadova->naziv) : null,
                                            $ds->podpozicijaRadova ? ($ds->podpozicijaRadova->sifra . ' ' . $ds->podpozicijaRadova->naziv) : null,
                                         ]))) }}">
                                        <input class="form-check-input dinamika-cb" type="checkbox" name="dinamika_ids[]" value="{{ $ds->id }}" id="d_{{ $ds->id }}">
                                        <label class="form-check-label small" for="d_{{ $ds->id }}">
                                            @php
                                                $kat = implode(' / ', array_filter([
                                                    $ds->grupaRadova ? ($ds->grupaRadova->sifra . ' ' . $ds->grupaRadova->naziv) : null,
                                                    $ds->vrstaRadova ? ($ds->vrstaRadova->sifra . ' ' . $ds->vrstaRadova->naziv) : null,
                                                    $ds->pozicijaRadova ? ($ds->pozicijaRadova->sifra . ' ' . $ds->pozicijaRadova->naziv) : null,
                                                    $ds->podpozicijaRadova ? ($ds->podpozicijaRadova->sifra . ' ' . $ds->podpozicijaRadova->naziv) : null,
                                                ]));
                                                $s = $ds->sifra ?? $ds->sifra_ugovaranja ?? ('ID ' . $ds->id);
                                                $o = \Illuminate\Support\Str::limit((string) ($ds->opis_radova ?? ''), 80);
                                            @endphp
                                            {{ $kat ?: 'Bez kategorije' }} — <strong>{{ $s }}</strong>
                                            @if($napToken)
                                                <span class="badge bg-light text-dark border ms-1">{{ \Illuminate\Support\Str::limit($napToken, 30) }}</span>
                                            @endif
                                            @if($o) — {{ $o }} @endif
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                            <p id="dinamikaCount" class="small text-muted mt-1">Izabrano: 0 stavki (potrebna bar 1)</p>
                        </div>
                        <button type="submit" id="submitBtn" class="btn btn-primary" disabled>Upari i kreiraj stavku plana</button>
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
                                                $vred = $p->vrednost_radova ?? $vredFallback;
                                                $dinCount = $p->dinamike?->count() ?? 0;
                                            @endphp
                                            <strong>Plan #{{ $p->id }}</strong>
                                            — {{ $partner }}
                                            @if($vred) — {{ number_format($vred, 2, ',', '.') }} @endif
                                            @if($katPlan || $katF)
                                                <br><small class="text-muted">{{ $katPlan ?: $katF }}</small>
                                            @endif
                                            <br><small class="text-muted">{{ $dinCount }} stavki dinamike</small>
                                        </div>
                                        <div class="d-flex gap-1">
                                            @if($p->odobrenaPonuda?->google_file_id)
                                                <a href="https://drive.google.com/file/d/{{ $p->odobrenaPonuda->google_file_id }}/view" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary">Ponuda (Drive)</a>
                                            @endif
                                            @if($p->odobrenaPonuda?->saglasnost_google_file_id)
                                                <a href="https://drive.google.com/file/d/{{ $p->odobrenaPonuda->saglasnost_google_file_id }}/view" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary">Saglasnost (Drive)</a>
                                            @endif
                                            @if($dinCount === 0)
                                                <button type="button" class="btn btn-sm btn-outline-danger btn-delete-empty-plan" data-plan-id="{{ $p->id }}">Obriši prazno</button>
                                            @endif
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-primary btn-edit-plan-dinamika"
                                                    data-plan-id="{{ $p->id }}"
                                                    data-assigned-ids="{{ $p->dinamike?->pluck('id')->implode(',') }}">
                                                Izmeni / Dodaj stavke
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

<!-- Modal: Izmeni / dodaj stavke dinamike za postojeći plan -->
<div class="modal fade" id="editPlanDinamikaModal" tabindex="-1" aria-labelledby="editPlanDinamikaModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="editPlanDinamikaModalLabel">Izmeni / dodaj stavke dinamike</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2" id="editPlanDinamikaPlanLabel">—</p>
                <input type="hidden" id="editPlanId" value="">
                <div class="mb-2">
                    <input type="text" id="editPlanDinamikaSearch" class="form-control form-control-sm" placeholder="Pretraži (kategorija/šifra/opis/napomena)..." />
                </div>
                <div style="max-height:360px; overflow:auto; border:1px solid #dee2e6; padding:8px; border-radius:6px;">
                    @foreach($dinamikaStavke as $ds)
                        @php
                            $nap = trim((string) ($ds->napomene ?? ''));
                            $napToken = $nap !== '' ? trim(explode(',', $nap, 2)[0]) : '';
                            $kat = implode(' / ', array_filter([
                                $ds->grupaRadova ? ($ds->grupaRadova->sifra . ' ' . $ds->grupaRadova->naziv) : null,
                                $ds->vrstaRadova ? ($ds->vrstaRadova->sifra . ' ' . $ds->vrstaRadova->naziv) : null,
                                $ds->pozicijaRadova ? ($ds->pozicijaRadova->sifra . ' ' . $ds->pozicijaRadova->naziv) : null,
                                $ds->podpozicijaRadova ? ($ds->podpozicijaRadova->sifra . ' ' . $ds->podpozicijaRadova->naziv) : null,
                            ]));
                            $s = $ds->sifra ?? $ds->sifra_ugovaranja ?? ('ID ' . $ds->id);
                            $o = \Illuminate\Support\Str::limit((string) ($ds->opis_radova ?? ''), 80);
                        @endphp
                        <div class="form-check edit-plan-dinamika-row"
                             data-s="{{ strtolower($ds->sifra_ugovaranja ?? $ds->sifra ?? '') }}"
                             data-o="{{ strtolower($ds->opis_radova ?? '') }}"
                             data-n="{{ strtolower($napToken) }}"
                             data-k="{{ strtolower($kat) }}">
                            <input class="form-check-input edit-plan-dinamika-cb" type="checkbox" value="{{ $ds->id }}" id="epd_{{ $ds->id }}">
                            <label class="form-check-label small" for="epd_{{ $ds->id }}">
                                {{ $kat ?: 'Bez kategorije' }} — <strong>{{ $s }}</strong>
                                @if($napToken)
                                    <span class="badge bg-light text-dark border ms-1">{{ \Illuminate\Support\Str::limit($napToken, 30) }}</span>
                                @endif
                                @if($o) — {{ $o }} @endif
                            </label>
                        </div>
                    @endforeach
                </div>
                <p class="small text-muted mt-2" id="editPlanDinamikaCount">Izabrano: 0 stavki</p>
                <p class="small text-muted mb-0">Napomena: već dodeljene stavke su čekirane i zaključane; ovde dodajete nove.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                <button type="button" class="btn btn-primary" id="editPlanDinamikaSaveBtn" disabled>Sačuvaj</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function(){
    var form = document.getElementById('uploadOdobrenaForm');
    var submitBtn = document.getElementById('submitBtn');
    var countEl = document.getElementById('dinamikaCount');
    var checkboxes = document.querySelectorAll('.dinamika-cb');

    function updateCount(){
        var n = document.querySelectorAll('.dinamika-cb:checked').length;
        if (countEl) countEl.textContent = 'Izabrano: ' + n + ' stavki' + (n < 1 ? ' (potrebna bar 1)' : '');
        if (submitBtn) submitBtn.disabled = n < 1;
    }
    checkboxes.forEach(function(cb){ cb.addEventListener('change', updateCount); });
    updateCount();

    document.getElementById('dinamikaSearch').addEventListener('input', function(){
        var q = this.value.trim().toLowerCase();
        document.querySelectorAll('.dinamika-row').forEach(function(r){
            var s = (r.dataset.s || '');
            var o = (r.dataset.o || '');
            var n = (r.dataset.n || '');
            var k = (r.dataset.k || '');
            r.style.display = (!q || s.indexOf(q) !== -1 || o.indexOf(q) !== -1 || n.indexOf(q) !== -1 || k.indexOf(q) !== -1) ? '' : 'none';
        });
    });

    form.addEventListener('submit', function(e){
        e.preventDefault();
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
                updateCount();
            });
    });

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

    // modal: izmeni/dodaj dinamiku na postojeći plan (pre-check postojeće)
    var editModalEl = document.getElementById('editPlanDinamikaModal');
    var editPlanIdEl = document.getElementById('editPlanId');
    var editPlanLabelEl = document.getElementById('editPlanDinamikaPlanLabel');
    var editSearchEl = document.getElementById('editPlanDinamikaSearch');
    var editCountEl = document.getElementById('editPlanDinamikaCount');
    var editSaveBtn = document.getElementById('editPlanDinamikaSaveBtn');

    function updateEditCount(){
        var n = document.querySelectorAll('.edit-plan-dinamika-cb:checked').length;
        if (editCountEl) editCountEl.textContent = 'Izabrano: ' + n + ' stavki';
        if (editSaveBtn) editSaveBtn.disabled = n < 1 || !editPlanIdEl.value;
    }

    document.querySelectorAll('.btn-edit-plan-dinamika').forEach(function(btn){
        btn.addEventListener('click', function(){
            var planId = this.getAttribute('data-plan-id');
            var assigned = (this.getAttribute('data-assigned-ids') || '').split(',').filter(Boolean);
            editPlanIdEl.value = planId || '';
            if (editPlanLabelEl) editPlanLabelEl.textContent = 'Plan #' + planId;

            document.querySelectorAll('.edit-plan-dinamika-cb').forEach(function(cb){
                cb.disabled = false;
                cb.checked = false;
                if (assigned.indexOf(String(cb.value)) !== -1) {
                    cb.checked = true;
                    cb.disabled = true; // već dodeljeno - samo dodajemo nove
                }
            });

            document.querySelectorAll('.edit-plan-dinamika-row').forEach(function(r){ r.style.display = ''; });
            if (editSearchEl) editSearchEl.value = '';
            updateEditCount();

            if (editModalEl && window.bootstrap && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(editModalEl).show();
            }
        });
    });

    document.querySelectorAll('.edit-plan-dinamika-cb').forEach(function(cb){
        cb.addEventListener('change', updateEditCount);
    });

    if (editSearchEl) {
        editSearchEl.addEventListener('input', function(){
            var q = this.value.trim().toLowerCase();
            document.querySelectorAll('.edit-plan-dinamika-row').forEach(function(r){
                var s = (r.dataset.s || '');
                var o = (r.dataset.o || '');
                var n = (r.dataset.n || '');
                var k = (r.dataset.k || '');
                r.style.display = (!q || s.indexOf(q) !== -1 || o.indexOf(q) !== -1 || n.indexOf(q) !== -1 || k.indexOf(q) !== -1) ? '' : 'none';
            });
        });
    }

    if (editSaveBtn) {
        editSaveBtn.addEventListener('click', function(){
            var planId = editPlanIdEl.value;
            if (!planId) return;
            var checked = Array.from(document.querySelectorAll('.edit-plan-dinamika-cb:checked')).map(function(c){ return c.value; });
            if (checked.length < 1) { alert('Izaberite bar jednu stavku dinamike.'); return; }
            var fd = new FormData();
            fd.append('_token', document.querySelector('input[name="_token"]').value);
            fd.append('plan_id', planId);
            checked.forEach(function(i){ fd.append('dinamika_ids[]', i); });
            editSaveBtn.disabled = true;
            fetch('{{ route("plan.odobrena-ponuda.assign-dinamika", $project->id) }}', { method: 'POST', body: fd, credentials: 'same-origin' })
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
                    alert(err.message || 'Greška');
                    editSaveBtn.disabled = false;
                    updateEditCount();
                });
        });
    }
});
</script>
@endpush
@endsection
