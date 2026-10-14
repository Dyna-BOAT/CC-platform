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
                Poslednji {{ ($latestDraft->document_type ?? 'predmer') === 'predracun' ? 'predračun' : 'predmer' }} draft
                <strong>#{{ $latestDraft->id }}</strong>
                · v{{ $latestDraft->version_no ?? 1 }}
                ({{ $latestDraft->row_count }} redova, {{ $latestDraft->source_count ?? 0 }} izvora, {{ $latestDraft->status }})
                @if($latestDraft->dinamika_verzija_br)
                    → dinamika v{{ $latestDraft->dinamika_verzija_br }}
                @endif
            </div>
            <a href="{{ route('projects.presek-podugovaranja', $project) }}" class="btn btn-sm btn-outline-dark">
                Presek podugovaranja
            </a>
            <a href="{{ route('dinamika.predmer-prepare.draft', [$project, $latestDraft]) }}" class="btn btn-sm btn-primary">
                Otvori draft / predlog dinamike
            </a>
        </div>
    @endif

    @php
        $isLocalPredmerSource = $isLocalPredmerSource ?? ! (bool) $project->tender;
        $folderPath = $driveStatus['folder_path'] ?? '';
        $driveFiles = $driveStatus['files'] ?? [];
        $hasPredmerFiles = count($driveFiles) > 0;
        $scanSources = $driveStatus['scan_sources'] ?? [];
        $prihvacenaVerzija = $driveStatus['prihvacena_ponuda_verzija'] ?? null;
    @endphp

    <div class="card mb-4 {{ $hasPredmerFiles ? 'border-success' : 'border-warning' }}">
        <div class="card-header {{ $hasPredmerFiles ? 'bg-success bg-opacity-10' : 'bg-warning bg-opacity-10' }}">
            <strong>
                @if($isLocalPredmerSource)
                    Predmer / predračun — lokalni upload
                @else
                    Predmer na Google Drive-u
                @endif
            </strong>
        </div>
        <div class="card-body">
            @if($isLocalPredmerSource)
                <div class="alert alert-info small mb-3 py-2">
                    Projekat nema povezan tender. Upload Excel ili PDF predmera / predračuna:
                    <strong>lokalno</strong> za pripremu dinamike
                    @if(!empty($driveStatus['drive_ready']))
                        + arhiva na project Drive u folderu
                        <code>{{ $driveStatus['drive_folder'] ?? 'Predmeri i predračuni' }}</code>
                        (upload samo admin; ostali mogu pregled/preuzimanje u Dokumentaciji).
                    @else
                        . Za arhivu na Drive, admin treba da autorizuje Google Drive projekta.
                    @endif
                </div>
                <p class="small mb-2">
                    Lokalni cache: <code>{{ $driveStatus['local_folder'] ?? ($folderPath ?: 'predmer_local/'.$project->id) }}</code>
                    @if(!empty($driveStatus['drive_ready']))
                        · Drive arhiva:
                        <a href="{{ route('projects.folder', ['project' => $project, 'path' => $driveStatus['drive_folder'] ?? 'Predmeri i predračuni']) }}">
                            {{ $driveStatus['drive_folder'] ?? 'Predmeri i predračuni' }}
                        </a>
                    @endif
                </p>
            @else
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
            @endif

            @if(!empty($driveStatus['error']) && !$hasPredmerFiles)
                <p class="small text-danger mb-2">{{ $driveStatus['error'] }}</p>
            @endif

            @if($hasPredmerFiles)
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
            @elseif($isLocalPredmerSource)
                <p class="mb-3">Još nema uploadovanog Excel/ZIP/PDF fajla. Uploadujte predmer ili predračun ispod.</p>
            @else
                <p class="mb-3">Nema Excel/ZIP/PDF predmera u tenderskoj dokumentaciji niti u prihvaćenoj ponudi. Uploadujte fajl ispod, u <a href="{{ route('tender.folder', ['tender' => $project->tender, 'path' => 'Tenderi/'.$project->tender->name]) }}">tendersku dokumentaciju</a> ili preko <a href="{{ route('tender-ponuda', $project->tender) }}">Ponuda za tender</a>.</p>
            @endif

            <form method="POST" action="{{ route('dinamika.predmer-prepare.upload', $project) }}" enctype="multipart/form-data" class="border rounded p-3 bg-light">
                @csrf
                <label class="form-label small fw-semibold">Upload predmera / predračuna (Excel, PDF ili ZIP)</label>
                <input type="file" name="files[]" class="form-control form-control-sm mb-2" multiple accept=".xlsx,.xls,.csv,.zip,.pdf,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel,application/zip,application/pdf">
                @if($isLocalPredmerSource)
                    <div class="form-text mb-2">
                        Fajlovi se čuvaju lokalno za učitavanje sheet-ova
                        @if(!empty($driveStatus['drive_ready']))
                            i arhiviraju u <code>{{ $driveStatus['drive_folder'] ?? 'Predmeri i predračuni' }}</code> na Drive projekta.
                        @endif
                    </div>
                    <button type="submit" class="btn btn-warning btn-outline-dark btn-sm">
                        <i class="bi bi-upload"></i> Upload Excel / PDF / ZIP
                    </button>
                @else
                    <div class="form-text mb-2">Fajlovi idu u <code>{{ $folderPath }}</code> (poslednja verzija ponude, bez kreiranja nove verzije ako folder već postoji).</div>
                    <button type="submit" class="btn btn-warning btn-outline-dark btn-sm">
                        <i class="bi bi-cloud-upload"></i> Upload na Drive
                    </button>
                @endif
            </form>
        </div>
    </div>

    @php
        $sheetEntries = $sheetCatalog['entries'] ?? [];
        $groupedSheets = $sheetCatalog['grouped_by_sheet'] ?? [];
        $oldSheetGrupa = (array) old('sheet_grupa_b64', []);
    @endphp
    <div class="card mb-4 border-primary">
        <div class="card-header bg-primary bg-opacity-10 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <strong>Izbor grupa radova (Excel sheet-ovi i PDF predmeri)</strong>
            <button type="button" class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#predmerNovaGrupaModal">
                <i class="bi bi-plus-lg"></i> Nova grupa radova
            </button>
        </div>
        <div class="card-body">
            <p class="small text-muted mb-3">
                Označite sheet-ove / PDF-ove koje učitavate. Za svaki <strong>izaberite grupu radova</strong> iz kataloga
                (predlog je automatski ako se ime poklapa), ili koristite <strong>naprednu pretragu</strong>
                po šifri/nazivu. Ako grupa ne postoji, u rezultatima pretrage možete je <strong>odmah napraviti</strong>
                (šifra + naziv). PDF sa tekstualnim slojem se čita direktno; skenirani PDF ide preko <strong>PaddleOCR</strong>
                (mora biti uključen). Ne označavajte crteže — samo predmer / predračun.
                Ako ništa ne označite, učitavaju se Excel sheet-ovi sa mapiranjem i PDF-ovi čije ime liči na predmer.
            </p>
            @if($sheetEntries === [])
                <p class="small text-warning mb-0">
                    @if($isLocalPredmerSource)
                        Nema pronađenih sheet-ova ni PDF predmera. Uploadujte Excel/PDF/ZIP iznad, pa osvežite stranicu.
                    @else
                        Nema pronađenih sheet-ova ni PDF predmera na Drive-u. Proverite putanju ili osvežite stranicu posle uploada.
                    @endif
                </p>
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
                                    <div class="fw-semibold small mb-2">
                                        {{ $sheetName }}
                                        @if(collect($items)->every(fn ($item) => !empty($item['kategorije_obradjene'])))
                                            <span class="badge text-bg-success ms-1">Obrađen sa kategorijama</span>
                                        @endif
                                    </div>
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
                                                @if(($entry['source_kind'] ?? '') === 'pdf')
                                                    <span class="badge bg-info text-dark">PDF</span>
                                                @endif
                                                <span class="text-break">{{ $entry['file_name'] }}</span>
                                                @if(!empty($entry['kategorije_obradjene']))
                                                    <span class="badge text-bg-success">Obrađen sa kategorijama</span>
                                                @endif
                                            </label>
                                            <div class="flex-grow-1" style="min-width: 280px;">
                                                <label class="form-label small text-muted mb-0">Grupa radova</label>
                                                <div class="position-relative mb-1">
                                                    <input type="text"
                                                           class="form-control form-control-sm predmer-sheet-kategorija-search"
                                                           autocomplete="off"
                                                           placeholder="Pretraga: šifra ili naziv grupe…"
                                                           form="predmer-run-form"
                                                           title="Napredna pretraga kategorija — bira grupu za ovaj sheet">
                                                    <ul class="list-group predmer-sheet-kategorija-results position-absolute mt-1 start-0 shadow-sm w-100"
                                                        style="z-index: 1080; max-height: 240px; overflow-y: auto; display: none;"></ul>
                                                </div>
                                                <select name="sheet_grupa_b64[{{ $keyB64 }}]"
                                                        class="form-select form-select-sm predmer-sheet-grupa-select"
                                                        form="predmer-run-form">
                                                    <option value="">— automatski / bez mape —</option>
                                                    @foreach(($grupeRadova ?? []) as $g)
                                                        <option value="{{ $g->id }}" @selected((string) $oldGrupa === (string) $g->id)>
                                                            {{ $g->sifra }} — {{ $g->naziv }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                @if(!empty($entry['grupa_radova_naziv']) && (string) $oldGrupa === (string) ($entry['grupa_radova_id'] ?? ''))
                                                    <div class="small text-success mt-1 predmer-sheet-grupa-hint">Predlog: {{ $entry['grupa_radova_naziv'] }}</div>
                                                @elseif(empty($entry['grupa_radova_id']))
                                                    <div class="small text-warning mt-1 predmer-sheet-grupa-hint">Nema automatskog poklapanja — izaberite grupu ili pretražite.</div>
                                                @else
                                                    <div class="small text-muted mt-1 predmer-sheet-grupa-hint d-none"></div>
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

    <form method="POST" action="{{ route('dinamika.predmer-prepare.run', $project) }}" class="mb-4" id="predmer-run-form">
        @csrf
        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Tip dokumenta</label>
                <select name="document_type" class="form-select form-select-sm">
                    <option value="predmer" @selected(($documentType ?? 'predmer') === 'predmer')>Predmer</option>
                    <option value="predracun" @selected(($documentType ?? 'predmer') === 'predracun')>Predračun</option>
                </select>
            </div>
            <div class="col-md-5 d-flex align-items-end">
                <div class="form-check mb-1">
                    <input type="hidden" name="continue_draft" value="0">
                    <input class="form-check-input" type="checkbox" name="continue_draft" value="1" id="predmer-continue-draft" checked>
                    <label class="form-check-label small" for="predmer-continue-draft">
                        Ako postoji aktivan draft iste vrste, dopuni ga novim Excel-om umesto kreiranja nove verzije
                    </label>
                </div>
            </div>
            @if(!empty($latestDraft) && $latestDraft->status === 'draft')
                <div class="col-md-4 d-flex align-items-end">
                    <div class="small text-muted mb-1">
                        Aktivni draft za dopunu: <strong>#{{ $latestDraft->id }}</strong> · v{{ $latestDraft->version_no ?? 1 }}
                    </div>
                </div>
            @endif
        </div>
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
        <button type="submit" class="btn btn-primary" @disabled(!$hasPredmerFiles && $sheetEntries === [])>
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

    @if(auth()->check() && auth()->user()->hasAnyRole(['admin', 'superadmin']))
        <div class="alert alert-secondary mt-4 mb-2 border">
            <h6 class="mb-2"><i class="bi bi-shield-lock"></i> <strong>Admin — kako radi Priprema predmera (korak po korak)</strong></h6>
            <ol class="small mb-2 ps-3">
                <li>
                    <strong>Preduslov:</strong> stranica je dostupna admin / superadmin i koordinatoru projekta.
                    Tender <em>nije obavezan</em> — bez tendera Excel ide lokalno + arhiva u project Drive
                    <code>Predmeri i predračuni</code> (ako je Drive autorizovan).
                </li>
                <li>
                    <strong>Izvor:</strong>
                    sa tenderom — tenderska dokumentacija / prihvaćena ponuda (Excel ili PDF);
                    bez tendera — lokalni cache + folder arhive na project Drive-u.
                    PDF: prvo native tekst, pa PaddleOCR za sken.
                </li>
                <li>
                    <strong>Napomena vs izvor:</strong> u dinamiku, <em>napomena</em> = naziv sheet-a
                    (podela predmera) kao faza, plus opcioni tekst posle zareza.
                    Oznaka / draft id idu u polja izvora (Opis popup), ne u napomenu.
                </li>
                <li>
                    <strong>Izbor sheet-ova:</strong> označi sheet-ove koje učitavaš.
                    Za svaki sheet mapiraj <em>grupu radova</em> (select / pretraga / „Nova grupa radova”).
                    U pretrazi, ako nema rezultata — forma <em>Napravi novu</em> (šifra + naziv) kreira grupu AJAX-om i odmah je mapira.
                    Dugme „Samo grupe” isključuje Sheet1 / rekapitulaciju.
                    Ako ništa nije označeno, učitavaju se svi sheet-ovi sa podešenim mapiranjem.
                </li>
                <li>
                    <strong>Učitaj izabrane grupe:</strong> tip dokumenta = Predmer ili Predračun;
                    opciono dopuni postojeći draft; opciono AI (Ollama).
                    Nastaje / dopunjava se <code>PredmerPrepareDraft</code> (normalizovani redovi, količine, datumi).
                </li>
                <li>
                    <strong>Draft stranica:</strong> pregled redova, match sa postojećom dinamikom,
                    tip (Rad / Materijal / RiM), kategorije.
                    Ako je AI u toku — sačekaj osvežavanje (ili „Ponovi AI” ako padne).
                </li>
                <li>
                    <strong>Generiši predlog dinamike:</strong> upisuje predlog verzije dinamike izvođenja
                    (link postojeće stavke ili nova). Zatim otvori Dinamiku i potvrdi / uredi verziju.
                </li>
            </ol>
            <div class="small mb-0 text-muted">
                Rute: <code>dinamika.predmer-prepare</code> → upload / store-grupa / run →
                <code>…draft</code> → <code>…propose</code>.
                Servisi: <code>PredmerDriveUploadService</code>, <code>PredmerPrepareForAiService</code>, AI enrich job, <code>PredmerDinamikaProposalService</code>.
            </div>
        </div>
    @endif
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const boxes = document.querySelectorAll('.predmer-sheet-checkbox');

    document.getElementById('predmer-sheets-all')?.addEventListener('click', function () {
        boxes.forEach(b => { b.checked = true; });
    });
    document.getElementById('predmer-sheets-none')?.addEventListener('click', function () {
        boxes.forEach(b => { b.checked = false; });
    });
    document.getElementById('predmer-sheets-default')?.addEventListener('click', function () {
        boxes.forEach(b => { b.checked = b.dataset.default === '1'; });
    });

    const searchUrl = @json(route('ajax.search-kategorije'));
    const createGrupaUrl = @json(route('dinamika.predmer-prepare.store-grupa', $project));
    const csrfToken = @json(csrf_token());

    function hideResults(resultsEl) {
        if (!resultsEl) return;
        resultsEl.innerHTML = '';
        resultsEl.style.display = 'none';
    }

    function showResults(resultsEl) {
        if (resultsEl && resultsEl.children.length) {
            resultsEl.style.display = 'block';
        }
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function parseGrupaQuery(q) {
        const text = String(q || '').trim();
        const m = text.match(/^(\d+(?:\.\d+)*)\s*[.\-–—:]?\s*(.*)$/u);
        if (m && m[1]) {
            return {
                sifra: String(m[1]).replace(/\.$/, ''),
                naziv: String(m[2] || '').trim() || text,
            };
        }
        return { sifra: '', naziv: text };
    }

    function applyGrupaToSelect(select, item) {
        if (!select || !item) return;
        const grupaId = item.grupa_radova_id != null ? String(item.grupa_radova_id) : (item.id != null ? String(item.id) : '');
        if (!grupaId) return;

        const label = item.label
            || ((item.sifra || item.naziv) ? ((item.sifra ? item.sifra + ' — ' : '') + (item.naziv || '')) : null)
            || String(item.label || '').split(' › ')[0]
            || ('Grupa #' + grupaId);

        let opt = [...select.options].find(o => o.value === grupaId);
        if (!opt) {
            opt = document.createElement('option');
            opt.value = grupaId;
            opt.textContent = label;
            select.appendChild(opt);
        } else {
            opt.textContent = label;
        }
        select.value = grupaId;

        // Dodaj i u ostale sheet select-e da bude dostupna svuda
        document.querySelectorAll('.predmer-sheet-grupa-select').forEach(function (other) {
            if (other === select) return;
            if ([...other.options].some(o => o.value === grupaId)) return;
            const o = document.createElement('option');
            o.value = grupaId;
            o.textContent = label;
            other.appendChild(o);
        });

        const wrap = select.closest('.flex-grow-1');
        const hint = wrap?.querySelector('.predmer-sheet-grupa-hint');
        if (hint) {
            hint.classList.remove('d-none', 'text-warning', 'text-muted');
            hint.classList.add('text-success');
            const typeLabel = item.type
                ? String(item.type).charAt(0).toUpperCase() + String(item.type).slice(1)
                : 'Grupa';
            hint.textContent = 'Izabrano (' + typeLabel + '): ' + label;
        }
    }

    function appendCreateGrupaOption(resultsEl, query, select, input) {
        const parsed = parseGrupaQuery(query);
        const li = document.createElement('li');
        li.className = 'list-group-item py-2 px-2 border-top';
        li.dataset.createGrupa = '1';
        li.innerHTML =
            '<div class="small fw-semibold text-success mb-1">Nema tačne grupe? Napravi novu</div>' +
            '<div class="row g-1 align-items-end">' +
            '  <div class="col-4">' +
            '    <label class="form-label small mb-0">Šifra *</label>' +
            '    <input type="text" class="form-control form-control-sm js-new-grupa-sifra" maxlength="64" value="' + escapeHtml(parsed.sifra) + '" placeholder="npr. 2.2.1">' +
            '  </div>' +
            '  <div class="col-5">' +
            '    <label class="form-label small mb-0">Naziv *</label>' +
            '    <input type="text" class="form-control form-control-sm js-new-grupa-naziv" maxlength="255" value="' + escapeHtml(parsed.naziv) + '" placeholder="Naziv grupe">' +
            '  </div>' +
            '  <div class="col-3">' +
            '    <button type="button" class="btn btn-success btn-sm w-100 js-new-grupa-save">Sačuvaj</button>' +
            '  </div>' +
            '</div>' +
            '<div class="small text-danger mt-1 d-none js-new-grupa-error"></div>';

        li.querySelector('.js-new-grupa-save')?.addEventListener('mousedown', function (e) {
            e.preventDefault();
            e.stopPropagation();
        });
        li.querySelector('.js-new-grupa-save')?.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            const sifraEl = li.querySelector('.js-new-grupa-sifra');
            const nazivEl = li.querySelector('.js-new-grupa-naziv');
            const errEl = li.querySelector('.js-new-grupa-error');
            const btn = li.querySelector('.js-new-grupa-save');
            const sifra = (sifraEl?.value || '').trim().replace(/\.+$/, '');
            const naziv = (nazivEl?.value || '').trim();
            if (errEl) {
                errEl.classList.add('d-none');
                errEl.textContent = '';
            }
            if (!sifra || !naziv) {
                if (errEl) {
                    errEl.textContent = 'Unesite šifru i naziv.';
                    errEl.classList.remove('d-none');
                }
                return;
            }
            if (btn) {
                btn.disabled = true;
                btn.textContent = '…';
            }
            fetch(createGrupaUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ sifra: sifra, naziv: naziv, _ajax: 1 }),
            })
                .then(async function (r) {
                    const data = await r.json().catch(function () { return {}; });
                    if (!r.ok || !data.success) {
                        const msg = (data.error || data.message)
                            || (data.errors ? Object.values(data.errors).flat().join(' ') : null)
                            || 'Greška pri čuvanju grupe.';
                        throw new Error(msg);
                    }
                    return data.grupa;
                })
                .then(function (grupa) {
                    applyGrupaToSelect(select, grupa);
                    if (input) input.value = grupa.label || (grupa.sifra + ' — ' + grupa.naziv);
                    hideResults(resultsEl);
                })
                .catch(function (err) {
                    if (errEl) {
                        errEl.textContent = err.message || 'Greška.';
                        errEl.classList.remove('d-none');
                    }
                })
                .finally(function () {
                    if (btn) {
                        btn.disabled = false;
                        btn.textContent = 'Sačuvaj';
                    }
                });
        });

        resultsEl.appendChild(li);
    }

    function initSheetKategorijaSearch(input) {
        if (!input || input.dataset.kategorijaSearchBound === '1') return;
        input.dataset.kategorijaSearchBound = '1';

        const wrap = input.closest('.flex-grow-1');
        const resultsEl = wrap?.querySelector('.predmer-sheet-kategorija-results');
        const select = wrap?.querySelector('.predmer-sheet-grupa-select');
        if (!resultsEl || !select) return;

        let timer = null;

        if (resultsEl.dataset.kategorijaResultsBound !== '1') {
            resultsEl.dataset.kategorijaResultsBound = '1';
            resultsEl.addEventListener('mousedown', function (e) {
                if (e.target.closest('[data-create-grupa="1"]')) {
                    e.preventDefault();
                    return;
                }
                const li = e.target.closest('li[data-kategorija-payload]');
                if (!li) return;
                e.preventDefault();
                e.stopPropagation();
                try {
                    const item = JSON.parse(decodeURIComponent(li.dataset.kategorijaPayload));
                    applyGrupaToSelect(select, item);
                    input.value = (item.label || '').split(' › ')[0] || item.label || '';
                    hideResults(resultsEl);
                } catch (err) {
                    console.error('Predmer sheet kategorija selection error', err);
                }
            });
        }

        input.addEventListener('input', function () {
            const q = this.value.trim();
            clearTimeout(timer);
            hideResults(resultsEl);
            if (q.length < 1) return;

            timer = setTimeout(function () {
                fetch(searchUrl + '?q=' + encodeURIComponent(q), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        resultsEl.innerHTML = '';
                        const list = Array.isArray(data) ? data : [];
                        const sorted = list.slice().sort(function (a, b) {
                            const rank = { grupa: 0, vrsta: 1, pozicija: 2, podpozicija: 3 };
                            return (rank[a.type] ?? 9) - (rank[b.type] ?? 9);
                        });
                        let added = 0;
                        sorted.forEach(function (item) {
                            if (!item.grupa_radova_id) return;
                            const li = document.createElement('li');
                            li.className = 'list-group-item list-group-item-action py-1 px-2';
                            li.style.cursor = 'pointer';
                            li.dataset.kategorijaPayload = encodeURIComponent(JSON.stringify(item));
                            const typeLabel = item.type
                                ? String(item.type).charAt(0).toUpperCase() + String(item.type).slice(1)
                                : '';
                            li.innerHTML = '<div class="fw-semibold small">' + escapeHtml(item.label || '') + '</div>'
                                + (typeLabel ? '<div class="text-muted" style="font-size:10px;">' + escapeHtml(typeLabel) + ' → mapira sheet na grupu</div>' : '');
                            resultsEl.appendChild(li);
                            added++;
                        });
                        if (!added) {
                            const empty = document.createElement('li');
                            empty.className = 'list-group-item text-muted small py-1';
                            empty.textContent = 'Nema rezultata u katalogu';
                            resultsEl.appendChild(empty);
                        }
                        appendCreateGrupaOption(resultsEl, q, select, input);
                        showResults(resultsEl);
                    })
                    .catch(function (err) {
                        console.error('Predmer sheet kategorija search error', err);
                    });
            }, 250);
        });

        input.addEventListener('focus', function () {
            if (resultsEl.children.length) showResults(resultsEl);
        });
    }

    document.querySelectorAll('.predmer-sheet-kategorija-search').forEach(initSheetKategorijaSearch);

    if (!window.__predmerSheetKategorijaOutsideBound) {
        window.__predmerSheetKategorijaOutsideBound = true;
        document.addEventListener('mousedown', function (e) {
            if (e.target.closest('.predmer-sheet-kategorija-search') || e.target.closest('.predmer-sheet-kategorija-results')) {
                return;
            }
            document.querySelectorAll('.predmer-sheet-kategorija-results').forEach(hideResults);
        });
    }
});
</script>
@endsection
