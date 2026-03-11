@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">

    <!-- Filter Forma -->
    <div class="card">
        <div class="p-2">
            <form method="GET" action="{{ route('analiza.ponuda', $tender->id) }}" class="row g-3">
                <div class="col-md-10">
                    <label for="grupa" class="form-label">Filtriraj po grupi radova</label>
                    <select name="grupa" id="grupa" class="form-select">
                        <option value="">Sve grupe</option>
                        <option value="null" {{ request('grupa') == 'null' ? 'selected' : '' }}>Nema kategorije</option>
                        @foreach($grupeRadova as $grupa)
                        <option value="{{ $grupa->id }}" {{ request('grupa') == $grupa->id ? 'selected' : '' }}>{{ $grupa->sifra }} - {{ $grupa->naziv }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" class="col-md-12 btn btn-outline-dark">Filtriraj</button>
                </div>
            </form>
        </div>
    </div>

    @if($ponude->isEmpty())
    <div class="alert alert-info">
        Nema ponuda za izabranu grupu radova.
    </div>
    @else
    <!-- GRUPISANE PONUDE PO GRUPAMA RADOVA -->
    @foreach($ponude->groupBy('grupa_radova_id') as $grupaId => $grupaPonude)
    @php
    $grupa = $grupaId ? $grupeRadova->firstWhere('id', $grupaId) : null;
    $grupaAnaliza = isset($analizaFiles[$grupaId]) ? $analizaFiles[$grupaId] : collect();
    $planItem = $grupaId ? $planItems->firstWhere('grupa_radova_id', $grupaId) : null;
    $currentOdobrena = $planItem ? $planItem->odobrena_document_id : null;
    @endphp

    <div class="card mb-4 shadow-sm">
        <div class="card-header bg-dark text-white">
            <strong>
                @if($grupa)
                {{ $grupa->sifra }} - {{ $grupa->naziv }} - {{ $grupa->vrsta}}
                @else
                ❗ Nema kategorije
                @endif
                — Analiza i odobrenje Ponude
            </strong>
        </div>

        <div class="card-body p-0">
            <!-- Forma za submit odobrenih fajlova -->
            @if($grupaId)
            <form method="POST" action="{{ route('link.analiza.ponuda', [$tender->id, $grupaId]) }}">
            @else
            <form method="POST" action="#">
            @endif
                @csrf
                <table class="table table-bordered m-0">
                    <thead class="table-secondary">
                        <tr>
                            <th>Ponudjač</th>
                            <th>Datum</th>
                            <th>Fajlovi — levo: uračunato u izlaznu ponudu; desno: odobrena ponuda (saglasnost)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($grupaPonude as $ponuda)
                        <tr>
                            <td>{{ $ponuda->poslovniPartner?->naziv ?: $ponuda->naziv_ponudjaca ?: $ponuda->poslovni_partner_name ?: '-' }}</td>
                            <td>{{ $ponuda->created_at->format('d.m.Y') }}</td>
                            <td>
                                @if($ponuda->documents->count())
                                <ul class="list-unstyled m-0 p-0">
                                    @foreach($ponuda->documents as $doc)
                                    <li class="d-flex justify-content-between align-items-center mb-1 {{ $ponuda->analizaFiles->isNotEmpty() ? 'analyzed' : '' }} {{ $ponuda->finalna === 'yes' ? 'approved' : '' }}">
                                        <div class="d-flex align-items-center gap-2 flex-wrap">
                                            <!-- Checkbox: uračunato u izlaznu ponudu -->
                                            <input type="checkbox" class="form-check-input uracunato-checkbox"
                                                name="uracunato_documents[]" value="{{ $doc->id }}"
                                                {{ $doc->uracunato_u_izlaznu_ponudu ? 'checked' : '' }}
                                                id="uracunato_{{ $doc->id }}">
                                            <label class="form-check-label small text-muted mb-0 me-2" for="uracunato_{{ $doc->id }}">Uračunato</label>

                                            <!-- Naziv fajla sa linkom -->
                                            <a href="https://drive.google.com/file/d/{{ $doc->google_file_id }}/view" target="_blank">
                                                {{ $doc->filename }}
                                            </a>
                                            @if($doc->approved)
                                            <span class="badge bg-success">Odobrena</span>
                                            @endif
                                        </div>

                                        <div class="d-flex align-items-center gap-2">
                                            <!-- Radio: odobrena ponuda (za nju se vezuje saglasnost) -->
                                            <input type="radio" class="form-check-input odobrena-checkbox"
                                                name="odobrena_document" value="{{ $doc->id }}"
                                                {{ $currentOdobrena == $doc->id ? 'checked' : '' }}
                                                id="odobrena_{{ $doc->id }}">
                                            <label class="form-check-label small mb-0" for="odobrena_{{ $doc->id }}">Odobrena</label>
                                            @if($doc->saglasnost_google_file_id)
                                            <a href="https://drive.google.com/file/d/{{ $doc->saglasnost_google_file_id }}/view" target="_blank" class="btn btn-sm btn-outline-success">Saglasnost</a>
                                            @else
                                            <button type="button" class="btn btn-sm btn-outline-secondary btn-upload-saglasnost" data-doc-id="{{ $doc->id }}" data-doc-filename="{{ $doc->filename }}">Upload saglasnosti</button>
                                            @endif
                                        </div>
                                    </li>
                                    @endforeach
                                </ul>
                                @else
                                <span class="text-muted">Nema fajlova</span>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>


                <!-- <div class="mt-3">
                        <label>
                            <input type="radio" name="odobrena_document" value="0" {{ !$currentOdobrena ? 'checked' : '' }}>
                            Ne odobri nijednu ponudu
                        </label>
                    </div> -->

                <table class="table table-borderless mt-3">
                    <tr>
                        <td>
                            @if($grupaId)
                            <button type="button" class="btn btn-sm btn-outline-dark" data-bs-toggle="modal" data-bs-target="#uploadAnalizaModal{{ $grupaId }}">
                                Upload analiza
                            </button>
                            @else
                            <span class="text-muted">Upload analiza nedostupan (nema kategorije)</span>
                            @endif
                        </td>
                        @if($grupaAnaliza->isNotEmpty())
                        <td class="text-center">
                            <strong>Analiza:</strong><br />
                            <ul class="list-unstyled d-inline-block text-start">
                                @foreach($grupaAnaliza as $analiza)
                                <li>
                                    <a href="https://drive.google.com/file/d/{{ $analiza->google_file_id }}/view" target="_blank">
                                        {{ $analiza->filename }}
                                    </a>
                                </li>
                                @endforeach
                            </ul>
                        </td>
                        @else
                        <td></td>
                        @endif
                        <td class="text-end">
                            <button type="submit" class="btn btn-sm btn-success">
                                Sačuvaj odobrenu ponudu
                            </button>
                        </td>
                    </tr>
                </table>
            </form>
        </div>
    </div>

    <!-- Modal za upload analiza za ovu grupu -->
    @if($grupaId)
    <div class="modal fade" id="uploadAnalizaModal{{ $grupaId }}" tabindex="-1" aria-labelledby="uploadAnalizaLabel{{ $grupaId }}" aria-hidden="true">
        <div class="modal-dialog">
            <form action="{{ route('analiza.upload', [$tender->id, $grupaId]) }}" method="POST" enctype="multipart/form-data" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="uploadAnalizaLabel{{ $grupaId }}">Upload analiza fajlova</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Izaberi fajlove</label>
                        <input type="file" name="analiza_files[]" multiple class="form-control">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-success btn-sm">Upload</button>
                    <button type="button" class="btn btn-outline-dark btn-sm" data-bs-dismiss="modal">Otkaži</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Modal: Upload saglasnosti za odabrani dokument -->
    <div class="modal fade" id="uploadSaglasnostModal" tabindex="-1" aria-labelledby="uploadSaglasnostLabel" aria-hidden="true">
        <div class="modal-dialog">
            <form id="formUploadSaglasnost" action="" method="POST" enctype="multipart/form-data" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="uploadSaglasnostLabel">Upload saglasnosti</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-2" id="saglasnostDocLabel">—</p>
                    <div class="mb-3">
                        <label class="form-label">Fajl saglasnosti</label>
                        <input type="file" name="saglasnost_file" class="form-control" required accept=".pdf,.doc,.docx,.xls,.xlsx,image/*">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                    <button type="submit" class="btn btn-success">Upload</button>
                </div>
            </form>
        </div>
    </div>
    @endif
    @endforeach
    @endif

</div>

<style>
    td, th { vertical-align: middle; }
    .uracunato-checkbox, .odobrena-checkbox { transform: scale(1); margin: 0 2px; accent-color: #0dcaf0; border: 1px solid grey; }
    .odobrena-checkbox:checked { accent-color: #198754; }
</style>

<!-- Modal: Izmeni kategorije radova -->
<div class="modal fade" id="editKategorijeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form id="formEditKategorije" method="POST" action="" class="modal-content">
            @csrf
            <input type="hidden" name="ponuda_id" id="katPonudaId">
            <div class="modal-header">
                <h5 class="modal-title">Izmeni kategorije radova</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Grupa radova</label>
                    <select name="grupa_radova_id" id="katGrupa" class="form-select">
                        <option value="">-- Izaberi grupu --</option>
                        @foreach($grupeRadova as $g)
                        <option value="{{ $g->id }}">{{ $g->sifra }} - {{ $g->naziv }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Vrste radova</label>
                    <select name="vrsta_radova_ids[]" id="katVrste" class="form-select" multiple size="5">
                    </select>
                    <small class="text-muted">Držite Ctrl za višestruki izbor</small>
                </div>
                <div class="mb-3">
                    <label class="form-label">Pozicije radova</label>
                    <select name="pozicija_radova_ids[]" id="katPozicije" class="form-select" multiple size="5">
                    </select>
                    <small class="text-muted">Držite Ctrl za višestruki izbor</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-success btn-sm">Sačuvaj</button>
                <button type="button" class="btn btn-outline-dark btn-sm" data-bs-dismiss="modal">Otkaži</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var uploadUrl = '{{ url("analiza-ponuda/saglasnost") }}';
    document.querySelectorAll('.btn-upload-saglasnost').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var docId = this.getAttribute('data-doc-id');
            var label = this.getAttribute('data-doc-filename') || 'Dokument #' + docId;
            var form = document.getElementById('formUploadSaglasnost');
            form.action = uploadUrl + '/' + docId;
            document.getElementById('saglasnostDocLabel').textContent = 'Dokument: ' + label;
            var modal = new bootstrap.Modal(document.getElementById('uploadSaglasnostModal'));
            modal.show();
        });
    });

    // Kategorije modal
    var katUpdateUrl = '{{ url("analiza-ponuda/update-kategorije") }}';
    document.querySelectorAll('.btn-edit-kategorije').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            var ponudaId = this.getAttribute('data-ponuda-id');
            var grupaId = this.getAttribute('data-grupa-id');
            var vrstaIds = this.getAttribute('data-vrsta-ids').split(',').filter(Boolean);
            var pozicijaIds = this.getAttribute('data-pozicija-ids').split(',').filter(Boolean);

            document.getElementById('katPonudaId').value = ponudaId;
            document.getElementById('formEditKategorije').action = katUpdateUrl + '/' + ponudaId;

            var grupaSelect = document.getElementById('katGrupa');
            grupaSelect.value = grupaId || '';

            loadVrste(grupaId, vrstaIds, function() {
                if (vrstaIds.length) {
                    loadPozicije(vrstaIds[0], pozicijaIds);
                }
            });

            var modal = new bootstrap.Modal(document.getElementById('editKategorijeModal'));
            modal.show();
        });
    });

    document.getElementById('katGrupa').addEventListener('change', function() {
        loadVrste(this.value, []);
        document.getElementById('katPozicije').innerHTML = '';
    });

    document.getElementById('katVrste').addEventListener('change', function() {
        var selected = Array.from(this.selectedOptions).map(o => o.value);
        if (selected.length) loadPozicije(selected[0], []);
        else document.getElementById('katPozicije').innerHTML = '';
    });

    function loadVrste(grupaId, selectedIds, callback) {
        var sel = document.getElementById('katVrste');
        sel.innerHTML = '<option>Učitavanje...</option>';
        if (!grupaId) { sel.innerHTML = ''; if(callback) callback(); return; }
        fetch('/ajax/vrste-radova/' + grupaId)
            .then(r => r.json())
            .then(data => {
                sel.innerHTML = '';
                data.forEach(function(v) {
                    var opt = document.createElement('option');
                    opt.value = v.id;
                    opt.textContent = (v.sifra || '') + ' ' + v.naziv;
                    if (selectedIds.indexOf(String(v.id)) >= 0) opt.selected = true;
                    sel.appendChild(opt);
                });
                if(callback) callback();
            });
    }

    function loadPozicije(vrstaId, selectedIds) {
        var sel = document.getElementById('katPozicije');
        sel.innerHTML = '<option>Učitavanje...</option>';
        if (!vrstaId) { sel.innerHTML = ''; return; }
        fetch('/ajax/pozicije-radova/' + vrstaId)
            .then(r => r.json())
            .then(data => {
                sel.innerHTML = '';
                data.forEach(function(p) {
                    var opt = document.createElement('option');
                    opt.value = p.id;
                    opt.textContent = (p.sifra || '') + ' ' + p.naziv;
                    if (selectedIds.indexOf(String(p.id)) >= 0) opt.selected = true;
                    sel.appendChild(opt);
                });
            });
    }
});
</script>
@endsection