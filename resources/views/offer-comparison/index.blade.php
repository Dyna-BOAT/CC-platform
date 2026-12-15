@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container" style="max-width: 1100px;">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
        <div>
            <h2 class="fw-bold mb-1">
                @if($tender)
                    Analiza ponuda — {{ $tender->name }}
                @elseif($project)
                    Analiza ponuda — {{ $project->name }}
                @else
                    Analiza i priprema izlazne ponude
                @endif
            </h2>
            <p class="text-muted mb-0 small">
                @if(($predmerSource ?? 'drive') === 'local')
                    Nova analiza prima samo fajlove otpremljene sa računara.
                @elseif(!empty($projectAnalysisOnly))
                    Projektna analiza ne bira fajlove. Kolone ulaznog predmera i nulta kalkulacija dolaze iz objavljenog grida odobrene izlazne ponude.
                @elseif($tender)
                    Poređenja ovog tendera. Predmer se uzima iz tenderske dokumentacije, ponude sa liste upita.
                @elseif($project)
                    Poređenja ovog projekta.
                @else
                    Analiza i obrada ponuda otvara se sa kartice tendera.
                @endif
            </p>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if(session('popup_error'))
        <script>alert(@json(session('popup_error')));</script>
    @endif
    <div class="modal fade" id="oc-pack-modal" tabindex="-1" aria-labelledby="oc-pack-modal-label" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="oc-pack-modal-label">Paket za investitora</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted">Excel izlazna ulazi uvek. Označite dokumente iz tenderske dokumentacije koji idu u isti ZIP. Analiza se ne menja.</p>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">Dodatne pozicije</label>
                            <select id="oc-pack-dodatne" class="form-select form-select-sm">
                                <option value="0">Bez dodatnih</option>
                                <option value="1">Sa dodatnim</option>
                            </select>
                        </div>
                        <div class="col-md-6 d-flex align-items-end">
                            <div class="form-check mb-1">
                                <input class="form-check-input" type="checkbox" id="oc-pack-nulla" checked>
                                <label class="form-check-label small" for="oc-pack-nulla">Nulta rekapitulacija u Excel kopiji (ZIP)</label>
                            </div>
                        </div>
                    </div>
                    <div class="small fw-semibold mb-1">Tenderska dokumentacija</div>
                    <div id="oc-pack-docs-status" class="small text-muted mb-2">Učitavanje…</div>
                    <div id="oc-pack-docs-list" class="border rounded p-2" style="max-height:18rem;overflow:auto;"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Otkaži</button>
                    <button type="button" class="btn btn-success" id="oc-pack-continue">Nastavi (ZIP)</button>
                </div>
            </div>
        </div>
    </div>
    <script>
    (function () {
        var pendingForm = null;
        var modalEl = document.getElementById('oc-pack-modal');
        var docsList = document.getElementById('oc-pack-docs-list');
        var docsStatus = document.getElementById('oc-pack-docs-status');
        var bsModal = null;

        function getModal() {
            if (!bsModal && modalEl && typeof bootstrap !== 'undefined') {
                bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
            }
            return bsModal;
        }

        window.ocOpenPackDialog = function (form) {
            pendingForm = form;
            var version = form.getAttribute('data-version') || '';
            var docsUrl = form.getAttribute('data-docs-url') || '';
            document.getElementById('oc-pack-modal-label').textContent = 'Paket za investitora — v' + version;
            docsList.innerHTML = '';
            docsStatus.textContent = 'Učitavanje…';
            document.getElementById('oc-pack-dodatne').value = '0';
            document.getElementById('oc-pack-nulla').checked = true;
            getModal() && getModal().show();
            if (!docsUrl) {
                docsStatus.textContent = 'Nema liste dokumenata (analiza bez tendera). Možete nastaviti samo sa Excelom.';
                return false;
            }
            fetch(docsUrl, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    var files = (data && data.files) || [];
                    var selected = {};
                    ((data && data.selected) || []).forEach(function (id) { selected[String(id)] = true; });
                    if (!files.length) {
                        docsStatus.textContent = 'Nema fajlova u tenderskoj dokumentaciji. Nastavite samo sa Excelom.';
                        return;
                    }
                    docsStatus.textContent = files.length + ' fajl(ova). Podrazumevano ništa nije označeno (osim poslednjeg izbora).';
                    files.forEach(function (f) {
                        var id = String(f.file_id || '');
                        var wrap = document.createElement('div');
                        wrap.className = 'form-check';
                        var input = document.createElement('input');
                        input.type = 'checkbox';
                        input.className = 'form-check-input js-oc-pack-doc';
                        input.value = id;
                        input.id = 'oc-pack-doc-' + id;
                        if (selected[id]) input.checked = true;
                        var label = document.createElement('label');
                        label.className = 'form-check-label small';
                        label.setAttribute('for', input.id);
                        label.textContent = (f.name || id) + (f.path ? ' — ' + f.path : '');
                        wrap.appendChild(input);
                        wrap.appendChild(label);
                        docsList.appendChild(wrap);
                    });
                })
                .catch(function () {
                    docsStatus.textContent = 'Lista dokumenata nije učitana. Možete nastaviti samo sa Excelom.';
                });
            return false;
        };

        document.getElementById('oc-pack-continue').addEventListener('click', function () {
            if (!pendingForm) return;
            if (!confirm('Objaviti ovu varijantu? ZIP ide na Upload ponude; poslata je tek posle čuvanja ponude.')) {
                return;
            }
            var dodatne = document.getElementById('oc-pack-dodatne').value;
            var nulla = document.getElementById('oc-pack-nulla').checked ? '1' : '0';
            var hidDod = pendingForm.querySelector('.js-oc-pack-dodatne');
            var hidNul = pendingForm.querySelector('.js-oc-pack-nulla');
            if (hidDod) hidDod.value = dodatne;
            if (hidNul) hidNul.value = nulla;
            pendingForm.querySelectorAll('input[name="pack_file_ids[]"]').forEach(function (el) { el.remove(); });
            docsList.querySelectorAll('.js-oc-pack-doc:checked').forEach(function (cb) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'pack_file_ids[]';
                input.value = cb.value;
                pendingForm.appendChild(input);
            });
            getModal() && getModal().hide();
            var form = pendingForm;
            pendingForm = null;
            fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            }).then(function (response) {
                if (response.status === 422) {
                    return response.json().then(function (data) {
                        alert(data.message || 'Ova varijanta je već sačuvana kao izlazna ponuda.');
                    });
                }
                if (response.redirected && response.url) {
                    window.location = response.url;
                    return;
                }
                window.location.reload();
            }).catch(function () {
                HTMLFormElement.prototype.submit.call(form);
            });
        });
    })();
    </script>

    {{-- Privremeno sakriveno: lokalni izvor predmera (Samo sa računara) usporava obradu.
    @if($canManagePredmerSource ?? false)
        <div class="card mb-4">
            <div class="card-body">
                <h5 class="fw-semibold mb-1">Podešavanje izvora predmera</h5>
                <p class="small text-muted mb-3">Vidi samo administrator. Važi za svaku novu analizu.</p>
                <form method="POST" action="{{ route('offer-comparison.predmer-source') }}" class="d-flex flex-column gap-2">
                    @csrf
                    <label class="form-check">
                        <input class="form-check-input" type="radio" name="predmer_source" value="drive" @checked(($predmerSource ?? 'drive') === 'drive')>
                        <span class="form-check-label">Tenderska dokumentacija — Excel se bira iz foldera tendera</span>
                    </label>
                    <label class="form-check">
                        <input class="form-check-input" type="radio" name="predmer_source" value="local" @checked(($predmerSource ?? 'drive') === 'local')>
                        <span class="form-check-label">Samo sa računara — Drive i lista upita se ne koriste</span>
                    </label>
                    <div>
                        <button type="submit" class="btn btn-outline-dark btn-sm">Sačuvaj podešavanje</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
    --}}

    @php
        $ocIsAdmin = (bool) ($canDeleteVariant ?? false)
            || (auth()->user() && method_exists(auth()->user(), 'hasAnyRole') && auth()->user()->hasAnyRole(['admin', 'superadmin']));
        $ocOnTender = (bool) $tender;
    @endphp
    <div class="card mb-4">
        <div class="card-body">
            @if(!empty($projectAnalysisOnly))
                <h5 class="fw-semibold mb-2">Projektna analiza</h5>
                <p class="small text-muted mb-3">
                    Ne biraju se Excel fajlovi ni ponude sa liste upita.
                    Otvaraju se kolone ulaznog predmera i nulta kalkulacija iz grida koji je objavljen i označen kao odobrena izlazna ponuda.
                </p>
                <a href="{{ route('offer-comparison.create', array_filter([
                        'tender_id' => $tenderId,
                        'project_id' => $projectId,
                        'predmer_projekat' => 1,
                    ])) }}"
                   class="btn btn-primary">
                    Otvori projektnu analizu
                </a>
            @else
            <h5 class="fw-semibold mb-3">Novo poređenje</h5>
            <form method="GET" action="{{ route('offer-comparison.create') }}" class="row g-3 align-items-end" id="oc-hub-form">
                <div class="{{ $ocOnTender ? 'col-md-10' : 'col-md-5' }}">
                    <label class="form-label">Tender <span class="text-muted fw-normal">(opciono)</span></label>
                    <select name="tender_id" id="oc-hub-tender" class="form-select">
                        <option value="">— bez tendera —</option>
                        @foreach($tenders as $t)
                            <option value="{{ $t->id }}" @selected((string)$tenderId === (string)$t->id)>
                                #{{ $t->id }} — {{ $t->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                @unless($ocOnTender)
                <div class="col-md-5">
                    <label class="form-label">Projekat <span class="text-muted fw-normal">(opciono)</span></label>
                    <select name="project_id" id="oc-hub-project" class="form-select">
                        <option value="">— bez projekta —</option>
                        @foreach($projects as $p)
                            <option value="{{ $p->id }}"
                                    data-tender-id="{{ $p->tender_id }}"
                                    @selected((string)$projectId === (string)$p->id)>
                                {{ $p->zavodni_broj ? $p->zavodni_broj.' · ' : '' }}{{ $p->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                @endunless
                <div class="col-md-2 d-grid gap-2">
                    <button type="submit" class="btn btn-primary">Nastavi</button>
                </div>
            </form>
            @if($ocOnTender)
                @if($ocIsAdmin)
                    <div class="rounded border mt-3 p-2" style="background:#fff8e1;border-color:#f0e0a0 !important;">
                        <a href="{{ route('offer-comparison.create') }}" class="btn btn-outline-primary btn-sm">
                            Novo poređenje bez tendera / projekta
                        </a>
                        <div class="small text-muted mt-1 mb-0">
                            Samo admin. Bez konteksta: na sledećem koraku ručno okači predmer i ponude (Excel/PDF).
                        </div>
                    </div>
                    @if($project && \App\Support\UserRoleAccess::canPreparePredmer(auth()->user()))
                        <div class="rounded border mt-3 p-2" style="background:#fff8e1;border-color:#f0e0a0 !important;">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <div>
                                    <div class="fw-semibold">Priprema predmera za plan izvođenja</div>
                                    <div class="small text-muted">Pregled, upload i predlog dinamike za projekat {{ $project->name }}</div>
                                </div>
                                <a href="{{ route('dinamika.predmer-prepare', $project) }}" class="btn btn-outline-primary btn-sm">
                                    <i class="bi bi-eye"></i> Otvori pripremu predmera
                                </a>
                            </div>
                        </div>
                    @endif
                @endif
            @else
                <div class="d-flex flex-wrap gap-2 mt-3">
                    <a href="{{ route('offer-comparison.create') }}" class="btn btn-outline-primary btn-sm">
                        Novo poređenje bez tendera / projekta
                    </a>
                </div>
                <div class="small text-muted mt-2">
                    Bez konteksta: na sledećem koraku ručno okači predmer i ponude (Excel/PDF).
                    Sa tenderom/projektom: možeš i učitati dokumente sa liste upita.
                </div>
                @if($project && \App\Support\UserRoleAccess::canPreparePredmer(auth()->user()))
                <div class="card border-primary mt-3 mb-0">
                    <div class="card-body py-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <div class="fw-semibold">Priprema predmera za plan izvođenja</div>
                            <div class="small text-muted">Pregled, upload i predlog dinamike za projekat {{ $project->name }}</div>
                        </div>
                        <a href="{{ route('dinamika.predmer-prepare', $project) }}" class="btn btn-outline-primary btn-sm">
                            <i class="bi bi-eye"></i> Otvori pripremu predmera
                        </a>
                    </div>
                </div>
                @endif
            @endif
            @endif
        </div>
    </div>

    <div class="d-flex justify-content-between align-items-center mb-2">
        <h5 class="mb-0">
            @if(!empty($projectAnalysisOnly))
                Projektna analiza{{ $project ? ' — '.$project->name : '' }}
            @elseif($tender)
                Poređenja tendera {{ $tender->name }}
            @elseif($project)
                Poređenja projekta {{ $project->name }}
            @else
                Analiza je na tenderu
            @endif
        </h5>
        <div class="d-flex flex-wrap gap-2">
            @if($canDeleteTenderComparisons ?? false)
                <form method="POST"
                      action="{{ route('offer-comparison.tender.destroy', $tender) }}"
                      class="mb-0"
                      onsubmit="return confirm('Trajno obrisati sva poređenja za tender #{{ $tender->id }}? Biće obrisani podaci poređenja, lokalni fajlovi i izlazna dokumenta napravljena iz tih poređenja. Izvorni tender dokumenti i ponude ostaju sačuvani.');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger btn-sm">
                        <i class="bi bi-trash"></i> Obriši sva poređenja i sačuvana dokumenta
                    </button>
                </form>
            @endif
        </div>
    </div>

    @if(($izlaznaInProgressCount ?? 0) > 0)
        <div class="alert alert-warning py-2 small">
            <i class="bi bi-hourglass-split"></i>
            <strong>Izrada izlazne ponude u toku</strong> na
            {{ $izlaznaInProgressCount }} {{ $izlaznaInProgressCount === 1 ? 'analizi' : 'analizama' }}
            (neobjavljen draft ili sheet-ovi označeni kao spremni).
        </div>
    @endif

    <div class="card">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Naslov</th>
                        <th>Kontekst</th>
                        <th>Ponude</th>
                        <th>Status</th>
                        <th>Izlazna</th>
                        <th>Kreirao</th>
                        <th>Datum</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($comparisons as $c)
                        @php
                            $savedRecap = is_array($c->meta['list_fi_recap'] ?? null) ? $c->meta['list_fi_recap'] : null;
                            $fiRecap = (is_array($savedRecap) && ($savedRecap['sheets'] ?? []) !== []) ? $savedRecap : null;
                            $fmtMoney = fn ($n) => number_format((float) $n, 2, ',', '.');
                            $listChangedRaw = $c->meta['list_fi_changed_at'] ?? null;
                            $listCalcRaw = $c->meta['list_fi_recap_calculated_at'] ?? null;
                            $listChangedAt = is_string($listChangedRaw) && $listChangedRaw !== '' ? \Illuminate\Support\Carbon::parse($listChangedRaw) : null;
                            $listCalcAt = is_string($listCalcRaw) && $listCalcRaw !== '' ? \Illuminate\Support\Carbon::parse($listCalcRaw) : null;
                            $listNeedsRefresh = $fiRecap === null || ($listChangedAt && (! $listCalcAt || $listChangedAt->gt($listCalcAt)));
                            $canRefreshList = ($canCopyComparison[(int) $c->id] ?? false) && ! $c->izlaznaPublished();
                        @endphp
                        <tr class="{{ $c->izlaznaInProgress() ? 'table-warning' : '' }}">
                            <td>{{ $c->id }}</td>
                            <td>
                                <div>{{ $c->title }}</div>
                                <div class="small text-muted mt-1">
                                    @if($listChangedAt)
                                        Poslednja izmena {{ $listChangedAt->format('d.m.Y H:i') }}.
                                    @endif
                                    @if($listNeedsRefresh)
                                        {{ (! $listChangedAt && $fiRecap === null) ? 'Još nije osveženo.' : 'Potreban je refresh.' }}
                                    @else
                                        @if($listCalcAt)
                                            Obračun {{ $listCalcAt->format('d.m.Y H:i') }}.
                                        @endif
                                        Ažurno.
                                    @endif
                                </div>
                                @if($canRefreshList)
                                    <form method="POST" action="{{ route('offer-comparison.recap.calculate', $c) }}" class="mt-1 mb-0">
                                        @csrf
                                        <input type="hidden" name="return_list" value="1">
                                        @if(request('project_id'))
                                            <input type="hidden" name="project_id" value="{{ request('project_id') }}">
                                        @endif
                                        <button type="submit" class="btn btn-outline-primary btn-sm">Osveži</button>
                                    </form>
                                @elseif($c->izlaznaPublished() && is_array($fiRecap))
                                    <div class="small text-muted mt-1">Objavljeno — rekapitulacija samo za prikaz.</div>
                                @endif
                                <button type="button"
                                        class="btn btn-link btn-sm p-0 mt-1 oc-list-fi-toggle"
                                        data-bs-toggle="collapse"
                                        data-bs-target="#oc-list-fi-{{ $c->id }}"
                                        aria-expanded="true"
                                        aria-controls="oc-list-fi-{{ $c->id }}">
                                    <i class="bi bi-chevron-down"></i> Uporedna rekapitulacija
                                    @if($listNeedsRefresh)
                                        <span class="badge text-bg-warning text-dark ms-1">Potreban refresh</span>
                                    @endif
                                </button>
                            </td>
                            <td class="small">
                                @if($c->tender) Tender: {{ $c->tender->name }}<br>@endif
                                @if($c->project) Projekat: {{ $c->project->name }}@endif
                                @if(!$c->tender && !$c->project)—@endif
                            </td>
                            <td>{{ $c->bids->count() }}</td>
                            <td>
                                @php
                                    $badge = match($c->status) {
                                        'ready' => 'success',
                                        'processing' => 'warning',
                                        'failed' => 'danger',
                                        default => 'secondary',
                                    };
                                @endphp
                                <span class="badge text-bg-{{ $badge }}">{{ $c->status === 'awaiting_columns' ? 'izbor kolona' : $c->status }}</span>
                            </td>
                            <td>
                                @php
                                    $draftRows = $c->relationLoaded('izlaznaDrafts') ? $c->izlaznaDrafts : collect();
                                    $linkedSentIds = $draftRows->pluck('tender_ponuda_id')->filter()->map(fn ($id) => (int) $id)->all();
                                    $metaPonudaId = (int) ($c->meta['izlazna_ponuda_id'] ?? 0);
                                @endphp
                                @if($draftRows->isEmpty() && $metaPonudaId === 0)
                                    @if($c->izlaznaInProgress() && ($c->ready_sheets_count ?? 0) > 0)
                                        <span class="badge text-bg-warning text-dark">U toku</span>
                                        <div class="small text-muted">sheet: {{ $c->ready_sheets_count }} spremno</div>
                                    @else
                                        <span class="text-muted small">—</span>
                                    @endif
                                @endif
                                <div class="d-flex flex-column gap-1">
                                @foreach($draftRows as $draft)
                                    @php
                                        $sentPonuda = ($sentPonude ?? collect())[(int) $draft->tender_ponuda_id] ?? null;
                                        $sentLabel = $sentPonuda ? 'v'.$sentPonuda->verzija_br : 'v'.$draft->version_no;
                                    @endphp
                                    <div class="d-flex align-items-center justify-content-between gap-2 border rounded px-2 py-1 bg-white">
                                        @if($draft->isPublished())
                                            <div>
                                                <span class="badge text-bg-success">Poslata {{ $sentLabel }}</span>
                                                @if(filled($sentPonuda->mail_za ?? null))
                                                    <div class="small">{{ $sentPonuda->mail_za }}</div>
                                                @endif
                                            </div>
                                        @else
                                            <span class="badge text-bg-warning text-dark"><i class="bi bi-file-earmark me-1"></i>Radno v{{ $draft->version_no }}</span>
                                        @endif
                                        @if(($canCopyComparison[$c->id] ?? false) || ($canDeleteVariant ?? false))
                                            <div class="d-flex flex-column gap-1 align-items-end">
                                            <div class="d-flex flex-wrap gap-1 justify-content-end">
                                                @if($canCopyComparison[$c->id] ?? false)
                                                    <form method="POST" action="{{ route('offer-comparison.izlazna-draft.open', [$c, $draft]) }}" class="mb-0">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-outline-primary text-nowrap"
                                                                title="Učitava varijantu u grid + osvežava rekap. Ne briše sheetove ni pečat van snapshota.">
                                                            <i class="bi bi-box-arrow-up-right"></i> Otvori
                                                        </button>
                                                    </form>
                                                    @if($c->tender_id && ! $draft->isPublished())
                                                        <form method="POST" action="{{ route('offer-comparison.izlazna-draft.publish', [$c, $draft]) }}"
                                                              class="mb-0 d-flex flex-wrap gap-1 js-oc-publish-form"
                                                              data-version="{{ $draft->version_no }}"
                                                              data-comparison="{{ $c->id }}"
                                                              data-docs-url="{{ route('offer-comparison.tender-pack-docs', $c) }}"
                                                              onsubmit="return ocOpenPackDialog(this);">
                                                            @csrf
                                                            <input type="hidden" name="dodatne" value="0" class="js-oc-pack-dodatne">
                                                            <input type="hidden" name="nulla" value="1" class="js-oc-pack-nulla">
                                                            <button type="submit" class="btn btn-sm btn-success text-nowrap" title="ZIP + forma Upload ponude. Poslata tek posle čuvanja ponude.">
                                                                <i class="bi bi-send"></i> Objavi
                                                            </button>
                                                        </form>
                                                    @endif
                                                    <form method="POST" action="{{ route('offer-comparison.izlazna-draft.copy', [$c, $draft]) }}" class="mb-0"
                                                          onsubmit="return confirm('Napraviti novu varijantu kao kopiju v{{ $draft->version_no }}?');">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-outline-primary text-nowrap"
                                                                title="Nova stavka, ne menja grid.">
                                                            <i class="bi bi-copy"></i> Kopiraj
                                                        </button>
                                                    </form>
                                                @endif
                                                @if($canDeleteVariant ?? false)
                                                    <form method="POST" action="{{ route('offer-comparison.izlazna-draft.destroy', [$c, $draft]) }}" class="mb-0"
                                                          onsubmit="return confirm('Obrisati varijantu v{{ $draft->version_no }}?');">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-outline-danger text-nowrap">
                                                            <i class="bi bi-trash"></i> Obriši
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                            <div class="small text-muted text-end" style="max-width:16rem;line-height:1.25;">
                                                Kopiraj = nova stavka · Otvori = grid + rekap · Objavi = ZIP + Upload
                                            </div>
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                                @if($metaPonudaId > 0 && ! in_array($metaPonudaId, $linkedSentIds, true))
                                    @php $sentPonuda = ($sentPonude ?? collect())[$metaPonudaId] ?? null; @endphp
                                    <div class="border rounded px-2 py-1 bg-white">
                                        <span class="badge text-bg-success">Poslata {{ $sentPonuda ? 'v'.$sentPonuda->verzija_br : '' }}</span>
                                        @if(filled($sentPonuda->mail_za ?? null))
                                            <div class="small">{{ $sentPonuda->mail_za }}</div>
                                        @endif
                                    </div>
                                @endif
                                </div>
                            </td>
                            <td class="small">{{ $c->user?->name }}</td>
                            <td class="small">{{ optional($c->created_at)->format('d.m.Y H:i') }}</td>
                            <td class="text-end">
                                <div class="d-flex flex-wrap justify-content-end gap-1">
                                    @if($canViewLog[(int) $c->id] ?? false)
                                        <a href="{{ route('offer-comparison.log', $c) }}" class="btn btn-outline-secondary btn-sm text-nowrap">
                                            <i class="bi bi-clock-history"></i> Log
                                        </a>
                                    @endif
                                    @if($draftRows->count() < 2)
                                        <a href="{{ route('offer-comparison.show', ['comparison' => $c, 'prikaz' => '1']) }}"
                                           class="btn btn-outline-primary btn-sm text-nowrap js-oc-open-analysis"
                                           target="_blank" rel="noopener">
                                            <i class="bi bi-box-arrow-up-right"></i> Otvori
                                        </a>
                                    @endif
                                    @if($canDeleteVariant ?? false)
                                        @php
                                            $deleteConfirm = 'Obrisati analizu #'.$c->id.' „'.$c->title.'“?'
                                                ."\n\n"
                                                .'Briše se SVE iz baze za ovu analizu (linije, ponude, pečat, sheet blobovi, draftovi, log). Objavljene tender ponude ostaju.'
                                                ."\n\n"
                                                .'Ovo se ne može vratiti.';
                                        @endphp
                                        <form method="POST" action="{{ route('offer-comparison.destroy', $c) }}" class="mb-0"
                                              onsubmit="return confirm(@json($deleteConfirm));">
                                            @csrf
                                            @if(request('tender_id'))
                                                <input type="hidden" name="tender_id" value="{{ request('tender_id') }}">
                                            @endif
                                            @if(request('project_id'))
                                                <input type="hidden" name="project_id" value="{{ request('project_id') }}">
                                            @endif
                                            <button type="submit" class="btn btn-outline-danger btn-sm text-nowrap" title="Admin: obriši celu analizu">
                                                <i class="bi bi-trash"></i> Obriši
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        <tr class="oc-list-fi-row">
                                <td colspan="9" class="p-0 border-0">
                                    <div id="oc-list-fi-{{ $c->id }}" class="collapse show">
                                        <div class="px-3 py-2 bg-light border-bottom">
                                            @if(! is_array($fiRecap) || ($fiRecap['sheets'] ?? []) === [])
                                                <div class="small text-muted mb-0">
                                                    Još nema obračuna uporedne rekapitulacije.
                                                    @if($canRefreshList)
                                                        Pritisni <strong>Osveži</strong>.
                                                    @elseif($c->izlaznaPublished())
                                                        Objavljena obrada — prikaz bez izmene.
                                                    @endif
                                                </div>
                                            @else
                                            <div class="small fw-semibold text-secondary mb-1">Uporedna rekapitulacija po sheetu</div>
                                            <div class="table-responsive">
                                                <table class="table table-sm table-bordered mb-0 bg-white oc-list-fi-table">
                                                    <thead class="table-light">
                                                        <tr>
                                                            <th>Sheet</th>
                                                            <th class="text-end">Nulta cena</th>
                                                            <th class="text-center text-nowrap" style="min-width:5rem;">FI %</th>
                                                            <th class="text-end">Sa FI</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        @foreach($fiRecap['sheets'] as $sheetRecap)
                                                            @php
                                                                $posCount = count($sheetRecap['positions'] ?? []);
                                                                $posTip = (string) ($sheetRecap['positions_tip'] ?? '');
                                                                $marginLabel = (string) ($sheetRecap['margin_label'] ?? '—');
                                                                $marginTip = (string) ($sheetRecap['margin_tip'] ?? '');
                                                                $rowTip = $marginTip !== '' ? $marginTip : (($posCount > 1) ? $posTip : '');
                                                            @endphp
                                                            <tr @if($rowTip !== '') title="{{ $rowTip }}" @endif>
                                                                <td>
                                                                    <span class="{{ $posCount > 1 ? 'text-decoration-underline text-decoration-dotted' : '' }}">
                                                                        {{ $sheetRecap['label'] }}
                                                                    </span>
                                                                    @if($posCount > 1)
                                                                        <span class="badge text-bg-secondary ms-1">{{ $posCount }}</span>
                                                                    @endif
                                                                </td>
                                                                <td class="text-end text-nowrap">{{ $fmtMoney($sheetRecap['base'] ?? 0) }}</td>
                                                                <td class="text-center text-nowrap {{ $marginTip !== '' ? 'text-decoration-underline text-decoration-dotted' : '' }}">
                                                                    {{ $marginLabel }}
                                                                </td>
                                                                <td class="text-end text-nowrap">{{ $fmtMoney($sheetRecap['fi'] ?? 0) }}</td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                    <tfoot>
                                                        @php
                                                            $totalMarginLabel = (string) ($fiRecap['margin_label'] ?? '—');
                                                            $totalMarginTip = (string) ($fiRecap['margin_tip'] ?? '');
                                                        @endphp
                                                        <tr class="fw-semibold" @if($totalMarginTip !== '') title="{{ $totalMarginTip }}" @endif>
                                                            <td>Ukupno</td>
                                                            <td class="text-end text-nowrap">{{ $fmtMoney($fiRecap['base_total'] ?? 0) }}</td>
                                                            <td class="text-center text-nowrap {{ $totalMarginTip !== '' ? 'text-decoration-underline text-decoration-dotted' : '' }}">
                                                                {{ $totalMarginLabel }}
                                                            </td>
                                                            <td class="text-end text-nowrap">{{ $fmtMoney($fiRecap['fi_total'] ?? 0) }}</td>
                                                        </tr>
                                                    </tfoot>
                                                </table>
                                            </div>
                                            @php
                                                $groupSheets = array_values(array_filter(
                                                    $fiRecap['sheets'],
                                                    fn ($sheetRecap) => ($sheetRecap['groups'] ?? []) !== []
                                                ));
                                                $unnamedGroupSheets = array_values(array_filter(
                                                    $fiRecap['sheets'],
                                                    fn ($sheetRecap) => ($sheetRecap['groups'] ?? []) === []
                                                ));
                                                $groupChartRows = [];
                                                foreach ($groupSheets as $sheetRecap) {
                                                    foreach (($sheetRecap['groups'] ?? []) as $groupRecap) {
                                                        $groupChartRows[] = [
                                                            'sheet' => (string) ($sheetRecap['label'] ?? ''),
                                                            'label' => (string) ($groupRecap['label'] ?? 'Grupa'),
                                                            'base' => (float) ($groupRecap['base'] ?? 0),
                                                            'fi' => (float) ($groupRecap['fi'] ?? 0),
                                                            'margins' => array_values($groupRecap['margins'] ?? []),
                                                            'margin_label' => (string) ($groupRecap['margin_label'] ?? ''),
                                                            'margin_tip' => (string) ($groupRecap['margin_tip'] ?? ''),
                                                        ];
                                                    }
                                                }
                                            @endphp
                                            @if($groupSheets !== [] || $unnamedGroupSheets !== [])
                                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 mb-1">
                                                    <div class="small fw-semibold text-secondary mb-0">Međuzbirovi i podgrupe ispod predmera</div>
                                                    @if($groupChartRows !== [])
                                                        <button type="button"
                                                                class="btn btn-outline-primary btn-sm"
                                                                data-bs-toggle="modal"
                                                                data-bs-target="#oc-fi-chart-modal-{{ $c->id }}">
                                                            <i class="bi bi-bar-chart-fill"></i> Chart grupa radova
                                                        </button>
                                                    @endif
                                                </div>
                                                @if($groupChartRows !== [])
                                                    <div class="modal fade" id="oc-fi-chart-modal-{{ $c->id }}" tabindex="-1"
                                                         aria-labelledby="oc-fi-chart-modal-label-{{ $c->id }}" aria-hidden="true">
                                                        <div class="modal-dialog modal-fullscreen">
                                                            <div class="modal-content">
                                                                <div class="modal-header">
                                                                    <h5 class="modal-title" id="oc-fi-chart-modal-label-{{ $c->id }}">
                                                                        Chart — uporedna rekapitulacija grupa
                                                                    </h5>
                                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                                                                </div>
                                                                <div class="modal-body oc-fi-chart-modal-body">
                                                                    <div class="oc-list-fi-chart"
                                                                         data-oc-group-chart="{{ $c->id }}"
                                                                         data-oc-groups='@json($groupChartRows)'>
                                                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
                                                                            <div class="text-muted mb-0" style="max-width:42rem;">
                                                                                Sabira ćirilicu/latinicu i slične nazive. Klik na traku → lista, ukloni ili prebaci.
                                                                            </div>
                                                                            <div class="btn-group" role="group" aria-label="Prikaz charta">
                                                                                <button type="button" class="btn btn-outline-secondary active js-oc-fi-chart-mode" data-mode="merged">
                                                                                    Slični nazivi
                                                                                </button>
                                                                                <button type="button" class="btn btn-outline-secondary js-oc-fi-chart-mode" data-mode="by-sheet">
                                                                                    Po sheetu
                                                                                </button>
                                                                            </div>
                                                                        </div>
                                                                        <div class="js-oc-fi-chart-canvas-wrap oc-fi-chart-canvas-wrap">
                                                                            <canvas id="oc-list-fi-chart-{{ $c->id }}" aria-label="Uporedna rekapitulacija grupa radova"></canvas>
                                                                        </div>
                                                                        <div class="js-oc-fi-chart-detail border rounded mt-3 p-3 d-none" style="background:#f8f9fa;">
                                                                            <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
                                                                                <div>
                                                                                    <div class="fw-semibold js-oc-fi-chart-detail-title">Grupa</div>
                                                                                    <div class="text-muted js-oc-fi-chart-detail-sum"></div>
                                                                                </div>
                                                                                <div class="d-flex flex-wrap gap-2">
                                                                                    <button type="button" class="btn btn-outline-secondary js-oc-fi-chart-restore">Vrati sve u zbir</button>
                                                                                    <button type="button" class="btn btn-outline-dark js-oc-fi-chart-detail-close">Zatvori listu</button>
                                                                                </div>
                                                                            </div>
                                                                            <div class="table-responsive">
                                                                                <table class="table table-bordered mb-0 bg-white oc-fi-chart-detail-table">
                                                                                    <thead class="table-light">
                                                                                        <tr>
                                                                                            <th>Naziv u zbiru</th>
                                                                                            <th>Sheet</th>
                                                                                            <th class="text-end">Nulta cena</th>
                                                                                            <th class="text-center text-nowrap">FI %</th>
                                                                                            <th class="text-end">Sa FI</th>
                                                                                            <th class="text-end text-nowrap" style="min-width:11rem;"></th>
                                                                                        </tr>
                                                                                    </thead>
                                                                                    <tbody class="js-oc-fi-chart-detail-body"></tbody>
                                                                                </table>
                                                                            </div>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endif
                                                <div class="table-responsive">
                                                    <table class="table table-sm table-bordered mb-0 bg-white oc-list-fi-table">
                                                        <thead class="table-light">
                                                            <tr>
                                                                <th>Grupa radova</th>
                                                                <th class="text-end">Nulta cena</th>
                                                                <th class="text-center text-nowrap" style="min-width:5rem;">FI %</th>
                                                                <th class="text-end">Sa FI</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @foreach($groupSheets as $sheetRecap)
                                                                <tr class="table-light">
                                                                    <td colspan="4" class="fw-semibold">{{ $sheetRecap['label'] }}</td>
                                                                </tr>
                                                                @foreach(($sheetRecap['groups'] ?? []) as $groupRecap)
                                                                    @php
                                                                        $groupCount = count($groupRecap['positions'] ?? []);
                                                                        $groupMargin = (string) ($groupRecap['margin_label'] ?? '—');
                                                                        $groupTip = (string) ($groupRecap['margin_tip'] ?? '');
                                                                        if ($groupTip === '' && $groupCount > 1) {
                                                                            $groupTip = (string) ($groupRecap['positions_tip'] ?? '');
                                                                        }
                                                                    @endphp
                                                                    <tr class="small" @if($groupTip !== '') title="{{ $groupTip }}" @endif>
                                                                        <td class="ps-3">
                                                                            @if($canRefreshList && trim((string) ($groupRecap['label'] ?? '')) === 'Van grupa')
                                                                                <form method="POST" action="{{ route('offer-comparison.recap.opis', $c) }}" class="d-flex flex-wrap gap-1 align-items-center mb-0">
                                                                                    @csrf
                                                                                    <input type="hidden" name="sheet" value="{{ $sheetRecap['label'] }}">
                                                                                    <input type="text" name="opis" class="form-control form-control-sm" maxlength="200" required placeholder="Upiši opis grupe" style="max-width:16rem;">
                                                                                    <button type="submit" class="btn btn-outline-dark btn-sm">Upiši</button>
                                                                                </form>
                                                                            @else
                                                                                {{ $groupRecap['label'] ?? 'Grupa' }}
                                                                                @if($groupCount > 1)
                                                                                    <span class="badge text-bg-light border ms-1">{{ $groupCount }}</span>
                                                                                @endif
                                                                            @endif
                                                                        </td>
                                                                        <td class="text-end text-nowrap">{{ $fmtMoney($groupRecap['base'] ?? 0) }}</td>
                                                                        <td class="text-center text-nowrap {{ $groupTip !== '' ? 'text-decoration-underline text-decoration-dotted' : '' }}">
                                                                            {{ $groupMargin }}
                                                                        </td>
                                                                        <td class="text-end text-nowrap">{{ $fmtMoney($groupRecap['fi'] ?? 0) }}</td>
                                                                    </tr>
                                                                @endforeach
                                                                @if(is_array($sheetRecap['nulla'] ?? null))
                                                                    <tr class="small fw-semibold">
                                                                        <td class="ps-3">{{ $sheetRecap['nulla']['label'] ?? 'NULLA' }}</td>
                                                                        <td class="text-end text-nowrap">{{ $fmtMoney($sheetRecap['nulla']['base'] ?? 0) }}</td>
                                                                        <td class="text-center text-nowrap" @if(($sheetRecap['nulla']['margin_tip'] ?? '') !== '') title="{{ $sheetRecap['nulla']['margin_tip'] }}" @endif>
                                                                            {{ $sheetRecap['nulla']['margin_label'] ?? '—' }}
                                                                        </td>
                                                                        <td class="text-end text-nowrap">{{ $fmtMoney($sheetRecap['nulla']['fi'] ?? 0) }}</td>
                                                                    </tr>
                                                                @endif
                                                            @endforeach
                                                            @foreach($unnamedGroupSheets as $sheetRecap)
                                                                <tr class="table-light">
                                                                    <td colspan="4" class="fw-semibold">{{ $sheetRecap['label'] }}</td>
                                                                </tr>
                                                                <tr class="small">
                                                                    <td class="ps-3">
                                                                        @if($canRefreshList)
                                                                            <form method="POST" action="{{ route('offer-comparison.recap.opis', $c) }}" class="d-flex flex-wrap gap-1 align-items-center mb-0">
                                                                                @csrf
                                                                                <input type="hidden" name="sheet" value="{{ $sheetRecap['label'] }}">
                                                                                <input type="text" name="opis" class="form-control form-control-sm" maxlength="200" required placeholder="Opis nije prepoznat — upiši" style="max-width:16rem;">
                                                                                <button type="submit" class="btn btn-outline-dark btn-sm">Upiši</button>
                                                                            </form>
                                                                        @else
                                                                            Opis nije prepoznat
                                                                        @endif
                                                                    </td>
                                                                    <td class="text-end text-nowrap">{{ $fmtMoney($sheetRecap['base'] ?? 0) }}</td>
                                                                    <td class="text-center text-nowrap">{{ $sheetRecap['margin_label'] ?? '—' }}</td>
                                                                    <td class="text-end text-nowrap">{{ $fmtMoney($sheetRecap['fi'] ?? 0) }}</td>
                                                                </tr>
                                                                @if(is_array($sheetRecap['nulla'] ?? null))
                                                                    <tr class="small fw-semibold">
                                                                        <td class="ps-3">{{ $sheetRecap['nulla']['label'] ?? 'NULLA' }}</td>
                                                                        <td class="text-end text-nowrap">{{ $fmtMoney($sheetRecap['nulla']['base'] ?? 0) }}</td>
                                                                        <td class="text-center text-nowrap" @if(($sheetRecap['nulla']['margin_tip'] ?? '') !== '') title="{{ $sheetRecap['nulla']['margin_tip'] }}" @endif>
                                                                            {{ $sheetRecap['nulla']['margin_label'] ?? '—' }}
                                                                        </td>
                                                                        <td class="text-end text-nowrap">{{ $fmtMoney($sheetRecap['nulla']['fi'] ?? 0) }}</td>
                                                                    </tr>
                                                                @endif
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                            @endif
                                            @endif
                                        </div>
                                    </div>
                                </td>
                            </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-muted">{{ empty($scopedList) ? 'Analiza i obrada ponuda otvara se sa kartice tendera.' : 'Nema poređenja za ovaj tender.' }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($comparisons->hasPages())
            <div class="card-footer">{{ $comparisons->links() }}</div>
        @endif
    </div>

    <div class="small text-muted mt-3">
        Legenda (u rezultatu): bela = OK · narandžasto = izmenjeno · crveno = obrisano/nema u ponudi · plavo = dodata pozicija
    </div>
</div>

<style>
.oc-list-fi-toggle .bi-chevron-down { transition: transform .15s ease; }
.oc-list-fi-toggle[aria-expanded="true"] .bi-chevron-down { transform: rotate(-180deg); }
.oc-list-fi-table td[title] { cursor: help; }
.oc-fi-chart-modal-body { padding: 1.25rem 1.5rem 1.75rem; }
.oc-fi-chart-canvas-wrap {
    position: relative;
    width: 100%;
    min-height: 22rem;
    height: calc(100vh - 12rem);
}
.oc-fi-chart-detail-table > :not(caption) > * > * {
    padding: 0.9rem 1.1rem;
    vertical-align: middle;
    font-size: 1rem;
}
.oc-fi-chart-detail-table tbody tr:hover { background: #f1f3f5; }
</style>
<script>
(function () {
    const tender = document.getElementById('oc-hub-tender');
    const project = document.getElementById('oc-hub-project');
    if (tender && project) {
        tender.addEventListener('change', function () {
            if (tender.value) project.value = '';
        });
        project.addEventListener('change', function () {
            if (project.value) tender.value = '';
        });
    }
})();

(function () {
    function ensureChartJs(done) {
        if (typeof Chart !== 'undefined') {
            done();
            return;
        }
        const existing = document.querySelector('script[src*="chart.js"]');
        if (existing) {
            existing.addEventListener('load', done);
            return;
        }
        const s = document.createElement('script');
        s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js';
        s.onload = done;
        document.head.appendChild(s);
    }

    const CYR_TO_LAT = {
        'а': 'a', 'б': 'b', 'в': 'v', 'г': 'g', 'д': 'd', 'ђ': 'dj', 'е': 'e', 'ж': 'z', 'з': 'z',
        'и': 'i', 'ј': 'j', 'к': 'k', 'л': 'l', 'љ': 'lj', 'м': 'm', 'н': 'n', 'њ': 'nj', 'о': 'o',
        'п': 'p', 'р': 'r', 'с': 's', 'т': 't', 'ћ': 'c', 'у': 'u', 'ф': 'f', 'х': 'h', 'ц': 'c',
        'ч': 'c', 'џ': 'dz', 'ш': 's',
        'А': 'a', 'Б': 'b', 'В': 'v', 'Г': 'g', 'Д': 'd', 'Ђ': 'dj', 'Е': 'e', 'Ж': 'z', 'З': 'z',
        'И': 'i', 'Ј': 'j', 'К': 'k', 'Л': 'l', 'Љ': 'lj', 'М': 'm', 'Н': 'n', 'Њ': 'nj', 'О': 'o',
        'П': 'p', 'Р': 'r', 'С': 's', 'Т': 't', 'Ћ': 'c', 'У': 'u', 'Ф': 'f', 'Х': 'h', 'Ц': 'c',
        'Ч': 'c', 'Џ': 'dz', 'Ш': 's'
    };

    // Prikaz sa dijakriticima (ć, č, š, ž, đ…) — ne za match.
    const CYR_TO_LAT_DISPLAY = {
        'а': 'a', 'б': 'b', 'в': 'v', 'г': 'g', 'д': 'd', 'ђ': 'đ', 'е': 'e', 'ж': 'ž', 'з': 'z',
        'и': 'i', 'ј': 'j', 'к': 'k', 'л': 'l', 'љ': 'lj', 'м': 'm', 'н': 'n', 'њ': 'nj', 'о': 'o',
        'п': 'p', 'р': 'r', 'с': 's', 'т': 't', 'ћ': 'ć', 'у': 'u', 'ф': 'f', 'х': 'h', 'ц': 'c',
        'ч': 'č', 'џ': 'dž', 'ш': 'š',
        'А': 'A', 'Б': 'B', 'В': 'V', 'Г': 'G', 'Д': 'D', 'Ђ': 'Đ', 'Е': 'E', 'Ж': 'Ž', 'З': 'Z',
        'И': 'I', 'Ј': 'J', 'К': 'K', 'Л': 'L', 'Љ': 'Lj', 'М': 'M', 'Н': 'N', 'Њ': 'Nj', 'О': 'O',
        'П': 'P', 'Р': 'R', 'С': 'S', 'Т': 'T', 'Ћ': 'Ć', 'У': 'U', 'Ф': 'F', 'Х': 'H', 'Ц': 'C',
        'Ч': 'Č', 'Џ': 'Dž', 'Ш': 'Š'
    };

    const CYR_RE = /[а-яђјљњћџ]/i;

    function fmtMoney(n) {
        return new Intl.NumberFormat('sr-RS', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(n || 0));
    }

    function foldLabel(label) {
        let s = String(label || '').replace(/\u00a0/g, ' ');
        let out = '';
        for (let i = 0; i < s.length; i++) {
            const ch = s[i];
            out += Object.prototype.hasOwnProperty.call(CYR_TO_LAT, ch) ? CYR_TO_LAT[ch] : ch;
        }
        out = out.toLowerCase();
        out = out
            .replace(/đ/g, 'dj').replace(/dž/g, 'dz').replace(/lj/g, 'lj').replace(/nj/g, 'nj')
            .replace(/[čć]/g, 'c').replace(/š/g, 's').replace(/ž/g, 'z');
        try {
            out = out.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        } catch (e) { /* ignore */ }
        out = out.replace(/[^a-z0-9]+/g, ' ').replace(/\s+/g, ' ').trim();
        return out;
    }

    /** Skida rubne brojeve tipa "01 …" / "… 1" radi poređenja istog poglavlja. */
    function stripEdgeNums(folded) {
        return String(folded || '')
            .replace(/^\d+\s+/, '')
            .replace(/\s+\d+$/, '')
            .replace(/\s+/g, ' ')
            .trim();
    }

    function edgeNums(folded) {
        const s = String(folded || '');
        const lead = (s.match(/^(\d+)\s+/) || [])[1];
        const trail = (s.match(/\s+(\d+)$/) || [])[1];
        return {
            lead: lead != null ? Number(lead) : null,
            trail: trail != null ? Number(trail) : null
        };
    }

    function matchCore(label) {
        const folded = foldLabel(label);
        return stripEdgeNums(folded) || folded;
    }

    function toLatinDisplay(label) {
        const s = String(label || '');
        if (!CYR_RE.test(s)) return s;
        let out = '';
        for (let i = 0; i < s.length; i++) {
            const ch = s[i];
            if (!Object.prototype.hasOwnProperty.call(CYR_TO_LAT_DISPLAY, ch)) {
                out += ch;
                continue;
            }
            let mapped = CYR_TO_LAT_DISPLAY[ch];
            if (mapped.length > 1 && ch === ch.toUpperCase()) {
                const next = s[i + 1];
                const nextUpper = next && /[А-ЯЂЈЉЊЋЏ]/.test(next);
                if (!next || nextUpper || /\s/.test(next)) {
                    mapped = mapped.toUpperCase();
                }
            }
            out += mapped;
        }
        return out;
    }

    /** Za naslov grupe: prvo postojeći latinični član, inače transliteracija. */
    function pickLatinGroupLabel(members, fallback) {
        let best = null;
        (members || []).forEach(function (m) {
            const lab = String(m.label || '').trim();
            if (!lab || CYR_RE.test(lab)) return;
            if (!best) {
                best = lab;
                return;
            }
            // Preferiraj verziju sa vodećim rednim brojem (npr. "01 …").
            const bestLead = /^\d+/.test(best);
            const labLead = /^\d+/.test(lab);
            if (!bestLead && labLead) best = lab;
        });
        return toLatinDisplay(best || fallback || 'Grupa');
    }

    function levenshtein(a, b) {
        const m = a.length;
        const n = b.length;
        if (m === 0) return n;
        if (n === 0) return m;
        const prev = new Array(n + 1);
        const cur = new Array(n + 1);
        for (let j = 0; j <= n; j++) prev[j] = j;
        for (let i = 1; i <= m; i++) {
            cur[0] = i;
            for (let j = 1; j <= n; j++) {
                const cost = a[i - 1] === b[j - 1] ? 0 : 1;
                cur[j] = Math.min(cur[j - 1] + 1, prev[j] + 1, prev[j - 1] + cost);
            }
            for (let j = 0; j <= n; j++) prev[j] = cur[j];
        }
        return prev[n];
    }

    function similarity(a, b) {
        if (a === b) return 1;
        if (!a || !b) return 0;
        if (a.indexOf(b) >= 0 || b.indexOf(a) >= 0) {
            const shorter = Math.min(a.length, b.length);
            const longer = Math.max(a.length, b.length);
            return shorter / longer;
        }
        const dist = levenshtein(a, b);
        const longer = Math.max(a.length, b.length);
        return longer === 0 ? 1 : 1 - (dist / longer);
    }

    // Zajedničke reči koje ne smeju da „zakrpe” razliku (spoljašnje ≠ unutrašnje).
    const LABEL_STOP = {
        ukupno: 1, suma: 1, total: 1, grupa: 1, radova: 1, radovi: 1, rad: 1,
        i: 1, sa: 1, za: 1, od: 1, na: 1, po: 1, the: 1, and: 1
    };

    function contentTokens(core) {
        return String(core || '').split(/\s+/).filter(function (t) {
            return t.length >= 3 && !LABEL_STOP[t];
        });
    }

    function tokenMatch(t, u) {
        if (t === u) return true;
        if (t.length >= 5 && u.length >= 5 && (t.indexOf(u) >= 0 || u.indexOf(t) >= 0)) return true;
        return similarity(t, u) >= 0.84;
    }

    /** false = sigurno različiti pojmovi; null = nema dovoljno tokena. */
    function tokensAlign(ca, cb) {
        const ta = contentTokens(ca);
        const tb = contentTokens(cb);
        if (!ta.length || !tb.length) return null;
        function covered(from, to) {
            return from.every(function (t) {
                return to.some(function (u) { return tokenMatch(t, u); });
            });
        }
        return covered(ta, tb) && covered(tb, ta);
    }

    function labelsMatch(a, b) {
        const fa = foldLabel(a);
        const fb = foldLabel(b);
        if (fa === '' || fb === '') return false;
        if (fa === fb) return true;

        // "01 Pripremni radovi" ≡ "ПРИПРЕМНИ РАДОВИ 1" — isti tekst, rubni broj 01≡1
        const na = edgeNums(fa);
        const nb = edgeNums(fb);
        const numsA = [na.lead, na.trail].filter(function (x) { return x != null; });
        const numsB = [nb.lead, nb.trail].filter(function (x) { return x != null; });
        if (numsA.length && numsB.length) {
            const overlap = numsA.some(function (n) { return numsB.indexOf(n) >= 0; });
            // Različiti brojevi poglavlja (Grupa 1 vs Grupa 2) → ne spajaj
            if (!overlap) return false;
        }

        const ca = stripEdgeNums(fa) || fa;
        const cb = stripEdgeNums(fb) || fb;
        if (ca === cb) return true;

        // UKUPNO SPOLJAŠNJE… ≠ UKUPNO UNUTRAŠNJE… — isti prefiks, različit pojam
        if (tokensAlign(ca, cb) === false) return false;

        const sim = similarity(ca, cb);
        const maxLen = Math.max(ca.length, cb.length);
        // Kraći nazivi: strožije; duži: dozvoli tipfeler (~1–2 znaka).
        if (maxLen <= 5) return sim >= 0.9;
        if (maxLen <= 12) return sim >= 0.82;
        return sim >= 0.78;
    }

    function formatFiMargins(members) {
        const unique = [];
        const seen = {};
        let hasNone = false;
        (members || []).forEach(function (m) {
            const margins = Array.isArray(m.margins) ? m.margins : [];
            const label = String(m.margin_label || '').trim();
            if (margins.length === 0 && (label === '' || label === '—' || label === 'nije unesen')) {
                hasNone = true;
                return;
            }
            if (margins.length === 0 && label !== '') {
                label.split(/\s*\/\s*/).forEach(function (part) {
                    const p = String(part || '').trim();
                    if (p === '' || p === '—') return;
                    if (p === 'nije unesen') {
                        hasNone = true;
                        return;
                    }
                    if (!seen[p]) {
                        seen[p] = true;
                        unique.push(p);
                    }
                });
                return;
            }
            margins.forEach(function (pct) {
                if (pct === null || pct === undefined || pct === '') {
                    hasNone = true;
                    return;
                }
                const n = Number(pct);
                if (!isFinite(n)) return;
                const text = (Math.round(n * 100) / 100).toLocaleString('sr-RS', {
                    minimumFractionDigits: 0,
                    maximumFractionDigits: 2
                }) + '%';
                if (!seen[text]) {
                    seen[text] = true;
                    unique.push(text);
                }
            });
        });
        unique.sort(function (a, b) {
            return parseFloat(String(a).replace(',', '.')) - parseFloat(String(b).replace(',', '.'));
        });
        const parts = unique.slice();
        if (hasNone) parts.push('nije unesen');
        return parts.length ? parts.join(' / ') : '—';
    }

    function buildClusters(rows, mode, excluded, assignments) {
        const active = rows.filter(function (row) {
            return !excluded.has(String(row.id));
        });
        const assignMap = assignments || new Map();
        const clusters = [];

        function findByKey(key) {
            for (let i = 0; i < clusters.length; i++) {
                if (clusters[i].key === key) return clusters[i];
            }
            return null;
        }

        function ensureCluster(key, rawLabel) {
            let found = findByKey(key);
            if (!found) {
                found = {
                    key: key,
                    _rawLabel: rawLabel,
                    label: rawLabel,
                    members: [],
                    base: 0,
                    fi: 0,
                    margin_label: '—'
                };
                clusters.push(found);
            }
            return found;
        }

        active.forEach(function (row) {
            const label = String(row.label || 'Grupa').trim() || 'Grupa';
            const sheet = String(row.sheet || '').trim();
            if (mode === 'by-sheet') {
                const latin = toLatinDisplay(label);
                clusters.push({
                    key: sheet + ' · ' + latin,
                    label: sheet !== '' ? (sheet + ' · ' + latin) : latin,
                    members: [row],
                    base: Number(row.base) || 0,
                    fi: Number(row.fi) || 0,
                    margin_label: formatFiMargins([row])
                });
                return;
            }

            const forced = assignMap.get(String(row.id));
            let found = null;
            if (forced && forced.key) {
                found = ensureCluster(forced.key, forced.label || label);
            } else {
                for (let i = 0; i < clusters.length; i++) {
                    if (labelsMatch(clusters[i]._rawLabel || clusters[i].label, label)) {
                        found = clusters[i];
                        break;
                    }
                }
                if (!found) {
                    found = ensureCluster(matchCore(label) || label, label);
                }
            }
            found.members.push(row);
            found.base += Number(row.base) || 0;
            found.fi += Number(row.fi) || 0;
        });
        clusters.forEach(function (c) {
            c.margin_label = formatFiMargins(c.members);
            if (mode === 'by-sheet') return;
            // Ručno dodeljena grupa: zadrži zadati latinični naziv ako nema boljeg člana.
            const forcedLabel = (assignMap.size && c.members.some(function (m) {
                const a = assignMap.get(String(m.id));
                return a && a.key === c.key && a.label;
            })) ? (function () {
                for (let i = 0; i < c.members.length; i++) {
                    const a = assignMap.get(String(c.members[i].id));
                    if (a && a.key === c.key && a.label) return a.label;
                }
                return null;
            })() : null;
            c.label = pickLatinGroupLabel(c.members, forcedLabel || c._rawLabel || c.label);
            delete c._rawLabel;
        });
        clusters.sort(function (a, b) {
            return (b.fi || b.base) - (a.fi || a.base);
        });
        return clusters;
    }

    function bootChart(root) {
        const canvas = root.querySelector('canvas');
        const detail = root.querySelector('.js-oc-fi-chart-detail');
        const detailTitle = root.querySelector('.js-oc-fi-chart-detail-title');
        const detailSum = root.querySelector('.js-oc-fi-chart-detail-sum');
        const detailBody = root.querySelector('.js-oc-fi-chart-detail-body');
        if (!canvas || typeof Chart === 'undefined') return;
        let rows = [];
        try {
            rows = JSON.parse(root.getAttribute('data-oc-groups') || '[]');
        } catch (e) {
            rows = [];
        }
        if (!Array.isArray(rows) || rows.length === 0) return;
        rows = rows.map(function (row, index) {
            return {
                id: String(index),
                sheet: String(row.sheet || ''),
                label: String(row.label || 'Grupa'),
                base: Number(row.base) || 0,
                fi: Number(row.fi) || 0,
                margins: Array.isArray(row.margins) ? row.margins : [],
                margin_label: String(row.margin_label || ''),
                margin_tip: String(row.margin_tip || '')
            };
        });

        let chart = null;
        let mode = 'merged';
        const excluded = new Set();
        const assignments = new Map();
        let clusters = [];
        let openKey = '';

        function hideDetail() {
            openKey = '';
            if (detail) detail.classList.add('d-none');
        }

        function renderMemberActions(tdAct, member, cluster) {
            tdAct.replaceChildren();
            tdAct.className = 'text-end';
            const wrap = document.createElement('div');
            wrap.className = 'd-inline-flex flex-wrap gap-1 justify-content-end';

            const btnRemove = document.createElement('button');
            btnRemove.type = 'button';
            btnRemove.className = 'btn btn-outline-danger';
            btnRemove.textContent = 'Ukloni';
            btnRemove.title = 'Ukloni ovaj naziv iz zbira';
            btnRemove.addEventListener('click', function () {
                excluded.add(String(member.id));
                assignments.delete(String(member.id));
                draw();
            });

            const btnMove = document.createElement('button');
            btnMove.type = 'button';
            btnMove.className = 'btn btn-outline-primary';
            btnMove.textContent = 'Prebaci';
            btnMove.title = 'Prebaci u drugu grupu ili kreiraj novu';
            btnMove.addEventListener('click', function () {
                openMoveUi(tdAct, member, cluster);
            });

            wrap.appendChild(btnRemove);
            wrap.appendChild(btnMove);
            tdAct.appendChild(wrap);
        }

        function openMoveUi(tdAct, member, fromCluster) {
            tdAct.replaceChildren();
            const box = document.createElement('div');
            box.className = 'd-flex flex-column gap-1 text-start';
            box.style.minWidth = '12rem';

            const sel = document.createElement('select');
            sel.className = 'form-select form-select-sm';
            const ph = document.createElement('option');
            ph.value = '';
            ph.textContent = 'Izaberi grupu…';
            sel.appendChild(ph);
            clusters.forEach(function (c) {
                if (c.key === fromCluster.key) return;
                const o = document.createElement('option');
                o.value = c.key;
                o.textContent = c.label + (c.members.length > 1 ? ' (' + c.members.length + ')' : '');
                o.setAttribute('data-label', c.label);
                sel.appendChild(o);
            });
            const oNew = document.createElement('option');
            oNew.value = '__new__';
            oNew.textContent = '＋ Kreiraj novu…';
            sel.appendChild(oNew);

            const nameInput = document.createElement('input');
            nameInput.type = 'text';
            nameInput.className = 'form-control form-control-sm d-none';
            nameInput.placeholder = 'Naziv nove grupe (latinica)';
            nameInput.value = toLatinDisplay(member.label);

            sel.addEventListener('change', function () {
                const isNew = sel.value === '__new__';
                nameInput.classList.toggle('d-none', !isNew);
                if (isNew) nameInput.focus();
            });

            const btns = document.createElement('div');
            btns.className = 'd-flex gap-1 justify-content-end';
            const ok = document.createElement('button');
            ok.type = 'button';
            ok.className = 'btn btn-primary btn-sm';
            ok.textContent = 'Sačuvaj';
            const cancel = document.createElement('button');
            cancel.type = 'button';
            cancel.className = 'btn btn-outline-secondary btn-sm';
            cancel.textContent = 'Otkaži';
            cancel.addEventListener('click', function () {
                renderMemberActions(tdAct, member, fromCluster);
            });
            ok.addEventListener('click', function () {
                let key = '';
                let label = '';
                if (sel.value === '__new__') {
                    label = String(nameInput.value || '').trim();
                    if (!label) {
                        nameInput.classList.remove('d-none');
                        nameInput.focus();
                        return;
                    }
                    label = toLatinDisplay(label);
                    key = 'manual:' + (matchCore(label) || label);
                } else if (sel.value) {
                    key = sel.value;
                    const opt = sel.options[sel.selectedIndex];
                    label = (opt && opt.getAttribute('data-label')) || (opt && opt.textContent) || key;
                } else {
                    sel.focus();
                    return;
                }
                assignments.set(String(member.id), { key: key, label: label });
                excluded.delete(String(member.id));
                openKey = key;
                draw();
            });
            btns.appendChild(cancel);
            btns.appendChild(ok);
            box.appendChild(sel);
            box.appendChild(nameInput);
            box.appendChild(btns);
            tdAct.appendChild(box);
        }

        function showDetail(cluster) {
            if (!detail || !detailBody || !cluster) return;
            openKey = cluster.key;
            detail.classList.remove('d-none');
            if (detailTitle) {
                detailTitle.textContent = cluster.label + ' · ' + cluster.members.length + ' naziv'
                    + (cluster.members.length === 1 ? '' : 'a');
            }
            if (detailSum) {
                detailSum.textContent = 'Zbir: nulta ' + fmtMoney(cluster.base)
                    + ' · FI ' + (cluster.margin_label || '—')
                    + ' · sa FI ' + fmtMoney(cluster.fi);
            }
            detailBody.replaceChildren();
            cluster.members
                .slice()
                .sort(function (a, b) {
                    return String(a.label).localeCompare(String(b.label), 'sr');
                })
                .forEach(function (member) {
                    const tr = document.createElement('tr');
                    const tdLabel = document.createElement('td');
                    tdLabel.textContent = member.label;
                    const tdSheet = document.createElement('td');
                    tdSheet.className = 'small text-muted';
                    tdSheet.textContent = member.sheet || '—';
                    const tdBase = document.createElement('td');
                    tdBase.className = 'text-end text-nowrap';
                    tdBase.textContent = fmtMoney(member.base);
                    const tdPct = document.createElement('td');
                    tdPct.className = 'text-center text-nowrap';
                    tdPct.textContent = formatFiMargins([member]);
                    if (member.margin_tip) tdPct.title = member.margin_tip;
                    const tdFi = document.createElement('td');
                    tdFi.className = 'text-end text-nowrap';
                    tdFi.textContent = fmtMoney(member.fi);
                    const tdAct = document.createElement('td');
                    renderMemberActions(tdAct, member, cluster);
                    tr.appendChild(tdLabel);
                    tr.appendChild(tdSheet);
                    tr.appendChild(tdBase);
                    tr.appendChild(tdPct);
                    tr.appendChild(tdFi);
                    tr.appendChild(tdAct);
                    detailBody.appendChild(tr);
                });
        }

        function draw() {
            clusters = buildClusters(rows, mode, excluded, assignments);
            const series = {
                labels: clusters.map(function (c) {
                    const n = c.members.length;
                    const name = n > 1 ? (c.label + ' (' + n + ')') : c.label;
                    const fiLabel = c.margin_label && c.margin_label !== '—' ? (' · ' + c.margin_label) : '';
                    return name + fiLabel;
                }),
                base: clusters.map(function (c) { return Math.round(c.base * 100) / 100; }),
                fi: clusters.map(function (c) { return Math.round(c.fi * 100) / 100; })
            };
            const chartWrap = root.querySelector('.js-oc-fi-chart-canvas-wrap') || canvas.parentElement;
            if (chartWrap) {
                const rowPx = 56;
                const needed = Math.max(clusters.length, 1) * rowPx + 100;
                const viewport = Math.max(320, Math.floor(window.innerHeight - 180));
                chartWrap.style.height = Math.max(needed, Math.min(viewport, Math.max(needed, viewport * 0.85))) + 'px';
            }
            const cfg = {
                type: 'bar',
                data: {
                    labels: series.labels,
                    datasets: [
                        {
                            label: 'Nulta cena',
                            data: series.base,
                            backgroundColor: 'rgba(108, 117, 125, 0.75)',
                            borderWidth: 0,
                            categoryPercentage: 0.78,
                            barPercentage: 0.92
                        },
                        {
                            label: 'Sa FI',
                            data: series.fi,
                            backgroundColor: 'rgba(13, 110, 253, 0.8)',
                            borderWidth: 0,
                            categoryPercentage: 0.78,
                            barPercentage: 0.92
                        }
                    ]
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    layout: { padding: { top: 8, bottom: 8, left: 4, right: 12 } },
                    onClick: function (evt, elements) {
                        if (!elements || !elements.length) return;
                        const idx = elements[0].index;
                        if (idx == null || !clusters[idx]) return;
                        showDetail(clusters[idx]);
                    },
                    scales: {
                        x: {
                            ticks: {
                                callback: function (v) { return fmtMoney(v); },
                                font: { size: 13 }
                            }
                        },
                        y: {
                            ticks: {
                                autoSkip: false,
                                font: { size: 14 },
                                padding: 10
                            },
                            grid: { drawTicks: true }
                        }
                    },
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: { padding: 18, font: { size: 13 }, boxWidth: 14, boxHeight: 14 }
                        },
                        tooltip: {
                            bodyFont: { size: 13 },
                            titleFont: { size: 14 },
                            padding: 12,
                            callbacks: {
                                afterBody: function (items) {
                                    if (!items || !items.length) return [];
                                    const idx = items[0].dataIndex;
                                    const cluster = clusters[idx];
                                    if (!cluster) return [];
                                    const lines = ['FI: ' + (cluster.margin_label || '—'), 'Nazivi u zbiru:'];
                                    cluster.members.slice(0, 8).forEach(function (m) {
                                        lines.push('• ' + m.label + (m.sheet ? ' (' + m.sheet + ')' : '')
                                            + ' · FI ' + formatFiMargins([m]));
                                    });
                                    if (cluster.members.length > 8) {
                                        lines.push('… +' + (cluster.members.length - 8) + ' još');
                                    }
                                    lines.push('Klikni traku za listu, uklanjanje ili prebacivanje.');
                                    return lines;
                                },
                                label: function (ctx) {
                                    return (ctx.dataset.label || '') + ': ' + fmtMoney(ctx.parsed.x);
                                }
                            }
                        }
                    }
                }
            };
            if (chart) {
                chart.data = cfg.data;
                chart.options = cfg.options;
                chart.update();
            } else {
                chart = new Chart(canvas, cfg);
            }
            if (openKey) {
                const still = clusters.find(function (c) { return c.key === openKey; });
                if (still) showDetail(still);
                else hideDetail();
            }
        }

        root.querySelectorAll('.js-oc-fi-chart-mode').forEach(function (btn) {
            btn.addEventListener('click', function () {
                root.querySelectorAll('.js-oc-fi-chart-mode').forEach(function (b) { b.classList.remove('active'); });
                btn.classList.add('active');
                mode = btn.getAttribute('data-mode') || 'merged';
                hideDetail();
                draw();
            });
        });
        const restoreBtn = root.querySelector('.js-oc-fi-chart-restore');
        if (restoreBtn) {
            restoreBtn.addEventListener('click', function () {
                excluded.clear();
                assignments.clear();
                draw();
            });
        }
        const closeBtn = root.querySelector('.js-oc-fi-chart-detail-close');
        if (closeBtn) closeBtn.addEventListener('click', hideDetail);

        function refreshChart() {
            draw();
            if (chart) {
                try { chart.resize(); } catch (e) { /* ignore */ }
            }
        }

        const modalEl = root.closest('.modal');
        if (modalEl) {
            modalEl.addEventListener('shown.bs.modal', refreshChart);
            // Ne crtaj dok je modal sakriven — canvas nema dimenzije.
            if (modalEl.classList.contains('show')) refreshChart();
        } else {
            refreshChart();
        }
    }

    function bootAll() {
        document.querySelectorAll('[data-oc-group-chart]').forEach(bootChart);
    }

    ensureChartJs(bootAll);
})();
</script>
@endsection
