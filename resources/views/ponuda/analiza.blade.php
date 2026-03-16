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

    <div class="d-flex justify-content-end mb-2 mt-2">
        <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#dodajPonuduModal">
            + Dodaj ponudu na listu
        </button>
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
    $grupaPlanItems = $grupaId ? $planItems->where('grupa_radova_id', $grupaId)->values() : collect();
    $currentOdobrena = $grupaPlanItems->first()?->odobrena_document_id;
    @endphp

    <div class="card mb-4 shadow-sm">
        <div class="card-header bg-dark text-white">
            <strong>
                @if($grupa)
                {{ $grupa->sifra }} - {{ $grupa->naziv }} - {{ $grupa->vrsta}}
                @else
                &#10071; Nema kategorije
                @endif
                &mdash; Analiza i odobrenje Ponude
            </strong>
        </div>

        <div class="card-body p-0">
            @if($grupaId)
            <form method="POST" action="{{ route('link.analiza.ponuda', [$tender->id, $grupaId]) }}">
            @else
            <form method="POST" action="#">
            @endif
                @csrf
                <table class="table table-bordered m-0">
                    <thead class="table-secondary">
                        <tr>
                            <th>Ponudjac</th>
                            <th>Datum</th>
                            <th>Vrednost</th>
                            <th>Kategorije radova</th>
                            <th>Fajlovi &mdash; levo: uracunato; desno: odobrena (saglasnost)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($grupaPonude as $ponuda)
                        <tr>
                            <td>{{ $ponuda->poslovniPartner?->naziv ?: $ponuda->naziv_ponudjaca ?: $ponuda->poslovni_partner_name ?: '-' }}</td>
                            <td>{{ $ponuda->created_at->format('d.m.Y') }}</td>
                            <td>{{ $ponuda->vrednost_radova ? number_format($ponuda->vrednost_radova, 2, ',', '.') : '-' }}</td>
                            <td>
                                @php
                                    $hasKat = $ponuda->grupaRadova || $ponuda->vrstaRadova->isNotEmpty() || ($ponuda->pozicijaRadova && $ponuda->pozicijaRadova->isNotEmpty());
                                @endphp
                                @if($hasKat)
                                <div class="small mb-1">
                                    @if($ponuda->grupaRadova)
                                    <span class="badge bg-secondary">{{ $ponuda->grupaRadova->sifra }} {{ $ponuda->grupaRadova->naziv }}</span>
                                    @endif
                                    @foreach($ponuda->vrstaRadova as $v)
                                    <span class="badge bg-info text-dark">{{ $v->sifra }} {{ $v->naziv }}</span>
                                    @endforeach
                                    @foreach($ponuda->pozicijaRadova ?? [] as $p)
                                    <span class="badge bg-warning text-dark">{{ $p->sifra }} {{ $p->naziv }}</span>
                                    @endforeach
                                </div>
                                @endif
                                <button type="button" class="btn btn-sm {{ $hasKat ? 'btn-outline-secondary' : 'btn-outline-dark' }} btn-edit-kategorije"
                                    data-ponuda-id="{{ $ponuda->id }}"
                                    data-grupa-id="{{ $ponuda->grupa_radova_id ?? '' }}"
                                    data-vrsta-ids="{{ $ponuda->vrstaRadova->pluck('id')->implode(',') }}"
                                    data-pozicija-ids="{{ $ponuda->pozicijaRadova ? $ponuda->pozicijaRadova->pluck('id')->implode(',') : '' }}">
                                    {{ $hasKat ? 'Izmeni kategorije' : 'Dodaj kategorije' }}
                                </button>
                            </td>
                            <td>
                                @if($ponuda->documents->count())
                                <ul class="list-unstyled m-0 p-0">
                                    @foreach($ponuda->documents as $doc)
                                    <li class="d-flex justify-content-between align-items-center mb-1">
                                        <div class="d-flex align-items-center gap-2 flex-wrap">
                                            <input type="checkbox" class="form-check-input uracunato-checkbox"
                                                name="uracunato_documents[]" value="{{ $doc->id }}"
                                                {{ $doc->uracunato_u_izlaznu_ponudu ? 'checked' : '' }}
                                                id="uracunato_{{ $doc->id }}">
                                            <label class="form-check-label small text-muted mb-0 me-2" for="uracunato_{{ $doc->id }}">Uracunato</label>

                                            <a href="https://drive.google.com/file/d/{{ $doc->google_file_id }}/view" target="_blank">
                                                {{ $doc->filename }}
                                            </a>
                                            @if($doc->approved)
                                            <span class="badge bg-success">Odobrena</span>
                                            @endif
                                        </div>

                                        <div class="d-flex align-items-center gap-2">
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
                                Sacuvaj odobrenu ponudu
                            </button>
                        </td>
                    </tr>
                </table>
            </form>

            {{-- Stavke plana ugovaranja za ovu grupu --}}
            @if($grupaPlanItems->isNotEmpty())
            <div class="border-top px-3 py-2 bg-light">
                <h6 class="mb-2">Stavke plana ugovaranja ({{ $grupaPlanItems->count() }})</h6>
                <div class="accordion" id="planAccordion{{ $grupaId }}">
                    @foreach($grupaPlanItems as $idx => $planItem)
                    @php
                        $dinamikePoslednja = $planItem->dinamike
                            ? $planItem->dinamike->where('verzija_br', $planItem->verzija_dinamike_br)
                            : collect();
                        $hasDinamike = $dinamikePoslednja->isNotEmpty();
                        $statusBadge = match($planItem->status) {
                            'u_toku_ugovaranja' => 'bg-primary',
                            'ugovoreno' => 'bg-success',
                            default => 'bg-secondary',
                        };
                        $statusLabel = match($planItem->status) {
                            'u_toku_ugovaranja' => 'U toku ugovaranja',
                            'ugovoreno' => 'Ugovoreno',
                            'nije_ugovoreno' => 'Nije ugovoreno',
                            default => $planItem->status ?? 'nepoznat',
                        };
                    @endphp
                    <div class="accordion-item">
                        <h2 class="accordion-header" id="planHead{{ $grupaId }}_{{ $planItem->id }}">
                            <button class="accordion-button {{ $idx > 0 ? 'collapsed' : '' }} py-2 small" type="button"
                                data-bs-toggle="collapse" data-bs-target="#planBody{{ $grupaId }}_{{ $planItem->id }}"
                                aria-expanded="{{ $idx === 0 ? 'true' : 'false' }}">
                                <span class="me-2 badge {{ $statusBadge }}">{{ $statusLabel }}</span>
                                {{ $planItem->sifra_ugovaranja }}
                                @if($planItem->kooperant) &mdash; <strong>{{ $planItem->kooperant }}</strong> @endif
                                @if($planItem->opis) &mdash; {{ \Illuminate\Support\Str::limit($planItem->opis, 60) }} @endif
                                @if($planItem->vrednost_radova) | {{ number_format($planItem->vrednost_radova, 2, ',', '.') }} @endif
                                @if(!$hasDinamike)
                                <span class="ms-2 badge bg-warning text-dark">Nema stavki u dinamickom planu</span>
                                @endif
                            </button>
                        </h2>
                        <div id="planBody{{ $grupaId }}_{{ $planItem->id }}" class="accordion-collapse collapse {{ $idx === 0 ? 'show' : '' }}"
                            data-bs-parent="#planAccordion{{ $grupaId }}">
                            <div class="accordion-body small p-2">
                                <div class="row mb-2">
                                    <div class="col-md-4">
                                        <strong>Grupa:</strong>
                                        {{ $planItem->grupaRadova?->sifra }} {{ $planItem->grupaRadova?->naziv ?? '-' }}
                                    </div>
                                    <div class="col-md-4">
                                        <strong>Vrsta:</strong>
                                        {{ $planItem->vrstaRadova?->sifra }} {{ $planItem->vrstaRadova?->naziv ?? '-' }}
                                    </div>
                                    <div class="col-md-4">
                                        <strong>Pozicija:</strong>
                                        {{ $planItem->pozicijaRadova?->sifra }} {{ $planItem->pozicijaRadova?->naziv ?? '-' }}
                                    </div>
                                </div>

                                @if($hasDinamike)
                                <table class="table table-sm table-bordered mb-0 mt-1">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Sifra</th>
                                            <th>Opis</th>
                                            <th>Podpozicija</th>
                                            <th>Pocetak</th>
                                            <th>Kraj</th>
                                            <th>Vrednost</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($dinamikePoslednja as $din)
                                        <tr>
                                            <td>{{ $din->sifra ?? $din->sifra_ugovaranja ?? '-' }}</td>
                                            <td>{{ \Illuminate\Support\Str::limit($din->opis_radova, 50) }}</td>
                                            <td>
                                                @if($din->podpozicijaRadova)
                                                {{ $din->podpozicijaRadova->sifra }} {{ $din->podpozicijaRadova->naziv }}
                                                @else
                                                -
                                                @endif
                                            </td>
                                            <td>{{ $din->pocetak_ir ? $din->pocetak_ir->format('d.m.Y') : '-' }}</td>
                                            <td>{{ $din->kraj_ir ? $din->kraj_ir->format('d.m.Y') : '-' }}</td>
                                            <td>{{ $din->planirana_vrednost_radova ? number_format($din->planirana_vrednost_radova, 2, ',', '.') : '-' }}</td>
                                            <td>
                                                <span class="badge {{ $din->status_aktivnosti === 'aktivan' ? 'bg-success' : 'bg-secondary' }}">
                                                    {{ $din->status_aktivnosti ?? '-' }}
                                                </span>
                                            </td>
                                        </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                @else
                                <div class="alert alert-warning mb-0 py-2">
                                    Nema stavki u dinamickom planu za ovu stavku ugovaranja.
                                </div>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
            @endif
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
                    <button type="button" class="btn btn-outline-dark btn-sm" data-bs-dismiss="modal">Otkazi</button>
                </div>
            </form>
        </div>
    </div>
    @endif

    <!-- Modal: Upload saglasnosti -->
    <div class="modal fade" id="uploadSaglasnostModal" tabindex="-1" aria-labelledby="uploadSaglasnostLabel" aria-hidden="true">
        <div class="modal-dialog">
            <form id="formUploadSaglasnost" action="" method="POST" enctype="multipart/form-data" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="uploadSaglasnostLabel">Upload saglasnosti</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-2" id="saglasnostDocLabel">&mdash;</p>
                    <div class="mb-3">
                        <label class="form-label">Fajl saglasnosti</label>
                        <input type="file" name="saglasnost_file" class="form-control" required accept=".pdf,.doc,.docx,.xls,.xlsx,image/*">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkazi</button>
                    <button type="submit" class="btn btn-success">Upload</button>
                </div>
            </form>
        </div>
    </div>

    @endforeach
    @endif

</div>

<!-- Modal: Dodaj ponudu na listu -->
<div class="modal fade" id="dodajPonuduModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('analiza.dodaj-ponudu', $tender->id) }}" enctype="multipart/form-data" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Dodaj ponudu na listu</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Grupa radova <span class="text-danger">*</span></label>
                    <select name="grupa_radova_id" class="form-select" required>
                        <option value="">-- Izaberi grupu radova --</option>
                        @foreach($grupeRadova as $g)
                        <option value="{{ $g->id }}">{{ $g->sifra }} - {{ $g->naziv }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Ponudjac</label>
                    <input type="text" name="naziv_ponudjaca" class="form-control ponudjacSearch" placeholder="Unesi ime ponudjaca" autocomplete="off">
                    <input type="hidden" name="poslovni_partner_id" id="dodajPartnerId">
                </div>
                <div class="mb-3">
                    <label class="form-label">Vrednost radova</label>
                    <input type="text" inputmode="decimal" name="vrednost_radova" class="form-control" placeholder="npr. 1.500.000,00">
                </div>
                <div class="mb-3">
                    <label class="form-label">Dokument ponude</label>
                    <input type="file" name="dokument_ponude" class="form-control" accept=".pdf,.doc,.docx,.xls,.xlsx">
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-success btn-sm">Dodaj</button>
                <button type="button" class="btn btn-outline-dark btn-sm" data-bs-dismiss="modal">Otkazi</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Dodaj / Izmeni kategorije radova -->
<div class="modal fade" id="editKategorijeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form id="formEditKategorije" method="POST" action="" class="modal-content">
            @csrf
            <input type="hidden" name="ponuda_id" id="katPonudaId">
            <div class="modal-header">
                <h5 class="modal-title" id="katModalTitle">Kategorije radova</h5>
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
                    <small class="text-muted">Ctrl + klik za visestruki izbor</small>
                </div>
                <div class="mb-3">
                    <label class="form-label">Pozicije radova</label>
                    <select name="pozicija_radova_ids[]" id="katPozicije" class="form-select" multiple size="5">
                    </select>
                    <small class="text-muted">Ctrl + klik za visestruki izbor</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-success btn-sm">Sacuvaj</button>
                <button type="button" class="btn btn-outline-dark btn-sm" data-bs-dismiss="modal">Otkazi</button>
            </div>
        </form>
    </div>
</div>

<style>
    td, th { vertical-align: middle; }
    .uracunato-checkbox, .odobrena-checkbox { transform: scale(1); margin: 0 2px; accent-color: #0dcaf0; border: 1px solid grey; }
    .odobrena-checkbox:checked { accent-color: #198754; }
    .accordion-button:not(.collapsed) { background-color: #e9ecef; color: #000; }
    .accordion-button { font-size: 0.85rem; }
</style>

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

    var katBaseUrl = '{{ url("analiza-ponuda/update-kategorije") }}';

    document.querySelectorAll('.btn-edit-kategorije').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            var ponudaId = this.getAttribute('data-ponuda-id');
            var grupaId = this.getAttribute('data-grupa-id');
            var vrstaIds = this.getAttribute('data-vrsta-ids').split(',').filter(Boolean);
            var pozicijaIds = this.getAttribute('data-pozicija-ids').split(',').filter(Boolean);
            var hasKat = grupaId || vrstaIds.length || pozicijaIds.length;

            document.getElementById('katPonudaId').value = ponudaId;
            document.getElementById('formEditKategorije').action = katBaseUrl + '/' + ponudaId;
            document.getElementById('katModalTitle').textContent = hasKat ? 'Izmeni kategorije radova' : 'Dodaj kategorije radova';

            var grupaSelect = document.getElementById('katGrupa');
            grupaSelect.value = grupaId || '';

            loadVrste(grupaId, vrstaIds, function() {
                if (vrstaIds.length) {
                    loadPozicije(vrstaIds[0], pozicijaIds);
                } else {
                    document.getElementById('katPozicije').innerHTML = '';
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
        var selected = Array.from(this.selectedOptions).map(function(o) { return o.value; });
        if (selected.length) loadPozicije(selected[0], []);
        else document.getElementById('katPozicije').innerHTML = '';
    });

    function loadVrste(grupaId, selectedIds, callback) {
        var sel = document.getElementById('katVrste');
        sel.innerHTML = '';
        if (!grupaId) { if (callback) callback(); return; }
        fetch('/ajax/vrste-radova/' + grupaId)
            .then(function(r) { return r.json(); })
            .then(function(data) {
                sel.innerHTML = '';
                data.forEach(function(v) {
                    var opt = document.createElement('option');
                    opt.value = v.id;
                    opt.textContent = (v.sifra || '') + ' ' + v.naziv;
                    if (selectedIds.indexOf(String(v.id)) >= 0) opt.selected = true;
                    sel.appendChild(opt);
                });
                if (callback) callback();
            });
    }

    function loadPozicije(vrstaId, selectedIds) {
        var sel = document.getElementById('katPozicije');
        sel.innerHTML = '';
        if (!vrstaId) return;
        fetch('/ajax/pozicije-radova/' + vrstaId)
            .then(function(r) { return r.json(); })
            .then(function(data) {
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

    // Ponudjac search autocomplete
    var ponudjacInput = document.querySelector('.ponudjacSearch');
    if (ponudjacInput) {
        ponudjacInput.addEventListener('input', function() {
            var term = this.value;
            var input = this;
            document.getElementById('dodajPartnerId').value = '';
            if (term.length < 1) { removeDropdown(input); return; }
            fetch('{{ route("partners.search") }}?q=' + encodeURIComponent(term))
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    removeDropdown(input);
                    var dd = document.createElement('div');
                    dd.className = 'autocomplete-dropdown';
                    dd.style.cssText = 'position:absolute;z-index:9999;background:#fff;border:1px solid #ccc;max-height:200px;overflow:auto;width:100%;';
                    data.forEach(function(item) {
                        var opt = document.createElement('div');
                        opt.className = 'autocomplete-item';
                        opt.style.cssText = 'padding:6px 10px;cursor:pointer;';
                        opt.textContent = item.naziv;
                        opt.addEventListener('click', function() {
                            input.value = item.naziv;
                            document.getElementById('dodajPartnerId').value = item.id;
                            removeDropdown(input);
                        });
                        opt.addEventListener('mouseenter', function() { this.style.backgroundColor = '#f0f0f0'; });
                        opt.addEventListener('mouseleave', function() { this.style.backgroundColor = ''; });
                        dd.appendChild(opt);
                    });
                    input.parentElement.style.position = 'relative';
                    input.parentElement.appendChild(dd);
                });
        });
        document.addEventListener('click', function(e) {
            if (!e.target.closest('.ponudjacSearch')) {
                document.querySelectorAll('.autocomplete-dropdown').forEach(function(d) { d.remove(); });
            }
        });
    }
    function removeDropdown(el) {
        var existing = el.parentElement.querySelector('.autocomplete-dropdown');
        if (existing) existing.remove();
    }
});
</script>
@endsection
