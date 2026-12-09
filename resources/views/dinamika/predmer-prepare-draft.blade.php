@extends('layouts.app')
@include('layouts.navigation')
@section('content')
<style>
    .predmer-col-hidden { display: none !important; }
</style>
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="mb-0">Predmer draft → predlog dinamike</h4>
            <div class="text-muted small">
                Projekat: <strong>{{ $project->name }}</strong>
                | Draft #{{ $draft->id }}
                | Status: <span class="badge bg-secondary">{{ $draft->status }}</span>
                @if($draft->dinamika_verzija_br)
                    | Dinamika v{{ $draft->dinamika_verzija_br }}
                @endif
            </div>
            @if(!empty($hidePredmerPrices))
                <div class="text-muted small">Cene na pripremi predmera vide koordinator projekta, plan i analiza, tehnička priprema, direktori, admin i superadmin.</div>
            @endif
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('projects.presek-podugovaranja', $project) }}" class="btn btn-outline-primary btn-sm">Presek podugovaranja</a>
            <a href="{{ route('dinamika.predmer-prepare', $project) }}" class="btn btn-outline-secondary btn-sm">← Izbor sheet-ova</a>
            <a href="{{ route('dinamika.manage', $project) }}" class="btn btn-outline-dark btn-sm">Dinamika</a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    @php
        $stavke = $matchedRows;
        $total = count(array_filter($stavke, fn ($r) => ($r['row_type'] ?? 'stavka') === 'stavka'));
        $byTip = ['rad' => 0, 'materijal' => 0, 'radimaterijal' => 0];
        $sources = $draft->sources ?? collect();
        $aiStats = $meta['ai_stats'] ?? null;
        $aiEnrichmentStatus = $meta['ai_enrichment_status'] ?? null;
        foreach ($stavke as $r) {
            $t = $r['tip_angazovanja'] ?? 'radimaterijal';
            if (isset($byTip[$t])) $byTip[$t]++;
        }
        $vrsteByGrupa = ($vrsteRadova ?? collect())->groupBy('grupa_radova_id');
        $pozicijeByVrsta = ($pozicijeRadova ?? collect())->groupBy('vrsta_radova_id');
        $podpozicijeByPozicija = ($podpozicijeRadova ?? collect())->groupBy('pozicija_radova_id');
    @endphp

    @if(in_array($aiEnrichmentStatus, ['queued', 'processing'], true))
        <div class="alert alert-warning py-2 small d-flex flex-wrap align-items-center gap-2" id="ai-enrichment-banner">
            <div class="spinner-border spinner-border-sm text-warning" role="status" aria-hidden="true"></div>
            <div>
                <strong>AI obogaćivanje u toku</strong> (Ollama) — napomena, faza, tip, kategorije.
                Stranica će se automatski osvežiti kad završi (obično 1–5 min).
            </div>
        </div>
    @elseif($aiEnrichmentStatus === 'failed')
        <div class="alert alert-danger py-2 small d-flex flex-wrap align-items-center gap-2">
            <div>
                <strong>AI obogaćivanje nije uspelo.</strong>
                {{ $meta['ai_enrichment_error'] ?? 'Nepoznata greška.' }}
            </div>
            <form method="POST" action="{{ route('dinamika.predmer-prepare.draft.ai-retry', [$project, $draft]) }}" class="ms-auto">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-danger">Ponovi AI</button>
            </form>
        </div>
    @endif

    @if(!empty($meta['ai_agent']) && $meta['ai_agent'] !== 'none' && $aiEnrichmentStatus === 'done')
        <div class="alert alert-secondary py-2 small">
            AI agent: <strong>{{ $meta['ai_agent'] }}</strong>
            @if(!empty($meta['ai_model']))
                ({{ $meta['ai_model'] }})
            @endif
            @if($aiStats)
                — uspešno {{ $aiStats['ok'] ?? 0 }}, greška {{ $aiStats['failed'] ?? 0 }}
                @if(!empty($aiStats['skipped_over_limit']))
                    , preskočeno (limit) {{ $aiStats['skipped_over_limit'] }}
                @endif
            @endif
            <span class="d-block mt-1 text-muted">
                Napomena: prvi deo pre zareza = naziv sheet-a (podela predmera / faza podugovaranja). AI predlog kategorije je informativan dok ne odobrite novu u šifarniku.
            </span>
        </div>
    @endif

    <div class="alert alert-info py-2 small">
        Stavki za dinamiku: <strong>{{ $total }}</strong>.
        Ovo nije poređenje dokumenata. U gridu je jedan predmer, red po red kao u Excelu, uključujući naslov i rekapitulaciju.
        Stavku kategorizuješ, a označene redove po potrebi spojiš u jednu poziciju pre predloga dinamike.
        Tipovi: Rad {{ $byTip['rad'] }} · Materijal {{ $byTip['materijal'] }} · RiM {{ $byTip['radimaterijal'] }}.
        @if(!empty($meta['loaded_sheets']))
            <span class="d-block mt-1">Sheet-ovi:
                @foreach($meta['loaded_sheets'] as $name => $cnt)
                    <span class="badge bg-light text-dark me-1">{{ $name }} ({{ $cnt }})</span>
                @endforeach
            </span>
        @endif
        <span class="d-block mt-2">
            <strong>Akcija po stavci:</strong>
            <em>Kreiraj novo</em> = nova stavka, kad dinamike još nema ili red ne pripada postojećoj;
            <em>Poveži postojeće</em> = označeni red ide na stavku postojeće dinamike (nova verzija, stara ostaje);
            <em>Preskoči</em> = ne ide u predlog. Naslov, napomena i rekapitulacija su podrazumevano preskočeni.
            Score ≥ 75 automatski predlaže povezivanje. Možeš promeniti match u padajućoj listi.
            <span class="d-block mt-1">
                <strong>Kategorija:</strong> match na šifarnik, ili izmeni pregled <em>Nova kategorija</em> (nivo, šifra, naziv) pa je dodaj.
                Kad dodaš grupu / vrstu / poziciju, sistem traži postojeću stavku dinamike na tom nivou (ako nema na poziciji, proverava vrstu pa grupu) i predlaže <em>Poveži postojeće</em>.
            </span>
        </span>
    </div>

    @if($sources->count())
        <div class="card mb-3">
            <div class="card-body py-2">
                <div class="small fw-semibold mb-2">Preview po izvorima</div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm btn-dark js-source-filter" data-source="all">Sve stavke</button>
                    @foreach($sources as $source)
                        <button type="button" class="btn btn-sm btn-outline-secondary js-source-filter" data-source="{{ $source->source_key }}" data-sheet-label="{{ $source->source_sheet ?: 'Sheet' }}">
                            {{ $source->source_sheet ?: 'Sheet' }}
                            <span class="text-muted">({{ $source->row_count }})</span>
                        </button>
                    @endforeach
                </div>
        </div>
    </div>
    @endif

    <div class="card mb-3 d-none" id="sheet-bulk-card">
        <div class="card-body py-2">
            <div class="small fw-semibold mb-2">Sheet: <span id="sheet-bulk-name"></span></div>
            <div class="row g-2">
                <div class="col-lg-6 position-relative">
                    <label class="form-label small mb-1" for="sheet-kat-search">Grupa ili vrsta — označene stavke</label>
                    <input type="text" id="sheet-kat-search" class="form-control form-control-sm predmer-kategorija-search" autocomplete="off" placeholder="Šifra ili naziv grupe ili vrste…">
                    <ul id="sheet-kat-results" class="list-group predmer-kategorija-results position-absolute mt-1 shadow-sm" style="z-index: 1080; max-height: 240px; overflow-y: auto; min-width: 320px; display: none;"></ul>
                </div>
                <div class="col-lg-6 d-flex align-items-end">
                    <button type="button" class="btn btn-sm btn-outline-dark" id="sheet-objedini-poziciju">Jedna pozicija — označene stavke</button>
                </div>
            </div>
            <div class="small text-muted mt-2" id="sheet-bulk-status"></div>
            <div class="small text-muted mt-1">
                Grupa ili vrsta važi za označene redove. Jedna pozicija spaja označene redove u prvu označenu stavku. Veza prethodnik / naslednik ide u obradi dinamike.
            </div>
        </div>
    </div>

    <form method="POST" action="{{ route('dinamika.predmer-prepare.propose', [$project, $draft]) }}" id="predmer-propose-form">
        @csrf

        <div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
            <button type="button" class="btn btn-sm btn-outline-secondary" id="sel-all">Označi sve</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="sel-none">Poništi</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="sel-create">Samo „kreiraj”</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="sel-link">Samo „poveži”</button>
            <span class="vr mx-1"></span>
            <span class="small text-muted">Označenima akcija:</span>
            <button type="button" class="btn btn-sm btn-outline-dark js-bulk-action" data-action="create">Kreiraj novo</button>
            <button type="button" class="btn btn-sm btn-outline-dark js-bulk-action" data-action="link">Poveži postojeće</button>
            <button type="button" class="btn btn-sm btn-outline-dark js-bulk-action" data-action="skip">Preskoči</button>
            <span class="vr mx-1"></span>
            <span class="small text-muted">Bulk tip za označene:</span>
            <button type="button" class="btn btn-sm btn-outline-primary js-bulk-tip" data-tip="rad">Rad</button>
            <button type="button" class="btn btn-sm btn-outline-warning js-bulk-tip" data-tip="materijal">Materijal</button>
            <button type="button" class="btn btn-sm btn-outline-success js-bulk-tip" data-tip="radimaterijal">RiM</button>
            <button type="submit" class="btn btn-primary btn-sm ms-auto"
                    onclick="return confirm('Nova draft verzija dinamike: postojeća se kopira; „Poveži” ažurira match, „Kreiraj novo” dodaje stavku. Nastaviti?');">
                Generiši predlog dinamike
            </button>
        </div>

        @if($draft->status === 'proposed' && $draft->dinamika_verzija_br)
            <div class="alert alert-warning py-2 small">
                Ovaj draft je već predložen kao dinamika <strong>v{{ $draft->dinamika_verzija_br }}</strong>.
                <a href="{{ route('dinamika.manage', ['project' => $project->id, 'verzija' => $draft->dinamika_verzija_br]) }}">Otvori verziju</a>
                — ponovno slanje kreira <em>novu</em> verziju.
            </div>
        @endif

        @php
            $gridGroups = [];
            foreach ($stavke as $gridRow) {
                $gridKey = (($gridRow['file_path'] ?? '') && ($gridRow['source_sheet'] ?? ''))
                    ? (($gridRow['file_path'] ?? '').'::'.($gridRow['source_sheet'] ?? ''))
                    : ('sheet:'.($gridRow['source_sheet'] ?? 'ostalo'));
                $gridGroups[$gridKey][] = $gridRow;
            }
        @endphp
        @forelse($gridGroups as $gridKey => $groupRows)
            @php
                $gridHeaders = [];
                foreach ($groupRows as $headerRow) {
                    if (! empty($headerRow['grid_headers']) && is_array($headerRow['grid_headers'])) {
                        $gridHeaders = array_values($headerRow['grid_headers']);
                        break;
                    }
                }
                $sheetTitle = $groupRows[0]['source_sheet'] ?? 'Sheet';
                $gridFilled = [];
                foreach ($gridHeaders as $gridIndex => $gridHeader) {
                    $gridFilled[$gridIndex] = false;
                }
                foreach ($groupRows as $filledRow) {
                    $filledCells = array_values($filledRow['grid_values'] ?? []);
                    foreach ($gridHeaders as $gridIndex => $gridHeader) {
                        $filledValue = $filledCells[$gridIndex] ?? '';
                        if (is_scalar($filledValue) && trim((string) $filledValue) !== '') {
                            $gridFilled[$gridIndex] = true;
                        }
                    }
                }
            @endphp
            <div class="predmer-grid-block mb-3" data-source-key="{{ $gridKey }}">
                <div class="small fw-semibold mb-1">
                    {{ $sheetTitle }}
                    <button type="button" class="btn btn-link btn-sm p-0 ms-2 js-show-sheet-cols">Prikaži skrivene kolone</button>
                </div>
        <div class="table-responsive border rounded" style="max-height: 70vh; overflow:auto;">
            <table class="table table-sm table-striped align-middle mb-0" style="font-size: 12px;">
                <thead class="table-light sticky-top">
                    <tr>
                        <th style="width:36px;"></th>
                        <th>#</th>
                        <th>Red</th>
                        @foreach($gridHeaders as $gridIndex => $gridHeader)
                            @php
                                $gridKind = \App\Support\PredmerHeaderColumns::kind(\App\Support\PredmerHeaderColumns::scalarLabel($gridHeader));
                            @endphp
                            @continue(!empty($hidePredmerPrices) && in_array($gridKind, ['cena', 'ukupno'], true))
                            <th class="predmer-sheet-col {{ empty($gridFilled[$gridIndex]) ? 'predmer-col-hidden' : '' }}" style="min-width:90px;">
                                <span>{{ is_scalar($gridHeader) ? $gridHeader : '' }}</span>
                            </th>
                        @endforeach
                        <th>Šifra</th>
                        <th style="min-width:180px;">Opis</th>
                        <th style="min-width:150px;">Pretraga kat.</th>
                        <th style="min-width:130px;">Grupa</th>
                        <th style="min-width:130px;">Vrsta</th>
                        <th style="min-width:130px;">Pozicija</th>
                        <th style="min-width:130px;">Podpozicija</th>
                        <th style="min-width:220px;">Match kategorija</th>
                        <th>Kat.</th>
                        <th>JM</th>
                        <th style="min-width:100px;">Količina</th>
                        @if(empty($hidePredmerPrices))
                        <th style="min-width:100px;">Cena</th>
                        <th style="min-width:110px;">Ukupno</th>
                        @endif
                        <th style="min-width:130px;">Tip (Rad/Mat/RiM)</th>
                        <th style="min-width:120px;">Akcija</th>
                        <th style="min-width:160px;">Napomena (faza, …)</th>
                        <th>AI</th>
                        <th>Match dinamika</th>
                        <th>Score</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($groupRows as $row)
                    @php
                        $idx = (int) ($row['_idx'] ?? 0);
                        $tip = $row['tip_angazovanja'] ?? 'radimaterijal';
                        $action = $row['match_action'] ?? 'create';
                        $score = (int) ($row['match_score'] ?? 0);
                        $grupaId = (int) ($row['grupa_radova_id'] ?? 0);
                        $vrstaId = (int) ($row['vrsta_radova_id'] ?? 0);
                        $pozId = (int) ($row['pozicija_radova_id'] ?? 0);
                        $podId = (int) ($row['podpozicija_radova_id'] ?? 0);
                        $opisVal = trim((string) ($row['opis_aktivnosti'] ?? ''));
                        $napomenaVal = trim((string) ($row['napomene'] ?? ''));
                        if ($napomenaVal === '' || str_starts_with($napomenaVal, 'Predmer draft #') || str_starts_with($napomenaVal, 'Predmer /')) {
                            $napomenaVal = trim((string) ($row['source_sheet'] ?? $row['predmer_source_sheet'] ?? ''));
                        }
                        $aiStatus = $row['ai_status'] ?? '';
                        $aiPredlog = $row['ai_predlog_nova_kategorija'] ?? '';
                        $candidates = is_array($row['match_candidates'] ?? null) ? $row['match_candidates'] : [];
                        $hasMatch = ! empty($row['match_dinamika_id']) || $candidates !== [];
                        $katCandidates = is_array($row['kat_candidates'] ?? null) ? $row['kat_candidates'] : [];
                        $katScore = (int) ($row['kat_score'] ?? 0);
                        $katAction = $row['kat_match_action'] ?? 'propose';
                        $katPredlog = trim((string) ($row['kat_predlog'] ?? $row['ai_predlog_nova_kategorija'] ?? ''));
                        $katPredlogNivo = $row['kat_predlog_nivo'] ?? 'vrsta';
                        $katPredlogNaziv = $row['kat_predlog_naziv'] ?? '';
                        $katPredlogSifra = $row['kat_predlog_sifra'] ?? '';
                    @endphp
                    <tr data-idx="{{ $idx }}"
                        data-source-key="{{ (($row['file_path'] ?? '') && ($row['source_sheet'] ?? '')) ? (($row['file_path'] ?? '').'::'.($row['source_sheet'] ?? '')) : '' }}"
                        data-sifra="{{ $row['sifra'] ?? $row['redni_broj_pozicije'] ?? '' }}"
                        data-pozicija-predmera="{{ $row['pozicija_predmera'] ?? $row['redni_broj_pozicije'] ?? '' }}"
                        @class(['table-secondary' => ($row['row_type'] ?? 'stavka') !== 'stavka'])>
                        <td>
                            <input type="checkbox" class="form-check-input js-row-sel" name="selected[]" value="{{ $idx }}"
                                   data-action="{{ $action }}" @checked(($row['row_type'] ?? 'stavka') === 'stavka')>
                        </td>
                        <td class="text-muted">{{ $row['sort_index'] ?? ($idx + 1) }}</td>
                        <td class="text-muted">{{ $row['source_row'] ?? '' }}</td>
                        @php $gridCells = array_values($row['grid_values'] ?? []); @endphp
                        @foreach($gridHeaders as $gridIndex => $gridHeader)
                            @php
                                $gridKind = \App\Support\PredmerHeaderColumns::kind(\App\Support\PredmerHeaderColumns::scalarLabel($gridHeader));
                            @endphp
                            @continue(!empty($hidePredmerPrices) && in_array($gridKind, ['cena', 'ukupno'], true))
                            <td class="small predmer-sheet-col {{ empty($gridFilled[$gridIndex]) ? 'predmer-col-hidden' : '' }}" style="max-width:220px; white-space:pre-wrap;">{{ is_scalar($gridCells[$gridIndex] ?? null) ? $gridCells[$gridIndex] : '' }}</td>
                        @endforeach
                        <td>{{ $row['sifra'] ?? $row['redni_broj_pozicije'] ?? '' }}</td>
                        <td>
                            <textarea name="rows[{{ $idx }}][opis_aktivnosti]"
                                      class="form-control form-control-sm"
                                      rows="2"
                                      style="min-width:180px;font-size:11px;">{{ $opisVal }}</textarea>
                        </td>
                        <td class="position-relative">
                            <input type="text"
                                   class="form-control form-control-sm predmer-kategorija-search"
                                   autocomplete="off"
                                   placeholder="Šifra ili naziv…"
                                   title="Pretraga po grupi, vrsti, poziciji, podpoziciji"
                                   style="min-width:140px;font-size:11px;">
                            <ul class="list-group predmer-kategorija-results position-absolute mt-1 start-0 shadow-sm"
                                style="z-index: 1080; max-height: 240px; overflow-y: auto; min-width: 320px; display: none;"></ul>
                        </td>
                        <td>
                            <select name="rows[{{ $idx }}][grupa_radova_id]"
                                    class="form-select form-select-sm js-grupa"
                                    style="min-width:130px;">
                                <option value="">—</option>
                                @foreach(($grupeRadova ?? []) as $g)
                                    <option value="{{ $g->id }}" @selected($grupaId === (int) $g->id)>
                                        {{ \Illuminate\Support\Str::limit($g->sifra.' — '.$g->naziv, 32) }}
                                    </option>
                                @endforeach
                            </select>
                        </td>
                        <td>
                            <select name="rows[{{ $idx }}][vrsta_radova_id]"
                                    class="form-select form-select-sm js-vrsta"
                                    data-grupa="{{ $grupaId }}"
                                    style="min-width:130px;"
                                    @disabled($grupaId <= 0)>
                                <option value="">—</option>
                                @foreach(($vrsteByGrupa->get($grupaId) ?? []) as $v)
                                    <option value="{{ $v->id }}" @selected($vrstaId === (int) $v->id)>
                                        {{ \Illuminate\Support\Str::limit($v->naziv, 28) }}
                                    </option>
                                @endforeach
                            </select>
                        </td>
                        <td>
                            <select name="rows[{{ $idx }}][pozicija_radova_id]"
                                    class="form-select form-select-sm js-pozicija"
                                    data-vrsta="{{ $vrstaId }}"
                                    style="min-width:130px;"
                                    @disabled($vrstaId <= 0)>
                                <option value="">—</option>
                                @foreach(($pozicijeByVrsta->get($vrstaId) ?? []) as $p)
                                    <option value="{{ $p->id }}" @selected($pozId === (int) $p->id)>
                                        {{ \Illuminate\Support\Str::limit($p->naziv, 28) }}
                                    </option>
                                @endforeach
                            </select>
                        </td>
                        <td>
                            <select name="rows[{{ $idx }}][podpozicija_radova_id]"
                                    class="form-select form-select-sm js-podpozicija"
                                    data-pozicija="{{ $pozId }}"
                                    style="min-width:130px;"
                                    @disabled($pozId <= 0)>
                                <option value="">—</option>
                                @foreach(($podpozicijeByPozicija->get($pozId) ?? []) as $pp)
                                    <option value="{{ $pp->id }}" @selected($podId === (int) $pp->id)>
                                        {{ \Illuminate\Support\Str::limit($pp->naziv, 28) }}
                                    </option>
                                @endforeach
                            </select>
                        </td>
                        <td>
                            @if($katCandidates !== [])
                                <select class="form-select form-select-sm js-kat-match" style="min-width:210px;">
                                    <option value="">— nema / predlog nove —</option>
                                    @foreach($katCandidates as $kc)
                                        <option value="{{ $kc['key'] ?? '' }}"
                                                data-grupa="{{ $kc['grupa_radova_id'] ?? '' }}"
                                                data-vrsta="{{ $kc['vrsta_radova_id'] ?? '' }}"
                                                data-pozicija="{{ $kc['pozicija_radova_id'] ?? '' }}"
                                                data-podpozicija="{{ $kc['podpozicija_radova_id'] ?? '' }}"
                                                @selected(($row['kat_match_key'] ?? '') === ($kc['key'] ?? '') && $katAction === 'link')>
                                            {{ (int) ($kc['score'] ?? 0) }} · {{ \Illuminate\Support\Str::limit($kc['label'] ?? '', 70) }}
                                        </option>
                                    @endforeach
                                </select>
                            @endif
                            <button type="button"
                                    class="btn btn-link btn-sm px-0 mt-1 js-kat-new-toggle"
                                    title="Kreiraj novu kategoriju u šifarniku">
                                + Nova kategorija
                            </button>
                            <div class="border rounded p-2 mt-1 bg-light js-kat-new d-none"
                                 style="min-width:270px;">
                                <div class="small fw-semibold mb-2">Kreiranje kategorije</div>
                                <div class="row g-2 align-items-end">
                                    <div class="col-12 col-md-4">
                                        <label class="form-label small mb-1">Nivo</label>
                                        <select class="form-select form-select-sm js-kat-nivo">
                                            <option value="grupa" @selected($katPredlogNivo === 'grupa')>Grupa</option>
                                            <option value="vrsta" @selected($katPredlogNivo === 'vrsta' || $katPredlogNivo === '')>Vrsta</option>
                                            <option value="pozicija" @selected($katPredlogNivo === 'pozicija')>Pozicija</option>
                                            <option value="podpozicija" @selected($katPredlogNivo === 'podpozicija')>Podpozicija</option>
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-3">
                                        <label class="form-label small mb-1">Šifra</label>
                                        <input type="text"
                                               class="form-control form-control-sm js-kat-sifra"
                                               value="{{ $katPredlogSifra }}"
                                               maxlength="64"
                                               placeholder="Prva slobodna šifra">
                                    </div>
                                    <div class="col-12 col-md-5">
                                        <label class="form-label small mb-1">Naziv</label>
                                        <input type="text"
                                               class="form-control form-control-sm js-kat-naziv"
                                               value="{{ $katPredlogNaziv }}"
                                               maxlength="255"
                                               placeholder="Naziv kategorije">
                                    </div>
                                    <div class="col-12">
                                        <button type="button" class="btn btn-sm btn-outline-primary w-100 js-kat-add">
                                            Kreiraj kategoriju
                                        </button>
                                    </div>
                                </div>
                                <div class="small text-muted mt-2 js-kat-hint">
                                    Roditelj se uzima iz trenutno izabranih lista (grupa → vrsta → pozicija).
                                    Šifra se predlaže kao prva slobodna na tom nivou.
                                </div>
                                <div class="small text-danger mt-1 d-none js-kat-error"></div>
                            </div>
                            @if($katAction === 'link' && !empty($row['kat_label']))
                                <div class="small text-success mt-1 js-kat-linked-label">{{ \Illuminate\Support\Str::limit($row['kat_label'], 70) }}</div>
                            @endif
                        </td>
                        <td>
                            <span class="badge {{ $katScore >= 70 ? 'bg-success' : ($katScore >= 40 ? 'bg-warning text-dark' : 'bg-light text-dark') }}">
                                {{ $katScore }}
                            </span>
                        </td>
                        <td>
                            <input type="text"
                                   name="rows[{{ $idx }}][jedinica_mere]"
                                   class="form-control form-control-sm"
                                   value="{{ $row['jedinica_mere'] ?? '' }}"
                                   maxlength="50"
                                   placeholder="JM"
                                   style="min-width:70px;">
                        </td>
                        <td>
                            @php
                                $kolVal = $row['kolicina_final'] ?? $row['kolicina'] ?? '';
                                if (is_float($kolVal) || is_int($kolVal)) {
                                    $kolVal = rtrim(rtrim(number_format((float) $kolVal, 3, ',', ''), '0'), ',');
                                }
                            @endphp
                            <input type="text"
                                   name="rows[{{ $idx }}][kolicina]"
                                   class="form-control form-control-sm"
                                   value="{{ $kolVal }}"
                                   placeholder="0"
                                   style="min-width:90px;">
                        </td>
                        @if(empty($hidePredmerPrices))
                        <td>
                            @php
                                $cenaVal = $row['cena'] ?? '';
                                if (is_float($cenaVal) || is_int($cenaVal)) {
                                    $cenaVal = rtrim(rtrim(number_format((float) $cenaVal, 4, ',', ''), '0'), ',');
                                }
                            @endphp
                            <input type="text"
                                   class="form-control form-control-sm"
                                   value="{{ $cenaVal }}"
                                   readonly
                                   style="min-width:90px;background:#f8f9fa;">
                        </td>
                        <td>
                            @php
                                $ukVal = $row['vrednost_izlazna_ponuda'] ?? '';
                                if (is_float($ukVal) || is_int($ukVal)) {
                                    $ukVal = rtrim(rtrim(number_format((float) $ukVal, 2, ',', ''), '0'), ',');
                                }
                            @endphp
                            <input type="text"
                                   class="form-control form-control-sm"
                                   value="{{ $ukVal }}"
                                   readonly
                                   style="min-width:100px;background:#f8f9fa;">
                        </td>
                        @endif
                        <td>
                            <select name="rows[{{ $idx }}][tip_angazovanja]" class="form-select form-select-sm js-tip">
                                <option value="rad" @selected($tip === 'rad')>Rad</option>
                                <option value="materijal" @selected($tip === 'materijal')>Materijal</option>
                                <option value="radimaterijal" @selected($tip === 'radimaterijal')>RiM</option>
                            </select>
                        </td>
                        <td>
                            <select name="rows[{{ $idx }}][match_action]" class="form-select form-select-sm js-action">
                                <option value="create" @selected($action === 'create')>Kreiraj novo</option>
                                <option value="link" @selected($action === 'link') @disabled(! $hasMatch)>Poveži postojeće</option>
                                <option value="skip" @selected($action === 'skip')>Preskoči</option>
                            </select>
                            <select name="rows[{{ $idx }}][match_dinamika_id]" class="form-select form-select-sm mt-1 js-match-id {{ $hasMatch ? '' : 'd-none' }}" style="min-width:150px;">
                                <option value="">— izaberi stavku —</option>
                                @forelse($candidates as $cand)
                                    <option value="{{ $cand['id'] }}" @selected((int) ($row['match_dinamika_id'] ?? 0) === (int) $cand['id'])>
                                        {{ ($cand['score'] ?? 0) }} · {{ $cand['label'] ?? ('#'.$cand['id']) }}
                                    </option>
                                @empty
                                    @if(!empty($row['match_dinamika_id']))
                                        <option value="{{ $row['match_dinamika_id'] }}" selected>
                                            {{ $row['match_label'] ?? ('#'.$row['match_dinamika_id']) }}
                                        </option>
                                    @endif
                                @endforelse
                            </select>
                        </td>
                        <td>
                            <textarea name="rows[{{ $idx }}][napomene]"
                                      class="form-control form-control-sm"
                                      rows="2"
                                      placeholder="Naziv sheet-a (faza)…"
                                      style="min-width:150px;font-size:11px;">{{ $napomenaVal }}</textarea>
                            @if($aiPredlog !== '')
                                <div class="small text-info mt-1" title="Predlog nove kategorije">{{ \Illuminate\Support\Str::limit($aiPredlog, 40) }}</div>
                            @endif
                        </td>
                        <td class="small">
                            @if($aiStatus === 'ok')
                                <span class="badge bg-success" title="confidence {{ $row['ai_confidence'] ?? '?' }}">OK</span>
                            @elseif($aiStatus === 'failed')
                                <span class="badge bg-danger" title="{{ $row['ai_note'] ?? '' }}">fail</span>
                            @elseif($aiStatus !== '')
                                <span class="badge bg-light text-dark">{{ $aiStatus }}</span>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td class="small js-match-label">
                            @if(!empty($row['match_label']))
                                {{ $row['match_label'] }}
                            @else
                                <span class="text-muted">nema matcha — kreiraj novo</span>
                            @endif
                        </td>
                        <td>
                            <span class="badge js-match-score {{ $score >= 75 ? 'bg-success' : ($score >= 40 ? 'bg-warning text-dark' : 'bg-light text-dark') }}">
                                {{ $score }}
                            </span>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
            </div>
        @empty
            <div class="text-muted p-3">Nema stavki u draftu. Ponovo učitaj predmer da grid dobije redove Excela.</div>
        @endforelse
    </form>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const URL_VRSTE = @json(url('/ajax/vrste-radova'));
    const URL_POZ = @json(url('/ajax/pozicije-radova'));
    const URL_POD = @json(url('/ajax/podpozicije-radova'));
    const csrfToken = document.querySelector('#predmer-propose-form input[name="_token"]')?.value
        || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        || '';

    const sels = () => [...document.querySelectorAll('.js-row-sel')];
    document.querySelectorAll('.predmer-grid-block table').forEach(function (table) {
        const head = table.querySelector('thead tr');
        if (!head) return;
        [...head.children].forEach(function (th, index) {
            if (index === 0) return;
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn btn-link btn-sm p-0 ms-1 lh-1 js-hide-col';
            btn.title = 'Sakrij kolonu ako nije relevantna';
            btn.textContent = '×';
            btn.addEventListener('click', function (event) {
                event.preventDefault();
                table.querySelectorAll('tr').forEach(function (tr) {
                    const cell = tr.children[index];
                    if (cell) cell.classList.add('predmer-col-hidden');
                });
            });
            th.appendChild(btn);
        });
    });
    document.querySelectorAll('.js-show-sheet-cols').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const table = btn.closest('.predmer-grid-block')?.querySelector('table');
            if (!table) return;
            table.querySelectorAll('.predmer-col-hidden').forEach(function (cell) {
                cell.classList.remove('predmer-col-hidden');
            });
        });
    });
    document.getElementById('sel-all')?.addEventListener('click', () => sels().forEach(c => c.checked = true));
    document.getElementById('sel-none')?.addEventListener('click', () => sels().forEach(c => c.checked = false));
    document.getElementById('sel-create')?.addEventListener('click', () => {
        sels().forEach(c => { c.checked = c.dataset.action === 'create'; });
    });
    document.getElementById('sel-link')?.addEventListener('click', () => {
        sels().forEach(c => { c.checked = c.dataset.action === 'link'; });
    });
    document.querySelectorAll('.js-action').forEach(sel => {
        sel.addEventListener('change', () => {
            const row = sel.closest('tr');
            const cb = row?.querySelector('.js-row-sel');
            if (cb) cb.dataset.action = sel.value;
            if (sel.value === 'link') {
                const matchSel = row?.querySelector('.js-match-id');
                const linkOpt = [...sel.options].find(o => o.value === 'link');
                if (linkOpt && matchSel && !matchSel.value) {
                    sel.value = 'create';
                    if (cb) cb.dataset.action = 'create';
                }
            }
        });
    });
    document.querySelectorAll('.js-bulk-action').forEach(btn => {
        btn.addEventListener('click', () => {
            const action = btn.dataset.action;
            sels().filter(c => c.checked).forEach(c => {
                const row = c.closest('tr');
                const actionEl = row?.querySelector('.js-action');
                if (!actionEl) return;
                const opt = [...actionEl.options].find(o => o.value === action);
                if (opt && !opt.disabled) {
                    actionEl.value = action;
                    c.dataset.action = action;
                }
            });
        });
    });
    document.querySelectorAll('.js-bulk-tip').forEach(btn => {
        btn.addEventListener('click', () => {
            const tip = btn.dataset.tip;
            sels().filter(c => c.checked).forEach(c => {
                const row = c.closest('tr');
                const tipEl = row?.querySelector('.js-tip');
                if (tipEl) tipEl.value = tip;
            });
        });
    });
    document.querySelectorAll('.js-source-filter').forEach(btn => {
        btn.addEventListener('click', () => {
            const source = btn.dataset.source || 'all';
            document.querySelectorAll('.js-source-filter').forEach(x => {
                x.classList.remove('btn-dark', 'text-white');
                if (!x.classList.contains('btn-outline-secondary')) {
                    x.classList.add('btn-outline-secondary');
                }
            });
            btn.classList.remove('btn-outline-secondary');
            btn.classList.add('btn-dark', 'text-white');
            document.querySelectorAll('#predmer-propose-form .predmer-grid-block').forEach(block => {
                const blockSource = block.dataset.sourceKey || '';
                block.style.display = (source === 'all' || blockSource === source) ? '' : 'none';
            });
            document.querySelectorAll('#predmer-propose-form tbody tr[data-source-key]').forEach(row => {
                const rowSource = row.dataset.sourceKey || '';
                row.style.display = (source === 'all' || rowSource === source) ? '' : 'none';
            });
            syncSheetTools(source, btn);
        });
    });

    function labelItem(item) {
        const sifra = item.sifra ? String(item.sifra) + ' — ' : '';
        return sifra + (item.naziv || item.name || '');
    }

    function resetSelect(sel, placeholder, disabled) {
        if (!sel) return;
        sel.innerHTML = '';
        const o = document.createElement('option');
        o.value = '';
        o.textContent = placeholder;
        sel.appendChild(o);
        sel.value = '';
        sel.disabled = !!disabled;
    }

    function fillSelect(sel, items, placeholder, selectedId) {
        if (!sel) return;
        resetSelect(sel, placeholder, false);
        (items || []).forEach(function (item) {
            const o = document.createElement('option');
            o.value = String(item.id);
            o.textContent = labelItem(item).slice(0, 40);
            if (selectedId != null && selectedId !== '' && String(selectedId) === String(item.id)) {
                o.selected = true;
            }
            sel.appendChild(o);
        });
        if (selectedId != null && selectedId !== '') sel.value = String(selectedId);
        sel.disabled = false;
    }

    function loadVrste(tr, selectedId) {
        const grupa = tr.querySelector('.js-grupa');
        const vrsta = tr.querySelector('.js-vrsta');
        const poz = tr.querySelector('.js-pozicija');
        const pod = tr.querySelector('.js-podpozicija');
        const grupaId = grupa?.value || '';
        resetSelect(vrsta, '—', !grupaId);
        resetSelect(poz, '—', true);
        resetSelect(pod, '—', true);
        if (!grupaId) return Promise.resolve();
        return fetch(URL_VRSTE + '/' + encodeURIComponent(grupaId), {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        })
            .then(r => r.json())
            .then(data => fillSelect(vrsta, data, '—', selectedId || null))
            .catch(() => {});
    }

    function loadPozicije(tr, selectedId) {
        const vrsta = tr.querySelector('.js-vrsta');
        const poz = tr.querySelector('.js-pozicija');
        const pod = tr.querySelector('.js-podpozicija');
        const vrstaId = vrsta?.value || '';
        resetSelect(poz, '—', !vrstaId);
        resetSelect(pod, '—', true);
        if (!vrstaId) return Promise.resolve();
        return fetch(URL_POZ + '/' + encodeURIComponent(vrstaId), {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        })
            .then(r => r.json())
            .then(data => fillSelect(poz, data, '—', selectedId || null))
            .catch(() => {});
    }

    function loadPodpozicije(tr, selectedId) {
        const poz = tr.querySelector('.js-pozicija');
        const pod = tr.querySelector('.js-podpozicija');
        const pozId = poz?.value || '';
        resetSelect(pod, '—', !pozId);
        if (!pozId) return Promise.resolve();
        return fetch(URL_POD + '/' + encodeURIComponent(pozId), {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        })
            .then(r => r.json())
            .then(data => fillSelect(pod, data, '—', selectedId || null))
            .catch(() => {});
    }

    function applyKategorijaToRow(tr, item) {
        if (!tr || !item) return Promise.resolve();
        const grupa = tr.querySelector('.js-grupa');
        if (item.grupa_radova_id && grupa) {
            grupa.value = String(item.grupa_radova_id);
        }
        return loadVrste(tr, item.vrsta_radova_id || null)
            .then(function () { return loadPozicije(tr, item.pozicija_radova_id || null); })
            .then(function () { return loadPodpozicije(tr, item.podpozicija_radova_id || null); })
            .then(function () { return rematchDinamika(tr); });
    }

    const matchDinamikaUrl = @json(route('dinamika.predmer-prepare.match-dinamika', $project));

    function rematchDinamika(tr) {
        if (!tr) return Promise.resolve();
        const payload = {
            opis_aktivnosti: tr.querySelector('textarea[name$="[opis_aktivnosti]"]')?.value || '',
            sifra: tr.dataset.sifra || '',
            pozicija_predmera: tr.dataset.pozicijaPredmera || '',
            jedinica_mere: tr.querySelector('input[name$="[jedinica_mere]"]')?.value || '',
            grupa_radova_id: tr.querySelector('.js-grupa')?.value || null,
            vrsta_radova_id: tr.querySelector('.js-vrsta')?.value || null,
            pozicija_radova_id: tr.querySelector('.js-pozicija')?.value || null,
            podpozicija_radova_id: tr.querySelector('.js-podpozicija')?.value || null,
        };
        return fetch(matchDinamikaUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(payload),
        })
            .then(r => r.json())
            .then(data => {
                if (!data || !data.success) return;
                applyDinamikaMatch(tr, data);
            })
            .catch(() => {});
    }

    function applyDinamikaMatch(tr, data) {
        const actionEl = tr.querySelector('.js-action');
        const matchSel = tr.querySelector('.js-match-id');
        const linkOpt = actionEl ? [...actionEl.options].find(o => o.value === 'link') : null;
        const cb = tr.querySelector('.js-row-sel');
        const candidates = Array.isArray(data.match_candidates) ? data.match_candidates : [];
        const hasMatch = candidates.length > 0 || !!data.match_dinamika_id;
        const action = data.match_action || (hasMatch && (data.match_score || 0) >= 75 ? 'link' : 'create');

        if (linkOpt) {
            linkOpt.disabled = !hasMatch;
        }
        if (matchSel) {
            matchSel.innerHTML = '';
            const placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = '— izaberi stavku —';
            matchSel.appendChild(placeholder);
            candidates.forEach(function (cand) {
                const o = document.createElement('option');
                o.value = String(cand.id);
                o.textContent = (cand.score || 0) + ' · ' + (cand.label || ('#' + cand.id));
                if (String(cand.id) === String(data.match_dinamika_id || '')) {
                    o.selected = true;
                }
                matchSel.appendChild(o);
            });
            if (data.match_dinamika_id) {
                matchSel.value = String(data.match_dinamika_id);
            }
            matchSel.classList.toggle('d-none', !hasMatch);
        }
        if (actionEl && actionEl.value !== 'skip') {
            if (hasMatch && action === 'link' && linkOpt && !linkOpt.disabled) {
                actionEl.value = 'link';
            } else if (actionEl.value === 'link' && !hasMatch) {
                actionEl.value = 'create';
            }
            if (cb) cb.dataset.action = actionEl.value;
        }

        const labelEl = tr.querySelector('.js-match-label');
        if (labelEl) {
            if (data.match_label) {
                labelEl.textContent = data.match_label;
            } else {
                labelEl.innerHTML = '<span class="text-muted">nema matcha — kreiraj novo</span>';
            }
        }
        const scoreEl = tr.querySelector('.js-match-score');
        if (scoreEl) {
            const score = parseInt(data.match_score || 0, 10);
            scoreEl.textContent = String(score);
            scoreEl.classList.remove('bg-success', 'bg-warning', 'text-dark', 'bg-light');
            if (score >= 75) {
                scoreEl.classList.add('bg-success');
            } else if (score >= 40) {
                scoreEl.classList.add('bg-warning', 'text-dark');
            } else {
                scoreEl.classList.add('bg-light', 'text-dark');
            }
        }
    }

    const storeKatUrl = @json(route('dinamika.predmer-prepare.store-kategorija', $project));

    document.querySelectorAll('.js-kat-match').forEach(sel => {
        sel.addEventListener('change', () => {
            const tr = sel.closest('tr');
            const opt = sel.selectedOptions[0];
            const box = tr?.querySelector('.js-kat-new');
            const linked = tr?.querySelector('.js-kat-linked-label');
            if (!tr || !opt) return;
            if (!opt.value) {
                if (box) box.classList.remove('d-none');
                if (linked) linked.classList.add('d-none');
                return;
            }
            applyKategorijaToRow(tr, {
                grupa_radova_id: opt.dataset.grupa || null,
                vrsta_radova_id: opt.dataset.vrsta || null,
                pozicija_radova_id: opt.dataset.pozicija || null,
                podpozicija_radova_id: opt.dataset.podpozicija || null,
            });
            if (box) box.classList.add('d-none');
            if (linked) linked.classList.remove('d-none');
        });
    });

    document.querySelectorAll('.js-kat-new-toggle').forEach(btn => {
        btn.addEventListener('click', () => {
            const tr = btn.closest('tr');
            const box = tr?.querySelector('.js-kat-new');
            if (!box) return;
            box.classList.toggle('d-none');
            if (!box.classList.contains('d-none')) {
                box.querySelector('.js-kat-naziv')?.focus();
            }
        });
    });

    document.querySelectorAll('.js-kat-add').forEach(btn => {
        btn.addEventListener('click', () => {
            const tr = btn.closest('tr');
            if (!tr) return;
            const box = tr.querySelector('.js-kat-new');
            const grupa = tr.querySelector('.js-grupa')?.value || '';
            const vrsta = tr.querySelector('.js-vrsta')?.value || '';
            const poz = tr.querySelector('.js-pozicija')?.value || '';
            const jm = tr.querySelector('input[name$="[jedinica_mere]"]')?.value || '';
            const nivo = box?.querySelector('.js-kat-nivo')?.value || 'vrsta';
            const naziv = (box?.querySelector('.js-kat-naziv')?.value || '').trim();
            const sifra = (box?.querySelector('.js-kat-sifra')?.value || '').trim();
            const errorEl = box?.querySelector('.js-kat-error');
            const showError = function (message) {
                if (errorEl) {
                    errorEl.textContent = message;
                    errorEl.classList.remove('d-none');
                }
            };
            if (errorEl) {
                errorEl.textContent = '';
                errorEl.classList.add('d-none');
            }
            if (!naziv) {
                showError('Unesite naziv kategorije.');
                return;
            }
            if (nivo === 'grupa' && !sifra) {
                showError('Za novu grupu unesite šifru.');
                return;
            }
            if (nivo !== 'grupa' && !grupa) {
                showError('Prvo izaberite grupu radova.');
                return;
            }
            if (nivo === 'podpozicija' && !poz) {
                showError('Za podpoziciju prvo izaberite poziciju.');
                return;
            }
            btn.disabled = true;
            fetch(storeKatUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    nivo: nivo,
                    naziv: naziv,
                    sifra: sifra || null,
                    grupa_radova_id: grupa || null,
                    vrsta_radova_id: vrsta || null,
                    pozicija_radova_id: poz || null,
                    jedinica_mere: jm || null,
                }),
            })
                .then(r => r.json().then(data => ({ ok: r.ok, data })))
                .then(({ ok, data }) => {
                    if (!ok || !data.success) {
                        throw new Error(data.error || 'Dodavanje kategorije nije uspelo.');
                    }
                    return applyKategorijaToRow(tr, data.item).then(() => {
                        if (box) {
                            box.classList.add('border-success');
                            const title = box.querySelector('.fw-semibold');
                            if (title) title.textContent = 'Kategorija je kreirana';
                            if (errorEl) {
                                errorEl.textContent = 'Kategorija je dodata u šifarnik i primenjena na ovu stavku.';
                                errorEl.classList.remove('d-none', 'text-danger');
                                errorEl.classList.add('text-success');
                            }
                        }
                        btn.remove();
                    });
                })
                .catch(err => showError(err.message || String(err)))
                .finally(() => { btn.disabled = false; });
        });
    });

    function initPredmerKategorijaSearch(input) {
        if (!input || input.dataset.kategorijaSearchBound === '1') return;
        input.dataset.kategorijaSearchBound = '1';

        const tr = input.closest('tr');
        const resultsEl = tr?.querySelector('.predmer-kategorija-results');
        if (!tr || !resultsEl) return;

        let timer = null;
        const searchUrl = @json(route('ajax.search-kategorije'));

        function hideResults() {
            resultsEl.innerHTML = '';
            resultsEl.style.display = 'none';
        }

        function showResults() {
            if (resultsEl.children.length) {
                resultsEl.style.display = 'block';
            }
        }

        if (resultsEl.dataset.kategorijaResultsBound !== '1') {
            resultsEl.dataset.kategorijaResultsBound = '1';
            resultsEl.addEventListener('mousedown', function (e) {
                const li = e.target.closest('li[data-kategorija-payload]');
                if (!li) return;
                e.preventDefault();
                e.stopPropagation();
                try {
                    const item = JSON.parse(decodeURIComponent(li.dataset.kategorijaPayload));
                    applyKategorijaToRow(tr, item).then(function () {
                        input.value = item.label || '';
                        hideResults();
                    });
                } catch (err) {
                    console.error('Predmer kategorija selection error', err);
                }
            });
        }

        input.addEventListener('input', function () {
            const q = this.value.trim();
            clearTimeout(timer);
            hideResults();
            if (q.length < 1) return;

            timer = setTimeout(function () {
                fetch(searchUrl + '?q=' + encodeURIComponent(q), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        resultsEl.innerHTML = '';
                        if (!data || !data.length) {
                            resultsEl.innerHTML = '<li class="list-group-item text-muted small">Nema rezultata</li>';
                            showResults();
                            return;
                        }
                        data.forEach(function (item) {
                            const li = document.createElement('li');
                            li.className = 'list-group-item list-group-item-action py-1 px-2';
                            li.style.cursor = 'pointer';
                            li.dataset.kategorijaPayload = encodeURIComponent(JSON.stringify(item));
                            const typeLabel = item.type
                                ? String(item.type).charAt(0).toUpperCase() + String(item.type).slice(1)
                                : '';
                            li.innerHTML = '<div class="fw-semibold small">' + (item.label || '') + '</div>'
                                + (typeLabel ? '<div class="text-muted" style="font-size:10px;">' + typeLabel + '</div>' : '');
                            resultsEl.appendChild(li);
                        });
                        showResults();
                    })
                    .catch(function (err) {
                        console.error('Predmer kategorija search error', err);
                    });
            }, 250);
        });

        input.addEventListener('focus', function () {
            if (resultsEl.children.length) showResults();
        });
    }

    if (!window.__predmerKategorijaOutsideBound) {
        window.__predmerKategorijaOutsideBound = true;
        document.addEventListener('mousedown', function (e) {
            if (e.target.closest('.predmer-kategorija-search') || e.target.closest('.predmer-kategorija-results')) {
                return;
            }
            document.querySelectorAll('.predmer-kategorija-results').forEach(function (el) {
                el.innerHTML = '';
                el.style.display = 'none';
            });
        });
    }

    document.querySelectorAll('.predmer-kategorija-search').forEach(initPredmerKategorijaSearch);

    document.querySelectorAll('#predmer-propose-form tbody tr').forEach(function (tr) {
        const grupa = tr.querySelector('.js-grupa');
        const vrsta = tr.querySelector('.js-vrsta');
        const poz = tr.querySelector('.js-pozicija');
        const pod = tr.querySelector('.js-podpozicija');
        if (!grupa) return;
        grupa.addEventListener('change', function () {
            loadVrste(tr, null).then(function () { rematchDinamika(tr); });
        });
        vrsta?.addEventListener('change', function () {
            loadPozicije(tr, null).then(function () { rematchDinamika(tr); });
        });
        poz?.addEventListener('change', function () {
            loadPodpozicije(tr, null).then(function () { rematchDinamika(tr); });
        });
        pod?.addEventListener('change', function () { rematchDinamika(tr); });
    });

    const proposeForm = document.getElementById('predmer-propose-form');
    if (proposeForm) {
        proposeForm.addEventListener('submit', function () {
            proposeForm.querySelectorAll('.js-vrsta, .js-pozicija, .js-podpozicija').forEach(function (el) {
                if (el.disabled && el.value) el.disabled = false;
            });
        });
    }

    const sheetSearchUrl = @json(route('ajax.search-kategorije'));

    function sheetRows() {
        return [...document.querySelectorAll('#predmer-propose-form tbody tr[data-idx]')]
            .filter(tr => tr.style.display !== 'none' && tr.closest('.predmer-grid-block')?.style.display !== 'none');
    }

    function checkedSheetRows() {
        return sheetRows().filter(tr => tr.querySelector('.js-row-sel')?.checked);
    }

    function rowCaption(tr) {
        if (!tr) return '';
        const sifra = (tr.dataset.sifra || '').trim();
        const num = tr.querySelector('td:nth-child(2)')?.textContent?.trim() || tr.dataset.idx || '';
        return sifra || ('#' + num);
    }

    function syncSheetTools(source, btn) {
        const card = document.getElementById('sheet-bulk-card');
        if (!card) return;
        const single = source && source !== 'all';
        card.classList.toggle('d-none', !single);
        const nameEl = document.getElementById('sheet-bulk-name');
        if (nameEl) nameEl.textContent = single ? (btn?.dataset.sheetLabel || 'Sheet') : '';
        const status = document.getElementById('sheet-bulk-status');
        if (status) status.textContent = '';
    }

    function setSheetStatus(text) {
        const status = document.getElementById('sheet-bulk-status');
        if (status) status.textContent = text || '';
    }

    async function fetchJson(url) {
        const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
        return response.json();
    }

    async function runPool(items, limit, worker) {
        let cursor = 0;
        async function next() {
            if (cursor >= items.length) return;
            const item = items[cursor++];
            await worker(item);
            return next();
        }
        const workers = [];
        const count = Math.min(limit, items.length);
        for (let i = 0; i < count; i++) workers.push(next());
        await Promise.all(workers);
    }

    async function applyDepth(rows, item, depth) {
        if (!rows.length) {
            setSheetStatus('Nema stavki za dodelu.');
            return;
        }
        setSheetStatus('Dodeljujem ' + rows.length + ' stavki…');
        const grupaId = item.grupa_radova_id ? String(item.grupa_radova_id) : '';
        const vrstaId = depth !== 'grupa' && item.vrsta_radova_id ? String(item.vrsta_radova_id) : '';
        const pozId = (depth === 'pozicija' || depth === 'podpozicija') && item.pozicija_radova_id
            ? String(item.pozicija_radova_id) : '';
        const podId = depth === 'podpozicija' && item.podpozicija_radova_id ? String(item.podpozicija_radova_id) : '';
        let vrste = [];
        let pozicije = [];
        let podovi = [];
        if (grupaId) vrste = await fetchJson(URL_VRSTE + '/' + encodeURIComponent(grupaId)).catch(function () { return []; });
        if (vrstaId && (depth === 'pozicija' || depth === 'podpozicija')) {
            pozicije = await fetchJson(URL_POZ + '/' + encodeURIComponent(vrstaId)).catch(function () { return []; });
        }
        if (pozId && depth === 'podpozicija') {
            podovi = await fetchJson(URL_POD + '/' + encodeURIComponent(pozId)).catch(function () { return []; });
        }
        rows.forEach(function (tr) {
            const grupa = tr.querySelector('.js-grupa');
            const vrsta = tr.querySelector('.js-vrsta');
            const poz = tr.querySelector('.js-pozicija');
            const pod = tr.querySelector('.js-podpozicija');
            if (grupa && grupaId) grupa.value = grupaId;
            if (depth === 'grupa') {
                fillSelect(vrsta, vrste, '—', null);
                if (vrsta) vrsta.value = '';
                resetSelect(poz, '—', true);
                resetSelect(pod, '—', true);
            } else if (depth === 'vrsta') {
                fillSelect(vrsta, vrste, '—', vrstaId || null);
                resetSelect(poz, '—', true);
                resetSelect(pod, '—', true);
            } else if (depth === 'pozicija') {
                fillSelect(vrsta, vrste, '—', vrstaId || null);
                fillSelect(poz, pozicije, '—', pozId || null);
                resetSelect(pod, '—', true);
            } else {
                fillSelect(vrsta, vrste, '—', vrstaId || null);
                fillSelect(poz, pozicije, '—', pozId || null);
                fillSelect(pod, podovi, '—', podId || null);
            }
        });
        let done = 0;
        await runPool(rows, 4, async function (tr) {
            await rematchDinamika(tr);
            done++;
            setSheetStatus('Uparivanje sa dinamikom ' + done + '/' + rows.length);
        });
        setSheetStatus('Dodeljeno na ' + rows.length + ' stavki.');
    }

    function bindPicker(input, resultsEl, accept, onPick) {
        if (!input || !resultsEl) return;
        let timer = null;
        function hide() {
            resultsEl.innerHTML = '';
            resultsEl.style.display = 'none';
        }
        resultsEl.addEventListener('mousedown', function (e) {
            const li = e.target.closest('li[data-kategorija-payload]');
            if (!li) return;
            e.preventDefault();
            try {
                const item = JSON.parse(decodeURIComponent(li.dataset.kategorijaPayload));
                hide();
                input.value = '';
                onPick(item);
            } catch (err) {
                console.error(err);
            }
        });
        input.addEventListener('input', function () {
            const q = this.value.trim();
            clearTimeout(timer);
            hide();
            if (q.length < 1) return;
            timer = setTimeout(function () {
                fetch(sheetSearchUrl + '?q=' + encodeURIComponent(q), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        resultsEl.innerHTML = '';
                        const rows = (data || []).filter(function (item) { return accept.indexOf(item.type) !== -1; });
                        if (!rows.length) {
                            const li = document.createElement('li');
                            li.className = 'list-group-item text-muted small';
                            li.textContent = 'Nema rezultata za ovaj nivo';
                            resultsEl.appendChild(li);
                            resultsEl.style.display = 'block';
                            return;
                        }
                        rows.forEach(function (item) {
                            const li = document.createElement('li');
                            li.className = 'list-group-item list-group-item-action py-1 px-2';
                            li.style.cursor = 'pointer';
                            li.dataset.kategorijaPayload = encodeURIComponent(JSON.stringify(item));
                            const title = document.createElement('div');
                            title.className = 'fw-semibold small';
                            title.textContent = item.label || '';
                            const sub = document.createElement('div');
                            sub.className = 'text-muted';
                            sub.style.fontSize = '10px';
                            sub.textContent = item.type || '';
                            li.appendChild(title);
                            li.appendChild(sub);
                            resultsEl.appendChild(li);
                        });
                        resultsEl.style.display = 'block';
                    })
                    .catch(function (err) { console.error(err); });
            }, 250);
        });
    }

    bindPicker(
        document.getElementById('sheet-kat-search'),
        document.getElementById('sheet-kat-results'),
        ['grupa', 'vrsta'],
        function (item) {
            const rows = checkedSheetRows();
            if (!rows.length) {
                setSheetStatus('Označite stavke kojima dodeljujete grupu ili vrstu.');
                return;
            }
            applyDepth(rows, item, item.type).catch(function (err) {
                setSheetStatus(err.message || 'Dodela nije uspela.');
            });
        }
    );
    function parseKol(raw) {
        const s = String(raw || '').trim().replace(/\s/g, '').replace(',', '.');
        if (s === '' || !isFinite(Number(s))) return null;
        return Number(s);
    }

    function formatKol(n) {
        const rounded = Math.round(n * 1000) / 1000;
        return String(rounded).replace('.', ',');
    }

    document.getElementById('sheet-objedini-poziciju')?.addEventListener('click', function () {
        const rows = checkedSheetRows().filter(function (tr) { return !tr.dataset.mergedInto; });
        if (rows.length < 2) {
            setSheetStatus('Označite bar dve stavke koje treba objediniti u jednu poziciju.');
            return;
        }
        const keeper = rows[0];
        const rest = rows.slice(1);
        const keeperKol = keeper.querySelector('input[name$="[kolicina]"]');
        const keeperJm = (keeper.querySelector('input[name$="[jedinica_mere]"]')?.value || '').trim().toLowerCase();
        let sum = parseKol(keeperKol ? keeperKol.value : '');
        const notes = [];
        let qtyLeftOut = 0;
        rest.forEach(function (tr) {
            const jm = (tr.querySelector('input[name$="[jedinica_mere]"]')?.value || '').trim().toLowerCase();
            const kol = parseKol(tr.querySelector('input[name$="[kolicina]"]')?.value);
            const sifra = rowCaption(tr);
            const opis = (tr.querySelector('textarea[name$="[opis_aktivnosti]"]')?.value || '').replace(/\s+/g, ' ').trim().slice(0, 80);
            if (kol != null && (jm === '' || keeperJm === '' || jm === keeperJm)) {
                sum = (sum || 0) + kol;
            } else if (kol != null) {
                qtyLeftOut++;
            }
            notes.push(sifra + (opis ? ' ' + opis : ''));
            const action = tr.querySelector('.js-action');
            const cb = tr.querySelector('.js-row-sel');
            if (action) {
                action.value = 'skip';
                if (cb) cb.dataset.action = 'skip';
            }
            if (cb) cb.checked = false;
            tr.dataset.mergedInto = keeper.dataset.idx;
            tr.style.display = 'none';
        });
        if (keeperKol && sum != null) keeperKol.value = formatKol(sum);
        const nap = keeper.querySelector('textarea[name$="[napomene]"]');
        if (nap) {
            const extra = 'Objedinjeno: ' + notes.join('; ');
            nap.value = nap.value.trim() ? (nap.value.trim() + '\n' + extra) : extra;
        }
        const keeperCb = keeper.querySelector('.js-row-sel');
        if (keeperCb) keeperCb.checked = true;
        let msg = 'Objedinjeno ' + rows.length + ' stavki u jednu poziciju (' + rowCaption(keeper) + ').';
        if (qtyLeftOut) msg += ' Količina nije sabrana tamo gde se jedinica mere razlikuje.';
        setSheetStatus(msg);
    });

    const pollUrl = @json(route('dinamika.predmer-prepare.draft.ai-status', [$project, $draft]));
    const initialStatus = @json($aiEnrichmentStatus);
    if (initialStatus === 'queued' || initialStatus === 'processing') {
        const poll = () => {
            fetch(pollUrl, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(r => r.ok ? r.json() : null)
                .then(data => {
                    if (!data) return;
                    if (data.status === 'done' || data.status === 'failed') {
                        window.location.reload();
                    }
                })
                .catch(() => {});
        };
        poll();
        setInterval(poll, 4000);
    }
});
</script>
@endsection
