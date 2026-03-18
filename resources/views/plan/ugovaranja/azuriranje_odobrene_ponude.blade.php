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
                                    @endphp
                                    <option value="{{ $doc->id }}">
                                        #{{ $doc->id }} — {{ $partner ?: 'Partner N/A' }}
                                        @if($vred) — {{ number_format($vred, 2, ',', '.') }} @endif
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
                                    <div class="form-check dinamika-row" data-s="{{ strtolower($ds->sifra_ugovaranja ?? $ds->sifra ?? '') }}" data-o="{{ strtolower($ds->opis_radova ?? '') }}">
                                        <input class="form-check-input dinamika-cb" type="checkbox" name="dinamika_ids[]" value="{{ $ds->id }}" id="d_{{ $ds->id }}">
                                        <label class="form-check-label small" for="d_{{ $ds->id }}">{{ $ds->sifra_ugovaranja ?? $ds->sifra ?? '-' }} — {{ Str::limit($ds->opis_radova, 80) }}</label>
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
                                            <strong>Plan #{{ $p->id }}</strong>
                                            — {{ $p->odobrenaListaPonuda?->poslovniPartner?->naziv ?? $p->odobrenaListaPonuda?->naziv_ponudjaca ?? 'N/A' }}
                                            @if($p->vrednost_radova) — {{ number_format($p->vrednost_radova, 2, ',', '.') }} @endif
                                            <br><small class="text-muted">{{ $p->dinamike?->count() ?? 0 }} stavki dinamike</small>
                                        </div>
                                        <div class="d-flex gap-1">
                                            @if($p->odobrenaPonuda?->google_file_id)
                                                <a href="https://drive.google.com/file/d/{{ $p->odobrenaPonuda->google_file_id }}/view" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary">Ponuda (Drive)</a>
                                            @endif
                                            @if($p->odobrenaPonuda?->saglasnost_google_file_id)
                                                <a href="https://drive.google.com/file/d/{{ $p->odobrenaPonuda->saglasnost_google_file_id }}/view" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary">Saglasnost (Drive)</a>
                                            @endif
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
        if (msg) msg.textContent = 'Uparivanje...';
        if (submitBtn) submitBtn.disabled = true;
        fetch(form.action, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r){ if (!r.ok) throw new Error('Upload failed'); return r; })
            .then(function(){ if (msg) msg.textContent = 'Uspešno.'; window.location.reload(); })
            .catch(function(err){ console.error(err); if (msg) msg.textContent = 'Greška.'; if (submitBtn) submitBtn.disabled = false; updateCount(); });
    });
});
</script>
@endpush
@endsection
