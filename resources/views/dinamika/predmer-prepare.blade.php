@extends('layouts.app')
@include('layouts.navigation')
@section('content')
<div class="container py-4">
    <h4>Priprema predmera (sortirano, količine, datumi)</h4>
    <p class="text-muted">Projekat: <strong>{{ $project->name }}</strong>
        @if($project->tender) | Tender: {{ $project->tender->name }} @endif
    </p>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    @if(!$project->tender)
        <div class="alert alert-warning">Projekat nema povezan tender — povežite tender pre uploada predmera.</div>
    @else
        @php
            $folderPath = $driveStatus['folder_path'] ?? '';
            $driveFiles = $driveStatus['files'] ?? [];
            $hasPredmerOnDrive = count($driveFiles) > 0;
            $scanSources = $driveStatus['scan_sources'] ?? [];
            $prihvacenaVerzija = $driveStatus['prihvacena_ponuda_verzija'] ?? null;
        @endphp

        <div class="card mb-4 {{ $hasPredmerOnDrive ? 'border-success' : 'border-warning' }}">
            <div class="card-header {{ $hasPredmerOnDrive ? 'bg-success bg-opacity-10' : 'bg-warning bg-opacity-10' }}">
                <strong>Predmer na Google Drive-u</strong>
            </div>
            <div class="card-body">
                <p class="small mb-2">
                    Učitava se iz <strong>tenderske dokumentacije</strong> i
                    @if($prihvacenaVerzija)
                        <strong>prihvaćene ponude</strong> (Ponuda_{{ $prihvacenaVerzija }}).
                    @else
                        poslednje ponude (ako nema označene prihvaćene).
                    @endif
                </p>
                @if($scanSources !== [])
                    <ul class="small mb-2">
                        @foreach($scanSources as $src)
                            <li>
                                <span class="badge bg-light text-dark">{{ $src['label'] ?? 'izvor' }}</span>
                                <code>{{ $src['path'] ?? '' }}</code>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="small mb-2">
                        Primarni folder: <code>{{ $folderPath ?: '—' }}</code>
                        @if(!empty($driveStatus['verzija_br']))
                            <span class="text-muted">(Ponuda_{{ $driveStatus['verzija_br'] }})</span>
                        @endif
                    </p>
                @endif
                @if(!empty($driveStatus['error']) && !$hasPredmerOnDrive)
                    <p class="small text-danger mb-2">{{ $driveStatus['error'] }}</p>
                @endif

                @if($hasPredmerOnDrive)
                    <ul class="small mb-3">
                        @foreach($driveFiles as $f)
                            <li>
                                @if(!empty($f['source_label']))
                                    <span class="text-muted">[{{ $f['source_label'] }}]</span>
                                @endif
                                {{ $f['name'] }} <span class="text-muted">(.{{ $f['extension'] }})</span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="mb-3">Nema Excel/ZIP predmera u tenderskoj dokumentaciji niti u prihvaćenoj ponudi. Uploadujte fajl ispod, u <a href="{{ route('tender.folder', ['tender' => $project->tender, 'path' => 'Tenderi/'.$project->tender->name]) }}">tendersku dokumentaciju</a> ili preko <a href="{{ route('tender-ponuda', $project->tender) }}">Ponuda za tender</a>.</p>
                @endif

                <form method="POST" action="{{ route('dinamika.predmer-prepare.upload', $project) }}" enctype="multipart/form-data" class="border rounded p-3 bg-light">
                    @csrf
                    <label class="form-label small fw-semibold">Upload predmera (Excel ili ZIP)</label>
                    <input type="file" name="files[]" class="form-control form-control-sm mb-2" multiple accept=".xlsx,.xls,.csv,.zip,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel,application/zip">
                    <div class="form-text mb-2">Fajlovi idu u <code>{{ $folderPath }}</code> (poslednja verzija ponude, bez kreiranja nove verzije ako folder već postoji).</div>
                    <button type="submit" class="btn btn-warning btn-outline-dark btn-sm">
                        <i class="bi bi-cloud-upload"></i> Upload na Drive
                    </button>
                </form>
            </div>
        </div>
    @endif

    @if($project->tender)
        @php
            $sheetEntries = $sheetCatalog['entries'] ?? [];
            $groupedSheets = $sheetCatalog['grouped_by_sheet'] ?? [];
        @endphp
        <div class="card mb-4 border-primary">
            <div class="card-header bg-primary bg-opacity-10">
                <strong>Izbor grupa radova (Excel sheet-ovi)</strong>
            </div>
            <div class="card-body">
                <p class="small text-muted mb-3">
                    U predmeru je svaka grupa radova najčešće na posebnom sheet-u. Označite koje grupe želite da učitate.
                    Ako ništa ne označite, učitavaju se svi sheet-ovi.
                </p>
                @if($sheetEntries === [])
                    <p class="small text-warning mb-0">Nema pronađenih sheet-ova u fajlovima na Drive-u. Proverite putanju ili osvežite stranicu posle uploada.</p>
                @else
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="predmer-sheets-all">Označi sve</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="predmer-sheets-none">Poništi sve</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="predmer-sheets-default">Samo grupe (bez Sheet1/rekapitulacije)</button>
                    </div>
                    <div class="row g-2" style="max-height: 320px; overflow-y: auto;">
                        @foreach($groupedSheets as $sheetName => $items)
                            <div class="col-md-6">
                                <div class="border rounded p-2 h-100 bg-light">
                                    <div class="fw-semibold small mb-1">{{ $sheetName }}</div>
                                    @foreach($items as $entry)
                                        <label class="d-block small mb-1">
                                            <input type="checkbox"
                                                   class="predmer-sheet-checkbox"
                                                   name="sheets[]"
                                                   value="{{ $entry['key'] }}"
                                                   data-default="{{ $entry['default_selected'] ? '1' : '0' }}"
                                                   form="predmer-run-form"
                                                   @checked($entry['default_selected'])>
                                            @if(!empty($entry['source_label']))
                                                <span class="text-muted">[{{ $entry['source_label'] }}]</span>
                                            @endif
                                            {{ $entry['file_name'] }}
                                            @if(!empty($entry['grupa_radova_naziv']))
                                                <span class="badge bg-success-subtle text-success border">GR: {{ $entry['grupa_radova_naziv'] }}</span>
                                            @endif
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('dinamika.predmer-prepare.run', $project) }}" class="mb-4" id="predmer-run-form">
        @csrf
        <button type="submit" class="btn btn-primary" @disabled(!$project->tender)>
            Učitaj izabrane grupe predmera
        </button>
        <a href="{{ route('dinamika.manage', $project) }}" class="btn btn-outline-secondary">Nazad</a>
        @if($project->tender)
            <a href="{{ route('tender-ponuda', $project->tender) }}" class="btn btn-outline-dark">Ponuda za tender</a>
        @endif
    </form>

    @if(!empty($payload))
        @php $meta = $payload['meta'] ?? []; $rows = $payload['rows'] ?? []; @endphp
        <div class="card mb-3"><div class="card-body small">
            <div>Primarni izvor: <code>{{ $meta['folder_path'] ?? '' }}</code>
                @if(!empty($meta['source_label']))
                    <span class="badge bg-secondary">{{ $meta['source_label'] }}</span>
                @endif
            </div>
            @if(!empty($meta['scan_sources']))
                <div class="mt-1">Skenirani izvori:
                    @foreach($meta['scan_sources'] as $src)
                        <span class="badge bg-light text-dark me-1">{{ $src['label'] ?? '' }}</span>
                    @endforeach
                </div>
            @endif
            @if(!empty($meta['loaded_sheets']))
                <div class="mt-1">Učitani sheet-ovi:
                    @foreach($meta['loaded_sheets'] as $sheetName => $rowCount)
                        <span class="badge bg-info text-dark me-1">{{ $sheetName }} ({{ $rowCount }})</span>
                    @endforeach
                </div>
            @endif
            <div>Verzija ponude: {{ $meta['verzija_br'] ?? '' }}
                @if(!empty($meta['prihvacena_ponuda_verzija']))
                    | Prihvaćena: Ponuda_{{ $meta['prihvacena_ponuda_verzija'] }}
                @endif
                | Redova: {{ count($rows) }}
            </div>
            @if(!empty($meta['kolicina_stats']))
            <div class="mt-1">
                @foreach($meta['kolicina_stats'] as $l => $c)
                    @if($c)<span class="badge bg-secondary me-1">{{ $l }}: {{ $c }}</span>@endif
                @endforeach
            </div>
            @endif
        </div></div>
        <div class="table-responsive">
            <table class="table table-sm table-striped">
                <thead>
                    <tr>
                        <th>#</th><th>Grupa</th><th>R.br. poz.</th><th>Šifra</th><th>Opis</th><th>JM</th>
                        <th>Kol.pred</th><th>Kol.final</th><th>Status</th>
                        <th>Početak</th><th>Kraj</th><th>pocetak_ir</th><th>kraj_ir</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($rows as $row)
                    <tr @class(['table-warning' => ($row['kolicina_status'] ?? '') === 'needs_ai'])>
                        <td>{{ $row['sort_index'] ?? '' }}</td>
                        <td>{{ \Illuminate\Support\Str::limit($row['grupa_radova'] ?? $row['source_sheet'] ?? '', 24) }}</td>
                        <td>{{ $row['redni_broj_pozicije'] ?? $row['pozicija_predmera'] ?? '' }}</td>
                        <td>{{ $row['sifra'] ?? '' }}</td>
                        <td>{{ \Illuminate\Support\Str::limit($row['opis_aktivnosti'] ?? '', 60) }}</td>
                        <td>{{ $row['jedinica_mere'] ?? '' }}</td>
                        <td>{{ $row['kolicina_predmer'] ?? '' }}</td>
                        <td>{{ $row['kolicina_final'] ?? '' }}</td>
                        <td title="{{ $row['kolicina_note'] ?? '' }}">{{ $row['kolicina_status'] ?? '' }}</td>
                        <td>{{ $row['planirani_pocetak'] ?? '' }}</td>
                        <td>{{ $row['planirani_kraj'] ?? '' }}</td>
                        <td>{{ $row['pocetak_ir'] ?? '' }}</td>
                        <td>{{ $row['kraj_ir'] ?? '' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const boxes = document.querySelectorAll('.predmer-sheet-checkbox');
    if (!boxes.length) return;

    document.getElementById('predmer-sheets-all')?.addEventListener('click', function () {
        boxes.forEach(b => { b.checked = true; });
    });
    document.getElementById('predmer-sheets-none')?.addEventListener('click', function () {
        boxes.forEach(b => { b.checked = false; });
    });
    document.getElementById('predmer-sheets-default')?.addEventListener('click', function () {
        boxes.forEach(b => { b.checked = b.dataset.default === '1'; });
    });
});
</script>
@endsection
