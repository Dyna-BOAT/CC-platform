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
    <p class="text-muted small mb-3">Pri uploadu odobrene ponude obavezno izaberite stavku plana ugovaranja i bar jednu stavku iz dinamike izvođenja. Ako vam nedostaju stavke u dinamici, otvorite <strong>Dinamika izvođenja</strong> i dodajte ih.</p>

    <div class="row">
        <div class="col-lg-5">
            <div class="card mb-4">
                <div class="card-body">
                    <h5 class="card-title">Upload odobrene ponude</h5>
                    <form id="uploadOdobrenaForm" enctype="multipart/form-data" action="{{ route('plan.odobrena-ponuda.upload', $project->id) }}" method="post">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label">Stavka plana ugovaranja <span class="text-danger">*</span></label>
                            <select name="plan_id" id="plan_id" class="form-select" required>
                                <option value="">— Izaberite stavku plana —</option>
                                @foreach($planStavke as $ps)
                                    <option value="{{ $ps->id }}">{{ $ps->sifra_ugovaranja ?? $ps->id }} — {{ optional($ps->grupaRadova)->naziv ?? optional($ps->grupaRadova)->sifra ?? 'Plan #' . $ps->id }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Datoteka odobrene ponude <span class="text-danger">*</span></label>
                            <input type="file" name="file" class="form-control" required accept=".pdf,.doc,.docx,.xls,.xlsx,image/*" />
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Stavke iz dinamike izvođenja <span class="text-danger">*</span></label>
                            <p class="small text-muted">Obavezno izaberite bar jednu stavku. One će biti povezane sa ovom odobrenom ponudom i stavkom plana.</p>
                            <input type="text" id="dinamikaSearch" class="form-control form-control-sm mb-2" placeholder="Pretraži po šifri ili opisu..." />
                            <div style="max-height:320px; overflow:auto; border:1px solid #dee2e6; padding:8px; border-radius:6px;">
                                @foreach($dinamikaStavke as $ds)
                                    <div class="form-check dinamika-row" data-s="{{ strtolower($ds->sifra_ugovaranja ?? $ds->sifra ?? '') }}" data-o="{{ strtolower($ds->opis_radova ?? '') }}">
                                        <input class="form-check-input dinamika-cb" type="checkbox" name="dinamika_ids[]" value="{{ $ds->id }}" id="d_{{ $ds->id }}">
                                        <label class="form-check-label small" for="d_{{ $ds->id }}">{{ $ds->sifra_ugovaranja ?? $ds->sifra ?? '-' }} — {{ Str::limit($ds->opis_radova, 80) }}</label>
                                    </div>
                                @endforeach
                            </div>
                            <p id="dinamikaCount" class="small text-muted mt-1">Izabrano: 0 stavki (potrebna bar 1)</p>
                        </div>
                        <button type="submit" id="submitBtn" class="btn btn-primary" disabled>Upload i poveži sa dinamikom</button>
                        <span id="uploadMsg" class="ms-2 text-muted small"></span>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title">Postojeće odobrene ponude</h5>
                    @if($odobrenaFiles->count())
                        <ul class="list-group list-group-flush">
                            @foreach($odobrenaFiles as $of)
                                <li class="list-group-item">
                                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                                        <div class="flex-grow-1">
                                            <strong>{{ optional($of->plan)->sifra_ugovaranja ?? 'Plan #'.$of->plan_ugovaranja_id }}</strong>
                                            — {{ $of->filename ? basename($of->filename) : 'Dokument' }}
                                            @if(isset($linkedDinamikaDetailsByFile[$of->id]) && $linkedDinamikaDetailsByFile[$of->id]->count())
                                                <br><small class="text-muted">{{ $linkedDinamikaDetailsByFile[$of->id]->count() }} stavki dinamike</small>
                                            @else
                                                <br><small class="text-warning">Nema povezanih stavki — dodajte izborom ispod.</small>
                                            @endif
                                        </div>
                                        <div class="d-flex gap-1">
                                            <button type="button" class="btn btn-sm btn-outline-primary btn-edit-odobrena" data-file-id="{{ $of->id }}" data-linked-ids="{{ isset($linkedDinamikaByFile[$of->id]) ? implode(',', $linkedDinamikaByFile[$of->id]) : '' }}" data-label="{{ optional($of->plan)->sifra_ugovaranja ?? 'Plan #'.$of->plan_ugovaranja_id }} — {{ basename($of->filename ?? '') }}">Izmeni / Dodaj stavke</button>
                                            @if($of->google_file_id)
                                                <a href="https://drive.google.com/file/d/{{ $of->google_file_id }}/view" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary" title="Otvori na Google Drive">Pogledaj (Drive)</a>
                                            @elseif($of->filename && Storage::disk('public')->exists($of->filename))
                                                <a href="{{ Storage::disk('public')->url($of->filename) }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary">Pogledaj</a>
                                            @endif
                                        </div>
                                    </div>
                                    @if(isset($linkedDinamikaDetailsByFile[$of->id]) && $linkedDinamikaDetailsByFile[$of->id]->count())
                                        <ul class="small text-muted mt-2 mb-0 ps-3">
                                            @foreach($linkedDinamikaDetailsByFile[$of->id] as $ds)
                                                <li>{{ $ds->sifra_ugovaranja ?? $ds->sifra ?? '-' }} — {{ Str::limit($ds->opis_radova, 60) }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="text-muted mb-0">Nema uploadovanih odobrenih ponuda. Koristite formu levo da dodate prvu.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Izmeni / dodaj stavke dinamike za odobrenu ponudu -->
<div class="modal fade" id="editOdobrenaLinksModal" tabindex="-1" aria-labelledby="editOdobrenaLinksModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="editOdobrenaLinksModalLabel">Izmeni veze sa stavkama dinamike</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted" id="editModalDocLabel">—</p>
                <input type="hidden" name="odobrena_file_id" id="editOdobrenaFileId" value="">
                <div class="mb-2">
                    <input type="text" id="editDinamikaSearch" class="form-control form-control-sm" placeholder="Pretraži stavke dinamike..." />
                </div>
                <div style="max-height:320px; overflow:auto; border:1px solid #dee2e6; padding:8px; border-radius:6px;">
                    <div id="editDinamikaList">
                        @foreach($dinamikaStavke as $ds)
                            <div class="form-check edit-dinamika-row" data-s="{{ strtolower($ds->sifra_ugovaranja ?? $ds->sifra ?? '') }}" data-o="{{ strtolower($ds->opis_radova ?? '') }}">
                                <input class="form-check-input edit-dinamika-cb" type="checkbox" value="{{ $ds->id }}" id="edit_d_{{ $ds->id }}">
                                <label class="form-check-label small" for="edit_d_{{ $ds->id }}">{{ $ds->sifra_ugovaranja ?? $ds->sifra ?? '-' }} — {{ Str::limit($ds->opis_radova, 70) }}</label>
                            </div>
                        @endforeach
                    </div>
                </div>
                <p id="editDinamikaCount" class="small text-muted mt-1">Izabrano: 0 stavki (potrebna bar 1)</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                <button type="button" id="editOdobrenaSaveBtn" class="btn btn-primary" disabled>Sačuvaj veze</button>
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
            var s = (r.dataset.s || ''); var o = (r.dataset.o || '');
            r.style.display = (!q || s.indexOf(q) !== -1 || o.indexOf(q) !== -1) ? '' : 'none';
        });
    });

    form.addEventListener('submit', function(e){
        e.preventDefault();
        var fd = new FormData(form);
        var msg = document.getElementById('uploadMsg');
        if (msg) msg.textContent = 'Upload...';
        if (submitBtn) submitBtn.disabled = true;
        fetch(form.action, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r){ if (!r.ok) throw new Error('Upload failed'); return r; })
            .then(function(){ if (msg) msg.textContent = 'Uspešno.'; window.location.reload(); })
            .catch(function(err){ console.error(err); if (msg) msg.textContent = 'Greška.'; if (submitBtn) submitBtn.disabled = false; updateCount(); });
    });

    // Modal: Izmeni / dodaj stavke za postojeću odobrenu ponudu
    var editModal = document.getElementById('editOdobrenaLinksModal');
    var editModalLabel = document.getElementById('editModalDocLabel');
    var editFileIdInput = document.getElementById('editOdobrenaFileId');
    var editCountEl = document.getElementById('editDinamikaCount');
    var editSaveBtn = document.getElementById('editOdobrenaSaveBtn');
    var updateUrl = '{{ route("plan.odobrena-ponuda.update-links", $project->id) }}';
    var csrfToken = document.querySelector('input[name="_token"]') ? document.querySelector('input[name="_token"]').value : '';

    function updateEditCount(){
        if (!editCountEl || !editSaveBtn) return;
        var n = document.querySelectorAll('.edit-dinamika-cb:checked').length;
        editCountEl.textContent = 'Izabrano: ' + n + ' stavki' + (n < 1 ? ' (potrebna bar 1)' : '');
        editSaveBtn.disabled = n < 1;
        var analizaEdit = document.getElementById('editKategorijeAnaliza');
        if (analizaEdit && n > 0) {
            var sifre = [];
            document.querySelectorAll('.edit-dinamika-cb:checked').forEach(function(cb){
                var row = cb.closest('.edit-dinamika-row');
                if (row) { var s = (row.getAttribute('data-sifra-ugovaranja') || '').trim(); if (s) sifre.push(s); }
            });
            var u = sifre.filter(function(s,i,a){ return a.indexOf(s) === i; });
            analizaEdit.textContent = 'Kategorije u izboru: ' + (u.join(', ') || '—');
            analizaEdit.style.display = 'block';
        } else if (analizaEdit) { analizaEdit.style.display = 'none'; }
    }
    document.querySelectorAll('.edit-dinamika-cb').forEach(function(cb){ cb.addEventListener('change', updateEditCount); });

    document.querySelectorAll('.btn-edit-odobrena').forEach(function(btn){
        btn.addEventListener('click', function(){
            var fileId = this.getAttribute('data-file-id');
            var linkedIds = (this.getAttribute('data-linked-ids') || '').split(',').filter(Boolean);
            var label = this.getAttribute('data-label') || 'Dokument';
            editFileIdInput.value = fileId;
            editModalLabel.textContent = label;
            document.querySelectorAll('.edit-dinamika-cb').forEach(function(cb){
                cb.checked = linkedIds.indexOf(String(cb.value)) !== -1;
            });
            document.querySelectorAll('.edit-dinamika-row').forEach(function(r){ r.style.display = ''; });
            if (document.getElementById('editDinamikaSearch')) document.getElementById('editDinamikaSearch').value = '';
            updateEditCount();
            if (editModal && window.bootstrap && bootstrap.Modal) new bootstrap.Modal(editModal).show();
        });
    });

    document.getElementById('editDinamikaSearch').addEventListener('input', function(){
        var q = this.value.trim().toLowerCase();
        document.querySelectorAll('.edit-dinamika-row').forEach(function(r){
            var s = (r.dataset.s || ''); var o = (r.dataset.o || '');
            r.style.display = (!q || s.indexOf(q) !== -1 || o.indexOf(q) !== -1) ? '' : 'none';
        });
    });

    editSaveBtn.addEventListener('click', function(){
        var fileId = editFileIdInput.value;
        if (!fileId) return;
        var checked = Array.from(document.querySelectorAll('.edit-dinamika-cb:checked')).map(function(c){ return c.value; });
        if (checked.length < 1) { alert('Izaberite bar jednu stavku dinamike.'); return; }
        var fd = new FormData();
        fd.append('_token', csrfToken);
        fd.append('odobrena_file_id', fileId);
        checked.forEach(function(i){ fd.append('dinamika_ids[]', i); });
        editSaveBtn.disabled = true;
        fetch(updateUrl, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function(r){ if (!r.ok) throw new Error('Save failed'); return r.json(); })
            .then(function(){ window.location.reload(); })
            .catch(function(err){ console.error(err); editSaveBtn.disabled = false; updateEditCount(); alert('Greška pri čuvanju.'); });
    });
});
</script>
@endpush
@endsection
