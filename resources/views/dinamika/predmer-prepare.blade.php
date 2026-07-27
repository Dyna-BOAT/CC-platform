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

    @if(!empty($latestDraft))
        <div class="alert alert-primary d-flex flex-wrap justify-content-between align-items-center gap-2 py-2">
            <div class="small mb-0">
                Poslednji predmer draft <strong>#{{ $latestDraft->id }}</strong>
                ({{ $latestDraft->row_count }} redova, {{ $latestDraft->status }})
                @if($latestDraft->dinamika_verzija_br)
                    → dinamika v{{ $latestDraft->dinamika_verzija_br }}
                @endif
            </div>
            <a href="{{ route('dinamika.predmer-prepare.draft', [$project, $latestDraft]) }}" class="btn btn-sm btn-primary">
                Otvori draft / predlog dinamike
            </a>
        </div>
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
            $oldSheetGrupa = (array) old('sheet_grupa_b64', []);
        @endphp
        <div class="card mb-4 border-primary">
            <div class="card-header bg-primary bg-opacity-10 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <strong>Izbor grupa radova (Excel sheet-ovi)</strong>
                <button type="button" class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#predmerNovaGrupaModal">
                    <i class="bi bi-plus-lg"></i> Nova grupa radova
                </button>
            </div>
            <div class="card-body">
                <p class="small text-muted mb-3">
                    Označite sheet-ove koje učitavate. Za svaki sheet <strong>izaberite grupu radova</strong> iz kataloga
                    (predlog je automatski ako se ime sheet-a poklapa). Ako ništa ne označite, učitavaju se svi sheet-ovi
                    sa mapiranjem koje ste podesili.
                </p>
                @if($sheetEntries === [])
                    <p class="small text-warning mb-0">Nema pronađenih sheet-ova u fajlovima na Drive-u. Proverite putanju ili osvežite stranicu posle uploada.</p>
                @else
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="predmer-sheets-all">Označi sve</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="predmer-sheets-none">Poništi sve</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="predmer-sheets-default">Samo grupe (bez Sheet1/rekapitulacije)</button>
                    </div>
                    <div class="row g-2" style="max-height: 420px; overflow-y: auto;">
                        @foreach($groupedSheets as $sheetName => $items)
                            <div class="col-12">
                                <div class="border rounded p-2 bg-light">
                                    <div class="fw-semibold small mb-2">{{ $sheetName }}</div>
                                    @foreach($items as $entry)
                                        @php
                                            $keyB64 = rtrim(strtr(base64_encode($entry['key']), '+/', '-_'), '=');
                                            $oldGrupa = $oldSheetGrupa[$keyB64] ?? ($entry['grupa_radova_id'] ?? '');
                                        @endphp
                                        <div class="d-flex flex-wrap align-items-start gap-2 mb-2 pb-2 border-bottom border-opacity-25">
                                            <label class="small mb-0" style="min-width: 220px; max-width: 42%;">
                                                <input type="checkbox"
                                                       class="form-check-input predmer-sheet-checkbox me-1"
                                                       name="sheets[]"
                                                       value="{{ $entry['key'] }}"
                                                       data-default="{{ $entry['default_selected'] ? '1' : '0' }}"
                                                       form="predmer-run-form"
                                                       @checked($entry['default_selected'])>
                                                @if(!empty($entry['source_label']))
                                                    <span class="text-muted">[{{ $entry['source_label'] }}]</span>
                                                @endif
                                                <span class="text-break">{{ $entry['file_name'] }}</span>
                                            </label>
                                            <div class="flex-grow-1" style="min-width: 220px;">
                                                <label class="form-label small text-muted mb-0">Grupa radova</label>
                                                <select name="sheet_grupa_b64[{{ $keyB64 }}]"
                                                        class="form-select form-select-sm"
                                                        form="predmer-run-form">
                                                    <option value="">— automatski / bez mape —</option>
                                                    @foreach(($grupeRadova ?? []) as $g)
                                                        <option value="{{ $g->id }}" @selected((string) $oldGrupa === (string) $g->id)>
                                                            {{ $g->sifra }} — {{ $g->naziv }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                @if(!empty($entry['grupa_radova_naziv']) && (string) $oldGrupa === (string) ($entry['grupa_radova_id'] ?? ''))
                                                    <div class="small text-success mt-1">Predlog: {{ $entry['grupa_radova_naziv'] }}</div>
                                                @elseif(empty($entry['grupa_radova_id']))
                                                    <div class="small text-warning mt-1">Nema automatskog poklapanja — izaberite grupu.</div>
                                                @endif
                                            </div>
                                        </div>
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
        <div class="form-check mb-2">
            <input type="hidden" name="run_ai" value="0">
            <input class="form-check-input" type="checkbox" name="run_ai" value="1" id="predmer-run-ai" checked>
            <label class="form-check-label small" for="predmer-run-ai">
                AI obogaćivanje (Ollama) — napomena/faza, tip, predlog kategorija
            </label>
            <div class="form-text ms-4">
                AI radi u pozadini nakon učitavanja (draft stranica se sama osvežava). Za sinhroni AI na malom predmeru postavite <code>PREDMER_AI_SYNC_MAX_STAVKE</code> u .env.
            </div>
        </div>
        <button type="submit" class="btn btn-primary" @disabled(!$project->tender)>
            Učitaj izabrane grupe predmera
        </button>
        <a href="{{ route('dinamika.manage', $project) }}" class="btn btn-outline-secondary">Nazad</a>
        @if($project->tender)
            <a href="{{ route('tender-ponuda', $project->tender) }}" class="btn btn-outline-dark">Ponuda za tender</a>
        @endif
    </form>

    <div class="modal fade" id="predmerNovaGrupaModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" action="{{ route('dinamika.predmer-prepare.store-grupa', $project) }}" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Nova grupa radova</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Šifra <span class="text-danger">*</span></label>
                        <input type="text" name="sifra" class="form-control" value="{{ old('sifra') }}" required maxlength="64" placeholder="npr. 2.2.1.2">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Naziv <span class="text-danger">*</span></label>
                        <input type="text" name="naziv" class="form-control" value="{{ old('naziv') }}" required maxlength="255" placeholder="npr. Zemljani radovi">
                    </div>
                    <div class="mb-0">
                        <label class="form-label">Opis</label>
                        <textarea name="opis" class="form-control" rows="2" maxlength="1000">{{ old('opis') }}</textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                    <button type="submit" class="btn btn-success">Sačuvaj grupu</button>
                </div>
            </form>
        </div>
    </div>

    @if(!empty($payload))
        @php
            $meta = $payload['meta'] ?? [];
            $rows = $payload['rows'] ?? [];
            $rowTotal = count($rows);
            $rowLimit = 300;
            $rowsShown = array_slice($rows, 0, $rowLimit);
        @endphp
        <div class="alert alert-success py-2">
            Učitano <strong>{{ $rowTotal }}</strong> pozicija/redova predmera
            @if(!empty($meta['loaded_sheets']))
                iz <strong>{{ count($meta['loaded_sheets']) }}</strong> sheet-ova
                (@foreach($meta['loaded_sheets'] as $sheetName => $rowCount)<span class="me-1">{{ $sheetName }}: {{ $rowCount }}</span>@endforeach).
            @endif
            @if($rowTotal > $rowLimit)
                <span class="d-block small mt-1">U tabeli ispod prikazano je prvih {{ $rowLimit }} (radi performansi).</span>
            @endif
        </div>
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
            <div>Verzija ponude: {{ $meta['verzija_br'] ?? '' }}
                @if(!empty($meta['prihvacena_ponuda_verzija']))
                    | Prihvaćena: Ponuda_{{ $meta['prihvacena_ponuda_verzija'] }}
                @endif
                | Redova: <strong>{{ $rowTotal }}</strong>
            </div>
            @if(!empty($meta['kolicina_stats']))
            <div class="mt-1">
                @foreach($meta['kolicina_stats'] as $l => $c)
                    @if($c)<span class="badge bg-secondary me-1">{{ $l }}: {{ $c }}</span>@endif
                @endforeach
            </div>
            @endif
            <div class="mt-2">
                <a href="{{ route('dinamika.predmer-prepare', $project) }}" class="btn btn-sm btn-outline-primary">← Nazad na izbor sheet-ova</a>
            </div>
        </div></div>
        <div class="table-responsive">
            <table class="table table-sm table-striped">
                <thead>
                    <tr>
                        <th>#</th><th>Grupa</th><th>GR ID</th><th>Sheet</th><th>R.br. poz.</th><th>Šifra</th><th>Opis</th><th>JM</th>
                        <th>Kol.pred</th><th>Kol.final</th><th>Status</th>
                        <th>Početak</th><th>Kraj</th><th>pocetak_ir</th><th>kraj_ir</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($rowsShown as $row)
                    <tr @class(['table-warning' => ($row['kolicina_status'] ?? '') === 'needs_ai'])>
                        <td>{{ $row['sort_index'] ?? '' }}</td>
                        <td>
                            {{ \Illuminate\Support\Str::limit($row['grupa_radova'] ?? '', 40) }}
                            @if(!empty($row['grupa_radova_sifra']))
                                <div class="small text-muted">{{ $row['grupa_radova_sifra'] }}</div>
                            @endif
                        </td>
                        <td class="small text-muted">{{ $row['grupa_radova_id'] ?? '—' }}</td>
                        <td class="small text-muted">{{ \Illuminate\Support\Str::limit($row['source_sheet'] ?? '', 28) }}</td>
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
