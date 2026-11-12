@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container" style="max-width: 980px;">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h2 class="fw-bold mb-1">{{ !empty($fromProjectPredmer) ? 'Priprema predmera' : (($tender ?? null) ? 'Analiza ponuda' : 'Novo poređenje ponuda') }}</h2>
            <p class="text-muted small mb-0">
                @if($tender) Tender: <strong>{{ $tender->name }}</strong> @endif
                @if($project) · Projekat: <strong>{{ $project->name }}</strong> @endif
                @if(!($hasContext ?? false))
                    Bez tendera / projekta — <strong>ručno dodaj dokumente</strong> (upload ili Drive).
                @endif
            </p>
        </div>
        <a href="{{ route('offer-comparison.index', array_filter(['tender_id' => $tenderId, 'project_id' => $projectId])) }}"
           class="btn btn-outline-secondary btn-sm">← Nazad</a>
        @if($project && \App\Support\UserRoleAccess::canPreparePredmer(auth()->user()))
            <a href="{{ route('dinamika.predmer-prepare', $project) }}" class="btn btn-outline-primary btn-sm">
                Kategorije i dinamika
            </a>
        @endif
    </div>

    @if(!empty($fromProjectPredmer) && $project)
        <div class="alert alert-light border small mb-3">
            Ovde birate dokumente finalne verzije i ponude za uparivanje.
            Dodavanje kategorija (nova grupa radova, šifra i naziv) i veza stavki sa dinamikom izvođenja su na
            <a href="{{ route('dinamika.predmer-prepare', $project) }}">pripremi predmera</a>
            i na
            <a href="{{ route('dinamika.manage', $project) }}">dinamici izvođenja</a>.
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('offer-comparison.store') }}" enctype="multipart/form-data" id="oc-form">
        @csrf
        <input type="hidden" name="tender_id" value="{{ $tenderId }}">
        <input type="hidden" name="project_id" value="{{ $projectId ?? $project?->id }}">
        <input type="hidden" name="grupa_radova_id" id="oc-grupa-hidden" value="{{ old('grupa_radova_id', $grupaId) }}">
        <input type="hidden" name="continue_without_predmer" id="oc-continue-without-predmer" value="0">
        <input type="hidden" name="predmer_file_selection" value="1">
        @if(!empty($fromProjectPredmer))
            <input type="hidden" name="predmer_projekat" value="1">
        @endif

        <div class="card mb-3" id="oc-predmer-card">
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Naslov</label>
                    <input type="text" name="title" class="form-control" value="{{ old('title') }}"
                           placeholder="npr. Zemljani radovi — 3 ponude">
                </div>

                <h6 class="fw-semibold">{{ !empty($fromProjectPredmer) ? 'Finalna verzija dokumenata tendera' : 'Predmer investitora' }} @if($tender ?? null)<span class="text-danger">*</span>@else<span class="text-muted fw-normal small">— opciono</span>@endif</h6>
                @if(!empty($fromProjectPredmer))
                    @if($tenderPredmerError)
                        <div class="alert alert-warning py-2 small mb-2">{{ $tenderPredmerError }}</div>
                    @elseif(($tenderPredmerFiles ?? []) === [])
                        <div class="alert alert-warning py-2 small mb-0">
                            U finalnoj verziji tendera nema Excel ili PDF dokumenata.
                            @if(!empty($finalVersion['folder']))
                                Folder: <code>{{ $finalVersion['folder'] }}</code>
                            @endif
                        </div>
                    @else
                        <p class="small text-muted mb-2">
                            @if(!empty($finalVersion['prihvacena']))
                                Prihvaćena ponuda
                            @else
                                Poslednja verzija ponude
                            @endif
                            @if(!empty($finalVersion['verzija_br']))
                                (Ponuda_{{ $finalVersion['verzija_br'] }})
                            @endif
                            · {{ $finalVersion['folder'] ?? '' }}
                        </p>
                        @php
                            $oldPredmerIds = array_map('strval', (array) old('predmer_file_ids', []));
                            $predmerSelectionSubmitted = old('predmer_file_selection') === '1';
                        @endphp
                        <div class="border rounded p-2 mb-2" style="max-height: 280px; overflow: auto;">
                            @foreach($tenderPredmerFiles as $doc)
                                <div class="form-check">
                                    <input class="form-check-input js-final-doc" type="checkbox" name="predmer_file_ids[]"
                                           value="{{ $doc['file_id'] }}" id="final-doc-{{ $loop->index }}"
                                           @checked(!$predmerSelectionSubmitted || in_array((string) $doc['file_id'], $oldPredmerIds, true))>
                                    <label class="form-check-label" for="final-doc-{{ $loop->index }}">
                                        <a href="{{ $doc['url'] }}" target="_blank" rel="noopener">{{ $doc['name'] }}</a>
                                    </label>
                                </div>
                            @endforeach
                        </div>
                        <div class="small text-muted mb-2">Označite dokumente koji ulaze u poređenje. Excel i PDF iz ove verzije.</div>
                    @endif
                    <div class="row g-2 mb-2 mt-1">
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold">Lokalni predmer (Excel / PDF) @if(($tenderPredmerFiles ?? []) === [])<span class="text-danger">*</span>@endif</label>
                            <input type="file" name="predmer_files[]" id="oc-predmer-file" class="form-control" multiple
                                   accept=".xlsx,.xls,.xlsm,.csv,.pdf"
                                   @if(($tenderPredmerFiles ?? []) === []) required @endif>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small">Drive link (opciono — ne mora)</label>
                            <input type="text" name="predmer_drive_url" id="oc-predmer-url" class="form-control"
                                   value="{{ old('predmer_drive_url') }}"
                                   placeholder="https://drive.google.com/file/d/.../view">
                        </div>
                    </div>
                    <div class="small text-muted">Lokalni fajl se čuva samo u analizi, ne na Google Drive.</div>
                @elseif($tender ?? null)
                    @if($tenderPredmerError)
                        <div class="alert alert-warning py-2 small mb-2">{{ $tenderPredmerError }}</div>
                    @endif
                    @if(($tenderPredmerFiles ?? []) !== [])
                        @php
                            $oldPredmerIds = array_map('strval', (array) old('predmer_file_ids', []));
                            $predmerSelectionSubmitted = old('predmer_file_selection') === '1';
                        @endphp
                        <p class="small text-muted mb-2">
                            Dokumenti iz tenderske dokumentacije
                            ({{ count($tenderPredmerFiles) }} Excel). Označi samo one koje želiš u poređenje —
                            manje fajlova = brže učitavanje pri velikom broju pozicija.
                        </p>
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="oc-predmer-select-all">Izaberi sve</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="oc-predmer-select-none">Poništi izbor</button>
                        </div>
                        <div id="oc-tender-predmer-list" class="border rounded p-2 mb-2" style="max-height: 280px; overflow: auto;">
                            @foreach($tenderPredmerFiles as $doc)
                                <div class="form-check">
                                    <input class="form-check-input js-final-doc" type="checkbox" name="predmer_file_ids[]"
                                           value="{{ $doc['file_id'] }}" id="tender-doc-{{ $loop->index }}"
                                           @checked(!$predmerSelectionSubmitted || in_array((string) $doc['file_id'], $oldPredmerIds, true))>
                                    <label class="form-check-label" for="tender-doc-{{ $loop->index }}">
                                        <a href="{{ $doc['url'] }}" target="_blank" rel="noopener">{{ $doc['name'] }}</a>
                                        @if(!empty($doc['path']))
                                            <span class="text-muted small">· {{ $doc['path'] }}</span>
                                        @endif
                                    </label>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="alert alert-info py-2 small mb-2">
                            U tenderskoj dokumentaciji nema Excel predmera na Drive-u —
                            <strong>nije problem</strong>: okači lokalni Excel ispod. Ne mora na Drive.
                        </div>
                    @endif
                    <div class="row g-2 mb-2">
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold">Lokalni predmer (Excel / PDF) @if(($tenderPredmerFiles ?? []) === [])<span class="text-danger">*</span>@endif</label>
                            <input type="file" name="predmer_files[]" id="oc-predmer-file" class="form-control" multiple
                                   accept=".xlsx,.xls,.xlsm,.csv,.pdf"
                                   @if(($tenderPredmerFiles ?? []) === []) required @endif>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small">Drive link (opciono — ne mora)</label>
                            <input type="text" name="predmer_drive_url" id="oc-predmer-url" class="form-control"
                                   value="{{ old('predmer_drive_url') }}"
                                   placeholder="https://drive.google.com/file/d/.../view">
                        </div>
                    </div>
                    <div class="small text-muted">
                        Lokalni fajl se čuva samo u analizi, ne na Google Drive. Više fajlova — pozicije se spajaju.
                    </div>
                @else
                <div class="row g-2 mb-2">
                    <div class="col-md-7">
                        <label class="form-label small">Drive link ili file ID (opciono)</label>
                        <input type="text" name="predmer_drive_url" id="oc-predmer-url" class="form-control"
                               value="{{ old('predmer_drive_url') }}"
                               placeholder="https://drive.google.com/file/d/.../view">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small">Lokalni Excel / PDF sa računara</label>
                        <input type="file" name="predmer_files[]" id="oc-predmer-file" class="form-control" multiple
                               accept=".xlsx,.xls,.xlsm,.csv,.pdf">
                    </div>
                </div>
                <div class="small text-muted">
                    Ako ne dodaš predmer, pri potvrdi možeš nastaviti sa priloženim lokalnim ponudama (prva = osnova).
                    Više fajlova — pozicije se spajaju. Drive nije obavezan.
                </div>
                @endif
            </div>
        </div>

        @if($hasContext ?? false)
        <div class="card mb-3">
            <div class="card-body">
                <h6 class="fw-semibold mb-3">Okačene ponude sa liste upita <span class="text-muted fw-normal small">{{ !empty($fromProjectPredmer) ? '(sa datuma tendera, status Dobijen)' : '(pristigle ponude)' }}</span></h6>
                @if(!empty($dobijenNotice))
                    <div class="alert alert-light border py-2 small">{{ $dobijenNotice }}</div>
                @endif

                <div class="mb-3">
                    <label class="form-label">Pretraga po kategoriji radova</label>
                    <select id="oc-kategorija" class="form-select" style="width:100%;">
                        <option value="">Sve kategorije</option>
                        @forelse($grupeZaFilter as $g)
                            <option value="{{ $g->id }}" @selected((string)old('grupa_radova_id', $grupaId) === (string)$g->id)>
                                {{ $g->sifra ? $g->sifra.' — ' : '' }}{{ $g->naziv }}
                            </option>
                        @empty
                        @endforelse
                    </select>
                    <div class="form-text">
                        @if($grupeZaFilter->isEmpty())
                            Nema kategorija na okačenim dokumentima ponuda za ovaj tender/projekat.
                        @else
                            Prikazane su samo kategorije koje su dodate na okačene dokumente ponuda.
                        @endif
                    </div>
                </div>

                <div class="mb-2">
                    <label class="form-label">Izaberi ponude sa liste upita</label>
                    <select name="selected_dokument_ids[]" id="oc-ponude" class="form-select" multiple style="width:100%;">
                        @foreach($listaDocs as $doc)
                            <option value="{{ $doc['dokument_id'] }}"
                                    data-grupa-ids="{{ implode(',', $doc['grupa_ids'] ?? []) }}"
                                    data-excel="{{ !empty($doc['is_excel']) ? '1' : '0' }}"
                                    @selected(in_array((int) $doc['dokument_id'], array_map('intval', old('selected_dokument_ids', $preselectedDokumentIds ?? [])), true))>
                                {{ $doc['option_label'] }}
                            </option>
                        @endforeach
                    </select>
                    <div class="form-text" id="oc-ponude-hint">
                        @php
                            $allCount = $listaDocs->count();
                            $preCount = count($preselectedDokumentIds ?? []);
                        @endphp
                        @if($allCount === 0)
                            Nema okačenih dokumenata na listi upita — dodaj ponude ručno ispod.
                        @else
                            Sa liste upita: {{ $allCount }} dokument(a). PDF ponuda se ne unosi.
                            @if($preCount > 0)
                                · unapred izabrano {{ $preCount }} (maks. 15).
                            @else
                                · izaberi jednu ili više ponuda.
                            @endif
                            · Ponude već uključene u analizu sa neobjavljenim izlaznim draftom nisu u listi.
                        @endif
                    </div>
                </div>
            </div>
        </div>
        @else
            <input type="hidden" id="oc-ponude" value="">
            <div class="alert alert-info small">
                Nisi vezala tender/projekat — <strong>obavezno ručno dodaj dokumente</strong> ispod (bar jednu ponudu: upload ili Drive).
            </div>
        @endif

        <div class="card mb-3 border-primary">
            <div class="card-header d-flex justify-content-between align-items-center bg-primary-subtle">
                <strong>Ponude — lokalni fajlovi / Drive @if(!($hasContext ?? false))<span class="text-danger">*</span>@endif</strong>
                <button type="button" class="btn btn-sm btn-primary" id="oc-add-bid">+ Dodaj dokument</button>
            </div>
            <div class="card-body">
                <p class="small text-muted mb-2">
                    Okači Excel sa računara (bez Drive-a) ili Drive link. Tip angažovanja: rad / materijal / rad+materijal.
                </p>
                <div id="oc-bids"></div>
            </div>
            <div class="card-footer small text-muted">
                @if($tender ?? null)
                    Ponude nisu obavezne. Predmer investitora se otvara u gridu i pre pristiglih ponuda.
                @elseif($hasContext ?? false)
                    Bar jedan dokument: izbor sa liste, lokalni Excel upload ili Google Drive link.
                @else
                    Obavezno bar jedan dokument: lokalni Excel upload ili Google Drive link.
                @endif
            </div>
        </div>

        <div class="d-flex gap-2 justify-content-end">
            <button type="submit" class="btn btn-primary" id="oc-submit-btn">{{ (($tender ?? null) && count($preselectedDokumentIds ?? []) === 0) ? 'Otvori predmer' : 'Uporedi sada' }}</button>
        </div>
    </form>
</div>

{{-- Dijalog: nema predmera (samo bez tendera može nastaviti bez) --}}
<div class="modal fade" id="ocPredmerModal" tabindex="-1" aria-labelledby="ocPredmerModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="ocPredmerModalLabel">
                    @if($tender ?? null) Predmer investitora je obavezan @else Nema osnovnog predmera @endif
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                @if($tender ?? null)
                    <p class="mb-0">Nema predmera. Okači <strong>lokalni Excel</strong> u polje „Lokalni predmer” (Drive nije potreban), pa potvrdi ponovo.</p>
                @else
                    <p class="mb-2">Nisi dodao/la predmer (Drive link ili Excel upload).</p>
                    <p class="mb-0 text-muted small">
                        Možeš dodati osnovni predmer za analizu, ili nastaviti sa priloženim ponudama —
                        tada se <strong>prva izabrana ponuda</strong> koristi kao osnova za poređenje.
                    </p>
                @endif
            </div>
            <div class="modal-footer flex-column flex-sm-row gap-2">
                <button type="button" class="btn btn-outline-primary w-100 w-sm-auto" id="oc-modal-add-predmer">
                    Dodaj osnovni predmer za analizu
                </button>
                @unless($tender ?? null)
                <button type="button" class="btn btn-primary w-100 w-sm-auto" id="oc-modal-continue-offers">
                    Nastavi sa priloženim ponudama
                </button>
                @endunless
            </div>
        </div>
    </div>
</div>

<template id="oc-bid-template">
    <div class="border rounded p-3 mb-2 oc-bid-row">
        <input type="hidden" name="bids[__I__][selected]" value="1">
        <div class="row g-2">
            <div class="col-md-3">
                <label class="form-label small">Oznaka</label>
                <input type="text" name="bids[__I__][label]" class="form-control form-control-sm" value="Ponuda">
            </div>
            <div class="col-md-3">
                <label class="form-label small">Partner (opciono)</label>
                <select name="bids[__I__][poslovni_partner_id]" class="form-select form-select-sm">
                    <option value="">—</option>
                    @foreach($partners as $p)
                        <option value="{{ $p->id }}">{{ $p->naziv }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small">Tip angažovanja</label>
                <select name="bids[__I__][tip_angazovanja]" class="form-select form-select-sm">
                    @foreach(\App\Models\ListaPonuda::tipAngazovanjaOptions() as $tipVal => $tipLabel)
                        <option value="{{ $tipVal }}" @selected($tipVal === 'rad')>{{ $tipLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small">Lokalni Excel</label>
                <input type="file" name="bids[__I__][file]" class="form-control form-control-sm" accept=".xlsx,.xls,.xlsm,.csv,.pdf">
            </div>
            <div class="col-12">
                <label class="form-label small">Drive link (opciono ako ima lokalni fajl)</label>
                <input type="text" name="bids[__I__][drive_url]" class="form-control form-control-sm" placeholder="https://drive.google.com/file/d/...">
            </div>
        </div>
    </div>
</template>

<style>
    #oc-kategorija + .select2-container .select2-selection--single,
    #oc-ponude + .select2-container .select2-selection--multiple {
        min-height: 38px;
    }
    #oc-ponude + .select2-container .select2-selection--multiple .select2-selection__choice {
        white-space: normal;
    }
</style>

<script>
(function () {
    const hasContext = @json((bool) ($hasContext ?? false));
    const hasTender = @json((bool) ($tender ?? null));
    const fromProjectPredmer = @json((bool) ($fromProjectPredmer ?? false));
    const tenderPredmerCount = @json(count($tenderPredmerFiles ?? []));
    const allDocs = @json(($listaDocs ?? collect())->values());
    const preselectedIds = @json(array_map('strval', $preselectedDokumentIds ?? []));
    const $kat = $('#oc-kategorija');
    const $ponude = $('#oc-ponude');
    const $grupaHidden = $('#oc-grupa-hidden');
    const hint = document.getElementById('oc-ponude-hint');

    if (hasContext && $kat.length && $.fn.select2) {
        $kat.select2({
            placeholder: 'Pretraži kategoriju radova…',
            allowClear: true,
            width: '100%',
            language: {
                noResults: function () { return 'Nema kategorije'; },
                searching: function () { return 'Pretraga…'; }
            }
        });

        $ponude.select2({
            placeholder: 'Izaberi okačene ponude…',
            allowClear: true,
            width: '100%',
            closeOnSelect: false,
            language: {
                noResults: function () { return 'Nema ponuda za izabranu kategoriju'; },
                searching: function () { return 'Pretraga…'; }
            }
        });

        if (preselectedIds && preselectedIds.length && (!$ponude.val() || !$ponude.val().length)) {
            $ponude.val(preselectedIds).trigger('change');
        }

        function rebuildPonude(grupaId) {
            const selected = ($ponude.val() || []).map(String);
            const filtered = !grupaId
                ? allDocs
                : allDocs.filter(function (d) {
                    const ids = (d.grupa_ids || []).map(String);
                    return ids.indexOf(String(grupaId)) !== -1;
                });

            $ponude.empty();
            filtered.forEach(function (doc) {
                const opt = new Option(doc.option_label, String(doc.dokument_id), false, selected.indexOf(String(doc.dokument_id)) !== -1);
                $ponude.append(opt);
            });
            $ponude.trigger('change');

            if (hint) {
                if (!allDocs.length) {
                    hint.textContent = 'Nema okačenih dokumenata — dodaj ponude ručno ispod.';
                } else if (!filtered.length) {
                    hint.textContent = 'Nema okačenih ponuda za izabranu kategoriju.';
                } else {
                    const excelN = filtered.filter(function (d) { return d.is_excel; }).length;
                    hint.textContent = 'Prikazano ' + filtered.length + ' od ' + allDocs.length
                        + ' dokumenata sa liste upita (Excel: ' + excelN + ').';
                }
            }
        }

        $kat.on('change', function () {
            const gid = $kat.val() || '';
            $grupaHidden.val(gid);
            rebuildPonude(gid);
        });

        if ($kat.val()) {
            rebuildPonude($kat.val());
        }
    }

    // manual bids
    const wrap = document.getElementById('oc-bids');
    const tpl = document.getElementById('oc-bid-template');
    const btn = document.getElementById('oc-add-bid');
    let manualIdx = 100;

    function addBidRow(label) {
        if (!wrap || !tpl) return;
        const html = tpl.innerHTML.replaceAll('__I__', String(manualIdx++));
        wrap.insertAdjacentHTML('beforeend', html);
        const last = wrap.querySelector('.oc-bid-row:last-child input[name*="[label]"]');
        if (last) last.value = label || ('Ponuda ' + String.fromCharCode(65 + Math.max(0, manualIdx - 101)));
    }

    if (wrap && tpl && btn) {
        btn.addEventListener('click', function () {
            addBidRow();
        });
        // Always offer at least one local-upload row so analysis can start without Drive.
        addBidRow('Ponuda A');
        if (!hasContext) {
            addBidRow('Ponuda B');
        }
    }

    // Predmer dijalog
    const form = document.getElementById('oc-form');
    const continueInput = document.getElementById('oc-continue-without-predmer');
    const predmerUrl = document.getElementById('oc-predmer-url');
    const predmerFile = document.getElementById('oc-predmer-file');
    const predmerCard = document.getElementById('oc-predmer-card');
    const modalEl = document.getElementById('ocPredmerModal');
    let allowSubmit = false;
    let predmerModal = null;

    function hasPredmerUploadOrLink() {
        const url = (predmerUrl && predmerUrl.value || '').trim();
        const hasFile = predmerFile && predmerFile.files && predmerFile.files.length > 0;
        return url !== '' || hasFile;
    }

    function hasPredmer() {
        if (fromProjectPredmer || hasTender) {
            return document.querySelectorAll('.js-final-doc:checked').length > 0 || hasPredmerUploadOrLink();
        }
        return hasPredmerUploadOrLink();
    }

    const btnPredmerAll = document.getElementById('oc-predmer-select-all');
    const btnPredmerNone = document.getElementById('oc-predmer-select-none');
    if (btnPredmerAll) {
        btnPredmerAll.addEventListener('click', function () {
            document.querySelectorAll('#oc-tender-predmer-list .js-final-doc').forEach(function (el) { el.checked = true; });
        });
    }
    if (btnPredmerNone) {
        btnPredmerNone.addEventListener('click', function () {
            document.querySelectorAll('#oc-tender-predmer-list .js-final-doc').forEach(function (el) { el.checked = false; });
        });
    }

    function hasAnyOffers() {
        if (hasContext && $ponude.length && $ponude.is('select')) {
            const selected = ($ponude.val() || []);
            if (selected.length > 0) return true;
        }
        if (!wrap) return false;
        const rows = wrap.querySelectorAll('.oc-bid-row');
        for (let i = 0; i < rows.length; i++) {
            const drive = rows[i].querySelector('input[name*="[drive_url]"]');
            const file = rows[i].querySelector('input[name*="[file]"]');
            if ((drive && drive.value.trim()) || (file && file.files && file.files.length)) {
                return true;
            }
        }
        return false;
    }

    if (form && modalEl && typeof bootstrap !== 'undefined') {
        predmerModal = new bootstrap.Modal(modalEl);

        form.addEventListener('submit', function (e) {
            if (allowSubmit) {
                allowSubmit = false;
                return;
            }
            if (!hasAnyOffers() && !(hasTender && tenderPredmerCount > 0)) {
                e.preventDefault();
                alert('Dodaj bar jedan dokument ponude (upload ili Drive link)' + (hasContext ? ', ili izaberi sa liste.' : '.'));
                const bidsCard = wrap && wrap.closest('.card');
                if (bidsCard) bidsCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }
            if (hasPredmer() || (!hasTender && continueInput && continueInput.value === '1')) {
                return;
            }
            e.preventDefault();
            if (fromProjectPredmer || hasTender) {
                alert('Izaberi dokument sa liste ili okači lokalni Excel / PDF predmer sa računara (Drive nije obavezan).');
                if (predmerCard) {
                    predmerCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                if (predmerFile) predmerFile.focus();
                return;
            }
            if (continueInput) continueInput.value = '0';
            predmerModal.show();
        });

        const btnAdd = document.getElementById('oc-modal-add-predmer');
        const btnContinue = document.getElementById('oc-modal-continue-offers');

        if (btnAdd) {
            btnAdd.addEventListener('click', function () {
                predmerModal.hide();
                if (predmerCard) {
                    predmerCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    predmerCard.classList.add('border', 'border-primary');
                    setTimeout(function () { predmerCard.classList.remove('border', 'border-primary'); }, 2500);
                }
                if (predmerUrl) predmerUrl.focus();
            });
        }

        if (btnContinue && !hasTender) {
            btnContinue.addEventListener('click', function () {
                if (continueInput) continueInput.value = '1';
                predmerModal.hide();
                allowSubmit = true;
                form.requestSubmit();
            });
        }
    }
})();
</script>
@endsection
