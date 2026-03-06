@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4>Ažuriranje ugovaranja — {{ $project->name }}</h4>
        <a href="{{ route('projects.show', $project->id) }}" class="btn btn-sm btn-secondary">Nazad na projekat</a>
    </div>

    <div class="row">
        <div class="col-md-5">
            <div class="card mb-3">
                <div class="card-body">
                    <h5 class="card-title">Upload ugovora / aneksa</h5>
                    <form id="uploadForm" enctype="multipart/form-data">
                        @csrf
                        <div class="mb-2">
                            <label class="form-label">Tip dokumenta</label>
                            <select name="type" class="form-select">
                                <option value="ugovor">Ugovor</option>
                                <option value="anex">Aneks</option>
                                <option value="other">Ostalo</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Kooperant / Dobavljač (opciono)</label>
                            <input name="supplier_id" class="form-control" placeholder="ID kooperanta" />
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Datoteka</label>
                            <input type="file" name="file" class="form-control" required />
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" id="uploadBtn" class="btn btn-primary">Upload</button>
                            <span id="uploadMsg" class="text-muted align-self-center"></span>
                        </div>
                    </form>

                    @if($documents->count())
                    <hr />
                    <h6>Postojeći dokumenti</h6>
                    <ul class="list-group list-group-flush">
                        @foreach($documents as $d)
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <div>
                                <strong>{{ $d->type }}</strong> — {{ $d->original_name }}<br>
                                <small class="text-muted">{{ $d->created_at->format('d.m.Y H:i') }}</small>
                            </div>
                            <div class="d-flex gap-2">
                                <a href="{{ Storage::disk($d->storage_disk)->url($d->path) }}" target="_blank" class="btn btn-sm btn-outline-secondary">Pogledaj</a>
                                <button class="btn btn-sm btn-outline-primary btn-select-doc" data-id="{{ $d->id }}">Izaberi za tagovanje</button>
                            </div>
                        </li>
                        @endforeach
                    </ul>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-md-7">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title">Pretraži i taguj Dinamika pozicije</h5>
                    <div class="mb-2">
                        <input id="dinamikaSearch" class="form-control" placeholder="Pretraži po opisu, šifri..." />
                    </div>
                    <div style="max-height:480px; overflow:auto; border:1px solid #eee; padding:8px;">
                        <div id="dinamikaList">
                            @foreach($dinamikaStavke as $ds)
                            <div class="form-check dinamika-row" data-s="{{ strtolower($ds->sifra_ugovaranja ?? '') }}" data-o="{{ strtolower($ds->opis_radova ?? '') }}">
                                <input class="form-check-input dinamika-checkbox" type="checkbox" value="{{ $ds->id }}" id="ds_{{ $ds->id }}">
                                <label class="form-check-label" for="ds_{{ $ds->id }}">
                                    <strong>{{ $ds->sifra_ugovaranja ?? '-' }}</strong> — {{ Str::limit($ds->opis_radova, 120) }}
                                </label>
                            </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="mt-3 d-flex gap-2">
                        <button id="tagSelectedBtn" class="btn btn-success">Sačuvaj tagove za izabrani dokument</button>
                        <span id="tagMsg" class="align-self-center text-muted"></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function(){
    let selectedDocId = null;
    document.querySelectorAll('.btn-select-doc').forEach(function(b){
        b.addEventListener('click', function(){
            selectedDocId = this.dataset.id;
            document.querySelectorAll('.btn-select-doc').forEach(x=>x.classList.remove('btn-primary'));
            this.classList.add('btn-primary');
            document.getElementById('uploadMsg').textContent = 'Izabran dokument za tagovanje: ' + selectedDocId;
        });
    });

    document.getElementById('dinamikaSearch').addEventListener('input', function(){
        const q = this.value.trim().toLowerCase();
        document.querySelectorAll('.dinamika-row').forEach(function(r){
            const s = r.dataset.s || '';
            const o = r.dataset.o || '';
            if (!q || s.indexOf(q) !== -1 || o.indexOf(q) !== -1) r.style.display = '';
            else r.style.display = 'none';
        });
    });

    document.getElementById('uploadBtn').addEventListener('click', async function(){
        const form = document.getElementById('uploadForm');
        const fd = new FormData(form);
        fd.append('_ajax','1');
        try {
            document.getElementById('uploadMsg').textContent = 'Uploading...';
            const res = await fetch('{{ route('plan.podugovaranja.upload', [$project->id]) }}', { method: 'POST', body: fd, credentials: 'same-origin' });
            if (!res.ok) throw new Error('Upload failed');
            const j = await res.json();
            document.getElementById('uploadMsg').textContent = 'Upload uspešan';
            // mark as selected for tagging
            selectedDocId = j.document_id;
        } catch (e) {
            console.error(e);
            document.getElementById('uploadMsg').textContent = 'Greška pri uploadu';
        }
    });

    document.getElementById('tagSelectedBtn').addEventListener('click', async function(){
        if (!selectedDocId) { alert('Izaberite dokument ili upload-ujte novi'); return; }
        const checked = Array.from(document.querySelectorAll('.dinamika-checkbox:checked')).map(c=>c.value);
        const fd = new FormData(); fd.append('_token', document.querySelector('meta[name="csrf-token"]').getAttribute('content'));
        fd.append('document_id', selectedDocId);
        checked.forEach(i=>fd.append('dinamika_ids[]', i));
        try {
            document.getElementById('tagMsg').textContent = 'Čuvanje...';
            const res = await fetch('{{ route('plan.podugovaranja.tag', [$project->id]) }}', { method: 'POST', body: fd, credentials: 'same-origin' });
            if (!res.ok) throw new Error('Tag save failed');
            document.getElementById('tagMsg').textContent = 'Tagovi sačuvani';
            setTimeout(()=>location.reload(), 800);
        } catch (e) {
            console.error(e);
            document.getElementById('tagMsg').textContent = 'Greška pri čuvanju tagova';
        }
    });
});
</script>
@endpush

@endsection
