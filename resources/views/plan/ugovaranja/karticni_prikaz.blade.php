@extends('layouts.app')
@include('layouts.navigation')
@section('content')
@php $canSeeMoney = auth()->user()?->canSeeFinanceSensitiveValues() ?? false; @endphp

<div style="margin-left: 50px; margin-right:30px !important;" class="row">
    <table id="planUgovaranjaTable" class="table table-bordered" style="margin-bottom: 0px !important;">
        <tr>
            <td style="width: 150px; text-align:center;" rowspan="3">
                <img src="{{ $companyBrandLogo ?? asset('images/SC_logo_crna_slova.png') }}" alt="{{ $companyBrandName ?? 'Logo' }}" style="max-width:140px;max-height:72px;object-fit:contain;">
                <input type="hidden" name="logo" value="{{ $companyBrandLogo ?? asset('images/SC_logo_crna_slova.png') }}">
                <input type="hidden" name="project_name" value="{{ $project->name }}">
                <input type="hidden" name="project_id" value="{{ $project->id }}">
                <input type="hidden" name="verzija_br" value="{{ $maxVerzija }}">
            </td>
            <td>{{ $companyBrandName ?? 'Structura Concept' }}</td>
        </tr>
        <tr>
            <td>PLAN UGOVARANJA</td>
        </tr>
        <tr>
            <td>PROJEKAT: <strong>{{ $project->name }}</strong></td>
        </tr>
    </table>

    <div class="mb-3">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <label class="mb-0"><strong>Verzije dinamike:</strong></label>
                <select class="form-select form-select-sm d-inline-block" id="planVerzijaSelect" style="width:auto; display:inline-block; margin-left:8px;">
                    @php $currentVersion = $selectedVerzija ?? $maxVerzija; @endphp
                    @if(!empty($versions))
                        @foreach($versions as $v)
                            <option value="{{ $v }}" {{ $v == $currentVersion ? 'selected' : '' }}>Verzija {{ $v }} {{ $v == max($versions) ? '(Poslednja)' : '' }}</option>
                        @endforeach
                    @else
                        <option value="{{ $currentVersion }}">Verzija {{ $currentVersion ?? 1 }}</option>
                    @endif
                </select>
                @if(!empty($versionInfo))
                    <div class="mt-2 small text-muted d-inline-block" style="margin-left:12px;">
                        @if($versionInfo->import_date)
                            <div><i class="bi bi-calendar3"></i> {{ $versionInfo->import_date->format('d.m.Y H:i') }}</div>
                        @endif
                        @if($versionInfo->import_file_name)
                            <div class="d-flex align-items-center gap-1">
                                <i class="bi bi-file-earmark-excel"></i>
                                <span>{{ Str::limit($versionInfo->import_file_name, 40) }}</span>
                                @if(!empty($versionInfo->import_file_google_id))
                                    <a href="https://drive.google.com/file/d/{{ $versionInfo->import_file_google_id }}/view" target="_blank" class="btn btn-sm btn-link p-0" title="Pogledaj fajl na Google Drive">
                                        <i class="bi bi-box-arrow-up-right"></i>
                                    </a>
                                @endif
                            </div>
                        @endif
                    </div>
                @endif
            </div>
            @if(!empty($missingItems) && count($missingItems) > 0)
                <div>
                    <button class="btn btn-sm btn-danger" type="button" data-bs-toggle="collapse" data-bs-target="#missingItemsCollapse" aria-expanded="false">
                        🔔 Nedostajuće stavke ({{ count($missingItems) }})
                    </button>
                </div>
            @endif
        </div>

        @if(!empty($missingItems) && count($missingItems) > 0)
            <div class="collapse mt-2" id="missingItemsCollapse">
                <div class="card card-body">
                    <h6>Nedostajuće stavke u verziji {{ $selectedVerzija ?? $maxVerzija }}</h6>
                    <ul class="mb-0">
                        @foreach($missingItems as $m)
                            <li>
                                @if($m['sifra']) <strong>{{ $m['sifra'] }}</strong> - @endif
                                {{ $m['grupa'] ?? $m['opis'] ?? 'N/A' }}
                                <small class="text-muted">(@if($m['created_at']) {{ \Carbon\Carbon::parse($m['created_at'])->format('d.m.Y H:i') }} @endif)</small>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif
    </div>

    @include('plan.ugovaranja.filteri')

    @php
        $izlaznaBoq = $izlaznaBoq ?? null;
        $hasIzlaznaPonuda = !empty($izlaznaBoq['ponuda']);
        $hasIzlaznaFiles = ($izlaznaBoq['predmer']['exists'] ?? false)
            || ($izlaznaBoq['predracun']['exists'] ?? false)
            || ($izlaznaBoq['zip']['exists'] ?? false);
    @endphp
    <div class="mb-3 p-3 border rounded bg-white">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <strong>Predmer / predračun iz izlazne ponude</strong>
                <div class="small text-muted">
                    @if($hasIzlaznaPonuda)
                        Prihvaćena izlazna v{{ $izlaznaBoq['ponuda']->verzija_br ?? '?' }}
                        @if($hasIzlaznaFiles)
                            · fajlovi dostupni
                        @else
                            · fajlovi nisu na disku (proverite Drive/ZIP)
                        @endif
                    @else
                        Nema prihvaćene izlazne tenderske ponude za ovaj projekat.
                    @endif
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <form method="POST" action="{{ route('project.izlazna-boq.import', $project) }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-primary"
                        @disabled(! $hasIzlaznaPonuda || ! $hasIzlaznaFiles)
                        onclick="return confirm('Uvesti predmer/predračun iz prihvaćene izlazne ponude u projekat?');">
                        Uvezi iz izlazne
                    </button>
                </form>
                @if($project->tender_id)
                    <a href="{{ route('offer-comparison.create', ['project_id' => $project->id, 'tender_id' => $project->tender_id, 'predmer_projekat' => 1]) }}"
                       class="btn btn-sm btn-outline-dark">
                        Analiza ponuda
                    </a>
                @else
                    <a href="{{ route('offer-comparison.create', ['project_id' => $project->id]) }}"
                       class="btn btn-sm btn-outline-dark">
                        Analiza ponuda
                    </a>
                @endif
                <a href="{{ route('dinamika.predmer-prepare', $project) }}" class="btn btn-sm btn-outline-secondary">
                    Priprema predmera
                </a>
            </div>
        </div>
    </div>

    <div style="overflow:hidden">
        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if(session('warning'))
            <div class="alert alert-warning" style="white-space: pre-line;">{{ session('warning') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        <form id="planMainForm" method="POST" action="{{ route('plan-ugovaranja.store') }}" enctype="multipart/form-data">
            @csrf
            {{-- Hidden fields required for export/template generation --}}
            <input type="hidden" name="logo" value="{{ $companyBrandLogo ?? asset('images/SC_logo_crna_slova.png') }}">
            <input type="hidden" name="project_name" value="{{ $project->name }}">
            <input type="hidden" name="project_id" value="{{ $project->id }}">
            <input type="hidden" name="verzija_br" value="{{ $maxVerzija }}">

            <div class="col-12" style="float:left; padding-left:10px; padding-right:10px;">
                <div class="mb-3">
                    <div class="form-check d-inline-block" style="background-color: white; padding:5px 35px; border:1px solid #ddd; border-radius:5px;">
                        <input type="checkbox" class="form-check-input" id="exportCheck" name="export" value="1">
                        <label class="form-check-label" for="exportCheck">Preuzmi Excel</label>
                    </div>
                    <button type="submit" id="mainSaveBtn" class="btn btn-sm btn-warning btn-outline-dark ml-3">Sačuvaj izmene</button>
                    <!--  Izvoz šablona (Excel)  -->

                    <a href="{{ route('plan-ugovaranja.gantt-view', $project) }}" class="btn btn-sm btn-outline-dark ml-2">
                        📊 Gantt prikaz
                    </a>
                    <a href="{{ route('plan-ugovaranja.analiza-pokrivanja', $project) }}" class="btn btn-sm btn-outline-dark ml-2">
                        📈 Analiza pokrivanja
                    </a>
                    <a href="{{ route('uputstvo.plan-ugovaranja') }}" class="btn btn-sm btn-warning btn-outline-dark ml-2" target="_blank" 
                       data-bs-toggle="tooltip" title="Uputstvo za Plan Ugovaranja">
                        📖 Uputstvo
                    </a>
                    <a href="{{ route('uputstvo.realizacija-predmer-analiza-ugovor') }}" class="btn btn-sm btn-outline-dark ml-2" target="_blank"
                       data-bs-toggle="tooltip" title="Predmer, analiza ponuda i predlog na saglasnost">
                        📖 Predmer, analiza ponuda i predlog na saglasnost
                    </a>
                </div>

                <table class="table table-bordered align-middle mt-3">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 50px;">Kod</th>
                            <th style="width: 250px;">Grupa radova</th>
                            <th></th>
                            <th></th>
                            <th></th>
                            <th></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody id="tableBody">
                        @if(!$planUgovaranja->isEmpty())
                            @foreach ($planUgovaranja as $index => $item)
                                @include('plan.ugovaranja.grupa', ['item' => $item, 'index' => $index, 'odobrenaPonuda' => $odobrenaPonuda, 'selectedVerzija' => $selectedVerzija ?? null, 'canSeeMoney' => $canSeeMoney])
                            @endforeach
                        @else
                            PLAN UGOVARANJA JE EMPTY
                            @include('plan.ugovaranja.rowTemplate', ['index' => 0, 'item' => null])
                        @endif
                    </tbody>
                </table>
            </div>
        </form>

        {{-- Modals (rendered after form to avoid nested forms) --}}
        @if(!$planUgovaranja->isEmpty())
            @foreach ($planUgovaranja as $index => $item)
                <!-- Modal za upravljanje dokumentima -->
                        <div class="modal fade" id="documentsModal{{ $item->id }}" tabindex="-1" aria-labelledby="documentsModalLabel{{ $item->id }}" aria-hidden="true">
                            <div class="modal-dialog modal-lg">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title" id="documentsModalLabel{{ $item->id }}">Dokumenta za: {{ $item->grupaRadova->naziv ?? 'N/A' }}</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                    <div class="modal-body">
                                        <!-- Tabs for different document types -->
                                        <ul class="nav nav-tabs mb-3" id="docTabs{{ $item->id }}" role="tablist">
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link active" id="ponuda-tab{{ $item->id }}" data-bs-toggle="tab" data-bs-target="#ponuda{{ $item->id }}" type="button" role="tab">
                                                    Ponuda
                                                </button>
                                            </li>
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link" id="odobrena-tab{{ $item->id }}" data-bs-toggle="tab" data-bs-target="#odobrena{{ $item->id }}" type="button" role="tab">
                                                    Odobrena Ponuda
                                                </button>
                                            </li>
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link" id="analiza-tab{{ $item->id }}" data-bs-toggle="tab" data-bs-target="#analiza{{ $item->id }}" type="button" role="tab">
                                                    Analiza
                                                </button>
                                            </li>
                                        </ul>

                                        <div class="tab-content" id="docTabsContent{{ $item->id }}">
                                            <!-- Ponuda Tab -->
                                            <div class="tab-pane fade show active" id="ponuda{{ $item->id }}" role="tabpanel">
                                                <h6>Ponuda Dokumenta</h6>
                                                <form action="{{ route('plan-ugovaranja.upload-document', $item->id) }}" method="POST" enctype="multipart/form-data" class="mb-3">
                                                    @csrf
                                                    <input type="hidden" name="type" value="ponuda">
                                                    <div class="mb-2">
                                                        <label class="form-label mb-1"><small>Vrednost ponude</small></label>
                                                        @if($canSeeMoney)
                                                            <select name="currency_ponuda" class="form-select form-select-sm mb-1" style="width:120px;">
                                                                <option value="EUR" {{ $item->ponuda_currency == 'EUR' ? 'selected' : '' }}>EUR</option>
                                                                <option value="RSD" {{ $item->ponuda_currency == 'RSD' ? 'selected' : '' }}>RSD</option>
                                                            </select>
                                                            <input type="number" step="0.01" name="value" class="form-control form-control-sm" placeholder="npr. 1500000.00" value="{{ $item->vrednost_radova }}">
                                                        @else
                                                            <div class="form-control form-control-sm bg-light text-muted">—</div>
                                                            <input type="hidden" name="value" value="{{ $item->vrednost_radova }}">
                                                        @endif
                                                    </div>
                                                    <div class="input-group">
                                                        <input type="file" name="document" class="form-control" required>
                                                        <button type="submit" class="btn btn-sm btn-warning btn-outline-dark">Sačuvaj</button>
                                                    </div>
                                                </form>
                                                <table class="table table-sm table-bordered">
                                                    <thead>
                                                        <tr>
                                                            <th>Naziv fajla</th>
                                                            <th>Vrednost</th>
                                                            <th>Datum</th>
                                                            <th style="width:100px;">Akcije</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        @forelse($item->files->where('type', 'ponuda') as $file)
                                                        <tr>
                                                            <td>{{ $file->filename }}</td>
                                                            <td>{{ $canSeeMoney && $file->value ? number_format($file->value, 2, ',', '.') : ($canSeeMoney ? 'N/A' : '—') }}</td>
                                                            <td>{{ $file->created_at->format('d.m.Y H:i') }}</td>
                                                            <td>
                                                                <a href="{{ route('plan-ugovaranja.download-document', $file->id) }}" class="btn btn-sm btn-success" title="Preuzmi">
                                                                    Preuzmi
                                                                </a>
                                                                <!-- <form action="{{ route('plan-ugovaranja.delete-document', $file->id) }}" method="POST" style="display:inline;" onsubmit="return confirm('Obrisati fajl?')">
                                                                    @csrf
                                                                    @method('DELETE')
                                                                    <button type="submit" class="btn btn-sm btn-danger" title="Obriši">
                                                                        🗑️
                                                                    </button>
                                                                </form> -->
                                                            </td>
                                                        </tr>
                                                        @empty
                                                        <tr>
                                                            <td colspan="3" class="text-center text-muted">Nema uploadovanih dokumenata</td>
                                                        </tr>
                                                        @endforelse
                                                    </tbody>
                                                </table>
                                            </div>

                                            <!-- Odobrena Ponuda Tab -->
                                            <div class="tab-pane fade" id="odobrena{{ $item->id }}" role="tabpanel">
                                                <h6>Odobrena Ponuda Dokumenta</h6>
                                                @php
                                                    $odobrenaPonuda = $item->files->where('type', 'odobrena_ponuda')->sortByDesc('created_at');
                                                    $hasUploaded = $odobrenaPonuda->contains(function($f) { return !empty($f->google_file_id); });
                                                @endphp

                                                @if($hasUploaded)
                                                    <table class="table table-sm table-bordered">
                                                        <thead>
                                                            <tr>
                                                                <th>Naziv fajla</th>
                                                                <th>Valuta</th>
                                                                <th>Vrednost</th>
                                                                <th>Datum</th>
                                                                <th style="width:120px;">Akcije</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @foreach($odobrenaPonuda as $file)
                                                                @if($file->google_file_id)
                                                                    <tr>
                                                                        <td>{{ $file->filename }}</td>
                                                                        <td>
                                                                            <form action="{{ route('plan-ugovaranja.update-document-currency', $file->id) }}" method="POST" class="d-inline-flex align-items-center">
                                                                                @csrf
                                                                                @method('PATCH')
                                                                                <select name="currency" class="form-select form-select-sm me-2" style="width:120px;">
                                                                                    <option value="EUR" {{ $file->currency === 'EUR' ? 'selected' : '' }}>EUR</option>
                                                                                    <option value="RSD" {{ $file->currency === 'RSD' ? 'selected' : '' }}>RSD</option>
                                                                                </select>
                                                                                <button type="submit" class="btn btn-sm btn-outline-primary">Sačuvaj</button>
                                                                            </form>
                                                                        </td>
                                                                        <td>{{ $canSeeMoney && $file->value ? number_format($file->value, 2, ',', '.') : ($canSeeMoney ? '-' : '—') }}</td>
                                                                        <td>{{ $file->created_at->format('d.m.Y H:i') }}</td>
                                                                        <td>
                                                                            <a href="{{ route('plan-ugovaranja.download-document', $file->id) }}" class="btn btn-sm btn-success">Otvoriti</a>
                                                                            <form action="{{ route('plan-ugovaranja.delete-document', $file->id) }}" method="POST" style="display:inline;" onsubmit="return confirm('Obrisati fajl?')">
                                                                                @csrf
                                                                                @method('DELETE')
                                                                                <button type="submit" class="btn btn-sm btn-danger">🗑️</button>
                                                                            </form>
                                                                        </td>
                                                                    </tr>
                                                                @endif
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                @else
                                                    <!-- Upload forma (prikazano samo ako nema uploadovanih odobrenih ponuda) -->
                                                    <form action="{{ route('plan-ugovaranja.upload-document', $item->id) }}" method="POST" enctype="multipart/form-data" class="mb-3">
                                                        @csrf
                                                        <input type="hidden" name="type" value="odobrena_ponuda">
                                                        <div class="mb-2">
                                                            <label class="form-label mb-1"><small>Vrednost odobrene ponude</small></label>
                                                            @if($canSeeMoney)
                                                                <select name="currency_ponuda" class="form-select form-select-sm mb-1" style="width:120px;">
                                                                    <option value="EUR" {{ $item->ponuda_currency == 'EUR' ? 'selected' : '' }}>EUR</option>
                                                                    <option value="RSD" {{ $item->ponuda_currency == 'RSD' ? 'selected' : '' }}>RSD</option>
                                                                </select>
                                                                <input type="number" step="0.01" name="value" class="form-control form-control-sm" placeholder="npr. 1500000.00" value="{{ $item->vrednost_radova }}">
                                                            @else
                                                                <div class="form-control form-control-sm bg-light text-muted">—</div>
                                                                <input type="hidden" name="value" value="{{ $item->vrednost_radova }}">
                                                            @endif
                                                        </div>
                                                        <div class="input-group">
                                                            <input type="file" name="documents[]" class="form-control" multiple required>
                                                            <button type="submit" class="btn btn-primary">Upload</button>
                                                        </div>
                                                    </form>
                                                    <p class="text-muted"><small>Nema uploadovane odobrene ponude.</small></p>
                                                @endif
                                            </div>
        
                                            <!-- Analiza Tab -->
                                            <div class="tab-pane fade" id="analiza{{ $item->id }}" role="tabpanel">
                                                <h6>Analiza Dokumenta</h6>
                                                <form action="{{ route('plan-ugovaranja.upload-document', $item->id) }}" method="POST" enctype="multipart/form-data" class="mb-3">
                                                    @csrf
                                                    <input type="hidden" name="type" value="analiza">
                                                    <div class="input-group">
                                                        <input type="file" name="document" class="form-control" required>
                                                        <button type="submit" class="btn btn-sm btn-primary">Sačuvaj</button>
                                                    </div>
                                                </form>
                                                <table class="table table-sm table-bordered">
                                                    <thead>
                                                        <tr>
                                                            <th>Naziv fajla</th>
                                                            <th>Datum</th>
                                                            <th style="width:100px;">Akcije</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        @forelse($item->files->where('type', 'analiza') as $file)
                                                        <tr>
                                                            <td>{{ $file->filename }}</td>
                                                            <td>{{ $file->created_at->format('d.m.Y H:i') }}</td>
                                                            <td>
                                                                <a href="{{ route('plan-ugovaranja.download-document', $file->id) }}" class="btn btn-sm btn-success" title="Preuzmi">
                                                                    ⬇️
                                                                </a>
                                                                <form action="{{ route('plan-ugovaranja.delete-document', $file->id) }}" method="POST" style="display:inline;" onsubmit="return confirm('Obrisati fajl?')">
                                                                    @csrf
                                                                    @method('DELETE')
                                                                    <button type="submit" class="btn btn-sm btn-danger" title="Obriši">
                                                                        🗑️
                                                                    </button>
                                                                </form>
                                                            </td>
                                                        </tr>
                                                        @empty
                                                        <tr>
                                                            <td colspan="3" class="text-center text-muted">Nema uploadovanih dokumenata</td>
                                                        </tr>
                                                        @endforelse
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Modal za upload fajlova -->
                        <div class="modal fade" id="uploadModal{{ $index }}" tabindex="-1">
                            <div class="modal-dialog">
                                <form method="POST" action="{{ route('plan.files.upload', $item->id) }}" enctype="multipart/form-data">
                                    @csrf
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title">Upload fajlova za {{ $project->name }}</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="mb-3">
                                                <label>Odobrena ponuda</label>
                                                <input type="file" name="odobrena_ponuda[]" class="form-control" multiple>
                                            </div>
                                            <div class="mb-3">
                                                <label>Analiza</label>
                                                <input type="file" name="analiza[]" class="form-control" multiple>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="submit" class="btn btn-sm btn-warning btn-outline-dark">Sačuvaj</button>
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- Modali za ponude -->
                        <div class="modal fade" id="offerModal{{ $index }}" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog modal-fullscreen">
                                <div class="modal-content">
                                    <div class="modal-header bg-warning">
                                        <h5 class="modal-title">Ponude - Redni broj {{ $index + 1 }} - {{ $item->grupa_radova }}</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        @php
                                        $matchingPonude = $planPonudeMap[$item->id] ?? collect();
                                        @endphp

                                        @if($matchingPonude->isEmpty())
                                        <p>Nema odobrenih ponuda za ovaj plan.</p>
                                        @else
                                        <table class="table">
                                            <thead>
                                                <tr>
                                                    <th>Partner</th>
                                                    <th>Vrednost radova</th>
                                                    <th>Datum kreiranja</th>
                                                    <th>Dokumenta</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($matchingPonude as $ponuda)
                                                <tr>
                                                    <td>{{ $ponuda->poslovniPartner?->naziv ?? $ponuda->naziv_ponudjaca }}</td>
                                                    <td>{{ $canSeeMoney ? ($ponuda->vrednost_radova ?? '—') : '—' }}</td>
                                                    <td>{{ $ponuda->created_at->format('d.m.Y') }}</td>
                                                    <td>
                                                        @foreach($ponuda->documents as $doc)
                                                        <a href="{{ asset($doc->path ?? '#') }}" target="_blank">{{ $doc->filename }}</a><br>
                                                        @endforeach
                                                    </td>
                                                </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                        @endif
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary closeModal" data-bs-dismiss="modal">Zatvori</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                @endif
    </div>
</div>

<script>
    $(document).ready(function() {
        $('.nominovaniKooperantSearch').each(function() {
            let $input = $(this);

            $input.on('input', function() {
                let term = $(this).val();
                let idx = $input.data('index');
                // remove previously selected partner id when user types
                if (typeof idx !== 'undefined') {
                    $('input[name="items[' + idx + '][kooperant_id]"]').remove();
                }
                if (term.length < 1) return;

                let planId = $input.data('plan-id');

                $.get("{{ route('partners.search') }}", {
                    q: term,
                    plan_id: planId,
                    onlyApproved: 1
                }, function(data) {
                    let dropdown = $('<div class="autocomplete-dropdown"></div>').css({
                        position: 'absolute',
                        zIndex: 9999,
                        background: '#fff',
                        border: '1px solid #ccc'
                    });
                    dropdown.empty();
                    data.forEach(item => {
                        let option = $('<div class="autocomplete-item"></div>').text(item.naziv + (item.pib ? ' (' + window.partnerPoreznaOznaka(item) + ': ' + item.pib + ')' : ''));
                        option.on('click', function() {
                            $input.val(item.naziv);
                            // set hidden kooperant_id input so backend receives partner id
                            if (typeof idx !== 'undefined') {
                                let hiddenName = 'items[' + idx + '][kooperant_id]';
                                let $existing = $('input[name="' + hiddenName + '"]');
                                if ($existing.length) {
                                    $existing.val(item.id);
                                } else {
                                    let $hidden = $('<input>').attr({type: 'hidden', name: hiddenName, value: item.id});
                                    $input.after($hidden);
                                }
                            }
                            dropdown.remove();
                        });
                        dropdown.append(option);
                    });
                    $('.autocomplete-dropdown').remove();
                    $input.after(dropdown);
                });
            });

            $(document).on('click', function(e) {
                if (!$(e.target).closest('.nominovaniKooperantSearch').length) {
                    $('.autocomplete-dropdown').remove();
                }
            });
        });
    });
</script>

{{-- Čekiranje parametara pred predlog ugovora --}}
<div class="modal fade" id="docCheckModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Čekiranje parametara pred predlog ugovora</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="docCheckPrefill" class="small text-muted mb-3"></div>
                <div id="docCheckLoading" class="text-muted">Učitavam…</div>
                <div id="docCheckError" class="alert alert-danger d-none"></div>
                <table class="table table-sm align-middle d-none" id="docCheckTable">
                    <thead>
                        <tr>
                            <th>Parametar</th>
                            <th style="width:150px;">Status</th>
                            <th>Napomena</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                <button type="button" class="btn btn-primary" id="docCheckConfirmBtn">Potvrdi čekiranje</button>
            </div>
        </div>
    </div>
</div>

<style>
    .brake { margin-top: 10px; }
    #templateRow { border: 2px solid #000; }
    .card-row td { border-top: 3px solid #dee2e6; }
    .card-row:first-child td { background-color: #f8f9fa; }
    .card-row:nth-of-type(4n) td { border-bottom: 10px solid darkgrey !important; padding-bottom: 10px; }
    .card-row small { font-size: 1rem; }
    #filtersContainer { background-color: lightgrey; padding: 10px; margin-bottom: 5px; }
    #idPlanUgovaranjaTable { margin-bottom: 0px !important; }
    .fixed-controls { position: fixed; top: 70%; right: 10px; transform: translateY(-50%); z-index: 1000; width: 300px; }
    #mainSaveBtn.fixed-save{
    position: fixed !important;
    right: 100px;
    bottom: 14px;
    z-index: 1060;
    box-shadow: 0 6px 20px rgba(0,0,0,0.12);
    transform: translateY(0);
    }
</style>
@push('scripts')
@include('includes.scrollTop')
<script>
document.addEventListener('DOMContentLoaded', function () {

    const filterGrupa = document.getElementById('filterGrupa');
    const filterKooperant = document.getElementById('filterKooperant');
    const filterStatus = document.getElementById('filterStatus');

    function normalize(val) {
        return (val || '').toString().toLowerCase().trim();
    }

    function applyFilters() {
        const grupaVal  = normalize(filterGrupa?.value);
        const koopVal   = normalize(filterKooperant?.value);
        const statusVal = normalize(filterStatus?.value);

        document.querySelectorAll('.grupaRadovaContainer').forEach(container => {

            // uzmi PRVI tr koji ima data-grupa (kod tebe ih ima više, ali svi su isti)
            const row = container.querySelector('tr[data-grupa]');
            if (!row) return;

            const grupa     = normalize(row.dataset.grupa);
            const kooperant = normalize(row.dataset.kooperant);
            const status    = normalize(row.dataset.status);

            const matchGrupa  = !grupaVal  || grupa.includes(grupaVal);
            const matchKoop   = !koopVal   || kooperant.includes(koopVal);
            const matchStatus = !statusVal || status.includes(statusVal);

            container.style.display =
                (matchGrupa && matchKoop && matchStatus) ? '' : 'none';
        });
    }

    filterGrupa?.addEventListener('input', applyFilters);
    filterKooperant?.addEventListener('input', applyFilters);
    filterStatus?.addEventListener('change', applyFilters);

    // handle version selector change
    const verzijaSelect = document.getElementById('planVerzijaSelect');
    verzijaSelect?.addEventListener('change', function(e) {
        const v = e.target.value;
        const url = new URL(window.location.href);
        url.searchParams.set('verzija', v);
        window.location.href = url.toString();
    });

    // Expose delete helper to buttons (avoids nested forms being submitted by parent form)
    window.confirmDelete = function(btn) {
        const url = btn?.dataset?.deleteUrl;
        if (!url) return;
        if (!confirm('Obrisati stavku plana? Ova akcija je nepovratna.')) return;
        const tokenMeta = document.querySelector('meta[name="csrf-token"]');
        const token = tokenMeta ? tokenMeta.getAttribute('content') : '';

        fetch(url, {
            method: 'DELETE',
            headers: {
                'X-CSRF-TOKEN': token,
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'text/html,application/json'
            }
        }).then(response => {
            // reload page regardless of response to reflect changes
            window.location.reload();
        }).catch(() => {
            window.location.reload();
        });
    };
    document.addEventListener('DOMContentLoaded', function(){
        const mainForm = document.getElementById('planMainForm');
        if (!mainForm) return;
        const saveBtn = document.getElementById('mainSaveBtn');

        mainForm.addEventListener('submit', async function(e){
            // intercept submission to include modal inputs (which are rendered after the form)
            e.preventDefault();
            if (saveBtn) { saveBtn.disabled = true; saveBtn.innerText = 'Sačuvaj...'; }
            try {
                // copy modal non-file inputs into the form as hidden inputs (handle radios/checkboxes properly)
                function setHidden(name, value) {
                    const existing = mainForm.querySelector('[name="' + name + '"]');
                    if (existing) {
                        try { existing.value = value; } catch(e){}
                    } else {
                        const hidden = document.createElement('input');
                        hidden.type = 'hidden'; hidden.name = name; hidden.value = value;
                        mainForm.appendChild(hidden);
                    }
                }

                document.querySelectorAll('.modal').forEach(function(modal){
                    const elems = modal.querySelectorAll('input[name^="items"], select[name^="items"], textarea[name^="items"]');
                    const names = new Set(); elems.forEach(function(el){ names.add(el.name); });
                    names.forEach(function(name){
                        const group = modal.querySelectorAll('[name="' + name + '"]');
                        if (!group || group.length === 0) return;
                        const first = group[0];
                        if (first.type === 'checkbox') {
                            // single checkbox name -> include 1 or 0
                            const checked = Array.from(group).some(g => g.checked);
                            setHidden(name, checked ? '1' : '0');
                        } else if (first.type === 'radio') {
                            const checked = modal.querySelector('[name="' + name + '"]:checked');
                            setHidden(name, checked ? checked.value : '0');
                        } else {
                            // text/select/textarea - take first value
                            setHidden(name, first.value || '');
                        }
                    });
                });

                // build FormData from form (includes newly added hidden inputs and any file inputs inside form)
                const fd = new FormData(mainForm);

                // Debug: log FormData keys and file entries to console to diagnose missing fields
                try {
                    for (const pair of fd.entries()) {
                        if (pair[1] instanceof File) {
                            console.log('FD', pair[0], 'FILE', pair[1].name);
                        } else {
                            console.log('FD', pair[0], pair[1]);
                        }
                    }
                } catch(e) { console.warn('Could not enumerate FormData entries', e); }

                // Uvek dodaj fajlove iz modala: modal je često izmešten iz forme (Bootstrap),
                // pa FormData(mainForm) ne vidi file input. Ako u formi postoji isto ime (prazan file u redu),
                // append overwrite-uje u PHP-u – šalemo fajl iz modala.
                document.querySelectorAll('.modal').forEach(function(modal){
                    modal.querySelectorAll('input[type="file"][name^="items"]').forEach(function(finput){
                        if (!finput.files || finput.files.length === 0) return;
                        fd.append(finput.name, finput.files[0]);
                    });
                });

                // send via fetch as multipart/form-data
                fd.append('_ajax', '1');
                const res = await fetch(mainForm.action, { method: 'POST', credentials: 'same-origin', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                if (!res.ok) {
                    // try to parse error
                    let msg = 'Greška pri čuvanju.';
                    try { const j = await res.json(); msg = j?.error || j?.message || msg; } catch(e){}
                    alert(msg);
                } else {
                    // try to parse json then reload
                    try { await res.json(); } catch(e){}
                    window.location.reload();
                }
            } catch(err) {
                console.error(err);
                alert('Greška pri slanju podataka. Proverite konzolu.');
            } finally {
                if (saveBtn) { saveBtn.disabled = false; saveBtn.innerText = 'Sačuvaj izmene'; }
            }
        });
    });
   
});
    document.addEventListener('DOMContentLoaded', function(){
  const btn = document.getElementById('mainSaveBtn');
  if (!btn) return;
  function check() {
    const show = window.scrollY > 250 || (window.innerHeight + window.scrollY) < (document.body.offsetHeight - 200);
    btn.classList.toggle('fixed-save', show);
  }
  window.addEventListener('scroll', check, {passive:true});
  window.addEventListener('resize', check);
  setTimeout(check,100);
});

(function () {
    let currentPlanId = null;
    let currentProjectId = null;
    const modalEl = document.getElementById('docCheckModal');
    if (!modalEl) return;

    const tbody = modalEl.querySelector('#docCheckTable tbody');
    const table = modalEl.querySelector('#docCheckTable');
    const loading = modalEl.querySelector('#docCheckLoading');
    const errBox = modalEl.querySelector('#docCheckError');
    const prefill = modalEl.querySelector('#docCheckPrefill');
    const confirmBtn = document.getElementById('docCheckConfirmBtn');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content
        || document.querySelector('#planMainForm input[name="_token"]')?.value;

    function statusLabel(s) {
        if (s === 'ok') return 'OK';
        if (s === 'ne_vazhi') return 'Ne važi';
        return 'Nedostaje';
    }

    function renderChecks(data) {
        const checks = data.checks || [];
        tbody.innerHTML = '';
        checks.forEach(function (c) {
            const tr = document.createElement('tr');
            const req = c.required ? ' <span class="text-danger">*</span>' : '';
            const hint = c.hint ? '<div class="small text-muted">' + c.hint + '</div>' : '';
            tr.innerHTML =
                '<td><strong>' + c.label + '</strong>' + req + hint + '</td>' +
                '<td><select class="form-select form-select-sm js-dc-status" data-key="' + c.key + '">' +
                    '<option value="ok"' + (c.status === 'ok' ? ' selected' : '') + '>OK</option>' +
                    '<option value="nedostaje"' + (c.status === 'nedostaje' ? ' selected' : '') + '>Nedostaje</option>' +
                    '<option value="ne_vazhi"' + (c.status === 'ne_vazhi' ? ' selected' : '') + '>Ne važi</option>' +
                '</select></td>' +
                '<td><input type="text" class="form-control form-control-sm js-dc-note" data-key="' + c.key + '" ' +
                    'value="' + (c.note ? String(c.note).replace(/"/g, '&quot;') : '') + '" ' +
                    'placeholder="Obavezno ako je Ne važi"></td>';
            tbody.appendChild(tr);
        });
        table.classList.remove('d-none');
        loading.classList.add('d-none');
        const p = data.prefill || {};
        const bits = [];
        if (p.partner) bits.push('<strong>Partner:</strong> ' + p.partner + (p.pib ? ' (' + (p.pib_oznaka || window.partnerPoreznaOznaka(p)) + ' ' + p.pib + ')' : ''));
        if (p.vrednost != null) bits.push('<strong>Vrednost:</strong> ' + p.vrednost + (p.valuta ? ' ' + p.valuta : ''));
        if (p.grupa) bits.push('<strong>Grupa:</strong> ' + p.grupa);
        if (p.predmet) bits.push('<strong>Predmet:</strong> ' + p.predmet);
        let head = bits.length ? ('<div class="mb-2">' + bits.join(' · ') + '</div>') : '';
        if (data.passed) {
            head += '<span class="text-success">Čekiranje parametara je već potvrđeno' +
                (data.confirmed_at ? ' (' + data.confirmed_at + ')' : '') + ').</span>';
        } else {
            head += 'Sistem je unapred označio ispunjene parametre. Možete da promenite status pre potvrde.';
        }
        prefill.innerHTML = head;
    }

    document.querySelectorAll('.js-doc-check-open').forEach(function (btn) {
        btn.addEventListener('click', function () {
            currentPlanId = btn.getAttribute('data-plan-id');
            currentProjectId = btn.getAttribute('data-project-id');
            table.classList.add('d-none');
            loading.classList.remove('d-none');
            errBox.classList.add('d-none');
            prefill.innerHTML = '';
            tbody.innerHTML = '';

            // Prefill sažetak sa reda
            const row = btn.closest('tr');
            if (row) {
                const kooperant = row.getAttribute('data-kooperant') || '';
                prefill.textContent = 'Stavka #' + currentPlanId + (kooperant ? ' · ' + kooperant : '');
            }

            fetch('/plan-ugovaranja-projekta/' + currentProjectId + '/plan/' + currentPlanId + '/doc-check', {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function (r) { return r.json(); }).then(renderChecks).catch(function (e) {
                loading.classList.add('d-none');
                errBox.textContent = 'Greška pri učitavanju čekiranja parametara.';
                errBox.classList.remove('d-none');
            });
        });
    });

    if (confirmBtn) {
        confirmBtn.addEventListener('click', function () {
            if (!currentPlanId || !currentProjectId) return;
            const checks = [];
            modalEl.querySelectorAll('.js-dc-status').forEach(function (sel) {
                const key = sel.getAttribute('data-key');
                const note = modalEl.querySelector('.js-dc-note[data-key="' + key + '"]')?.value || '';
                checks.push({ key: key, status: sel.value, note: note });
            });
            confirmBtn.disabled = true;
            fetch('/plan-ugovaranja-projekta/' + currentProjectId + '/plan/' + currentPlanId + '/doc-check', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ checks: checks })
            }).then(async function (r) {
                const data = await r.json().catch(function () { return {}; });
                if (!r.ok) {
                    throw new Error(data.message || data.error || ('HTTP ' + r.status));
                }
                if (data.passed) {
                    document.querySelectorAll('.js-predlog-upload[data-plan-id="' + currentPlanId + '"]').forEach(function (inp) {
                        inp.disabled = false;
                        inp.title = 'Zamenite postojeći';
                    });
                    document.querySelectorAll('.js-doc-check-open[data-plan-id="' + currentPlanId + '"]').forEach(function (b) {
                        b.classList.remove('btn-outline-warning');
                        b.classList.add('btn-outline-success');
                        b.textContent = 'Parametri OK';
                    });
                }
                renderChecks(data);
                if (data.passed) {
                    setTimeout(function () { window.location.reload(); }, 600);
                }
            }).catch(function (e) {
                errBox.textContent = e.message || 'Greška pri potvrdi.';
                errBox.classList.remove('d-none');
            }).finally(function () {
                confirmBtn.disabled = false;
            });
        });
    }
})();
</script>

@include('includes.scripts.komitentSearch')
@endpush
@endsection
