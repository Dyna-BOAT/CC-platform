@extends('layouts.app')
@include('layouts.navigation')

@section('content')
@php
    $summary = $payload['summary'] ?? [];
    $rows = $payload['dinamika']['rows'] ?? [];
    $reportHeader = $payload['header'] ?? [];
    $manual = $payload['manual'] ?? [];
    $sections = $manual['sections'] ?? [];
    $sectionFields = config('weekly-report.section_fields', []);
    $sectionGroups = config('weekly-report.section_groups', []);
    $byGrupa = $payload['dinamika_by_grupa'] ?? [];
    $byStatus = $payload['dinamika_by_status'] ?? [];
    $percentTable = $payload['percent_table'] ?? [];
    $queryForExport = request()->only(['week', 'verzija', 'date_mode', 'status', 'labels']);
@endphp
<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">Nedeljni izveštaj</h1>
            <p class="text-muted small mb-0">
                {{ $payload['template_reference'] ?? 'DI.OB.49' }}
                · <strong>{{ $project->name }}</strong>
                · {{ $payload['week_label'] }}
                · dinamika v{{ $payload['verzija'] ?: '—' }}
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#nedeljniDocxUputstvoModal">
                Uputstvo za DOCX
            </button>
            <a href="{{ route('projects.nedeljni-izvestaj.export-docx', array_merge(['project' => $project->id], $queryForExport)) }}"
               class="btn btn-warning btn-outline-dark btn-sm">Preuzmi DOCX</a>
            <form method="POST" action="{{ route('projects.nedeljni-izvestaj.archive-drive', $project) }}" class="d-inline">
                @csrf
                @foreach($queryForExport as $k => $v)
                    @if(is_array($v))
                        @foreach($v as $item)
                            <input type="hidden" name="{{ $k }}[]" value="{{ $item }}">
                        @endforeach
                    @else
                        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                    @endif
                @endforeach
                <button type="submit" class="btn btn-outline-primary btn-sm">Sačuvaj na Drive</button>
            </form>
            <a href="{{ route('dinamika.manage', ['project' => $project->id, 'verzija' => $verzija ?: 1]) }}" class="btn btn-outline-dark btn-sm">Dinamika</a>
            <a href="{{ route('projects.overview', $project) }}" class="btn btn-outline-secondary btn-sm">← Projekat</a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if(!empty($loadError))
        <div class="alert alert-danger">
            <strong>Podaci iz dinamike nisu učitani.</strong> {{ $loadError }}
            <div class="small mt-1">Proverite migracije (<code>php artisan migrate</code>) i osvežite stranicu.</div>
        </div>
    @endif
    @if(empty($reportsTableReady))
        <div class="alert alert-warning py-2 small mb-3">
            Tabela za čuvanje teksta izveštaja još nije kreirana. Na serveru pokrenite:
            <code>php artisan migrate</code>
            (migracija <code>2026_05_23_100000_create_project_weekly_reports_table</code>).
        </div>
    @endif
    @if(!empty($payload['drive_file_path']))
        <div class="alert alert-info py-2 small mb-3">
            Poslednja arhiva na Drive: <code>{{ $payload['drive_file_path'] }}</code>
        </div>
    @endif

    @include('projects.partials.nedeljni-foto-prilozi', ['project' => $project, 'weekStart' => $weekStart])

    <div class="card mb-3">
        <div class="card-header bg-light"><strong>Podaci o projektu (automatski)</strong></div>
        <div class="card-body small row g-2">
            <div class="col-md-4"><span class="text-muted">Investitor:</span> {{ $reportHeader['investitor'] ?? '—' }}</div>
            <div class="col-md-4"><span class="text-muted">Lokacija:</span> {{ $reportHeader['lokacija'] ?? '—' }}</div>
            <div class="col-md-4"><span class="text-muted">GI:</span> {{ $reportHeader['general_contractor'] ?? '—' }}</div>
            <div class="col-md-4"><span class="text-muted">Ugovor:</span> {{ $reportHeader['ugovor_period'] ?? '—' }}</div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header bg-light"><strong>Filteri dinamike</strong></div>
        <div class="card-body">
            <form method="GET" action="{{ route('projects.nedeljni-izvestaj', $project) }}" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small">Nedelja</label>
                    <input type="date" name="week" class="form-control form-control-sm" value="{{ $weekStart }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label small">Verzija</label>
                    <select name="verzija" class="form-select form-select-sm">
                        @forelse($payload['available_versions'] as $v)
                            <option value="{{ $v }}" {{ (int) $verzija === (int) $v ? 'selected' : '' }}>v{{ $v }}</option>
                        @empty
                            <option value="">—</option>
                        @endforelse
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small">Datum u periodu</label>
                    <select name="date_mode" class="form-select form-select-sm">
                        <option value="either" {{ $dateMode === 'either' ? 'selected' : '' }}>Plan ili realni</option>
                        <option value="plan" {{ $dateMode === 'plan' ? 'selected' : '' }}>Samo plan (IR)</option>
                        <option value="real" {{ $dateMode === 'real' ? 'selected' : '' }}>Samo realni</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Status</label>
                    <div class="d-flex flex-wrap gap-2">
                        @foreach($statusOptions as $val => $label)
                            <div class="form-check form-check-inline mb-0">
                                <input class="form-check-input" type="checkbox" name="status[]" value="{{ $val }}" id="st_{{ $val }}"
                                    {{ in_array($val, $selectedStatus ?? [], true) ? 'checked' : '' }}>
                                <label class="form-check-label small" for="st_{{ $val }}">{{ $label }}</label>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Prioritet</label>
                    <div class="d-flex flex-wrap gap-2">
                        @foreach($labelOptions as $val => $label)
                            <div class="form-check form-check-inline mb-0">
                                <input class="form-check-input" type="checkbox" name="labels[]" value="{{ $val }}" id="lb_{{ $val }}"
                                    {{ in_array($val, $selectedLabels ?? [], true) ? 'checked' : '' }}>
                                <label class="form-check-label small" for="lb_{{ $val }}">{{ $label }}</label>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-warning btn-outline-dark btn-sm w-100">Primeni</button>
                </div>
            </form>
        </div>
    </div>

    <form method="POST" action="{{ route('projects.nedeljni-izvestaj.save', $project) }}" class="card mb-4">
        @csrf
        <input type="hidden" name="week" value="{{ $weekStart }}">
        @foreach($queryForExport as $k => $v)
            @if($k !== 'week' && is_array($v))
                @foreach($v as $item)
                    <input type="hidden" name="{{ $k }}[]" value="{{ $item }}">
                @endforeach
            @elseif($k !== 'week')
                <input type="hidden" name="{{ $k }}" value="{{ $v }}">
            @endif
        @endforeach
        <div class="card-header bg-light d-flex justify-content-between align-items-center">
            <strong>Tekstualna polja izveštaja</strong>
            <button type="submit" class="btn btn-sm btn-warning btn-outline-dark">Sačuvaj tekst</button>
        </div>
        <div class="card-body">
            <p class="small text-muted mb-3">
                Polja odgovaraju sekcijama u obrascu DI.OB.49 (dvonedeljni izveštaj). Naslovi sa „Prilog 1.“ / „Prilog 2.“ u DOCX se generišu automatski.
            </p>
            @php
                $fieldsByGroup = [];
                foreach ($sectionFields as $key => $meta) {
                    $fieldsByGroup[$meta['group'] ?? 'ostalo'][$key] = $meta;
                }
            @endphp
            @foreach($sectionGroups as $groupKey => $groupTitle)
                @if(empty($fieldsByGroup[$groupKey]))
                    @continue
                @endif
                <h6 class="text-uppercase text-muted small mt-3 mb-2">{{ $groupTitle }}</h6>
                <div class="row g-3">
                    @foreach($fieldsByGroup[$groupKey] as $key => $meta)
                        <div class="col-12">
                            <label class="form-label small fw-semibold">{{ $meta['label'] ?? $key }}</label>
                            <textarea
                                name="sections[{{ $key }}]"
                                class="form-control form-control-sm"
                                rows="{{ (int) ($meta['rows'] ?? 3) }}"
                            >{{ old('sections.'.$key, $sections[$key] ?? '') }}</textarea>
                            @if(!empty($meta['hint']))
                                <div class="form-text">{{ $meta['hint'] }}</div>
                            @endif
                            @if($key === 'bznr_kvalitet' && !empty($reportHeader['licna_karta_stanje_bzo']))
                                <div class="form-text">Iz lične karte (BZO): {{ \Illuminate\Support\Str::limit((string) $reportHeader['licna_karta_stanje_bzo'], 120) }}</div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </form>

    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card border-0 bg-light h-100">
                <div class="card-body py-3">
                    <div class="text-muted small">Stavki u nedelji</div>
                    <div class="fs-4 fw-bold">{{ $summary['total'] ?? 0 }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-0 bg-light h-100">
                <div class="card-body py-3">
                    <div class="text-muted small">Kritično / STOP</div>
                    <div class="fs-4 fw-bold text-danger">{{ $summary['critical_count'] ?? 0 }}</div>
                </div>
            </div>
        </div>
    </div>

    @include('projects.partials.nedeljni-izvestaj-charts', [
        'percentTable' => $percentTable,
    ])

    @include('projects.partials.nedeljni-izvestaj-procenti-table', [
        'percentTable' => $percentTable,
        'queryForExport' => $queryForExport,
        'weekStart' => $weekStart,
        'reportsTableReady' => $reportsTableReady ?? false,
        'percentEditReady' => $percentEditReady ?? false,
        'statusOptions' => $statusOptions,
    ])

    <ul class="nav nav-tabs mb-3" role="tablist">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-lista" type="button">Lista</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-grupa" type="button">Po grupi radova</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-status" type="button">Po statusu</button></li>
    </ul>

    <div class="tab-content">
        <div class="tab-pane fade show active" id="tab-lista">
            @include('projects.partials.nedeljni-izvestaj-dinamika-table', ['rows' => $rows, 'statusOptions' => $statusOptions])
        </div>
        <div class="tab-pane fade" id="tab-grupa">
            @forelse($byGrupa as $grupaName => $grupaRows)
                <h6 class="mt-3">{{ $grupaName }} <span class="badge bg-secondary">{{ count($grupaRows) }}</span></h6>
                @include('projects.partials.nedeljni-izvestaj-dinamika-table', ['rows' => $grupaRows, 'statusOptions' => $statusOptions])
            @empty
                <p class="text-muted">Nema stavki.</p>
            @endforelse
        </div>
        <div class="tab-pane fade" id="tab-status">
            @forelse($byStatus as $statusName => $statusRows)
                <h6 class="mt-3">{{ $statusName }} <span class="badge bg-secondary">{{ count($statusRows) }}</span></h6>
                @include('projects.partials.nedeljni-izvestaj-dinamika-table', ['rows' => $statusRows, 'statusOptions' => $statusOptions])
            @empty
                <p class="text-muted">Nema stavki.</p>
            @endforelse
        </div>
    </div>
</div>

<div class="modal fade" id="nedeljniDocxUputstvoModal" tabindex="-1" aria-labelledby="nedeljniDocxUputstvoLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="nedeljniDocxUputstvoLabel">Priprema podataka za export u DOCX</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body small">
                <p class="mb-3">DOCX se generiše iz podataka na ovoj stranici. Pre preuzimanja proverite sledeće korake:</p>

                <ol class="mb-3 ps-3">
                    <li class="mb-2">
                        <strong>Nedelja i verzija dinamike</strong> — izaberite tačan period izveštaja i potvrđenu verziju dinamike (gore levo, filteri).
                    </li>
                    <li class="mb-2">
                        <strong>Dinamika izvođenja</strong> — na stranici <em>Dinamika</em> za stavke u tom periodu popunite:
                        <ul class="mt-1 mb-0">
                            <li><strong>Status aktivnosti</strong> (planirano / u toku / završeno / odloženo)</li>
                            <li><strong>Plan IR</strong> (<code>pocetak_ir</code>, <code>kraj_ir</code>)</li>
                            <li><strong>Realni datumi</strong> gde su radovi počeli ili završeni</li>
                            <li>Po želji: prioritet (kritična / STOP), grupa, opis, lokacija na objektu</li>
                        </ul>
                    </li>
                    <li class="mb-2">
                        <strong>Filteri na ovoj stranici</strong> — status i prioritet važe i za listu stavki i za tabelu procenata (Prilog 1). Podesite ih pre exporta.
                    </li>
                    <li class="mb-2">
                        <strong>Tekstualna polja</strong> — popunite sekcije (Mikro dinamika, AG radovi, instalacije, plan, kritični put, fotodokumentacija…) i kliknite <em>Sačuvaj tekst</em>.
                    </li>
                    <li class="mb-2">
                        <strong>Procenti (Prilog 1)</strong> — portal predlaže % iz datuma i statusa. Po potrebi korigujte ćelije i kliknite <em>Sačuvaj procente (ručne izmene)</em>.
                    </li>
                    <li class="mb-2">
                        <strong>Tim i ugovor</strong> — matrica komunikacije (članovi tima) i ugovor sa investitorom dopunjavaju zaglavlje automatski.
                    </li>
                </ol>

                <div class="alert alert-light border mb-0 py-2">
                    <strong>Export:</strong> kada su podaci sačuvani, kliknite <em>Preuzmi DOCX</em> (isti filteri nedelje/verzije ulaze u fajl).
                    Za arhivu na Drive koristite <em>Sačuvaj na Drive</em> — projekat mora imati autorizovan Google Drive.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Zatvori</button>
                <a href="{{ route('projects.nedeljni-izvestaj.export-docx', array_merge(['project' => $project->id], $queryForExport)) }}"
                   class="btn btn-warning btn-outline-dark btn-sm">Preuzmi DOCX</a>
            </div>
        </div>
    </div>
</div>
@endsection
